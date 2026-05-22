from __future__ import annotations

import os
import platform
import sqlite3
import sys
from datetime import datetime, timedelta, timezone
from pathlib import Path
from zoneinfo import ZoneInfo, ZoneInfoNotFoundError

from pyflink.datastream import StreamExecutionEnvironment


PROJECT_ROOT = Path(__file__).resolve().parents[1]
DEFAULT_DB_PATH = PROJECT_ROOT / "Laravel_APP" / "database" / "database.sqlite"


def load_app_timezone() -> ZoneInfo | timezone:
    try:
        return ZoneInfo("America/Sao_Paulo")
    except ZoneInfoNotFoundError:
        return timezone(timedelta(hours=-3), name="America/Sao_Paulo")


APP_TIMEZONE = load_app_timezone()


def connect_sqlite(db_path: Path) -> sqlite3.Connection:
    normalized_path = Path(db_path).expanduser().resolve(strict=False)
    connection = sqlite3.connect(str(normalized_path))
    connection.row_factory = sqlite3.Row
    connection.execute("PRAGMA journal_mode=WAL;")
    connection.execute("PRAGMA busy_timeout = 5000;")
    return connection


def current_timestamp() -> str:
    return datetime.now(APP_TIMEZONE).strftime("%Y-%m-%d %H:%M:%S")


class SingleInstanceGuard:
    def __init__(self, lock_path: Path) -> None:
        self.lock_path = lock_path
        self.handle = None

    def __enter__(self) -> "SingleInstanceGuard":
        self.lock_path.parent.mkdir(parents=True, exist_ok=True)
        self.handle = self.lock_path.open("a+b")
        self.handle.seek(0)

        try:
            if os.name == "nt":
                import msvcrt

                msvcrt.locking(self.handle.fileno(), msvcrt.LK_NBLCK, 1)
            else:
                import fcntl

                fcntl.flock(self.handle.fileno(), fcntl.LOCK_EX | fcntl.LOCK_NB)
        except OSError as exc:
            self.handle.close()
            self.handle = None
            raise RuntimeError(f"Ja existe outra instancia ativa usando o lock {self.lock_path.name}.") from exc

        self.handle.seek(0)
        self.handle.truncate()
        self.handle.write(str(os.getpid()).encode("ascii", errors="ignore"))
        self.handle.flush()

        return self

    def __exit__(self, exc_type, exc, tb) -> None:
        if self.handle is None:
            return

        try:
            self.handle.seek(0)
            if os.name == "nt":
                import msvcrt

                msvcrt.locking(self.handle.fileno(), msvcrt.LK_UNLCK, 1)
            else:
                import fcntl

                fcntl.flock(self.handle.fileno(), fcntl.LOCK_UN)
        finally:
            self.handle.close()
            self.handle = None


def configure_execution_environment(
    job_name: str,
    parallelism: int = 1,
    python_bundle_size: int = 1,
    python_bundle_time_millis: int = 1000,
    python_worker_execution_mode: str | None = None,
) -> StreamExecutionEnvironment:
    python_executable = sys.executable
    worker_mode = python_worker_execution_mode or ("process" if platform.system() == "Windows" else "loopback")
    if worker_mode not in {"process", "loopback"}:
        raise ValueError(f"Unsupported python worker execution mode: {worker_mode}")

    os.environ["_python_worker_execution_mode"] = worker_mode
    os.environ["PYFLINK_CLIENT_EXECUTABLE"] = python_executable
    python_dir = str(Path(python_executable).resolve(strict=False).parent)
    path_entries = os.environ.get("PATH", "").split(os.pathsep)
    if python_dir not in path_entries:
        os.environ["PATH"] = os.pathsep.join([python_dir, *path_entries]) if path_entries != [""] else python_dir

    environment = StreamExecutionEnvironment.get_execution_environment()
    environment.set_parallelism(max(1, parallelism))
    environment.set_python_executable(python_executable)
    configuration = environment._j_stream_execution_environment.getConfiguration()
    configuration.setString("pipeline.name", job_name)
    configuration.setString("python.client.executable", python_executable)
    configuration.setString("python.executable", python_executable)
    configuration.setString("python.fn-execution.bundle.size", str(max(1, int(python_bundle_size))))
    configuration.setString("python.fn-execution.bundle.time", str(max(1, int(python_bundle_time_millis))))

    return environment
