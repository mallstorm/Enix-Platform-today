# Enix Platform Signals MT5 Real Terminal Agent 2.1.0

Отдельный локальный агент controlled real-copy. Интеграции с MQL5 Signals нет.

## Важное предупреждение

Агент отправляет реальные торговые команды через локально открытый MT5 Terminal. Используйте только собственный счёт, отдельный VPS и заранее настроенные лимиты риска в Enix Platform.

Пароль брокера в CMS не передаётся. В `config.json` указываются только URL CMS, одноразово выпущенные HMAC-реквизиты и обязательный `expected_login`.

## Установка

1. Откройте MT5 Terminal на VPS и войдите в собственный реальный счёт.
2. В кабинете подписки Enix Platform включите real-copy, сохраните risk-профиль, примите предупреждения и выпустите MT5 real-agent token.
3. Скопируйте `config.example.json` в `config.json` и заполните параметры.
4. Выполните `pip install -r requirements.txt`.
5. Запустите `run-worker.bat`.

Перед каждой торговой командой агент повторно проверяет: тип счёта REAL, точное совпадение `expected_login`, подключение терминала и разрешение Python/Expert trading.
