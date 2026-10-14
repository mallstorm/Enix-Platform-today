# Enix Platform — план глубокой ревизии R0–R10

Актуальная рабочая линия: `refactor/r3-r10-continuation`.
База продолжения: `refactor/r0-r2-platform-cleanup` @ `99650098fdaee5d479a5ed77c7da16ad38c3f132`.
Страховочная точка до архитектурной оптимизации: `safety/r0-pre-optimization-20261011` @ `43ac4f92fcee8f08e9837fb3c0461f519d42f72a`.

## Принцип продолжения

R0–R2 уже выполнили крупную статическую архитектурную перестройку: provider-слой Application, единые registry/definitions вертикалей, OperationSafetyEngine и safety-adapters, ReadinessEngine, ReleaseGate, PlatformRelease, LegacyDatabasePolicy, production runtime facade для product verticals и отдельный Architecture Acceptance gate.

Следующие этапы не должны превращаться в массовый rewrite. Они должны доказать поведение платформы под реальной нагрузкой, реальной БД, отказами, обновлением/восстановлением и production deployment. Каждая стадия закрывается измеримым gate и regression-tests.

## Текущее состояние перед R3

- ветка R0–R2 находится на 69 коммитов впереди `main`;
- последний подтверждённый зелёный GitHub Actions baseline: `af7041b1b92235bccd2f52f7e8b210c8991fd04c`;
- начиная с `46744a26...` Actions runs завершались до получения runner: `runner_id=0`, `steps=[]`; это необходимо отделить от реального test failure;
- текущий workflow проверяет PHP 8.1/8.2/8.3, хотя заявленная поддержка платформы — PHP 8.1–8.5;
- в ветке добавлена `data/migrations/131_post_material_schema.php`, но `RELEASE.json` всё ещё описывает clean-release от 2026-10-10 и содержит `database_changes=false`;
- `enix-release.json` и release inventory относятся к старому clean-release и должны быть пересобраны только после финального freeze;
- Architecture Acceptance защищает статические инварианты, но не заменяет live MySQL/SQLite, failover, restore/update и HTTP acceptance.

---

## R0 — Safety baseline — DONE

Цель: получить неизменяемую точку возврата до глубокой архитектурной оптимизации.

Готово:
- `safety/r0-pre-optimization-20261011`;
- исходный audited clean-release сохранён;
- rollback/update baseline существовал до дальнейшей перестройки.

Gate: исходный `main`/safety ref доступен и не переписывается force-push.

## R1 — Application boundaries и single-source registries — DONE

Цель: убрать bootstrap/service-locator хаос и несколько конкурирующих источников метаданных.

Готово:
- `ApplicationServiceProvider`;
- `PlatformRelease`;
- `FeatureRegistry` вместо пустых registry-proxy;
- `VerticalRegistry` + canonical contract/domain definitions;
- удалены generic typed-wrapper сервисы без собственной логики;
- runtime DDL и maintenance вынесены из HTTP bootstrap.

Gate: Architecture Acceptance checks `application_provider_boundary`, `feature_registry_single_source`, `vertical_registry_single_source`, `bootstrap_no_runtime_ddl`, `maintenance_outside_http`.

## R2 — Safety protocol, readiness и release orchestration — DONE / NEEDS HEAD REVALIDATION

Цель: объединить опасные операции и итоговое решение о release readiness.

Готово:
- `OperationSafetyEngine`;
- verified full-checkpoint provider/restorer;
- safety adapters для Update / Restore / Factory Reset / Extensions / Super Cleanup;
- `ReadinessEngine`;
- `ReleaseGateService`;
- `ArchitectureAcceptanceService`;
- `LegacyDatabasePolicy`;
- production vertical runtime без demo/sample leakage;
- public vertical leads переведены на active DatabaseInterface durability.

Gate: весь R0–R2 HEAD должен снова пройти CI; отсутствие runner не считается доказательством test failure и не считается PASS.

---

## R3 — Восстановить зелёный baseline и правдивость release metadata

Цель: получить полностью воспроизводимый head, которому можно доверять перед live-интеграцией.

Работы:
1. Восстановить исполняемый GitHub Actions baseline на текущем HEAD и отделить infrastructure/scheduling failure от code/test failure.
2. Расширить CI matrix до PHP 8.1, 8.2, 8.3, 8.4, 8.5.
3. В CI запускать не только focused stabilization, но также:
   - `tools/architecture_gate.php`;
   - `tools/install_self_test.php`;
   - `tools/core_release_validator.php` в source-tree режиме;
   - `tools/release_gate.php` с явным source-tree profile.
