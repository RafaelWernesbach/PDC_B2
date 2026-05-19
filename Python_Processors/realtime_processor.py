from __future__ import annotations

import argparse
import json
import time
from dataclasses import dataclass
from datetime import UTC, datetime, timedelta
from pathlib import Path
from typing import Any
from uuid import uuid4

from pyflink.common.typeinfo import Types
from pyflink.datastream.functions import FlatMapFunction, KeyedProcessFunction
from pyflink.datastream.state import ListStateDescriptor

from flink_runtime import (
    DEFAULT_DB_PATH,
    PROJECT_ROOT,
    SingleInstanceGuard,
    configure_execution_environment,
    connect_sqlite,
    current_timestamp,
)


@dataclass
class AlertCandidate:
    alert_type: str
    severity: str
    user_id: int | None
    ip: str | None
    message: str
    metadata: dict[str, Any]


@dataclass
class SecurityEventRecord:
    event_id: int
    event_type: str
    user_id: int | None
    ip: str | None
    endpoint: str | None
    method: str | None
    status_code: int | None
    user_agent: str | None
    metadata: dict[str, Any]
    created_at: str | None
    detection_key: str


@dataclass
class ProcessingResult:
    event_id: int
    alerts: list[AlertCandidate]
    error: str | None


class PendingSecurityEventsFlatMap(FlatMapFunction):
    def __init__(
        self,
        db_path: Path = DEFAULT_DB_PATH,
        poll_interval: float = 0.1,
        batch_size: int = 4000,
        stale_after_seconds: int = 30,
        processor_instance_id: str | None = None,
        once: bool = False,
    ) -> None:
        self.db_path = db_path
        self.poll_interval = poll_interval
        self.batch_size = batch_size
        self.stale_after_seconds = stale_after_seconds
        self.processor_instance_id = processor_instance_id or f"realtime-{uuid4().hex}"
        self.once = once

    def flat_map(self, _seed):
        print(f"[processor] monitoring {self.db_path} with PyFlink")

        connection = connect_sqlite(self.db_path)

        try:
            while True:
                reclaimed = self.requeue_stale_events(connection)
                if reclaimed:
                    print(f"[processor] reclaimed {reclaimed} stale processing event(s)")

                events = self.fetch_pending_events(connection)

                if not events:
                    if self.once:
                        return

                    time.sleep(self.poll_interval)
                    continue

                for event in events:
                    if not self.claim_event(connection, event["id"]):
                        continue

                    yield self.to_event_record(event)

                if self.once:
                    return
        finally:
            connection.close()

    def fetch_pending_events(self, connection, limit: int | None = None) -> list[Any]:
        cursor = connection.execute(
            """
            SELECT *
            FROM security_events
            WHERE status = 'pending'
            ORDER BY id ASC
            LIMIT ?
            """,
            (limit or self.batch_size,),
        )

        return cursor.fetchall()

    def claim_event(self, connection, event_id: int) -> bool:
        cursor = connection.execute(
            """
            UPDATE security_events
            SET status = 'processing',
                metadata = json_set(
                    json_set(COALESCE(metadata, '{}'), '$.processor_claimed_at', ?),
                    '$.processor_claimed_by',
                    ?
                )
            WHERE id = ? AND status = 'pending'
            """,
            (current_timestamp(), self.processor_instance_id, event_id),
        )
        connection.commit()

        return cursor.rowcount == 1

    def requeue_stale_events(self, connection) -> int:
        cutoff = datetime.now(UTC) - timedelta(seconds=self.stale_after_seconds)
        cutoff_timestamp = cutoff.strftime("%Y-%m-%d %H:%M:%S")

        # Versão otimizada: sem nested json_set, mais direta
        cursor = connection.execute(
            """
            UPDATE security_events
            SET status = 'pending',
                metadata = json_set(
                    COALESCE(metadata, '{}'), 
                    '$.processor_requeued_at', ?
                )
            WHERE status = 'processing'
              AND processed_at IS NULL
              AND created_at <= ?
            """,
            (current_timestamp(), cutoff_timestamp),
        )
        connection.commit()

        return int(cursor.rowcount or 0)

    def to_event_record(self, event) -> SecurityEventRecord:
        metadata = self.decode_metadata(event["metadata"])
        detection_key = event["ip"] or metadata.get("credentials", {}).get("email") or "unknown"

        return SecurityEventRecord(
            event_id=int(event["id"]),
            event_type=str(event["event_type"]),
            user_id=event["user_id"],
            ip=event["ip"],
            endpoint=event["endpoint"],
            method=event["method"],
            status_code=event["status_code"],
            user_agent=event["user_agent"],
            metadata=metadata,
            created_at=event["created_at"],
            detection_key=detection_key,
        )

    def decode_metadata(self, metadata: str | None) -> dict[str, Any]:
        if not metadata:
            return {}

        try:
            decoded = json.loads(metadata)
        except json.JSONDecodeError:
            return {}

        return decoded if isinstance(decoded, dict) else {}


