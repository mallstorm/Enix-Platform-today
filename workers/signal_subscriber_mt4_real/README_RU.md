# Enix Platform Signals MT4 Real Terminal Bridge 2.1.0

Отдельный controlled real-copy пакет для собственного реального MT4-счёта. Интеграции с MQL5 Signals нет.

## Предупреждение

MQL4 EA выполняет реальные торговые команды. Устанавливайте его только на отдельный VPS и только после настройки лимитов риска, согласия пользователя и административных разрешений Enix Platform.

Пароль брокера не передаётся в CMS. Python worker общается с локальным EA через JSON-файлы в `MQL4/Files`.

## Установка

1. Откройте MT4 Terminal на VPS и войдите в собственный реальный счёт.
2. Установите `EnixPlatform_Signals_MT4_Real_Executor.mq4` как Expert Advisor.
3. В кабинете подписки Enix Platform выпустите MT4 real-agent token.
4. Скопируйте `config.example.json` в `config.json`, заполните пути и HMAC-реквизиты.
5. Запустите `run-worker.bat`.

EA отказывается запускаться на demo-счёте, повторно проверяет подключение и разрешение торговли непосредственно перед `OrderSend`, `OrderModify` и `OrderClose`.
