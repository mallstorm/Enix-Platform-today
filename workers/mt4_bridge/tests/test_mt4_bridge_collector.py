#!/usr/bin/env python3
from __future__ import annotations

import json
from pathlib import Path
import sys
import tempfile
import time
import unittest

ROOT = Path(__file__).resolve().parents[1]
sys.path.insert(0, str(ROOT))

from enix_mt4_bridge_collector import (  # noqa: E402
    MAX_SNAPSHOT_BYTES,
    VERSION,
    make_gateway,
    read_snapshot,
    run_once,
    validate_snapshot,
    worker_metadata,
)


def make_payload(login: str = "10001", server: str = "Broker-Demo", age_seconds: int = 0) -> dict:
    captured = time.strftime("%Y-%m-%d %H:%M:%S", time.gmtime(time.time() - age_seconds))
    return {
        "platform": "mt4",
        "captured_at": captured,
        "read_only_verified": True,
        "account": {"login": login, "server": server, "currency": "USD", "leverage": "1:100", "type": "demo"},
        "snapshot": {"captured_at": captured, "balance": 10000.0, "equity": 10025.0, "margin": 100.0, "free_margin": 9925.0, "floating_profit": 25.0, "drawdown_percent": 0.0},
        "positions": [{"ticket": "701", "symbol": "EURUSD", "side": "buy", "volume": 0.1, "open_price": 1.1, "current_price": 1.11, "profit": 25.0}],
        "orders": [{"ticket": "702", "symbol": "EURUSD", "side": "buy", "volume": 0.2, "price": 1.09, "status": "pending"}],
        "deals": [],
        "cash_flows": [],
    }


class FakeGateway:
    def __init__(self, job: dict):
        self.job = job
        self.metadata = None
        self.submissions: list[tuple[int, dict]] = []
        self.failures: list[tuple[int, str, dict]] = []

    def claim(self, metadata: dict) -> dict:
        self.metadata = metadata
        return self.job

    def submit(self, job_id: int, payload: dict) -> dict:
        self.submissions.append((job_id, payload))
        return {"ok": True, "job_id": job_id}

    def fail(self, job_id: int, message: str, details: dict) -> dict:
        self.failures.append((job_id, message, details))
        return {"ok": True, "job_id": job_id}


class TestMT4BridgeCollector(unittest.TestCase):
    def write_json(self, directory: str, payload: dict) -> Path:
        path = Path(directory) / "snapshot.json"
        path.write_text(json.dumps(payload), encoding="utf-8")
        return path

    def test_gateway_constructor_matches_dataclass_interface(self) -> None:
        client = make_gateway({
            "base_url": "http://localhost:8080",
            "worker_token": "tc_test",
            "worker_secret": "secret",
            "allow_insecure_http": True,
        })
        self.assertEqual(client.config.worker_token, "tc_test")
        self.assertIn(VERSION, client.config.user_agent)

    def test_worker_metadata_contains_heartbeat_capabilities(self) -> None:
        metadata = worker_metadata({"hostname": "mt4-vps-test"})
        self.assertEqual(metadata["platforms"], ["mt4"])
        self.assertEqual(metadata["driver"], "mt4_bridge")
        self.assertEqual(metadata["collector_version"], VERSION)
        self.assertIn("atomic_json", metadata["capabilities"])
        self.assertIn("read_only", metadata["capabilities"])

    def test_read_snapshot_accepts_fresh_stable_json(self) -> None:
        with tempfile.TemporaryDirectory() as directory:
            path = self.write_json(directory, make_payload())
            payload = read_snapshot(str(path), max_age_seconds=60, stable_delay_ms=0)
        self.assertEqual(payload["account"]["login"], "10001")

    def test_read_snapshot_rejects_stale_json(self) -> None:
        with tempfile.TemporaryDirectory() as directory:
            path = self.write_json(directory, make_payload(age_seconds=600))
            with self.assertRaisesRegex(RuntimeError, "устарел"):
                read_snapshot(str(path), max_age_seconds=60, stable_delay_ms=0)

    def test_read_snapshot_rejects_oversized_file(self) -> None:
        with tempfile.TemporaryDirectory() as directory:
            path = Path(directory) / "snapshot.json"
            path.write_bytes(b"x" * (MAX_SNAPSHOT_BYTES + 1))
            with self.assertRaisesRegex(RuntimeError, "2 МБ"):
                read_snapshot(str(path), max_age_seconds=60, stable_delay_ms=0)

    def test_validate_snapshot_checks_login_and_server(self) -> None:
        job = {"account": {"login": "10001"}, "broker": {"server": "Broker-Demo"}}
        payload = validate_snapshot(make_payload(), job)
        self.assertEqual(payload["platform"], "mt4")
        with self.assertRaisesRegex(RuntimeError, "Номер счёта"):
            validate_snapshot(make_payload(login="99999"), job)
        with self.assertRaisesRegex(RuntimeError, "сервер"):
            validate_snapshot(make_payload(server="Wrong-Server"), job)

    def test_run_once_submits_snapshot_and_heartbeat(self) -> None:
        with tempfile.TemporaryDirectory() as directory:
            path = self.write_json(directory, make_payload())
            gateway = FakeGateway({"job_id": 77, "account": {"login": "10001"}, "broker": {"server": "Broker-Demo"}})
            status = run_once({"snapshot_file": str(path), "stable_read_delay_ms": 0, "max_snapshot_age_seconds": 60}, gateway=gateway)
        self.assertEqual(status, "submitted")
        self.assertEqual(gateway.submissions[0][0], 77)
        self.assertEqual(gateway.metadata["driver"], "mt4_bridge")

    def test_run_once_reports_corrupt_snapshot(self) -> None:
        with tempfile.TemporaryDirectory() as directory:
            path = Path(directory) / "snapshot.json"
            path.write_text("{broken-json", encoding="utf-8")
            gateway = FakeGateway({"job_id": 78, "account": {"login": "10001"}, "broker": {"server": "Broker-Demo"}})
            status = run_once({"snapshot_file": str(path), "stable_read_delay_ms": 0, "max_snapshot_age_seconds": 60}, gateway=gateway)
        self.assertEqual(status, "failed")
        self.assertEqual(gateway.failures[0][0], 78)
        self.assertIn("JSON", gateway.failures[0][1])

    def test_run_once_idle_still_sends_metadata(self) -> None:
        gateway = FakeGateway({"job_id": 0, "message": "idle"})
        status = run_once({}, gateway=gateway)
        self.assertEqual(status, "idle")
        self.assertEqual(gateway.metadata["driver"], "mt4_bridge")

    def test_validate_snapshot_rejects_non_read_only_terminal(self):
        payload = make_payload()
        payload["read_only_verified"] = False
        job = {"account": {"login": "10001"}, "broker": {"server": "Broker-Demo"}}
        with self.assertRaisesRegex(RuntimeError, "read-only"):
            validate_snapshot(payload, job)


if __name__ == "__main__":
    unittest.main(verbosity=2)