4. Добавить machine-readable summary/artifact для каждого gate.
5. Устранить противоречие release metadata: ветка содержит DB migration 131, следовательно development/release metadata не может утверждать `database_changes=false`.
6. Разделить source-tree metadata и финальный package inventory: финальные SHA inventory не считать стабильными до R10 freeze.

Definition of Done:
- все поддерживаемые PHP версии получают runner и выполняют тесты;
- Architecture Gate = 100%;
- stabilization suite = PASS;
- install self-test = 0 critical/high;
- Core/Release Gate не содержит ложных release assertions;
- никаких «зелёных» статусов за счёт пропуска тестов.

## R4 — Реальная БД, clean install и миграционный контракт

Цель: доказать, что архитектура работает не только статически.

Работы:
1. Поднять CI/service environments для MySQL и SQLite.
2. Выполнить clean install из пустого состояния для каждого поддерживаемого DB mode.
3. Проверить baseline schema + migration ledger + migration 131.
4. Проверить повторный запуск installer/migrations и идемпотентность.
5. CRUD acceptance: users, posts/pages/categories/media, permissions, vertical persisted items/leads.
6. Проверить prefix/non-default prefix.
7. Запретить runtime DDL фактическим тестом: HTTP bootstrap не должен менять INFORMATION_SCHEMA/schema.
8. Проверить transaction/rollback semantics DatabaseInterface и одинаковые ошибки MySQL/SQLite там, где контракт общий.

Definition of Done:
- clean install → login → CRUD → logout проходит на MySQL;
- SQLite-supported mode проходит свой контракт;
- pending bundled migrations после install = 0;
- migration 131 применяется один раз и корректно отражается в ledger;
- никакого silent fallback в FileDB для новых установок.

## R5 — Failover, durability и recovery chaos-pass

Цель: доказать MySQL → SQLite → recovery → MySQL как реальный operational contract.

Работы:
1. Создать автоматизированный failover harness с управляемым отключением MySQL.
2. Проверить mirror freshness до отказа.
3. Во время отказа прогнать чтения и разрешённые записи через аварийный SQLite mode.
4. Проверить append-only event/status journal, replay ordering и idempotency.
5. Создать конфликтные изменения и проверить conflict resolver.
6. Вернуть MySQL, выполнить replay/reconciliation, rebuild mirror и terminal verification.
7. Проверить crash/restart в середине replay.
8. Проверить public vertical leads и другие новые DB-only flows во время failover.
9. Добавить data-loss assertions: count/checksum/selected semantic rows до/после recovery.

Definition of Done:
- автоматический chaos scenario PASS многократно;
- no acknowledged write is lost;
- повторный recovery не дублирует данные;
- возврат в MySQL происходит только после verification;
- failure оставляет систему в диагностируемом terminal/non-terminal state, а не в неопределённом режиме.

## R6 — Destructive Operations E2E

Цель: доказать общий checkpoint-протокол не по presence-check, а реальным восстановлением.

Операции:
- Update Center;
- Restore Center;
- Factory Reset;
- Extension install/update/remove;
- Super Cleanup.

Работы:
1. Fault injection до первой мутации, в середине и после частичной мутации.
2. Проверка global operation lock и взаимного исключения destructive operations.
3. Проверка обязательного verified checkpoint соответствующего уровня.
4. Проверка restore checkpoint после искусственно повреждённого update.
5. Проверка FILE / FILE+DB / FULL checkpoint policy и retention chain.
6. Проверка `sequence`, `parent_rollback_id`, `checkpoint_id` и history integrity.
7. Проверка protected runtime/secrets: update/restore не должны перетирать config keys/runtime без явной политики.
8. Проверка extension hooks при exception/timeout/partial install.

Definition of Done:
- каждый destructive flow имеет green happy-path и injected-failure path;
- после failed mutation система возвращается к проверенному состоянию;
- concurrent destructive operations блокируются;
- rollback history не предлагает повторно использовать уже consumed/inactive point.

## R7 — Module/Vertical runtime completion

Цель: завершить переход от metadata/demo архитектуры к реальным product-runtime contracts.

Работы:
1. Для всех активных вертикалей проверить public list/detail/form/workflow на persisted data.
2. Sample/demo items разрешены только в явном preview mode.
3. Закрыть legacy JSON compatibility: определить migration/read-only policy и не создавать новые JSON writes.
4. Проверить единый Vertical Center: contracts, operations, events, notifications, activation, reports.
5. Проверить permissions на чувствительные vertical operations.
6. Прогнать notification dispatcher + cron workers + delivery log.
7. Проверить FeatureRegistry ownership и отсутствие скрытых legacy entrypoints в admin/public routing.
8. Свести readiness к реальным business capabilities, а не file-presence score.

