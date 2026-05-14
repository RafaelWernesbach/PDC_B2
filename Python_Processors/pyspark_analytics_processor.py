from __future__ import annotations

import argparse
import json
import os
import sqlite3
import sys
from dataclasses import dataclass
from datetime import datetime, timedelta, timezone
from pathlib import Path
from typing import Any
from zoneinfo import ZoneInfo, ZoneInfoNotFoundError


PROJECT_ROOT = Path(__file__).resolve().parents[1]
DEFAULT_DB_PATH = PROJECT_ROOT / "Laravel_APP" / "database" / "database.sqlite"
SNAPSHOT_TYPE = "analysis_snapshot"
SNAPSHOT_KEY = "security_dashboard"
SUSPICIOUS_EVENT_TYPES = (
    "LOGIN_FAILED",
    "RATE_LIMIT",
    "ACCESS_DENIED",
    "ADMIN_ACCESS",
    "PASSWORD_RESET",
)


def load_app_timezone() -> ZoneInfo | timezone:
    try:
        return ZoneInfo("America/Sao_Paulo")
    except ZoneInfoNotFoundError:
        return timezone(timedelta(hours=-3), name="America/Sao_Paulo")


APP_TIMEZONE = load_app_timezone()
APP_TIMEZONE_NAME = getattr(APP_TIMEZONE, "key", "America/Sao_Paulo")


@dataclass(slots=True)
class AnalyticsFilters:
    start_at: datetime
    end_at: datetime
    top_n: int = 5
    timeline_granularity: str = "auto"
    error_status_threshold: int = 400


