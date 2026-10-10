# EnixCMS 2.3.46n16

Чистая source-сборка CMS. В архив не входят конфигурация установленного сайта, ключи, база данных, failover-состояние, логи, пользовательские загрузки и история обновлений.

## Требования

- PHP 8.1–8.5;
- обязательные PHP-модули: `json`, `mbstring`;
- для MySQL: `mysqli`;
- для SQLite: `pdo_sqlite`;
- для MySQL + SQLite failover нужны оба модуля;
- рекомендуется: `fileinfo`, `openssl` или `sodium`, `curl`, `gd`, `zip`;
- Apache 2.4 с `mod_rewrite` либо Nginx + PHP-FPM;
- HTTPS для production.

Composer-зависимостей кроме версии PHP нет. `node_modules` для работы CMS не требуется.

## Чистая установка

1. Распакуйте исходники в отдельный каталог сайта.
2. Дайте PHP-процессу запись в `data/`, `cache/`, `uploads/` и `templates/`.
3. Настройте DocumentRoot на корень проекта и HTTPS.
4. Откройте сайт: при отсутствии `data/config.php` и `data/config.enc` CMS перенаправит в `/install/`.
5. Пройдите 6 шагов установщика. Финальная запись конфигурации выполняется только явным POST-подтверждением.
6. После успешной установки удалите каталог `install/` либо закройте его в web-сервере.
7. Проверьте `/admin/`, публичную главную страницу и `tools/install_self_test.php` из CLI.

Установщик создаёт зашифрованный `data/config.enc` и loader `data/config.php`. По умолчанию ключ создаётся в `data/keys/config.key`; для production предпочтительно передать `ENIX_CONFIG_KEY_FILE` с путём вне web-root. `.env.example` является только образцом — dotenv автоматически не загружается.

## Production

- `debug=false`;
- PHP `display_errors=Off`, `log_errors=On`;
- HTTPS и Secure-cookie;
- закрыть от HTTP каталоги `data`, `core`, `database`, `docs`, `meta`, `cron`, `tools`, `workers`, `agents`, `tests`;
- запретить исполнение PHP/скриптов в `uploads`;
- настроить ротацию `data/logs/*.log`;
- хранить config/file-db ключи вне web-root;
- Update Center использует адаптивный rollback: files-only fix → проверенный snapshot изменяемых файлов; миграции/SQL → file + DB snapshot; полный checkpoint создаётся для крупных/core обновлений, по явному требованию пакета, при смене release branch и планово на 10-м обновлении или после 7 дней. Любое обновление блокируется, если достаточный rollback point не создан и не проверен.

Пример Nginx: `deploy/nginx.conf.example`. Дополнительные сведения: `docs/DEPLOYMENT_RU.md` и `docs/ARCHITECTURE_RU.md`.

## Проверки релиза

```bash
php tools/install_self_test.php
php tools/core_release_validator.php
php tools/validate_release.php
sh scripts/run-stabilization-tests.sh
```

`tools/build_release.php` пересобирает manifest миграций, `filelist.txt` и antivirus baseline после изменения исходников.

## Структура

- `index.php` — public front controller;
- `admin/` — административный front controller, controllers, services и views;
- `core/` — router, application services, database/security/storage abstractions;
- `templates/` — публичные темы;
- `assets/` — статические ресурсы;
- `data/migrations/` — миграции;
- `install/` — чистая установка и базовые схемы;
- `extensions/` — bundled extensions;
- `workers/`, `agents/`, `cron/` — фоновые/интеграционные компоненты;
- `data/`, `cache/`, `uploads/` — runtime-каталоги, не источник пользовательских данных релиза.
