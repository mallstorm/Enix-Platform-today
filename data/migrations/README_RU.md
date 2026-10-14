# Миграции Enix Platform после clean baseline

`install/schema.sql` содержит единое состояние базовой схемы, включая историческую цепочку `001–108`. Эти старые миграции удалены и больше не существуют для новой установки.

Каталог содержит только реальные изменения, которые идут после базовой `schema.sql`. Нумерация начата заново с `001`.

Текущая цепочка:

- `001_product_verticals_product_ready.sql`
- `002_rss_inbound_center.sql`
- `003_rss_inbound_source_health.sql`
- `004_rss_inbound_notifications_quality_legacy.sql`
- `005_rss_inbound_media_queue_polish.sql`
- `006_rss_inbound_html_crawler_polish.sql`
- `007_rss_inbound_rules_workflow.sql`
- `008_rss_icrawl_spider_auto.sql`
- `009_rss_source_taxonomy_clean.sql`

Чистая установка должна сначала импортировать `install/schema.sql`, затем реально выполнить эти миграции через `MigrationRunner`. Миграцию нельзя заранее помечать `applied` без выполнения.

Совместимость с прежней установленной БД для этого baseline reset не поддерживается: платформа разворачивается заново.
