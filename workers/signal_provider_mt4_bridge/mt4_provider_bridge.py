from __future__ import annotations

import json
import time
from dataclasses import dataclass
from pathlib import Path
from typing import Any, Dict, List


class MT4ProviderBridgeError(RuntimeError):
    pass


@dataclass(frozen=True)
class BridgeConfig:
    snapshot_file: Path
    max_age_seconds: int = 15
    max_size_bytes: int = 2 * 1024 * 1024
    stable_read_delay_seconds: float = 0.02
    expected_login: int = 0


def _mask(value: Any) -> str:
    text = str(value or '').strip()
    if not text:
        return ''
    return '*' * max(3, len(text) - 4) + text[-4:]


class MT4ReadOnlyFileBridge:
    """Reads an atomic JSON snapshot produced by the read-only MQL4 provider EA."""

    def __init__(self, config: BridgeConfig):
        self.config = config

    def snapshot(self) -> Dict[str, Any]:
        path = self.config.snapshot_file
        if not path.is_file():
            raise MT4ProviderBridgeError('MT4 provider snapshot file does not exist')
        size = path.stat().st_size
        if size <= 0 or size > self.config.max_size_bytes:
            raise MT4ProviderBridgeError('MT4 provider snapshot size is invalid')
        first = path.read_bytes()
        if self.config.stable_read_delay_seconds > 0:
            time.sleep(self.config.stable_read_delay_seconds)
        second = path.read_bytes()
        if first != second:
            raise MT4ProviderBridgeError('MT4 provider snapshot changed during read')
        try:
            data = json.loads(second.decode('utf-8'))
        except (UnicodeDecodeError, json.JSONDecodeError) as exc:
            raise MT4ProviderBridgeError(f'MT4 provider snapshot JSON is invalid: {exc}') from exc
        if not isinstance(data, dict):
            raise MT4ProviderBridgeError('MT4 provider snapshot must be a JSON object')
        generated_at = int(data.get('generated_at', 0) or 0)
        if generated_at <= 0 or abs(int(time.time()) - generated_at) > max(1, self.config.max_age_seconds):
            raise MT4ProviderBridgeError('MT4 provider snapshot is stale')
        if not bool(data.get('connected')):
            raise MT4ProviderBridgeError('MT4 provider terminal is not connected')
        login = int(data.get('account_login', 0) or 0)
        if self.config.expected_login > 0 and login != self.config.expected_login:
            raise MT4ProviderBridgeError('MT4 provider login does not match expected_login')
        positions = data.get('positions', [])
        if not isinstance(positions, list):
            raise MT4ProviderBridgeError('MT4 provider positions must be a list')
        return data

    def identity(self) -> Dict[str, Any]:
        data = self.snapshot()
        return {'terminal_platform': 'mt4', 'account_masked': _mask(data.get('account_login', '')), 'server_masked': _mask(data.get('account_server', '')), 'connected': True, 'read_only': True}

    def positions(self) -> List[Dict[str, Any]]:
        data = self.snapshot()
        out: List[Dict[str, Any]] = []
        for item in data.get('positions', []):
            if not isinstance(item, dict):
                continue
            out.append({
                'provider_position_ref': str(item.get('ticket', '')),
                'symbol': str(item.get('symbol', '')),
                'side': str(item.get('side', 'buy')).lower(),
                'volume': float(item.get('volume', 0.0) or 0.0),
                'price': float(item.get('price', 0.0) or 0.0),
                'stop_loss': float(item.get('stop_loss', 0.0) or 0.0),
                'take_profit': float(item.get('take_profit', 0.0) or 0.0),
            })
        return out
