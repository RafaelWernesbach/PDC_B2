from __future__ import annotations

import argparse
import json
import socket
import time
from dataclasses import dataclass
from datetime import datetime, timedelta
from pathlib import Path
from typing import Any

from pyflink.common.typeinfo import Types
from pyflink.datastream.functions import FlatMapFunction, MapFunction

from flink_runtime import (
    APP_TIMEZONE,
    DEFAULT_DB_PATH,
    PROJECT_ROOT,
    SingleInstanceGuard,
    configure_execution_environment,
    connect_sqlite,
    current_timestamp,
)


@dataclass(slots=True)
class SampleState:
    observed_at: float
    disk_read_bytes: int
    disk_write_bytes: int
    network_sent_bytes: int
    network_received_bytes: int


@dataclass(slots=True)
class SystemMetricSample:
    host_name: str
    cpu_usage_percent: float
    memory_usage_percent: float
    memory_used_bytes: int
    memory_total_bytes: int
    swap_usage_percent: float
    disk_usage_percent: float
    disk_used_bytes: int
    disk_total_bytes: int
    load_avg_1m: float | None
    load_avg_5m: float | None
    load_avg_15m: float | None
    disk_read_bytes_per_sec: int
    disk_write_bytes_per_sec: int
    network_sent_bytes_per_sec: int
    network_received_bytes_per_sec: int
    process_count: int
    cpu_logical_cores: int | None
    cpu_physical_cores: int | None
    booted_at: str | None
    metadata: dict[str, Any]
    collected_at: str
    created_at: str


def sample_to_payload(sample: SystemMetricSample) -> dict[str, Any]:
    return {
        "host_name": sample.host_name,
        "cpu_usage_percent": sample.cpu_usage_percent,
        "memory_usage_percent": sample.memory_usage_percent,
        "memory_used_bytes": sample.memory_used_bytes,
        "memory_total_bytes": sample.memory_total_bytes,
        "swap_usage_percent": sample.swap_usage_percent,
        "disk_usage_percent": sample.disk_usage_percent,
        "disk_used_bytes": sample.disk_used_bytes,
        "disk_total_bytes": sample.disk_total_bytes,
        "load_avg_1m": sample.load_avg_1m,
        "load_avg_5m": sample.load_avg_5m,
        "load_avg_15m": sample.load_avg_15m,
        "disk_read_bytes_per_sec": sample.disk_read_bytes_per_sec,
        "disk_write_bytes_per_sec": sample.disk_write_bytes_per_sec,
        "network_sent_bytes_per_sec": sample.network_sent_bytes_per_sec,
        "network_received_bytes_per_sec": sample.network_received_bytes_per_sec,
        "process_count": sample.process_count,
        "cpu_logical_cores": sample.cpu_logical_cores,
        "cpu_physical_cores": sample.cpu_physical_cores,
        "booted_at": sample.booted_at,
        "metadata": sample.metadata,
        "collected_at": sample.collected_at,
        "created_at": sample.created_at,
    }