class RealtimeSecurityProcessFunction(KeyedProcessFunction):
    WINDOW_MINUTES = 5
    MAX_STATE_SIZE = 500  # Limite máximo de timestamps em memória

    def open(self, runtime_context) -> None:
        self.failed_login_state = runtime_context.get_list_state(
            ListStateDescriptor("failed-login-window", Types.LONG())
        )
        self.state_cleanup_counter = 0

    def process_element(self, value: SecurityEventRecord, ctx):
        try:
            yield ProcessingResult(
                event_id=value.event_id,
                alerts=self.process_event(value),
                error=None,
            )
        except Exception as exc:  # pragma: no cover - diagnostic path
            yield ProcessingResult(
                event_id=value.event_id,
                alerts=[],
                error=str(exc),
            )
        finally:
            # Limpa estado bloated periodicamente
            self.state_cleanup_counter += 1
            if self.state_cleanup_counter >= 100:
                self._cleanup_expired_state()
                self.state_cleanup_counter = 0

    def process_event(self, event: SecurityEventRecord) -> list[AlertCandidate]:
        print(f"[processor] event #{event.event_id} {event.event_type}")

        if event.event_type == "LOGIN_FAILED":
            return self.detect_bruteforce(event)

        if event.event_type == "RATE_LIMIT":
            return [
                AlertCandidate(
                    alert_type="FLOOD_DETECTED",
                    severity="medium",
                    user_id=event.user_id,
                    ip=event.ip,
                    message="Limite de requisições excedido.",
                    metadata={"source_event_id": event.event_id, **event.metadata},
                )
            ]

        if event.event_type == "ACCESS_DENIED":
            return [
                AlertCandidate(
                    alert_type="ACCESS_DENIED",
                    severity="low",
                    user_id=event.user_id,
                    ip=event.ip,
                    message="Acesso negado a uma rota protegida.",
                    metadata={"source_event_id": event.event_id, **event.metadata},
                )
            ]

        return []

    def detect_bruteforce(self, event: SecurityEventRecord) -> list[AlertCandidate]:
        now = datetime.now(UTC)
        threshold_ms = int((now - timedelta(minutes=self.WINDOW_MINUTES)).timestamp() * 1000)
        current_state = list(self.failed_login_state.get())
        timestamps = [ts for ts in current_state if ts >= threshold_ms]
        timestamps.append(int(now.timestamp() * 1000))
        
        # Limita tamanho do estado para evitar memory leak
        if len(timestamps) > self.MAX_STATE_SIZE:
            timestamps = timestamps[-self.MAX_STATE_SIZE:]
        
        self.failed_login_state.update(timestamps)

        if len(timestamps) < 5:
            return []

        return [
            AlertCandidate(
                alert_type="BRUTE_FORCE",
                severity="high",
                user_id=event.user_id,
                ip=event.ip,
                message="Múltiplas tentativas de login falhadas detectadas dentro de cinco minutos.",
                metadata={
                    "source_event_id": event.event_id,
                    "attempt_count": len(timestamps),
                    "window_minutes": self.WINDOW_MINUTES,
                    **event.metadata,
                },
            )
        ]

    def _cleanup_expired_state(self) -> None:
        """Remove timestamps expirados do estado."""
        now = datetime.now(UTC)
        cutoff_ms = int((now - timedelta(minutes=self.WINDOW_MINUTES + 1)).timestamp() * 1000)
        current_state = list(self.failed_login_state.get())
        cleaned = [ts for ts in current_state if ts >= cutoff_ms]
        if len(cleaned) < len(current_state):
            self.failed_login_state.update(cleaned)


