# Enix Platform Signals MT4 read-only Provider Bridge 2.1.0

Read-only bridge поставщика собственной системы Enix Platform Signals. Интеграции с MQL5 Signals нет.

MQL4 EA только читает market-позиции через `OrdersTotal()` и `OrderSelect()` и атомарно пишет локальный JSON snapshot. Python relay читает snapshot, строит последовательные события `open / modify / close`, сохраняет durable outbox и отправляет HMAC heartbeat в real-only gateway 2.1.0. В пакете отсутствуют торговые команды и хранение пароля.

По умолчанию `emit_existing_positions=false`: первый снимок становится baseline и не копируется подписчикам автоматически.

## Endpoint-ы

```text
POST /api/trading/signals/real/v1/provider/heartbeat
POST /api/trading/signals/real/v1/provider/events
```

## Установка

1. Скомпилируйте `EnixPlatform_Signals_MT4_ReadOnly_Provider_Bridge.mq4` в MetaEditor.
2. Подключите EA к одному графику открытого MT4 Terminal.
3. Скопируйте `config.example.json` в `config.json` и заполните одноразовые provider token и secret из Enix Platform.
4. Укажите путь к Common Files snapshot.
5. Запустите `run-worker.bat`.

MQL4 исходник нужно финально скомпилировать и проверить на Windows VPS с установленным MT4.
