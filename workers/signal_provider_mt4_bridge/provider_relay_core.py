from __future__ import annotations

import hashlib
import json
import os
import tempfile
import time
from dataclasses import dataclass
from pathlib import Path
from typing import Any, Callable, Dict, Iterable, List


class RelayError(RuntimeError):
    pass


def _safe_ref(value: Any) -> str:
    raw = str(value).strip()
    allowed = ''.join(ch for ch in raw if ch.isalnum() or ch in '_.:@-')
    if not allowed:
        raise RelayError('provider_position_ref is empty')
    return allowed[:191]


def _safe_symbol(value: Any) -> str:
    raw = str(value).strip().upper()
    allowed = ''.join(ch for ch in raw if ch.isalnum() or ch in '._-')
    if not allowed:
        raise RelayError('symbol is empty')
    return allowed[:64]


def normalize_position(position: Dict[str, Any]) -> Dict[str, Any]:
    side = str(position.get('side', 'buy')).lower()
    if side not in {'buy', 'sell'}:
        raise RelayError('side must be buy or sell')
    return {
        'provider_position_ref': _safe_ref(position.get('provider_position_ref', '')),
        'symbol': _safe_symbol(position.get('symbol', '')),
        'side': side,
        'volume': max(0.0, float(position.get('volume', 0.0) or 0.0)),
        'price': max(0.0, float(position.get('price', 0.0) or 0.0)),
        'stop_loss': max(0.0, float(position.get('stop_loss', 0.0) or 0.0)),
        'take_profit': max(0.0, float(position.get('take_profit', 0.0) or 0.0)),
    }


def _material_change(before: Dict[str, Any], after: Dict[str, Any]) -> bool:
    for key in ('symbol', 'side'):
        if before.get(key) != after.get(key):
            return True
    for key in ('volume', 'stop_loss', 'take_profit'):
        if abs(float(before.get(key, 0.0)) - float(after.get(key, 0.0))) > 1e-9:
            return True
    return False


@dataclass(frozen=True)
class RelayConfig:
    ledger_file: Path
    relay_id: str
    emit_existing_positions: bool = False


class AtomicRelayLedger:
    """Durable provider outbox. Passwords and broker credentials never enter this file."""

    def __init__(self, config: RelayConfig):
        self.config = config

    def load(self) -> Dict[str, Any]:
        path = self.config.ledger_file
        if not path.exists():
            return {'version': 1, 'sequence_no': 0, 'bootstrapped': False, 'positions': {}, 'outbox': []}
        try:
            data = json.loads(path.read_text(encoding='utf-8'))
        except (OSError, json.JSONDecodeError) as exc:
            raise RelayError(f'provider ledger is unreadable: {exc}') from exc
        if not isinstance(data, dict):
            raise RelayError('provider ledger must be a JSON object')
        data.setdefault('version', 1)
        data.setdefault('sequence_no', 0)
        data.setdefault('bootstrapped', False)
        data.setdefault('positions', {})
        data.setdefault('outbox', [])
        if not isinstance(data['positions'], dict) or not isinstance(data['outbox'], list):
            raise RelayError('provider ledger has invalid shape')
        return data

    def save(self, ledger: Dict[str, Any]) -> None:
        path = self.config.ledger_file
        path.parent.mkdir(parents=True, exist_ok=True)
        fd, tmp_name = tempfile.mkstemp(prefix=path.name + '.', suffix='.tmp', dir=str(path.parent))
        try:
            with os.fdopen(fd, 'w', encoding='utf-8') as handle:
                json.dump(ledger, handle, ensure_ascii=False, separators=(',', ':'), sort_keys=True)
                handle.flush()
                os.fsync(handle.fileno())
            os.replace(tmp_name, path)
        finally:
            if os.path.exists(tmp_name):
                os.unlink(tmp_name)

    def observe(self, positions: Iterable[Dict[str, Any]], occurred_at: str | None = None) -> List[Dict[str, Any]]:
        ledger = self.load()
        current = {p['provider_position_ref']: p for p in (normalize_position(item) for item in positions)}
        previous = {str(k): normalize_position(v) for k, v in dict(ledger.get('positions', {})).items()}
        now = occurred_at or time.strftime('%Y-%m-%d %H:%M:%S', time.gmtime())
        if not bool(ledger.get('bootstrapped')) and not self.config.emit_existing_positions:
            ledger['positions'] = current
            ledger['bootstrapped'] = True
            ledger['version'] = int(ledger.get('version', 1)) + 1
            self.save(ledger)
            return []
        new_events: List[Dict[str, Any]] = []
        for ref in sorted(current):
            item = current[ref]
            if ref not in previous:
                new_events.append(self._event(ledger, 'open', item, now))
            elif _material_change(previous[ref], item):
                new_events.append(self._event(ledger, 'modify', item, now))
        for ref in sorted(previous):
            if ref not in current:
                last = dict(previous[ref])
                last['volume'] = 0.0
                new_events.append(self._event(ledger, 'close', last, now))
        ledger['positions'] = current
        ledger['bootstrapped'] = True
        ledger['outbox'] = list(ledger.get('outbox', [])) + new_events
        ledger['version'] = int(ledger.get('version', 1)) + 1
        self.save(ledger)
        return new_events

    def flush(self, send: Callable[[Dict[str, Any]], Dict[str, Any]]) -> int:
        ledger = self.load()
        outbox = list(ledger.get('outbox', []))
        sent = 0
        while outbox:
            event = dict(outbox[0])
            response = send(event)
            if not isinstance(response, dict) or not response.get('ok', True):
                raise RelayError('gateway rejected provider event')
            outbox.pop(0)
            ledger['outbox'] = outbox
            ledger['version'] = int(ledger.get('version', 1)) + 1
            self.save(ledger)
            sent += 1
        return sent

    def state(self) -> Dict[str, Any]:
        ledger = self.load()
        return {
            'relay_id': self.config.relay_id,
            'sequence_no': int(ledger.get('sequence_no', 0)),
            'positions_count': len(dict(ledger.get('positions', {}))),
            'outbox_count': len(list(ledger.get('outbox', []))),
            'bootstrapped': bool(ledger.get('bootstrapped')),
        }

    def _event(self, ledger: Dict[str, Any], event_type: str, item: Dict[str, Any], occurred_at: str) -> Dict[str, Any]:
        sequence = int(ledger.get('sequence_no', 0)) + 1
        ledger['sequence_no'] = sequence
        basis = f"{self.config.relay_id}:{sequence}:{event_type}:{item['provider_position_ref']}"
        event_uuid = 'relay_' + hashlib.sha256(basis.encode('utf-8')).hexdigest()[:32]
        return {
            'event_uuid': event_uuid,
            'sequence_no': sequence,
            'event_type': event_type,
            'provider_position_ref': item['provider_position_ref'],
            'symbol': item['symbol'],
            'side': item['side'],
            'volume': float(item.get('volume', 0.0)),
            'price': float(item.get('price', 0.0)),
            'stop_loss': float(item.get('stop_loss', 0.0)),
            'take_profit': float(item.get('take_profit', 0.0)),
            'occurred_at': occurred_at,
        }
