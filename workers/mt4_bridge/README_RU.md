# Enix Platform 2.1.0 MT4 Read-Only Bridge Collector

Внешний read-only bridge для Algo Portfolio. MQL4-эксперт читает состояние локального MT4 Terminal и атомарно сохраняет snapshot; Python worker подписывает и отправляет данные в Enix Platform. Торговые операции отсутствуют.

## Установка

1. Установите `EnixPlatform_MT4BridgeSnapshot.mq4` в локальный MT4 Terminal.
2. Скопируйте `config.example.json` в `config.json`.
3. Запустите `run-worker.bat`.

Архив для установки: `EnixPlatform_MT4_ReadOnly_Bridge_Collector.zip`.

## Безопасность

Используйте investor password и отдельный VPS. Worker применяет HMAC-подпись запросов и не содержит команд исполнения сделок.