class SystemMetricsPollerFlatMap(FlatMapFunction):
    def __init__(
        self,
        db_path: Path = DEFAULT_DB_PATH,
        poll_interval: float = 2.0,
        host_name: str | None = None,
        disk_path: str | None = None,
        once: bool = False,
    ) -> None:
        self.db_path = db_path
        self.poll_interval = poll_interval
        self.host_name = host_name or socket.gethostname()
        self.disk_path = disk_path or str(self.resolve_disk_root())
        self.sample_state = self.bootstrap_state()
        self.once = once

    def flat_map(self, _seed):
        try:
            import psutil
        except ModuleNotFoundError as exc:  # pragma: no cover - runtime dependency
            raise RuntimeError(
                "psutil nao esta instalado neste ambiente. Instale as dependencias de Python_Processors/requirements.txt."
            ) from exc

        print(f"[system-metrics] monitoring host={self.host_name} db={self.db_path} interval={self.poll_interval:.1f}s with PyFlink")
        psutil.cpu_percent(interval=None)

        while True:
            sample = self.collect_sample(psutil)
            print(
                "[system-metrics] sample "
                f"cpu={sample.cpu_usage_percent:.2f}% "
                f"ram={sample.memory_usage_percent:.2f}% "
                f"disk={sample.disk_usage_percent:.2f}% "
                f"rx={sample.network_received_bytes_per_sec}B/s "
                f"tx={sample.network_sent_bytes_per_sec}B/s"
            )
            yield sample_to_payload(sample)

            if self.once:
                return

    def collect_sample(self, psutil_module: Any) -> SystemMetricSample:
        cpu_usage_percent = round(float(psutil_module.cpu_percent(interval=self.poll_interval)), 2)
        observed_at = time.monotonic()
        disk_counters = psutil_module.disk_io_counters()
        network_counters = psutil_module.net_io_counters()
        elapsed = max(observed_at - self.sample_state.observed_at, self.poll_interval, 0.001)

        disk_read_rate = self.calculate_rate(disk_counters.read_bytes, self.sample_state.disk_read_bytes, elapsed)
        disk_write_rate = self.calculate_rate(disk_counters.write_bytes, self.sample_state.disk_write_bytes, elapsed)
        network_sent_rate = self.calculate_rate(network_counters.bytes_sent, self.sample_state.network_sent_bytes, elapsed)
        network_received_rate = self.calculate_rate(
            network_counters.bytes_recv,
            self.sample_state.network_received_bytes,
            elapsed,
        )

        self.sample_state = SampleState(
            observed_at=observed_at,
            disk_read_bytes=int(disk_counters.read_bytes),
            disk_write_bytes=int(disk_counters.write_bytes),
            network_sent_bytes=int(network_counters.bytes_sent),
            network_received_bytes=int(network_counters.bytes_recv),
        )

        virtual_memory = psutil_module.virtual_memory()
        swap_memory = psutil_module.swap_memory()
        disk_usage = psutil_module.disk_usage(self.disk_path)
        load_averages = self.safe_load_average()
        booted_at = datetime.fromtimestamp(psutil_module.boot_time(), APP_TIMEZONE).strftime("%Y-%m-%d %H:%M:%S")
        timestamp = current_timestamp()

        return SystemMetricSample(
            host_name=self.host_name,
            cpu_usage_percent=cpu_usage_percent,
            memory_usage_percent=round(float(virtual_memory.percent), 2),
            memory_used_bytes=int(virtual_memory.used),
            memory_total_bytes=int(virtual_memory.total),
            swap_usage_percent=round(float(swap_memory.percent), 2),
            disk_usage_percent=round(float(disk_usage.percent), 2),
            disk_used_bytes=int(disk_usage.used),
            disk_total_bytes=int(disk_usage.total),
            load_avg_1m=load_averages[0],
            load_avg_5m=load_averages[1],
            load_avg_15m=load_averages[2],
            disk_read_bytes_per_sec=disk_read_rate,
            disk_write_bytes_per_sec=disk_write_rate,
            network_sent_bytes_per_sec=network_sent_rate,
            network_received_bytes_per_sec=network_received_rate,
            process_count=self.safe_process_count(psutil_module),
            cpu_logical_cores=psutil_module.cpu_count(logical=True),
            cpu_physical_cores=psutil_module.cpu_count(logical=False),
            booted_at=booted_at,
            metadata={
                "poll_interval_seconds": self.poll_interval,
                "disk_path": self.disk_path,
                "cpu_frequency": self.safe_cpu_frequency(psutil_module),
            },
            collected_at=timestamp,
            created_at=timestamp,
        )

    def bootstrap_state(self) -> SampleState:
        try:
            import psutil
        except ModuleNotFoundError:
            return SampleState(0.0, 0, 0, 0, 0)

        disk_counters = psutil.disk_io_counters()
        network_counters = psutil.net_io_counters()

        return SampleState(
            observed_at=time.monotonic(),
            disk_read_bytes=int(disk_counters.read_bytes),
            disk_write_bytes=int(disk_counters.write_bytes),
            network_sent_bytes=int(network_counters.bytes_sent),
            network_received_bytes=int(network_counters.bytes_recv),
        )

    def resolve_disk_root(self) -> Path:
        try:
            resolved_db_path = self.db_path.resolve()
        except FileNotFoundError:
            resolved_db_path = self.db_path

        anchor = resolved_db_path.anchor

        return Path(anchor or "/")

    def safe_load_average(self) -> tuple[float | None, float | None, float | None]:
        try:
            import os

            load_1m, load_5m, load_15m = os.getloadavg()
            return round(load_1m, 2), round(load_5m, 2), round(load_15m, 2)
        except (AttributeError, OSError):
            return None, None, None

    def safe_process_count(self, psutil_module: Any) -> int:
        try:
            return len(psutil_module.pids())
        except Exception:
            return 0

    def safe_cpu_frequency(self, psutil_module: Any) -> dict[str, float] | None:
        try:
            frequency = psutil_module.cpu_freq()
        except Exception:
            return None

        if frequency is None:
            return None

        return {
            "current_mhz": round(float(frequency.current), 2),
            "min_mhz": round(float(frequency.min), 2),
            "max_mhz": round(float(frequency.max), 2),
        }

    def calculate_rate(self, current: int, previous: int, elapsed: float) -> int:
        if previous <= 0 or current < previous:
            return 0

        return max(0, int((current - previous) / elapsed))


