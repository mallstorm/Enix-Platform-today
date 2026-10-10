# Enix Platform Signals MT5 Provider Relay

Read-only relay поставщика собственной системы Enix Platform Signals. Интеграции с MQL5 Signals нет.

Relay подключается к уже открытому локальному MT5 Terminal, читает `account_info`, `terminal_info` и `positions_get`, строит последовательные события `open / modify / close`, сохраняет durable outbox и отправляет HMAC heartbeat в real-only gateway 2.1.0. В пакете отсутствуют торговые вызовы и хранение пароля.

По умолчанию `emit_existing_positions=false`: при первом запуске текущие позиции становятся baseline и не копируются подписчикам автоматически.

## Endpoint-ы

```text
POST /api/trading/signals/real/v1/provider/heartbeat
POST /api/trading/signals/real/v1/provider/events
```

## Запуск

```bat
copy config.example.json config.json
pip install -r requirements.txt
run-worker.bat
```

Токен поставщика выпускается один раз в админке Enix Platform. Локальный ledger содержит только нормализованные позиции, sequence и outbox; реквизитов брокера в нём нет.
