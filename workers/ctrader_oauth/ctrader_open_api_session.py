#!/usr/bin/env python3
"""One-shot read-only cTrader Open API SDK session.

The module imports the official Spotware SDK lazily. It intentionally uses only
account-list, account-auth, trader, reconcile, symbol-list, deal-history and
cash-flow-history messages. There are no execution requests in this package.
"""
from __future__ import annotations

import argparse
import json
import sys
import time
from pathlib import Path
from typing import Any, Dict, List

from ctrader_normalizer import normalize_accounts, normalize_snapshot


def _message_to_dict(message: Any) -> Dict[str, Any]:
    from google.protobuf.json_format import MessageToDict
    return MessageToDict(message, preserving_proto_field_name=False)


def _week_windows(days: int) -> List[tuple[int, int]]:
    end_ms = int(time.time() * 1000)
    start_ms = end_ms - max(1, min(days, 365)) * 86400 * 1000
    windows: List[tuple[int, int]] = []
    cursor = start_ms
    while cursor < end_ms:
        stop = min(end_ms, cursor + 7 * 86400 * 1000)
        windows.append((cursor, stop))
        cursor = stop + 1
    return windows


def collect(job: Dict[str, Any]) -> Dict[str, Any]:
    try:
        from ctrader_open_api import Client, EndPoints, Protobuf, TcpProtocol
        from ctrader_open_api.messages.OpenApiMessages_pb2 import (
            ProtoOAAccountAuthReq,
            ProtoOAApplicationAuthReq,
            ProtoOAAssetListReq,
            ProtoOACashFlowHistoryListReq,
            ProtoOADealListReq,
            ProtoOAGetAccountListByAccessTokenReq,
            ProtoOAGetPositionUnrealizedPnLReq,
            ProtoOAReconcileReq,
            ProtoOASymbolsListReq,
            ProtoOATraderReq,
        )
        from twisted.internet import defer, reactor
    except ImportError as exc:
        raise RuntimeError("Установите официальный SDK: pip install ctrader-open-api") from exc

    oauth = dict(job.get("oauth") or {})
    access_token = str(oauth.get("access_token") or "")
    client_id = str(oauth.get("client_id") or "")
    client_secret = str(oauth.get("client_secret") or "")
    if not access_token or not client_id or not client_secret:
        raise RuntimeError("Задание не содержит OAuth-реквизиты cTrader")
    action = str(job.get("action") or "")
    account_row = dict(job.get("account") or {})
    account_id = int(account_row.get("ctid_trader_account_id") or 0)
    result: Dict[str, Any] = {}
    failure: List[BaseException] = []
    client = Client(EndPoints.PROTOBUF_LIVE_HOST, EndPoints.PROTOBUF_PORT, TcpProtocol)

    @defer.inlineCallbacks
    def run_flow() -> Any:
        try:
            auth = ProtoOAApplicationAuthReq(clientId=client_id, clientSecret=client_secret)
            yield client.send(auth)
            if action == "discover_accounts":
                response = yield client.send(ProtoOAGetAccountListByAccessTokenReq(accessToken=access_token))
                payload = _message_to_dict(Protobuf.extract(response))
                result.update({"accounts": normalize_accounts(payload.get("ctidTraderAccount") or payload.get("ctidTraderAccounts") or [])})
                return
            if action != "sync_account" or account_id <= 0:
                raise RuntimeError("Неизвестное действие или отсутствует ctidTraderAccountId")
            yield client.send(ProtoOAAccountAuthReq(ctidTraderAccountId=account_id, accessToken=access_token))
            trader_payload = _message_to_dict(Protobuf.extract((yield client.send(ProtoOATraderReq(ctidTraderAccountId=account_id)))))
            symbols_payload = _message_to_dict(Protobuf.extract((yield client.send(ProtoOASymbolsListReq(ctidTraderAccountId=account_id, includeArchivedSymbols=False)))))
            reconcile_payload = _message_to_dict(Protobuf.extract((yield client.send(ProtoOAReconcileReq(ctidTraderAccountId=account_id)))))
            unrealized_payload = _message_to_dict(Protobuf.extract((yield client.send(ProtoOAGetPositionUnrealizedPnLReq(ctidTraderAccountId=account_id)))))
            symbols = {str(row.get("symbolId")): str(row.get("symbolName") or row.get("symbolId")) for row in symbols_payload.get("symbol", [])}
            deals: List[Dict[str, Any]] = []
            flows: List[Dict[str, Any]] = []
            for start_ms, end_ms in _week_windows(int(job.get("history_days") or 365)):
                deal_payload = _message_to_dict(Protobuf.extract((yield client.send(ProtoOADealListReq(ctidTraderAccountId=account_id, fromTimestamp=start_ms, toTimestamp=end_ms)))))
                deals.extend(deal_payload.get("deal") or [])
                flow_payload = _message_to_dict(Protobuf.extract((yield client.send(ProtoOACashFlowHistoryListReq(ctidTraderAccountId=account_id, fromTimestamp=start_ms, toTimestamp=end_ms)))))
                flows.extend(flow_payload.get("cashFlow") or [])
                time.sleep(0.22)  # Historical requests: stay below documented limits.
            account = dict(account_row)
            account.update(dict(trader_payload.get("trader") or {}))
            bundle = {
                "captured_at": int(time.time() * 1000), "account": account,
                "trader": dict(trader_payload.get("trader") or {}), "symbols": symbols,
                "positions": reconcile_payload.get("position") or [], "orders": reconcile_payload.get("order") or [],
                "unrealized": dict(unrealized_payload), "deals": deals, "cash_flows": flows,
            }
            result.update(normalize_snapshot(bundle))
        except BaseException as exc:  # propagate after reactor stop
            failure.append(exc)
        finally:
            try:
                client.stopService()
            finally:
                reactor.stop()

    def connected(_: Any) -> None:
        run_flow()

    client.setConnectedCallback(connected)
    client.startService()
    reactor.run()
    if failure:
        raise RuntimeError(str(failure[0])) from failure[0]
    return result


def main() -> int:
    parser = argparse.ArgumentParser(description="One-shot Enix Platform cTrader Open API read-only session")
    parser.add_argument("--job", required=True)
    parser.add_argument("--output", required=True)
    args = parser.parse_args()
    try:
        job = json.loads(Path(args.job).read_text(encoding="utf-8"))
        payload = collect(job)
        Path(args.output).write_text(json.dumps(payload, ensure_ascii=False, separators=(",", ":")), encoding="utf-8")
        return 0
    except Exception as exc:
        print(str(exc), file=sys.stderr)
        return 1


if __name__ == "__main__":
    raise SystemExit(main())
