# Архитектура Enix Platform

Enix Platform — PHP-монолит без обязательного внешнего framework. Публичные запросы входят через `index.php`, административные — через `admin/index.php`.

## Основные слои

- `core/Core/Router.php` и controller-классы — HTTP routing и request/response boundary.
- `core/Services/` — прикладная и бизнес-логика.
- `core/Database/` — MySQL/SQLite/file storage и failover-механизмы.
- `core/Security/` — политики загрузок, URL/proxy/security helpers.
- `admin/controllers`, `admin/services`, `admin/views` — административные сценарии.
- `templates/<theme>/` — server-rendered публичный UI.
- `data/migrations/` — последовательная схема обновлений; чистая установка использует merged schema и регистрирует bundled migrations как baseline.
- `extensions/vendor/` — поставляемые расширения; runtime-состояние их включения создаётся в `data/extensions/`.

## Данные и конфигурация

Конфигурация после установки хранится через `core/Core/ConfigVault.php` в `data/config.enc`; ключ рекомендуется вынести из web-root через `ENIX_CONFIG_KEY_FILE`. Runtime-данные в `data/`, `cache/` и `uploads/` не являются частью source-релиза.

MySQL может работать с аварийным SQLite failover. Failover-файлы по умолчанию шифруются `FailoverVault`; переменная `ENIX_FAILOVER_PLAINTEXT=1` предназначена только для тестов.

## Граница доступа

Административные действия проходят backend-проверку доступа и HTTP-method policy через `core/Security/AdminRouteRegistry.php`; POST-операции используют CSRF. Публичный web-server не должен раздавать внутренние каталоги или исполнять содержимое `uploads`.

## Проверенные контракты 2.3.47

Установщик владеет единственной schema.sql; обычные HTTP-функции не создают проверенные таблицы. Аварийный replay фиксирует domain DML + ID map + receipt одной MySQL-транзакцией. Общий OperationSafetyEngine удерживает внешний lock, требует проверенный checkpoint, выполняет apply/health/commit и общий rollback; специализированные adapters также удаляют добавленные executable files по собственному inventory. Отдельный экземпляр engine может получить instrumentation callback для исполняемых fault tests; HTTP/global test hooks отсутствуют.

ProductVerticalRuntimeCatalogService служит DB-only публичной границей: preview samples исключены в production, detail требует published, заявка подтверждается только после записи active DB. Пакетная загрузка связей CinemaCatalog ограничивает список пятью чтениями и не создаёт межзапросный cache как источник истины.
