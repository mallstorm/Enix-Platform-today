# Финальный технический аудит Enix Platform 2.3.46n16

**Статус:** READY WITH NOTES

## 1. Исходное состояние

Проект — крупная PHP CMS без обязательного внешнего framework: собственный public/admin dispatcher, сервисный слой, MySQL/SQLite/file storage, аварийный failover, server-rendered шаблоны, расширения, cron/worker-компоненты и большое количество специализированных вертикалей.

В исходном архиве было около 2641 файлов и 243 MB данных. Source-tree был смешан с состоянием конкретного установленного сервера: `data/config.enc`, ключами, backup SQL, failover queue/SQLite/state/history, логами, update/runtime state, пользовательскими загрузками, а также сотнями исторических release/TZ Markdown и старых static-smoke регрессий.

## 2. Ключевые обнаруженные проблемы

### P1 — серьёзные

- **Clean install терял часть схемы AI Content Center.** Миграции 129/130 присутствовали в source-tree, но merged-manifest содержал только 108 миграций. Установщик после baseline помечал все bundled migrations применёнными, поэтому таблицы migration 130 могли отсутствовать навсегда на новой установке.
- **Update Center не гарантировал проверенный rollback point до первой мутации.** Изначально full-backup gate существовал отдельно от file/DB snapshots; после аудита gate был восстановлен, а затем оптимизирован в адаптивную policy, чтобы мелкие fixes не плодили полные копии CMS.
- **Installer имел state-changing финализацию без полноценного POST+CSRF контракта.** Финальная стадия переведена на явный POST и отдельный CSRF token.
- **Marketplace seller image upload имел отдельную более слабую ветку проверки по расширению.** Переведено на общий MIME/image-security механизм.
- **Source-архив содержал secrets/runtime конкретного сервера.** Конфигурация, encryption keys, backup DB и failover runtime не должны находиться в source release.
- **В CMS были ссылки на восемь downloadable worker ZIP, физически отсутствовавших в поставке.** Пакеты пересобраны из присутствующих исходников, SHA-256 обновлены.
- **Часть публичных bootstrap/admin error paths могла показывать внутренний текст exception.** Production-ответы унифицированы; детали остаются в серверном журнале.

### P2 — средние

- 332 Markdown-файла в исходной поставке включали историю hotfix/TZ/release notes и дублировали уже реализованный код.
- Failover/runtime state занимал основную часть архива и не относился к исходникам.
- Набор тестов содержал исторические проверки старых UI/version markers и старого failover protocol. Они давали ложные падения на действующей архитектуре.
- Минимальная длина нового пароля была 6 символов; поднята до 12 в install/register/admin/profile сценариях.
- Release validator и diagnostics содержали несколько устаревших marker-checks старых имён API.
- В generated `robots.txt`/sitemap оставался домен исходного установленного сайта; sitemap runtime удалён, robots обезличен до настройки нового `site_url`.
- Найден production-debug `console.log` в footer editor — удалён.

## 3. Что исправлено

- В `install/schema_1_8_00.sql` слита schema migration 130; merged-migrations manifest синхронизирован со всеми **110 numbered migrations**.
- `InstallSelfTestService` теперь считает отсутствие bundled migration в merged baseline критической ошибкой и сверяет SHA-256 каждой merged migration.
- Update Center перед первой мутацией обязан создать и проверить rollback point достаточного уровня: `FILE SNAPSHOT` для files-only fix, `FILE + DB SNAPSHOT` для миграций/SQL и `FULL CHECKPOINT` для core/major, смены release branch, явного требования manifest или плановой точки (каждые 10 обновлений либо 7 дней). Полный backup больше не создаётся на каждый мелкий frontend/backend fix.
- Installer: secure session cookie flags, CSRF, POST-only финализация, generic production errors.
- Public bootstrap: generic 500 + server-side event/log detail; session cookie hardening.
- Marketplace upload: real MIME validation, размер, безопасное имя, protected upload directory.
- Admin route policy остаётся backend-enforced через `AdminRouteRegistry`; mutation actions ограничены HTTP method policy и CSRF.
- Исправлены устаревшие release/diagnostics validators.
- Failover tests приведены к текущему append-only status journal и terminal-state verification; поведенческие checksum/encrypted-vault проверки сохранены.
- Пересобраны 8 worker ZIP-пакетов и hashes.

