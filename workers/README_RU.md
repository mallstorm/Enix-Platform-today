# Workers Enix Platform 2.1.0

Каталог содержит внешние worker-процессы для read-only мониторинга Algo Portfolio и контролируемого real-copy контура Enix Platform Signals. В дистрибутив включён только актуальный нейтральный пакет каждого типа.

## Read-only мониторинг Algo Portfolio

- `mt5_python/EnixPlatform_MT5_Python_ReadOnly_Collector.zip`;
- `mt4_bridge/EnixPlatform_MT4_ReadOnly_Bridge_Collector.zip`;
- `ctrader_oauth/EnixPlatform_cTrader_OAuth_Collector.zip`;
- `external_api/EnixPlatform_External_Read_Only_Collectors.zip`.

Workers мониторинга читают статистику счёта и возвращают нормализованные snapshots. Торговые команды в этих пакетах отсутствуют.

## Signals Provider Relay

- `signal_provider_mt5/EnixPlatform_Signals_MT5_ReadOnly_Provider_Relay.zip`;
- `signal_provider_mt4_bridge/EnixPlatform_Signals_MT4_ReadOnly_Provider_Bridge.zip`.

Provider Relay использует API-маршруты `/api/trading/signals/real/v1/provider/*`. По умолчанию уже открытые позиции становятся baseline и не копируются автоматически.

## Signals Subscriber Agents

- `signal_subscriber_mt5_real/EnixPlatform_Signals_MT5_Real_Terminal_Agent.zip`;
- `signal_subscriber_mt4_real/EnixPlatform_Signals_MT4_Real_Terminal_Bridge.zip`.

Торговый пароль не передаётся CMS. Пользователь самостоятельно входит в локальный MT4 / MT5 Terminal на своём VPS. Перед реальным запуском обязателен staging-прогон на собственном счёте с минимально допустимым объёмом.

## Проверка пакетов

Рядом с каждым ZIP находится SHA-256 файл. Перед установкой сверяйте hash архива.
