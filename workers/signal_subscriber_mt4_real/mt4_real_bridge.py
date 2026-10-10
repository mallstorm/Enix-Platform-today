from __future__ import annotations

import json
import os
import tempfile
import time
from dataclasses import dataclass
from pathlib import Path
from typing import Any, Dict


class MT4RealBridgeError(RuntimeError):
    pass


def atomic_json_write(path: Path, payload: Dict[str, Any]) -> None:
    path.parent.mkdir(parents=True, exist_ok=True)
    fd, tmp_name = tempfile.mkstemp(prefix='.enix-mt4-real-', suffix='.json', dir=str(path.parent))
    try:
        with os.fdopen(fd, 'w', encoding='utf-8') as handle:
            json.dump(payload, handle, ensure_ascii=False, separators=(',', ':'), sort_keys=True)
            handle.flush()
            os.fsync(handle.fileno())
        os.replace(tmp_name, path)
    finally:
        if os.path.exists(tmp_name):
            os.unlink(tmp_name)


@dataclass(frozen=True)
class BridgeConfig:
    command_file: Path
    result_file: Path
    state_file: Path
    result_timeout_seconds: int = 20
    poll_interval_seconds: float = 0.25


class MT4RealFileBridge:
    """Local file bridge. Real trading is performed only inside the guarded MQL4 EA."""

    def __init__(self, config: BridgeConfig):
        self.config = config

    def execute(self, job: Dict[str, Any]) -> Dict[str, Any]:
        if job.get('execution_mode') != 'real_terminal' or job.get('real_money_enabled') is not True:
            raise MT4RealBridgeError('Only real_terminal jobs with real_money_enabled=true are accepted')
        command_key = str(job.get('terminal_command_key', '')).strip()
        if not command_key:
            raise MT4RealBridgeError('terminal_command_key is required for MT4 real-terminal execution')
        action = str(job.get('required_action', ''))
        if action not in {'real_open', 'real_modify', 'real_close'}:
            raise MT4RealBridgeError('Unsupported MT4 real action')
        event = job.get('event')
        if not isinstance(event, dict):
            raise MT4RealBridgeError('Job event is missing')
        job_id = int(job.get('job_id', 0) or 0)
        if job_id <= 0:
            raise MT4RealBridgeError('Positive job_id is required')
        command = {
            'protocol': 'enix-signals-mt4-real',
            'job_id': job_id,
            'execution_mode': 'real_terminal',
            'real_money_enabled': True,
            'required_action': action,
            'terminal_command_key': command_key,
            'calculated_volume': float(job.get('calculated_volume', 0) or 0),
            'event': event,
            'created_at_epoch': int(time.time()),
        }
        atomic_json_write(self.config.command_file, command)
        deadline = time.time() + max(1, self.config.result_timeout_seconds)
        while time.time() < deadline:
            if self.config.result_file.exists():
                result = self._read_json(self.config.result_file)
                if int(result.get('job_id', 0) or 0) == job_id:
                    self._verify_real_result(result)
                    answer = dict(result.get('result', {}))
                    answer.update({'terminal_command_key': command_key, 'event_uuid': str(event.get('event_uuid', '')), 'client_execution_ref': f"mt4-real-{event.get('event_uuid', '')}", 'idempotent_replay': False, 'requested_price': float(event.get('price', 0) or 0)})
                    return answer
            time.sleep(max(0.05, self.config.poll_interval_seconds))
        raise MT4RealBridgeError('MT4 real EA did not return result before timeout')

    def state(self) -> Dict[str, Any]:
        state = self._read_json(self.config.state_file)
        self._verify_real_state(state)
        return {
            'positions': list(state.get('positions', [])),
            'balance': float(state.get('balance', 0) or 0),
            'equity': float(state.get('equity', 0) or 0),
            'ledger_version': int(state.get('ledger_version', 1) or 1),
            'execution_mode': 'real_terminal',
            'terminal_platform': 'mt4',
            'real_account_verified': True,
            'real_money_enabled': True,
            'account_masked': str(state.get('account_masked', '')),
            'server_masked': str(state.get('server_masked', '')),
        }

    def identity(self) -> Dict[str, Any]:
        state = self.state()
        return {
            'execution_mode': 'real_terminal',
            'terminal_platform': 'mt4',
            'real_account_verified': True,
            'real_money_enabled': True,
            'account_masked': state['account_masked'],
            'server_masked': state['server_masked'],
        }

    def _read_json(self, path: Path) -> Dict[str, Any]:
        if not path.exists():
            raise MT4RealBridgeError(f'MT4 bridge file is missing: {path}')
        payload = json.loads(path.read_text(encoding='utf-8'))
        if not isinstance(payload, dict):
            raise MT4RealBridgeError('MT4 bridge JSON must be an object')
        return payload

    def _verify_real_result(self, payload: Dict[str, Any]) -> None:
        if payload.get('execution_mode') != 'real_terminal' or payload.get('real_money_enabled') is not True:
            raise MT4RealBridgeError('MT4 EA returned unsafe execution mode')
        result = payload.get('result')
        if not isinstance(result, dict) or result.get('real_account_verified') is not True or result.get('real_money_enabled') is not True:
            raise MT4RealBridgeError('MT4 EA did not attest real account')

    def _verify_real_state(self, state: Dict[str, Any]) -> None:
        if state.get('execution_mode') != 'real_terminal' or state.get('real_money_enabled') is not True or state.get('real_account_verified') is not True:
            raise MT4RealBridgeError('MT4 EA state is not verified as real-copy')
