from __future__ import annotations

import argparse
import json
import os
import time
from collections import defaultdict, deque
from dataclasses import dataclass
from datetime import UTC, datetime, timedelta
from pathlib import Path
from typing import Any
from uuid import uuid4

from pyflink.common.typeinfo import Types
from pyflink.datastream.functions import FlatMapFunction, KeyedProcessFunction
from pyflink.datastream.state import ListStateDescriptor

from flink_runtime import (
    APP_TIMEZONE,
    DEFAULT_DB_PATH,
    PROJECT_ROOT,
    SingleInstanceGuard,
    configure_execution_environment,
    connect_sqlite,
    current_timestamp,
)

DEFAULT_FETCH_BATCH_SIZE = 5000
DEFAULT_FLUSH_BATCH_SIZE = 2000
DEFAULT_POLL_INTERVAL = 0.1
DEFAULT_STALE_AFTER_SECONDS = 30
DEFAULT_PARALLELISM = max(1, min(8, os.cpu_count() or 1))
DEFAULT_PYTHON_WORKER_MODE = "process" if os.name == "nt" else "loopback"
DEFAULT_ENGINE = "native" if os.name == "nt" else "pyflink"


@dataclass
class AlertCandidate:
    alert_type: str
    severity: str
    user_id: int | None
    ip: str | None
    message: str
    metadata: dict[str, Any]
    created_at: str | None = None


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


class NativeRealtimeSecurityProcessor:
    WINDOW_MINUTES = 5
    MAX_STATE_SIZE = 500

    def __init__(self) -> None:
        self.failed_login_state: dict[str, deque[int]] = defaultdict(deque)

    def process(self, event: SecurityEventRecord) -> list[AlertCandidate]:
        if event.event_type == "LOGIN_FAILED":
            return self.detect_bruteforce(event)

        if event.event_type == "RATE_LIMIT":
            return [
                AlertCandidate(
                    alert_type="FLOOD_DETECTED",
                    severity="medium",
                    user_id=event.user_id,
                    ip=event.ip,
                    message="Limite de requisicoes excedido.",
                    metadata={"source_event_id": event.event_id, **event.metadata},
                    created_at=event.created_at,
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
                    created_at=event.created_at,
                )
            ]

        return []

    def detect_bruteforce(self, event: SecurityEventRecord) -> list[AlertCandidate]:
        now = datetime.now(UTC)
        threshold_ms = int((now - timedelta(minutes=self.WINDOW_MINUTES)).timestamp() * 1000)
        state = self.failed_login_state[event.detection_key]

        while state and state[0] < threshold_ms:
            state.popleft()

        state.append(int(now.timestamp() * 1000))

        while len(state) > self.MAX_STATE_SIZE:
            state.popleft()

        if len(state) < 5:
            return []

        return [
            AlertCandidate(
                alert_type="BRUTE_FORCE",
                severity="high",
                user_id=event.user_id,
                ip=event.ip,
                message="Multiplas tentativas de login falhadas detectadas dentro de cinco minutos.",
                metadata={
                    "source_event_id": event.event_id,
                    "attempt_count": len(state),
                    "window_minutes": self.WINDOW_MINUTES,
                    **event.metadata,
                },
                created_at=event.created_at,
            )
        ]


