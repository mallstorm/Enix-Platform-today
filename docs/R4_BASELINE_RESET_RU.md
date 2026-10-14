# R4: clean baseline reset

Платформа разворачивается как новая установка. Совместимость с ранее установленной базой данных в этом проходе не поддерживается.

## Установочная модель

1. `install/schema.sql` — единственная базовая MySQL-схема.
2. Исторические миграции `001–108` физически поглощены этой схемой и удалены из runtime-цепочки.
3. Версионные файлы схемы (`schema_1_8_00.sql`, `schema_1_8_20.sql` и т. п.) не используются.
4. После импорта `schema.sql` установщик реально запускает `MigrationRunner`.
5. Новая post-baseline цепочка начинается заново с `001`.
6. В ledger попадают только реально выполненные миграции; blind registration как `applied` запрещена.

## Текущая post-baseline цепочка

- `001` — product vertical leads/events.
- `002–009` — RSS Inbound Center и последующие RSS hardening/polish изменения.

Старые update-only/backport/cleanup миграции удалены. AI Content Center и post/page schema guard уже представлены непосредственно в `schema.sql`, поэтому дублирующие миграции не сохраняются.

## Definition of Done

- clean MySQL install: schema import → migrations 001–009 → 0 pending/changed;
- обязательные product vertical и RSS таблицы существуют физически;
- повторный `MigrationRunner` возвращает только `skipped`;
- произвольный префикс таблиц поддерживается;
- `schema_1_8_00.sql` и merged-manifest отсутствуют;
- следующая новая миграция получает номер `010` до следующего deliberate squash.
