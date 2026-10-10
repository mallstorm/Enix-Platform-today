#!/usr/bin/env python3
"""Read-only MetaTrader 5 driver. Trading operations are intentionally absent."""
from __future__ import annotations

from datetime import datetime, timedelta, timezone
from typing import Any, Dict, Iterable, List, Optional


class MT5DriverError(RuntimeError):
    pass


def _asdict(value: Any) -> Dict[str, Any]:
    if value is None:
        return {}
    if hasattr(value, "_asdict"):
        return dict(value._asdict())
    if isinstance(value, dict):
        return dict(value)
    return {name: getattr(value, name) for name in dir(value) if not name.startswith("_") and not callable(getattr(value, name, None))}


def _utc_text(timestamp: Any) -> Optional[str]:
    try:
        ts = int(timestamp or 0)
    except (TypeError, ValueError):
        return None
    if ts <= 0:
        return None
    return datetime.fromtimestamp(ts, tz=timezone.utc).strftime("%Y-%m-%d %H:%M:%S")


class MT5ReadOnlyDriver:
    VERSION = "2.1.0"

    def __init__(self, terminal_path: str = "", history_days: int = 365, mt5_module: Any = None) -> None:
        if mt5_module is None:
            try:
                import MetaTrader5 as mt5_module  # type: ignore
            except ImportError as exc:
                raise MT5DriverError("Установите официальный пакет MetaTrader5: pip install MetaTrader5") from exc
        self.mt5 = mt5_module
        self.terminal_path = terminal_path.strip()
        self.history_days = min(3650, max(1, int(history_days)))

    def collect(self, account: Dict[str, Any], broker: Dict[str, Any]) -> Dict[str, Any]:
        login_text = str(account.get("login") or "").strip()
        if not login_text.isdigit():
            raise MT5DriverError("MT5 login должен быть числовым")
        login = int(login_text)
        password = str(account.get("investor_password") or "")
        server = str(broker.get("server") or "").strip()
        if not password or not server:
            raise MT5DriverError("Для MT5 требуются investor password и торговый сервер")
        kwargs: Dict[str, Any] = {"login": login, "password": password, "server": server, "timeout": 30000}
        ok = self.mt5.initialize(self.terminal_path, **kwargs) if self.terminal_path else self.mt5.initialize(**kwargs)
        if not ok:
            raise MT5DriverError(f"MT5 initialize() не выполнен: {self.mt5.last_error()}")
        try:
            if not self.mt5.login(login, password=password, server=server, timeout=30000):
                raise MT5DriverError(f"MT5 login() не выполнен: {self.mt5.last_error()}")
            return self._snapshot(login)
        finally:
            self.mt5.shutdown()

    def _snapshot(self, login: int) -> Dict[str, Any]:
        info = _asdict(self.mt5.account_info())
        if not info:
            raise MT5DriverError(f"MT5 account_info() не вернул данные: {self.mt5.last_error()}")
        terminal = _asdict(self.mt5.terminal_info()) if hasattr(self.mt5, "terminal_info") else {}
        ping_raw = int(terminal.get("ping_last") or 0)
        # terminal_info().ping_last is reported in microseconds by MT5 Python API.
        ping_ms = max(0, int(round(ping_raw / 1000.0)))
        now = datetime.now(tz=timezone.utc)
        positions = [self._position(_asdict(row)) for row in (self.mt5.positions_get() or [])]
        orders = [self._order(_asdict(row)) for row in (self.mt5.orders_get() or [])]
        history_from = now - timedelta(days=self.history_days)
        deals_raw = [_asdict(row) for row in (self.mt5.history_deals_get(history_from, now) or [])]
        deals, cash_flows = self._history(deals_raw)
        balance = float(info.get("balance") or 0.0)
        equity = float(info.get("equity") or balance)
        drawdown = max(0.0, ((balance - equity) / balance * 100.0) if balance > 0 else 0.0)
        return {
            "platform": "mt5",
            "captured_at": now.strftime("%Y-%m-%d %H:%M:%S"),
            "read_only_verified": not bool(info.get("trade_allowed", False)),
            "terminal": {
                "connected": bool(terminal.get("connected", True)),
                "ping_last_ms": ping_ms,
            },
            "account": {
                "login": str(info.get("login") or login),
                "currency": str(info.get("currency") or "USD"),
                "leverage": str(info.get("leverage") or ""),
                "type": self._account_type(int(info.get("trade_mode") or 0)),
                "company": str(info.get("company") or ""),
                "server": str(info.get("server") or ""),
            },
            "snapshot": {
                "balance": balance,
                "equity": equity,
                "margin": float(info.get("margin") or 0.0),
                "free_margin": float(info.get("margin_free") or 0.0),
                "floating_profit": float(info.get("profit") or 0.0),
                "drawdown_percent": round(drawdown, 8),
            },
            "positions": positions,
            "orders": orders,
            "deals": deals,
            "cash_flows": cash_flows,
        }

    def _position(self, row: Dict[str, Any]) -> Dict[str, Any]:
        return {
            "ticket": str(row.get("ticket") or ""),
            "magic_number": int(row.get("magic") or 0),
            "symbol": str(row.get("symbol") or ""),
            "side": self._side(int(row.get("type") or 0)),
            "volume": float(row.get("volume") or 0.0),
            "open_price": float(row.get("price_open") or 0.0),
            "current_price": float(row.get("price_current") or 0.0),
            "profit": float(row.get("profit") or 0.0),
            "opened_at": _utc_text(row.get("time")),
        }

    def _order(self, row: Dict[str, Any]) -> Dict[str, Any]:
        return {
            "ticket": str(row.get("ticket") or ""),
            "magic_number": int(row.get("magic") or 0),
            "symbol": str(row.get("symbol") or ""),
            "side": self._side(int(row.get("type") or 0)),
            "volume": float(row.get("volume_current") or row.get("volume_initial") or 0.0),
            "price": float(row.get("price_open") or 0.0),
            "status": str(row.get("state") or "pending"),
        }

    def _history(self, rows: Iterable[Dict[str, Any]]) -> tuple[List[Dict[str, Any]], List[Dict[str, Any]]]:
        rows = list(rows)
        opens: Dict[str, Dict[str, Any]] = {}
        deals: List[Dict[str, Any]] = []
        cash_flows: List[Dict[str, Any]] = []
        balance_types = {getattr(self.mt5, "DEAL_TYPE_BALANCE", 2), getattr(self.mt5, "DEAL_TYPE_CREDIT", 3)}
        entry_in = getattr(self.mt5, "DEAL_ENTRY_IN", 0)
        entry_out = {getattr(self.mt5, "DEAL_ENTRY_OUT", 1), getattr(self.mt5, "DEAL_ENTRY_OUT_BY", 3)}
        for row in sorted(rows, key=lambda value: int(value.get("time") or 0)):
            deal_type = int(row.get("type") or 0)
            ticket = str(row.get("ticket") or "")
            if deal_type in balance_types:
                cash_flows.append({
                    "external_id": ticket,
                    "flow_type": "deposit" if float(row.get("profit") or 0) >= 0 else "withdrawal",
                    "amount": float(row.get("profit") or 0.0),
                    "occurred_at": _utc_text(row.get("time")),
                })
                continue
            position_id = str(row.get("position_id") or row.get("order") or ticket)
            entry = int(row.get("entry") or 0)
            if entry == entry_in:
                opens[position_id] = row
                continue
            if entry not in entry_out:
                continue
            opened = opens.get(position_id, {})
            deals.append({
                "ticket": ticket,
                "magic_number": int(row.get("magic") or opened.get("magic") or 0),
                "symbol": str(row.get("symbol") or opened.get("symbol") or ""),
                "side": self._side(int(opened.get("type") if opened else deal_type)),
                "volume": float(row.get("volume") or 0.0),
                "open_price": float(opened.get("price") or 0.0),
                "close_price": float(row.get("price") or 0.0),
                "commission": float(row.get("commission") or 0.0),
                "swap": float(row.get("swap") or 0.0),
                "profit": float(row.get("profit") or 0.0),
                "opened_at": _utc_text(opened.get("time")),
                "closed_at": _utc_text(row.get("time")),
            })
        return deals, cash_flows

    @staticmethod
    def _side(value: int) -> str:
        return "sell" if value in {1, 3, 5, 7} else "buy"

    def _account_type(self, value: int) -> str:
        if value == getattr(self.mt5, "ACCOUNT_TRADE_MODE_DEMO", 0):
            return "demo"
        if value == getattr(self.mt5, "ACCOUNT_TRADE_MODE_CONTEST", 2):
            return "contest"
        return "real"
