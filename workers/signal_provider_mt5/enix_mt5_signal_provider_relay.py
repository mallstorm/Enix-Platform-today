from __future__ import annotations

import argparse
import json
import socket
import time
from dataclasses import dataclass
from pathlib import Path

import MetaTrader5 as mt5

from enix_gateway import EnixSignalProviderGateway, GatewayConfig, GatewayError
from mt5_read_only_provider import MT5ReadOnlyProvider
from provider_relay_core import AtomicRelayLedger, RelayConfig

VERSION = '2.1.0-mt5-read-only-provider-relay'
READ_ONLY = True


@dataclass(frozen=True)
class Config:
    base_url: str
    token: str
    secret: str
    relay_id: str
    ledger_file: Path
    expected_login: int = 0
    poll_seconds: int = 3
    timeout_seconds: int = 20
    emit_existing_positions: bool = False

    @classmethod
    def load(cls, path: Path) -> 'Config':
        data = json.loads(path.read_text(encoding='utf-8'))
        return cls(str(data['base_url']), str(data['token']), str(data['secret']), str(data['relay_id']), Path(data.get('ledger_file', 'data/mt5-provider-relay-ledger.json')), int(data.get('expected_login', 0)), max(1, int(data.get('poll_seconds', 3))), max(1, int(data.get('timeout_seconds', 20))), bool(data.get('emit_existing_positions', False)))


def run_once(config: Config) -> int:
    gateway = EnixSignalProviderGateway(GatewayConfig(config.base_url, config.token, config.secret, config.timeout_seconds))
    ledger = AtomicRelayLedger(RelayConfig(config.ledger_file, config.relay_id, config.emit_existing_positions))
    driver = MT5ReadOnlyProvider(mt5, config.expected_login)
    driver.initialize()
    try:
        terminal = driver.identity()
        gateway.heartbeat({'hostname': socket.gethostname(), 'source_version': VERSION, 'relay_id': config.relay_id, 'terminal_platform': 'mt5', 'account_masked': terminal.account_masked, 'server_masked': terminal.server_masked, 'read_only': True, **ledger.state()})
        ledger.observe(driver.positions())
        return ledger.flush(gateway.event)
    finally:
        driver.shutdown()


def main() -> int:
    parser = argparse.ArgumentParser(description='Enix Platform Signals MT5 read-only provider relay. It observes positions and never sends broker orders.')
    parser.add_argument('--config', default='config.json')
    parser.add_argument('--once', action='store_true')
    args = parser.parse_args()
    config = Config.load(Path(args.config))
    if args.once:
        run_once(config)
        return 0
    while True:
        try:
            run_once(config)
        except GatewayError as exc:
            print(f'gateway error: {exc}', flush=True)
        except Exception as exc:  # noqa: BLE001
            print(f'provider relay error: {exc}', flush=True)
        time.sleep(config.poll_seconds)


if __name__ == '__main__':
    raise SystemExit(main())
