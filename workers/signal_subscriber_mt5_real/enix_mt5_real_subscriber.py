from __future__ import annotations

import argparse
import json
import socket
import time
from dataclasses import dataclass
from pathlib import Path
from typing import Any, Dict

import MetaTrader5 as mt5

from enix_gateway import EnixSignalRealGateway, GatewayConfig, GatewayError
from mt5_real_driver import AtomicTicketLedger, MT5RealDriver

VERSION = "2.1.0-mt5-real-terminal"
EXECUTION_MODE = "real_terminal"
REAL_MONEY_ENABLED = True


@dataclass(frozen=True)
class Config:
    base_url: str
    token: str
    secret: str
    ledger_file: Path
    expected_login: int
    poll_seconds: int = 5
    timeout_seconds: int = 20
    reconcile_seconds: int = 30
    deviation: int = 20
    magic: int = 790079

    @classmethod
    def load(cls, path: Path) -> "Config":
        data = json.loads(path.read_text(encoding="utf-8"))
        expected_login = int(data.get("expected_login", 0))
        if expected_login <= 0:
            raise RuntimeError("expected_login is mandatory for real-copy")
        return cls(
            str(data["base_url"]), str(data["token"]), str(data["secret"]),
            Path(data.get("ledger_file", "data/mt5-real-ticket-ledger.json")), expected_login,
            max(1, int(data.get("poll_seconds", 5))), max(1, int(data.get("timeout_seconds", 20))),
            max(5, int(data.get("reconcile_seconds", 30))), max(0, int(data.get("deviation", 20))),
            int(data.get("magic", 790079)),
        )


def identity(driver: MT5RealDriver) -> Dict[str, Any]:
    terminal = driver.assert_real_ready()
    return {
        "hostname": socket.gethostname(), "agent_version": VERSION,
        "execution_mode": EXECUTION_MODE, "terminal_platform": "mt5",
        "real_account_verified": True, "real_money_enabled": True,
        "account_masked": terminal.account_masked, "server_masked": terminal.server_masked,
    }


def run_once(config: Config) -> bool:
    gateway = EnixSignalRealGateway(GatewayConfig(config.base_url, config.token, config.secret, config.timeout_seconds))
    driver = MT5RealDriver(mt5, AtomicTicketLedger(config.ledger_file), config.expected_login, config.deviation, config.magic)
    driver.initialize()
    try:
        agent = identity(driver)
        gateway.heartbeat(agent)
        job = gateway.claim(agent)
        job_id = int(job.get("job_id", 0) or 0)
        if job_id <= 0:
            gateway.reconcile(driver.state(), agent)
            return False
        try:
            result = driver.execute(job)
            gateway.submit(job_id, result, agent)
            gateway.reconcile(driver.state(), agent)
        except Exception as exc:  # noqa: BLE001
            gateway.fail(job_id, str(exc), agent)
            raise
        return True
    finally:
        driver.shutdown()


def main() -> int:
    parser = argparse.ArgumentParser(description="Enix Platform Signals MT5 controlled real-copy terminal agent. Use only on your own account and VPS.")
    parser.add_argument("--config", default="config.json")
    parser.add_argument("--once", action="store_true")
    args = parser.parse_args()
    config = Config.load(Path(args.config))
    if args.once:
        run_once(config)
        return 0
    while True:
        try:
            run_once(config)
        except GatewayError as exc:
            print(f"gateway error: {exc}", flush=True)
        except Exception as exc:  # noqa: BLE001
            print(f"agent error: {exc}", flush=True)
        time.sleep(config.poll_seconds)


if __name__ == "__main__":
    raise SystemExit(main())
