from __future__ import annotations

import hashlib
import hmac
import json
import secrets
import time
import urllib.error
import urllib.request
from dataclasses import dataclass
from typing import Any, Dict


@dataclass(frozen=True)
class GatewayConfig:
    base_url: str
    token: str
    secret: str
    timeout_seconds: int = 20


class GatewayError(RuntimeError):
    pass


class EnixSignalProviderGateway:
    """HMAC client for provider heartbeat and provider events only."""

    def __init__(self, config: GatewayConfig):
        self.config = config

    def heartbeat(self, payload: Dict[str, Any]) -> Dict[str, Any]:
        return self._post('/api/trading/signals/real/v1/provider/heartbeat', 'heartbeat', payload)

    def event(self, payload: Dict[str, Any]) -> Dict[str, Any]:
        return self._post('/api/trading/signals/real/v1/provider/events', 'event', payload)

    def _post(self, path: str, scope: str, payload: Dict[str, Any]) -> Dict[str, Any]:
        body = json.dumps(payload, ensure_ascii=False, separators=(',', ':')).encode('utf-8')
        timestamp = str(int(time.time()))
        nonce = secrets.token_urlsafe(18)
        canonical = f'{scope}\n{timestamp}\n{nonce}\n'.encode('utf-8') + body
        signature = hmac.new(self.config.secret.encode('utf-8'), canonical, hashlib.sha256).hexdigest()
        request = urllib.request.Request(
            self.config.base_url.rstrip('/') + path,
            data=body,
            method='POST',
            headers={
                'Content-Type': 'application/json',
                'X-Enix-Signal-Token': self.config.token,
                'X-Enix-Signal-Timestamp': timestamp,
                'X-Enix-Signal-Nonce': nonce,
                'X-Enix-Signal-Signature': signature,
            },
        )
        try:
            with urllib.request.urlopen(request, timeout=self.config.timeout_seconds) as response:
                raw = response.read().decode('utf-8')
        except urllib.error.HTTPError as exc:
            raise GatewayError(f'HTTP {exc.code}: {exc.read().decode("utf-8", errors="replace")}') from exc
        except urllib.error.URLError as exc:
            raise GatewayError(f'Gateway connection failed: {exc.reason}') from exc
        decoded = json.loads(raw)
        if not isinstance(decoded, dict) or not decoded.get('ok'):
            raise GatewayError(str(decoded.get('error', 'Invalid Enix Platform response')) if isinstance(decoded, dict) else 'Invalid Enix Platform response')
        data = decoded.get('data', {})
        return data if isinstance(data, dict) else {}
