from __future__ import annotations

import argparse
import json
import socket
import time
from dataclasses import dataclass
from pathlib import Path

from enix_gateway import EnixSignalProviderGateway, GatewayConfig, GatewayError
from mt4_provider_bridge import BridgeConfig, MT4ReadOnlyFileBridge
from provider_relay_core import AtomicRelayLedger, RelayConfig

VERSION = '2.1.0-mt4-read-only-provider-bridge'
READ_ONLY = True


@dataclass(frozen=True)
class Config:
    base_url: str
    token: str
    secret: str
    relay_id: str
    snapshot_file: Path
    ledger_file: Path
    expected_login: int = 0
    poll_seconds: int = 3
    timeout_seconds: int = 20
    snapshot_max_age_seconds: int = 15
    emit_existing_positions: bool = False

    @classmethod
    def load(cls, path: Path) -> 'Config':
        data = json.loads(path.read_text(encoding='utf-8'))
        return cls(str(data['base_url']), str(data['token']), str(data['secret']), str(data['relay_id']), Path(data['snapshot_file']), Path(data.get('ledger_file', 'data/mt4-provider-relay-ledger.json')), int(data.get('expected_login', 0)), max(1, int(data.get('poll_seconds', 3))), max(1, int(data.get('timeout_seconds', 20))), max(1, int(data.get('snapshot_max_age_seconds', 15))), bool(data.get('emit_existing_positions', False)))


def run_once(config: Config) -> int:
    gateway = EnixSignalProviderGateway(GatewayConfig(config.base_url, config.token, config.secret, config.timeout_seconds))
    ledger = AtomicRelayLedger(RelayConfig(config.ledger_file, config.relay_id, config.emit_existing_positions))
    bridge = MT4ReadOnlyFileBridge(BridgeConfig(config.snapshot_file, config.snapshot_max_age_seconds, expected_login=config.expected_login))
    terminal = bridge.identity()
    gateway.heartbeat({'hostname': socket.gethostname(), 'source_version': VERSION, 'relay_id': config.relay_id, **terminal, **ledger.state()})
    ledger.observe(bridge.positions())
    return ledger.flush(gateway.event)


def main() -> int:
    parser = argparse.ArgumentParser(description='Enix Platform Signals MT4 read-only provider bridge. It observes positions and never sends broker orders.')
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
            print(f'provider bridge error: {exc}', flush=True)
        time.sleep(config.poll_seconds)


if __name__ == '__main__':
    raise SystemExit(main())
