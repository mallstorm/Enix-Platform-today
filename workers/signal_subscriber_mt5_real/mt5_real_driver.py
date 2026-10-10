from __future__ import annotations

import json
import os
import tempfile
from dataclasses import dataclass
from pathlib import Path
from typing import Any, Dict, Iterable, Optional


class RealSafetyError(RuntimeError):
    """Raised whenever the broker real-account boundary cannot be proven."""


@dataclass(frozen=True)
class RealTerminalIdentity:
    account_masked: str
    server_masked: str
    terminal_platform: str = "mt5"
    real_account_verified: bool = True
    real_money_enabled: bool = True


def mask_value(value: Any) -> str:
    text = str(value or "").strip()
    if not text:
        return ""
    if len(text) <= 4:
        return "*" * len(text)
    return "*" * max(3, len(text) - 4) + text[-4:]


class AtomicTicketLedger:
    """Keeps provider-position → MT5 ticket mappings locally on the subscriber VPS."""

    def __init__(self, path: Path):
        self.path = path

    def load(self) -> Dict[str, Any]:
        if not self.path.exists():
            return {"version": 1, "positions": {}, "processed_events": []}
        payload = json.loads(self.path.read_text(encoding="utf-8"))
        if not isinstance(payload, dict):
            raise RuntimeError("Ticket ledger must be a JSON object")
        payload.setdefault("version", 1)
        payload.setdefault("positions", {})
        payload.setdefault("processed_events", [])
        return payload

    def save(self, payload: Dict[str, Any]) -> None:
        self.path.parent.mkdir(parents=True, exist_ok=True)
        fd, tmp_name = tempfile.mkstemp(prefix=".mt5-real-ledger-", suffix=".json", dir=str(self.path.parent))
        try:
            with os.fdopen(fd, "w", encoding="utf-8") as handle:
                json.dump(payload, handle, ensure_ascii=False, indent=2, sort_keys=True)
                handle.flush()
                os.fsync(handle.fileno())
            os.replace(tmp_name, self.path)
        finally:
            if os.path.exists(tmp_name):
                os.unlink(tmp_name)


