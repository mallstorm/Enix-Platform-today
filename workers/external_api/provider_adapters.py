"""Provider-specific, GET-only, read-only normalizers for Enix Platform 2.1.0."""
from __future__ import annotations

import base64
import hashlib
import hmac
import time
import urllib.parse
from datetime import datetime, timezone
from typing import Any, Iterable, Mapping

from read_only_http import ReadOnlyHttpClient


def now_iso() -> str:
    return datetime.now(timezone.utc).replace(microsecond=0).isoformat().replace("+00:00", "Z")


def num(value: Any, default: float = 0.0) -> float:
    try:
        return round(float(value), 8)
    except (TypeError, ValueError):
        return default


def side(value: Any) -> str:
    raw = str(value or "").lower()
    if raw in {"buy", "long", "b"}:
        return "buy"
    if raw in {"sell", "short", "s"}:
        return "sell"
    return "unknown"


def iso_from_ms(value: Any) -> str | None:
    try:
        ts = float(value) / 1000.0
        return datetime.fromtimestamp(ts, tz=timezone.utc).replace(microsecond=0).isoformat().replace("+00:00", "Z")
    except (TypeError, ValueError, OSError):
        return None


def pct_allocations(rows: list[dict[str, Any]]) -> list[dict[str, Any]]:
    total = sum(abs(num(row.get("market_value"))) for row in rows)
    for row in rows:
        row["allocation_percent"] = round(abs(num(row.get("market_value"))) / total * 100.0, 6) if total else 0.0
    return rows


def blank_snapshot(platform: str, currency: str = "USD") -> dict[str, Any]:
    return {
        "platform": platform,
        "captured_at": now_iso(),
        "account": {"currency": currency, "account_type": "real", "leverage": ""},
        "snapshot": {"balance": 0.0, "equity": 0.0, "margin": 0.0, "free_margin": 0.0, "floating_profit": 0.0, "drawdown_percent": 0.0},
        "positions": [], "orders": [], "deals": [], "cash_flows": [], "assets": [],
    }


class BaseAdapter:
    provider = "base"
    platform = "crypto"

    def __init__(self, transport: ReadOnlyHttpClient, credentials: Mapping[str, str], config: Mapping[str, Any]) -> None:
        self.http = transport
        self.credentials = dict(credentials)
        self.config = dict(config)

    def collect(self) -> dict[str, Any]:
        raise NotImplementedError


class AlpacaAdapter(BaseAdapter):
    provider = "alpaca"
    platform = "alpaca"

    def headers(self) -> dict[str, str]:
        return {"APCA-API-KEY-ID": self.credentials.get("api_key", ""), "APCA-API-SECRET-KEY": self.credentials.get("api_secret", "")}

    def collect(self) -> dict[str, Any]:
        headers = self.headers()
        account = self.http.get("/v2/account", headers=headers)
        positions = self.http.get("/v2/positions", headers=headers) or []
        orders = self.http.get("/v2/orders", params={"status": "open", "direction": "desc", "limit": 500}, headers=headers) or []
        activities = self.http.get("/v2/account/activities/FILL", params={"direction": "desc", "page_size": 100}, headers=headers) or []
        currency = str(self.config.get("quote_currency") or "USD")
        out = blank_snapshot(self.platform, currency)
        equity, cash = num(account.get("equity")), num(account.get("cash"))
        out["snapshot"].update({"balance": cash, "equity": equity, "free_margin": num(account.get("buying_power")), "floating_profit": num(account.get("unrealized_pl"), equity - cash)})
        assets: list[dict[str, Any]] = []
        for row in positions:
            symbol = str(row.get("symbol") or "")
            qty, value = num(row.get("qty")), num(row.get("market_value"))
            out["positions"].append({"ticket": f"alpaca:{symbol}", "symbol": symbol, "side": side(row.get("side")), "volume": abs(qty), "open_price": num(row.get("avg_entry_price")), "current_price": num(row.get("current_price")), "profit": num(row.get("unrealized_pl")), "opened_at": None, "magic_number": 0})
            assets.append({"provider": self.provider, "asset": symbol, "quantity": qty, "market_value": value, "currency": currency})
        out["assets"] = pct_allocations(assets)
        for row in orders:
            out["orders"].append({"ticket": str(row.get("id") or row.get("client_order_id") or ""), "symbol": row.get("symbol", ""), "side": side(row.get("side")), "volume": num(row.get("qty")), "price": num(row.get("limit_price") or row.get("stop_price")), "status": str(row.get("status") or "open"), "magic_number": 0})
        for row in activities:
            out["deals"].append({"ticket": str(row.get("id") or row.get("order_id") or ""), "symbol": row.get("symbol", ""), "side": side(row.get("side")), "volume": num(row.get("qty")), "open_price": 0.0, "close_price": num(row.get("price")), "commission": 0.0, "swap": 0.0, "profit": 0.0, "opened_at": None, "closed_at": str(row.get("transaction_time") or ""), "magic_number": 0})
        return out


