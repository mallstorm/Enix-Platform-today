# ENIX Cron Center EX 1.1.5

Fix для связки с ENIX Uptime Monitor EX.

Что исправлено:
- ENIX Uptime Monitor больше не показывается как отключённая CLI-подсказка `cron/run.php`.
- Cron Center создаёт нормальную web-задачу `ENIX Uptime Monitor — проверка CMS`.
- Кнопка «Открыть модуль» ведёт на runtime-dashboard Uptime Monitor с `extension_page=dashboard`.
- Старые CLI-дубли Uptime Monitor автоматически удаляются из `tasks.json` при обновлении списка задач.
- Один общий `task=all` теперь может запускать Uptime Monitor вместе с VPN Watch и другими задачами.
- Остальные фиксы 1.1.1–1.1.4 сохранены.

Установка: через Центр расширений поверх текущего Cron Center.
После установки нажать «Обновить список задач».


## 1.1.6

- Общий task=all учитывает `data/system/uptime_gate_monitor/cron_denylist.json`.
- Отключённые через ENIX Uptime Monitor блоки не запускаются Cron Center.
- Ручной запуск задачи, запрещённой политикой Uptime Monitor, возвращает понятную ошибку.