class MT5RealDriver:
    """MT5 real-terminal driver. It refuses any account that is not the explicitly configured real account."""

    def __init__(self, mt5: Any, ledger: AtomicTicketLedger, expected_login: int = 0, deviation: int = 20, magic: int = 700070):
        self.mt5 = mt5
        self.ledger = ledger
        self.expected_login = int(expected_login or 0)
        if self.expected_login <= 0:
            raise RealSafetyError("expected_login is mandatory for MT5 real-copy")
        self.deviation = max(0, int(deviation))
        self.magic = int(magic)

    def initialize(self) -> None:
        if not bool(self.mt5.initialize()):
            raise RealSafetyError(f"MT5 initialize failed: {self._last_error()}")
        self.assert_real_ready()

    def shutdown(self) -> None:
        self.mt5.shutdown()

    def assert_real_ready(self) -> RealTerminalIdentity:
        real_constant = getattr(self.mt5, "ACCOUNT_TRADE_MODE_REAL", None)
        if real_constant is None:
            raise RealSafetyError("MT5 package does not expose ACCOUNT_TRADE_MODE_REAL; fail closed")
        account = self.mt5.account_info()
        terminal = self.mt5.terminal_info()
        if account is None or terminal is None:
            raise RealSafetyError("MT5 account_info or terminal_info is unavailable")
        if getattr(account, "trade_mode", None) != real_constant:
            raise RealSafetyError("Only MT5 real accounts are permitted")
        login = int(getattr(account, "login", 0) or 0)
        if login != self.expected_login:
            raise RealSafetyError("Connected MT5 real login does not match expected_login")
        if not bool(getattr(terminal, "connected", False)):
            raise RealSafetyError("MT5 terminal is not connected")
        if not bool(getattr(terminal, "trade_allowed", False)):
            raise RealSafetyError("MT5 terminal does not allow Expert/Python trading")
        if bool(getattr(terminal, "tradeapi_disabled", True)):
            raise RealSafetyError("MT5 Python trading API is disabled")
        if hasattr(account, "trade_allowed") and not bool(getattr(account, "trade_allowed")):
            raise RealSafetyError("Trading is disabled for the MT5 real account")
        if hasattr(account, "trade_expert") and not bool(getattr(account, "trade_expert")):
            raise RealSafetyError("Expert trading is disabled for the MT5 real account")
        return RealTerminalIdentity(mask_value(login), mask_value(getattr(account, "server", "")))

    def execute(self, job: Dict[str, Any]) -> Dict[str, Any]:
        identity = self.assert_real_ready()  # repeat immediately before every terminal command
        if job.get("execution_mode") != "real_terminal" or job.get("real_money_enabled") is not True:
            raise RealSafetyError("Only real_terminal jobs with real_money_enabled=true are accepted")
        command_key = str(job.get("terminal_command_key", "")).strip()
        if not command_key:
            raise RealSafetyError("terminal_command_key is required for real-terminal execution")
        action = str(job.get("required_action", ""))
        if action not in {"real_open", "real_modify", "real_close"}:
            raise RealSafetyError("Unsupported real-terminal action")
        event = job.get("event")
        if not isinstance(event, dict):
            raise RuntimeError("Job event is missing")
        provider_ref = str(event.get("provider_position_ref", "")).strip()
        event_uuid = str(event.get("event_uuid", "")).strip()
        if not provider_ref or not event_uuid:
            raise RuntimeError("provider_position_ref and event_uuid are required")
        ledger = self.ledger.load()
        if event_uuid in set(map(str, ledger.get("processed_events", []))):
            result = self._result(identity, "real_executed", provider_ref, ledger.get("positions", {}).get(provider_ref, {}), "Duplicate event was already executed locally")
            result.update({"terminal_command_key": command_key, "event_uuid": event_uuid, "client_execution_ref": f"mt5-replay-{event_uuid}", "idempotent_replay": True, "requested_price": float(event.get("price", 0) or 0)})
            return result
        positions = ledger["positions"]
        if action == "real_open":
            trade = self._open(event, float(job.get("calculated_volume", 0) or 0))
            positions[provider_ref] = trade
        elif action == "real_modify":
            if provider_ref not in positions:
                raise RuntimeError("Cannot modify missing local MT5 real position")
            trade = self._modify(event, positions[provider_ref])
            positions[provider_ref].update(trade)
        else:
            if provider_ref not in positions:
                raise RuntimeError("Cannot close missing local MT5 real position")
            trade = self._close(event, positions[provider_ref])
            positions[provider_ref].update(trade)
            positions[provider_ref]["status"] = "closed"
        ledger["processed_events"] = (list(map(str, ledger.get("processed_events", []))) + [event_uuid])[-1000:]
        ledger["version"] = int(ledger.get("version", 1)) + 1
        self.ledger.save(ledger)
        result = self._result(identity, "real_executed", provider_ref, positions[provider_ref], "MT5 broker real-terminal command executed")
        requested = float(event.get("price", 0) or 0); executed = float(result.get("price", 0) or 0); point = float(positions[provider_ref].get("point", 0) or 0)
        result.update({"terminal_command_key": command_key, "event_uuid": event_uuid, "client_execution_ref": f"mt5-{event_uuid}", "idempotent_replay": False, "requested_price": requested, "slippage_points": round(abs(executed-requested)/point,4) if requested>0 and point>0 else 0.0})
        return result

    def state(self) -> Dict[str, Any]:
        identity = self.assert_real_ready()
        ledger = self.ledger.load()
        ticket_map = {int(row.get("ticket", 0) or 0): ref for ref, row in ledger["positions"].items() if row.get("status", "open") == "open" and int(row.get("ticket", 0) or 0) > 0}
        live = self.mt5.positions_get() or []
        positions = []
        for row in live:
            ticket = int(getattr(row, "ticket", 0) or 0)
            if ticket not in ticket_map:
                continue
            side = "buy" if int(getattr(row, "type", 0) or 0) == int(getattr(self.mt5, "POSITION_TYPE_BUY", 0)) else "sell"
            positions.append({
                "provider_position_ref": str(ticket_map[ticket]),
                "local_position_ref": f"mt5_{mask_value(ticket)}",
                "symbol": str(getattr(row, "symbol", "")),
                "side": side,
                "volume": float(getattr(row, "volume", 0) or 0),
                "current_price": float(getattr(row, "price_current", 0) or 0),
            })
        account = self.mt5.account_info()
        return {
            "positions": positions,
            "balance": float(getattr(account, "balance", 0) or 0),
            "equity": float(getattr(account, "equity", 0) or 0),
            "ledger_version": int(ledger.get("version", 1)),
            "execution_mode": "real_terminal",
            "terminal_platform": "mt5",
            "real_account_verified": True,
            "real_money_enabled": True,
            "account_masked": identity.account_masked,
            "server_masked": identity.server_masked,
        }

    def _open(self, event: Dict[str, Any], volume: float) -> Dict[str, Any]:
        if volume <= 0:
            raise RuntimeError("Positive calculated_volume is required")
        symbol = str(event.get("symbol", ""))
        side = str(event.get("side", "buy")).lower()
        info, tick = self._symbol(symbol)
        order_type = self.mt5.ORDER_TYPE_BUY if side == "buy" else self.mt5.ORDER_TYPE_SELL
        price = float(tick.ask if side == "buy" else tick.bid)
        request = self._request(self.mt5.TRADE_ACTION_DEAL, symbol, volume, order_type, price, event)
        result = self._check_send(request)
        ticket = int(getattr(result, "order", 0) or getattr(result, "deal", 0) or 0)
        if ticket <= 0:
            raise RuntimeError("MT5 real order_send did not return ticket")
        return {"ticket": ticket, "symbol": symbol, "side": side, "volume": volume, "price": price, "point": float(getattr(info, "point", 0) or 0), "status": "open"}

    def _modify(self, event: Dict[str, Any], row: Dict[str, Any]) -> Dict[str, Any]:
        ticket = int(row.get("ticket", 0) or 0)
        request = {"action": self.mt5.TRADE_ACTION_SLTP, "position": ticket, "symbol": str(row.get("symbol", "")), "sl": float(event.get("stop_loss", 0) or 0), "tp": float(event.get("take_profit", 0) or 0), "magic": self.magic, "comment": "ENIX-REAL"}
        self._check_send(request)
        return {"ticket": ticket, "price": float(event.get("price", row.get("price", 0)) or 0), "volume": float(row.get("volume", 0) or 0)}

    def _close(self, event: Dict[str, Any], row: Dict[str, Any]) -> Dict[str, Any]:
        symbol = str(row.get("symbol", ""))
        side = str(row.get("side", "buy"))
        _, tick = self._symbol(symbol)
        close_type = self.mt5.ORDER_TYPE_SELL if side == "buy" else self.mt5.ORDER_TYPE_BUY
        price = float(tick.bid if side == "buy" else tick.ask)
        request = self._request(self.mt5.TRADE_ACTION_DEAL, symbol, float(row.get("volume", 0) or 0), close_type, price, event)
        request["position"] = int(row.get("ticket", 0) or 0)
        self._check_send(request)
        return {"ticket": int(row.get("ticket", 0) or 0), "price": price, "volume": float(row.get("volume", 0) or 0)}

    def _symbol(self, symbol: str) -> Any:
        info = self.mt5.symbol_info(symbol)
        if info is None:
            raise RuntimeError(f"MT5 symbol is unavailable: {symbol}")
        if not bool(getattr(info, "visible", False)) and not bool(self.mt5.symbol_select(symbol, True)):
            raise RuntimeError(f"MT5 symbol_select failed: {symbol}")
        tick = self.mt5.symbol_info_tick(symbol)
        if tick is None:
            raise RuntimeError(f"MT5 symbol tick is unavailable: {symbol}")
        return info, tick

    def _request(self, action: Any, symbol: str, volume: float, order_type: Any, price: float, event: Dict[str, Any]) -> Dict[str, Any]:
        return {"action": action, "symbol": symbol, "volume": float(volume), "type": order_type, "price": float(price), "sl": float(event.get("stop_loss", 0) or 0), "tp": float(event.get("take_profit", 0) or 0), "deviation": self.deviation, "magic": self.magic, "comment": "ENIX-REAL", "type_time": self.mt5.ORDER_TIME_GTC, "type_filling": self.mt5.ORDER_FILLING_RETURN}

    def _check_send(self, request: Dict[str, Any]) -> Any:
        self.assert_real_ready()  # fail closed immediately before order_check/order_send
        checked = self.mt5.order_check(request)
        if checked is None or int(getattr(checked, "retcode", -1)) != 0:
            raise RuntimeError(f"MT5 real order_check failed: {getattr(checked, 'comment', self._last_error())}")
        result = self.mt5.order_send(request)
        allowed = {int(getattr(self.mt5, "TRADE_RETCODE_DONE", -999999)), int(getattr(self.mt5, "TRADE_RETCODE_DONE_PARTIAL", -999998))}
        if result is None or int(getattr(result, "retcode", -1)) not in allowed:
            raise RuntimeError(f"MT5 real order_send failed: {getattr(result, 'comment', self._last_error())}")
        return result

    def _result(self, identity: RealTerminalIdentity, status: str, provider_ref: str, row: Dict[str, Any], message: str) -> Dict[str, Any]:
        account = self.mt5.account_info()
        ticket = int(row.get("ticket", 0) or 0)
        return {"status": status, "local_position_ref": f"mt5_{mask_value(ticket)}", "terminal_ticket_masked": mask_value(ticket), "terminal_platform": "mt5", "symbol": str(row.get("symbol", "")), "side": str(row.get("side", "")), "volume": float(row.get("volume", 0) or 0), "price": float(row.get("price", 0) or 0), "slippage_points": 0.0, "balance": float(getattr(account, "balance", 0) or 0), "equity": float(getattr(account, "equity", 0) or 0), "message": message, "real_account_verified": True, "real_money_enabled": True, "account_masked": identity.account_masked, "server_masked": identity.server_masked}

    def _last_error(self) -> Any:
        try:
            return self.mt5.last_error()
        except Exception:  # noqa: BLE001
            return "unknown MT5 error"