class PySparkAnalyticsProcessor:
    def __init__(
        self,
        db_path: Path = DEFAULT_DB_PATH,
        spark_master: str = "local[*]",
        spark_app_name: str = "SecurityAnalyticsBatch",
        sqlite_jdbc_jar: Path | None = None,
    ) -> None:
        self.db_path = db_path
        self.spark_master = spark_master
        self.spark_app_name = spark_app_name
        self.sqlite_jdbc_jar = sqlite_jdbc_jar or self.discover_sqlite_jdbc_jar()

    def run(self, filters: AnalyticsFilters, persist: bool = True) -> dict[str, Any]:
        spark = self.create_spark_session()

        try:
            events_df, alerts_df, users_df = self.load_dataframes(spark)
            payload = self.build_payload(events_df, alerts_df, users_df, filters)

            if persist:
                self.persist_snapshot(payload, filters)

            return payload
        finally:
            spark.stop()

    def create_spark_session(self) -> Any:
        try:
            from pyspark.sql import SparkSession
        except ModuleNotFoundError as exc:  # pragma: no cover - runtime dependency
            raise RuntimeError(
                "PySpark nao esta instalado neste ambiente. Instale o pacote 'pyspark' para executar o processador batch."
            ) from exc

        sqlite_jdbc_jar = self.ensure_sqlite_jdbc_jar()
        os.environ.setdefault("PYSPARK_PYTHON", sys.executable)
        os.environ.setdefault("PYSPARK_DRIVER_PYTHON", sys.executable)

        return (
            SparkSession.builder.master(self.spark_master)
            .appName(self.spark_app_name)
            .config("spark.sql.session.timeZone", APP_TIMEZONE_NAME)
            .config("spark.ui.showConsoleProgress", "false")
            .config("spark.driver.extraClassPath", str(sqlite_jdbc_jar))
            .config("spark.executor.extraClassPath", str(sqlite_jdbc_jar))
            .getOrCreate()
        )

    def ensure_sqlite_jdbc_jar(self) -> Path:
        jar_path = self.sqlite_jdbc_jar

        if jar_path is None or not jar_path.exists():
            raise RuntimeError(
                "Nao encontrei um driver JDBC do SQLite para o Spark. "
                "Forneca o caminho com --sqlite-jdbc-jar ou defina SQLITE_JDBC_JAR."
            )

        return jar_path

    def discover_sqlite_jdbc_jar(self) -> Path | None:
        env_path = os.environ.get("SQLITE_JDBC_JAR")

        if env_path:
            candidate = Path(env_path).expanduser()
            if candidate.exists():
                return candidate

        search_roots = [
            Path.cwd(),
            PROJECT_ROOT,
            PROJECT_ROOT / "Python_Processors",
            PROJECT_ROOT / "tools",
        ]

        for root in search_roots:
            if not root.exists():
                continue

            for candidate in root.rglob("*sqlite*.jar"):
                lower_name = candidate.name.lower()

                if not candidate.is_file():
                    continue

                if "javadoc" in lower_name or "sources" in lower_name:
                    continue

                if candidate.is_file():
                    return candidate

        return None

    def load_dataframes(self, spark: Any) -> tuple[Any, Any, Any]:
        events_df = self.read_table_via_jdbc(spark, "security_events")
        alerts_df = self.read_table_via_jdbc(spark, "security_alerts")
        users_df = self.read_table_via_jdbc(spark, "users")

        return (
            self.prepare_events_dataframe(events_df),
            self.prepare_alerts_dataframe(alerts_df),
            self.prepare_users_dataframe(users_df),
        )

    def read_table_via_jdbc(self, spark: Any, table_name: str) -> Any:
        jdbc_url = f"jdbc:sqlite:{self.db_path.resolve()}"

        try:
            return (
                spark.read.format("jdbc")
                .option("url", jdbc_url)
                .option("driver", "org.sqlite.JDBC")
                .option("dbtable", table_name)
                .load()
            )
        except Exception as exc:  # pragma: no cover - depends on runtime Spark/JDBC
            raise RuntimeError(
                f"Falha ao ler a tabela '{table_name}' via JDBC no Spark. "
                f"Confirme o sqlite-jdbc.jar e a compatibilidade com o Java/Spark. Detalhe: {exc}"
            ) from exc

    def prepare_events_dataframe(self, dataframe: Any) -> Any:
        from pyspark.sql import functions as F

        return (
            dataframe.withColumn("created_at_ts", F.to_timestamp("created_at", "yyyy-MM-dd HH:mm:ss"))
            .withColumn("processed_at_ts", F.to_timestamp("processed_at", "yyyy-MM-dd HH:mm:ss"))
        )

    def prepare_alerts_dataframe(self, dataframe: Any) -> Any:
        from pyspark.sql import functions as F

        return dataframe.withColumn("created_at_ts", F.to_timestamp("created_at", "yyyy-MM-dd HH:mm:ss"))

    def prepare_users_dataframe(self, dataframe: Any) -> Any:
        return dataframe.select("id", "name", "email")

    def build_payload(self, events_df: Any, alerts_df: Any, users_df: Any, filters: AnalyticsFilters) -> dict[str, Any]:
        from pyspark import StorageLevel
        from pyspark.sql import functions as F

        filtered_events_df = self.filter_by_interval(events_df, "created_at_ts", filters).persist(StorageLevel.MEMORY_AND_DISK)
        filtered_alerts_df = self.filter_by_interval(alerts_df, "created_at_ts", filters).persist(StorageLevel.MEMORY_AND_DISK)
        suspicious_events_df = self.build_suspicious_events_dataframe(filtered_events_df, filters.error_status_threshold).persist(
            StorageLevel.MEMORY_AND_DISK
        )

        try:
            total_events = filtered_events_df.count()
            total_alerts = filtered_alerts_df.count()
            error_events = filtered_events_df.where(F.col("status_code") >= F.lit(filters.error_status_threshold)).count()
            suspicious_events = suspicious_events_df.count()
            unique_suspicious_users = suspicious_events_df.where(F.col("user_id").isNotNull()).select("user_id").distinct().count()
            unique_suspicious_ips = suspicious_events_df.where(F.col("ip").isNotNull()).select("ip").distinct().count()
            resolved_granularity = self.resolve_granularity(filters)
            top_endpoints_rows = self.build_top_endpoints_table(filtered_events_df, filters)

            return {
                "engine": {
                    "name": "pyspark-security-analytics",
                    "mode": "pyspark-batch",
                    "note": "Snapshot consolidado com leitura JDBC no Spark e agregacoes executadas prioritariamente no engine do PySpark.",
                },
                "filters": {
                    "start_at": self.format_timestamp(filters.start_at),
                    "end_at": self.format_timestamp(filters.end_at),
                    "top_n": filters.top_n,
                    "timeline_granularity": resolved_granularity,
                    "error_status_threshold": filters.error_status_threshold,
                },
                "summary": {
                    "total_events": total_events,
                    "total_alerts": total_alerts,
                    "error_events": error_events,
                    "error_rate": self.safe_percentage(error_events, total_events),
                    "suspicious_events": suspicious_events,
                    "suspicious_rate": self.safe_percentage(suspicious_events, total_events),
                    "unique_suspicious_users": unique_suspicious_users,
                    "unique_suspicious_ips": unique_suspicious_ips,
                },
                "charts": {
                    "activity_timeline": self.build_activity_timeline(
                        filtered_events_df,
                        suspicious_events_df,
                        filtered_alerts_df,
                        filters,
                        resolved_granularity,
                    ),
                    "suspicious_event_breakdown": self.build_suspicious_event_breakdown(suspicious_events_df),
                    "top_endpoints": self.build_top_endpoints_chart(top_endpoints_rows),
                },
                "tables": {
                    "top_users": self.build_top_users_table(suspicious_events_df, filtered_alerts_df, users_df, filters.top_n),
                    "top_ips": self.build_top_ips_table(suspicious_events_df, filtered_alerts_df, filters.top_n),
                    "top_endpoints": top_endpoints_rows,
                },
                "generated_at": self.current_timestamp(),
            }
        finally:
            suspicious_events_df.unpersist()
            filtered_alerts_df.unpersist()
            filtered_events_df.unpersist()

    def filter_by_interval(self, dataframe: Any, column_name: str, filters: AnalyticsFilters) -> Any:
        from pyspark.sql import functions as F

        start_literal = F.lit(self.format_timestamp(filters.start_at)).cast("timestamp")
        end_literal = F.lit(self.format_timestamp(filters.end_at)).cast("timestamp")

        return dataframe.where((F.col(column_name) >= start_literal) & (F.col(column_name) <= end_literal))

    def build_suspicious_events_dataframe(self, events_df: Any, error_status_threshold: int) -> Any:
        from pyspark.sql import functions as F

        return events_df.where(
            F.col("event_type").isin(*SUSPICIOUS_EVENT_TYPES) | (F.col("status_code") >= F.lit(error_status_threshold))
        )

    def build_activity_timeline(
        self,
        events_df: Any,
        suspicious_events_df: Any,
        alerts_df: Any,
        filters: AnalyticsFilters,
        granularity: str,
    ) -> dict[str, Any]:
        bucket_format = "yyyy-MM-dd" if granularity == "day" else "yyyy-MM-dd HH:00:00"
        bucket_key_format = "%Y-%m-%d" if granularity == "day" else "%Y-%m-%d %H:00:00"
        label_format = "%d/%m" if granularity == "day" else "%d/%m %H:%M"

        events_map = self.collect_bucket_counts(events_df, bucket_format)
        suspicious_map = self.collect_bucket_counts(suspicious_events_df, bucket_format)
        alerts_map = self.collect_bucket_counts(alerts_df, bucket_format)

        bucket_start = (
            filters.start_at.replace(hour=0, minute=0, second=0)
            if granularity == "day"
            else filters.start_at.replace(minute=0, second=0)
        )
        bucket_end = (
            filters.end_at.replace(hour=0, minute=0, second=0)
            if granularity == "day"
            else filters.end_at.replace(minute=0, second=0)
        )
        step = timedelta(days=1) if granularity == "day" else timedelta(hours=1)

        labels: list[str] = []
        events_values: list[int] = []
        suspicious_values: list[int] = []
        alerts_values: list[int] = []
        cursor = bucket_start

        while cursor <= bucket_end:
            bucket_key = cursor.strftime(bucket_key_format)
            labels.append(cursor.strftime(label_format))
            events_values.append(int(events_map.get(bucket_key, 0)))
            suspicious_values.append(int(suspicious_map.get(bucket_key, 0)))
            alerts_values.append(int(alerts_map.get(bucket_key, 0)))
            cursor += step

        return {
            "labels": labels,
            "datasets": [
                {
                    "label": "Eventos",
                    "data": events_values,
                    "borderColor": "#f59e0b",
                    "backgroundColor": "rgba(245, 158, 11, 0.14)",
                    "tension": 0.35,
                    "fill": True,
                },
                {
                    "label": "Suspeitos",
                    "data": suspicious_values,
                    "borderColor": "#ef4444",
                    "backgroundColor": "rgba(239, 68, 68, 0.12)",
                    "tension": 0.35,
                    "fill": False,
                },
                {
                    "label": "Alertas",
                    "data": alerts_values,
                    "borderColor": "#0ea5e9",
                    "backgroundColor": "rgba(14, 165, 233, 0.12)",
                    "tension": 0.35,
                    "fill": False,
                },
            ],
        }

    def collect_bucket_counts(self, dataframe: Any, bucket_format: str) -> dict[str, int]:
        from pyspark.sql import functions as F

        rows = (
            dataframe.groupBy(F.date_format("created_at_ts", bucket_format).alias("bucket"))
            .agg(F.count("*").alias("aggregate"))
            .orderBy("bucket")
            .collect()
        )

        return {str(row["bucket"]): int(row["aggregate"]) for row in rows if row["bucket"] is not None}

    def build_suspicious_event_breakdown(self, suspicious_events_df: Any) -> dict[str, Any]:
        from pyspark.sql import functions as F

        rows = (
            suspicious_events_df.groupBy("event_type")
            .agg(F.count("*").alias("aggregate"))
            .orderBy(F.desc("aggregate"))
            .collect()
        )

        return {
            "labels": [str(row["event_type"]) for row in rows],
            "datasets": [
                {
                    "label": "Eventos suspeitos",
                    "data": [int(row["aggregate"]) for row in rows],
                    "backgroundColor": [
                        "#ef4444",
                        "#f59e0b",
                        "#0ea5e9",
                        "#10b981",
                        "#8b5cf6",
                    ],
                }
            ],
        }

    def build_top_endpoints_chart(self, rows: list[dict[str, Any]]) -> dict[str, Any]:
        return {
            "labels": [row["endpoint"] for row in rows],
            "datasets": [
                {
                    "label": "Hits",
                    "data": [row["hits"] for row in rows],
                    "backgroundColor": "#0ea5e9",
                }
            ],
        }

    def build_top_users_table(self, suspicious_events_df: Any, alerts_df: Any, users_df: Any, top_n: int) -> list[dict[str, Any]]:
        from pyspark.sql import functions as F

        event_scores_df = (
            suspicious_events_df.join(users_df, suspicious_events_df.user_id == users_df.id, "left")
            .select(
                F.coalesce(users_df.email, F.lit("Visitante")).alias("actor"),
                suspicious_events_df.created_at_ts.alias("observed_at_ts"),
                F.lit(1.0).alias("score_increment"),
                F.lit(1).alias("suspicious_events_increment"),
                F.lit(0).alias("alerts_increment"),
            )
        )

        alert_scores_df = (
            alerts_df.join(users_df, alerts_df.user_id == users_df.id, "left")
            .select(
                F.coalesce(users_df.email, F.lit("Visitante")).alias("actor"),
                alerts_df.created_at_ts.alias("observed_at_ts"),
                self.alert_weight_expression().alias("score_increment"),
                F.lit(0).alias("suspicious_events_increment"),
                F.lit(1).alias("alerts_increment"),
            )
        )

        return self.build_actor_ranking(event_scores_df.unionByName(alert_scores_df), top_n)

    def build_top_ips_table(self, suspicious_events_df: Any, alerts_df: Any, top_n: int) -> list[dict[str, Any]]:
        from pyspark.sql import functions as F

        event_scores_df = suspicious_events_df.select(
            F.coalesce(F.col("ip"), F.lit("sem-ip")).alias("actor"),
            F.col("created_at_ts").alias("observed_at_ts"),
            F.lit(1.0).alias("score_increment"),
            F.lit(1).alias("suspicious_events_increment"),
            F.lit(0).alias("alerts_increment"),
        )

        alert_scores_df = alerts_df.select(
            F.coalesce(F.col("ip"), F.lit("sem-ip")).alias("actor"),
            F.col("created_at_ts").alias("observed_at_ts"),
            self.alert_weight_expression().alias("score_increment"),
            F.lit(0).alias("suspicious_events_increment"),
            F.lit(1).alias("alerts_increment"),
        )

        return self.build_actor_ranking(event_scores_df.unionByName(alert_scores_df), top_n)

    def build_actor_ranking(self, scores_df: Any, top_n: int) -> list[dict[str, Any]]:
        from pyspark.sql import functions as F

        rows = (
            scores_df.groupBy("actor")
            .agg(
                F.sum("suspicious_events_increment").alias("suspicious_events"),
                F.sum("alerts_increment").alias("alerts"),
                F.sum("score_increment").alias("score"),
                F.max("observed_at_ts").alias("last_seen"),
            )
            .orderBy(F.desc("score"), F.desc("suspicious_events"), F.desc("alerts"))
            .limit(top_n)
            .collect()
        )

        return [
            {
                "label": str(row["actor"]),
                "suspicious_events": int(row["suspicious_events"]),
                "alerts": int(row["alerts"]),
                "score": round(float(row["score"]), 2),
                "last_seen": self.format_nullable_timestamp(row["last_seen"]),
            }
            for row in rows
        ]

    def build_top_endpoints_table(self, events_df: Any, filters: AnalyticsFilters) -> list[dict[str, Any]]:
        from pyspark.sql import functions as F

        suspicious_expression = F.when(
            F.col("event_type").isin(*SUSPICIOUS_EVENT_TYPES) | (F.col("status_code") >= F.lit(filters.error_status_threshold)),
            F.lit(1),
        ).otherwise(F.lit(0))
        error_expression = F.when(F.col("status_code") >= F.lit(filters.error_status_threshold), F.lit(1)).otherwise(F.lit(0))

        rows = (
            events_df.select(
                F.coalesce(F.col("endpoint"), F.lit("(sem endpoint)")).alias("endpoint_label"),
                F.col("created_at_ts"),
                suspicious_expression.alias("is_suspicious"),
                error_expression.alias("is_error"),
            )
            .groupBy("endpoint_label")
            .agg(
                F.count("*").alias("hits"),
                F.sum("is_suspicious").alias("suspicious_hits"),
                F.sum("is_error").alias("error_hits"),
                F.max("created_at_ts").alias("last_seen"),
            )
            .orderBy(F.desc("hits"))
            .limit(filters.top_n)
            .collect()
        )

        return [
            {
                "endpoint": str(row["endpoint_label"]),
                "hits": int(row["hits"]),
                "suspicious_hits": int(row["suspicious_hits"]),
                "error_hits": int(row["error_hits"]),
                "last_seen": self.format_nullable_timestamp(row["last_seen"]),
            }
            for row in rows
        ]

    def alert_weight_expression(self) -> Any:
        from pyspark.sql import functions as F

        return (
            F.when(F.col("severity") == "critical", F.lit(3.0))
            .when(F.col("severity") == "high", F.lit(2.0))
            .when(F.col("severity") == "medium", F.lit(1.5))
            .otherwise(F.lit(1.0))
        )

    def connect(self) -> sqlite3.Connection:
        connection = sqlite3.connect(self.db_path)
        connection.row_factory = sqlite3.Row
        connection.execute("PRAGMA journal_mode=WAL;")
        connection.execute("PRAGMA busy_timeout = 5000;")
        return connection

    def persist_snapshot(self, payload: dict[str, Any], filters: AnalyticsFilters) -> None:
        with self.connect() as connection:
            connection.execute(
                """
                DELETE FROM security_metrics
                WHERE metric_type = ? AND metric_key = ?
                """,
                (SNAPSHOT_TYPE, SNAPSHOT_KEY),
            )
            connection.execute(
                """
                INSERT INTO security_metrics (
                    metric_type,
                    metric_key,
                    metric_value,
                    period_start,
                    period_end,
                    metadata,
                    created_at
                ) VALUES (?, ?, ?, ?, ?, ?, ?)
                """,
                (
                    SNAPSHOT_TYPE,
                    SNAPSHOT_KEY,
                    float(payload["summary"]["total_events"]),
                    self.format_timestamp(filters.start_at),
                    self.format_timestamp(filters.end_at),
                    json.dumps(payload, ensure_ascii=False),
                    self.current_timestamp(),
                ),
            )
            connection.commit()

    def resolve_granularity(self, filters: AnalyticsFilters) -> str:
        if filters.timeline_granularity in {"hour", "day"}:
            return filters.timeline_granularity

        return "day" if (filters.end_at - filters.start_at) > timedelta(hours=48) else "hour"

    def safe_percentage(self, portion: int, total: int) -> float:
        if total == 0:
            return 0.0

        return round((portion / total) * 100, 2)

    def current_timestamp(self) -> str:
        return datetime.now(APP_TIMEZONE).strftime("%Y-%m-%d %H:%M:%S")

    def format_timestamp(self, value: datetime) -> str:
        return value.strftime("%Y-%m-%d %H:%M:%S")

    def format_nullable_timestamp(self, value: datetime | None) -> str | None:
        if value is None:
            return None

        return self.format_timestamp(value)


