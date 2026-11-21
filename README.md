# Enix Platform 2.3.46n16

**Enix Platform** — self-hosted платформа для сайтов и веб-приложений с управлением контентом, безопасными обновлениями, проверяемым откатом, резервным копированием, восстановлением и аварийным переключением базы данных.

С релиза `2.3.46n16` основное имя продукта — **Enix Platform**. Контентный слой называется **Enix Platform**, а ядро, Update Center, Backup/Restore, Failover, Workers и Extensions являются компонентами общей платформы.

## Что входит в платформу

- **Enix Core** — маршрутизация, application services, security/storage/database abstractions.
- **Enix Platform** — публикации, страницы, категории, медиа, шаблоны и контентные функции.
- **Enix Update Center** — анализ пакетов, проверяемые rollback points и безопасное применение обновлений.
- **Enix Backup / Restore** — полные резервные копии, проверка архивов, dry-run и восстановление.
- **Enix Failover** — аварийный контур MySQL → SQLite → recovery → MySQL с очередью событий и сверкой состояния.
- **Enix Workers / Agents** — фоновые и интеграционные процессы, включая торговые read-only/relay-компоненты.
- **Enix Extensions** — устанавливаемые расширения и manifest-based lifecycle.

## Требования

- PHP 8.1–8.5;
- обязательные PHP-модули: `json`, `mbstring`;
- для MySQL: `mysqli`;
- для SQLite: `pdo_sqlite`;
- для MySQL + SQLite failover нужны оба драйвера;
- рекомендуется: `fileinfo`, `openssl` или `sodium`, `curl`, `gd`, `zip`;
- Apache 2.4 с `mod_rewrite` либо Nginx + PHP-FPM;
- HTTPS для production.

Composer-зависимостей кроме версии PHP нет. `node_modules` для работы платформы не требуется.

## Чистая установка

1. Распакуйте исходники в отдельный каталог сайта.
2. Дайте PHP-процессу запись в `data/`, `cache/`, `uploads/` и `templates/`.
3. Настройте DocumentRoot на корень проекта и HTTPS.
4. Откройте сайт. Если отсутствуют `data/config.php` и `data/config.enc`, Enix Platform перенаправит в `/install/`.
5. Пройдите установщик. Финальная запись конфигурации выполняется только явным POST-подтверждением.
6. После установки удалите каталог `install/` либо закройте его на уровне web-сервера.
7. Проверьте `/admin/`, публичную часть и `php tools/install_self_test.php` из CLI.

Установщик создаёт зашифрованный `data/config.enc` и loader `data/config.php`. Для production рекомендуется хранить ключи вне web-root, например через `ENIX_CONFIG_KEY_FILE` и `ENIX_FILEDB_KEY_FILE`.

## Обновления и откат

Enix Update Center использует риск-ориентированную страховку перед первой мутацией:

- **FILE SNAPSHOT** — обычные files-only исправления;
- **FILE + DB SNAPSHOT** — миграции и SQL/data changes;
- **FULL CHECKPOINT** — core/major/platform upgrade, смена release branch, явное требование manifest либо плановая контрольная точка;
- плановый checkpoint — каждые 10 успешных обновлений или через 7 дней, что наступит раньше;
- хранится до 10 активных rollback points, тяжёлые старые артефакты удаляются, а облегчённая история сохраняется отдельно.

Если достаточная точка восстановления не создана или не прошла проверку, обновление блокируется **до изменения файлов**.

## Enix Failover

При включённом контуре отказоустойчивости нормальный режим использует MySQL как источник данных и поддерживает SQLite-зеркало. При недоступности MySQL платформа может перейти в аварийный SQLite-режим. После возврата MySQL выполняются replay, разрешение конфликтов, перестроение зеркала и проверка состояния перед обратным переключением.

Failover является сложным эксплуатационным механизмом; перед production рекомендуется отдельно прогнать физический отказ MySQL и recovery на реальном стенде.

## Production

- `debug=false`;
- PHP `display_errors=Off`, `log_errors=On`;
- HTTPS и Secure-cookie;
- закрыть от HTTP каталоги `data`, `core`, `database`, `docs`, `meta`, `cron`, `tools`, `workers`, `agents`, `tests`;
- запретить исполнение PHP/скриптов в `uploads`;
- настроить ротацию `data/logs/*`;
- хранить config/file-db ключи вне web-root.

Примеры: `deploy/nginx.conf.example`, `deploy/php-production.ini`. Дополнительно: `docs/DEPLOYMENT_RU.md` и `docs/ARCHITECTURE_RU.md`.

## Проверка релиза

```bash
php tools/install_self_test.php
php tools/core_release_validator.php
php tools/validate_release.php
sh scripts/run-stabilization-tests.sh
```

На ребрендированной сборке проверяются PHP lint, JavaScript syntax, полный набор PHP smoke-тестов, stabilization suite, release validator и failover contracts.

## Структура

- `index.php` — публичный front controller;
- `admin/` — административный интерфейс, controllers/services/views;
- `core/` — ядро платформы;
- `templates/` — публичные темы;
- `assets/` — статические ресурсы;
- `data/migrations/` — миграции;
- `install/` — чистая установка и базовые схемы;
- `extensions/` — расширения;
- `workers/`, `agents/`, `cron/` — фоновые и интеграционные компоненты;
- `data/`, `cache/`, `uploads/` — runtime-каталоги.

## Совместимость после ребрендинга

Пользовательское и релизное имя продукта — **Enix Platform**. Исторические SQL-миграции и несколько внутренних legacy-идентификаторов не переписываются, если их изменение способно нарушить checksum ledger или совместимость уже установленных экземпляров. Это слой обратной совместимости, а не актуальное продуктовое имя.

Исторические архивы релизов в репозитории не хранятся: готовые сборки публикуются как артефакты GitHub Release. Метаданные сборки пересобираются командой `php tools/refresh_release_inventory.php`.

## Production: обязательные настройки

1. **Ключи вне webroot.** Передайте `ENIX_CONFIG_KEY_FILE` (и при необходимости `ENIX_FAILOVER_KEY_FILE`, `ENIX_FILEDB_KEY_FILE`) через окружение PHP-FPM/systemd; `ENIX_REQUIRE_EXTERNAL_KEYS=1` запрещает генерировать ключи в `data/keys/`. Ключи не коммитятся (`.gitignore`).
2. **Доверенные прокси.** За CDN/балансировщиком укажите `trusted_proxies` в конфиге; иначе заголовки `X-Forwarded-*`/`CF-Connecting-IP` игнорируются и берётся `REMOTE_ADDR`.
3. **Веб-сервер.** Nginx: `deploy/nginx.conf.example` (allowlist исполняемых PHP-файлов, uploads без исполнения). Apache 2.4: поставляемые `.htaccess`.
4. **PHP.** `deploy/php-production.ini` (display_errors=Off, secure-cookie, allow_url_include=Off).
5. **Миграции** выполняются вручную из админки/CLI (`data/migrations/`), публичные запросы схему не меняют.
6. **Cron:** `cron-center-run.php`, `health-cron.php`, `uptime-monitor-run.php`, `cloud-backup-cron.php`.

## Проверка перед выкладкой

```sh
sh scripts/run-stabilization-tests.sh   # lint + все tests/*.php + валидаторы
```
