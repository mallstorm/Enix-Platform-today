# Enix Platform cTrader OAuth Collector 2.1.0

Отдельный внешний read-only worker для официального cTrader Open API. Он не смешан с MT4/MT5 collector-ами и не содержит команд открытия, изменения или закрытия сделок.

## Установка

1. Установите Python 3.11+.
2. Выполните `pip install -r requirements.txt`.
3. Скопируйте `config.example.json` в `config.json`.
4. В админке Enix Platform откройте **Algo Portfolio → cTrader OAuth**, сохраните приложение Open API, подтвердите OAuth и создайте worker token.
5. Вставьте worker token и HMAC secret в `config.json`.
6. Запустите `python enix_ctrader_oauth_collector.py --config config.json`.

OAuth access token передаётся worker-у только внутри краткоживущего задания. Worker хранит на диске только собственные token и HMAC secret Enix Platform. Для удалённого gateway используйте HTTPS.

## Режимы заданий

- `discover_accounts`: получить список доступных cTrader-счетов;
- `sync_account`: получить account snapshot, позиции, pending orders, сделки и движения средств.

Исторические запросы разбиваются на недельные окна и ограничиваются паузами. Финальный запуск необходимо проверить на staging c одобренным приложением cTrader Open API.
