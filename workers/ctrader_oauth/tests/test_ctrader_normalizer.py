from __future__ import annotations

import sys
import unittest
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parents[1]))
from ctrader_normalizer import normalize_accounts, normalize_snapshot


class CTraderNormalizerTest(unittest.TestCase):
    def test_accounts_are_masked_and_classified(self):
        rows = normalize_accounts([{"ctidTraderAccountId": 12345678, "isLive": True, "brokerTitle": "Demo Broker", "depositAssetName": "eur"}])
        self.assertEqual(rows[0]["ctid_trader_account_id"], "12345678")
        self.assertEqual(rows[0]["account_login_masked"], "****5678")
        self.assertEqual(rows[0]["account_type"], "real")
        self.assertEqual(rows[0]["currency"], "EUR")

    def test_snapshot_is_normalized_without_execution_fields(self):
        payload = normalize_snapshot({
            "captured_at": 1710000000000,
            "account": {"depositAssetName": "usd", "isLive": False, "leverage": "1:100"},
            "trader": {"balance": 1000000, "usedMargin": 20000},
            "unrealized": {"netUnrealizedPnL": -5000},
            "symbols": {"1": "EURUSD"},
            "positions": [{"positionId": 10, "tradeData": {"symbolId": 1, "tradeSide": "BUY", "volume": 100}, "price": 1.1, "profit": -5000}],
            "orders": [{"orderId": 20, "tradeData": {"symbolId": 1, "tradeSide": "SELL", "volume": 50}, "orderType": "LIMIT", "limitPrice": 1.2}],
            "deals": [{"dealId": 30, "symbolId": 1, "tradeSide": "SELL", "volume": 100, "executionPrice": 1.15, "grossProfit": 2500, "executionTimestamp": 1710000000000}],
            "cash_flows": [{"transactionId": 40, "type": "DEPOSIT", "delta": 10000, "changeBalanceTimestamp": 1710000000000}],
        })
        self.assertEqual(payload["platform"], "ctrader")
        self.assertEqual(payload["snapshot"]["balance"], 10000.0)
        self.assertEqual(payload["snapshot"]["equity"], 9950.0)
        self.assertEqual(payload["positions"][0]["symbol"], "EURUSD")
        self.assertEqual(payload["positions"][0]["ticket"], "10")
        self.assertEqual(payload["orders"][0]["side"], "sell")
        self.assertEqual(payload["deals"][0]["profit"], 25.0)
        self.assertEqual(payload["cash_flows"][0]["amount"], 100.0)
        self.assertEqual(payload["cash_flows"][0]["external_id"], "40")
        self.assertEqual(payload["positions"][0]["magic_number"], 0)


if __name__ == "__main__":
    unittest.main()