class PendingSecurityEventsFlatMap(FlatMapFunction):
    def __init__(
        self,
        db_path: Path = DEFAULT_DB_PATH,
        poll_interval: float = DEFAULT_POLL_INTERVAL,
        batch_size: int = DEFAULT_FETCH_BATCH_SIZE,
        stale_after_seconds: int = DEFAULT_STALE_AFTER_SECONDS,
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
        requeue_interval_seconds = min(5.0, max(0.5, self.stale_after_seconds / 2))
        next_requeue_at = 0.0

        try:
            while True:
                now_monotonic = time.monotonic()
                if now_monotonic >= next_requeue_at:
                    reclaimed = self.requeue_stale_events(connection)
                    if reclaimed:
                        print(f"[processor] reclaimed {reclaimed} stale processing event(s)")
                    next_requeue_at = now_monotonic + requeue_interval_seconds

                events = self.claim_pending_events(connection)

                if not events:
                    if self.once:
                        return

                    time.sleep(self.poll_interval)
                    continue

                print(f"[processor] claimed {len(events)} pending event(s)")

                for event in events:
                    yield self.to_event_record(event)
        finally:
            connection.close()

    def claim_pending_events(self, connection, limit: int | None = None) -> list[Any]:
        batch_limit = limit or self.batch_size

        connection.execute("BEGIN IMMEDIATE")
        try:
            events = connection.execute(
                """
                SELECT *
                FROM security_events
                WHERE status = 'pending'
                ORDER BY id ASC
                LIMIT ?
                """,
                (batch_limit,),
            ).fetchall()

            if not events:
                connection.commit()
                return []

            event_ids = [int(event["id"]) for event in events]
            placeholders = ", ".join("?" for _ in event_ids)
            connection.execute(
                f"""
                UPDATE security_events
                SET status = 'processing',
                    metadata = json_set(
                        json_set(COALESCE(metadata, '{{}}'), '$.processor_claimed_at', ?),
                        '$.processor_claimed_by',
                        ?
                    )
                WHERE status = 'pending'
                  AND id IN ({placeholders})
                """,
                (current_timestamp(), self.processor_instance_id, *event_ids),
            )
            connection.commit()
            return events
        except Exception:
            connection.rollback()
            raise

    def requeue_stale_events(self, connection) -> int:
        cutoff = datetime.now(APP_TIMEZONE) - timedelta(seconds=self.stale_after_seconds)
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
              AND json_extract(COALESCE(metadata, '{}'), '$.processor_claimed_at') IS NOT NULL
              AND json_extract(COALESCE(metadata, '{}'), '$.processor_claimed_at') <= ?
              AND COALESCE(json_extract(COALESCE(metadata, '{}'), '$.processor_claimed_by'), '') <> ?
            """,
            (current_timestamp(), cutoff_timestamp, self.processor_instance_id),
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
                    created_at=event.created_at,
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
                    created_at=event.created_at,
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
                created_at=event.created_at,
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
    def __init__(
        self,
        db_path: Path = DEFAULT_DB_PATH,
        flush_batch_size: int = DEFAULT_FLUSH_BATCH_SIZE,
    ) -> None:
        self.connection = connect_sqlite(db_path)
        self.connection.execute("PRAGMA synchronous = NORMAL")
        self.connection.execute("PRAGMA journal_mode = WAL")
        self.alert_batch: list[tuple[Any, ...]] = []
        self.processed_event_ids: list[int] = []
        self.failed_event_batch: list[tuple[str, str, int]] = []
        self.flush_batch_size = max(1, int(flush_batch_size))

    def close(self) -> None:
        self.flush()
        self.connection.close()

    def persist(self, value: ProcessingResult) -> None:
        if value.error:
            self.failed_event_batch.append((current_timestamp(), value.error, value.event_id))
        else:
            self.persist_alerts(value.alerts)
            self.processed_event_ids.append(value.event_id)

        if self.should_flush():
            self.flush()

    def persist_alerts(self, alerts: list[AlertCandidate]) -> None:
        for alert in alerts:
            self.alert_batch.append((
                alert.alert_type,
                alert.severity,
                alert.user_id,
                alert.ip,
                alert.message,
                json.dumps(alert.metadata, ensure_ascii=False),
                alert.created_at or current_timestamp(),
            ))

    def should_flush(self) -> bool:
        return (
            len(self.alert_batch) >= self.flush_batch_size
            or len(self.processed_event_ids) >= self.flush_batch_size
            or len(self.failed_event_batch) >= self.flush_batch_size
        )

    def flush(self) -> None:
        """Escreve alertas e atualizacoes de status em lote."""
        if not self.alert_batch and not self.processed_event_ids and not self.failed_event_batch:
            return

        try:
            if self.alert_batch:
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

            if self.processed_event_ids:
                placeholders = ", ".join("?" for _ in self.processed_event_ids)
                self.connection.execute(
                    f"""
                    UPDATE security_events
                    SET status = 'processed',
                        processed_at = ?
                    WHERE id IN ({placeholders})
                    """,
                    (current_timestamp(), *self.processed_event_ids),
                )

            if self.failed_event_batch:
                self.connection.executemany(
                    """
                    UPDATE security_events
                    SET status = 'failed',
                        processed_at = ?,
                        metadata = json_set(COALESCE(metadata, '{}'), '$.processor_error', ?)
                    WHERE id = ?
                    """,
                    self.failed_event_batch,
                )

            self.connection.commit()
        except Exception:
            self.connection.rollback()
            raise
        else:
            self.alert_batch.clear()
            self.processed_event_ids.clear()
            self.failed_event_batch.clear()


class RealtimeProcessor:
    def __init__(
        self,
        db_path: Path = DEFAULT_DB_PATH,
        poll_interval: float = DEFAULT_POLL_INTERVAL,
        batch_size: int = DEFAULT_FETCH_BATCH_SIZE,
        flush_batch_size: int = DEFAULT_FLUSH_BATCH_SIZE,
        stale_after_seconds: int = DEFAULT_STALE_AFTER_SECONDS,
        parallelism: int = DEFAULT_PARALLELISM,
        python_worker_mode: str = DEFAULT_PYTHON_WORKER_MODE,
        engine: str = DEFAULT_ENGINE,
        processor_instance_id: str | None = None,
        once: bool = False,
    ) -> None:
        self.db_path = db_path
        self.poll_interval = poll_interval
        self.batch_size = batch_size
        self.flush_batch_size = flush_batch_size
        self.stale_after_seconds = stale_after_seconds
        self.parallelism = parallelism
        self.python_worker_mode = python_worker_mode
        self.engine = engine
        self.processor_instance_id = processor_instance_id or f"realtime-{uuid4().hex}"
        self.once = once
        self.native_processor = NativeRealtimeSecurityProcessor()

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
        if self.engine == "native":
            return self.run_single_cycle_native()

        environment = configure_execution_environment(
            "realtime-security-analytics",
            parallelism=self.parallelism,
            python_bundle_size=max(100, self.batch_size // max(1, self.parallelism)),
            python_bundle_time_millis=50,
            python_worker_execution_mode=self.python_worker_mode,
        )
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

        writer = ProcessingResultWriter(self.db_path, flush_batch_size=self.flush_batch_size)
        iterator = processed_stream.execute_and_collect("realtime-security-analytics")
        processed_count = 0

        try:
            for result in iterator:
                writer.persist(result)
                processed_count += 1
                if processed_count % 5000 == 0:
                    print(f"[processor] processed {processed_count} event(s) in the current cycle")
        finally:
            try:
                writer.close()
            finally:
                iterator.close()

        if processed_count:
            print(f"[processor] cycle finished after processing {processed_count} event(s)")

        return processed_count

    def run_single_cycle_native(self) -> int:
        source = PendingSecurityEventsFlatMap(
            db_path=self.db_path,
            poll_interval=self.poll_interval,
            batch_size=self.batch_size,
            stale_after_seconds=self.stale_after_seconds,
            processor_instance_id=self.processor_instance_id,
            once=True,
        )
        source_connection = connect_sqlite(self.db_path)
        writer = ProcessingResultWriter(self.db_path, flush_batch_size=self.flush_batch_size)
        processed_count = 0

        try:
            reclaimed = source.requeue_stale_events(source_connection)
            if reclaimed:
                print(f"[processor] reclaimed {reclaimed} stale processing event(s)")

            while True:
                events = source.claim_pending_events(source_connection)
                if not events:
                    break

                print(f"[processor] claimed {len(events)} pending event(s)")

                for event in events:
                    record = source.to_event_record(event)
                    try:
                        alerts = self.native_processor.process(record)
                        writer.persist(
                            ProcessingResult(
                                event_id=record.event_id,
                                alerts=alerts,
                                error=None,
                            )
                        )
                    except Exception as exc:  # pragma: no cover - diagnostic path
                        writer.persist(
                            ProcessingResult(
                                event_id=record.event_id,
                                alerts=[],
                                error=str(exc),
                            )
                        )

                    processed_count += 1
                    if processed_count % 5000 == 0:
                        print(f"[processor] processed {processed_count} event(s) in the current cycle")
        finally:
            try:
                writer.close()
            finally:
                source_connection.close()

        if processed_count:
            print(f"[processor] cycle finished after processing {processed_count} event(s)")

        return processed_count


def parse_args() -> argparse.Namespace:
    parser = argparse.ArgumentParser(
        description="Processa security_events pendentes com PyFlink e grava alertas em security_alerts."
    )
    parser.add_argument("--db-path", type=Path, default=DEFAULT_DB_PATH, help="Caminho do SQLite compartilhado.")
    parser.add_argument(
        "--poll-interval",
        type=float,
        default=DEFAULT_POLL_INTERVAL,
        help="Intervalo entre polls quando nao ha backlog pendente.",
    )
    parser.add_argument(
        "--batch-size",
        type=int,
        default=DEFAULT_FETCH_BATCH_SIZE,
        help="Quantidade maxima de eventos capturados e claimed por poll.",
    )
    parser.add_argument(
        "--flush-batch-size",
        type=int,
        default=DEFAULT_FLUSH_BATCH_SIZE,
        help="Quantidade maxima de resultados acumulados antes de gravar no SQLite.",
    )
    parser.add_argument(
        "--stale-after-seconds",
        type=int,
        default=DEFAULT_STALE_AFTER_SECONDS,
        help="Reencaminha eventos presos em processing apos esse tempo em segundos.",
    )
    parser.add_argument(
        "--parallelism",
        type=int,
        default=DEFAULT_PARALLELISM,
        help="Paralelismo do job PyFlink.",
    )
    parser.add_argument(
        "--engine",
        choices=["native", "pyflink"],
        default=DEFAULT_ENGINE,
        help="Engine usada para processar os eventos.",
    )
    parser.add_argument(
        "--python-worker-mode",
        choices=["process", "loopback"],
        default=DEFAULT_PYTHON_WORKER_MODE,
        help="Modo de execucao do worker Python do PyFlink.",
    )
    parser.add_argument("--once", action="store_true", help="Executa um unico ciclo de captura e encerra.")

    return parser.parse_args()


def main() -> None:
    args = parse_args()
    processor = RealtimeProcessor(
        db_path=args.db_path,
        poll_interval=max(0.1, float(args.poll_interval)),
        batch_size=max(1, int(args.batch_size)),
        flush_batch_size=max(1, int(args.flush_batch_size)),
        stale_after_seconds=max(5, int(args.stale_after_seconds)),
        parallelism=max(1, int(args.parallelism)),
        python_worker_mode=args.python_worker_mode,
        engine=args.engine,
        once=args.once,
    )
    processor.run()


if __name__ == "__main__":
    main()
