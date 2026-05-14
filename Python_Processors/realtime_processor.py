from __future__ import annotations

import asyncio
import json
import sqlite3
from collections import defaultdict, deque
from dataclasses import dataclass
from datetime import UTC, datetime, timedelta
from pathlib import Path
from typing import Any
from zoneinfo import ZoneInfo


PROJECT_ROOT = Path(__file__).resolve().parents[1]
DEFAULT_DB_PATH = PROJECT_ROOT / "Laravel_APP" / "database" / "database.sqlite"
APP_TIMEZONE = ZoneInfo("America/Sao_Paulo")


@dataclass
class AlertCandidate:
    alert_type: str
    severity: str
    user_id: int | None
    ip: str | None
    message: str
    metadata: dict[str, Any]


class RealtimeProcessor:
    def __init__(self, db_path: Path = DEFAULT_DB_PATH, poll_interval: float = 1.0) -> None:
        self.db_path = db_path
        self.poll_interval = poll_interval
        self.failed_login_windows: dict[str, deque[datetime]] = defaultdict(deque)

    def connect(self) -> sqlite3.Connection:
        connection = sqlite3.connect(self.db_path)
        connection.row_factory = sqlite3.Row
        connection.execute("PRAGMA journal_mode=WAL;")
        connection.execute("PRAGMA busy_timeout = 5000;")
        return connection

    async def run(self) -> None:
        print(f"[processor] monitoring {self.db_path}")

        connection = self.connect()

        try:
            while True:
                events = self.fetch_pending_events(connection)

                if not events:
                    await asyncio.sleep(self.poll_interval)
                    continue

                for event in events:
                    claimed = self.claim_event(connection, event["id"])

                    if not claimed:
                        continue

                    try:
                        alerts = self.process_event(event)
                        self.persist_alerts(connection, alerts)
                        self.mark_processed(connection, event["id"])
                    except Exception as exc:  # pragma: no cover - diagnostic path
                        self.mark_failed(connection, event["id"], str(exc))

                await asyncio.sleep(0)
        finally:
            connection.close()

    def fetch_pending_events(self, connection: sqlite3.Connection, limit: int = 100) -> list[sqlite3.Row]:
        cursor = connection.execute(
            """
            SELECT *
            FROM security_events
            WHERE status = 'pending'
            ORDER BY id ASC
            LIMIT ?
            """,
            (limit,),
        )

        return cursor.fetchall()

    def claim_event(self, connection: sqlite3.Connection, event_id: int) -> bool:
        cursor = connection.execute(
            """
            UPDATE security_events
            SET status = 'processing'
            WHERE id = ? AND status = 'pending'
            """,
            (event_id,),
        )
        connection.commit()

        return cursor.rowcount == 1

    def process_event(self, event: sqlite3.Row) -> list[AlertCandidate]:
        event_type = event["event_type"]
        metadata = self.decode_metadata(event["metadata"])

        print(f"[processor] event #{event['id']} {event_type}")

        if event_type == "LOGIN_FAILED":
            return self.detect_bruteforce(event, metadata)

        if event_type == "RATE_LIMIT":
            return [
                AlertCandidate(
                    alert_type="FLOOD_DETECTED",
                    severity="medium",
                    user_id=event["user_id"],
                    ip=event["ip"],
                    message="Rate limit triggered for a client.",
                    metadata={"source_event_id": event["id"], **metadata},
                )
            ]

        if event_type == "ACCESS_DENIED":
            return [
                AlertCandidate(
                    alert_type="ACCESS_DENIED",
                    severity="low",
                    user_id=event["user_id"],
                    ip=event["ip"],
                    message="Access denied detected on a protected endpoint.",
                    metadata={"source_event_id": event["id"], **metadata},
                )
            ]

        return []

    def detect_bruteforce(self, event: sqlite3.Row, metadata: dict[str, Any]) -> list[AlertCandidate]:
        key = event["ip"] or metadata.get("credentials", {}).get("email") or "unknown"
        now = datetime.now(UTC)
        window = self.failed_login_windows[key]
        threshold = now - timedelta(minutes=5)

        while window and window[0] < threshold:
            window.popleft()

        window.append(now)

        if len(window) < 5:
            return []

        return [
            AlertCandidate(
                alert_type="BRUTE_FORCE",
                severity="high",
                user_id=event["user_id"],
                ip=event["ip"],
                message="Multiple failed login attempts detected within five minutes.",
                metadata={
                    "source_event_id": event["id"],
                    "attempt_count": len(window),
                    "window_minutes": 5,
                    **metadata,
                },
            )
        ]

    def persist_alerts(self, connection: sqlite3.Connection, alerts: list[AlertCandidate]) -> None:
        timestamp = self.current_timestamp()

        for alert in alerts:
            connection.execute(
                """
                INSERT INTO security_alerts (
                    alert_type,
                    severity,
                    user_id,
                    ip,
                    message,
                    metadata,
                    created_at
                ) VALUES (?, ?, ?, ?, ?, ?, ?)
                """,
                (
                    alert.alert_type,
                    alert.severity,
                    alert.user_id,
                    alert.ip,
                    alert.message,
                    json.dumps(alert.metadata),
                    timestamp,
                ),
            )

        connection.commit()

    def mark_processed(self, connection: sqlite3.Connection, event_id: int) -> None:
        connection.execute(
            """
            UPDATE security_events
            SET status = 'processed', processed_at = ?
            WHERE id = ?
            """,
            (self.current_timestamp(), event_id),
        )
        connection.commit()

    def mark_failed(self, connection: sqlite3.Connection, event_id: int, error: str) -> None:
        connection.execute(
            """
            UPDATE security_events
            SET status = 'failed',
                processed_at = ?,
                metadata = json_set(COALESCE(metadata, '{}'), '$.processor_error', ?)
            WHERE id = ?
            """,
            (self.current_timestamp(), error, event_id),
        )
        connection.commit()

    def current_timestamp(self) -> str:
        return datetime.now(APP_TIMEZONE).strftime("%Y-%m-%d %H:%M:%S")

    def decode_metadata(self, metadata: str | None) -> dict[str, Any]:
        if not metadata:
            return {}

        try:
            decoded = json.loads(metadata)
        except json.JSONDecodeError:
            return {}

        return decoded if isinstance(decoded, dict) else {}


async def main() -> None:
    processor = RealtimeProcessor()
    await processor.run()


if __name__ == "__main__":
    asyncio.run(main())
