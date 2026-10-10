#!/usr/bin/env python3
"""Pure read-only cTrader Open API response normalizer for Enix Platform."""
from __future__ import annotations

from datetime import datetime, timezone
from typing import Any, Dict, Iterable, List


def _pick(row: Dict[str, Any], *names: str, default: Any = None) -> Any:
    for name in names:
        if name in row and row[name] is not None:
            return row[name]
    return default


def _number(value: Any, default: float = 0.0) -> float:
    try:
        return float(value)
    except (TypeError, ValueError):
        return default


def _scaled(value: Any, digits: int = 2) -> float:
    """Open API monetary fields are normally represented in 1/100 units."""
    return round(_number(value) / 100.0, digits)


def _volume(value: Any) -> float:
    """Open API volumes are normally represented in 1/100 of a unit."""
    return round(_number(value) / 100.0, 8)


def _timestamp(value: Any) -> str:
    try:
        raw = int(value)
    except (TypeError, ValueError):
        return datetime.now(timezone.utc).strftime("%Y-%m-%d %H:%M:%S")
    if raw > 10_000_000_000:
        raw //= 1000
    return datetime.fromtimestamp(raw, tz=timezone.utc).strftime("%Y-%m-%d %H:%M:%S")


def _side(value: Any) -> str:
    raw = str(value or "").upper()
    return "sell" if raw in {"SELL", "2", "TRADE_SIDE_SELL"} else "buy"


def _symbol(symbol_id: Any, symbols: Dict[str, str]) -> str:
    key = str(symbol_id or "")
    return str(symbols.get(key) or key or "UNKNOWN")[:64]


def normalize_accounts(rows: Iterable[Dict[str, Any]]) -> List[Dict[str, Any]]:
    result: List[Dict[str, Any]] = []
    for row in rows:
        account_id = str(_pick(row, "ctidTraderAccountId", "ctid_trader_account_id", "accountId", default=""))
        if not account_id.isdigit():
            continue
        last4 = account_id[-4:]
        result.append({
            "ctid_trader_account_id": account_id,
            "account_login_masked": ("*" * max(2, len(account_id) - 4)) + last4,
            "broker_title": str(_pick(row, "brokerTitle", "brokerName", "broker_title", default="cTrader Broker"))[:255],
            "account_type": "real" if bool(_pick(row, "isLive", "is_live", default=False)) else "demo",
            "currency": str(_pick(row, "depositAssetName", "currency", default="USD")).upper()[:12],
            "leverage": str(_pick(row, "leverage", default=""))[:64],
        })
    return result


