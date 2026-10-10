from __future__ import annotations

import sys
import tempfile
import unittest
from pathlib import Path
from types import SimpleNamespace

sys.path.insert(0, str(Path(__file__).resolve().parents[1]))
from mt5_real_driver import AtomicTicketLedger, MT5RealDriver, RealSafetyError  # noqa: E402


class FakeMT5:
    ACCOUNT_TRADE_MODE_REAL = 2
    TRADE_ACTION_DEAL = 1
    TRADE_ACTION_SLTP = 6
    ORDER_TYPE_BUY = 0
    ORDER_TYPE_SELL = 1
    ORDER_TIME_GTC = 0
    ORDER_FILLING_RETURN = 2
    TRADE_RETCODE_DONE = 10009
    TRADE_RETCODE_DONE_PARTIAL = 10010
    POSITION_TYPE_BUY = 0

    def __init__(self, trade_mode=2, login=12345678):
        self.trade_mode = trade_mode
        self.login = login
        self.sent = []
        self.positions = []

    def initialize(self): return True
    def shutdown(self): return None
    def last_error(self): return (0, "ok")
    def account_info(self): return SimpleNamespace(trade_mode=self.trade_mode, login=self.login, server="Real-Server", balance=10000, equity=10000, trade_allowed=True, trade_expert=True)
    def terminal_info(self): return SimpleNamespace(connected=True, trade_allowed=True, tradeapi_disabled=False)
    def symbol_info(self, symbol): return SimpleNamespace(visible=True, point=0.00001)
    def symbol_select(self, symbol, visible): return True
    def symbol_info_tick(self, symbol): return SimpleNamespace(ask=1.1002, bid=1.1000)
    def order_check(self, request): return SimpleNamespace(retcode=0, comment="Done")
    def order_send(self, request):
        self.sent.append(dict(request))
        return SimpleNamespace(retcode=self.TRADE_RETCODE_DONE, order=900001, deal=900001, comment="Done")
    def positions_get(self): return self.positions


class MT5RealDriverTest(unittest.TestCase):
    def driver(self, mt5, login=12345678):
        return MT5RealDriver(mt5, AtomicTicketLedger(Path(tempfile.mkdtemp()) / "ledger.json"), expected_login=login)

    def test_demo_account_is_refused_before_order_send(self):
        mt5 = FakeMT5(trade_mode=0)
        with self.assertRaises(RealSafetyError):
            self.driver(mt5).execute({"execution_mode": "real_terminal", "real_money_enabled": True, "terminal_command_key": "cmd-test", "required_action": "real_open", "calculated_volume": 0.1, "event": {"event_uuid": "e1", "provider_position_ref": "p1", "symbol": "EURUSD", "side": "buy"}})
        self.assertEqual([], mt5.sent)

    def test_expected_login_is_mandatory_and_exact(self):
        with self.assertRaises(RealSafetyError):
            self.driver(FakeMT5(), login=0)
        with self.assertRaises(RealSafetyError):
            self.driver(FakeMT5(login=99), login=12345678).assert_real_ready()

    def test_real_open_modify_close_use_order_check_and_order_send(self):
        mt5 = FakeMT5()
        driver = self.driver(mt5)
        base = {"execution_mode": "real_terminal", "real_money_enabled": True, "terminal_command_key": "cmd-test", "calculated_volume": 0.1}
        opened = driver.execute({**base, "required_action": "real_open", "event": {"event_uuid": "e-open", "provider_position_ref": "p1", "symbol": "EURUSD", "side": "buy", "stop_loss": 1.0, "take_profit": 1.2}})
        self.assertEqual("real_executed", opened["status"])
        self.assertTrue(opened["real_account_verified"])
        driver.execute({**base, "required_action": "real_modify", "event": {"event_uuid": "e-mod", "provider_position_ref": "p1", "symbol": "EURUSD", "side": "buy", "stop_loss": 1.01, "take_profit": 1.21}})
        driver.execute({**base, "required_action": "real_close", "event": {"event_uuid": "e-close", "provider_position_ref": "p1", "symbol": "EURUSD", "side": "buy"}})
        self.assertEqual(3, len(mt5.sent))
        self.assertEqual(mt5.TRADE_ACTION_SLTP, mt5.sent[1]["action"])


if __name__ == "__main__":
    unittest.main()