class BinanceAdapter(BaseAdapter):
    provider = "binance"
    platform = "crypto"

    def signed_get(self, path: str, params: Mapping[str, Any] | None = None) -> Any:
        body = {**dict(params or {}), "timestamp": int(time.time() * 1000), "recvWindow": 5000}
        query = urllib.parse.urlencode(body)
        body["signature"] = hmac.new(self.credentials.get("api_secret", "").encode(), query.encode(), hashlib.sha256).hexdigest()
        return self.http.get(path, params=body, headers={"X-MBX-APIKEY": self.credentials.get("api_key", "")})

    def collect(self) -> dict[str, Any]:
        account = self.signed_get("/api/v3/account") or {}
        prices_raw = self.http.get("/api/v3/ticker/price") or []
        prices = {str(row.get("symbol")): num(row.get("price")) for row in prices_raw if isinstance(row, dict)}
        quote = str(self.config.get("quote_currency") or "USDT").upper()
        out = blank_snapshot(self.platform, quote)
        assets: list[dict[str, Any]] = []
        for row in account.get("balances", []):
            asset = str(row.get("asset") or "").upper(); qty = num(row.get("free")) + num(row.get("locked"))
            if not asset or abs(qty) < 1e-12: continue
            value = qty if asset == quote else qty * prices.get(asset + quote, 0.0)
            assets.append({"provider": self.provider, "asset": asset, "quantity": qty, "market_value": value, "currency": quote})
        out["assets"] = pct_allocations(assets)
        equity = sum(num(row.get("market_value")) for row in assets)
        out["snapshot"].update({"balance": equity, "equity": equity, "free_margin": equity})
        for row in self.signed_get("/api/v3/openOrders") or []:
            out["orders"].append({"ticket": str(row.get("orderId") or ""), "symbol": row.get("symbol", ""), "side": side(row.get("side")), "volume": num(row.get("origQty")), "price": num(row.get("price")), "status": str(row.get("status") or "open"), "magic_number": 0})
        for symbol in list(self.config.get("symbols") or [])[:20]:
            for row in self.signed_get("/api/v3/myTrades", {"symbol": symbol, "limit": 100}) or []:
                out["deals"].append({"ticket": str(row.get("id") or row.get("orderId") or ""), "symbol": row.get("symbol", symbol), "side": "buy" if row.get("isBuyer") else "sell", "volume": num(row.get("qty")), "open_price": 0.0, "close_price": num(row.get("price")), "commission": num(row.get("commission")), "swap": 0.0, "profit": 0.0, "opened_at": None, "closed_at": iso_from_ms(row.get("time")), "magic_number": 0})
        return out