class MetricsEnrichmentMapFunction(MapFunction):
    def map(self, value: dict[str, Any]) -> dict[str, Any]:
        pressure_score = max(
            float(value["cpu_usage_percent"]),
            float(value["memory_usage_percent"]),
            float(value["disk_usage_percent"]),
        )

        if pressure_score >= 90:
            pressure_level = "critical"
        elif pressure_score >= 75:
            pressure_level = "high"
        elif pressure_score >= 60:
            pressure_level = "moderate"
        else:
            pressure_level = "normal"

        enriched_metadata = {
            **dict(value["metadata"]),
            "pressure_level": pressure_level,
            "total_io_bytes_per_sec": int(value["disk_read_bytes_per_sec"]) + int(value["disk_write_bytes_per_sec"]),
            "total_network_bytes_per_sec": int(value["network_received_bytes_per_sec"]) + int(value["network_sent_bytes_per_sec"]),
        }

        return {
            **value,
            "metadata": enriched_metadata,
        }


class SystemMetricsWriter:
    def __init__(self, db_path: Path = DEFAULT_DB_PATH, retention_hours: int = 24) -> None:
        self.connection = connect_sqlite(db_path)
        self.retention_hours = retention_hours

    def close(self) -> None:
        self.connection.close()

    def persist(self, value: dict[str, Any]) -> None:
        self.connection.execute(
            """
            INSERT INTO system_performance_metrics (
                host_name,
                cpu_usage_percent,
                memory_usage_percent,
                memory_used_bytes,
                memory_total_bytes,
                swap_usage_percent,
                disk_usage_percent,
                disk_used_bytes,
                disk_total_bytes,
                load_avg_1m,
                load_avg_5m,
                load_avg_15m,
                disk_read_bytes_per_sec,
                disk_write_bytes_per_sec,
                network_sent_bytes_per_sec,
                network_received_bytes_per_sec,
                process_count,
                cpu_logical_cores,
                cpu_physical_cores,
                booted_at,
                metadata,
                collected_at,
                created_at
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            """,
            (
                value["host_name"],
                value["cpu_usage_percent"],
                value["memory_usage_percent"],
                value["memory_used_bytes"],
                value["memory_total_bytes"],
                value["swap_usage_percent"],
                value["disk_usage_percent"],
                value["disk_used_bytes"],
                value["disk_total_bytes"],
                value["load_avg_1m"],
                value["load_avg_5m"],
                value["load_avg_15m"],
                value["disk_read_bytes_per_sec"],
                value["disk_write_bytes_per_sec"],
                value["network_sent_bytes_per_sec"],
                value["network_received_bytes_per_sec"],
                value["process_count"],
                value["cpu_logical_cores"],
                value["cpu_physical_cores"],
                value["booted_at"],
                json.dumps(value["metadata"], ensure_ascii=False),
                value["collected_at"],
                value["created_at"],
            ),
        )
        self.prune_old_samples()
        self.connection.commit()

    def prune_old_samples(self) -> None:
        cutoff = datetime.now(APP_TIMEZONE) - timedelta(hours=self.retention_hours)
        self.connection.execute(
            """
            DELETE FROM system_performance_metrics
            WHERE collected_at < ?
            """,
            (cutoff.strftime("%Y-%m-%d %H:%M:%S"),),
        )


