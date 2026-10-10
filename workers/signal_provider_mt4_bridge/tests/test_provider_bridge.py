from __future__ import annotations

import json
import sys
import tempfile
import time
import unittest
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parents[1]))

from mt4_provider_bridge import BridgeConfig, MT4ProviderBridgeError, MT4ReadOnlyFileBridge
from provider_relay_core import AtomicRelayLedger, RelayConfig


class MT4ProviderBridgeTest(unittest.TestCase):
    def write(self,path:Path,positions,generated_at=None,connected=True):
        path.write_text(json.dumps({'generated_at':generated_at or int(time.time()),'connected':connected,'account_login':98765432,'account_server':'Broker-Demo','positions':positions}),encoding='utf-8')
    def test_snapshot_roundtrip_and_masking(self):
        with tempfile.TemporaryDirectory() as tmp:
            path=Path(tmp)/'snapshot.json';self.write(path,[{'ticket':5,'symbol':'EURUSD','side':'buy','volume':1,'price':1.1,'stop_loss':1.0,'take_profit':1.3}])
            bridge=MT4ReadOnlyFileBridge(BridgeConfig(path,stable_read_delay_seconds=0,expected_login=98765432))
            self.assertEqual(bridge.positions()[0]['provider_position_ref'],'5');self.assertTrue(bridge.identity()['account_masked'].endswith('5432'))
    def test_stale_or_disconnected_snapshot_fails_closed(self):
        with tempfile.TemporaryDirectory() as tmp:
            path=Path(tmp)/'snapshot.json';self.write(path,[],int(time.time())-100,True);bridge=MT4ReadOnlyFileBridge(BridgeConfig(path,max_age_seconds=5,stable_read_delay_seconds=0))
            with self.assertRaises(MT4ProviderBridgeError): bridge.positions()
            self.write(path,[],connected=False)
            with self.assertRaises(MT4ProviderBridgeError): bridge.positions()
    def test_diff_core_emits_open_modify_close(self):
        with tempfile.TemporaryDirectory() as tmp:
            ledger=AtomicRelayLedger(RelayConfig(Path(tmp)/'ledger.json','mt4-relay',False));base={'provider_position_ref':'11','symbol':'EURUSD','side':'sell','volume':1,'price':1.2}
            self.assertEqual(ledger.observe([base]),[])
            modified={**base,'volume':0.7};self.assertEqual(ledger.observe([modified])[0]['event_type'],'modify')
            self.assertEqual(ledger.flush(lambda event:{'ok':True}),1)
            self.assertEqual(ledger.observe([])[0]['event_type'],'close')


if __name__=='__main__': unittest.main()