class ProcessingResultWriter:
    def __init__(self, db_path: Path = DEFAULT_DB_PATH) -> None:
        self.connection = connect_sqlite(db_path)
        self.connection.execute("PRAGMA synchronous = NORMAL")
        self.connection.execute("PRAGMA journal_mode = WAL")
        self.alert_batch = []
        self.max_batch_size = 500

    def close(self) -> None:
        self.flush_alerts()
        self.connection.close()

    def persist(self, value: ProcessingResult) -> None:
        if value.error:
            self.mark_failed(value.event_id, value.error)
            return

        self.persist_alerts(value.alerts)
        self.mark_processed(value.event_id)

    def persist_alerts(self, alerts: list[AlertCandidate]) -> None:
        timestamp = current_timestamp()

        for alert in alerts:
            self.alert_batch.append((
                alert.alert_type,
                alert.severity,
                alert.user_id,
                alert.ip,
                alert.message,
                json.dumps(alert.metadata, ensure_ascii=False),
                timestamp,
            ))
        
        if len(self.alert_batch) >= self.max_batch_size:
            self.flush_alerts()

    def flush_alerts(self) -> None:
        """Escreve todos os alertas em lote."""
        if not self.alert_batch:
            return
        
        self.connection.executemany(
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
            self.alert_batch,
        )
        self.connection.commit()
        self.alert_batch.clear()

    def mark_processed(self, event_id: int) -> None:
        self.connection.execute(
            """
            UPDATE security_events
            SET status = 'processed', processed_at = ?
            WHERE id = ?
            """,
            (current_timestamp(), event_id),
        )
        self.connection.commit()

    def mark_failed(self, event_id: int, error: str) -> None:
        self.connection.execute(
            """
            UPDATE security_events
            SET status = 'failed',
                processed_at = ?,
                metadata = json_set(COALESCE(metadata, '{}'), '$.processor_error', ?)
            WHERE id = ?
            """,
            (current_timestamp(), error, event_id),
        )
        self.connection.commit()


class RealtimeProcessor:
    def __init__(
        self,
        db_path: Path = DEFAULT_DB_PATH,
        poll_interval: float = 0.4,
        batch_size: int = 16000,
        stale_after_seconds: int = 60,
        parallelism: int = 4,
        processor_instance_id: str | None = None,
        once: bool = False,
    ) -> None:
        self.db_path = db_path
        self.poll_interval = poll_interval
        self.batch_size = batch_size
        self.stale_after_seconds = stale_after_seconds
        self.parallelism = parallelism
        self.processor_instance_id = processor_instance_id or f"realtime-{uuid4().hex}"
        self.once = once

    def run(self) -> None:
        lock_path = PROJECT_ROOT / "Python_Processors" / ".realtime_processor.lock"

        with SingleInstanceGuard(lock_path):
            if self.once:
                self.run_single_cycle()
                return

            while True:
                processed_count = self.run_single_cycle()

                if processed_count == 0:
                    time.sleep(self.poll_interval)

    def run_single_cycle(self) -> int:
        environment = configure_execution_environment("realtime-security-analytics", parallelism=self.parallelism)
        seed_stream = environment.from_collection([1], type_info=Types.INT())
        processed_stream = (
            seed_stream.flat_map(
                PendingSecurityEventsFlatMap(
                    db_path=self.db_path,
                    poll_interval=self.poll_interval,
                    batch_size=self.batch_size,
                    stale_after_seconds=self.stale_after_seconds,
                    processor_instance_id=self.processor_instance_id,
                    once=True,
                )
            )
            .key_by(lambda event: event.detection_key, key_type=Types.STRING())
            .process(RealtimeSecurityProcessFunction())
        )

        writer = ProcessingResultWriter(self.db_path)
        iterator = processed_stream.execute_and_collect("realtime-security-analytics")
        processed_count = 0

        try:
            for result in iterator:
                writer.persist(result)
                processed_count += 1
        finally:
            writer.close()
            iterator.close()

        return processed_count


def parse_args() -> argparse.Namespace:
    parser = argparse.ArgumentParser(
        description="Processa security_events pendentes com PyFlink e grava alertas em security_alerts."
    )
    parser.add_argument("--db-path", type=Path, default=DEFAULT_DB_PATH, help="Caminho do SQLite compartilhado.")
    parser.add_argument("--poll-interval", type=float, default=1.0, help="Intervalo entre polls do source em segundos.")
    parser.add_argument("--batch-size", type=int, default=100, help="Quantidade maxima de eventos capturados por poll.")
    parser.add_argument(
        "--stale-after-seconds",
        type=int,
        default=30,
        help="Reencaminha eventos presos em processing apos esse tempo em segundos.",
    )
    parser.add_argument("--parallelism", type=int, default=1, help="Paralelismo do job PyFlink.")
    parser.add_argument("--once", action="store_true", help="Executa um unico ciclo de captura e encerra.")

    return parser.parse_args()


def main() -> None:
    args = parse_args()
    processor = RealtimeProcessor(
        db_path=args.db_path,
        poll_interval=max(0.1, float(args.poll_interval)),
        batch_size=max(1, int(args.batch_size)),
        stale_after_seconds=max(5, int(args.stale_after_seconds)),
        parallelism=max(1, int(args.parallelism)),
        once=args.once,
    )
    processor.run()


if __name__ == "__main__":
    main()