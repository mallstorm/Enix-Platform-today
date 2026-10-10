#!/usr/bin/env python3
"""Enix Platform MT4 Bridge Collector 2.1.0.

Read-only bridge: reads an atomic JSON snapshot produced by the MQL4 bridge and
submits it to the Enix Platform Live/Auto Gateway. It never sends trading commands.
"""
from __future__ import annotations

import argparse
from datetime import datetime, timezone
import json
import logging
from logging.handlers import RotatingFileHandler
import platform
from pathlib import Path
import socket
import sys
import time
from typing import Any, Dict, Optional

from enix_gateway import EnixGatewayClient, GatewayConfig, GatewayError

VERSION = "2.1.0"
MAX_SNAPSHOT_BYTES = 2 * 1024 * 1024


def load_config(path: str) -> Dict[str, Any]:
    config_path = Path(path)
    if not config_path.is_file():
        raise RuntimeError(f"Файл конфигурации не найден: {config_path}")
    payload = json.loads(config_path.read_text(encoding="utf-8-sig"))
    if not isinstance(payload, dict):
        raise RuntimeError("Конфигурация должна быть JSON-объектом")
    return payload


def configure_logging(config: Dict[str, Any]) -> None:
    level_name = str(config.get("log_level") or "INFO").upper()
    level = getattr(logging, level_name, logging.INFO)
    handlers: list[logging.Handler] = [logging.StreamHandler()]
    log_file = str(config.get("log_file") or "").strip()
    if log_file:
        path = Path(log_file)
        path.parent.mkdir(parents=True, exist_ok=True)
        handlers.append(RotatingFileHandler(
            path,
            maxBytes=max(256 * 1024, int(config.get("log_max_bytes") or 2 * 1024 * 1024)),
            backupCount=max(1, min(20, int(config.get("log_backup_count") or 5))),
            encoding="utf-8",
        ))
    logging.basicConfig(level=level, format="%(asctime)s %(levelname)s %(message)s", handlers=handlers, force=True)


def worker_metadata(config: Dict[str, Any]) -> Dict[str, Any]:
    return {
        "platforms": ["mt4"],
        "driver": "mt4_bridge",
        "collector_version": VERSION,
        "hostname": str(config.get("hostname") or socket.gethostname())[:191],
        "capabilities": ["snapshot_file", "positions", "orders", "deals", "cash_flows", "atomic_json", "read_only"],
        "runtime": f"Python {platform.python_version()}",
    }


def make_gateway(config: Dict[str, Any]) -> EnixGatewayClient:
    return EnixGatewayClient(GatewayConfig(
        base_url=str(config.get("base_url") or ""),
        worker_token=str(config.get("worker_token") or ""),
        worker_secret=str(config.get("worker_secret") or ""),
        timeout_seconds=int(config.get("request_timeout_seconds") or 30),
        allow_insecure_http=bool(config.get("allow_insecure_http") or False),
        user_agent=f"Enix Platform-MT4-Bridge-Collector/{VERSION}",
    ))


def _parse_snapshot_time(payload: Dict[str, Any]) -> Optional[float]:
    raw = payload.get("captured_at") or dict(payload.get("snapshot") or {}).get("captured_at")
    if isinstance(raw, (int, float)):
        return float(raw)
    text = str(raw or "").strip()
    if not text:
        raw_timestamp = dict(payload.get("snapshot") or {}).get("timestamp")
        try:
            return float(raw_timestamp) if raw_timestamp else None
        except (TypeError, ValueError):
            return None
    for fmt in ("%Y-%m-%d %H:%M:%S", "%Y.%m.%d %H:%M:%S", "%Y-%m-%dT%H:%M:%S", "%Y-%m-%dT%H:%M:%S%z"):
        try:
            parsed = datetime.strptime(text, fmt)
            if parsed.tzinfo is None:
                parsed = parsed.replace(tzinfo=timezone.utc)
            return parsed.timestamp()
        except ValueError:
            continue
    return None


def read_snapshot(snapshot_file: str, max_age_seconds: int = 180, stable_delay_ms: int = 80) -> Dict[str, Any]:
    path = Path(snapshot_file)
    if not path.is_file():
        raise RuntimeError(f"Файл snapshot не найден: {path}")
    first = path.stat()
    if first.st_size <= 0:
        raise RuntimeError("Файл snapshot пуст")
    if first.st_size > MAX_SNAPSHOT_BYTES:
        raise RuntimeError("Файл snapshot превышает 2 МБ")
    time.sleep(max(0, min(1000, int(stable_delay_ms))) / 1000)
    second = path.stat()
    if first.st_size != second.st_size or first.st_mtime_ns != second.st_mtime_ns:
        raise RuntimeError("Файл snapshot ещё обновляется; повторите чтение")
    try:
        payload = json.loads(path.read_text(encoding="utf-8-sig"))
    except json.JSONDecodeError as exc:
        raise RuntimeError(f"Файл snapshot содержит некорректный JSON: {exc}") from exc
    if not isinstance(payload, dict):
        raise RuntimeError("Snapshot должен быть JSON-объектом")
    captured = _parse_snapshot_time(payload) or second.st_mtime
    if max_age_seconds > 0 and time.time() - captured > max_age_seconds:
        raise RuntimeError(f"Snapshot устарел более чем на {max_age_seconds} сек.")
    return payload


