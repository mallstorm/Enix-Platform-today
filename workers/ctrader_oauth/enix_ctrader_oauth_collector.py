#!/usr/bin/env python3
"""Enix Platform cTrader OAuth Collector: separate secure read-only worker."""
from __future__ import annotations

import argparse
import json
import logging
import platform
import socket
import subprocess
import sys
import tempfile
import time
from pathlib import Path
from typing import Any, Dict

from enix_gateway import EnixCTraderGatewayClient, GatewayConfig, GatewayError

VERSION = "2.1.0"


def load_config(path: str) -> Dict[str, Any]:
    payload = json.loads(Path(path).read_text(encoding="utf-8"))
    if not isinstance(payload, dict):
        raise RuntimeError("Конфигурация должна быть JSON-объектом")
    return payload


def metadata(config: Dict[str, Any]) -> Dict[str, Any]:
    return {"driver": "ctrader_oauth", "collector_version": VERSION, "hostname": str(config.get("hostname") or socket.gethostname())[:191], "runtime": f"Python {platform.python_version()}", "capabilities": ["oauth_accounts", "positions", "orders", "deals", "cash_flows", "read_only"]}


def collect_with_subprocess(job: Dict[str, Any], config: Dict[str, Any]) -> Dict[str, Any]:
    script = Path(__file__).with_name("ctrader_open_api_session.py")
    timeout = max(20, min(900, int(config.get("session_timeout_seconds") or 240)))
    with tempfile.TemporaryDirectory(prefix="enix-platform-ctrader-") as folder:
        job_file = Path(folder) / "job.json"
        out_file = Path(folder) / "snapshot.json"
        job_file.write_text(json.dumps(job, ensure_ascii=False, separators=(",", ":")), encoding="utf-8")
        process = subprocess.run([sys.executable, str(script), "--job", str(job_file), "--output", str(out_file)], text=True, capture_output=True, timeout=timeout, check=False)
        if process.returncode != 0:
            raise RuntimeError((process.stderr or process.stdout or "cTrader session завершилась с ошибкой")[:1000])
        payload = json.loads(out_file.read_text(encoding="utf-8"))
        if not isinstance(payload, dict):
            raise RuntimeError("cTrader session вернула неожиданный JSON")
        return payload


def run_once(config: Dict[str, Any]) -> bool:
    gateway = EnixCTraderGatewayClient(GatewayConfig(base_url=str(config.get("base_url") or ""), worker_token=str(config.get("worker_token") or ""), worker_secret=str(config.get("worker_secret") or ""), timeout_seconds=int(config.get("request_timeout_seconds") or 30), allow_insecure_http=bool(config.get("allow_insecure_http") or False)))
    job = gateway.claim(metadata(config))
    job_id = int(job.get("job_id") or 0)
    if job_id <= 0:
        logging.info("Нет доступных заданий cTrader OAuth")
        return False
    try:
        result = gateway.submit(job_id, collect_with_subprocess(job, config))
        logging.info("Задание cTrader %s принято: %s", job_id, result)
        return True
    except (RuntimeError, GatewayError, ValueError, subprocess.TimeoutExpired) as exc:
        logging.error("Ошибка задания cTrader %s: %s", job_id, exc)
        try:
            gateway.fail(job_id, str(exc), {"driver": "ctrader_oauth", "collector_version": VERSION})
        except GatewayError as report_error:
            logging.error("Не удалось отправить fail: %s", report_error)
        return False


def main() -> int:
    parser = argparse.ArgumentParser(description="Enix Platform cTrader OAuth Collector")
    parser.add_argument("--config", default="config.json")
    parser.add_argument("--once", action="store_true")
    args = parser.parse_args()
    logging.basicConfig(level=logging.INFO, format="%(asctime)s %(levelname)s %(message)s")
    try:
        config = load_config(args.config)
        poll = min(300, max(5, int(config.get("poll_seconds") or 15)))
        while True:
            run_once(config)
            if args.once:
                return 0
            time.sleep(poll)
    except KeyboardInterrupt:
        return 0
    except Exception as exc:
        logging.error("Collector остановлен: %s", exc)
        return 1


if __name__ == "__main__":
    raise SystemExit(main())