def normalize_snapshot(bundle: Dict[str, Any]) -> Dict[str, Any]:
    account = dict(bundle.get("account") or {})
    trader = dict(bundle.get("trader") or {})
    symbols = {str(k): str(v) for k, v in dict(bundle.get("symbols") or {}).items()}
    unrealized = dict(bundle.get("unrealized") or {})
    balance = _scaled(_pick(trader, "balance", default=0))
    equity = _scaled(_pick(trader, "balance", default=0) + _pick(unrealized, "netUnrealizedPnL", "net_unrealized_pnl", default=0))
    margin = _scaled(_pick(trader, "usedMargin", "margin", default=0))
    floating = round(equity - balance, 2)
    captured_at = _timestamp(_pick(bundle, "captured_at", "capturedAt", default=None))

    positions: List[Dict[str, Any]] = []
    orders: List[Dict[str, Any]] = []
    for position in list(bundle.get("positions") or []):
        trade = dict(position.get("tradeData") or position.get("trade_data") or position)
        positions.append({
            "ticket": str(_pick(position, "positionId", "position_id", default="")),
            "symbol": _symbol(_pick(trade, "symbolId", "symbol_id"), symbols),
            "side": _side(_pick(trade, "tradeSide", "trade_side")),
            "volume": _volume(_pick(trade, "volume", default=0)),
            "open_price": _number(_pick(position, "price", "openPrice", "open_price", default=0)),
            "current_price": _number(_pick(position, "currentPrice", "current_price", default=0)),
            "stop_loss": _number(_pick(position, "stopLoss", "stop_loss", default=0)),
            "take_profit": _number(_pick(position, "takeProfit", "take_profit", default=0)),
            "profit": _scaled(_pick(position, "profit", "grossUnrealizedPnL", default=0)),
            "swap": _scaled(_pick(position, "swap", default=0)),
            "commission": _scaled(_pick(position, "commission", default=0)),
            "opened_at": _timestamp(_pick(trade, "openTimestamp", "open_timestamp", default=None)),
            "magic_number": 0,
        })
    for order in list(bundle.get("orders") or []):
        trade = dict(order.get("tradeData") or order.get("trade_data") or order)
        orders.append({
            "ticket": str(_pick(order, "orderId", "order_id", default="")),
            "symbol": _symbol(_pick(trade, "symbolId", "symbol_id"), symbols),
            "side": _side(_pick(trade, "tradeSide", "trade_side")),
            "order_type": str(_pick(order, "orderType", "order_type", default="pending")).lower()[:64],
            "volume": _volume(_pick(trade, "volume", default=0)),
            "price": _number(_pick(order, "limitPrice", "stopPrice", "price", default=0)),
            "stop_loss": _number(_pick(order, "stopLoss", "stop_loss", default=0)),
            "take_profit": _number(_pick(order, "takeProfit", "take_profit", default=0)),
            "created_at": _timestamp(_pick(trade, "openTimestamp", "open_timestamp", default=None)),
            "magic_number": 0,
        })
    deals: List[Dict[str, Any]] = []
    for deal in list(bundle.get("deals") or []):
        deals.append({
            "ticket": str(_pick(deal, "dealId", "deal_id", default="")),
            "symbol": _symbol(_pick(deal, "symbolId", "symbol_id"), symbols),
            "side": _side(_pick(deal, "tradeSide", "trade_side")),
            "volume": _volume(_pick(deal, "volume", "filledVolume", default=0)),
            "open_price": _number(_pick(deal, "executionPrice", "price", default=0)),
            "close_price": _number(_pick(deal, "executionPrice", "price", default=0)),
            "profit": _scaled(_pick(deal, "closePositionDetail", default={}).get("grossProfit", _pick(deal, "grossProfit", "profit", default=0)) if isinstance(_pick(deal, "closePositionDetail", default={}), dict) else _pick(deal, "grossProfit", "profit", default=0)),
            "swap": _scaled(_pick(deal, "swap", default=0)),
            "commission": _scaled(_pick(deal, "commission", default=0)),
            "opened_at": _timestamp(_pick(deal, "executionTimestamp", "execution_timestamp", default=None)),
            "closed_at": _timestamp(_pick(deal, "executionTimestamp", "execution_timestamp", default=None)),
            "magic_number": 0,
        })
    cash_flows: List[Dict[str, Any]] = []
    for flow in list(bundle.get("cash_flows") or []):
        cash_flows.append({
            "external_id": str(_pick(flow, "transactionId", "transaction_id", default="")),
            "flow_type": str(_pick(flow, "type", "flow_type", default="balance_operation")).lower()[:64],
            "amount": _scaled(_pick(flow, "delta", "amount", default=0)),
            "occurred_at": _timestamp(_pick(flow, "changeBalanceTimestamp", "timestamp", default=None)),
            "comment": str(_pick(flow, "comment", default=""))[:255],
        })
    drawdown = round(max(0.0, (balance - equity) / balance * 100.0), 4) if balance > 0 else 0.0
    return {
        "platform": "ctrader",
        "captured_at": captured_at,
        "account": {
            "currency": str(_pick(account, "depositAssetName", "currency", default="USD")).upper()[:12],
            "leverage": str(_pick(account, "leverage", default=""))[:64],
            "account_type": "real" if bool(_pick(account, "isLive", "is_live", default=False)) else "demo",
        },
        "snapshot": {"balance": balance, "equity": equity, "free_margin": round(equity - margin, 2), "margin": margin, "floating_profit": floating, "drawdown_percent": drawdown},
        "positions": positions,
        "orders": orders,
        "deals": deals,
        "cash_flows": cash_flows,
    }