def validate_snapshot(payload: Dict[str, Any], job: Dict[str, Any]) -> Dict[str, Any]:
    if str(payload.get("platform") or "mt4").lower() != "mt4":
        raise RuntimeError("MT4 bridge получил snapshot другой платформы")
    payload["platform"] = "mt4"
    if payload.get("read_only_verified") is not True:
        raise RuntimeError("MT4 terminal не подтвердил read-only режим. Войдите с инвестиционным паролем, а не master password")
    account = payload.get("account")
    if not isinstance(account, dict):
        raise RuntimeError("В snapshot отсутствует объект account")
    expected_account = dict(job.get("account") or {})
    expected_login = str(expected_account.get("login") or "").strip()
    actual_login = str(account.get("login") or "").strip()
    if not actual_login:
        raise RuntimeError("В snapshot отсутствует номер счёта")
    if expected_login and actual_login != expected_login:
        raise RuntimeError("Номер счёта MT4 snapshot не совпадает с выданным заданием")
    broker = dict(job.get("broker") or {})
    expected_server = str(broker.get("server") or "").strip().lower()
    actual_server = str(account.get("server") or "").strip().lower()
    if expected_server and actual_server and actual_server != expected_server:
        raise RuntimeError("Торговый сервер MT4 snapshot не совпадает с выданным заданием")
    if not isinstance(payload.get("snapshot"), dict):
        raise RuntimeError("В snapshot отсутствует объект snapshot")
    for key in ("positions", "orders", "deals", "cash_flows"):
        value = payload.get(key, [])
        if not isinstance(value, list):
            raise RuntimeError(f"Поле {key} должно быть JSON-массивом")
        payload[key] = value
    return payload


def run_once(config: Dict[str, Any], gateway: Optional[EnixGatewayClient] = None) -> str:
    client = gateway or make_gateway(config)
    job = client.claim(worker_metadata(config))
    job_id = int(job.get("job_id") or 0)
    if job_id <= 0:
        logging.info("Нет доступных MT4 Live/Auto заданий; heartbeat отправлен")
        return "idle"
    try:
        payload = read_snapshot(
            str(config.get("snapshot_file") or ""),
            max_age_seconds=max(0, int(config.get("max_snapshot_age_seconds") or 180)),
            stable_delay_ms=max(0, int(config.get("stable_read_delay_ms") or 80)),
        )
        payload = validate_snapshot(payload, job)
        result = client.submit(job_id, payload)
        logging.info("MT4 задание %s отправлено: %s", job_id, result)
        return "submitted"
    except (GatewayError, RuntimeError, ValueError, OSError) as exc:
        logging.error("Ошибка MT4 задания %s: %s", job_id, exc)
        try:
            client.fail(job_id, str(exc), {
                "driver": "mt4_bridge",
                "collector_version": VERSION,
                "hostname": str(config.get("hostname") or socket.gethostname())[:191],
            })
        except GatewayError as report_exc:
            logging.error("Не удалось отправить отчёт об ошибке MT4: %s", report_exc)
        return "failed"


def main() -> int:
    parser = argparse.ArgumentParser(description="Enix Platform MT4 Bridge Collector")
    parser.add_argument("--config", default="config.json", help="Путь к config.json")
    parser.add_argument("--once", action="store_true", help="Выполнить один цикл и завершиться")
    args = parser.parse_args()
    try:
        config = load_config(args.config)
        configure_logging(config)
        poll_seconds = min(300, max(5, int(config.get("poll_seconds") or 15)))
        max_retry_seconds = min(900, max(poll_seconds, int(config.get("max_retry_seconds") or 120)))
        retry_seconds = poll_seconds
        while True:
            try:
                status = run_once(config)
                retry_seconds = poll_seconds if status != "failed" else min(max_retry_seconds, max(poll_seconds, retry_seconds * 2))
            except (GatewayError, RuntimeError, ValueError, OSError) as exc:
                logging.error("Ошибка цикла MT4 collector: %s", exc)
                retry_seconds = min(max_retry_seconds, max(poll_seconds, retry_seconds * 2))
            if args.once:
                return 0
            time.sleep(retry_seconds)
    except KeyboardInterrupt:
        return 0
    except Exception as exc:  # startup diagnostics only
        logging.basicConfig(level=logging.INFO, format="%(asctime)s %(levelname)s %(message)s")
        logging.error("MT4 collector остановлен: %s", exc)
        return 1


if __name__ == "__main__":
    sys.exit(main())
