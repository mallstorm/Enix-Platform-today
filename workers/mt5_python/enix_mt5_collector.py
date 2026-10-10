#!/usr/bin/env python3
"""Enix Platform MT5 Python Collector: secure read-only Live/Auto worker."""
from __future__ import annotations

import argparse
import json
import logging
import platform
import socket
import sys
import time
from pathlib import Path
from typing import Any, Dict

from enix_gateway import EnixGatewayClient, GatewayConfig, GatewayError
from mt5_driver import MT5DriverError, MT5ReadOnlyDriver

VERSION = "2.1.0"


def load_config(path: str) -> Dict[str, Any]:
    config_path = Path(path)
    if not config_path.is_file():
        raise RuntimeError(f"Файл конфигурации не найден: {config_path}")
    payload = json.loads(config_path.read_text(encoding="utf-8"))
    if not isinstance(payload, dict):
        raise RuntimeError("Конфигурация должна быть JSON-объектом")
    return payload


def worker_metadata(config: Dict[str, Any]) -> Dict[str, Any]:
    return {
        "platforms": ["mt5"],
        "driver": "mt5_python",
        "collector_version": VERSION,
        "hostname": str(config.get("hostname") or socket.gethostname())[:191],
        "capabilities": ["account_info", "positions", "orders", "deals", "cash_flows", "read_only", "terminal_ping"],
        "runtime": f"Python {platform.python_version()}",
    }


def run_once(config: Dict[str, Any]) -> bool:
    gateway = EnixGatewayClient(GatewayConfig(
        base_url=str(config.get("base_url") or ""),
        worker_token=str(config.get("worker_token") or ""),
        worker_secret=str(config.get("worker_secret") or ""),
        timeout_seconds=int(config.get("request_timeout_seconds") or 30),
        allow_insecure_http=bool(config.get("allow_insecure_http") or False),
    ))
    job = gateway.claim(worker_metadata(config))
    job_id = int(job.get("job_id") or 0)
    if job_id <= 0:
        logging.info("Нет доступных MT5 Live/Auto заданий")
        return False
    try:
        driver = MT5ReadOnlyDriver(
            terminal_path=str(config.get("terminal_path") or ""),
            history_days=int(config.get("history_days") or 365),
        )
        payload = driver.collect(dict(job.get("account") or {}), dict(job.get("broker") or {}))
        result = gateway.submit(job_id, payload)
        logging.info("Задание %s отправлено: %s", job_id, result)
        return True
    except (MT5DriverError, GatewayError, RuntimeError, ValueError) as exc:
        logging.error("Ошибка задания %s: %s", job_id, exc)
        try:
            gateway.fail(job_id, str(exc), {"driver": "mt5_python", "collector_version": VERSION})
        except GatewayError as report_exc:
            logging.error("Не удалось отправить отчёт об ошибке: %s", report_exc)
        return False


def main() -> int:
    parser = argparse.ArgumentParser(description="Enix Platform MT5 Python Collector")
    parser.add_argument("--config", default="config.json", help="Путь к config.json")
    parser.add_argument("--once", action="store_true", help="Выполнить один цикл и завершиться")
    args = parser.parse_args()
    logging.basicConfig(level=logging.INFO, format="%(asctime)s %(levelname)s %(message)s")
    try:
        config = load_config(args.config)
        poll_seconds = min(300, max(5, int(config.get("poll_seconds") or 15)))
        while True:
            run_once(config)
            if args.once:
                return 0
            time.sleep(poll_seconds)
    except KeyboardInterrupt:
        return 0
    except Exception as exc:  # startup diagnostics only
        logging.error("Collector остановлен: %s", exc)
        return 1


if __name__ == "__main__":
    sys.exit(main())