class MetricsPersistenceMapFunction(MapFunction):
    def __init__(self, db_path: Path, retention_hours: int) -> None:
        self.db_path = db_path
        self.retention_hours = retention_hours

    def map(self, value: dict[str, Any]) -> dict[str, Any]:
        writer = SystemMetricsWriter(self.db_path, retention_hours=self.retention_hours)

        try:
            writer.persist(value)
        finally:
            writer.close()

        return value


class SystemMetricsCollector:
    def __init__(
        self,
        db_path: Path = DEFAULT_DB_PATH,
        poll_interval: float = 2.0,
        retention_hours: int = 24,
        host_name: str | None = None,
        disk_path: str | None = None,
    ) -> None:
        self.db_path = db_path
        self.poll_interval = poll_interval
        self.retention_hours = retention_hours
        self.host_name = host_name or socket.gethostname()
        self.disk_path = disk_path or str(self.resolve_disk_root())

    def run(self, once: bool = False) -> None:
        lock_path = PROJECT_ROOT / "Python_Processors" / ".system_metrics_collector.lock"

        with SingleInstanceGuard(lock_path):
            if once:
                self.run_single_cycle()
                return

            while True:
                collected_count = self.run_single_cycle()

                if collected_count == 0:
                    time.sleep(self.poll_interval)

    def run_single_cycle(self) -> int:
        environment = configure_execution_environment("system-performance-stream", parallelism=1)
        seed_stream = environment.from_collection([1], type_info=Types.INT())
        metrics_stream = (
            seed_stream.flat_map(
                SystemMetricsPollerFlatMap(
                    db_path=self.db_path,
                    poll_interval=self.poll_interval,
                    host_name=self.host_name,
                    disk_path=self.disk_path,
                    once=True,
                )
            )
            .map(MetricsEnrichmentMapFunction())
            .map(MetricsPersistenceMapFunction(self.db_path, retention_hours=self.retention_hours))
        )

        iterator = metrics_stream.execute_and_collect("system-performance-stream")
        collected_count = 0

        try:
            for sample in iterator:
                collected_count += 1
        finally:
            iterator.close()

        return collected_count

    def resolve_disk_root(self) -> Path:
        try:
            resolved_db_path = self.db_path.resolve()
        except FileNotFoundError:
            resolved_db_path = self.db_path

        anchor = resolved_db_path.anchor

        return Path(anchor or "/")


def parse_args() -> argparse.Namespace:
    parser = argparse.ArgumentParser(
        description="Coleta metricas de desempenho da maquina com PyFlink e persiste em system_performance_metrics."
    )
    parser.add_argument("--db-path", type=Path, default=DEFAULT_DB_PATH, help="Caminho do SQLite compartilhado com o Laravel.")
    parser.add_argument("--interval", type=float, default=2.0, help="Intervalo de coleta em segundos.")
    parser.add_argument("--retention-hours", type=int, default=24, help="Quantidade de horas mantidas na tabela local.")
    parser.add_argument("--host-name", default=None, help="Sobrescreve o hostname salvo na amostra.")
    parser.add_argument("--disk-path", default=None, help="Ponto de montagem ou raiz do disco monitorado.")
    parser.add_argument("--once", action="store_true", help="Coleta uma unica amostra e encerra.")

    return parser.parse_args()


def main() -> None:
    args = parse_args()
    collector = SystemMetricsCollector(
        db_path=args.db_path,
        poll_interval=max(0.5, float(args.interval)),
        retention_hours=max(1, int(args.retention_hours)),
        host_name=args.host_name,
        disk_path=args.disk_path,
    )
    collector.run(once=args.once)


if __name__ == "__main__":
    main()
