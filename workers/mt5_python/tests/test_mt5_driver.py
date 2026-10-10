#!/usr/bin/env python3
from __future__ import annotations

import sys
from collections import namedtuple
from pathlib import Path
import unittest

ROOT = Path(__file__).resolve().parents[1]
sys.path.insert(0, str(ROOT))
from mt5_driver import MT5ReadOnlyDriver  # noqa: E402

Row = namedtuple("Row", "login currency leverage trade_mode balance equity margin margin_free profit")
Position = namedtuple("Position", "ticket symbol type volume price_open price_current profit time magic")
Order = namedtuple("Order", "ticket symbol type volume_current volume_initial price_open state magic")
Deal = namedtuple("Deal", "ticket type entry position_id order symbol volume price commission swap profit time magic")


class FakeMT5:
    ACCOUNT_TRADE_MODE_DEMO = 0
    ACCOUNT_TRADE_MODE_CONTEST = 2
    DEAL_TYPE_BALANCE = 2
    DEAL_TYPE_CREDIT = 3
    DEAL_ENTRY_IN = 0
    DEAL_ENTRY_OUT = 1
    DEAL_ENTRY_OUT_BY = 3

    def __init__(self):
        self.shutdown_called = False
        self.login_called = False

    def initialize(self, *args, **kwargs):
        return kwargs.get("login") == 10001 and kwargs.get("password") == "INVESTOR"

    def login(self, login, **kwargs):
        self.login_called = login == 10001 and kwargs.get("server") == "Broker-Demo"
        return self.login_called

    def shutdown(self):
        self.shutdown_called = True

    def last_error(self):
        return (0, "ok")

    def account_info(self):
        return {"login": 10001, "currency": "USD", "leverage": 100, "trade_mode": self.ACCOUNT_TRADE_MODE_DEMO, "trade_allowed": False, "company": "Broker Ltd", "server": "Broker-Demo", "balance": 10000.0, "equity": 10100.0, "margin": 100.0, "margin_free": 10000.0, "profit": 100.0}

    def terminal_info(self):
        return {"connected": True, "ping_last": 35000}

    def positions_get(self):
        return [Position(701, "EURUSD", 0, 0.1, 1.1, 1.11, 100.0, 1700000000, 4242)]

    def orders_get(self):
        return [Order(702, "EURUSD", 1, 0.2, 0.2, 1.09, 1, 4242)]

    def history_deals_get(self, date_from, date_to):
        return [
            Deal(801, 2, 0, 0, 0, "", 0.0, 0.0, 0.0, 0.0, 500.0, 1699990000, 0),
            Deal(802, 0, 0, 900, 901, "EURUSD", 0.1, 1.1, 0.0, 0.0, 0.0, 1700000000, 4242),
            Deal(803, 1, 1, 900, 901, "EURUSD", 0.1, 1.12, -1.0, -0.5, 200.0, 1700003600, 4242),
        ]


class TestMT5ReadOnlyDriver(unittest.TestCase):
    def test_collect_normalizes_account_positions_orders_deals_and_flows(self) -> None:
        fake = FakeMT5()
        payload = MT5ReadOnlyDriver(history_days=30, mt5_module=fake).collect(
            {"login": "10001", "investor_password": "INVESTOR"}, {"server": "Broker-Demo"}
        )
        self.assertTrue(fake.login_called and fake.shutdown_called)
        self.assertEqual(payload["platform"], "mt5")
        self.assertEqual(payload["account"]["login"], "10001")
        self.assertEqual(payload["snapshot"]["balance"], 10000.0)
        self.assertEqual(payload["terminal"]["ping_last_ms"], 35)
        self.assertEqual(payload["account"]["company"], "Broker Ltd")
        self.assertEqual(payload["account"]["server"], "Broker-Demo")
        self.assertEqual(payload["positions"][0]["ticket"], "701")
        self.assertEqual(payload["orders"][0]["ticket"], "702")
        self.assertEqual(payload["positions"][0]["magic_number"], 4242)
        self.assertEqual(payload["orders"][0]["magic_number"], 4242)
        self.assertEqual(payload["deals"][0]["magic_number"], 4242)
        self.assertEqual(payload["deals"][0]["open_price"], 1.1)
        self.assertEqual(payload["cash_flows"][0]["flow_type"], "deposit")


if __name__ == "__main__":
    unittest.main(verbosity=2)
