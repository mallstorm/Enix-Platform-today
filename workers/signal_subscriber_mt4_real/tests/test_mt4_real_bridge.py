from __future__ import annotations

import json
import sys
import tempfile
import threading
import time
import unittest
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parents[1]))
from mt4_real_bridge import BridgeConfig, MT4RealBridgeError, MT4RealFileBridge, atomic_json_write  # noqa: E402


class MT4RealBridgeTest(unittest.TestCase):
    def setUp(self):
        self.root = Path(tempfile.mkdtemp())
        self.command = self.root / 'command.json'
        self.result = self.root / 'result.json'
        self.state_file = self.root / 'state.json'
        atomic_json_write(self.state_file, {
            'execution_mode': 'real_terminal',
            'real_money_enabled': True,
            'real_account_verified': True,
            'account_masked': '****5678',
            'server_masked': '****Real',
            'balance': 10000,
            'equity': 10000,
            'positions': [],
        })
        self.bridge = MT4RealFileBridge(BridgeConfig(self.command, self.result, self.state_file, 2, 0.05))

    def test_state_requires_real_attestation(self):
        state = self.bridge.state()
        self.assertTrue(state['real_account_verified'])
        self.assertTrue(state['real_money_enabled'])
        atomic_json_write(self.state_file, {
            'execution_mode': 'real_terminal',
            'real_money_enabled': False,
            'real_account_verified': False,
        })
        with self.assertRaises(MT4RealBridgeError):
            self.bridge.state()

    def test_unsafe_job_refused_before_command_file(self):
        with self.assertRaises(MT4RealBridgeError):
            self.bridge.execute({'job_id': 1, 'execution_mode': 'demo_terminal', 'real_money_enabled': False})
        self.assertFalse(self.command.exists())

    def test_real_result_roundtrip(self):
        def ea_reply():
            deadline = time.time() + 1
            while time.time() < deadline:
                if self.command.exists():
                    payload = json.loads(self.command.read_text(encoding='utf-8'))
                    atomic_json_write(self.result, {
                        'job_id': payload['job_id'],
                        'execution_mode': 'real_terminal',
                        'real_money_enabled': True,
                        'result': {
                            'status': 'real_executed',
                            'local_position_ref': 'mt4-real-****9001',
                            'terminal_ticket_masked': '****9001',
                            'terminal_platform': 'mt4',
                            'symbol': 'EURUSD',
                            'side': 'buy',
                            'volume': 0.1,
                            'price': 1.1,
                            'requested_price': 1.1,
                            'slippage_points': 0,
                            'real_account_verified': True,
                            'real_money_enabled': True,
                            'execution_mode': 'real_terminal',
                            'account_masked': '****5678',
                            'server_masked': '****Real',
                        },
                    })
                    return
                time.sleep(0.02)

        thread = threading.Thread(target=ea_reply)
        thread.start()
        result = self.bridge.execute({
            'job_id': 7,
            'execution_mode': 'real_terminal',
            'real_money_enabled': True,
            'terminal_command_key': 'cmd-test-real',
            'required_action': 'real_open',
            'calculated_volume': 0.1,
            'event': {
                'provider_position_ref': 'p1',
                'event_uuid': 'e1',
                'symbol': 'EURUSD',
            },
        })
        thread.join()
        self.assertEqual('real_executed', result['status'])
        self.assertTrue(result['real_account_verified'])
        self.assertTrue(result['real_money_enabled'])
        self.assertEqual('cmd-test-real', result['terminal_command_key'])


if __name__ == '__main__':
    unittest.main()
