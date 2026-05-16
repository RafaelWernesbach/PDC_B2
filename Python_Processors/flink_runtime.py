from __future__ import annotations

import os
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


def configure_execution_environment(job_name: str, parallelism: int = 1) -> StreamExecutionEnvironment:
    environment = StreamExecutionEnvironment.get_execution_environment()
    environment.set_parallelism(max(1, parallelism))
    environment.set_python_executable(sys.executable)
    configuration = environment._j_stream_execution_environment.getConfiguration()
    configuration.setString("pipeline.name", job_name)
    configuration.setString("python.fn-execution.bundle.size", "1")
    configuration.setString("python.fn-execution.bundle.time", "1000")

    return environment