### Дополнение: adaptive Update Center backup policy

- File snapshot используется как основной delta rollback point и проверяется SHA-256 до первой мутации.
- DB snapshot создаётся только при миграциях/SQL; при активном SQLite/recovery используется operational failover snapshot.
- Full checkpoint создаётся только для крупных/явно опасных обновлений и периодически (10 обновлений или 7 дней).
- Хранятся до 10 активных rollback points; при истечении retention тяжёлые snapshot/DB-артефакты удаляются, а запись истории сохраняется (до 100 событий).
- History содержит `sequence`, `parent_rollback_id` и `checkpoint_id`, чтобы rollback points образовывали понятную цепочку состояния.

## 4. Что удалено

Из clean source удалены:

- `data/config.php`, `data/config.enc`, server keys;
- DB backup и emergency SQLite runtime;
- failover queue/state/history/generations/locks/runtime snapshots;
- логи, diagnostics/update/cloud-sync/history state;
- runtime settings/cache/registry files расширений;
- пользовательские avatar/RSS/uploads payload;
- старые архивы, generated sitemap конкретного сайта и obsolete release metadata;
- исторические TZ/release/hotfix Markdown;
- **62** устаревших regression tests, проверявших старые версии, literal UI markers или заменённые внутренние механизмы.

Clean tree уменьшен примерно с **243 MB до 37 MB** до финальной ZIP-компрессии.

## 5. Проверки

Подтверждено в текущем окружении:

- полный lint: **1530/1530 PHP** проходят `php -l`; **14/14 JavaScript** проходят `node --check`;
- `scripts/run-stabilization-tests.sh` — PASS;
- после удаления устаревших regression snapshots и добавления проверки adaptive backup policy весь каталог `tests/*.php`: **200/200 PASS**;
- `tools/install_self_test.php` — PASS: 334 таблицы, 110 merged migrations, 0 critical/high/medium findings;
- актуальные failover replay/conflict/recovery tests — PASS;
- worker package onboarding smoke — PASS;
- `tools/validate_release.php` — PASS; exact update inventory: **2101/2101 файлов**, без расхождений SHA-256;
- `tools/core_release_validator.php` — 0 critical / 0 high / 0 medium; `tools/core_final_audit.php` — OK.

## 6. Архитектура и производительность

Бесконтрольное переписывание не выполнялось. В проекте остаются крупные модули (`UptimeGateMonitorPanel`, RSS inbound, Marketplace controller, Dashboard controller, Update Center, FailoverDatabase и др.); их массовое дробление без продуктовых regression-tests рискованнее текущей связанности. Для дальнейшей разработки разумна постепенная декомпозиция по изменяемым bounded-context, а не rewrite.

Source-tree очищен от наиболее тяжёлого runtime-мусора; это уменьшает deploy/backup surface и исключает перенос состояния одного сервера на другой. Полноценный SQL performance benchmark на production-size dataset не выполнялся — в предоставленной среде нет реального MySQL workload.

## 7. Production readiness

**READY WITH NOTES.** Source release структурно готов к чистой установке и production deployment, однако перед боевым переключением необходимо выполнить host acceptance на целевом сервере:

1. PHP-FPM с `mbstring`, `mysqli`; для failover также `pdo_sqlite`; рекомендуется `curl`, `gd`, `zip`, `fileinfo`, `openssl`/`sodium`.
2. Реальный сценарий MySQL: clean install → login → CRUD → upload → roles → logout.
3. Если включён failover: MySQL→SQLite mirror, аварийное переключение и recovery на установленном `pdo_sqlite`.
4. Nginx/Apache acceptance: закрытые internal directories, generic 404/500, запрет script execution в `uploads`, HTTPS/Secure cookies.
5. Проверка внешних интеграций с реальными credentials отдельно — secrets в source release отсутствуют намеренно.

В аудиторском контейнере доступны PHP 8.4 и базовые модули, но отсутствуют `mbstring`, `mysqli`, `pdo_sqlite`, `curl`, `gd`, `zip`; поэтому реальные DB/web-server acceptance tests здесь технически невозможно считать выполненными.
