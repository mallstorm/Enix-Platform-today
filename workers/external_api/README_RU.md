# Enix Platform External Read-Only Collectors 2.1.0

Один worker-пакет содержит отдельные адаптеры просмотра для Interactive Brokers Client Portal Gateway, Alpaca, Binance Spot, Bybit V5 и OKX API v5.

## Граница безопасности

- В конфигурации worker-а хранятся только token и HMAC secret шлюза Enix Platform.
- API-реквизиты провайдера приходят только внутри краткоживущего задания и не сохраняются worker-ом на диск.
- HTTP-транспорт адаптеров предоставляет только метод `GET`.
- В пакете нет универсального метода отправки торговых запросов и нет endpoint-ов выставления или отмены заявок.
- Для Alpaca, Binance, Bybit и OKX создайте отдельный API-ключ без разрешений торговли и вывода средств.
- IBKR-адаптер запускается рядом с локальным Client Portal Gateway. Он использует только `/portfolio/accounts`, `/portfolio/{accountId}/ledger` и `/portfolio/{accountId}/positions/0`.

## Установка

1. Создайте внешний worker-token на вкладке «IBKR / Alpaca / Crypto».
2. Скопируйте `config.example.json` в `config.json` и заполните URL CMS, token и HMAC secret.
3. Зарегистрируйте read-only подключение провайдера в админке.
4. Запустите `run_worker.bat` или `python enix_external_api_collector.py --config config.json`.

## Ограничения первой версии

- Для spot-криптовалют рыночная оценка строится по доступным котировкам к выбранной валюте. Активы без прямой пары сохраняются с нулевой оценкой до дальнейшего расширения конвертации.
- Для Binance история сделок читается только по символам, перечисленным в форме подключения.
- У IBKR требуется локальная авторизованная Client Portal Gateway-сессия.
- Live staging-проверку выполняйте на тестовых или paper/demo аккаунтах перед production.