Definition of Done:
- active verticals не показывают fake/demo production content;
- business workflows сохраняют данные через активную durability path;
- readiness 100% означает реально выполняемый capability contract;
- legacy compatibility не является write-path для новых данных.

## R8 — Performance, scale и resource discipline

Цель: устранить архитектурные bottleneck после функциональной стабилизации.

Работы:
1. Собрать query/latency baseline на production-size fixture dataset.
2. Выявить N+1, full-table scans, duplicate queries и тяжёлые admin/dashboard агрегаты.
3. Проверить индексы для наиболее частых filters/order/join, включая failover/replay и vertical tables.
4. Установить budgets для p50/p95 HTTP, CLI jobs, memory peak и SQL count.
5. Проверить cache invalidation и исключить runtime-cache как источник истины.
6. Проверить большие backup/restore/update packages по времени, диску и памяти.
7. Проверить очереди email/notifications/workers на batch-size, retry/backoff и duplicate delivery.
8. После измерений декомпозировать только подтверждённые hotspots (Dashboard, Marketplace, RSS, Update Center, FailoverDatabase и др.), без blanket rewrite.

Definition of Done:
- performance report содержит reproducible dataset и budgets;
- нет critical N+1/full-scan в ключевых пользовательских путях;
- долгие workers выполняются bounded batches;
- оптимизации защищены performance/regression tests.

## R9 — Security, deployment и observability acceptance

Цель: доказать production-host contract.

Работы:
1. Nginx и Apache acceptance: internal dirs закрыты, rewrite корректен, uploads не исполняют scripts.
2. HTTPS/Secure/HttpOnly/SameSite/session behavior.
3. Trusted proxy / ClientIpResolver test matrix.
4. Проверить CSRF/method policy для всех mutation routes.
5. Проверить file uploads MIME/content/size/path traversal и extension/marketplace upload surfaces.
6. Secrets вне web-root через env/key-file policy.
7. Log rotation, structured operational events, correlation IDs для update/restore/failover/background jobs.
8. Health/readiness endpoints или CLI checks для scheduler/monitoring без раскрытия secrets.
9. Реальные external integrations проверяются отдельно с credentials; source-tree secrets отсутствуют.
10. Dependency/runtime compatibility test на PHP 8.1–8.5 и обязательных extensions.

Definition of Done:
- production web-server acceptance PASS;
- security mutation/upload suite PASS;
- operational failure можно диагностировать без debug=true;
- никакие secrets/runtime payload не входят в release source/package.

## R10 — Release convergence, merge и immutable artifact

Цель: превратить результат ревизии в единственный канонический release.

Работы:
1. Freeze feature changes.
2. Полный PHP lint и JS syntax check всего дерева, не subset.
3. Полный tests catalog + architecture gate + strict release gate + live DB/failover/destructive acceptance.
4. Обновить `AUDIT_REPORT_RU.md`, `ARCHITECTURE_RU.md`, `DEPLOYMENT_RU.md`, admin/cron guides.
5. Назначить новую revision/build/version по фактическому объёму изменений.
6. Синхронизировать `RELEASE.json`, `enix-release.json`, `meta/manifest.json`, source hashes.
7. Пересобрать clean package и проверить exact inventory SHA-256.
8. Создать PR `refactor/r3-r10-continuation` → `main` с полным change/risk/rollback report.
9. Требовать green checks до merge; никаких ручных bypass.
10. После merge повторно собрать artifact из commit/tag, а не из рабочего каталога.
11. Зафиксировать immutable release tag и rollback reference.

Definition of Done:
- `main` содержит весь принятый refactor;
- strict Release Gate = READY;
- live acceptance = PASS;
- package inventory воспроизводим из release commit/tag;
- audit report не содержит незакрытых critical/high и чётко перечисляет допустимые operational notes.

## Последовательность выполнения

`R3 → R4 → R5 → R6 → R7 → R8 → R9 → R10`.

R4/R5/R6 являются блокирующими: нельзя объявлять production readiness по одному статическому Architecture Acceptance. R8 выполняется после стабилизации поведения, чтобы не оптимизировать ещё меняющиеся контракты. Финальные manifests/hashes/package пересобираются только в R10 после freeze.

## Общий стоп-критерий

Если очередной этап обнаруживает потерю данных, необратимую destructive mutation, silent fallback, runtime schema mutation, secret exposure или подтверждённый regression существующего product-flow — дальнейший этап не начинается до закрытия дефекта и добавления regression test.
