#!/usr/bin/env python3
"""HMAC client for the Enix Platform Live/Auto connector gateway."""
from __future__ import annotations

import hashlib
import hmac
import json
import secrets
import time
import urllib.error
import urllib.parse
import urllib.request
from dataclasses import dataclass
from typing import Any, Dict


@dataclass(frozen=True)
class GatewayConfig:
    base_url: str
    worker_token: str
    worker_secret: str
    timeout_seconds: int = 30
    allow_insecure_http: bool = False
    user_agent: str = "Enix Platform-MT4-Bridge-Collector/2.1.0"


class GatewayError(RuntimeError):
    pass


class EnixGatewayClient:
    CLAIM_PATH = "/api/trading/connector/v1/jobs/claim"
    SUBMIT_PATH = "/api/trading/connector/v1/jobs/submit"
    FAIL_PATH = "/api/trading/connector/v1/jobs/fail"

    def __init__(self, config: GatewayConfig) -> None:
        self.config = config
        self.base_url = config.base_url.rstrip("/")
        parsed = urllib.parse.urlparse(self.base_url)
        if parsed.scheme not in {"https", "http"} or not parsed.netloc:
            raise GatewayError("base_url должен быть абсолютным HTTP(S)-адресом")
        if parsed.scheme != "https" and not config.allow_insecure_http:
            raise GatewayError("Для удалённого gateway требуется HTTPS")
        if not config.worker_token or not config.worker_secret:
            raise GatewayError("worker_token и worker_secret обязательны")

    def claim(self, metadata: Dict[str, Any]) -> Dict[str, Any]:
        return self._post(self.CLAIM_PATH, metadata)

    def submit(self, job_id: int, payload: Dict[str, Any]) -> Dict[str, Any]:
        return self._post(self.SUBMIT_PATH, {"job_id": int(job_id), "payload": payload})

    def fail(self, job_id: int, message: str, details: Dict[str, Any] | None = None) -> Dict[str, Any]:
        return self._post(self.FAIL_PATH, {"job_id": int(job_id), "message": message[:1000], "details": details or {}})

    def _post(self, path: str, payload: Dict[str, Any]) -> Dict[str, Any]:
        raw = json.dumps(payload, ensure_ascii=False, separators=(",", ":")).encode("utf-8")
        timestamp = str(int(time.time()))
        nonce = secrets.token_urlsafe(24)
        digest = hashlib.sha256(raw).hexdigest()
        canonical = f"{timestamp}\n{nonce}\n{digest}".encode("utf-8")
        signature = hmac.new(self.config.worker_secret.encode("utf-8"), canonical, hashlib.sha256).hexdigest()
        request = urllib.request.Request(
            self.base_url + path,
            data=raw,
            method="POST",
            headers={
                "Content-Type": "application/json",
                "Accept": "application/json",
                "X-Enix-Connector-Token": self.config.worker_token,
                "X-Enix-Connector-Timestamp": timestamp,
                "X-Enix-Connector-Nonce": nonce,
                "X-Enix-Connector-Signature": signature,
                "User-Agent": self.config.user_agent,
            },
        )
        try:
            with urllib.request.urlopen(request, timeout=max(5, int(self.config.timeout_seconds))) as response:
                body = response.read().decode("utf-8", errors="replace")
        except urllib.error.HTTPError as exc:
            body = exc.read().decode("utf-8", errors="replace")
            raise GatewayError(f"Gateway HTTP {exc.code}: {body[:500]}") from exc
        except urllib.error.URLError as exc:
            raise GatewayError(f"Gateway недоступен: {exc.reason}") from exc
        try:
            decoded = json.loads(body)
        except json.JSONDecodeError as exc:
            raise GatewayError("Gateway вернул некорректный JSON") from exc
        if not isinstance(decoded, dict):
            raise GatewayError("Gateway вернул неожиданный формат")
        if decoded.get("ok") is False:
            raise GatewayError(str(decoded.get("error") or "Gateway отклонил запрос"))
        data = decoded.get("data")
        return data if isinstance(data, dict) else decoded