def parse_datetime(value: str) -> datetime:
    normalized = value.strip()

    for pattern in ("%Y-%m-%d %H:%M:%S", "%Y-%m-%d %H:%M", "%Y-%m-%dT%H:%M:%S", "%Y-%m-%dT%H:%M"):
        try:
            return datetime.strptime(normalized, pattern)
        except ValueError:
            continue

    raise argparse.ArgumentTypeError(
        "Use um formato de data valido, por exemplo '2026-05-13 18:00' ou '2026-05-13 18:00:00'."
    )


def build_default_filters() -> AnalyticsFilters:
    end_at = datetime.now(APP_TIMEZONE).replace(second=59, microsecond=0, tzinfo=None)
    start_at = end_at - timedelta(days=1)

    return AnalyticsFilters(
        start_at=start_at.replace(second=0),
        end_at=end_at,
    )


def parse_args() -> argparse.Namespace:
    defaults = build_default_filters()
    parser = argparse.ArgumentParser(
        description="Gera o snapshot consolidado de metricas de seguranca com PySpark e persiste o resultado em security_metrics."
    )
    parser.add_argument("--db-path", type=Path, default=DEFAULT_DB_PATH, help="Caminho para o SQLite compartilhado.")
    parser.add_argument(
        "--sqlite-jdbc-jar",
        type=Path,
        default=None,
        help="Caminho para o sqlite-jdbc.jar usado pelo Spark na leitura JDBC.",
    )
    parser.add_argument(
        "--start-at",
        type=parse_datetime,
        default=defaults.start_at,
        help="Inicio do intervalo no formato 'YYYY-MM-DD HH:MM[:SS]'.",
    )
    parser.add_argument(
        "--end-at",
        type=parse_datetime,
        default=defaults.end_at,
        help="Fim do intervalo no formato 'YYYY-MM-DD HH:MM[:SS]'.",
    )
    parser.add_argument("--top-n", type=int, default=5, help="Quantidade maxima de itens nos rankings.")
    parser.add_argument(
        "--timeline-granularity",
        choices=("auto", "hour", "day"),
        default="auto",
        help="Granularidade do grafico temporal.",
    )
    parser.add_argument(
        "--error-status-threshold",
        choices=(400, 500),
        type=int,
        default=400,
        help="Limiar minimo para considerar um evento como erro HTTP.",
    )
    parser.add_argument("--spark-master", default="local[*]", help="Spark master a ser usado pelo job.")
    parser.add_argument("--spark-app-name", default="SecurityAnalyticsBatch", help="Nome da aplicacao Spark.")
    parser.add_argument(
        "--dry-run",
        action="store_true",
        help="Calcula o snapshot mas nao grava nada em security_metrics.",
    )
    parser.add_argument(
        "--print-json",
        action="store_true",
        help="Imprime o payload completo em JSON apos o processamento.",
    )

    return parser.parse_args()


