"""Minimal GET-only HTTP transport for Enix Platform external read-only adapters."""
from __future__ import annotations

import json
import ssl
import urllib.error
import urllib.parse
import urllib.request
from typing import Any, Mapping


class ReadOnlyHttpError(RuntimeError):
    pass


class ReadOnlyHttpClient:
    """HTTP client deliberately exposing GET only. No generic request/write API exists."""

    def __init__(self, base_url: str, *, timeout: float = 25.0, allow_local_unverified_tls: bool = False) -> None:
        self.base_url = base_url.rstrip("/")
        self.timeout = timeout
        self.allow_local_unverified_tls = bool(allow_local_unverified_tls)
        parsed = urllib.parse.urlsplit(self.base_url)
        if parsed.scheme != "https":
            raise ValueError("External API base URL must use HTTPS")
        if self.allow_local_unverified_tls and parsed.hostname not in {"localhost", "127.0.0.1", "::1"}:
            raise ValueError("Unverified TLS is permitted only for a local IBKR gateway")

    def get(self, path: str, *, params: Mapping[str, Any] | None = None, headers: Mapping[str, str] | None = None) -> Any:
        if not path.startswith("/"):
            raise ValueError("API path must start with /")
        query = urllib.parse.urlencode([(k, str(v)) for k, v in (params or {}).items() if v is not None])
        url = self.base_url + path + (("?" + query) if query else "")
        request = urllib.request.Request(url=url, method="GET", headers={"Accept": "application/json", **dict(headers or {})})
        context = ssl._create_unverified_context() if self.allow_local_unverified_tls else ssl.create_default_context()
        try:
            with urllib.request.urlopen(request, timeout=self.timeout, context=context) as response:
                raw = response.read(4 * 1024 * 1024 + 1)
                if len(raw) > 4 * 1024 * 1024:
                    raise ReadOnlyHttpError("External API response exceeds 4 MiB")
                return json.loads(raw.decode("utf-8")) if raw else {}
        except (urllib.error.URLError, urllib.error.HTTPError, json.JSONDecodeError) as exc:
            raise ReadOnlyHttpError(f"GET {path} failed: {exc}") from exc