class BybitAdapter(BaseAdapter):
    provider = "bybit"
    platform = "crypto"

    def signed_get(self, path: str, params: Mapping[str, Any] | None = None) -> Any:
        params = dict(params or {}); timestamp = str(int(time.time() * 1000)); recv = "5000"; query = urllib.parse.urlencode(params)
        payload = timestamp + self.credentials.get("api_key", "") + recv + query
        sig = hmac.new(self.credentials.get("api_secret", "").encode(), payload.encode(), hashlib.sha256).hexdigest()
        return self.http.get(path, params=params, headers={"X-BAPI-API-KEY": self.credentials.get("api_key", ""), "X-BAPI-TIMESTAMP": timestamp, "X-BAPI-RECV-WINDOW": recv, "X-BAPI-SIGN": sig})

    def collect(self) -> dict[str, Any]:
        wallet = self.signed_get("/v5/account/wallet-balance", {"accountType": "UNIFIED"}) or {}
        account = ((wallet.get("result") or {}).get("list") or [{}])[0]
        out = blank_snapshot(self.platform, str(self.config.get("quote_currency") or "USDT"))
        equity = num(account.get("totalEquity")); balance = num(account.get("totalWalletBalance"), equity)
        out["snapshot"].update({"balance": balance, "equity": equity, "free_margin": num(account.get("totalAvailableBalance")), "floating_profit": num(account.get("totalPerpUPL"))})
        assets=[]
        for row in account.get("coin", []) or []:
            qty=num(row.get("walletBalance")); value=num(row.get("usdValue")); asset=str(row.get("coin") or "")
            if asset and (abs(qty)>1e-12 or abs(value)>1e-12): assets.append({"provider":self.provider,"asset":asset,"quantity":qty,"market_value":value,"currency":"USD"})
        out["assets"]=pct_allocations(assets)
        positions=self.signed_get("/v5/position/list", {"category":"linear","settleCoin":"USDT"}) or {}
        for row in (positions.get("result") or {}).get("list", []) or []:
            size=num(row.get("size"));
            if abs(size)<1e-12: continue
            out["positions"].append({"ticket":f"bybit:{row.get('symbol','')}:{row.get('positionIdx','0')}","symbol":row.get("symbol",""),"side":side(row.get("side")),"volume":size,"open_price":num(row.get("avgPrice")),"current_price":num(row.get("markPrice")),"profit":num(row.get("unrealisedPnl")),"opened_at":None,"magic_number":0})
        orders=self.signed_get("/v5/order/realtime", {"category":"linear"}) or {}
        for row in (orders.get("result") or {}).get("list", []) or []:
            out["orders"].append({"ticket":str(row.get("orderId") or ""),"symbol":row.get("symbol",""),"side":side(row.get("side")),"volume":num(row.get("qty")),"price":num(row.get("price")),"status":str(row.get("orderStatus") or "open"),"magic_number":0})
        executions=self.signed_get("/v5/execution/list", {"category":"linear","limit":100}) or {}
        for row in (executions.get("result") or {}).get("list", []) or []:
            out["deals"].append({"ticket":str(row.get("execId") or ""),"symbol":row.get("symbol",""),"side":side(row.get("side")),"volume":num(row.get("execQty")),"open_price":0.0,"close_price":num(row.get("execPrice")),"commission":num(row.get("execFee")),"swap":0.0,"profit":num(row.get("closedPnl")),"opened_at":None,"closed_at":iso_from_ms(row.get("execTime")),"magic_number":0})
        return out


