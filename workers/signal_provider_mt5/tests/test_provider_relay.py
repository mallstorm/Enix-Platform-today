from __future__ import annotations

import sys
import tempfile
import unittest
from pathlib import Path
from types import SimpleNamespace

sys.path.insert(0, str(Path(__file__).resolve().parents[1]))

from mt5_read_only_provider import MT5ReadOnlyProvider, MT5ReadOnlyProviderError
from provider_relay_core import AtomicRelayLedger, RelayConfig


class FakeMT5:
    POSITION_TYPE_BUY = 0
    def __init__(self):
        self.calls=[];self.positions=[];self.connected=True;self.login=12345678
    def initialize(self): self.calls.append('initialize');return True
    def shutdown(self): self.calls.append('shutdown')
    def last_error(self): return (0,'ok')
    def account_info(self): self.calls.append('account_info');return SimpleNamespace(login=self.login,server='Broker-Demo')
    def terminal_info(self): self.calls.append('terminal_info');return SimpleNamespace(connected=self.connected)
    def positions_get(self): self.calls.append('positions_get');return list(self.positions)


class ProviderRelayTest(unittest.TestCase):
    def test_mt5_driver_is_observation_only(self):
        mt5=FakeMT5();mt5.positions=[SimpleNamespace(ticket=77,symbol='EURUSD',type=0,volume=0.5,price_open=1.1,price_current=1.2,sl=1.0,tp=1.3)]
        driver=MT5ReadOnlyProvider(mt5,12345678);driver.initialize();rows=driver.positions();driver.shutdown()
        self.assertEqual(rows[0]['provider_position_ref'],'77');self.assertEqual(rows[0]['side'],'buy');self.assertNotIn('order_send',mt5.calls);self.assertFalse(hasattr(driver,'order_send'))
    def test_disconnect_fails_closed(self):
        mt5=FakeMT5();mt5.connected=False;driver=MT5ReadOnlyProvider(mt5)
        with self.assertRaises(MT5ReadOnlyProviderError): driver.positions()
    def test_durable_outbox_sequence_and_retry(self):
        with tempfile.TemporaryDirectory() as tmp:
            ledger=AtomicRelayLedger(RelayConfig(Path(tmp)/'ledger.json','relay-test',False))
            self.assertEqual(ledger.observe([{'provider_position_ref':'1','symbol':'EURUSD','side':'buy','volume':1,'price':1.1}]),[])
            events=ledger.observe([{'provider_position_ref':'1','symbol':'EURUSD','side':'buy','volume':0.5,'price':1.2}])
            self.assertEqual(events[0]['event_type'],'modify');self.assertEqual(events[0]['sequence_no'],1)
            attempts=[]
            def flaky(event):
                attempts.append(event.copy())
                if len(attempts)==1: raise RuntimeError('network')
                return {'ok':True}
            with self.assertRaises(RuntimeError): ledger.flush(flaky)
            self.assertEqual(ledger.state()['outbox_count'],1)
            self.assertEqual(ledger.flush(flaky),1);self.assertEqual(attempts[0]['event_uuid'],attempts[1]['event_uuid'])
            close=ledger.observe([]);self.assertEqual(close[0]['event_type'],'close');self.assertEqual(close[0]['sequence_no'],2)


if __name__=='__main__': unittest.main()