def normalize_filters(args: argparse.Namespace) -> AnalyticsFilters:
    if args.end_at <= args.start_at:
        raise ValueError("O fim do intervalo precisa ser posterior ao inicio.")

    top_n = max(3, min(10, int(args.top_n)))

    return AnalyticsFilters(
        start_at=args.start_at.replace(second=0, microsecond=0),
        end_at=args.end_at.replace(second=59, microsecond=0),
        top_n=top_n,
        timeline_granularity=args.timeline_granularity,
        error_status_threshold=int(args.error_status_threshold),
    )


def main() -> None:
    args = parse_args()
    filters = normalize_filters(args)
    processor = PySparkAnalyticsProcessor(
        db_path=args.db_path,
        spark_master=args.spark_master,
        spark_app_name=args.spark_app_name,
        sqlite_jdbc_jar=args.sqlite_jdbc_jar,
    )

    payload = processor.run(filters, persist=not args.dry_run)

    print("[pyspark-analytics] snapshot gerado")
    print(f"[pyspark-analytics] intervalo: {processor.format_timestamp(filters.start_at)} -> {processor.format_timestamp(filters.end_at)}")
    print(f"[pyspark-analytics] eventos: {payload['summary']['total_events']}")
    print(f"[pyspark-analytics] suspeitos: {payload['summary']['suspicious_events']}")
    print(f"[pyspark-analytics] alertas: {payload['summary']['total_alerts']}")
    print(f"[pyspark-analytics] persistido: {'nao' if args.dry_run else 'sim'}")

    if args.print_json:
        print(json.dumps(payload, indent=2, ensure_ascii=False))


if __name__ == "__main__":
    main()
