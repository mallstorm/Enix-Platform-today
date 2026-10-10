from __future__ import annotations

import argparse
import json
import socket
import time
from dataclasses import dataclass
from pathlib import Path
from typing import Any, Dict

from enix_gateway import EnixSignalRealGateway, GatewayConfig, GatewayError
from mt4_real_bridge import BridgeConfig, MT4RealFileBridge

VERSION = '2.1.0-mt4-real-terminal-bridge'
EXECUTION_MODE = 'real_terminal'
REAL_MONEY_ENABLED = True


@dataclass(frozen=True)
class Config:
    base_url: str
    token: str
    secret: str
    command_file: Path
    result_file: Path
    state_file: Path
    poll_seconds: int = 5
    timeout_seconds: int = 20
    result_timeout_seconds: int = 20

    @classmethod
    def load(cls, path: Path) -> 'Config':
        data = json.loads(path.read_text(encoding='utf-8'))
        return cls(str(data['base_url']), str(data['token']), str(data['secret']), Path(data['command_file']), Path(data['result_file']), Path(data['state_file']), max(1, int(data.get('poll_seconds', 5))), max(1, int(data.get('timeout_seconds', 20))), max(1, int(data.get('result_timeout_seconds', 20))))


def identity(bridge: MT4RealFileBridge) -> Dict[str, Any]:
    data = bridge.identity()
    data.update({'hostname': socket.gethostname(), 'agent_version': VERSION})
    return data


def run_once(config: Config) -> bool:
    gateway = EnixSignalRealGateway(GatewayConfig(config.base_url, config.token, config.secret, config.timeout_seconds))
    bridge = MT4RealFileBridge(BridgeConfig(config.command_file, config.result_file, config.state_file, config.result_timeout_seconds))
    agent = identity(bridge)
    gateway.heartbeat(agent)
    job = gateway.claim(agent)
    job_id = int(job.get('job_id', 0) or 0)
    if job_id <= 0:
        gateway.reconcile(bridge.state(), agent)
        return False
    try:
        result = bridge.execute(job)
        gateway.submit(job_id, result, agent)
        gateway.reconcile(bridge.state(), agent)
    except Exception as exc:  # noqa: BLE001
        gateway.fail(job_id, str(exc), agent)
        raise
    return True


def main() -> int:
    parser = argparse.ArgumentParser(description='Enix Platform Signals MT4 controlled real-copy bridge. Use only on your own account and VPS.')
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
            print(f'agent error: {exc}', flush=True)
        time.sleep(config.poll_seconds)


if __name__ == '__main__':
    raise SystemExit(main())
