# Production deployment

## 1. PHP

Рекомендуется PHP-FPM 8.2–8.4. Минимум: PHP 8.1, `json`, `mbstring` и драйвер выбранной БД. Для полного набора CMS установите `mysqli`, `pdo_sqlite`, `fileinfo`, `openssl`/`sodium`, `curl`, `gd`, `zip`.

Рекомендуемые production-настройки: `display_errors=Off`, `log_errors=On`, `expose_php=Off`, разумные `memory_limit`, `upload_max_filesize` и `post_max_size` в соответствии с лимитами CMS.

## 2. Права

Владелец PHP-FPM должен иметь запись в `data/`, `cache/`, `uploads/`, а для конструктора — в `templates/`. Исходники `core/`, `admin/`, `install/`, `tools/` не должны быть доступны для записи web-процессу без необходимости.

Ключи конфигурации предпочтительно хранить в `/etc/enix-platform/` с правами 0600 и передавать путь через окружение PHP-FPM.

## 3. Web-server

Apache использует корневой `.htaccess`. Для Nginx примените `deploy/nginx.conf.example`, адаптировав `server_name`, `root` и PHP-FPM socket. Внутренние каталоги закрываются от HTTP, а `uploads` — от исполнения скриптов.

После установки удалите `install/` либо добавьте отдельный deny для него. Корневые cron-wrapper endpoints оставляйте только если они реально используются и защищены токенами.

## 4. Логи и backup

Настройте logrotate на `data/logs/*.log`. Update Center до первой мутации обязан создать и проверить rollback point достаточного уровня: files-only snapshot для обычного фикса, file + DB snapshot для миграций/SQL, либо полный checkpoint для крупных/core обновлений и периодической контрольной точки (10 обновлений или 7 дней). Полные резервные копии можно дополнительно хранить вне web-root/в облаке; не обходите rollback gate вручную.

## 5. Проверка после deploy

1. Главная страница отвечает без debug/stack trace.
2. `/admin/` требует авторизацию.
3. Невалидный URL возвращает 404, внутренняя ошибка — generic 500.
4. PHP-файл в `uploads` не исполняется и не отдаётся как сценарий.
5. `data/config.enc`, ключи, `database`, `core`, `tools`, `tests` недоступны по HTTP.
6. Создание/редактирование записи, загрузка безопасного изображения и logout работают.
7. Cron/jobs запускаются от отдельного системного пользователя с таймаутом и логированием.


Apache 2.4: включите `rewrite`, `headers`, `proxy`, `proxy_fcgi`, `ssl` и `access_compat`. Последний требуется для совместимости поставляемых и создаваемых runtime-файлов `.htaccess` с директивой `Deny from all`. Проверяемая конфигурация HTTPS + PHP-FPM находится в `deploy/acceptance/apache.conf`; для Nginx используйте `deploy/nginx.conf.example`.
