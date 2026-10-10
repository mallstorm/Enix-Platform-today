# Enix Platform 2.1.0 MT5 Python Read-Only Collector

Внешний read-only worker для режимов Live Update и Auto Update Algo Portfolio. Устанавливается рядом с MetaTrader 5 Terminal, получает задания от Enix Platform и возвращает снимки счёта. Торговые команды отсутствуют.

## Требования

- Windows VPS с MetaTrader 5 Terminal;
- Python 3.10+;
- официальный пакет `MetaTrader5`;
- HTTPS-сайт Enix Platform 2.1.0;
- worker-token из раздела **Algo Portfolio → Синхронизация**.

## Установка

```text
python -m venv .venv
.venv\Scripts\activate
pip install -r requirements.txt
copy config.example.json config.json
python enix_mt5_collector.py --config config.json --once
python enix_mt5_collector.py --config config.json
```

Архив для установки: `EnixPlatform_MT5_Python_ReadOnly_Collector.zip`.

## Возможности

Collector передаёт нормализованные позиции, ордера, сделки, Magic Number, подтверждение read-only режима, challenge-подтверждение владения и безопасные диагностические сведения терминала. Master password, торговые команды и приватные ключи отсутствуют.
