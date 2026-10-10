from __future__ import annotations

from dataclasses import dataclass
from typing import Any, Dict, List


class MT5ReadOnlyProviderError(RuntimeError):
    pass


@dataclass(frozen=True)
class ProviderTerminalIdentity:
    account_masked: str
    server_masked: str
    connected: bool


def _mask(value: Any) -> str:
    text = str(value or '').strip()
    if not text:
        return ''
    return '*' * max(3, len(text) - 4) + text[-4:]


class MT5ReadOnlyProvider:
    """Observation-only MT5 driver. It intentionally has no trading methods."""

    def __init__(self, mt5_module: Any, expected_login: int = 0):
        self.mt5 = mt5_module
        self.expected_login = int(expected_login or 0)

    def initialize(self) -> None:
        if not self.mt5.initialize():
            raise MT5ReadOnlyProviderError(f'MT5 initialize failed: {self.mt5.last_error()}')

    def shutdown(self) -> None:
        self.mt5.shutdown()

    def identity(self) -> ProviderTerminalIdentity:
        account = self.mt5.account_info()
        terminal = self.mt5.terminal_info()
        if account is None or terminal is None:
            raise MT5ReadOnlyProviderError(f'MT5 account or terminal info unavailable: {self.mt5.last_error()}')
        login = int(getattr(account, 'login', 0) or 0)
        if self.expected_login > 0 and login != self.expected_login:
            raise MT5ReadOnlyProviderError('MT5 provider login does not match expected_login')
        connected = bool(getattr(terminal, 'connected', True))
        if not connected:
            raise MT5ReadOnlyProviderError('MT5 provider terminal is not connected')
        return ProviderTerminalIdentity(_mask(login), _mask(getattr(account, 'server', '')), connected)

    def positions(self) -> List[Dict[str, Any]]:
        self.identity()
        rows = self.mt5.positions_get()
        if rows is None:
            raise MT5ReadOnlyProviderError(f'MT5 positions_get failed: {self.mt5.last_error()}')
        buy_type = int(getattr(self.mt5, 'POSITION_TYPE_BUY', 0))
        out: List[Dict[str, Any]] = []
        for row in rows:
            ticket = int(getattr(row, 'ticket', 0) or 0)
            if ticket <= 0:
                continue
            out.append({
                'provider_position_ref': str(ticket),
                'symbol': str(getattr(row, 'symbol', '')),
                'side': 'buy' if int(getattr(row, 'type', buy_type)) == buy_type else 'sell',
                'volume': float(getattr(row, 'volume', 0.0) or 0.0),
                'price': float(getattr(row, 'price_current', getattr(row, 'price_open', 0.0)) or 0.0),
                'stop_loss': float(getattr(row, 'sl', 0.0) or 0.0),
                'take_profit': float(getattr(row, 'tp', 0.0) or 0.0),
            })
        return out