class OkxAdapter(BaseAdapter):
    provider = "okx"
    platform = "crypto"

    def signed_get(self, path: str, params: Mapping[str, Any] | None = None) -> Any:
        params=dict(params or {}); query=urllib.parse.urlencode(params); request_path=path+(("?"+query) if query else ""); timestamp=now_iso()
        payload=timestamp+"GET"+request_path
        sig=base64.b64encode(hmac.new(self.credentials.get("api_secret","").encode(),payload.encode(),hashlib.sha256).digest()).decode()
        return self.http.get(path,params=params,headers={"OK-ACCESS-KEY":self.credentials.get("api_key",""),"OK-ACCESS-SIGN":sig,"OK-ACCESS-TIMESTAMP":timestamp,"OK-ACCESS-PASSPHRASE":self.credentials.get("api_passphrase","")})

    def collect(self) -> dict[str, Any]:
        balance=self.signed_get("/api/v5/account/balance") or {}; account=(balance.get("data") or [{}])[0]
        out=blank_snapshot(self.platform,str(self.config.get("quote_currency") or "USD")); equity=num(account.get("totalEq")); out["snapshot"].update({"balance":equity,"equity":equity,"free_margin":num(account.get("availEq"),equity),"floating_profit":num(account.get("upl"))})
        assets=[]
        for row in account.get("details",[]) or []:
            qty=num(row.get("cashBal")); value=num(row.get("eqUsd")); asset=str(row.get("ccy") or "")
            if asset and (abs(qty)>1e-12 or abs(value)>1e-12): assets.append({"provider":self.provider,"asset":asset,"quantity":qty,"market_value":value,"currency":"USD"})
        out["assets"]=pct_allocations(assets)
        positions=self.signed_get("/api/v5/account/positions") or {}
        for row in positions.get("data",[]) or []:
            size=num(row.get("pos"));
            if abs(size)<1e-12: continue
            out["positions"].append({"ticket":str(row.get("posId") or f"okx:{row.get('instId','')}") ,"symbol":row.get("instId",""),"side":side(row.get("posSide") or row.get("side")),"volume":abs(size),"open_price":num(row.get("avgPx")),"current_price":num(row.get("markPx")),"profit":num(row.get("upl")),"opened_at":None,"magic_number":0})
        orders=self.signed_get("/api/v5/trade/orders-pending") or {}
        for row in orders.get("data",[]) or []:
            out["orders"].append({"ticket":str(row.get("ordId") or ""),"symbol":row.get("instId",""),"side":side(row.get("side")),"volume":num(row.get("sz")),"price":num(row.get("px")),"status":str(row.get("state") or "open"),"magic_number":0})
        fills=self.signed_get("/api/v5/trade/fills-history", {"limit":100}) or {}
        for row in fills.get("data",[]) or []:
            out["deals"].append({"ticket":str(row.get("tradeId") or row.get("billId") or ""),"symbol":row.get("instId",""),"side":side(row.get("side")),"volume":num(row.get("fillSz")),"open_price":0.0,"close_price":num(row.get("fillPx")),"commission":num(row.get("fee")),"swap":0.0,"profit":num(row.get("fillPnl")),"opened_at":None,"closed_at":iso_from_ms(row.get("ts")),"magic_number":0})
        return out


class IbkrAdapter(BaseAdapter):
    provider = "ibkr"
    platform = "ibkr"

    def collect(self) -> dict[str, Any]:
        accounts=self.http.get("/portfolio/accounts") or []
        ref=str(self.config.get("account_ref") or "")
        account_id=ref or str((accounts[0] if accounts else {}).get("accountId") or "")
        if not account_id: raise RuntimeError("IBKR Client Portal Gateway returned no account ID")
        ledger=self.http.get(f"/portfolio/{account_id}/ledger") or {}; base=ledger.get("BASE") or next(iter(ledger.values()), {})
        positions=self.http.get(f"/portfolio/{account_id}/positions/0") or []
        out=blank_snapshot(self.platform,str(base.get("currency") or self.config.get("quote_currency") or "USD"))
        equity=num(base.get("netliquidationvalue") or base.get("netLiquidationValue")); cash=num(base.get("cashbalance") or base.get("cashBalance")); upl=num(base.get("unrealizedpnl") or base.get("unrealizedPnL"))
        out["snapshot"].update({"balance":cash,"equity":equity,"free_margin":cash,"floating_profit":upl})
        assets=[]
        for row in positions:
            conid=str(row.get("conid") or row.get("contractId") or row.get("ticker") or ""); symbol=str(row.get("ticker") or row.get("contractDesc") or conid); qty=num(row.get("position")); value=num(row.get("mktValue") or row.get("marketValue"));
            if not conid: continue
            out["positions"].append({"ticket":f"ibkr:{conid}","symbol":symbol,"side":"buy" if qty>=0 else "sell","volume":abs(qty),"open_price":num(row.get("avgCost")),"current_price":num(row.get("mktPrice") or row.get("marketPrice")),"profit":num(row.get("unrealizedPnl") or row.get("unrealizedPnL")),"opened_at":None,"magic_number":0})
            assets.append({"provider":self.provider,"asset":symbol,"quantity":qty,"market_value":value,"currency":out["account"]["currency"]})
        out["assets"]=pct_allocations(assets)
        return out


def build_adapter(provider: str, transport: ReadOnlyHttpClient, credentials: Mapping[str, str], config: Mapping[str, Any]) -> BaseAdapter:
    adapters={"ibkr":IbkrAdapter,"alpaca":AlpacaAdapter,"binance":BinanceAdapter,"bybit":BybitAdapter,"okx":OkxAdapter}
    if provider not in adapters: raise ValueError(f"Unsupported provider: {provider}")
    return adapters[provider](transport,credentials,config)
