# TropaTT CRM — Документация по API

[Совместимость и обновление](../docs_api/compatibility.md) · [HTTP-операции](../docs_api/contracts.md) · [Действия MCP](../docs_mcp/contracts.md)

Профиль `focus` содержит восемь инструментов для задач до фильтрации по правам. На новых веб-установках включён `agent-hardened`. Сверяйте версию и подтверждение для каждой операции, включая профиль, подзадачи, заметки и тарифы. Изменённый сценарий публикует второй администратор. Для метрик доступны `format=prometheus` и `format=otlp`. Клиент планирует шаги и оценивает результат, cron выполняет заданную последовательность.

Полный справочник REST API самодостаточной CRM TropaTT: базовый URL, авторизация, права доступа (RBAC), общие соглашения и полный реестр endpoint'ов.

**Язык:** **Русский** · [English](api_en.md) · [中文](api_zh.md)

> Последнее обновление: 2026-12-18. Источник данных: `upload/api/config/routes.php` и файлы маршрутов модулей.
>
> **Инвентарь маршрутов (2026-12-18):** ядро API: 1069 записей маршрутов (1224 операции method×route; 1208 операций OpenAPI и 16 явных внутренних исключений). Веб: 80 именованных маршрутов и пустой ключ по умолчанию. Legacy CRUD-алиасы помечены 🔄 и описаны там, где актуальны.

## Обзор

TropaTT предоставляет версионированный REST API с ответами JSON. Сервер проверяет права для защищённых маршрутов. Для интеграций используйте Bearer, для поддерживаемых браузерных запросов — сессию.

### Base URL

```
https://{host}/api/v1/
```

### Версионирование

Все основные endpoint'ы начинаются с `/api/v1/`. Некоторые внутренние endpoint'ы не имеют версии:

- `/install/*` — установка
- `/internal/migration/*` — миграции

### Форматы данных

| Формат | Использование |
|--------|--------------|
| `application/json` | Основной формат запросов и ответов |
| `multipart/form-data` | Загрузка файлов |
| Server-Sent Events | Real-time обновления (`/api/v1/events/stream`) |
| JSON-RPC | MCP endpoint (`/api/v1/mcp`) |

## Авторизация

### Bearer Token

Передавайте токен доступа в заголовке `Authorization`:

```
Authorization: Bearer <token>
```

Браузер по умолчанию передаёт cookie `crm_api_session`. Для POST, PUT, PATCH и DELETE с cookie-аутентификацией нужен также заголовок `X-CSRF-Token`.

### Публичные endpoint'ы (без авторизации)

`GET /api/v1/version`, `POST /api/v1/auth/login`, `POST /api/v1/security/password-reset`, `POST /api/v1/security/password-reset/confirm`, `POST /api/v1/security/invitations/accept` и endpoint'ы установщика.

### OAuth 2.1 для MCP-клиентов

| Метод | Эндпоинт | Назначение | Авторизация |
|------|----------|------------|-------------|
| GET | `/.well-known/oauth-protected-resource` | Protected Resource Metadata (RFC 9728) | Нет |
| GET | `/.well-known/oauth-authorization-server` | Authorization Server Metadata (RFC 8414) | Нет |
| POST | `/api/index.php?route=oauth/register` | Динамическая регистрация публичных клиентов (PKCE, rate-limited) | Нет |
| POST | `/api/index.php?route=oauth/token` | Authorization Code + PKCE S256 / ротация refresh | Client ID + PKCE |
| POST | `/api/index.php?route=oauth/revoke` | Отзыв access или refresh токена | Client ID опционально |

Страница согласия: `GET/POST /web/index.php?route=oauth-authorize` (требуется авторизованная сессия CRM и CSRF-токен). Scope — это permission-коды CRM из `scopes_supported`; OAuth-токены ограничены scope, никогда не root, принимаются только на `/api/v1/mcp` и хранятся в виде хэшей. Статические bearer-токены и API-ключи `apk_` продолжают работать.

### RBAC (права доступа)

Каждый защищённый endpoint объявляет требуемые permissions (например, `task.manage`, `user.view`). Валидный токен без нужного права возвращает `403`, невалидный или отсутствующий токен — `401`.

| Группа | Ключи прав |
|--------|-----------|
| Пользователи | `user.view`, `user.manage` |
| Роли | `role.view`, `role.manage` |
| Команды и отделы | `team.manage`, `department.manage` |
| Проекты | `project.manage`, `project.view` |
| Спецификации | `spec.view`, `spec.manage` |
| Задачи | `task.manage`, `task.view` |
| Клиенты и компании | `client.manage`, `client.view`, `company.manage`, `contact.manage`, `counterparty.manage` |
| Организации | `organization.manage` |
| Знания | `knowledge.view`, `knowledge.create`, `knowledge.edit`, `knowledge.delete`, `knowledge.publish`, `knowledge.comment`, `knowledge.manage`, `knowledge.analytics_view`, `knowledge.template_manage`, `knowledge.permission_manage`, `knowledge.admin`, `knowledge.import` |
| Настройки | `settings.manage`, `settings.view` |
| Трудозатраты | `worklog.view`, `worklog.manage` |
| Вебхуки | `webhook.manage` |
| Логи | `logs.view` |
| AI | `ai.use`, `ai.admin`, `ai.view_cron_results`, `ai.manage_cron_jobs` |
| Фича-флаги | `feature_flag.manage` |
| Финансы | `finance.ratecard.manage`, `finance.rate.manage`, `finance.rate.view_own_payout` |
| Импорт / экспорт | `import.manage`, `export.manage` |
| Согласования | `approval.manage` |
| Корзина | `recycle_bin.manage` |
| API-клиенты | `api_client.view`, `api_client.manage` |
| Входящие | `intake.view`, `intake.create`, `intake.manage`, `intake.delete`, `intake.accept` |
| Идеи | `idea.view`, `idea.manage` |
| Чат | `chat.use` |

## Общие соглашения

### Заголовки (headers)

| Header | Обязательный | Описание |
|--------|:---:|----------|
| `Authorization` | При авторизации Bearer | `Bearer <token>` |
| `Content-Type` | Для POST/PUT/PATCH | `application/json` или `multipart/form-data` |
| `Accept` | Нет | `application/json` (по умолчанию) |
| `X-CSRF-Token` | Для cookie-auth | CSRF-токен |
| `X-Request-Id` | Нет | ID запроса (для трейсинга) |
| `X-Correlation-Id` | Нет | ID корреляции |
| `X-Idempotency-Key` | Нет | Ключ идемпотентности (защита от повторных списаний/мутаций) |
| `X-Hub-Signature-256` | Inbound / Webhooks | HMAC-SHA256 подпись для входящих вебхуков и e-commerce адаптеров (`sha256=<hex>`) |
| `X-Webhook-Signature` | Outbound webhooks | HMAC-SHA256 подпись, передаваемая при доставке исходящих событий |
| `X-Webhook-Event` | Outbound webhooks | Код события (например `task.created`, `order.updated`) |
| `X-Webhook-Timestamp` | Outbound webhooks | ISO 8601 UTC временная метка отправки |
| `X-Locale` | Нет | Локаль: `ru-ru` или `en-gb` |

### Успешный ответ (2xx)

```json
{
  "success": true,
  "data": { },
  "meta": { "cursor": "next_cursor_string", "has_more": true }
}
```

### Ошибка (4xx/5xx)

```json
{
  "success": false,
  "error": { "code": "ERROR_CODE", "message": "Человекочитаемое описание" }
}
```

### Ошибка валидации (422)

```json
{
  "success": false,
  "error": {
    "code": "VALIDATION_ERROR",
    "message": "Validation failed",
    "errors": { "field_name": ["Сообщение об ошибке"] }
  }
}
```

### HTTP-статусы

| Статус | Использование |
|--------|--------------|
| 200 | Успешный GET/PATCH/PUT/DELETE |
| 201 | Успешный POST (создание) |
| 204 | Успешный DELETE без тела ответа |
| 400 | Неверный запрос / невалидный JSON |
| 401 | Не авторизован / невалидный токен |
| 403 | Недостаточно прав |
| 404 | Ресурс не найден |
| 409 | Конфликт |
| 422 | Ошибка валидации |
| 429 | Rate limit превышен |
| 500 | Внутренняя ошибка сервера |

### Пагинация

Cursor-based: используйте параметр `cursor` и `limit`, читайте `meta.cursor` и `meta.has_more` из ответа.

### Идентификаторы

Все ID — ULID (26 символов). `row_version` — целое число для optimistic locking при обновлении.

### Идемпотентность

Заголовок `X-Idempotency-Key` предотвращает дублирование операций и защищает от повторной обработки запросов при сбоях сети. Сохранённая запись привязана к актору, активному workspace, маршруту и хэшу точного тела запроса:

- Идентичный повтор (тот же актор, workspace, маршрут, ключ и тело) возвращает исходный ответ с `meta.idempotency_replayed: true`.
- Тот же ключ с другим телом возвращает `409` (`IDEMPOTENCY_PAYLOAD_MISMATCH`).
- Тот же ключ, пока исходный запрос ещё выполняется, возвращает `409` (`IDEMPOTENCY_IN_PROGRESS`) с `meta.retry_after` в секундах; повторите после этого окна. Заявка, брошенная упавшим запросом, автоматически перехватывается через 120 секунд.
- Ключ, выданный в другом workspace, никогда не воспроизводится между workspace (`IDEMPOTENCY_ORG_MISMATCH` как defence-in-depth защита).
- Завершённые записи хранятся 7 дней и затем удаляются автоматически.

### Оптимистичная блокировка (STORM)

Мутации версионируемых ключевых сущностей (`tasks`, `projects`, `intake items`, `пространства/страницы базы знаний`, `спецификации/предложения изменений`, `clients`, `counterparties`, `companies`, `contacts`, `users`, команды/отделы (`teams`/`departments`), комментарии задач (`comments`), `organizations`, `recurring_rules`, сохранённые представления (`views`), `ideas`, `calendar_events`, `milestones`, `work_logs`, `chat_messages`, `webhook_subscriptions`, `automation_rules`, `custom_fields`, уроки проектов (`project_lessons`), эпизоды опыта агентов (`agent_experience`) и пользовательские MCP-плейбуки (`agent_playbooks`)) поддерживают оптимистичную блокировку через целочисленное поле `row_version` (для отдельных сущностей используются свои коды конфликта: `SPEC_VERSION_CONFLICT`, `EXPERIENCE_VERSION_CONFLICT`, `LESSON_VERSION_CONFLICT`, `PLAYBOOK_VERSION_CONFLICT`):
- При получении сущности клиент фиксирует её `row_version` (также возвращается в `meta.row_version` ответа).
- При отправке изменений (`PATCH` / `PUT`) передаётся `row_version`, его алиас `expected_row_version` или HTTP-заголовок `If-Match: "3"` (weak `W/"3"` допускается).
- Некорректное/противоречивое предусловие возвращает `400 INVALID_ROW_VERSION`. Если сущность успела измениться другим пользователем, сервер возвращает `409 ROW_VERSION_CONFLICT` (для спецификаций — `409 SPEC_VERSION_CONFLICT`) с `meta.current_row_version`.
- **Мутации с аутентификацией по API-ключу по умолчанию требуют предусловие версии**; без него возвращается `428 ROW_VERSION_REQUIRED` с `meta.required`. Запросы веб-интерфейса с cookie-аутентификацией сохраняют необязательное предусловие. Строгое требование обязательно и не отключается переменными окружения (устаревшее значение `CRM_REST_REQUIRE_ROW_VERSION` игнорируется).

### Алиасы статусов задач и быстрые фильтры

Для устранения рассогласования enum-статусов между CRM, AI-агентами и внешними CMS:
- **Двунаправленные алиасы статусов**: `todo` $\leftrightarrow$ `new`, `done` $\leftrightarrow$ `completed`, `canceled` $\leftrightarrow$ `cancelled`. Запрос `status=todo` прозрачно возвращает как задачи со статусом `todo`, так и `new`.
- **Алиас поля исполнителя**: `assignee_user_public_id` — именно это имя используют ответы API и этот документ — принимается как синоним `assignee_user_id` в `POST /api/v1/tasks` и `PATCH /api/v1/tasks/{public_id}`. Явно переданный `assignee_user_id` имеет приоритет; `assignee_user_id: null` по-прежнему снимает исполнителя. Ссылка, которая ни на кого не указывает, отвечает `404 ASSIGNEE_NOT_FOUND`, а не игнорируется, — случайно создать задачу без исполнителя больше нельзя (см. CHANGELOG, PRJ-434).
- **Контекст lease агента при обновлении**: `PATCH /api/v1/tasks/{public_id}` может принимать `agent_lease_context: {agent_id, run_id, token, generation}`. Заполняйте его только контекстом активного lease этой задачи, полученным через `crm_agent_lease`; actor и рабочее пространство сервер берёт из авторизованного запроса. Не сохраняйте и не журналируйте `token`. Активный lease другого исполнителя или устаревшее поколение возвращают `409 TASK_LEASED` / `409 TASK_LEASE_OWNERSHIP_LOST`; обычные пользовательские изменения задачи без активного lease остаются допустимыми.
- **Быстрые фильтры активности**:
  - `hide_done=1`: Исключает завершённые, отменённые и архивные задачи (`done`, `completed`, `canceled`, `cancelled`, `archived`).
  - `active_only=1`: Полный аналог флага `hide_done=1`.
  - `exclude_statuses=done,archived`: Явный список исключений через запятую с автоматическим разворачиванием алиасов.
  - `include_archived_projects=1`: Возвращает задачи проектов, отправленных в архив. По умолчанию они **скрыты**, поэтому `GET /tasks?hide_done=1` отдаёт ровно тот же набор, что счётчики дашборда «Активные задачи» / `overdue_tasks` (это изменение поведения — см. CHANGELOG). Задачи без проекта видны всегда, а просмотр архива (`archived=1`) не сужается.
  - `include_ancestors=1`: В связке с фильтром `status` дополнительно возвращает родительские задачи дочерних, попавших в выборку, даже если родитель находится в другом статусе. Предназначен для иерархического/дерево вида, чтобы структура вложенности сохранялась при фильтрации по статусу. Учитываются только **видимые** дочерние задачи — мягко удалённая, архивная подзадача или подзадача архивного проекта не вытягивает родителя в список, — а `exclude_statuses` / `hide_done` ослабляется только для строк-родителей: завершённая задача возвращается исключительно как рамка дерева для подходящей дочерней, но не отдельной строкой.
  - `hierarchy=1`: Включает пагинацию целыми корневыми группами. `limit` задаёт число корневых групп на странице, а ответ содержит все доступные вложенные задачи этих групп. При активных фильтрах API добавляет доступные цепочки предков; сведения о группах, совпадениях и фактически возвращённых задачах находятся в `meta.hierarchy`. Курсорная пагинация в этом режиме заменяется offset-пагинацией.

### Манифест A2A Agent Card

- Карточка самодекларации агентов по стандарту RFC 8615 доступна публично:
  - `GET /.well-known/agent-card.json`
  - `GET /api/v1/agent-card`
- Содержит манифест возможностей агента, MCP endpoints и поддерживаемые методы аутентификации.

## OpenAPI и MCP

- **OpenAPI-спецификация** — машиночитаемая спецификация отдаётся работающей установкой на `GET /api/v1/docs/openapi`.
- **MCP (Model Context Protocol)** — CRM предоставляет JSON-RPC MCP endpoint на `POST /api/v1/mcp` для AI-агентов. См. документацию MCP в репозитории.

## Реестр endpoint'ов

> **Примечание:** многие endpoint'ы имеют два варианта URL — RESTful (`/api/v1/resources`) и alias (`/api/v1/resource/list`, `/api/v1/resource/create`). Alias'ы отмечены пометкой `🔄`.

### Install & Migration

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/install/status` | Статус установки | Нет | — | Проверка, установлена ли CRM |
| GET, POST | `/install/check` | Проверка подключения к БД | Нет | — | Валидация параметров подключения |
| POST | `/install/setup` | Запуск установки | Нет | — | Создание таблиц, root-пользователя |
| GET | `/internal/migration/status` | Статус миграций | Да | `settings.manage` | Текущее состояние миграций |
| POST | `/internal/migration/up` | Применение миграций | Да | `settings.manage` | Запуск pending миграций |
| GET | `/internal/migration/dry-run` | Dry-run миграций | Да | `settings.manage` | Предварительный просмотр изменений |
| GET | `/internal/migration/rollback-check` | Проверка отката | Да | `settings.manage` | Проверка возможности отката |

### Health & Version

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/health/status` | Базовая проверка здоровья | Да | — | Статус сервиса |
| GET | `/api/v1/health/deep` | Глубокая проверка здоровья | Да (только root) | — | Проверка БД, кэша, AI |
| GET | `/api/v1/health/agent-config` | Проверка конфигурации для агентов | Да | `settings.manage` | Безопасный отчёт: root MCP политика, строгие предусловия, approvals для outbound/экспорта, mutation-контракт, scoped-ключи; без секретов |
| GET | `/api/v1/version` | Версия CRM (публичный) | Нет | — | Текущая версия без авторизации; содержит объект `documentation` со ссылками на доки API/MCP/Modules |
| GET | `/api/v1/languages` | Список доступных языков | Нет | — | Публичный список активных локалей с названиями |
| GET | `/api/v1/agent-card` | Манифест A2A Agent Card | Нет | — | RFC 8615 карточка агента и открытий протоколов |
| POST | `/api/v1/mcp` | Model Context Protocol | Да (делегированный RBAC по инструментам) | — | JSON-RPC для AI-агентов |

### Core Update

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/core/version` | Версия ядра | Да | `settings.manage` | Детальная информация о версии |
| GET | `/api/v1/core/updates/status` | Статус обновлений | Да | `settings.manage` | Доступные обновления |
| POST | `/api/v1/core/updates/check` | Проверка обновлений | Да | `settings.manage` | Запрос на проверку новых версий |
| GET | `/api/v1/core/updates/changes` | Список изменений | Да | `settings.manage` | Changelog между версиями |
| POST | `/api/v1/core/updates/preflight` | Preflight проверка | Да | `settings.manage` | Проверка готовности к обновлению |
| POST | `/api/v1/core/updates/session` | Сессия обновления | Да | `settings.manage` | Создание сессии обновления |
| GET | `/api/v1/core/updates/history` | История обновлений | Да | `settings.manage` | Журнал прошлых обновлений |
| GET | `/api/v1/core/updates/log/{job_id}` | Лог обновления | Да | `settings.manage` | Детали конкретного обновления |
| POST | `/api/v1/core/updates/recovery-key` | Ключ восстановления | Да | `settings.manage` | Выпуск recovery-ключа для сессии обновления |

### Auth

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| POST | `/api/v1/auth/login` | Вход в систему | Нет | — | Аутентификация, выдача токена |
| POST | `/api/v1/auth/logout` | Выход из системы | Да | — | Завершение сессии |
| GET | `/api/v1/auth/me` | Текущий пользователь | Да | — | Данные авторизованного пользователя |
| GET | `/api/v1/auth/menu` | Меню пользователя | Да | — | Структура меню для роли |
| GET | `/api/v1/auth/menu/preferences` | Предпочтения меню | Да | — | Настройки видимости пунктов |
| PUT, PATCH | `/api/v1/auth/menu/preferences` | Сохранение предпочтений меню | Да | — | Обновление настроек видимости |
| GET | `/api/v1/roles/{public_id}/menu-template` | Шаблон меню роли | Да | `role.manage` | Шаблон меню для назначения роли |
| PUT, PATCH | `/api/v1/roles/{public_id}/menu-template` | Сохранение шаблона меню роли | Да | `role.manage` | Обновление шаблона. Строгий режим скрывает пункты, отсутствующие в шаблоне роли. Передайте strict: true вместе с items. Существующие шаблоны сохраняют прежнее поведение. |
| GET | `/api/v1/teams/{public_id}/menu-template` | Шаблон меню команды | Да | `team.manage` | Шаблон меню для назначения команды |
| PUT, PATCH | `/api/v1/teams/{public_id}/menu-template` | Сохранение шаблона меню команды | Да | `team.manage` | Обновление шаблона |
| GET | `/api/v1/users/{public_id}/menu-preferences` | Предпочтения меню пользователя (админ) | Да | `user.manage` | Админское управление |
| PUT, PATCH | `/api/v1/users/{public_id}/menu-preferences` | Сохранение предпочтений меню пользователя (админ) | Да | `user.manage` | Админское управление |

### App

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/app/capabilities` | Манифест возможностей | Да | — | Бутстрап мобильного клиента: актор, рабочее пространство, права, контракт протокола (идемпотентность, row_version, заголовок рабочего пространства); Доступно для внешних гостей |

### Telemetry

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| POST | `/api/v1/telemetry/frontend-event` | Фронтенд-событие | Да | — | Телеметрия с клиента; Доступно для внешних гостей |
| POST | `/api/v1/telemetry/csp-report` | CSP-отчёт | Нет | — | Content Security Policy нарушения |
| POST | `/api/v1/telemetry/login-debug` | Лог отладки входа | Да | `logs.view` | Отладочная информация при входе |

### Users

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/users` 🔄 | Список пользователей | Да | `user.view` | Cursor-based пагинация |
| POST | `/api/v1/users` 🔄 | Создание пользователя | Да | `user.manage` | — |
| GET | `/api/v1/users/{public_id}` 🔄 | Детали пользователя | Да | `user.view` | — |
| PATCH, PUT | `/api/v1/users/{public_id}` 🔄 | Обновление пользователя | Да | `user.manage` | Optimistic locking (`row_version`); API-key требует предусловие |
| DELETE | `/api/v1/users/{public_id}` 🔄 | Деактивация пользователя | Да | `user.manage` | Soft-delete |
| GET | `/api/v1/users/{public_id}/tokens` 🔄 | Токены пользователя | Да | `user.view` | — |
| GET | `/api/v1/users/{public_id}/avatar` | Изображение аватара пользователя | Да | — | Бинарный; доступно любому авторизованному пользователю |
| POST | `/api/v1/users/{public_id}/tokens/rotate` 🔄 | Ротация токена | Да | `user.manage` | — |
| DELETE | `/api/v1/users/{public_id}/tokens` 🔄 | Отзыв токена | Да | `user.manage` | — |
| GET | `/api/v1/users/{public_id}/activity` 🔄 | Активность пользователя | Да | `user.view` | Лента действий |

### Roles

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/roles` 🔄 | Список ролей | Да | `role.view` | — |
| POST | `/api/v1/roles` 🔄 | Создание роли | Да | `role.manage` | Только root. Обязательные: `code` (уникальный slug), `title`. Опционально: `permission_codes` (массив) |
| PATCH, PUT | `/api/v1/roles/{public_id}` 🔄 | Обновление роли | Да | `role.manage` | Только root (F2-4) |
| DELETE | `/api/v1/roles/{public_id}` 🔄 | Удаление роли | Да | `role.manage` | Только root (F2-4) |

### Permissions

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/permissions` 🔄 | Все разрешения системы | Да | `role.view` | Справочник |
| GET | `/api/v1/roles/{public_id}/permissions` 🔄 | Разрешения роли | Да | `role.view` | — |
| PUT, PATCH | `/api/v1/roles/{public_id}/permissions` 🔄 | Назначение разрешений роли | Да | `role.manage` | Только root (F2-4) |
| GET | `/api/v1/admin/role-matrix` 🔄 | Матрица ролей | Да | `role.manage` | — |
| PUT, PATCH | `/api/v1/admin/role-matrix` 🔄 | Обновление матрицы ролей | Да | `role.manage` | Только root (F2-4) |

### API Clients

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/api-clients` 🔄 | Список API-клиентов | Да | `api_client.view` | Каждый элемент: keys_count, active_keys_count |
| GET | `/api/v1/api-clients/options` 🔄 | Опции API-клиентов | Да | `api_client.view` | — |
| POST | `/api/v1/api-clients` 🔄 | Создание API-клиента | Да | `api_client.manage` | Автоматически выдаёт первый ключ (api_key + plain_key, показывается однократно). Тело: title, is_active, необязательно scopes, full_access (явное разрешение полного доступа; по умолчанию false), key_name, key_expires_at. Без scopes сохраняется read-only пресет в пределах прав создателя |
| GET | `/api/v1/api-clients/{public_id}` 🔄 | Детали API-клиента | Да | `api_client.view` | — |
| PATCH, PUT | `/api/v1/api-clients/{public_id}` 🔄 | Обновление API-клиента | Да | `api_client.manage` | title, is_active, scopes, full_access |
| DELETE | `/api/v1/api-clients/{public_id}` 🔄 | Удаление API-клиента | Да | `api_client.manage` | — |
| GET | `/api/v1/api-clients/{public_id}/keys` 🔄 | Список ключей клиента | Да | `api_client.view` | — |
| POST | `/api/v1/api-clients/{public_id}/keys` 🔄 | Выпуск ключа | Да | `api_client.manage` | `name`, `scopes`, `full_access` (по умолчанию false), `expires_at`, опционально неизменяемая привязка `bound_resource_type` (`project` \| `task`) + `bound_resource_public_id`; `plain_key` возвращается один раз |
| POST | `/api/v1/api-keys/{public_id}/rotate` 🔄 | Ротация ключа | Да | `api_client.manage` | — |
| POST, DELETE | `/api/v1/api-keys/{public_id}/revoke` 🔄 | Отзыв ключа | Да | `api_client.manage` | — |
| GET | `/api/v1/api-keys/{public_id}/usage` 🔄 | Использование ключа | Да | `api_client.view` | — |

### Teams & Departments

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/teams` 🔄 | Список команд | Да | `team.manage` | — |
| POST | `/api/v1/teams` 🔄 | Создание команды | Да | `team.manage` | — |
| GET | `/api/v1/teams/{public_id}` 🔄 | Детали команды | Да | `team.manage` | — |
| PATCH, PUT | `/api/v1/teams/{public_id}` 🔄 | Обновление команды | Да | `team.manage` | Optimistic locking (`row_version`); API-key требует предусловие |
| DELETE | `/api/v1/teams/{public_id}` 🔄 | Удаление команды | Да | `team.manage` | — |
| GET | `/api/v1/departments` 🔄 | Список отделов | Да | `department.manage` | — |
| POST | `/api/v1/departments` 🔄 | Создание отдела | Да | `department.manage` | — |
| GET | `/api/v1/departments/{public_id}` 🔄 | Детали отдела | Да | `department.manage` | — |
| PATCH, PUT | `/api/v1/departments/{public_id}` 🔄 | Обновление отдела | Да | `department.manage` | Optimistic locking (`row_version`) |
| DELETE | `/api/v1/departments/{public_id}` 🔄 | Удаление отдела | Да | `department.manage` | — |

### Companies, Clients, Contacts, Counterparties

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/companies` 🔄 | Список компаний | Да | `company.manage` | — |
| POST | `/api/v1/companies` 🔄 | Создание компании | Да | `company.manage` | — |
| GET | `/api/v1/companies/{public_id}` 🔄 | Детали компании | Да | `company.manage` | — |
| PATCH, PUT | `/api/v1/companies/{public_id}` 🔄 | Обновление компании | Да | `company.manage` | — |
| DELETE | `/api/v1/companies/{public_id}` 🔄 | Удаление компании | Да | `company.manage` | — |
| GET | `/api/v1/clients` 🔄 | Список клиентов | Да | `client.manage \| client.view` | — |
| POST | `/api/v1/clients` 🔄 | Создание клиента | Да | `client.manage` | — |
| GET | `/api/v1/clients/{public_id}` 🔄 | Детали клиента | Да | `client.manage \| client.view` | — |
| PATCH, PUT | `/api/v1/clients/{public_id}` 🔄 | Обновление клиента | Да | `client.manage` | — |
| DELETE | `/api/v1/clients/{public_id}` 🔄 | Удаление клиента | Да | `client.manage` | — |
| GET | `/api/v1/counterparties` 🔄 | Список контрагентов | Да | `counterparty.manage` | Фильтр по типу, поиску |
| POST | `/api/v1/counterparties` 🔄 | Создание контрагента | Да | `counterparty.manage` | Обязательное: `title`. Опционально: `type`, `description` |
| GET | `/api/v1/counterparties/{public_id}` 🔄 | Детали контрагента | Да | `counterparty.manage` | — |
| PATCH, PUT | `/api/v1/counterparties/{public_id}` 🔄 | Обновление контрагента | Да | `counterparty.manage` | — |
| DELETE | `/api/v1/counterparties/{public_id}` 🔄 | Удаление контрагента | Да | `counterparty.manage` | — |
| GET | `/api/v1/contacts` 🔄 | Список контактов | Да | `contact.manage` | — |
| POST | `/api/v1/contacts` 🔄 | Создание контакта | Да | `contact.manage` | Требуется `full_name` (max 255) |
| GET | `/api/v1/contacts/{public_id}` 🔄 | Детали контакта | Да | `contact.manage` | — |
| PATCH, PUT | `/api/v1/contacts/{public_id}` 🔄 | Обновление контакта | Да | `contact.manage` | — |
| DELETE | `/api/v1/contacts/{public_id}` 🔄 | Удаление контакта | Да | `contact.manage` | — |

### External Users (Client Portal)

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| POST | `/api/v1/external-users/invite` | Пригласить контакт в клиентский портал | Да | `contact.manage` | Создаёт аккаунт `external_guest` для контакта; требуется привязанный контрагент и валидный email. Тело: `external_role` (`observer` \| `executor`, по умолчанию `observer`) |
| POST | `/api/v1/external-users/accept` | Принять приглашение, задать пароль | Нет | — | Публичный; требует `token` приглашения + `password` (мин. 8 симв.) |
| GET | `/api/v1/external-users` | Список внешних (портальных) пользователей | Да | `contact.manage` | Каждый элемент включает `external_role` |
| POST | `/api/v1/external-users/{public_id}/deactivate` | Отозвать доступ в портал | Да | `contact.manage` | Деактивирует аккаунт внешнего пользователя |
| GET | `/api/v1/external-users/{public_id}/project-access` | Список проектов, выданных исполнителю | Да | `contact.manage` | Только для роли executor |
| POST | `/api/v1/external-users/{public_id}/project-access` | Выдать доступ к проекту исполнителю | Да | `project.manage` | Тело: `project_public_id`. Идемпотентно (уникально по паре пользователь+проект) |
| DELETE | `/api/v1/external-users/{public_id}/project-access/{project_public_id}` | Отозвать доступ к проекту | Да | `project.manage` | — |

**Модель доступа:** внешний пользователь (`is_external = true`) входит под своим приглашённым email в качестве логина и имеет одну из двух ролей (`external_role`):

- **`observer`** (по умолчанию) — через row-level security видит только проекты и задачи своего контрагента (`ProjectService`/`TaskService` фильтруют по `client_public_id` на уровне SQL, а не в PHP-массиве). Это классический режим клиентского портала для просмотра и комментирования.
- **`executor`** — фрилансер/подрядчик, доступ которого вместо этого определяется явными выдачами по каждому проекту в таблице `external_user_project_access` (см. endpoint-ы project-access выше). Выдачи узкие (по одному проекту), аудируемые и отзываемые; они не привязаны к конкретному контрагенту, поэтому один аккаунт-исполнитель может получить доступ к проектам разных, не связанных между собой контрагентов, ни разу не получив видимость всего контрагента целиком. При приглашении исполнителю автоматически выдаются все неархивные проекты приглашающего контрагента; остальные проекты (в том числе от других контрагентов) выдаются явно через `POST .../project-access`.

Помимо проверки прав, жёсткий allowlist маршрутов (`external_ok` в `routes.php`, применяется централизованно в `App::run()`) ограничивает внешние сессии до `auth/me`, `auth/logout`, `auth/menu`, `projects` (list/get), `tasks` (list/get/create/comments/files), `files` (upload/get/download) и `notifications` — любой другой endpoint вернёт `403 EXTERNAL_ACCESS_DENIED`, даже если проверка прав сама по себе разрешила бы доступ. Второй, более узкий allowlist (`external_executor_ok`, на `GET`/`POST /api/v1/worklogs`) дополнительно требует `external_role === 'executor'`, поэтому логировать время по задаче может только исполнитель — наблюдатель никогда, даже несмотря на общий `is_external = true`. Веб-приложение зеркалирует это на уровне страниц: меню и доступные маршруты для внешних аккаунтов ограничены разделами «Проекты», «Задачи», «Уведомления».

### Client Cabinet

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/client-cabinet/projects` 🔄 | Проекты клиента | Да | `client.manage` | Только свои проекты |
| GET | `/api/v1/client-cabinet/projects/{public_id}` 🔄 | Детали проекта клиента | Да | `client.manage` | — |
| GET | `/api/v1/client-cabinet/projects/{public_id}/tasks` 🔄 | Задачи проекта клиента | Да | `client.manage` | — |

### Organizations

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/organizations/available` 🔄 | Доступные пользователю организации | Да | — | Возвращает доступные orgs + флаг is_root |
| GET | `/api/v1/organizations` 🔄 | Список организаций | Да | `organization.manage` | Фильтр: `q`, `type` |
| POST | `/api/v1/organizations` 🔄 | Создание организации | Да | `organization.manage` | — |
| GET | `/api/v1/organizations/{public_id}` 🔄 | Детали организации | Да | `organization.manage` | — |
| PATCH, PUT | `/api/v1/organizations/{public_id}` 🔄 | Обновление организации | Да | `organization.manage` | Optimistic locking (`row_version`); API-key требует предусловие |
| DELETE | `/api/v1/organizations/{public_id}` 🔄 | Удаление организации | Да | `organization.manage` | — |
| GET | `/api/v1/organizations/{public_id}/members` 🔄 | Участники организации | Да | `organization.manage` | — |
| POST | `/api/v1/organizations/{public_id}/members` 🔄 | Добавление участника | Да | `organization.manage` | Тело: `user_public_id`, `role_code` |
| PATCH, PUT | `/api/v1/organizations/{public_id}/members/{user_public_id}` 🔄 | Обновление роли участника | Да | `organization.manage` | Тело: `role_code` |
| DELETE | `/api/v1/organizations/{public_id}/members/{user_public_id}` 🔄 | Удаление участника | Да | `organization.manage` | — |
| GET | `/api/v1/organizations/{public_id}/invitations` 🔄 | Список приглашений | Да | `organization.manage` | — |
| POST | `/api/v1/organizations/{public_id}/invitations` 🔄 | Создание приглашения | Да | `organization.manage` | Тело: `email` |
| POST | `/api/v1/organizations/{public_id}/invitations/{invitation_public_id}/resend` 🔄 | Повторная отправка приглашения | Да | `organization.manage` | — |
| DELETE | `/api/v1/organizations/{public_id}/invitations/{invitation_public_id}` 🔄 | Отзыв приглашения | Да | `organization.manage` | — |
| POST | `/api/v1/organizations/{public_id}/invitations/accept` 🔄 | Принятие приглашения | Нет | — | Тело: `token` |

### Statuses, Priorities, Tags

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/statuses` 🔄 | Список статусов | Да | `task.manage` | Фильтр по `scope` (task/project); Доступно для внешних исполнителей (коды worklog_activity) |
| POST | `/api/v1/statuses` 🔄 | Создание статуса | Да | `task.manage` | Требуется `title`, `code` (уникальный), `scope` (task/project), `color` (HEX) |
| GET | `/api/v1/statuses/{public_id}` 🔄 | Детали статуса | Да | `task.manage` | — |
| PATCH, PUT | `/api/v1/statuses/{public_id}` 🔄 | Обновление статуса | Да | `task.manage` | — |
| DELETE | `/api/v1/statuses/{public_id}` 🔄 | Удаление статуса | Да | `task.manage` | — |
| POST | `/api/v1/statuses/{public_id}/remap-delete` 🔄 | Удаление с переназначением | Да | `task.manage` | Перенос задач на другой статус |
| GET | `/api/v1/projects/{public_id}/statuses` | Статусы рабочего процесса проекта | Да | `project.manage`, `project.view` | Возвращает действующий workflow проекта (`mode`, `items`) |
| PUT | `/api/v1/projects/{public_id}/statuses` | Сохранить workflow проекта | Да | `project.manage` | Тело: `mode` (`default` или `custom`), `items` (обязательно для custom); заменяет workflow проекта |
| POST | `/api/v1/projects/{public_id}/statuses` | Создать статус проекта | Да | `project.manage` | Требуются `code` (до 64) и `title` (до 255); создаёт task-статус проекта; возвращает `201` с `status` и `workflow` |
| GET | `/api/v1/priorities` 🔄 | Список приоритетов | Да | `task.manage` | — |
| POST | `/api/v1/priorities` 🔄 | Создание приоритета | Да | `task.manage` | — |
| GET | `/api/v1/priorities/{public_id}` 🔄 | Детали приоритета | Да | `task.manage` | — |
| PATCH, PUT | `/api/v1/priorities/{public_id}` 🔄 | Обновление приоритета | Да | `task.manage` | — |
| DELETE | `/api/v1/priorities/{public_id}` 🔄 | Удаление приоритета | Да | `task.manage` | — |
| GET | `/api/v1/tags` 🔄 | Список тегов | Да | `task.manage` | — |
| POST | `/api/v1/tags` 🔄 | Создание тега | Да | `task.manage` | — |
| GET | `/api/v1/tags/{public_id}` 🔄 | Детали тега | Да | `task.manage` | — |
| PATCH, PUT | `/api/v1/tags/{public_id}` 🔄 | Обновление тега | Да | `task.manage` | — |
| DELETE | `/api/v1/tags/{public_id}` 🔄 | Удаление тега | Да | `task.manage` | — |

### Task-Tag Binding

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/tasks/{task_public_id}/tags` 🔄 | Теги задачи | Да | `task.manage` | — |
| POST | `/api/v1/tasks/{task_public_id}/tags/{tag_public_id}` 🔄 | Привязка тега | Да | `task.manage` | — |
| DELETE | `/api/v1/tasks/{task_public_id}/tags/{tag_public_id}` 🔄 | Отвязка тега | Да | `task.manage` | — |

### Projects

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/projects` 🔄 | Список проектов | Да | `project.manage \| project.view` | Cursor-based, фильтры: `status`, `client_public_id`, `q` |
| POST | `/api/v1/projects` 🔄 | Создание проекта | Да | `project.manage` | — |
| GET | `/api/v1/projects/{public_id}` 🔄 | Детали проекта | Да | `project.manage \| project.view` | — |
| PATCH, PUT | `/api/v1/projects/{public_id}` 🔄 | Обновление проекта | Да | `project.manage` | Optimistic locking |
| DELETE | `/api/v1/projects/{public_id}` 🔄 | Архивация проекта | Да | `project.manage` | Soft-delete |
| GET | `/api/v1/projects/{public_id}/timeline` 🔄 | Таймлайн (Gantt) | Да | `project.manage` | — |
| GET | `/api/v1/projects/{public_id}/summary` 🔄 | Сводка по проекту | Да | `project.manage` | Прогресс, задачи, вехи |
| GET | `/api/v1/projects/{public_id}/milestones-summary` 🔄 | Сводка по вехам | Да | `project.manage` | — |
| GET | `/api/v1/projects/{public_id}/risks` 🔄 | Риски проекта | Да | `project.manage` | — |
| GET | `/api/v1/projects/{public_id}/workload` 🔄 | Загрузка участников | Да | `project.manage` | — |
| POST | `/api/v1/projects/{project_public_id}/client-chat` | Создать чат проекта с клиентом | Да | `project.manage` | — |
| POST | `/api/v1/projects/{project_public_id}/client-chat/participants` | Добавить участника в чат | Да | `project.manage` | — |
| DELETE | `/api/v1/projects/{project_public_id}/client-chat/participants/{user_public_id}` | Удалить участника из чата | Да | `project.manage` | — |

### Tasks

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/tasks` 🔄 | Список задач | Да | `task.manage \| task.view` | Cursor-based, фильтры; `start_at_from` и `start_at_to` ограничивают включительный диапазон плановой даты начала (до 62 дней) |
| POST | `/api/v1/tasks` 🔄 | Создание задачи | Да | `task.manage` | — |
| GET | `/api/v1/tasks/assignee-options` | Исполнители задач | Да | `task.manage` | Активные участники выбранного пространства. Возвращает public_id, full_name и login. Требуется task.manage. |
| GET | `/api/v1/tasks/board` 🔄 | Канбан-доска | Да | `task.manage` | Группировка по статусам |
| POST | `/api/v1/tasks/bulk` 🔄 | Массовое обновление | Да | `task.manage` | — |
| GET | `/api/v1/tasks/by-key/{task_key}` | Задача по ключу | Да | `task.manage` | Человекочитаемый ключ |
| GET | `/api/v1/tasks/{public_id}` 🔄 | Детали задачи | Да | `task.manage \| task.view` | С комментариями, файлами и т.д. |
| PATCH, PUT | `/api/v1/tasks/{public_id}` 🔄 | Обновление задачи | Да | `task.manage` | Optimistic locking; optional `agent_lease_context` для fenced update; конфликт lease — HTTP 409 |
| DELETE | `/api/v1/tasks/{public_id}` 🔄 | Удаление задачи (корзина) | Да | `task.manage` | Soft-delete |
| POST | `/api/v1/tasks/{public_id}/move` 🔄 | Перемещение на доске | Да | `task.manage` | Тело: `to_status_public_id` (или `to_status`) |
| GET | `/api/v1/tasks/{public_id}/activity` | Активность задачи | Да | `task.manage` | Лента действий; Доступно для внешних исполнителей |
| GET | `/api/v1/tasks/{public_id}/comments` 🔄 | Комментарии задачи | Да | `task.manage` | — |
| POST | `/api/v1/tasks/{public_id}/comments` 🔄 | Добавление комментария | Да | `task.manage` | Тело: `body` (string, max 8000). Возвращает созданный комментарий с `public_id` |
| GET | `/api/v1/tasks/{public_id}/files` | Файлы задачи | Да | `task.manage` | — |
| POST | `/api/v1/tasks/{public_id}/knowledge-pages` | Привязка страницы знаний | Да | `task.manage`, `knowledge.view` | Привязка страницы базы знаний к задаче |
| GET | `/api/v1/tasks/sidebar` | Статистика боковой панели задач | Да | `task.manage` | — |
| PUT | `/api/v1/tasks/sidebar` | Обновить боковую панель задач | Да | `task.manage` | — |

### Task Relations v2

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/tasks/{public_id}/relations` | Связи задачи | Да | `task.manage` | — |
| POST | `/api/v1/tasks/{public_id}/relations` | Создание связи | Да | `task.manage` | — |
| DELETE | `/api/v1/task-relations/{public_id}` | Удаление связи | Да | `task.manage` | — |
| GET | `/api/v1/task-relations/search-tasks` | Поиск задач для связи | Да | `task.manage` | — |

### Comments

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| PATCH, PUT | `/api/v1/comments/{public_id}` 🔄 | Обновление комментария | Да | — | Optimistic locking (`row_version`); автор или участник задачи |
| DELETE | `/api/v1/comments/{public_id}` 🔄 | Удаление комментария | Да | — | Мягкое удаление; увеличивает `row_version` |

### Comment Drafts

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/tasks/{public_id}/comment-draft` 🔄 | Получение черновика | Да | `task.manage` | — |
| POST, PUT, PATCH | `/api/v1/tasks/{public_id}/comment-draft` 🔄 | Сохранение черновика | Да | `task.manage` | — |
| DELETE | `/api/v1/tasks/{public_id}/comment-draft` 🔄 | Удаление черновика | Да | `task.manage` | — |

### Subtasks

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/tasks/{public_id}/subtasks` 🔄 | Подзадачи задачи | Да | `task.manage` | — |
| POST | `/api/v1/tasks/{public_id}/subtasks` 🔄 | Создание подзадачи | Да | `task.manage` | — |
| GET | `/api/v1/subtasks/{public_id}` 🔄 | Детали подзадачи | Да | `task.manage` | — |
| PATCH, PUT | `/api/v1/subtasks/{public_id}` 🔄 | Обновление подзадачи | Да | `task.manage` | — |
| DELETE | `/api/v1/subtasks/{public_id}` 🔄 | Удаление подзадачи | Да | `task.manage` | — |

### Checklists

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/tasks/{public_id}/checklists` 🔄 | Чеклисты задачи | Да | `task.manage` | — |
| POST | `/api/v1/tasks/{public_id}/checklists` 🔄 | Создание чеклиста | Да | `task.manage` | — |
| GET | `/api/v1/checklists/{public_id}` 🔄 | Детали чеклиста | Да | `task.manage` | — |
| PATCH, PUT | `/api/v1/checklists/{public_id}` 🔄 | Обновление чеклиста | Да | `task.manage` | — |
| DELETE | `/api/v1/checklists/{public_id}` 🔄 | Удаление чеклиста | Да | `task.manage` | — |
| GET | `/api/v1/checklists/{public_id}/items` 🔄 | Пункты чеклиста | Да | `task.manage` | — |
| POST | `/api/v1/checklists/{public_id}/items` 🔄 | Добавление пункта | Да | `task.manage` | — |
| GET | `/api/v1/checklist-items/{public_id}` 🔄 | Детали пункта | Да | `task.manage` | — |
| PATCH, PUT | `/api/v1/checklist-items/{public_id}` 🔄 | Обновление пункта | Да | `task.manage` | — |
| DELETE | `/api/v1/checklist-items/{public_id}` 🔄 | Удаление пункта | Да | `task.manage` | — |

### Work Cycles

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/cycles` | Список циклов | Да | `task.manage` | — |
| POST | `/api/v1/cycles` | Создание цикла | Да | `project.manage` | — |
| GET | `/api/v1/cycles/{public_id}` | Детали цикла | Да | `task.manage` | — |
| PATCH, PUT | `/api/v1/cycles/{public_id}` | Обновление цикла | Да | `project.manage` | — |
| DELETE | `/api/v1/cycles/{public_id}` | Удаление цикла | Да | `project.manage` | — |
| POST | `/api/v1/cycles/{public_id}/start` | Запуск цикла | Да | `project.manage` | — |
| POST | `/api/v1/cycles/{public_id}/complete` | Завершение цикла | Да | `project.manage` | — |
| POST | `/api/v1/cycles/{public_id}/reopen` | Переоткрытие цикла | Да | `project.manage` | — |
| POST | `/api/v1/cycles/{public_id}/archive` | Архивация цикла | Да | `project.manage` | — |
| GET | `/api/v1/cycles/{public_id}/tasks` | Задачи цикла | Да | `task.manage` | — |
| POST | `/api/v1/cycles/{public_id}/tasks` | Добавление задач в цикл | Да | `project.manage` | — |
| DELETE | `/api/v1/cycles/{public_id}/tasks/{task_public_id}` | Удаление задачи из цикла | Да | `project.manage` | — |
| GET | `/api/v1/cycles/{public_id}/summary` | Сводка по циклу | Да | `task.manage` | — |
| POST | `/api/v1/cycles/{public_id}/transfer-unfinished` | Перенос незавершённых | Да | `project.manage` | — |
| GET | `/api/v1/cycles/velocity` | Метрики скорости цикла | Да | `task.manage` | — |
| GET | `/api/v1/cycles/{public_id}/burndown` | Данные диаграммы сгорания | Да | `task.manage` | — |
| GET | `/api/v1/cycles/{public_id}/capacity` | Анализ доступности команды | Да | `task.manage` | — |
| GET | `/api/v1/cycles/{public_id}/scope` | Метрики изменения объёма | Да | `task.manage` | — |

### Project Modules

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/project-modules` | Список модулей проекта | Да | `project.manage` | — |
| POST | `/api/v1/project-modules` | Создание модуля | Да | `project.manage` | — |
| GET | `/api/v1/project-modules/{public_id}` | Детали модуля | Да | `project.manage` | — |
| PATCH, PUT | `/api/v1/project-modules/{public_id}` | Обновление модуля | Да | `project.manage` | — |
| DELETE | `/api/v1/project-modules/{public_id}` | Удаление модуля | Да | `project.manage` | — |
| POST | `/api/v1/project-modules/{public_id}/archive` | Архивация модуля | Да | `project.manage` | — |
| GET | `/api/v1/project-modules/{public_id}/tasks` | Задачи модуля | Да | `project.manage` | — |
| POST | `/api/v1/project-modules/{public_id}/tasks` | Добавление задач в модуль | Да | `project.manage` | — |
| DELETE | `/api/v1/project-modules/{public_id}/tasks/{task_public_id}` | Удаление задачи из модуля | Да | `project.manage` | — |
| GET | `/api/v1/project-modules/{public_id}/members` | Участники модуля | Да | `project.manage` | — |
| POST | `/api/v1/project-modules/{public_id}/members` | Добавление участника | Да | `project.manage` | — |
| DELETE | `/api/v1/project-modules/{public_id}/members/{user_public_id}` | Удаление участника | Да | `project.manage` | — |
| GET | `/api/v1/project-modules/{public_id}/links` | Ссылки модуля | Да | `project.manage` | — |
| POST | `/api/v1/project-modules/{public_id}/links` | Добавление ссылки | Да | `project.manage` | — |
| PATCH, PUT | `/api/v1/project-module-links/{public_id}` | Обновление ссылки | Да | `project.manage` | — |
| DELETE | `/api/v1/project-module-links/{public_id}` | Удаление ссылки | Да | `project.manage` | — |
| GET | `/api/v1/project-modules/{public_id}/summary` | Сводка по модулю | Да | `project.manage` | — |

### Milestones

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/milestones` 🔄 | Список вех | Да | `project.manage` | Требуется `project_public_id` или `project_public_ids` (через запятую) |
| POST | `/api/v1/milestones` 🔄 | Создание вехи | Да | `project.manage` | Требуется `title`, `project_public_id`. Опционально: `due_at` (YYYY-MM-DD) |
| GET | `/api/v1/milestones/{public_id}` 🔄 | Детали вехи | Да | `project.manage` | — |
| PATCH, PUT | `/api/v1/milestones/{public_id}` 🔄 | Обновление вехи | Да | `project.manage` | — |
| DELETE | `/api/v1/milestones/{public_id}` 🔄 | Удаление вехи | Да | `project.manage` | — |

### Dependencies

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/dependencies` 🔄 | Список зависимостей | Да | `task.manage` | — |
| POST | `/api/v1/dependencies` 🔄 | Создание зависимости | Да | `task.manage` | Типы: FS, SS, FF, SF, BLOCKS |
| DELETE | `/api/v1/dependencies/{public_id}` 🔄 | Удаление зависимости | Да | `task.manage` | — |

### Files

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| POST | `/api/v1/files` | Загрузка файла | Да | `task.manage` | `multipart/form-data`, max 20MB |
| GET | `/api/v1/files/{public_id}` | Метаданные файла | Да | `task.manage` | — |
| GET | `/api/v1/files/{public_id}/download` | Скачивание файла | Да | `task.manage` | Binary response |
| GET | `/api/v1/clients/{public_id}/files` | Файлы клиента | Да | `client.manage`, `counterparty.manage` | Файлы, привязанные к контрагенту/клиенту |
| GET | `/api/v1/projects/{public_id}/files` | Файлы проекта | Да | `project.manage`, `task.manage` | Файлы, привязанные к проекту |
| DELETE | `/api/v1/files/{public_id}` | Удаление файла | Да | `task.manage` | — |
| GET | `/api/v1/visual-editor/image/{year}/{month}/{name}` | Поток изображений визуального редактора | Да | — | Бинарный поток |

### Templates

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/template/tasks` 🔄 | Список шаблонов задач | Да | `task.manage` | — |
| POST | `/api/v1/template/tasks` 🔄 | Создание шаблона задачи | Да | `task.manage` | — |
| GET | `/api/v1/template/tasks/{public_id}` 🔄 | Детали шаблона задачи | Да | `task.manage` | — |
| PATCH, PUT | `/api/v1/template/tasks/{public_id}` 🔄 | Обновление шаблона задачи | Да | `task.manage` | — |
| DELETE | `/api/v1/template/tasks/{public_id}` 🔄 | Удаление шаблона задачи | Да | `task.manage` | — |
| POST | `/api/v1/template/tasks/{public_id}/apply` 🔄 | Применение шаблона задачи | Да | `task.manage` | Создание задачи из шаблона |
| GET | `/api/v1/template/projects` 🔄 | Список шаблонов проектов | Да | `project.manage` | — |
| POST | `/api/v1/template/projects` 🔄 | Создание шаблона проекта | Да | `project.manage` | — |
| GET | `/api/v1/template/projects/{public_id}` 🔄 | Детали шаблона проекта | Да | `project.manage` | — |
| PATCH, PUT | `/api/v1/template/projects/{public_id}` 🔄 | Обновление шаблона проекта | Да | `project.manage` | — |
| DELETE | `/api/v1/template/projects/{public_id}` 🔄 | Удаление шаблона проекта | Да | `project.manage` | — |
| POST | `/api/v1/template/projects/{public_id}/apply` 🔄 | Применение шаблона проекта | Да | `project.manage` | Создание проекта из шаблона |

### Notifications

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/notifications` 🔄 | Список уведомлений | Да | `task.manage` | — |
| POST | `/api/v1/notifications` 🔄 | Создание уведомления | Да | `task.manage` | — |
| GET | `/api/v1/notifications/counters` 🔄 | Счётчик непрочитанных | Да | `task.manage` | — |
| PATCH, PUT | `/api/v1/notifications/{public_id}/read` 🔄 | Отметить как прочитанное | Да | `task.manage` | — |
| PATCH, PUT | `/api/v1/notifications/{public_id}/unread` 🔄 | Отметить как непрочитанное | Да | `task.manage` | — |
| POST | `/api/v1/notifications/mark-all-read` 🔄 | Отметить все прочитанными | Да | `task.manage` | — |
| GET | `/api/v1/notifications/push-subscriptions` 🔄 | Push-подписки | Да | `task.manage` | — |
| POST | `/api/v1/notifications/push-subscriptions` 🔄 | Создание push-подписки | Да | `task.manage` | — |
| DELETE | `/api/v1/notifications/push-subscriptions/{public_id}` 🔄 | Удаление push-подписки | Да | `task.manage` | — |
| POST | `/api/v1/notifications/push-test` 🔄 | Тест push-уведомления | Да | `task.manage` | — |

### Reminders

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/reminders` 🔄 | Список напоминаний | Да | `task.manage` | — |
| POST | `/api/v1/reminders` 🔄 | Создание напоминания | Да | `task.manage` | — |
| GET | `/api/v1/reminders/{public_id}` 🔄 | Детали напоминания | Да | `task.manage` | — |
| PATCH, PUT | `/api/v1/reminders/{public_id}` 🔄 | Обновление напоминания | Да | `task.manage` | — |
| DELETE | `/api/v1/reminders/{public_id}` 🔄 | Удаление напоминания | Да | `task.manage` | — |

### Calendar

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/calendar/events` 🔄 | События календаря | Да | `task.manage` | Параметры: `from`, `to` |
| POST | `/api/v1/calendar/events` 🔄 | Создание события | Да | `task.manage` | — |
| GET | `/api/v1/calendar/events/{public_id}` 🔄 | Детали события | Да | `task.manage` | — |
| PATCH, PUT | `/api/v1/calendar/events/{public_id}` 🔄 | Обновление события | Да | `task.manage` | — |
| DELETE | `/api/v1/calendar/events/{public_id}` 🔄 | Удаление события | Да | `task.manage` | — |
| GET | `/api/v1/calendar/my-day` 🔄 | Мой день | Да | `task.manage` | Агрегация за день |
| GET | `/api/v1/calendar/my-week` 🔄 | Моя неделя | Да | `task.manage` | Агрегация за неделю |
| GET | `/api/v1/calendar/my-month` 🔄 | Мой месяц | Да | `task.manage` | Агрегация за месяц |
| GET | `/api/v1/calendar/business` 🔄 | Бизнес-календари | Да | `settings.manage` | — |
| POST | `/api/v1/calendar/business` 🔄 | Создание бизнес-календаря | Да | `settings.manage` | — |
| GET | `/api/v1/calendar/business/{public_id}` 🔄 | Детали бизнес-календаря | Да | `settings.manage` | — |
| PATCH, PUT | `/api/v1/calendar/business/{public_id}` 🔄 | Обновление бизнес-календаря | Да | `settings.manage` | — |
| DELETE | `/api/v1/calendar/business/{public_id}` 🔄 | Удаление бизнес-календаря | Да | `settings.manage` | — |
| GET | `/api/v1/calendar/holidays` 🔄 | Праздничные дни | Да | `settings.manage` | — |
| POST | `/api/v1/calendar/holidays` 🔄 | Создание праздничного дня | Да | `settings.manage` | — |
| GET | `/api/v1/calendar/holidays/{public_id}` 🔄 | Детали праздничного дня | Да | `settings.manage` | — |
| PATCH, PUT | `/api/v1/calendar/holidays/{public_id}` 🔄 | Обновление праздничного дня | Да | `settings.manage` | — |
| DELETE | `/api/v1/calendar/holidays/{public_id}` 🔄 | Удаление праздничного дня | Да | `settings.manage` | — |
| GET | `/api/v1/calendar/working-hours` 🔄 | Рабочие часы | Да | `settings.manage` | — |
| POST | `/api/v1/calendar/working-hours` 🔄 | Создание рабочих часов | Да | `settings.manage` | — |
| GET | `/api/v1/calendar/working-hours/{public_id}` 🔄 | Детали рабочих часов | Да | `settings.manage` | — |
| PATCH, PUT | `/api/v1/calendar/working-hours/{public_id}` 🔄 | Обновление рабочих часов | Да | `settings.manage` | — |
| DELETE | `/api/v1/calendar/working-hours/{public_id}` 🔄 | Удаление рабочих часов | Да | `settings.manage` | — |

### Page Data (Frontend API)

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/pages/my-day` | Данные "Мой день" | Да | `task.manage` | Данные для SPA-страницы |
| GET | `/api/v1/pages/kanban` | Данные канбана | Да | `task.manage` | Данные для SPA-страницы |
| GET | `/api/v1/pages/my-week` | Данные "Моя неделя" | Да | `task.manage` | Данные для SPA-страницы |

### Длительные запуски агента

Самостоятельные (self-scoped) длительные многошаговые запуски, исполняемые ограниченными cron-воркерами. Аргументы и результаты шагов шифруются в хранилище; инструменты шагов исполняются от имени создателя с повторной проверкой аккаунта/ролей/рабочего пространства. `cancel` и `retry` требуют `row_version` / `If-Match` (422 валидация, 409 конфликт с `meta.current_row_version`).

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/agent-runs` | Список своих запусков | Да | self | Фильтр `status`, пагинация `limit`/`page`; root видит все workspace |
| POST | `/api/v1/agent-runs` | Поставить запуск в очередь | Да | self | `title`, `steps` (1–20: `title`, `tool`, `arguments`, `max_attempts` 1–10, `retry_delay_seconds` 0–3600, `requires_approval`), `approval_reviewers` (другие пользователи workspace); разрушительные/outbound шаги требуют approvals |
| GET | `/api/v1/agent-runs/{public_id}` | Детали запуска | Да | self | Метаданные запуска/шагов и расшифрованный результат владельцу (без сырых аргументов) |
| POST | `/api/v1/agent-runs/{public_id}/cancel` | Отменить запуск | Да | self | `row_version` / `If-Match`; отменяет открытые шаги немедленно |
| POST | `/api/v1/agent-runs/{public_id}/retry` | Повторить failed/cancelled | Да | self | `row_version` / `If-Match`; завершённые шаги сохраняются, остальные перезапускаются |
| POST | `/api/v1/agent-runs/{public_id}/tick` | Ограниченный немедленный тик запуска | Да | self | Синхронно выполняет готовые шаги в пределах `max_seconds` (1–10, по умолчанию 5); возвращает `tick_status` (`completed`/`failed`/`cancelled`/`waiting_approval`/`already_terminal`/`expired`/`busy`) |

Если у запуска или шага появился код `AGENT_RUN_OUTCOME_UNKNOWN`, повтор заблокирован. Сначала проверьте результат в целевой системе. Создайте новый запуск только для невыполненных действий. Отмена не отзывает уже отправленный запрос.

### Опыт агентов

Self-scoped API структурированных эпизодов опыта (изолированы активным workspace и владельцем; внешние пользователи клиентского портала отклоняются). `PATCH`/`PUT` и `feedback` требуют `row_version` или `expected_row_version` / `If-Match`; при устаревшей версии возвращается `409 EXPERIENCE_VERSION_CONFLICT` с `meta.current_row_version`. Запись возвращает `possible_duplicates` (нормализованное сходство токенов и совпадение `transfer_key`), `duplicates` показывает пары кандидатов, а `merge` заменяет дубликат (требуется `row_version`/`If-Match` дубликата), после чего тот скрывается из list/search, пока не передан `include_superseded=true`. Ответы содержат `lifecycle` (`age_days`, `decay_factor`, `quality_score`, `stale`), а `overview.quality` — количество активных/заменённых/устаревших/качественных, среднюю оценку, покрытие обратной связью и число пар дубликатов.

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/agent-experience/overview` | Сводка опыта | Да | self | Всего эпизодов, распределение по `outcome`, агрегаты применимости, использованные `context_type` и метрики качества `quality` |
| GET | `/api/v1/agent-experience/duplicates` | Кандидаты в дубликаты | Да | self | Необязательный `threshold` (0.1–0.99, по умолчанию 0.65); пары по активным эпизодам владельца |
| GET | `/api/v1/agent-experience` | Список/поиск | Да | self | Фильтры `query`, `search_mode=semantic` (`semantic=true` для локального смыслового ранжирования RU/EN с `search_signals`), `transfer_key`, `context_type`, `outcome`, `tag`, `project_public_id`, `task_public_id`, `limit`, `page` |
| POST | `/api/v1/agent-experience` | Записать эпизод | Да | self | Поля `context_type`, `transfer_key`, `outcome`, `confidence`, `situation`, `action_taken`, `expected_result`, `actual_result`, `lesson`, `tags`, `project_public_id`, `task_public_id`, `metadata`; связи с проектом/задачей проверяются по правам и object-level доступу |
| GET | `/api/v1/agent-experience/{public_id}` | Эпизод | Да | self | Только свой эпизод в активном workspace |
| PATCH, PUT | `/api/v1/agent-experience/{public_id}` | Обновить эпизод | Да | self | `row_version` (или `If-Match`), optimistic locking |
| POST | `/api/v1/agent-experience/{public_id}/feedback` | Оценка применимости | Да | self | `row_version`, `applied` (`true`/`false`), необязательный `note`; обновляет счётчики `applicability` |
| POST | `/api/v1/agent-experience/{public_id}/merge` | Объединить дубликат | Да | self | Канонический `{public_id}`; `duplicate_public_id`, `row_version`/`If-Match` дубликата, необязательный `note`; помечает дубликат заменённым |
| DELETE | `/api/v1/agent-experience/{public_id}` | Удалить эпизод | Да | self | Без возможности восстановления |

### Уроки проектов (командные уроки с модерацией)

Уроки проекта хранятся в таблице `project_lessons` и изолированы рабочим пространством и проектом (объектный доступ проверяется через `ProjectService::get`, внешние пользователи клиентского портала отклоняются). Участник проекта с доступом к проекту может предложить урок (`pending`); модератор проекта (создатель, руководитель проекта, руководитель команды проекта или пользователь с общесистемным `project.manage`) одобряет или отклоняет его. Одобренные уроки видны всем, у кого есть доступ к проекту; предложения `pending`/`rejected` видны только автору и модераторам. Редактирование отклонённого урока автором возвращает его на модерацию; одобренные уроки может изменять только модератор. `PATCH`/`PUT`, `approve` и `reject` требуют `row_version` (при расхождении — `409 LESSON_VERSION_CONFLICT` с `meta.current_row_version`), `reject` требует комментарий (`note`). Необязательное поле `source_experience_public_id` (`exp_...`) связывает урок с личным эпизодом опыта автора в том же рабочем пространстве: владение эпизодом проверяется сервером, менять или очищать связь может только автор урока (модератор — нет). Необязательное поле `task_public_id` (`tsk_...`) связывает урок с доступной задачей того же проекта (проверяется через `TaskService`). Предложение возвращает `possible_duplicates`; модератор может получить `duplicates`, `metrics` (статусы, доля одобрений, устаревшие одобренные, покрытие связями с задачей/опытом, пары дубликатов) и выполнить `merge` (канонический `{public_id}`, `duplicate_public_id`, `row_version`/`If-Match` дубликата). Заменённые уроки скрыты из списков; ответы содержат `lifecycle` с decay/freshness и `superseded_by_public_id`.

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/projects/{project_public_id}/lessons` | Список уроков проекта | Да | `project.manage` / `project.view` | Фильтры: `status` (`approved` по умолчанию, `pending`, `rejected`, `all`), `query`, `tag`, `transfer_key`, `limit`, `page`; немодераторы видят только одобренные уроки и собственные предложения |
| POST | `/api/v1/projects/{project_public_id}/lessons` | Предложить урок | Да | `project.manage` / `project.view` | Поля: `title` (≤200), `situation` (≤4000), `lesson` (≤4000), `tags` (≤20), `transfer_key` (≤160), необязательный `source_experience_public_id` (свой эпизод опыта), необязательный `task_public_id` (доступная задача того же проекта); создаётся в статусе `pending`, возвращает `possible_duplicates` |
| GET | `/api/v1/projects/{project_public_id}/lessons/duplicates` | Кандидаты в дубликаты уроков | Да | `project.manage` / `project.view` | Необязательный `threshold`; пары по видимым актору урокам |
| GET | `/api/v1/projects/{project_public_id}/lessons/metrics` | Метрики качества уроков | Да | `project.manage` / `project.view` | Активные/заменённые, статусы, доля одобрений, устаревшие одобренные, покрытие связями, пары дубликатов |
| GET | `/api/v1/project-lessons/{public_id}` | Детали урока | Да | `project.manage` / `project.view` | Только доступный проект; `pending`/`rejected` — только автору и модераторам |
| PATCH, PUT | `/api/v1/project-lessons/{public_id}` | Обновить урок | Да | `project.manage` / `project.view` | Автор: только `pending`/`rejected` (правка `rejected` возвращает `pending`); модератор: любой статус; обязательный `row_version` / `If-Match` |
| POST | `/api/v1/project-lessons/{public_id}/approve` | Одобрить урок | Да | `project.manage` | Только модератор проекта; `row_version`, необязательный `note`; переход `pending` → `approved` |
| POST | `/api/v1/project-lessons/{public_id}/reject` | Отклонить урок | Да | `project.manage` | Только модератор проекта; `row_version` и обязательный `note`; переход `pending` → `rejected` |
| POST | `/api/v1/project-lessons/{public_id}/merge` | Объединить дубликат урока | Да | `project.manage` | Только модератор проекта; канонический `{public_id}`, `duplicate_public_id`, `row_version`/`If-Match` дубликата; помечает дубликат заменённым |
| DELETE | `/api/v1/project-lessons/{public_id}` | Удалить урок | Да | `project.manage` / `project.view` | Автор может отозвать только свой `pending`/`rejected`; одобренные уроки удаляет только модератор (мягкое удаление) |

### Пользовательские MCP-плейбуки


Управление пользовательскими playbook-промптами рабочего пространства (право `settings.manage`). Встроенные имена (`experience_transfer`, `bug_fix`, `spec_change`, `swarm_plan`, `review_gate`) зарезервированы; `name` после создания не изменяется; `PATCH`/`PUT` требует `row_version` / `expected_row_version` / `If-Match` (для API-key обязательно, при расхождении — `409 PLAYBOOK_VERSION_CONFLICT` с `meta.current_row_version`). Каждое создание/обновление сохраняет неизменяемую версию; история поддерживает список версий, чтение версии, построчный diff между двумя версиями и восстановление как новой ревизии (требуется актуальный `row_version`/`If-Match`).

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/admin/agent-playbooks` | Список плейбуков | Да | `settings.manage` | Все пользовательские плейбуки активного workspace, включая отключённые |
| POST | `/api/v1/admin/agent-playbooks` | Создать плейбук | Да | `settings.manage` | Поля `name` (`[a-z0-9][a-z0-9_-]{2,63}`), `title`, `description`, `body_markdown`, `is_enabled` |
| GET | `/api/v1/admin/agent-playbooks/{public_id}` | Плейбук | Да | `settings.manage` | Только своего workspace |
| PATCH, PUT | `/api/v1/admin/agent-playbooks/{public_id}` | Обновить плейбук | Да | `settings.manage` | `title`, `description`, `body_markdown`, `is_enabled`; обязательный `row_version` / `If-Match` |
| DELETE | `/api/v1/admin/agent-playbooks/{public_id}` | Удалить плейбук | Да | `settings.manage` | Плейбук исчезает из `prompts/list` и `prompts/get` |
| GET | `/api/v1/admin/agent-playbooks/{public_id}/versions` | История версий | Да | `settings.manage` | Неизменяемые снимки с `change_note` и `current_row_version` |
| GET | `/api/v1/admin/agent-playbooks/{public_id}/versions/{version}` | Снимок версии | Да | `settings.manage` | Полный снимок указанной версии |
| GET | `/api/v1/admin/agent-playbooks/{public_id}/diff` | Diff версий | Да | `settings.manage` | Query `from` и `to` (по умолчанию последняя пара); флаги изменений по полям и построчные операции diff |
| POST | `/api/v1/admin/agent-playbooks/{public_id}/restore` | Восстановить версию | Да | `settings.manage` | Тело `version`, актуальный `row_version`/`If-Match`, необязательный `change_note`; создаёт новую ревизию |

### Worklogs



| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/worklogs` 🔄 | Список записей времени | Да | `task.manage \| worklog.view` | — |
| POST | `/api/v1/worklogs` 🔄 | Создание записи времени | Да | `task.manage \| worklog.manage` | Требуется `task_public_id`, `minutes_spent` (int, минуты), `logged_at` (YYYY-MM-DD), `activity_code` (строка) |
| GET | `/api/v1/worklogs/summary` | Сводка по времени | Да | `task.manage` | — |
| GET | `/api/v1/worklogs/earnings` | Доходы по времени | Да | `task.manage` | — |
| GET | `/api/v1/worklogs/matrix` | Матрица времени | Да | `task.manage` | — |
| GET | `/api/v1/worklogs/detail` | Детали по времени | Да | `task.manage` | Требуется `project_public_id` |
| GET | `/api/v1/worklogs/{public_id}` 🔄 | Детали записи | Да | `task.manage` | — |
| PATCH, PUT | `/api/v1/worklogs/{public_id}` 🔄 | Обновление записи | Да | `task.manage` | Обновляемые поля: `minutes_spent`, `description`, `logged_at` |
| DELETE | `/api/v1/worklogs/{public_id}` 🔄 | Удаление записи | Да | `task.manage` | — |
| GET | `/api/v1/worklogs/task/{public_id}` | Время по задаче | Да | `task.manage` | — |

### Финансы: ставки и вознаграждения

Прайс-листы (`rate_cards`) задают три вида ставок — себестоимость (`cost`), продажу (`bill`) и вознаграждение исполнителя (`payout`) — и привязываются к контрагентам и проектам. Ставка снапшотится в запись времени при её создании; изменение прайса историю не переписывает, пересчёт (`recalculate`) — явная административная операция, а закрытые периоды (`lock`) не пересчитываются.

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/rate-cards` | Список прайсов | Да | `finance.ratecard.manage` | — |
| POST | `/api/v1/rate-cards` | Создать прайс | Да | `finance.ratecard.manage` | — |
| GET | `/api/v1/rate-cards/{public_id}` | Прайс | Да | `finance.ratecard.manage` | — |
| PATCH, PUT | `/api/v1/rate-cards/{public_id}` | Изменить прайс | Да | `finance.ratecard.manage` | — |
| DELETE | `/api/v1/rate-cards/{public_id}` | Архив прайса | Да | `finance.ratecard.manage` | Прайс с привязками удалить нельзя — только архив |
| GET | `/api/v1/rate-cards/{public_id}/lines` | Строки прайса | Да | `finance.ratecard.manage` | — |
| POST | `/api/v1/rate-cards/{public_id}/lines` | Создать строку | Да | `finance.ratecard.manage` | — |
| PATCH, PUT | `/api/v1/rate-card-lines/{public_id}` | Изменить строку | Да | `finance.ratecard.manage` | — |
| DELETE | `/api/v1/rate-card-lines/{public_id}` | Удалить строку | Да | `finance.ratecard.manage` | — |
| GET | `/api/v1/rate-card-assignments` | Привязки прайсов | Да | `finance.ratecard.manage` | — |
| POST | `/api/v1/rate-card-assignments` | Создать привязку | Да | `finance.ratecard.manage` | — |
| DELETE | `/api/v1/rate-card-assignments/{public_id}` | Удалить привязку | Да | `finance.ratecard.manage` | — |
| GET | `/api/v1/rates/preview` | Диагностика ставки | Да | `task.manage` | Требуется задача или проект+контрагент; контроллер 403 без финансового права просмотра |
| POST | `/api/v1/rates/recalculate` | Пересчёт ставок | Да | `finance.rate.manage` | `date_from`, `date_to`, `dry_run` (по умолчанию `true`) |
| POST | `/api/v1/rates/lock` | Закрыть период | Да | `finance.rate.manage` | — |
| POST | `/api/v1/rates/unlock` | Открыть период | Да | `finance.rate.manage` | — |
| GET | `/api/v1/rates/locks` | Закрытые периоды | Да | `finance.rate.manage` | — |
| GET | `/api/v1/me/earnings` | «Мой заработок» | Да | `task.manage` | Self-scoped; доступен внешним исполнителям (`external_executor_ok`) |
| GET | `/api/v1/me/earnings/available` | Есть ли что показать | Да | `task.manage` | `{available: bool}` |

**Настройки (scope `system`, право `settings.manage`):** `finance.default_currency` (валюта организации), `finance.cost_from_payout_markup_percent` (вывод себестоимости из вознаграждения, `null` — выкл), `finance.auto_close.mode` (`off`/`weekly`/`monthly`), `finance.auto_close.lag_days` (задержка автозакрытия).

**Права:** `finance.rate.view_own_payout` (своё вознаграждение; по умолчанию у роли `external_guest`), `finance.rate.view_own_cost`, `finance.rate.view_cost`, `finance.rate.view_bill`, `finance.rate.manage`, `finance.ratecard.manage`. Рекомендуемые наборы: руководитель команды — `view_cost`; коммерческий — `view_bill` + `ratecard.manage`; финансовый администратор — все `finance.*`.

### Dashboard & Analytics

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/dashboard/summary` 🔄 | Сводка дашборда | Да | `task.manage` | Задачи, просроченные, без исполнителя |
| GET | `/api/v1/analytics/summary` 🔄 | Сводка аналитики | Да | `task.manage` | — |
| GET | `/api/v1/analytics/projects` 🔄 | Аналитика по проектам | Да | `task.manage` | — |
| GET | `/api/v1/analytics/users` 🔄 | Аналитика по пользователям | Да | `task.manage` | — |
| GET | `/api/v1/dashboard/widgets` | Виджеты дашборда | Да | — | Текущие виджеты пользователя |
| GET | `/api/v1/dashboard/insights` | Метрики виджетов дашборда | Да | `task.manage` | `widget` = `my_workload_efficiency` \| `tasks_actual_time` \| `my_kpi_scorecard` \| `assignee_department_load` \| `tasks_completion_velocity` \| `workload_efficiency_management` \| `streams_load_efficiency` \| `stream_detail_load_efficiency`, `period` = 7 \| 30 \| 90, `project_public_id` для детализации потока |
| PUT | `/api/v1/dashboard/widgets` | Сохранение виджетов | Да | — | Обновление виджетов текущего пользователя |

### Search

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/search/global` 🔄 | Глобальный поиск | Да | `task.manage` | По всем сущностям |
| GET | `/api/v1/search/suggestions` | Подсказки поиска | Да | `task.manage` | — |
| GET | `/api/v1/search/tasks` 🔄 | Поиск задач | Да | `task.manage` | — |
| GET | `/api/v1/search/projects` 🔄 | Поиск проектов | Да | `task.manage` | — |
| GET | `/api/v1/search/clients` 🔄 | Поиск клиентов | Да | `task.manage` | — |
| GET | `/api/v1/search/counterparties` | Поиск контрагентов | Да | `task.manage` | — |
| GET | `/api/v1/search/task` 🔄 | Поиск задач (алиас) | Да | `task.manage` | — |
| GET | `/api/v1/search/project` 🔄 | Поиск проектов (алиас) | Да | `task.manage` | — |
| GET | `/api/v1/search/client` 🔄 | Поиск клиентов (алиас) | Да | `task.manage` | — |

### Mentions & Reactions

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/mentions` 🔄 | Список упоминаний | Да | `task.manage` | — |
| POST | `/api/v1/mentions` 🔄 | Создание упоминания | Да | `task.manage` | — |
| DELETE | `/api/v1/mentions/{public_id}` 🔄 | Удаление упоминания | Да | `task.manage` | — |
| GET | `/api/v1/reactions` 🔄 | Список реакций | Да | `task.manage` | — |
| POST | `/api/v1/reactions` 🔄 | Добавление реакции | Да | `task.manage` | — |
| DELETE | `/api/v1/reactions/{public_id}` 🔄 | Удаление реакции | Да | `task.manage` | — |

### Subscriptions & Favorites

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/subscriptions` 🔄 | Список подписок | Да | `task.manage` | — |
| POST | `/api/v1/subscriptions` 🔄 | Создание подписки | Да | `task.manage` | — |
| DELETE | `/api/v1/subscriptions/{public_id}` 🔄 | Удаление подписки | Да | `task.manage` | — |
| GET | `/api/v1/favorites` 🔄 | Список избранного | Да | `task.manage` | — |
| POST | `/api/v1/favorites` 🔄 | Добавление в избранное | Да | `task.manage` | — |
| DELETE | `/api/v1/favorites/{public_id}` 🔄 | Удаление из избранного | Да | `task.manage` | — |

### Saved Views

Сохранённые представления поддерживают строгую оптимистичную блокировку: списки и детали отдают `row_version`; `PATCH`/`PUT /api/v1/views/{public_id}` принимает `row_version` / `expected_row_version` / `If-Match` (для API-key запросов предусловие обязательно), устаревшая версия возвращает `409 ROW_VERSION_CONFLICT` с `meta.current_row_version`, а архивация и любое успешное обновление атомарно увеличивают `row_version`.

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/views` 🔄 | Список представлений | Да | `task.manage` | — |
| POST | `/api/v1/views` 🔄 | Создание представления | Да | `task.manage` | — |
| GET | `/api/v1/views/{public_id}` | Детали представления | Да | `task.manage` | — |
| PATCH, PUT | `/api/v1/views/{public_id}` 🔄 | Обновление представления | Да | `task.manage` | Optimistic locking (`row_version`/`If-Match`; API-key требует предусловие; `409 ROW_VERSION_CONFLICT` с `meta.current_row_version`) |
| DELETE | `/api/v1/views/{public_id}` 🔄 | Удаление представления | Да | `task.manage` | — |
| POST | `/api/v1/views/{public_id}/archive` | Архивация представления | Да | `task.manage` | — |
| POST | `/api/v1/views/{public_id}/duplicate` | Дублирование представления | Да | `task.manage` | — |
| POST | `/api/v1/views/{public_id}/pin` | Закрепление представления | Да | `task.manage` | — |
| POST | `/api/v1/views/{public_id}/touch-last-used` | Обновление last_used_at | Да | `task.manage` | — |
| GET | `/api/v1/views/{public_id}/task-filters` | Фильтры задач представления | Да | `task.manage` | — |

### Activity & Audit

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/activity/feed` 🔄 | Лента активности | Да | `logs.view` | — |
| GET | `/api/v1/history/entity/{entity_type}/{public_id}` 🔄 | История сущности | Да | `logs.view` | — |
| GET | `/api/v1/history/entity` 🔄 | История сущности (алиас) | Да | `logs.view` | — |
| GET | `/api/v1/audit/list` 🔄 | Список аудита | Да | `logs.view` | — |
| GET | `/api/v1/audit/user/{public_id}` 🔄 | Аудит по пользователю | Да | `logs.view` | — |
| GET | `/api/v1/audit/entity/{entity_type}/{public_id}` 🔄 | Аудит по сущности | Да | `logs.view` | — |

### Logs

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/logs/request` | Request-логи | Да | `logs.view` | — |
| GET | `/api/v1/logs/security` | Security-логи | Да | `logs.view` | — |
| GET | `/api/v1/logs/audit` | Audit-логи | Да | `logs.view` | — |
| GET | `/api/v1/logs/frontend-errors/chart` | График ошибок фронтенда | Да | `logs.view` | Агрегация ошибок фронтенда |
| GET | `/api/v1/logs/all-errors` | Все ошибки системы | Да | `logs.view` | — |
| GET | `/api/v1/logs/module-errors` | Ошибки модулей | Да | `logs.view` | — |
| GET | `/api/v1/logs/server-errors` | Ошибки веб-сервера | Да | `logs.view` | — |

### Settings & Feature Flags

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/settings` 🔄 | Список настроек | Да | `settings.manage \| settings.view` | — |
| GET | `/api/v1/settings/{name}` 🔄 | Значение настройки | Да | `settings.manage` | — |
| POST, PUT, PATCH | `/api/v1/settings/{name}` 🔄 | Установка настройки | Да | `settings.manage` | — |
| POST | `/api/v1/settings/branding/logo` | Загрузка логотипа брендинга (поле multipart `file`) | Да | `settings.manage` | Записывает `branding.logo`; растровый ≤2 MiB; заменяет предыдущий логотип |
| DELETE | `/api/v1/settings/branding/logo` | Удаление логотипа брендинга | Да | `settings.manage` | Очищает `branding.logo` и удаляет сохранённый файл |
| GET | `/api/v1/retention/metadata` 🔄 | Метаданные retention | Да | `settings.manage` | — |
| POST, PUT, PATCH | `/api/v1/retention/metadata` 🔄 | Установка retention | Да | `settings.manage` | — |
| GET | `/api/v1/feature-flags` 🔄 | Список feature flags | Да | `feature_flag.manage` | — |
| PATCH, PUT | `/api/v1/feature-flags/{public_id}` 🔄 | Обновление feature flag | Да | `feature_flag.manage` | — |
| GET | `/api/v1/settings/public` | Публичные настройки приложения | Да | `task.manage` | Доступно для внешних исполнителей |

### Custom Fields

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/custom-fields` 🔄 | Список полей | Да | `settings.manage` | — |
| POST | `/api/v1/custom-fields` 🔄 | Создание поля | Да | `settings.manage` | — |
| GET | `/api/v1/custom-fields/{public_id}` 🔄 | Детали поля | Да | `settings.manage` | — |
| PATCH, PUT | `/api/v1/custom-fields/{public_id}` 🔄 | Обновление поля | Да | `settings.manage` | — |
| DELETE | `/api/v1/custom-fields/{public_id}` 🔄 | Удаление поля | Да | `settings.manage` | — |
| GET | `/api/v1/custom-fields/values` 🔄 | Значения полей | Да | `task.manage \| task.view \| project.manage \| project.view \| client.manage \| company.manage \| contact.manage \| user.view \| user.manage \| settings.manage` | Требуется доступ к сущности |
| POST, PUT, PATCH | `/api/v1/custom-fields/values` 🔄 | Установка значений | Да | `task.manage \| project.manage \| client.manage \| company.manage \| contact.manage \| user.manage \| settings.manage` | Требуется доступ к сущности |

### Workflow Rules

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/workflow/rules` 🔄 | Список правил | Да | `settings.manage` | — |
| POST | `/api/v1/workflow/rules` 🔄 | Создание правила | Да | `settings.manage` | — |
| GET | `/api/v1/workflow/rules/{public_id}` 🔄 | Детали правила | Да | `settings.manage` | — |
| PATCH, PUT | `/api/v1/workflow/rules/{public_id}` 🔄 | Обновление правила | Да | `settings.manage` | — |
| DELETE | `/api/v1/workflow/rules/{public_id}` 🔄 | Удаление правила | Да | `settings.manage` | — |
| POST | `/api/v1/workflow/rules/{public_id}/run-test` 🔄 | Тестовый запуск правила | Да | `settings.manage` | — |
| GET | `/api/v1/workflow/runs` 🔄 | История запусков | Да | `settings.manage` | — |
| GET | `/api/v1/workflow/rule/logs` | Журнал выполнения правил автоматизации | Да | `settings.manage` | — |

### SLA

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/sla/policies` 🔄 | Список политик SLA | Да | `settings.manage` | — |
| POST | `/api/v1/sla/policies` 🔄 | Создание политики SLA | Да | `settings.manage` | — |
| GET | `/api/v1/sla/policies/{public_id}` 🔄 | Детали политики SLA | Да | `settings.manage` | — |
| PATCH, PUT | `/api/v1/sla/policies/{public_id}` 🔄 | Обновление политики SLA | Да | `settings.manage` | — |
| DELETE | `/api/v1/sla/policies/{public_id}` 🔄 | Удаление политики SLA | Да | `settings.manage` | — |
| GET | `/api/v1/sla/report` 🔄 | Отчёт SLA | Да | `settings.manage` | — |
| POST | `/api/v1/sla/assign/{public_id}` 🔄 | Назначение SLA на задачу | Да | `settings.manage` | — |

### Approvals

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/approvals` 🔄 | Список согласований | Да | `approval.manage` | — |
| POST | `/api/v1/approvals` 🔄 | Создание согласования | Да | `approval.manage` | — |
| GET | `/api/v1/approvals/{public_id}` 🔄 | Детали согласования | Да | `approval.manage` | — |
| POST | `/api/v1/approvals/{public_id}/approve` 🔄 | Согласование | Да | `approval.manage` | — |
| POST | `/api/v1/approvals/{public_id}/reject` 🔄 | Отклонение согласования | Да | `approval.manage` | — |
| POST | `/api/v1/approval/approve/{public_id}` | Согласовать (алиас) | Да | `approval.manage` | — |
| POST | `/api/v1/approval/reject/{public_id}` | Отклонить (алиас) | Да | `approval.manage` | — |
| POST | `/api/v1/approval/request` | Подать заявку на согласование | Да | `approval.manage` | — |

### Webhooks

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/webhooks` 🔄 | Список вебхуков | Да | `webhook.manage` | — |
| POST | `/api/v1/webhooks` 🔄 | Создание вебхука | Да | `webhook.manage` | Требуется `endpoint` (URL, max 2048), `events` (массив строк) |
| GET | `/api/v1/webhooks/{public_id}` | Детали вебхука | Да | `webhook.manage` | — |
| PATCH, PUT | `/api/v1/webhooks/{public_id}` 🔄 | Обновление вебхука | Да | `webhook.manage` | — |
| DELETE | `/api/v1/webhooks/{public_id}` 🔄 | Удаление вебхука | Да | `webhook.manage` | — |
| GET | `/api/v1/webhooks/deliveries` 🔄 | Все доставки | Да | `webhook.manage` | — |
| GET | `/api/v1/webhooks/{public_id}/deliveries` 🔄 | Доставки вебхука | Да | `webhook.manage` | — |
| POST | `/api/v1/webhooks/{public_id}/test` 🔄 | Тест вебхука | Да | `webhook.manage` | — |

#### Универсальный E-Commerce шлюз и протокол вебхуков (канонический контракт v1.0)

TropaTT реализует унифицированный протокол вебхуков для исходящих событий CRM и внешних коннекторов CMS (OpenCart 1.5–4.x, 1C-Битрикс, WooCommerce, InSales, CS-Cart, PrestaShop, Shop-Script, Moguta, Tilda, Shopify, Magento 2):

- **Проверка подписи входящих коннекторов**:
  - Все входящие вебхуки должны содержать заголовок `X-Hub-Signature-256: sha256=<hex_hmac>`, рассчитанный на основе общего секретного ключа магазина.
  - Защита от атак повторного воспроизведения (replay protection): обязательная проверка заголовка `X-Idempotency-Key` (UUIDv4) и допустимое окно времени отправки не более $\pm 300$ секунд от серверного времени.
- **Архитектура исходящей доставки**:
  - Исходящие события отправляются асинхронно через диспетчер очередей с экспоненциальными повторами (1м, 5м, 15м, 1ч).
  - Заголовки доставки:
    - `X-Webhook-Event`: код отправленного события (например `order.created`, `task.status_changed`).
    - `X-Webhook-Timestamp`: временная метка ISO 8601 UTC.
    - `X-Webhook-Signature`: `sha256=<hex_hmac>` по телу запроса с секретом подписки.
  - Защита от SSRF: адреса, разрешающиеся в loopback (`127.0.0.0/8`), приватные сети RFC 1918 (`10.0.0.0/8`, `172.16.0.0/12`, `192.168.0.0/16`), IPv6 link-local или облачные metadata-сервисы, блокируются на уровне egress-валидатора.
  - Очистка конфиденциальных данных: пароли, токены доступа, API-ключи, хеши и внутренние финансовые ставки (`cost_rate`, `bill_rate`, `cost_amount`, `bill_amount`) вырезаются перед сериализацией.
- **Канонические коды событий**:
  - E-Commerce: `order.created`, `order.updated`, `customer.sync`, `inventory.sync`, `product.sync`.
  - Ядро CRM: `task.created`, `task.updated`, `task.deleted`, `task.status_changed`, `project.created`, `project.updated`, `project.deleted`, `user.created`, `user.updated`, `user.deleted`, `cycle.*`, `client.*`, `counterparty.*`, `contact.*`, `company.*`, `organization.*`, `file.uploaded`.

### Import & Export

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/import/jobs` | Список задач импорта | Да | `import.manage` | — |
| POST | `/api/v1/import/jobs` | Создание задачи импорта | Да | `import.manage` | `multipart/form-data` |
| GET | `/api/v1/import/jobs/{public_id}` | Статус задачи импорта | Да | `import.manage` | — |
| POST | `/api/v1/import/jobs/{public_id}/cancel` | Отмена импорта | Да | `import.manage` | — |
| POST | `/api/v1/import/jobs/{public_id}/retry` | Повтор импорта | Да | `import.manage` | — |
| GET | `/api/v1/export/jobs` | Список задач экспорта | Да | `export.manage` | — |
| POST | `/api/v1/export/jobs` | Создание задачи экспорта | Да | `export.manage` | — |
| GET | `/api/v1/export/jobs/{public_id}` | Статус задачи экспорта | Да | `export.manage` | — |
| GET | `/api/v1/export/jobs/{public_id}/download` | Скачивание экспорта | Да | `export.manage` | Binary |
| POST | `/api/v1/export/jobs/{public_id}/cancel` | Отмена экспорта | Да | `export.manage` | — |
| POST | `/api/v1/export/jobs/{public_id}/retry` | Повтор экспорта | Да | `export.manage` | — |
| GET | `/api/v1/export/download/{public_id}` | Скачать файл экспорта | Да | `export.manage` | — |
| GET | `/api/v1/export/status` | Статус заданий экспорта | Да | `export.manage` | — |
| GET | `/api/v1/export/status/{public_id}` | Детальный статус экспорта | Да | `export.manage` | — |
| GET | `/api/v1/import/status` | Статус заданий импорта | Да | `import.manage` | — |
| GET | `/api/v1/import/status/{public_id}` | Детальный статус импорта | Да | `import.manage` | — |

### Recycle Bin

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/recycle-bin` 🔄 | Список корзины | Да | `recycle_bin.manage` | — |
| POST | `/api/v1/recycle-bin/{public_id}/restore` 🔄 | Восстановление | Да | `recycle_bin.manage` | — |
| DELETE, POST | `/api/v1/recycle-bin/{public_id}/purge` 🔄 | Очистка (перманентное удаление) | Да | `recycle_bin.manage` | — |

### Recurring Tasks

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/recurring` 🔄 | Список правил повторения | Да | `task.manage` | Фильтры: `project_public_id`, `is_active` |
| POST | `/api/v1/recurring` 🔄 | Создание правила | Да | `task.manage` | — |
| GET | `/api/v1/recurring/{public_id}` 🔄 | Детали правила | Да | `task.manage` | — |
| PATCH, PUT | `/api/v1/recurring/{public_id}` 🔄 | Обновление правила | Да | `task.manage` | Optimistic locking (`row_version`); API-key требует предусловие |
| DELETE | `/api/v1/recurring/{public_id}` 🔄 | Удаление правила | Да | `task.manage` | — |
| POST | `/api/v1/recurring/{public_id}/pause` 🔄 | Приостановка правила | Да | `task.manage` | Optimistic locking (`row_version`/`If-Match`) |
| POST | `/api/v1/recurring/{public_id}/resume` 🔄 | Возобновление правила | Да | `task.manage` | Optimistic locking (`row_version`/`If-Match`) |

### Estimate Sets

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/estimate-sets` | Список наборов оценок | Да | `project.manage` | — |
| POST | `/api/v1/estimate-sets` | Создание набора | Да | `project.manage` | — |
| GET | `/api/v1/estimate-sets/{public_id}` | Детали набора | Да | `project.manage` | — |
| PATCH, PUT | `/api/v1/estimate-sets/{public_id}` | Обновление набора | Да | `project.manage` | — |
| POST | `/api/v1/estimate-sets/{public_id}/archive` | Архивация набора | Да | `project.manage` | — |
| DELETE | `/api/v1/estimate-sets/{public_id}` | Удаление набора | Да | `project.manage` | — |
| GET | `/api/v1/estimate-sets/{public_id}/options` | Опции набора | Да | `project.manage` | — |
| POST | `/api/v1/estimate-sets/{public_id}/options` | Создание опции | Да | `project.manage` | — |
| PATCH, PUT | `/api/v1/estimate-options/{public_id}` | Обновление опции | Да | `project.manage` | — |
| POST | `/api/v1/estimate-options/{public_id}/archive` | Архивация опции | Да | `project.manage` | — |
| DELETE | `/api/v1/estimate-options/{public_id}` | Удаление опции | Да | `project.manage` | — |
| GET | `/api/v1/tasks/{public_id}/estimates` | Оценки задачи | Да | `task.manage` | — |
| POST | `/api/v1/tasks/{public_id}/estimates` | Назначение оценки | Да | `task.manage` | — |
| DELETE | `/api/v1/tasks/{public_id}/estimates/{set_public_id}` | Удаление оценки | Да | `task.manage` | — |
| GET | `/api/v1/projects/{public_id}/estimate-summary` | Сводка оценок проекта | Да | `project.manage` | — |
| GET | `/api/v1/cycles/{public_id}/estimate-summary` | Сводка оценок цикла | Да | `task.manage` | — |
| GET | `/api/v1/project-modules/{public_id}/estimate-summary` | Сводка оценок модуля | Да | `project.manage` | — |

### Sticky Notes

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/sticky-notes` | Список стикеров | Да | `task.manage` | — |
| POST | `/api/v1/sticky-notes` | Создание стикера | Да | `task.manage` | — |
| GET | `/api/v1/sticky-notes/{public_id}` | Детали стикера | Да | `task.manage` | — |
| PATCH, PUT | `/api/v1/sticky-notes/{public_id}` | Обновление стикера | Да | `task.manage` | — |
| DELETE | `/api/v1/sticky-notes/{public_id}` | Удаление стикера | Да | `task.manage` | — |
| POST | `/api/v1/sticky-notes/{public_id}/archive` | Архивация стикера | Да | `task.manage` | — |
| POST | `/api/v1/sticky-notes/{public_id}/unarchive` | Разархивация стикера | Да | `task.manage` | — |
| POST | `/api/v1/sticky-notes/reorder` | Перестановка стикеров | Да | `task.manage` | — |
| POST | `/api/v1/sticky-notes/{public_id}/convert-to-task` | Конвертация в задачу | Да | `task.manage` | — |
| POST | `/api/v1/sticky-notes/{public_id}/convert-to-page` | Конвертация в страницу знаний | Да | `task.manage` | — |

### Knowledge Base

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/knowledge/overview` | Обзор базы знаний | Да | `knowledge.view` | — |
| GET | `/api/v1/knowledge/search` | Поиск по знаниям | Да | `knowledge.view` | — |
| GET | `/api/v1/knowledge/recent` | Недавние страницы | Да | `knowledge.view` | — |
| GET | `/api/v1/knowledge/popular` | Популярные страницы | Да | `knowledge.view` | — |
| GET | `/api/v1/knowledge/review-queue` | Очередь ревью | Да | `knowledge.publish` | — |
| GET | `/api/v1/knowledge/outdated` | Устаревшие страницы | Да | `knowledge.view` | — |
| GET | `/api/v1/knowledge/favorites` | Избранные страницы | Да | `knowledge.view` | — |
| GET | `/api/v1/knowledge/suggest` | Подсказки | Да | `knowledge.view` | — |
| GET | `/api/v1/knowledge/analytics` | Аналитика знаний | Да | `knowledge.analytics_view` | — |
| GET | `/api/v1/knowledge/templates` | Шаблоны страниц | Да | `knowledge.view` | — |
| POST | `/api/v1/knowledge/templates` | Создание шаблона | Да | `knowledge.template_manage` | — |
| GET | `/api/v1/knowledge/entities/{entity_type}/{entity_public_id}/pages` | Страницы сущности | Да | `knowledge.view` | — |
| GET | `/api/v1/knowledge/client-page/{public_id}` | Публичная страница для клиентов | Да | — | Доступно клиентам; Доступно для внешних пользователей |
| GET | `/api/v1/knowledge/project/{project_public_id}/client-pages` | Страницы клиентов проекта | Да | — | Доступно клиентам проекта; Доступно для внешних пользователей |
| GET | `/api/v1/knowledge/team-materials-counts` | Счётчики материалов команды | Да | `knowledge.view` | — |
| GET | `/api/v1/knowledge/entities/{entity_type}/{entity_public_id}/team-pages` | Материалы команды сущности | Да | `knowledge.view` | — |
| GET | `/api/v1/knowledge/pages/{public_id}/permissions` | Права доступа к странице | Да | `knowledge.permission_manage` | — |
| POST | `/api/v1/knowledge/pages/{public_id}/permissions` | Назначить права на страницу | Да | `knowledge.permission_manage` | — |
| DELETE | `/api/v1/knowledge/page-permissions/{permission_id}` | Удалить права со страницы | Да | `knowledge.permission_manage` | — |

### Knowledge — Spaces

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/knowledge/spaces` | Пространства | Да | `knowledge.view` | — |
| GET | `/api/v1/knowledge/spaces-tree` | Дерево пространств | Да | `knowledge.view` | — |
| POST | `/api/v1/knowledge/spaces` | Создание пространства | Да | `knowledge.manage` | — |
| GET | `/api/v1/knowledge/spaces/{public_id}` | Детали пространства | Да | `knowledge.view` | — |
| PATCH, PUT | `/api/v1/knowledge/spaces/{public_id}` | Обновление пространства | Да | `knowledge.manage` | — |
| DELETE | `/api/v1/knowledge/spaces/{public_id}` | Архивация пространства | Да | `knowledge.manage` | — |
| POST | `/api/v1/knowledge/spaces/{public_id}/archive` | Архивация (альт.) | Да | `knowledge.manage` | — |
| POST | `/api/v1/knowledge/spaces/{public_id}/restore` | Восстановление | Да | `knowledge.manage` | — |
| POST | `/api/v1/knowledge/spaces/{public_id}/delete` | Перенос пространства в корзину | Да | `knowledge.manage` | Мягкое удаление; пространство восстановимо до конца срока хранения |
| POST | `/api/v1/knowledge/spaces/{public_id}/restore-deleted` | Восстановление из корзины | Да | `knowledge.manage` | — |
| POST | `/api/v1/knowledge/spaces/{public_id}/purge` | Удаление безвозвратно | Да | `knowledge.manage` | Отменить нельзя |
| GET | `/api/v1/knowledge/trash` | Пространства в корзине | Да | `knowledge.view` | Возвращает `retention_days` и `purge_at` |
| POST | `/api/v1/admin/knowledge/trash/purge` | Очистка корзины целиком | Да | `knowledge.admin` | Только root; удаляет все просроченные пространства сразу |
| GET | `/api/v1/knowledge/spaces/{public_id}/tree` | Дерево страниц | Да | `knowledge.view` | — |
| GET | `/api/v1/knowledge/spaces/{public_id}/permissions` | Права пространства | Да | `knowledge.permission_manage` | — |
| POST | `/api/v1/knowledge/spaces/{public_id}/permissions` | Добавление права | Да | `knowledge.permission_manage` | — |
| DELETE | `/api/v1/knowledge/permissions/{permission_id}` | Удаление права | Да | `knowledge.permission_manage` | — |

### Knowledge — Pages

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/knowledge/pages` | Список страниц | Да | `knowledge.view` | — |
| POST | `/api/v1/knowledge/pages` | Создание страницы | Да | `knowledge.create` | — |
| GET | `/api/v1/knowledge/pages/{public_id}` | Детали страницы | Да | `knowledge.view` | — |
| PATCH, PUT | `/api/v1/knowledge/pages/{public_id}` | Обновление страницы | Да | `knowledge.edit` | — |
| DELETE | `/api/v1/knowledge/pages/{public_id}` | Удаление страницы | Да | `knowledge.delete` | — |
| POST | `/api/v1/knowledge/pages/{public_id}/publish` | Публикация страницы | Да | `knowledge.publish` | — |
| POST | `/api/v1/knowledge/pages/{public_id}/archive` | Архивация страницы | Да | `knowledge.delete` | — |
| POST | `/api/v1/knowledge/pages/{public_id}/restore` | Восстановление страницы | Да | `knowledge.edit` | — |
| POST | `/api/v1/knowledge/pages/{public_id}/move` | Перемещение страницы | Да | `knowledge.edit` | — |
| POST | `/api/v1/knowledge/pages/{public_id}/copy` | Копирование страницы | Да | `knowledge.create` | — |
| POST | `/api/v1/knowledge/pages/{public_id}/duplicate` | Дублирование страницы | Да | `knowledge.create` | — |
| POST | `/api/v1/knowledge/pages/{public_id}/request-review` | Запрос ревью | Да | `knowledge.edit` | — |
| POST | `/api/v1/knowledge/pages/{public_id}/approve` | Одобрение ревью | Да | `knowledge.publish` | — |
| POST | `/api/v1/knowledge/pages/{public_id}/review` | Одобрение (альт.) | Да | `knowledge.publish` | — |
| POST | `/api/v1/knowledge/pages/{public_id}/reject` | Отклонение ревью | Да | `knowledge.publish` | — |

### Knowledge — Page Drafts, Links, Tags, Files

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/knowledge/pages/{public_id}/draft` | Черновик | Да | `knowledge.edit` | — |
| POST, PUT, PATCH | `/api/v1/knowledge/pages/{public_id}/draft` | Сохранение черновика | Да | `knowledge.edit` | — |
| DELETE | `/api/v1/knowledge/pages/{public_id}/draft` | Удаление черновика | Да | `knowledge.edit` | — |
| GET | `/api/v1/knowledge/pages/{public_id}/links` | Ссылки страницы | Да | `knowledge.view` | — |
| POST | `/api/v1/knowledge/pages/{public_id}/links` | Добавление ссылки | Да | `knowledge.edit` | — |
| DELETE | `/api/v1/knowledge/pages/{public_id}/links/{link_public_id}` | Удаление ссылки | Да | `knowledge.edit` | — |
| GET | `/api/v1/knowledge/pages/{public_id}/tags` | Теги страницы | Да | `knowledge.view` | — |
| POST | `/api/v1/knowledge/pages/{public_id}/tags/{tag_public_id}` | Привязка тега | Да | `knowledge.edit` | — |
| DELETE | `/api/v1/knowledge/pages/{public_id}/tags/{tag_public_id}` | Отвязка тега | Да | `knowledge.edit` | — |
| GET | `/api/v1/knowledge/pages/{public_id}/files` | Файлы страницы | Да | `knowledge.view` | — |
| POST | `/api/v1/knowledge/pages/{public_id}/files` | Загрузка файла | Да | `knowledge.edit` | `multipart/form-data` |
| DELETE | `/api/v1/knowledge/files/{file_public_id}` | Удаление файла | Да | `knowledge.edit` | — |

### Knowledge — Comments

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/knowledge/pages/{public_id}/comments` | Комментарии страницы | Да | `knowledge.view` | — |
| POST | `/api/v1/knowledge/pages/{public_id}/comments` | Добавление комментария | Да | `knowledge.comment` | — |
| DELETE | `/api/v1/knowledge/comments/{comment_public_id}` | Удаление комментария | Да | `knowledge.comment` | — |
| POST | `/api/v1/knowledge/comments/{comment_public_id}/resolve` | Разрешение комментария | Да | `knowledge.comment` | — |
| POST | `/api/v1/knowledge/comments/{comment_public_id}/reopen` | Переоткрытие комментария | Да | `knowledge.comment` | — |

### Knowledge — Favorites & Subscriptions

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| POST | `/api/v1/knowledge/pages/{public_id}/favorite` | Добавление в избранное | Да | `knowledge.view` | — |
| DELETE | `/api/v1/knowledge/pages/{public_id}/favorite` | Удаление из избранного | Да | `knowledge.view` | — |
| POST | `/api/v1/knowledge/pages/{public_id}/subscribe` | Подписка на страницу | Да | `knowledge.view` | — |
| DELETE | `/api/v1/knowledge/pages/{public_id}/subscribe` | Отписка от страницы | Да | `knowledge.view` | — |

### Knowledge — Export & Import

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/knowledge/export` | Экспорт всех страниц | Да | `knowledge.view` | — |
| GET | `/api/v1/knowledge/pages/{public_id}/export` | Экспорт страницы | Да | `knowledge.view` | — |
| GET | `/api/v1/knowledge/spaces/{public_id}/export` | Экспорт пространства | Да | `knowledge.view` | — |
| POST | `/api/v1/knowledge/pages/import` | Импорт страниц | Да | `knowledge.import` | — |

### Knowledge — Page Versions & Locking

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/knowledge/pages/{public_id}/versions` | Версии страницы | Да | `knowledge.view` | — |
| GET | `/api/v1/knowledge/pages/{public_id}/versions/{version_public_id}` | Детали версии | Да | `knowledge.view` | — |
| POST | `/api/v1/knowledge/pages/{public_id}/versions/{version_public_id}/restore` | Восстановление версии | Да | `knowledge.publish` | — |
| GET | `/api/v1/knowledge/pages/{public_id}/versions/{version_public_id}/diff` | Diff версий | Да | `knowledge.view` | — |
| POST | `/api/v1/knowledge/pages/{public_id}/lock` | Блокировка страницы | Да | `knowledge.publish` | — |
| POST | `/api/v1/knowledge/pages/{public_id}/unlock` | Разблокировка страницы | Да | `knowledge.publish` | — |

### Knowledge — AI

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| POST | `/api/v1/knowledge/pages/{public_id}/ai/summary` | AI-резюме страницы | Да | `knowledge.view` | — |
| POST | `/api/v1/knowledge/pages/{public_id}/ai/explain` | AI-объяснение | Да | `knowledge.view` | — |
| POST | `/api/v1/knowledge/pages/{public_id}/ai/similar` | Похожие страницы | Да | `knowledge.view` | — |
| POST | `/api/v1/knowledge/pages/{public_id}/ai/checklist` | AI-чеклист | Да | `knowledge.view` | — |
| POST | `/api/v1/knowledge/pages/{public_id}/ai/faq-from-comments` | FAQ из комментариев | Да | `knowledge.view` | — |
| POST | `/api/v1/knowledge/ai/suggest-for-task/{task_public_id}` | Подсказки для задачи | Да | `knowledge.view` | — |
| POST | `/api/v1/knowledge/ai/admin/find-duplicates` | Поиск дублей | Да | `knowledge.admin` | — |
| GET | `/api/v1/knowledge/ai/admin/find-orphans` | Поиск осиротевших | Да | `knowledge.admin` | — |
| POST | `/api/v1/knowledge/ai/admin/suggest-structure/{public_id}` | Предложение структуры | Да | `knowledge.admin` | — |

### Knowledge — Admin

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/admin/knowledge/settings` | Настройки знаний | Да | `knowledge.admin` | — |
| PATCH, PUT | `/api/v1/admin/knowledge/settings` | Обновление настроек | Да | `knowledge.admin` | — |
| POST | `/api/v1/admin/knowledge/reindex` | Переиндексация | Да | `knowledge.admin` | — |
| POST | `/api/v1/admin/knowledge/rebuild-permissions` | Пересчёт прав | Да | `knowledge.admin` | — |
| POST | `/api/v1/admin/knowledge/cleanup-drafts` | Очистка черновиков | Да | `knowledge.admin` | — |

### Specifications

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/specs/overview` | Обзор рабочего пространства спецификаций | Да | `spec.view` | В рамках workspace (`organization_public_id` или активное пространство; root может не указывать); возвращает `stats` (`specs`, `active_specs`, `requirements`, `active_changes`, `changes_by_status`, `open_tasks`, `done_tasks`), `recent_changes` и `recent_events` |
| GET | `/api/v1/specs` | Список спецификаций | Да | `spec.view` | Фильтры: `status` (`active` или `deprecated`), `project_public_id`, `q` (до 200, по title, purpose или slug); пагинация `page`, `limit` (по умолчанию 50, максимум 100); элементы содержат `open_changes_count` |
| POST | `/api/v1/specs` | Создание спецификации | Да | `spec.manage` | Требуется `title` (до 255); необязательные `purpose_markdown` (до 200000), `status` (по умолчанию `active`), `project_public_id`, `slug`; `409 SPEC_SLUG_TAKEN`; идемпотентно; возвращает `201` и `row_version` |
| POST | `/api/v1/specs/import` | Импорт спецификации из Markdown | Да | `spec.manage` | Требуется `markdown` (до 512 КБ, формат `# Title` и `## Requirements`; заголовок можно переопределить полем `title`); необязательные `project_public_id`, `slug`; не более 500 требований; идемпотентно; возвращает `201` и `row_version` |
| GET | `/api/v1/specs/{public_id}` | Детали спецификации | Да | `spec.view` | Включает требования со strength (`must`, `should`, `may`), сценарии Given/When/Then и `row_version` |
| PATCH, PUT | `/api/v1/specs/{public_id}` | Обновление спецификации | Да | `spec.manage` | Обновляет `title`, `purpose_markdown`, `status` (`active` или `deprecated`) или `project_public_id`; требует `row_version` или `If-Match`; `409 SPEC_VERSION_CONFLICT` возвращает `meta.current_row_version` |
| GET | `/api/v1/specs/{public_id}/export` | Экспорт спецификации в Markdown | Да | `spec.view` | Возвращает `markdown`, `spec_public_id`, `slug` и `title` |
| GET | `/api/v1/spec-changes` | Список предложений изменений | Да | `spec.view` | Фильтры: `status` (`draft`, `review`, `approved`, `in_progress`, `done`, `cancelled`, `archived`), `project_public_id`, `spec_public_id`, `label`, `q` (до 200); `include_archived`; архивные исключены по умолчанию; пагинация `page`, `limit` (по умолчанию 100, максимум 100); у неархивных элементов есть `conflict_count` |
| POST | `/api/v1/spec-changes` | Создание предложения изменения | Да | `spec.manage` | Требуется `title` (до 255); необязательные `summary` (до 500), `intent`, `scope_in`, `scope_out`, `approach`, `design_markdown`, `labels`, `project_public_id`, `slug`; создаётся как `draft`; `409 SPEC_SLUG_TAKEN`; идемпотентно; возвращает `201` и `row_version` |
| GET | `/api/v1/spec-changes/{public_id}` | Детали предложения изменения | Да | `spec.view` | Включает цели, дельты, число конфликтов, задачи и `row_version` |
| PATCH, PUT | `/api/v1/spec-changes/{public_id}` | Обновление предложения изменения | Да | `spec.manage` | Обновляет поля предложения и статус workflow; `archived` устанавливается только архивацией; проверяет допустимые переходы (`422 SPEC_INVALID_TRANSITION`); требует `row_version` или `If-Match`; `409 SPEC_VERSION_CONFLICT` возвращает `meta.current_row_version` |
| GET | `/api/v1/spec-changes/{public_id}/export` | Экспорт предложения изменения в Markdown | Да | `spec.view` | Для архивных возвращает сохранённый Markdown, иначе сформированный Markdown |
| POST | `/api/v1/spec-changes/{public_id}/archive` | Архивация предложения изменения | Да | `spec.manage` | Проверяет `row_version`; отклоняет незакрытые задачи (`422 SPEC_TASKS_INCOMPLETE`, если не передан `force`/`allow_incomplete_tasks`) и отсутствие дельт (`422 SPEC_NO_DELTAS`); выявляет конфликты требований (`409 SPEC_CONFLICT` с `errors.conflicts`); атомарно применяет `ADDED`/`MODIFIED`/`REMOVED` к живым спецификациям; идемпотентно; возвращает `row_version` |
| GET | `/api/v1/spec-changes/{public_id}/events` | События предложения изменения | Да | `spec.view` | Сначала новые; `limit` по умолчанию 100, максимум 200 |
| POST | `/api/v1/spec-changes/{public_id}/targets` | Сохранение цели изменения | Да | `spec.manage` | Цель связывается по `spec_public_id`, `target_slug` или `title`; необязательные `title`, `purpose_markdown`; при архивации цель связывается со спецификацией или создаёт её по `target_slug` |
| DELETE | `/api/v1/spec-change-targets/{public_id}` | Удаление цели изменения | Да | `spec.manage` | Удаляет цель и её дельты из редактируемого изменения (`409 SPEC_ALREADY_ARCHIVED` после архивации) |
| POST | `/api/v1/spec-change-targets/{public_id}/deltas` | Сохранение дельты требования | Да | `spec.manage` | `op`: `ADDED`, `MODIFIED` или `REMOVED`; `requirement_key` обязателен для `MODIFIED`/`REMOVED`; `title` и `statement_markdown` обязательны для `ADDED`; необязательные `strength` (`must`, `should`, `may`) и `scenarios`; проверяет базовое требование и конфликты |
| DELETE | `/api/v1/spec-change-deltas/{public_id}` | Удаление дельты требования | Да | `spec.manage` | Удаляет дельту из редактируемого изменения |
| POST | `/api/v1/spec-changes/{public_id}/tasks` | Добавление задачи реализации | Да | `spec.manage` | Требуется `title` (до 255); необязательные `details` (до 5000), `is_done`, `sort_order`; не более 500 задач на изменение; возвращает `201` |
| PATCH, PUT | `/api/v1/spec-change-tasks/{public_id}` | Обновление задачи реализации | Да | `spec.manage` | Обновляет `title`, `details`, `is_done`, `sort_order`; возвращает задачу, прогресс и метаданные изменения |
| DELETE | `/api/v1/spec-change-tasks/{public_id}` | Удаление задачи реализации | Да | `spec.manage` | Удаляет задачу из редактируемого изменения |

### Intake Items

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/intake-items` | Список входящих | Да | `intake.view` | — |
| POST | `/api/v1/intake-items` | Создание входящего | Да | `intake.create` | — |
| GET | `/api/v1/intake-items/{public_id}` | Детали входящего | Да | `intake.view` | — |
| PATCH, PUT | `/api/v1/intake-items/{public_id}` | Обновление входящего | Да | `intake.manage` | — |
| DELETE | `/api/v1/intake-items/{public_id}` | Удаление входящего | Да | `intake.delete` | — |
| POST | `/api/v1/intake-items/{public_id}/accept` | Принятие входящего | Да | `intake.accept` | — |
| POST | `/api/v1/intake-items/{public_id}/reject` | Отклонение входящего | Да | `intake.manage` | — |
| POST | `/api/v1/intake-items/{public_id}/snooze` | Отсрочка входящего | Да | `intake.manage` | — |
| POST | `/api/v1/intake-items/{public_id}/duplicate` | Дублирование входящего | Да | `intake.manage` | — |
| POST | `/api/v1/intake-items/{public_id}/reopen` | Переоткрытие входящего | Да | `intake.manage` | — |
| GET | `/api/v1/intake-items/{public_id}/activities` | Активность входящего | Да | `intake.view` | — |
| POST | `/api/v1/intake-items/bulk` | Массовое создание входящих | Да | `intake.manage` | — |

### OPS / Admin

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/ops/system` 🔄 | Информация о системе | Да | `logs.view` | — |
| GET | `/api/v1/ops/metrics` 🔄 | Метрики | Да | `logs.view` | — |
| GET | `/api/v1/ops/agent-observability` | Дашборд наблюдаемости MCP | Да | `logs.view` / `settings.manage` | Окно `hours` (1–168): вызовы/ошибки/задержки MCP, сгруппированные запуски, асинхронные задачи, конфликты блокировки по кодам/источникам, стоимость AI-токенов по провайдерам/действиям; root видит всё, non-root — своё рабочее пространство/запросы |
| GET | `/api/v1/ops/agent-observability/export` | Экспорт телеметрии вложением | Да | `logs.view` / `settings.manage` | Query `format=json\|csv\|prometheus\|otlp\|otlp_traces`, `section=all\|mcp_ledger\|ai_usage\|runs\|conflicts` (для CSV нужна секция строк), `hours`, `limit` (≤1000); только безопасные метаданные, CSV-ячейки с формулами нейтрализуются |
| POST | `/api/v1/ops/jobs/run` 🔄 | Запуск фоновых задач | Да | `logs.view` | — |
| GET | `/api/v1/admin/widgets/summary` 🔄 | Виджет-сводка | Да | `logs.view` | — |
| GET | `/api/v1/admin/widgets/system` 🔄 | Виджет системы | Да | `logs.view` | — |
| GET | `/api/v1/admin/cache` | Статистика кэша | Да | `settings.manage` | — |
| POST | `/api/v1/admin/cache/clear` | Очистка кэша | Да | `settings.manage` | — |
| GET | `/api/v1/admin/languages` | Список языков в панели | Да | `settings.manage` | Список всех установленных языков и их статус |
| POST | `/api/v1/admin/languages/toggle` | Переключение активности языка | Да | `settings.manage` | Включение или отключение локали |
| POST | `/api/v1/admin/languages/default` | Установка языка по умолчанию | Да | `settings.manage` | Смена дефолтной локали CRM |
| POST | `/api/v1/admin/languages/install` | Установка языкового пакета | Да | `language_pack.install` | Установка из ZIP-файла или по URL маркетплейса |
| GET | `/api/v1/admin/languages/{code}/export` | Экспорт языкового пакета | Да | `settings.manage` | Выгрузка пакета локализации в ZIP-архив |
| DELETE | `/api/v1/admin/languages/{code}` | Удаление языкового пакета | Да | `settings.manage` | Удаление пользовательского языкового пакета |

### Docs & Events

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/docs/openapi` | OpenAPI-спецификация | Да | `logs.view` | — |
| GET | `/api/v1/docs/schema` | JSON Schema | Да | `logs.view` | — |
| GET | `/api/v1/events/stream` | SSE-поток | Да | — | Real-time обновления |
| POST | `/api/v1/visual-editor/upload-image` | Загрузка изображения | Да | — | `multipart/form-data`, для визуального редактора |

### Security (Sessions, Invitations, 2FA, Impersonation)

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/security/sessions` 🔄 | Список сессий | Да | — | — |
| DELETE | `/api/v1/security/sessions/{public_id}` 🔄 | Отзыв сессии | Да | — | — |
| POST | `/api/v1/security/sessions/revoke-others` 🔄 | Отзыв других сессий | Да | — | — |
| POST | `/api/v1/security/sessions/revoke-all` | Отзыв всех сессий, включая текущую | Да | — | После запроса потребуется войти снова |
| POST | `/api/v1/security/sessions/revoke-device` 🔄 | Отзыв по устройству | Да | — | — |
| GET | `/api/v1/security/invitations` 🔄 | Список приглашений | Да | `user.manage` | — |
| POST | `/api/v1/security/invitations` 🔄 | Создание приглашения | Да | `user.manage` | — |
| POST | `/api/v1/security/invitations/accept` | Принятие приглашения | Нет | — | Публичный |
| GET | `/api/v1/security/invitations/{public_id}` 🔄 | Детали приглашения | Да | `user.manage` | — |
| POST | `/api/v1/security/password-reset` 🔄 | Запрос сброса пароля | Нет | — | Публичный |
| POST | `/api/v1/security/password-reset/confirm` 🔄 | Подтверждение сброса | Нет | — | Публичный |
| GET | `/api/v1/security/2fa/status` | Статус 2FA | Да | — | — |
| POST | `/api/v1/security/2fa/enable` | Включение 2FA | Да | — | — |
| POST | `/api/v1/security/2fa/disable` | Отключение 2FA | Да | — | — |
| POST | `/api/v1/security/2fa/verify` | Проверка 2FA-кода | Нет | — | Внутренний challenge-эндпоинт (публичный, без сессии) |
| POST | `/api/v1/security/impersonation/start` | Начало имперсонации | Да | `user.manage` | — |
| GET | `/api/v1/security/impersonation/status` | Статус имперсонации | Да | — | — |
| POST | `/api/v1/security/impersonation/stop` | Остановка имперсонации | Да | — | — |

### Profile

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/profile/me` 🔄 | Мой профиль | Да | — | — |
| PATCH, PUT | `/api/v1/profile/me` 🔄 | Обновление профиля | Да | — | — |
| GET | `/api/v1/profile/preferences` 🔄 | Мои предпочтения | Да | — | — |
| PATCH, PUT | `/api/v1/profile/preferences` 🔄 | Обновление предпочтений | Да | — | — |
| POST | `/api/v1/profile/change-password` 🔄 | Смена пароля | Да | — | — |
| POST | `/api/v1/profile/avatar` | Загрузка своего аватара (multipart, растровое изображение, ≤2 МБ) | Да | — | Как multipart-поле `file`; только PNG/JPEG/GIF/WebP |
| DELETE | `/api/v1/profile/avatar` | Удаление своего аватара | Да | — | — |

### AI — Providers & Models

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/ai/providers` | Список AI-провайдеров | Да | `ai.admin` | — |
| POST | `/api/v1/ai/providers` | Создание провайдера | Да | `ai.admin` | — |
| GET | `/api/v1/ai/providers/{public_id}` | Детали провайдера | Да | `ai.admin` | — |
| PATCH, PUT | `/api/v1/ai/providers/{public_id}` | Обновление провайдера | Да | `ai.admin` | — |
| DELETE | `/api/v1/ai/providers/{public_id}` | Удаление провайдера | Да | `ai.admin` | — |
| POST | `/api/v1/ai/providers/{public_id}/test` | Тест провайдера | Да | `ai.admin` | — |
| PUT | `/api/v1/ai/providers/{public_id}/secret` | Установка секрета | Да | `ai.admin` | — |
| DELETE | `/api/v1/ai/providers/{public_id}/secret` | Удаление секрета | Да | `ai.admin` | — |
| GET | `/api/v1/ai/models` | Список моделей | Да | `ai.admin` | — |
| POST | `/api/v1/ai/models/sync` | Синхронизация моделей | Да | `ai.admin` | — |
| GET | `/api/v1/ai/retention-policies` | Политики хранения AI | Да | `ai.admin` | — |
| PATCH, PUT | `/api/v1/ai/retention-policies/{policy_code}` | Обновление политики | Да | `ai.admin` | — |

### AI — Settings & Preferences

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/ai/settings` | AI-настройки | Да | `ai.admin` | — |
| PATCH, PUT | `/api/v1/ai/settings` | Обновление AI-настроек | Да | `ai.admin` | — |
| GET | `/api/v1/ai/preferences` | AI-предпочтения | Да | `ai.use` | — |
| PATCH, PUT | `/api/v1/ai/preferences` | Обновление предпочтений | Да | `ai.use` | — |
| GET | `/api/v1/ai/action-types` | Типы AI-действий | Да | `ai.use` | — |
| GET | `/api/v1/ai/availability` | Доступность AI | Да | — | — |

### AI — Actions & Suggestions

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| POST | `/api/v1/ai/actions/{action_type}` | Выполнение AI-действия | Да | `ai.use` | Динамический тип |
| POST | `/api/v1/ai/tasks/{task_public_id}/summary` | AI-резюме задачи | Да | `ai.use` | — |
| POST | `/api/v1/ai/tasks/{task_public_id}/decompose` | AI-декомпозиция задачи | Да | `ai.use` | — |
| POST | `/api/v1/ai/tasks/{task_public_id}/checklist` | AI-чеклист задачи | Да | `ai.use` | — |
| POST | `/api/v1/ai/tasks/{task_public_id}/quality` | AI-оценка качества | Да | `ai.use` | — |
| POST | `/api/v1/ai/tasks/{task_public_id}/next-action` | AI-следующее действие | Да | `ai.use` | — |
| POST | `/api/v1/ai/tasks/{task_public_id}/comment-draft` | AI-черновик комментария | Да | `ai.use` | — |
| POST | `/api/v1/ai/tasks/priority` | AI-приоритизация | Да | `ai.use` | — |
| POST | `/api/v1/ai/projects/{project_public_id}/summary` | AI-резюме проекта | Да | `ai.use` | — |
| POST | `/api/v1/ai/projects/{project_public_id}/risks` | AI-риски проекта | Да | `ai.use` | — |
| POST | `/api/v1/ai/projects/{project_public_id}/client-report` | AI-отчёт клиенту | Да | `ai.use` | — |
| POST | `/api/v1/ai/clients/{client_public_id}/summary` | AI-резюме клиента | Да | `ai.use` | — |
| POST | `/api/v1/ai/clients/{client_public_id}/meeting-prep` | AI-подготовка к встрече | Да | `ai.use` | — |
| POST | `/api/v1/ai/clients/{client_public_id}/data-quality` | AI-качество данных клиента | Да | `ai.use` | — |
| POST | `/api/v1/ai/clients/{client_public_id}/client-safe-report` | AI-safe-отчёт | Да | `ai.use` | — |
| POST | `/api/v1/ai/calendar/events/{event_public_id}/agenda` | AI-повестка встречи | Да | `ai.use` | — |
| POST | `/api/v1/ai/dashboard/digest` | AI-дайджест дашборда | Да | `ai.use` | — |
| POST | `/api/v1/ai/analytics/kpi-explanation` | AI-объяснение KPI | Да | `ai.use` | — |
| POST | `/api/v1/ai/analytics/risks-explanation` | AI-объяснение рисков | Да | `ai.use` | — |
| POST | `/api/v1/ai/analytics/team-workload-summary` | AI-сводка нагрузки | Да | `ai.use` | — |
| POST | `/api/v1/ai/admin/log-review` | AI-ревью логов | Да | `ai.admin` | — |
| POST | `/api/v1/ai/admin/webhook-health` | AI-здоровье вебхуков | Да | `ai.admin` | — |
| POST | `/api/v1/ai/admin/workflow-audit` | AI-аудит workflow | Да | `ai.admin` | — |
| POST | `/api/v1/ai/my-day/plan` | AI-план дня | Да | `ai.use` | — |
| POST | `/api/v1/ai/my-week/plan` | AI-план недели | Да | `ai.use` | — |
| POST | `/api/v1/ai/search/semantic` | Семантический поиск | Да | `ai.use` | — |

### AI — Suggestions Management

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/ai/suggestions` | Список подсказок | Да | `ai.use` | — |
| GET | `/api/v1/ai/suggestions/{public_id}` | Детали подсказки | Да | `ai.use` | — |
| POST | `/api/v1/ai/suggestions/{public_id}/dismiss` | Отклонение подсказки | Да | `ai.use` | — |
| POST | `/api/v1/ai/suggestions/{public_id}/preview-apply` | Предпросмотр применения | Да | `ai.use` | — |
| POST | `/api/v1/ai/suggestions/{public_id}/apply-preview` 🔄 | Предпросмотр применения (алиас) | Да | `ai.use` | — |
| POST | `/api/v1/ai/suggestions/{public_id}/confirm` | Применение подсказки | Да | `ai.use` | — |

### AI — Intent, Prompts, Schemas, Usage, Jobs

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/ai/intent-settings` | Настройки интентов | Да | `ai.admin` | — |
| PATCH, PUT | `/api/v1/ai/intent-settings/{intent_code}` | Обновление интента | Да | `ai.admin` | — |
| GET | `/api/v1/ai/prompt-templates` | Шаблоны промптов | Да | `ai.admin` | — |
| POST | `/api/v1/ai/prompt-templates` | Создание шаблона | Да | `ai.admin` | — |
| PATCH, PUT | `/api/v1/ai/prompt-templates/{public_id}` | Обновление шаблона | Да | `ai.admin` | — |
| GET | `/api/v1/ai/json-schemas` | JSON-схемы | Да | `ai.admin` | — |
| POST | `/api/v1/ai/json-schemas` | Создание схемы | Да | `ai.admin` | — |
| PATCH, PUT | `/api/v1/ai/json-schemas/{public_id}` | Обновление схемы | Да | `ai.admin` | — |
| GET | `/api/v1/ai/usage` | Использование AI | Да | `ai.view_cron_results` | — |
| GET | `/api/v1/ai/audit` | Аудит AI | Да | `ai.view_cron_results` | — |
| GET | `/api/v1/ai/jobs` | AI-задачи | Да | `ai.view_cron_results` | — |
| GET | `/api/v1/ai/jobs/{public_id}` | Детали AI-задачи | Да | `ai.view_cron_results` | — |
| POST | `/api/v1/ai/jobs/{public_id}/retry` | Повтор AI-задачи | Да | `ai.manage_cron_jobs` | — |
| POST | `/api/v1/ai/jobs/{job_code}/dry-run` | Dry-run AI-задачи | Да | `ai.manage_cron_jobs` | — |
| POST | `/api/v1/ai/jobs/{job_code}/run-once` | одноразовый запуск | Да | `ai.manage_cron_jobs` | — |

### Modules

Объекты модуля, возвращаемые `GET /api/v1/modules` и `GET /api/v1/modules/{name}`, включают поля автора: `author` (имя автора) и `author_url` (ссылка на автора, например профиль на GitHub), а также `name`, `version`, `vendor`, `title`, `description`, `category`, `is_active`, `status`, `installed_at` и `activated_at`.

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/modules` | Список модулей | Да | `settings.manage` | — |
| GET | `/api/v1/modules/{name}` | Информация о модуле | Да | `settings.manage` | — |
| POST | `/api/v1/modules/{name}/install` | Установка модуля | Да | `module.install` | — |
| POST | `/api/v1/modules/{name}/activate` | Активация модуля | Да | `settings.manage` | — |
| POST | `/api/v1/modules/{name}/deactivate` | Деактивация модуля | Да | `settings.manage` | — |
| POST | `/api/v1/modules/{name}/uninstall` | Удаление модуля | Да | `settings.manage` | — |
| POST | `/api/v1/modules/{name}/purge` | Полное удаление модуля (с файлами) | Да | `settings.manage` | — |
| POST | `/api/v1/modules/bulk` | Массовое действие над модулями | Да | `settings.manage` | Body: `action` + `modules[]` |
| GET | `/api/v1/modules/{name}/config` | Конфигурация модуля | Да | `settings.manage` | — |
| PUT | `/api/v1/modules/{name}/config` | Обновление конфигурации | Да | `settings.manage` | — |
| GET | `/api/v1/modules/{name}/health` | Health check модуля | Да | `settings.manage` | — |
| GET | `/api/v1/modules/{name}/migrations` | Миграции модуля | Да | `settings.manage` | — |
| GET | `/api/v1/modules/{name}/errors` | Ошибки модуля | Да | `settings.manage` | — |
| DELETE | `/api/v1/modules/{name}/errors` | Очистка ошибок | Да | `settings.manage` | — |
| POST | `/api/v1/modules/queue/tick` | Запуск пакета фоновой очереди задач модулей | Да | `settings.manage` | Body: `limit`, `max_seconds` |
| GET | `/api/v1/modules/diagnostics` | Системная диагностика всех установленных модулей | Да | `settings.manage` | — |
| POST | `/api/v1/modules/install-from-url` | Установка из URL | Да | `module.install` | — |
| POST | `/api/v1/modules/install-from-file` | Установка из файла | Да | `module.install` | — |

### Маркетплейс модулей

Модули обновляются отдельно от ядра CRM. Интерфейс обрабатывает их последовательно, по одному HTTP-запросу на модуль. Пакетные `POST /api/v1/marketplace/update` (`full_codes` или `all`) и `POST /api/v1/modules/bulk` (`action=update`) выполняют не более одного обновления за запрос, возвращая `remaining` и `complete`. Для продолжения передавайте только `remaining`; `complete` означает завершение обхода, а наличие ошибок проверяется отдельно. После потери ответа сначала проверьте результат перед повтором. `GET /api/v1/modules/{name}` возвращает `registry_version` и `update_in_progress` вместе с версией файлов `version`: обновление подтверждено, когда обе версии совпадают с целевой и блокировка снята. `GET /api/v1/marketplace/updates?refresh=1` обходит кеш Marketplace. Установка, обновление, удаление, включение, отключение и изменение конфигурации одного модуля используют общую блокировку. При параллельной операции возвращается HTTP 409 (`MODULE_OPERATION_BUSY`), автоматического повтора нет. Языковые пакеты используют тот же ключ блокировки для словарей, proxy-модуля и состояния локали; проверяются SHA-256, целевая локаль и манифесты, словари заменяются атомарно по одному файлу.

Прокси к официальному маркетплейсу модулей (`https://marketplace.tropatt.com`). Адрес берётся из конфигурации сервера (`TROPATT_MARKETPLACE_URL`) и никогда — из параметров запроса. Ответ каталога содержит `status` (включён ли маркетплейс, настроен ли адрес, доступен ли сервис), нормализованные `items` и `meta` для пагинации.

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/marketplace/catalog` | Каталог маркетплейса | Да | `settings.manage` | Фильтры: `q`, `category`, `page`, `limit` |
| GET | `/api/v1/marketplace/categories` | Категории маркетплейса | Да | `settings.manage` | — |
| GET | `/api/v1/marketplace/modules/{full_code}` | Детали модуля маркетплейса | Да | `settings.manage` | Включает опубликованные релизы |
| GET | `/api/v1/marketplace/updates` | Установленные модули с более новой версией маркетплейса | Да | `settings.manage` | Включает языковые пакеты; для них используется отдельный безопасный установщик словарей |
| POST | `/api/v1/marketplace/install` | Установка модуля из маркетплейса | Да | `module.install` | Только root. Body: `full_code`, `activate` |
| POST | `/api/v1/marketplace/update` | Обновление одного установленного модуля маркетплейса | Да | `module.install` | Только root. Тело: `full_code`; проверяет SHA-256 и идентификатор пакета, сохраняет конфигурацию/активность, при сбое возвращает старые файлы и отключает модуль |

Ответы установки явно называют состояние установки: `ALREADY_INSTALLED` (409) — модуль зарегистрирован, `MODULE_DISCOVERED_LOCALLY` (409) — файлы модуля уже есть в CRM, но он не зарегистрирован (ставьте локальную копию: `POST /api/v1/modules/{code}/install`; удалённый установщик не пишет поверх существующего каталога), `MARKETPLACE_PACKAGE_MISMATCH` (502) — пакет маркетплейса объявляет другой код модуля, чем каталог, и `INVALID_PARAM` (400) — `full_code` не является кодом вида `<vendor>.<module>`.

### Ideas

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/ideas` | Список идей | Да | `idea.view` | Фильтры: `status`, `q` |
| POST | `/api/v1/ideas` | Создание идеи | Да | `idea.manage` | — |
| GET | `/api/v1/ideas/{public_id}` | Детали идеи | Да | `idea.view` | — |
| PATCH | `/api/v1/ideas/{public_id}` | Обновление идеи | Да | `idea.manage` | — |
| DELETE | `/api/v1/ideas/{public_id}` | Удаление идеи | Да | `idea.manage` | — |
| POST | `/api/v1/ideas/{public_id}/vote` | Голосование | Да | `idea.manage` | — |
| PATCH | `/api/v1/ideas/{public_id}/status` | Смена статуса | Да | `idea.manage` | — |
| POST | `/api/v1/ideas/{public_id}/reset-analysis` | Сброс AI-анализа | Да | `idea.manage` | — |
| GET | `/api/v1/ideas/{public_id}/analysis/status` | — | Да | `idea.view` | Статус шагов; у `running`-шага поле `is_stale` отмечает истёкший lease обработчика |
| POST | `/api/v1/ideas/queue/run-worker` | — | Да | `idea.manage` | Обработка очереди AI-анализа идей |
| POST | `/api/v1/ideas/{public_id}/analysis/run-async` | — | Да | `idea.manage` | Постановка AI-анализа в фоновую очередь |
| POST | `/api/v1/ideas/{public_id}/analysis/run-worker` | — | Да | `idea.manage` | Обработка шага AI-анализа |
| GET, DELETE | `/api/v1/ideas/{public_id}/debug-log` | Debug-лог | Да | `ai.admin` | — |
| GET | `/api/v1/ideas/{public_id}/questions` | Вопросы интервью | Да | `idea.view` | — |
| GET, POST, DELETE | `/api/v1/ideas/{public_id}/additional-questions` | Доп. вопросы | Да | `idea.manage` | — |
| GET, POST, DELETE | `/api/v1/ideas/{public_id}/gap-questions` | Gap-вопросы | Да | `idea.manage` | — |
| GET, POST, DELETE | `/api/v1/ideas/{public_id}/understanding-card` | Карточка понимания | Да | `idea.manage` | — |
| GET, POST, DELETE | `/api/v1/ideas/{public_id}/refined-card` | Уточнённая карточка | Да | `idea.manage` | — |
| GET, POST, DELETE | `/api/v1/ideas/{public_id}/potential` | Оценка потенциала | Да | `idea.manage` | — |
| GET, POST, DELETE | `/api/v1/ideas/{public_id}/risk-report` | Отчёт о рисках | Да | `idea.manage` | — |
| GET, POST, DELETE | `/api/v1/ideas/{public_id}/pitfalls` | Анализ pitfalls | Да | `idea.manage` | — |
| GET, POST, DELETE | `/api/v1/ideas/{public_id}/implementation-plan` | План реализации | Да | `idea.manage` | — |
| GET, POST, DELETE | `/api/v1/ideas/{public_id}/final-recommendation` | Финальная рекомендация | Да | `idea.manage` | — |
| GET, POST, DELETE | `/api/v1/ideas/{public_id}/suggested-tasks` | Предложенные задачи | Да | `idea.manage` | — |
| POST | `/api/v1/ideas/{public_id}/create-project-tasks` | Создание задач из идеи | Да | `idea.manage` | — |
| GET | `/api/v1/ideas/{public_id}/ai-iterations` | Итерации AI | Да | `idea.view` | — |
| POST, DELETE | `/api/v1/ideas/{public_id}/interview` | AI-интервью | Да | `idea.manage` | — |
| POST | `/api/v1/ideas/{public_id}/interview-answers` | Сохранение ответов | Да | `idea.manage` | — |
| POST | `/api/v1/ideas/{public_id}/comments` | Добавление комментария | Да | `idea.manage` | — |
| GET | `/api/v1/ideas/{public_id}/comments` | Комментарии идеи | Да | `idea.view` | — |

### Chat

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/chats` | Список чатов | Да | `chat.use` | — |
| POST | `/api/v1/chats` | Создание чата | Да | `chat.use` | — |
| GET | `/api/v1/chats/unread-count` | Непрочитанные сообщения | Да | `chat.use` | — |
| GET | `/api/v1/chats/{public_id}` | Детали чата | Да | `chat.use` | — |
| PATCH | `/api/v1/chats/{public_id}/settings` | Настройки чата | Да | `chat.use` | — |
| GET | `/api/v1/chats/{public_id}/participants` | Участники чата | Да | `chat.use` | — |
| GET | `/api/v1/chats/{public_id}/ai-run` | AI execution status and plan | Yes | `chat.use` | Participant and originating actor only; internal context never returned |
| POST | `/api/v1/chats/{public_id}/ai-run/step` | Advance, resume, confirm or cancel AI execution | Yes | `chat.use` | Body: `run_public_id`, `action` (`step`, `resume`, `confirm`, `cancel`), `confirmation_token` for confirm; one provider turn; persisted checkpoints and atomic lease |
| GET | `/api/v1/chats/{public_id}/messages` | Сообщения чата | Да | `chat.use` | Cursor-based |
| POST | `/api/v1/chats/{public_id}/messages` | Отправка сообщения | Да | `chat.use` | — |
| PATCH | `/api/v1/chats/{public_id}/messages/{message_public_id}` | Редактирование сообщения | Да | `chat.use` | Автор, в пределах 60 мин. История сохраняется; внешние пользователи (клиентский портал) могут редактировать только своё сообщение в чате `project_client`, в котором участвуют |
| DELETE | `/api/v1/chats/{public_id}/messages/{message_public_id}` | Удаление сообщения | Да | `chat.use` | Soft-delete; автор, в пределах 10 мин. Внешние пользователи могут удалять только своё сообщение в чате `project_client`, в котором участвуют |
| GET | `/api/v1/chats/{public_id}/messages/{message_public_id}/history` | История правок сообщения | Да | `chat.use` | Аудит-трейл |
| POST | `/api/v1/chats/{public_id}/attachments` | Загрузка вложения | Да | `chat.use` | `multipart/form-data` |
| GET | `/api/v1/chats/{public_id}/attachments/{file_public_id}/download` | Скачивание вложения | Да | `chat.use` | Binary |
| POST | `/api/v1/chats/{public_id}/read` | Отметить как прочитанный | Да | `chat.use` | — |
| POST | `/api/v1/chats/{public_id}/archive` | Архивация чата | Да | `chat.use` | — |
| POST | `/api/v1/chats/{public_id}/restore` | Восстановление чата | Да | `chat.use` | — |

### Module: Миграция из ActiveCollab (если установлен)

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/_module/crm.activecollab-migration/connections` | Список подключений | Да | `module.activecollab-migration.view` | — |
| POST | `/_module/crm.activecollab-migration/connections` | Создание подключения | Да | `module.activecollab-migration.manage`, `module.activecollab-migration.secret_manage` | — |
| GET | `/_module/crm.activecollab-migration/connections/{public_id}` | Детали подключения | Да | `module.activecollab-migration.view` | — |
| PATCH | `/_module/crm.activecollab-migration/connections/{public_id}` | Обновление подключения | Да | `module.activecollab-migration.manage`, `module.activecollab-migration.secret_manage` | — |
| DELETE | `/_module/crm.activecollab-migration/connections/{public_id}` | Удаление подключения | Да | `module.activecollab-migration.delete` | — |
| POST | `/_module/crm.activecollab-migration/connections/{public_id}/test` | Тест подключения | Да | `module.activecollab-migration.manage` | — |
| GET | `/_module/crm.activecollab-migration/connections/{public_id}/workspaces` | Список рабочих пространств | Да | `module.activecollab-migration.view` | — |
| POST | `/_module/crm.activecollab-migration/connections/{public_id}/discover` | Обнаружение данных | Да | `module.activecollab-migration.run` | — |
| GET | `/_module/crm.activecollab-migration/connections/{public_id}/user-mappings` | Маппинги пользователей | Да | `module.activecollab-migration.view` | — |
| PATCH | `/_module/crm.activecollab-migration/connections/{public_id}/user-mappings/{mapping_id}` | Обновление маппинга пользователя | Да | `module.activecollab-migration.manage` | — |
| GET | `/_module/crm.activecollab-migration/jobs` | Список задач миграции | Да | `module.activecollab-migration.view` | — |
| POST | `/_module/crm.activecollab-migration/jobs` | Создание задачи миграции | Да | `module.activecollab-migration.run`, `project.manage`, `task.manage`, `import.manage` | — |
| GET | `/_module/crm.activecollab-migration/jobs/{public_id}` | Детали задачи миграции | Да | `module.activecollab-migration.view` | — |
| POST | `/_module/crm.activecollab-migration/jobs/{public_id}/run` | Запуск задачи | Да | `module.activecollab-migration.run` | — |
| POST | `/_module/crm.activecollab-migration/jobs/{public_id}/pause` | Пауза задачи | Да | `module.activecollab-migration.run` | — |
| POST | `/_module/crm.activecollab-migration/jobs/{public_id}/resume` | Возобновление задачи | Да | `module.activecollab-migration.run` | — |
| POST | `/_module/crm.activecollab-migration/jobs/{public_id}/cancel` | Отмена задачи | Да | `module.activecollab-migration.run` | — |
| POST | `/_module/crm.activecollab-migration/jobs/{public_id}/retry-failed` | Повтор неудачных элементов | Да | `module.activecollab-migration.run` | — |
| POST | `/_module/crm.activecollab-migration/jobs/{public_id}/rollback` | Откат задачи | Да | `module.activecollab-migration.delete` | — |
| GET | `/_module/crm.activecollab-migration/jobs/{public_id}/items` | Элементы задачи | Да | `module.activecollab-migration.view` | — |
| GET | `/_module/crm.activecollab-migration/jobs/{public_id}/logs` | Логи задачи | Да | `module.activecollab-migration.view` | — |
| GET | `/_module/crm.activecollab-migration/jobs/{public_id}/report` | Отчёт задачи | Да | `module.activecollab-migration.report_view` | — |

### Module: Миграция из Asana (если установлен)

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/_module/crm.asana-migration/connections` | Список подключений | Да | `module.asana-migration.view` | — |
| POST | `/_module/crm.asana-migration/connections` | Создание подключения | Да | `module.asana-migration.manage`, `module.asana-migration.secret_manage` | — |
| GET | `/_module/crm.asana-migration/connections/{public_id}` | Детали подключения | Да | `module.asana-migration.view` | — |
| PATCH | `/_module/crm.asana-migration/connections/{public_id}` | Обновление подключения | Да | `module.asana-migration.manage`, `module.asana-migration.secret_manage` | — |
| DELETE | `/_module/crm.asana-migration/connections/{public_id}` | Удаление подключения | Да | `module.asana-migration.delete` | — |
| POST | `/_module/crm.asana-migration/connections/{public_id}/test` | Тест подключения | Да | `module.asana-migration.manage` | — |
| GET | `/_module/crm.asana-migration/connections/{public_id}/workspaces` | Список рабочих пространств | Да | `module.asana-migration.view` | — |
| POST | `/_module/crm.asana-migration/connections/{public_id}/discover` | Обнаружение данных | Да | `module.asana-migration.run` | — |
| GET | `/_module/crm.asana-migration/connections/{public_id}/user-mappings` | Маппинги пользователей | Да | `module.asana-migration.view` | — |
| PATCH | `/_module/crm.asana-migration/connections/{public_id}/user-mappings/{mapping_id}` | Обновление маппинга пользователя | Да | `module.asana-migration.manage` | — |
| GET | `/_module/crm.asana-migration/jobs` | Список задач миграции | Да | `module.asana-migration.view` | — |
| POST | `/_module/crm.asana-migration/jobs` | Создание задачи миграции | Да | `module.asana-migration.run`, `project.manage`, `task.manage`, `import.manage` | — |
| GET | `/_module/crm.asana-migration/jobs/{public_id}` | Детали задачи миграции | Да | `module.asana-migration.view` | — |
| POST | `/_module/crm.asana-migration/jobs/{public_id}/run` | Запуск задачи | Да | `module.asana-migration.run` | — |
| POST | `/_module/crm.asana-migration/jobs/{public_id}/pause` | Пауза задачи | Да | `module.asana-migration.run` | — |
| POST | `/_module/crm.asana-migration/jobs/{public_id}/resume` | Возобновление задачи | Да | `module.asana-migration.run` | — |
| POST | `/_module/crm.asana-migration/jobs/{public_id}/cancel` | Отмена задачи | Да | `module.asana-migration.run` | — |
| POST | `/_module/crm.asana-migration/jobs/{public_id}/retry-failed` | Повтор неудачных элементов | Да | `module.asana-migration.run` | — |
| POST | `/_module/crm.asana-migration/jobs/{public_id}/rollback` | Откат задачи | Да | `module.asana-migration.delete` | — |
| GET | `/_module/crm.asana-migration/jobs/{public_id}/items` | Элементы задачи | Да | `module.asana-migration.view` | — |
| GET | `/_module/crm.asana-migration/jobs/{public_id}/logs` | Логи задачи | Да | `module.asana-migration.view` | — |
| GET | `/_module/crm.asana-migration/jobs/{public_id}/report` | Отчёт задачи | Да | `module.asana-migration.report_view` | — |

### Module: Миграция из Битрикс24 (если установлен)

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/_module/crm.bitrix24-migration/connections` | Список подключений | Да | `module.bitrix24-migration.view` | — |
| POST | `/_module/crm.bitrix24-migration/connections` | Создание подключения | Да | `module.bitrix24-migration.manage`, `module.bitrix24-migration.secret_manage` | — |
| GET | `/_module/crm.bitrix24-migration/connections/{public_id}` | Детали подключения | Да | `module.bitrix24-migration.view` | — |
| PATCH | `/_module/crm.bitrix24-migration/connections/{public_id}` | Обновление подключения | Да | `module.bitrix24-migration.manage`, `module.bitrix24-migration.secret_manage` | — |
| DELETE | `/_module/crm.bitrix24-migration/connections/{public_id}` | Удаление подключения | Да | `module.bitrix24-migration.delete` | — |
| POST | `/_module/crm.bitrix24-migration/connections/{public_id}/test` | Тест подключения | Да | `module.bitrix24-migration.manage` | — |
| POST | `/_module/crm.bitrix24-migration/connections/{public_id}/discover` | Обнаружение данных | Да | `module.bitrix24-migration.run` | — |
| GET | `/_module/crm.bitrix24-migration/connections/{public_id}/user-mappings` | Маппинги пользователей | Да | `module.bitrix24-migration.view` | — |
| PATCH | `/_module/crm.bitrix24-migration/connections/{public_id}/user-mappings/{mapping_id}` | Обновление маппинга пользователя | Да | `module.bitrix24-migration.manage` | — |
| GET | `/_module/crm.bitrix24-migration/jobs` | Список задач миграции | Да | `module.bitrix24-migration.view` | — |
| POST | `/_module/crm.bitrix24-migration/jobs` | Создание задачи миграции | Да | `module.bitrix24-migration.run` | — |
| GET | `/_module/crm.bitrix24-migration/jobs/{public_id}` | Детали задачи миграции | Да | `module.bitrix24-migration.view` | — |
| POST | `/_module/crm.bitrix24-migration/jobs/{public_id}/run` | Запуск задачи | Да | `module.bitrix24-migration.run` | — |
| POST | `/_module/crm.bitrix24-migration/jobs/{public_id}/pause` | Пауза задачи | Да | `module.bitrix24-migration.run` | — |
| POST | `/_module/crm.bitrix24-migration/jobs/{public_id}/resume` | Возобновление задачи | Да | `module.bitrix24-migration.run` | — |
| POST | `/_module/crm.bitrix24-migration/jobs/{public_id}/cancel` | Отмена задачи | Да | `module.bitrix24-migration.run` | — |
| POST | `/_module/crm.bitrix24-migration/jobs/{public_id}/retry-failed` | Повтор неудачных элементов | Да | `module.bitrix24-migration.run` | — |
| POST | `/_module/crm.bitrix24-migration/jobs/{public_id}/rollback` | Откат задачи | Да | `module.bitrix24-migration.delete` | — |
| GET | `/_module/crm.bitrix24-migration/jobs/{public_id}/items` | Элементы задачи | Да | `module.bitrix24-migration.view` | — |
| GET | `/_module/crm.bitrix24-migration/jobs/{public_id}/logs` | Логи задачи | Да | `module.bitrix24-migration.view` | — |
| GET | `/_module/crm.bitrix24-migration/jobs/{public_id}/report` | Отчёт задачи | Да | `module.bitrix24-migration.report_view` | — |

### Module: Миграция из ClickUp (если установлен)

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| POST | `/_module/crm.clickup-migration/oauth/authorize-url` | OAuth URL авторизации | Да | `module.clickup-migration.manage`, `module.clickup-migration.secret_manage` | — |
| POST | `/_module/crm.clickup-migration/oauth/exchange` | Обмен OAuth-кода | Да | `module.clickup-migration.manage`, `module.clickup-migration.secret_manage` | — |
| GET | `/_module/crm.clickup-migration/connections` | Список подключений | Да | `module.clickup-migration.view` | — |
| POST | `/_module/crm.clickup-migration/connections` | Создание подключения | Да | `module.clickup-migration.manage`, `module.clickup-migration.secret_manage` | — |
| GET | `/_module/crm.clickup-migration/connections/{public_id}` | Детали подключения | Да | `module.clickup-migration.view` | — |
| PATCH | `/_module/crm.clickup-migration/connections/{public_id}` | Обновление подключения | Да | `module.clickup-migration.manage`, `module.clickup-migration.secret_manage` | — |
| DELETE | `/_module/crm.clickup-migration/connections/{public_id}` | Удаление подключения | Да | `module.clickup-migration.delete` | — |
| POST | `/_module/crm.clickup-migration/connections/{public_id}/test` | Тест подключения | Да | `module.clickup-migration.manage` | — |
| GET | `/_module/crm.clickup-migration/connections/{public_id}/projects` | Обнаружение данных | Да | `module.clickup-migration.view` | — |
| GET | `/_module/crm.clickup-migration/connections/{public_id}/user-mappings` | Маппинги пользователей | Да | `module.clickup-migration.view` | — |
| PATCH | `/_module/crm.clickup-migration/connections/{public_id}/user-mappings/{mapping_id}` | Обновление маппинга пользователя | Да | `module.clickup-migration.manage` | — |
| GET | `/_module/crm.clickup-migration/jobs` | Список задач миграции | Да | `module.clickup-migration.view` | — |
| POST | `/_module/crm.clickup-migration/jobs` | Создание задачи миграции | Да | `module.clickup-migration.run`, `project.manage`, `task.manage`, `import.manage` | — |
| GET | `/_module/crm.clickup-migration/jobs/{public_id}` | Детали задачи миграции | Да | `module.clickup-migration.view` | — |
| POST | `/_module/crm.clickup-migration/jobs/{public_id}/run` | Запуск задачи | Да | `module.clickup-migration.run` | — |
| POST | `/_module/crm.clickup-migration/jobs/{public_id}/pause` | Пауза задачи | Да | `module.clickup-migration.run` | — |
| POST | `/_module/crm.clickup-migration/jobs/{public_id}/resume` | Возобновление задачи | Да | `module.clickup-migration.run` | — |
| POST | `/_module/crm.clickup-migration/jobs/{public_id}/cancel` | Отмена задачи | Да | `module.clickup-migration.run` | — |
| POST | `/_module/crm.clickup-migration/jobs/{public_id}/retry-failed` | Повтор неудачных элементов | Да | `module.clickup-migration.run` | — |
| POST | `/_module/crm.clickup-migration/jobs/{public_id}/rollback` | Откат задачи | Да | `module.clickup-migration.delete` | — |
| GET | `/_module/crm.clickup-migration/jobs/{public_id}/items` | Элементы задачи | Да | `module.clickup-migration.view` | — |
| GET | `/_module/crm.clickup-migration/jobs/{public_id}/logs` | Логи задачи | Да | `module.clickup-migration.view` | — |
| GET | `/_module/crm.clickup-migration/jobs/{public_id}/report` | Отчёт задачи | Да | `module.clickup-migration.report_view` | — |

### Module: Миграция из Confluence (если установлен)

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/_module/crm.confluence-migration/connections` | Список подключений | Да | — | — |
| POST | `/_module/crm.confluence-migration/connections` | Создание подключения | Да | `module.confluence-migration.manage`, `module.confluence-migration.secret_manage` | — |
| GET | `/_module/crm.confluence-migration/connections/{public_id}` | Детали подключения | Да | — | — |
| PATCH | `/_module/crm.confluence-migration/connections/{public_id}` | Обновление подключения | Да | `module.confluence-migration.manage`, `module.confluence-migration.secret_manage` | — |
| DELETE | `/_module/crm.confluence-migration/connections/{public_id}` | Удаление подключения | Да | `module.confluence-migration.delete` | — |
| POST | `/_module/crm.confluence-migration/connections/{public_id}/test` | Тест подключения | Да | `module.confluence-migration.manage` | — |
| POST | `/_module/crm.confluence-migration/connections/{public_id}/discover` | Обнаружение пространств | Да | `module.confluence-migration.run` | — |
| GET | `/_module/crm.confluence-migration/jobs` | Список задач миграции | Да | — | — |
| POST | `/_module/crm.confluence-migration/jobs` | Создание задачи миграции | Да | `module.confluence-migration.run`, `knowledge.import`, `knowledge.create`, `knowledge.edit`, `knowledge.publish` | — |
| GET | `/_module/crm.confluence-migration/jobs/{public_id}` | Детали задачи миграции | Да | — | — |
| POST | `/_module/crm.confluence-migration/jobs/{public_id}/start` | Запуск задачи | Да | `module.confluence-migration.run` | — |
| POST | `/_module/crm.confluence-migration/jobs/{public_id}/pause` | Пауза задачи | Да | `module.confluence-migration.run` | — |
| POST | `/_module/crm.confluence-migration/jobs/{public_id}/resume` | Возобновление задачи | Да | `module.confluence-migration.run` | — |
| POST | `/_module/crm.confluence-migration/jobs/{public_id}/cancel` | Отмена задачи | Да | `module.confluence-migration.run` | — |
| POST | `/_module/crm.confluence-migration/jobs/{public_id}/retry-failed` | Повтор неудачных элементов | Да | `module.confluence-migration.run` | — |
| GET | `/_module/crm.confluence-migration/jobs/{public_id}/items` | Элементы задачи | Да | — | — |
| GET | `/_module/crm.confluence-migration/jobs/{public_id}/logs` | Логи задачи | Да | — | — |
| GET | `/_module/crm.confluence-migration/jobs/{public_id}/report` | Отчёт задачи | Да | — | — |
| GET | `/_module/crm.confluence-migration/jobs/{public_id}/unresolved-links` | Неразрешённые ссылки | Да | — | — |
| GET | `/_module/crm.confluence-migration/jobs/{public_id}/unsupported-macros` | Неподдерживаемые макросы | Да | — | — |
| GET | `/_module/crm.confluence-migration/jobs/{public_id}/download-report` | Скачивание отчёта | Да | — | — |
| GET | `/_module/crm.confluence-migration/connections/{public_id}/user-mappings` | Маппинги пользователей | Да | — | — |
| PATCH | `/_module/crm.confluence-migration/connections/{public_id}/user-mappings/{mapping_id}` | Обновление маппинга пользователя | Да | `module.confluence-migration.manage` | — |
| GET | `/_module/crm.confluence-migration/connections/{public_id}/group-mappings` | Маппинги групп | Да | — | — |
| PATCH | `/_module/crm.confluence-migration/connections/{public_id}/group-mappings/{mapping_id}` | Обновление маппинга группы | Да | `module.confluence-migration.manage` | — |
| GET | `/_module/crm.confluence-migration/settings` | Настройки модуля | Да | — | — |
| PATCH | `/_module/crm.confluence-migration/settings` | Обновление настроек | Да | `module.confluence-migration.manage` | — |

### Module: Диаграммы draw.io (если установлен)

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/_module/crm.drawio/diagrams` | Список диаграмм | Да | `module.drawio.view` | — |
| POST | `/_module/crm.drawio/diagrams` | Создание диаграммы | Да | `module.drawio.manage` | — |
| GET | `/_module/crm.drawio/diagrams/{public_id}` | Детали диаграммы | Да | `module.drawio.view` | — |
| PATCH | `/_module/crm.drawio/diagrams/{public_id}` | Обновление диаграммы | Да | `module.drawio.manage` | — |
| DELETE | `/_module/crm.drawio/diagrams/{public_id}` | Удаление диаграммы | Да | `module.drawio.manage` | — |

### Module: E-commerce gateway (если установлен)

Приём данных от витрин аутентифицируется HMAC-SHA256-подписью на секрете витрины, а не Bearer-токеном пользователя, поэтому маршруты приёма публичны на уровне роутера и проверяются внутри модуля.

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/_module/crm.ecommerce-gateway/v1/ping` | Проверка связи | Нет | — | Подпись витрины |
| POST | `/_module/crm.ecommerce-gateway/v1/orders` | Приём заказа | Нет | — | Подпись витрины; идемпотентно (201 / 200 при повторе) |
| POST | `/_module/crm.ecommerce-gateway/v1/quick-orders` | Приём покупки в 1 клик | Нет | — | Подпись витрины; идемпотентно |
| POST | `/_module/crm.ecommerce-gateway/v1/callbacks` | Приём заявки на обратный звонок | Нет | — | Подпись витрины; идемпотентно |
| POST | `/_module/crm.ecommerce-gateway/v1/feedback` | Приём обращения из формы связи | Нет | — | Подпись витрины; идемпотентно |
| POST | `/_module/crm.ecommerce-gateway/v1/forms` | Приём произвольной формы / лида | Нет | — | Подпись витрины; идемпотентно |
| POST | `/_module/crm.ecommerce-gateway/v1/stock` | Приём партии остатков (встречная сторона `syncStock` коннекторов) | Нет | — | Подпись витрины; до 500 строк; идемпотентность по `{store_key}:stock:{sku}` |
| GET | `/_module/crm.ecommerce-gateway/v1/stores` | Список витрин | Да | `module.ecommerce-gateway.view` | — |
| POST | `/_module/crm.ecommerce-gateway/v1/stores` | Создание витрины | Да | `module.ecommerce-gateway.manage`, `module.ecommerce-gateway.secret_manage` | Секрет выдаётся один раз |
| GET | `/_module/crm.ecommerce-gateway/v1/stores/{public_id}` | Детали витрины | Да | `module.ecommerce-gateway.view` | — |
| PATCH | `/_module/crm.ecommerce-gateway/v1/stores/{public_id}` | Обновление витрины | Да | `module.ecommerce-gateway.manage` | — |
| DELETE | `/_module/crm.ecommerce-gateway/v1/stores/{public_id}` | Удаление витрины | Да | `module.ecommerce-gateway.manage` | Мягкое удаление |
| POST | `/_module/crm.ecommerce-gateway/v1/stores/{public_id}/rotate-secret` | Ротация секрета витрины | Да | `module.ecommerce-gateway.manage`, `module.ecommerce-gateway.secret_manage` | Grace-период 1 час |
| GET | `/_module/crm.ecommerce-gateway/v1/stores/{public_id}/status-mappings` | Маппинг статусов витрины | Да | `module.ecommerce-gateway.view` | — |
| PUT | `/_module/crm.ecommerce-gateway/v1/stores/{public_id}/status-mappings` | Сохранение маппинга статусов | Да | `module.ecommerce-gateway.manage` | — |
| GET | `/_module/crm.ecommerce-gateway/v1/stores/{public_id}/sync-log` | Журнал синхронизации и Outbox | Да | `module.ecommerce-gateway.view` | — |
| POST | `/_module/crm.ecommerce-gateway/v1/stores/{public_id}/sync-log/{log_id}/retry` | Ручной повтор пакета синхронизации | Да | `module.ecommerce-gateway.manage` | — |
| POST | `/_module/crm.ecommerce-gateway/v1/stores/{public_id}/ping-test` | Проверка связи с витриной (Ping) | Да | `module.ecommerce-gateway.manage` | — |

### Module: GitHub (если установлен)

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/_module/crm.github-integration/connections` | Список подключений | Да | `module.github-integration.view` | — |
| POST | `/_module/crm.github-integration/connections` | Создание подключения | Да | `module.github-integration.manage`, `module.github-integration.secret_manage` | — |
| PATCH | `/_module/crm.github-integration/connections/{public_id}` | Обновление подключения | Да | `module.github-integration.manage` | — |
| DELETE | `/_module/crm.github-integration/connections/{public_id}` | Удаление подключения | Да | `module.github-integration.manage` | — |
| POST | `/_module/crm.github-integration/connections/{public_id}/test` | Тест подключения | Да | `module.github-integration.manage` | — |
| POST | `/_module/crm.github-integration/connections/{public_id}/discover` | Обнаружение репозиториев | Да | `module.github-integration.manage` | — |
| GET | `/_module/crm.github-integration/links` | Список связей с репозиториями | Да | `module.github-integration.view` | — |
| POST | `/_module/crm.github-integration/links` | Создание связи с репозиторием | Да | `module.github-integration.manage`, `project.manage`, `task.manage` | — |
| DELETE | `/_module/crm.github-integration/links/{public_id}` | Удаление связи | Да | `module.github-integration.manage` | — |
| POST | `/_module/crm.github-integration/links/{public_id}/sync` | Синхронизация сейчас | Да | `module.github-integration.run`, `project.manage`, `task.manage` | — |
| GET | `/_module/crm.github-integration/links/{public_id}/logs` | Логи связи | Да | `module.github-integration.view` | — |
| POST | `/_module/crm.github-integration/webhook/{public_id}` | Входящий вебхук | Нет | — | HMAC-проверка |

### Module: GitLab (если установлен)

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/_module/crm.gitlab-integration/connections` | Список подключений | Да | `module.gitlab-integration.view` | — |
| POST | `/_module/crm.gitlab-integration/connections` | Создание подключения | Да | `module.gitlab-integration.manage`, `module.gitlab-integration.secret_manage` | — |
| PATCH | `/_module/crm.gitlab-integration/connections/{public_id}` | Обновление подключения | Да | `module.gitlab-integration.manage` | — |
| DELETE | `/_module/crm.gitlab-integration/connections/{public_id}` | Удаление подключения | Да | `module.gitlab-integration.manage` | — |
| POST | `/_module/crm.gitlab-integration/connections/{public_id}/test` | Тест подключения | Да | `module.gitlab-integration.manage` | — |
| POST | `/_module/crm.gitlab-integration/connections/{public_id}/discover` | Обнаружение проектов | Да | `module.gitlab-integration.manage` | — |
| GET | `/_module/crm.gitlab-integration/links` | Список связей с проектами | Да | `module.gitlab-integration.view` | — |
| POST | `/_module/crm.gitlab-integration/links` | Создание связи с проектом | Да | `module.gitlab-integration.manage`, `project.manage`, `task.manage` | — |
| DELETE | `/_module/crm.gitlab-integration/links/{public_id}` | Удаление связи | Да | `module.gitlab-integration.manage` | — |
| POST | `/_module/crm.gitlab-integration/links/{public_id}/sync` | Синхронизация сейчас | Да | `module.gitlab-integration.run`, `project.manage`, `task.manage` | — |
| GET | `/_module/crm.gitlab-integration/links/{public_id}/logs` | Логи связи | Да | `module.gitlab-integration.view` | — |
| POST | `/_module/crm.gitlab-integration/webhook/{public_id}` | Входящий вебхук | Нет | — | Проверка токена |

### Module: Google Calendar (если установлен)

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| POST | `/_module/crm.google-calendar/oauth/start` | OAuth-старт | Да | `module.google-calendar.manage` | — |
| GET | `/_module/crm.google-calendar/oauth/callback` | OAuth-callback | Да | `module.google-calendar.manage` | — |
| GET | `/_module/crm.google-calendar/connections` | Список подключений | Да | `module.google-calendar.view` | — |
| PUT | `/_module/crm.google-calendar/credentials` | Сохранение credentials | Да | `module.google-calendar.manage` | — |
| DELETE | `/_module/crm.google-calendar/credentials` | Удаление credentials | Да | `module.google-calendar.manage` | — |
| DELETE | `/_module/crm.google-calendar/connections/{public_id}` | Отключение | Да | `module.google-calendar.manage` | — |
| POST | `/_module/crm.google-calendar/connections/{public_id}/test` | Тест подключения | Да | `module.google-calendar.manage` | — |
| POST | `/_module/crm.google-calendar/connections/{public_id}/sync` | Синхронизация | Да | `module.google-calendar.sync` | — |
| PATCH | `/_module/crm.google-calendar/calendars/{public_id}` | Обновление календаря | Да | `module.google-calendar.manage` | — |
| POST | `/_module/crm.google-calendar/webhook` | Приём webhook | Нет | — | — |

### Module: Миграция из Jira (если установлен)

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/_module/crm.jira-migration/connections` | Список подключений | Да | — | — |
| POST | `/_module/crm.jira-migration/connections` | Создание подключения | Да | `module.jira-migration.manage`, `module.jira-migration.secret_manage` | — |
| GET | `/_module/crm.jira-migration/connections/{public_id}` | Детали подключения | Да | — | — |
| PATCH | `/_module/crm.jira-migration/connections/{public_id}` | Обновление подключения | Да | `module.jira-migration.manage`, `module.jira-migration.secret_manage` | — |
| DELETE | `/_module/crm.jira-migration/connections/{public_id}` | Удаление подключения | Да | `module.jira-migration.delete` | — |
| POST | `/_module/crm.jira-migration/connections/{public_id}/test` | Тест подключения | Да | `module.jira-migration.manage` | — |
| POST | `/_module/crm.jira-migration/discover` | Обнаружение данных | Да | `module.jira-migration.view` | — |
| POST | `/_module/crm.jira-migration/dry-run` | Dry-run миграции | Да | `module.jira-migration.run` | — |
| GET | `/_module/crm.jira-migration/jobs` | Список задач миграции | Да | — | — |
| POST | `/_module/crm.jira-migration/jobs` | Создание задачи миграции | Да | `module.jira-migration.run` | — |
| GET | `/_module/crm.jira-migration/jobs/{public_id}` | Детали задачи миграции | Да | — | — |
| POST | `/_module/crm.jira-migration/jobs/{public_id}/run` | Запуск задачи | Да | `module.jira-migration.run` | — |
| POST | `/_module/crm.jira-migration/jobs/{public_id}/pause` | Пауза задачи | Да | `module.jira-migration.run` | — |
| POST | `/_module/crm.jira-migration/jobs/{public_id}/cancel` | Отмена задачи | Да | `module.jira-migration.run` | — |
| POST | `/_module/crm.jira-migration/jobs/{public_id}/retry-failed` | Повтор неудачных элементов | Да | `module.jira-migration.run` | — |
| GET | `/_module/crm.jira-migration/jobs/{public_id}/items` | Элементы задачи | Да | — | — |
| GET | `/_module/crm.jira-migration/jobs/{public_id}/logs` | Логи задачи | Да | — | — |
| GET | `/_module/crm.jira-migration/jobs/{public_id}/report` | Отчёт задачи | Да | — | — |
| GET | `/_module/crm.jira-migration/mappings` | Маппинги | Да | — | — |
| POST | `/_module/crm.jira-migration/mappings/discover` | Обнаружение маппингов | Да | `module.jira-migration.manage` | — |
| PATCH | `/_module/crm.jira-migration/mappings/{public_id}` | Обновление маппинга | Да | `module.jira-migration.manage` | — |
| GET | `/_module/crm.jira-migration/unresolved` | Неразрешённые элементы | Да | — | — |

### Module: Миграция из Kaiten (если установлен)

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/_module/crm.kaiten-migration/connections` | Список подключений | Да | `module.kaiten-migration.view` | — |
| POST | `/_module/crm.kaiten-migration/connections` | Создание подключения | Да | `module.kaiten-migration.manage`, `module.kaiten-migration.secret_manage` | — |
| GET | `/_module/crm.kaiten-migration/connections/{public_id}` | Детали подключения | Да | `module.kaiten-migration.view` | — |
| PATCH | `/_module/crm.kaiten-migration/connections/{public_id}` | Обновление подключения | Да | `module.kaiten-migration.manage`, `module.kaiten-migration.secret_manage` | — |
| DELETE | `/_module/crm.kaiten-migration/connections/{public_id}` | Удаление подключения | Да | `module.kaiten-migration.delete` | — |
| POST | `/_module/crm.kaiten-migration/connections/{public_id}/test` | Тест подключения | Да | `module.kaiten-migration.manage` | — |
| GET | `/_module/crm.kaiten-migration/connections/{public_id}/spaces` | Список пространств | Да | `module.kaiten-migration.view` | — |
| GET | `/_module/crm.kaiten-migration/connections/{public_id}/workspaces` | Список рабочих пространств | Да | `module.kaiten-migration.view` | — |
| POST | `/_module/crm.kaiten-migration/connections/{public_id}/discover` | Обнаружение данных | Да | `module.kaiten-migration.run` | — |
| GET | `/_module/crm.kaiten-migration/connections/{public_id}/user-mappings` | Маппинги пользователей | Да | `module.kaiten-migration.view` | — |
| PATCH | `/_module/crm.kaiten-migration/connections/{public_id}/user-mappings/{mapping_id}` | Обновление маппинга пользователя | Да | `module.kaiten-migration.manage` | — |
| GET | `/_module/crm.kaiten-migration/jobs` | Список задач миграции | Да | `module.kaiten-migration.view` | — |
| POST | `/_module/crm.kaiten-migration/jobs` | Создание задачи миграции | Да | `module.kaiten-migration.run`, `project.manage`, `task.manage`, `import.manage` | — |
| GET | `/_module/crm.kaiten-migration/jobs/{public_id}` | Детали задачи миграции | Да | `module.kaiten-migration.view` | — |
| POST | `/_module/crm.kaiten-migration/jobs/{public_id}/run` | Запуск задачи | Да | `module.kaiten-migration.run` | — |
| POST | `/_module/crm.kaiten-migration/jobs/{public_id}/pause` | Пауза задачи | Да | `module.kaiten-migration.run` | — |
| POST | `/_module/crm.kaiten-migration/jobs/{public_id}/resume` | Возобновление задачи | Да | `module.kaiten-migration.run` | — |
| POST | `/_module/crm.kaiten-migration/jobs/{public_id}/cancel` | Отмена задачи | Да | `module.kaiten-migration.run` | — |
| POST | `/_module/crm.kaiten-migration/jobs/{public_id}/retry-failed` | Повтор неудачных элементов | Да | `module.kaiten-migration.run` | — |
| POST | `/_module/crm.kaiten-migration/jobs/{public_id}/rollback` | Откат задачи | Да | `module.kaiten-migration.delete` | — |
| GET | `/_module/crm.kaiten-migration/jobs/{public_id}/items` | Элементы задачи | Да | `module.kaiten-migration.view` | — |
| GET | `/_module/crm.kaiten-migration/jobs/{public_id}/logs` | Логи задачи | Да | `module.kaiten-migration.view` | — |
| GET | `/_module/crm.kaiten-migration/jobs/{public_id}/report` | Отчёт задачи | Да | `module.kaiten-migration.report_view` | — |

### Module: Миграция из Linear (если установлен)

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/_module/crm.linear-migration/connections` | Список подключений | Да | `module.linear-migration.view` | — |
| POST | `/_module/crm.linear-migration/connections` | Создание подключения | Да | `module.linear-migration.manage`, `module.linear-migration.secret_manage` | — |
| GET | `/_module/crm.linear-migration/connections/{public_id}` | Детали подключения | Да | `module.linear-migration.view` | — |
| PATCH | `/_module/crm.linear-migration/connections/{public_id}` | Обновление подключения | Да | `module.linear-migration.manage` | — |
| DELETE | `/_module/crm.linear-migration/connections/{public_id}` | Удаление подключения | Да | `module.linear-migration.delete` | — |
| POST | `/_module/crm.linear-migration/connections/{public_id}/test` | Тест подключения | Да | `module.linear-migration.manage` | — |
| POST | `/_module/crm.linear-migration/connections/{public_id}/discover` | Обнаружение данных | Да | `module.linear-migration.run` | — |
| GET | `/_module/crm.linear-migration/jobs` | Список задач миграции | Да | `module.linear-migration.view` | — |
| POST | `/_module/crm.linear-migration/jobs` | Создание задачи миграции | Да | `module.linear-migration.run`, `project.manage`, `task.manage` | — |
| GET | `/_module/crm.linear-migration/jobs/{public_id}` | Детали задачи | Да | `module.linear-migration.view` | — |
| POST | `/_module/crm.linear-migration/jobs/{public_id}/run` | Запуск задачи | Да | `module.linear-migration.run`, `project.manage`, `task.manage` | — |
| GET | `/_module/crm.linear-migration/jobs/{public_id}/items` | Элементы задачи | Да | `module.linear-migration.view` | — |
| GET | `/_module/crm.linear-migration/jobs/{public_id}/logs` | Логи задачи | Да | `module.linear-migration.view` | — |

### Module: Миграция из Notion (если установлен)

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/_module/crm.notion-migration/connections` | Список подключений | Да | — | — |
| POST | `/_module/crm.notion-migration/connections` | Создание подключения | Да | `module.notion-migration.manage`, `module.notion-migration.secret_manage` | — |
| GET | `/_module/crm.notion-migration/connections/{public_id}` | Детали подключения | Да | — | — |
| PATCH | `/_module/crm.notion-migration/connections/{public_id}` | Обновление подключения | Да | `module.notion-migration.manage`, `module.notion-migration.secret_manage` | — |
| DELETE | `/_module/crm.notion-migration/connections/{public_id}` | Удаление подключения | Да | `module.notion-migration.delete` | — |
| POST | `/_module/crm.notion-migration/connections/{public_id}/test` | Тест подключения | Да | `module.notion-migration.manage` | — |
| POST | `/_module/crm.notion-migration/connections/{public_id}/discover` | Обнаружение объектов | Да | `module.notion-migration.run` | — |
| GET | `/_module/crm.notion-migration/jobs` | Список задач миграции | Да | — | — |
| POST | `/_module/crm.notion-migration/jobs` | Создание задачи миграции | Да | `module.notion-migration.run`, `knowledge.import`, `knowledge.create`, `knowledge.edit`, `knowledge.publish` | — |
| GET | `/_module/crm.notion-migration/jobs/{public_id}` | Детали задачи | Да | — | — |
| POST | `/_module/crm.notion-migration/jobs/{public_id}/start` | Запуск задачи | Да | `module.notion-migration.run` | — |
| POST | `/_module/crm.notion-migration/jobs/{public_id}/pause` | Пауза задачи | Да | `module.notion-migration.run` | — |
| POST | `/_module/crm.notion-migration/jobs/{public_id}/resume` | Возобновление задачи | Да | `module.notion-migration.run` | — |
| POST | `/_module/crm.notion-migration/jobs/{public_id}/cancel` | Отмена задачи | Да | `module.notion-migration.run` | — |
| POST | `/_module/crm.notion-migration/jobs/{public_id}/retry-failed` | Повтор неудачных элементов | Да | `module.notion-migration.run` | — |
| GET | `/_module/crm.notion-migration/jobs/{public_id}/items` | Элементы задачи | Да | — | — |
| GET | `/_module/crm.notion-migration/jobs/{public_id}/logs` | Логи задачи | Да | — | — |
| GET | `/_module/crm.notion-migration/jobs/{public_id}/report` | Отчёт задачи | Да | — | — |
| GET | `/_module/crm.notion-migration/jobs/{public_id}/download-report` | Скачивание отчёта | Да | — | — |
| GET | `/_module/crm.notion-migration/connections/{public_id}/user-mappings` | Маппинги пользователей | Да | — | — |
| PATCH | `/_module/crm.notion-migration/connections/{public_id}/user-mappings/{mapping_id}` | Обновление маппинга | Да | `module.notion-migration.manage` | — |
| GET | `/_module/crm.notion-migration/settings` | Настройки модуля | Да | — | — |
| PATCH | `/_module/crm.notion-migration/settings` | Обновление настроек | Да | `module.notion-migration.manage` | — |

### Module: Raycast (если установлен)

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/_module/crm.raycast/config` | Конфигурация MCP-подключения | Да | `module.raycast.view` | — |

### Module: Миграция из Shtab.app (если установлен)

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/_module/crm.shtab-migration/connections` | Список подключений | Да | `module.shtab-migration.view` | — |
| POST | `/_module/crm.shtab-migration/connections` | Создание подключения | Да | `module.shtab-migration.manage` | — |
| GET | `/_module/crm.shtab-migration/connections/{public_id}` | Детали подключения | Да | `module.shtab-migration.view` | — |
| GET | `/_module/crm.shtab-migration/connections/{public_id}/test` | Тест подключения | Да | `module.shtab-migration.view` | — |
| GET | `/_module/crm.shtab-migration/connections/{public_id}/user-mappings` | Маппинги пользователей | Да | `module.shtab-migration.view` | — |
| GET | `/_module/crm.shtab-migration/connections/{public_id}/crm-users` | CRM-пользователи | Да | `module.shtab-migration.view` | — |
| PATCH | `/_module/crm.shtab-migration/connections/{public_id}/user-mappings/{mapping_id}` | Обновление маппинга пользователя | Да | `module.shtab-migration.manage` | — |
| DELETE | `/_module/crm.shtab-migration/connections/{public_id}` | Удаление подключения | Да | `module.shtab-migration.delete` | — |
| GET | `/_module/crm.shtab-migration/jobs` | Список задач миграции | Да | `module.shtab-migration.view` | — |
| POST | `/_module/crm.shtab-migration/jobs` | Создание задачи миграции | Да | `module.shtab-migration.run`, `project.manage`, `task.manage`, `import.manage` | — |
| GET | `/_module/crm.shtab-migration/jobs/{public_id}` | Детали задачи миграции | Да | `module.shtab-migration.view` | — |
| POST | `/_module/crm.shtab-migration/jobs/{public_id}/run` | Запуск задачи | Да | `module.shtab-migration.run` | — |
| POST | `/_module/crm.shtab-migration/jobs/{public_id}/pause` | Пауза задачи | Да | `module.shtab-migration.run` | — |
| POST | `/_module/crm.shtab-migration/jobs/{public_id}/cancel` | Отмена задачи | Да | `module.shtab-migration.run` | — |
| POST | `/_module/crm.shtab-migration/jobs/{public_id}/retry-failed` | Повтор неудачных элементов | Да | `module.shtab-migration.run` | — |
| POST | `/_module/crm.shtab-migration/jobs/{public_id}/rollback` | Откат задачи | Да | `module.shtab-migration.delete` | — |
| GET | `/_module/crm.shtab-migration/jobs/{public_id}/items` | Элементы задачи | Да | `module.shtab-migration.view` | — |
| GET | `/_module/crm.shtab-migration/jobs/{public_id}/logs` | Логи задачи | Да | `module.shtab-migration.view` | — |
| GET | `/_module/crm.shtab-migration/jobs/{public_id}/report` | Отчёт задачи | Да | `module.shtab-migration.report_view` | — |

### Module: Уведомления в Slack (если установлен)

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/_module/crm.slack-integration/connections` | Список подключений | Да | `module.slack-integration.view` | — |
| POST | `/_module/crm.slack-integration/connections` | Создание подключения | Да | `module.slack-integration.manage`, `module.slack-integration.secret_manage` | — |
| GET | `/_module/crm.slack-integration/connections/{public_id}` | Детали подключения | Да | `module.slack-integration.view` | — |
| PATCH | `/_module/crm.slack-integration/connections/{public_id}` | Обновление подключения | Да | `module.slack-integration.manage` | — |
| DELETE | `/_module/crm.slack-integration/connections/{public_id}` | Удаление подключения | Да | `module.slack-integration.manage` | — |
| POST | `/_module/crm.slack-integration/connections/{public_id}/test` | Тест подключения | Да | `module.slack-integration.manage` | — |
| GET | `/_module/crm.slack-integration/rules` | Список правил уведомлений | Да | `module.slack-integration.view` | — |
| POST | `/_module/crm.slack-integration/rules` | Создание правила | Да | `module.slack-integration.manage` | — |
| DELETE | `/_module/crm.slack-integration/rules/{public_id}` | Удаление правила | Да | `module.slack-integration.manage` | — |
| POST | `/_module/crm.slack-integration/notify` | Отправка уведомления (workflow) | Нет | — | Серверный вызов |
| GET | `/_module/crm.slack-integration/deliveries` | Список доставок | Да | `module.slack-integration.view` | — |

### Module: Миграция из Todoist (если установлен)

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| POST | `/_module/crm.todoist-migration/oauth/authorize-url` | OAuth URL авторизации | Да | `module.todoist-migration.manage`, `module.todoist-migration.secret_manage` | — |
| POST | `/_module/crm.todoist-migration/oauth/exchange` | Обмен OAuth-кода | Да | `module.todoist-migration.manage`, `module.todoist-migration.secret_manage` | — |
| GET | `/_module/crm.todoist-migration/connections` | Список подключений | Да | `module.todoist-migration.view` | — |
| POST | `/_module/crm.todoist-migration/connections` | Создание подключения | Да | `module.todoist-migration.manage`, `module.todoist-migration.secret_manage` | — |
| GET | `/_module/crm.todoist-migration/connections/{public_id}` | Детали подключения | Да | `module.todoist-migration.view` | — |
| PATCH | `/_module/crm.todoist-migration/connections/{public_id}` | Обновление подключения | Да | `module.todoist-migration.manage`, `module.todoist-migration.secret_manage` | — |
| DELETE | `/_module/crm.todoist-migration/connections/{public_id}` | Удаление подключения | Да | `module.todoist-migration.delete` | — |
| POST | `/_module/crm.todoist-migration/connections/{public_id}/test` | Тест подключения | Да | `module.todoist-migration.manage` | — |
| GET | `/_module/crm.todoist-migration/connections/{public_id}/projects` | Обнаружение данных | Да | `module.todoist-migration.view` | — |
| GET | `/_module/crm.todoist-migration/connections/{public_id}/user-mappings` | Маппинги пользователей | Да | `module.todoist-migration.view` | — |
| PATCH | `/_module/crm.todoist-migration/connections/{public_id}/user-mappings/{mapping_id}` | Обновление маппинга пользователя | Да | `module.todoist-migration.manage` | — |
| GET | `/_module/crm.todoist-migration/jobs` | Список задач миграции | Да | `module.todoist-migration.view` | — |
| POST | `/_module/crm.todoist-migration/jobs` | Создание задачи миграции | Да | `module.todoist-migration.run`, `project.manage`, `task.manage`, `import.manage` | — |
| GET | `/_module/crm.todoist-migration/jobs/{public_id}` | Детали задачи миграции | Да | `module.todoist-migration.view` | — |
| POST | `/_module/crm.todoist-migration/jobs/{public_id}/run` | Запуск задачи | Да | `module.todoist-migration.run` | — |
| POST | `/_module/crm.todoist-migration/jobs/{public_id}/pause` | Пауза задачи | Да | `module.todoist-migration.run` | — |
| POST | `/_module/crm.todoist-migration/jobs/{public_id}/resume` | Возобновление задачи | Да | `module.todoist-migration.run` | — |
| POST | `/_module/crm.todoist-migration/jobs/{public_id}/cancel` | Отмена задачи | Да | `module.todoist-migration.run` | — |
| POST | `/_module/crm.todoist-migration/jobs/{public_id}/retry-failed` | Повтор неудачных элементов | Да | `module.todoist-migration.run` | — |
| POST | `/_module/crm.todoist-migration/jobs/{public_id}/rollback` | Откат задачи | Да | `module.todoist-migration.delete` | — |
| GET | `/_module/crm.todoist-migration/jobs/{public_id}/items` | Элементы задачи | Да | `module.todoist-migration.view` | — |
| GET | `/_module/crm.todoist-migration/jobs/{public_id}/logs` | Логи задачи | Да | `module.todoist-migration.view` | — |
| GET | `/_module/crm.todoist-migration/jobs/{public_id}/report` | Отчёт задачи | Да | `module.todoist-migration.report_view` | — |

### Module: Миграция из Toggl (если установлен)

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/_module/crm.toggl-migration/connections` | Список подключений | Да | `module.toggl-migration.view` | — |
| POST | `/_module/crm.toggl-migration/connections` | Создание подключения | Да | `module.toggl-migration.manage`, `module.toggl-migration.secret_manage` | — |
| GET | `/_module/crm.toggl-migration/connections/{public_id}` | Детали подключения | Да | `module.toggl-migration.view` | — |
| PATCH | `/_module/crm.toggl-migration/connections/{public_id}` | Обновление подключения | Да | `module.toggl-migration.manage`, `module.toggl-migration.secret_manage` | — |
| DELETE | `/_module/crm.toggl-migration/connections/{public_id}` | Удаление подключения | Да | `module.toggl-migration.delete` | — |
| POST | `/_module/crm.toggl-migration/connections/{public_id}/test` | Тест подключения | Да | `module.toggl-migration.manage` | — |
| GET | `/_module/crm.toggl-migration/connections/{public_id}/workspaces` | Список рабочих пространств | Да | `module.toggl-migration.view` | — |
| POST | `/_module/crm.toggl-migration/connections/{public_id}/discover` | Обнаружение данных | Да | `module.toggl-migration.run` | — |
| GET | `/_module/crm.toggl-migration/connections/{public_id}/user-mappings` | Маппинги пользователей | Да | `module.toggl-migration.view` | — |
| PATCH | `/_module/crm.toggl-migration/connections/{public_id}/user-mappings/{mapping_id}` | Обновление маппинга пользователя | Да | `module.toggl-migration.manage` | — |
| GET | `/_module/crm.toggl-migration/jobs` | Список задач миграции | Да | `module.toggl-migration.view` | — |
| POST | `/_module/crm.toggl-migration/jobs` | Создание задачи миграции | Да | `module.toggl-migration.run`, `project.manage`, `task.manage`, `import.manage` | — |
| GET | `/_module/crm.toggl-migration/jobs/{public_id}` | Детали задачи миграции | Да | `module.toggl-migration.view` | — |
| POST | `/_module/crm.toggl-migration/jobs/{public_id}/run` | Запуск задачи | Да | `module.toggl-migration.run` | — |
| POST | `/_module/crm.toggl-migration/jobs/{public_id}/pause` | Пауза задачи | Да | `module.toggl-migration.run` | — |
| POST | `/_module/crm.toggl-migration/jobs/{public_id}/resume` | Возобновление задачи | Да | `module.toggl-migration.run` | — |
| POST | `/_module/crm.toggl-migration/jobs/{public_id}/cancel` | Отмена задачи | Да | `module.toggl-migration.run` | — |
| POST | `/_module/crm.toggl-migration/jobs/{public_id}/retry-failed` | Повтор неудачных элементов | Да | `module.toggl-migration.run` | — |
| POST | `/_module/crm.toggl-migration/jobs/{public_id}/rollback` | Откат задачи | Да | `module.toggl-migration.delete` | — |
| GET | `/_module/crm.toggl-migration/jobs/{public_id}/items` | Элементы задачи | Да | `module.toggl-migration.view` | — |
| GET | `/_module/crm.toggl-migration/jobs/{public_id}/logs` | Логи задачи | Да | `module.toggl-migration.view` | — |
| GET | `/_module/crm.toggl-migration/jobs/{public_id}/report` | Отчёт задачи | Да | `module.toggl-migration.report_view` | — |

### Module: Миграция из Trello (если установлен)

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/_module/crm.trello-migration/connections` | Список подключений | Да | `module.trello-migration.view` | — |
| POST | `/_module/crm.trello-migration/connections` | Создание подключения | Да | `module.trello-migration.manage`, `module.trello-migration.secret_manage` | — |
| GET | `/_module/crm.trello-migration/connections/{public_id}` | Детали подключения | Да | `module.trello-migration.view` | — |
| PATCH | `/_module/crm.trello-migration/connections/{public_id}` | Обновление подключения | Да | `module.trello-migration.manage`, `module.trello-migration.secret_manage` | — |
| DELETE | `/_module/crm.trello-migration/connections/{public_id}` | Удаление подключения | Да | `module.trello-migration.delete` | — |
| POST | `/_module/crm.trello-migration/connections/{public_id}/test` | Тест подключения | Да | `module.trello-migration.manage` | — |
| POST | `/_module/crm.trello-migration/connections/{public_id}/discover` | Обнаружение данных | Да | `module.trello-migration.run` | — |
| GET | `/_module/crm.trello-migration/connections/{public_id}/user-mappings` | Маппинги пользователей | Да | `module.trello-migration.view` | — |
| PATCH | `/_module/crm.trello-migration/connections/{public_id}/user-mappings/{mapping_id}` | Обновление маппинга пользователя | Да | `module.trello-migration.manage` | — |
| GET | `/_module/crm.trello-migration/connections/{public_id}/board-configs` | Конфигурации досок | Да | `module.trello-migration.view` | — |
| PUT | `/_module/crm.trello-migration/connections/{public_id}/board-configs/{board_id}` | Сохранение конфигурации доски | Да | `module.trello-migration.manage` | — |
| GET | `/_module/crm.trello-migration/jobs` | Список задач миграции | Да | `module.trello-migration.view` | — |
| POST | `/_module/crm.trello-migration/jobs` | Создание задачи миграции | Да | `module.trello-migration.run`, `project.manage`, `task.manage` | — |
| GET | `/_module/crm.trello-migration/jobs/{public_id}` | Детали задачи миграции | Да | `module.trello-migration.view` | — |
| POST | `/_module/crm.trello-migration/jobs/{public_id}/run` | Запуск задачи | Да | `module.trello-migration.run` | — |
| POST | `/_module/crm.trello-migration/jobs/{public_id}/pause` | Пауза задачи | Да | `module.trello-migration.run` | — |
| POST | `/_module/crm.trello-migration/jobs/{public_id}/resume` | Возобновление задачи | Да | `module.trello-migration.run` | — |
| POST | `/_module/crm.trello-migration/jobs/{public_id}/cancel` | Отмена задачи | Да | `module.trello-migration.run` | — |
| POST | `/_module/crm.trello-migration/jobs/{public_id}/retry-failed` | Повтор неудачных элементов | Да | `module.trello-migration.run` | — |
| POST | `/_module/crm.trello-migration/jobs/{public_id}/rollback` | Откат задачи | Да | `module.trello-migration.delete` | — |
| GET | `/_module/crm.trello-migration/jobs/{public_id}/items` | Элементы задачи | Да | `module.trello-migration.view` | — |
| GET | `/_module/crm.trello-migration/jobs/{public_id}/logs` | Логи задачи | Да | `module.trello-migration.view` | — |
| GET | `/_module/crm.trello-migration/jobs/{public_id}/report` | Отчёт задачи | Да | `module.trello-migration.report_view` | — |
| POST | `/_module/crm.trello-migration/webhooks/{webhook_public_id}` | Приём webhook | Нет | — | — |
| POST | `/_module/crm.trello-migration/connections/{public_id}/webhooks` | Создание webhook | Да | `module.trello-migration.manage`, `module.trello-migration.secret_manage` | — |
| DELETE | `/_module/crm.trello-migration/webhooks/{webhook_public_id}` | Удаление webhook | Да | `module.trello-migration.manage` | — |
| HEAD | `/_module/crm.trello-migration/webhooks/{webhook_public_id}` | Проверка webhook | Нет | — | — |

### Module: WIP Limit (если установлен)

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/_module/crm.wip-limit/limits` | Список лимитов | Да | — | — |
| GET | `/_module/crm.wip-limit/limits/{user_id}` | Лимит пользователя | Да | — | — |
| POST | `/_module/crm.wip-limit/limits` | Установка лимита | Да | — | — |
| DELETE | `/_module/crm.wip-limit/limits/{user_id}` | Удаление лимита | Да | — | — |
| GET | `/_module/crm.wip-limit/summary` | Сводка по лимитам | Да | — | — |

### Module: Миграция из Worksection (если установлен)

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/_module/crm.worksection-migration/connections` | Список подключений | Да | `module.worksection-migration.view` | — |
| POST | `/_module/crm.worksection-migration/connections` | Создание подключения | Да | `module.worksection-migration.manage`, `module.worksection-migration.secret_manage` | — |
| GET | `/_module/crm.worksection-migration/connections/{public_id}` | Детали подключения | Да | `module.worksection-migration.view` | — |
| PATCH | `/_module/crm.worksection-migration/connections/{public_id}` | Обновление подключения | Да | `module.worksection-migration.manage`, `module.worksection-migration.secret_manage` | — |
| DELETE | `/_module/crm.worksection-migration/connections/{public_id}` | Удаление подключения | Да | `module.worksection-migration.delete` | — |
| POST | `/_module/crm.worksection-migration/connections/{public_id}/test` | Тест подключения | Да | `module.worksection-migration.manage` | — |
| GET | `/_module/crm.worksection-migration/connections/{public_id}/workspaces` | Список рабочих пространств | Да | `module.worksection-migration.view` | — |
| POST | `/_module/crm.worksection-migration/connections/{public_id}/discover` | Обнаружение данных | Да | `module.worksection-migration.run` | — |
| GET | `/_module/crm.worksection-migration/connections/{public_id}/user-mappings` | Маппинги пользователей | Да | `module.worksection-migration.view` | — |
| PATCH | `/_module/crm.worksection-migration/connections/{public_id}/user-mappings/{mapping_id}` | Обновление маппинга пользователя | Да | `module.worksection-migration.manage` | — |
| GET | `/_module/crm.worksection-migration/jobs` | Список задач миграции | Да | `module.worksection-migration.view` | — |
| POST | `/_module/crm.worksection-migration/jobs` | Создание задачи миграции | Да | `module.worksection-migration.run`, `project.manage`, `task.manage`, `import.manage` | — |
| GET | `/_module/crm.worksection-migration/jobs/{public_id}` | Детали задачи миграции | Да | `module.worksection-migration.view` | — |
| POST | `/_module/crm.worksection-migration/jobs/{public_id}/run` | Запуск задачи | Да | `module.worksection-migration.run` | — |
| POST | `/_module/crm.worksection-migration/jobs/{public_id}/pause` | Пауза задачи | Да | `module.worksection-migration.run` | — |
| POST | `/_module/crm.worksection-migration/jobs/{public_id}/resume` | Возобновление задачи | Да | `module.worksection-migration.run` | — |
| POST | `/_module/crm.worksection-migration/jobs/{public_id}/cancel` | Отмена задачи | Да | `module.worksection-migration.run` | — |
| POST | `/_module/crm.worksection-migration/jobs/{public_id}/retry-failed` | Повтор неудачных элементов | Да | `module.worksection-migration.run` | — |
| POST | `/_module/crm.worksection-migration/jobs/{public_id}/rollback` | Откат задачи | Да | `module.worksection-migration.delete` | — |
| GET | `/_module/crm.worksection-migration/jobs/{public_id}/items` | Элементы задачи | Да | `module.worksection-migration.view` | — |
| GET | `/_module/crm.worksection-migration/jobs/{public_id}/logs` | Логи задачи | Да | `module.worksection-migration.view` | — |
| GET | `/_module/crm.worksection-migration/jobs/{public_id}/report` | Отчёт задачи | Да | `module.worksection-migration.report_view` | — |

### Module: Яндекс.Календарь (если установлен)

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| POST | `/_module/crm.yandex-calendar/connections` | Подключение | Да | `module.yandex-calendar.manage` | — |
| GET | `/_module/crm.yandex-calendar/connections` | Список подключений | Да | `module.yandex-calendar.view` | — |
| DELETE | `/_module/crm.yandex-calendar/connections/{public_id}` | Отключение | Да | `module.yandex-calendar.manage` | — |
| POST | `/_module/crm.yandex-calendar/connections/{public_id}/test` | Тест подключения | Да | `module.yandex-calendar.manage` | — |
| POST | `/_module/crm.yandex-calendar/connections/{public_id}/sync` | Синхронизация | Да | `module.yandex-calendar.sync` | — |
| PATCH | `/_module/crm.yandex-calendar/calendars/{public_id}` | Обновление календаря | Да | `module.yandex-calendar.manage` | — |

## Системные операции (cron и плановые задачи)

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|--------|:---:|-------------|----------|
| GET | `/api/v1/ops/cron/tasks` | Список плановых задач + heartbeat | Да | `logs.view` | Только главный администратор; возвращает `tasks`, агрегированные статусы `module_jobs`, `cron_heartbeat`, `stale`, `stale_threshold_minutes`. Payload и текст ошибок не раскрываются. |
| GET | `/api/v1/ops/cron/executions` | История выполнений | Да | `logs.view` | root-only; фильтры `module`, `task`, `status`; `limit` 1–200 |
| POST | `/api/v1/ops/cron/run-due` | Запустить все задачи | Да | `logs.view` | Только главный администратор; возвращает `executed`, `failed`, `results` и счётчики ограниченного запуска `module_jobs`. |

Веб-крон (`web/cron.php?key=<CRON_SECRET_KEY>`) вызывается раз в минуту панелью хостинга или внешним планировщиком. Он отправляет push-уведомления, запускает плановые задачи и создаёт напоминания календаря. Отметка времени записывается при каждом успешном вызове и отдаётся в `cron_heartbeat`. Если крон не замечен дольше порога (по умолчанию 60 минут, настраивается через `cron.stale_threshold_minutes`), `stale` = `true`.

## Внешние пользователи

Внешние пользователи — контакты контрагентов, приглашённые в проект: `observer` (только чтение) или `executor` (чтение + комментарии). Аутентификация — по одноразовой ссылке; лицензионные места не расходуются.

**Поток:** `POST /api/v1/external/invitations` → ссылка → пароль → аккаунт активирован с доступом к назначенным проектам.

**Урезание:** внешние пользователи получают сокращённый набор полей. Финансовые поля удалены. Списки пользователей и контрагентов возвращают `FORBIDDEN`. Маршруты с `external_ok` доступны; остальные → `EXTERNAL_ACCESS_DENIED`.

## Кастомные ставки

Три вида ставок через прайс-листы (`rate_cards`):

| Поле | Описание |
|-------|-----------|
| `cost_rate` | Себестоимость |
| `bill_rate` | Продажная ставка |
| `payout_rate` | Вознаграждение исполнителя |

**Цепочка:** задача → проект → контрагент → по умолчанию → ставка пользователя → производная → нет.

**Видимость** (`FinancialFieldPolicy`): только `finance.view` / `is_root`. Внешние пользователи не видят никогда. `/profile/me` — вырезаны.

**Снапшоты:** ставка фиксируется в `work_logs` при создании записи. Изменение прайс-листа историю не меняет.

**Блокировка:** `/api/v1/rates/lock` — закрыть, `/api/v1/rates/unlock` — открыть, `/api/v1/rates/locks` — статус, `/api/v1/rates/recalculate` — пересчёт (открытые периоды).

## Push-уведомления

Браузерные push-уведомления (Web Push, RFC 8291). Рассылка через `web/cron.php` или задачу `push.dispatch_queue`.

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|--------|:---:|-------------|----------|
| GET | `/api/v1/notifications/push-subscriptions` | Список устройств | Да | self-service | Секреты (`auth`, `p256dh`) НЕ возвращаются |
| POST | `/api/v1/notifications/push-subscriptions` | Добавить устройство | Да | self-service | |
| DELETE | `/api/v1/notifications/push-subscriptions/{public_id}` | Удалить | Да | self-service | |
| POST | `/api/v1/notifications/push-test` | Тестовая отправка | Да | self-service | `dispatch.attempted/delivered/deactivated/failures[]` |

**Требования:** исходящий HTTPS к push-сервисам; `openssl` с `prime256v1` для VAPID. Устаревшие алиасы `/api/v1/notification/push-*` исключены из OpenAPI.

**Автоматически сгенерированные секции для документации**
**Незадокументированных маршрутов:** 234

### Security — Invitations

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| 'GET' | `/api/v1/security/invitations/list` | Список | Да | user.manage | — |
| 'POST' | `/api/v1/security/invitations/create` | Создание | Да | user.manage | — |
| 'GET' | `/api/v1/security/invitations/get/{public_id}` | Получение | Да | user.manage | — |

### Security — Sessions

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| 'GET' | `/api/v1/security/sessions/list` | Список | Да | — | — |
| 'DELETE' | `/api/v1/security/sessions/revoke/{public_id}` | Отзыв | Да | — | — |
| 'POST' | `/api/v1/security/devices/revoke` | Отзыв | Да | — | — |

### Security — Password Reset

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| 'POST' | `/api/v1/security/password-reset/request` | Запрос | Нет | — | — |

### Project — RPC Aliases

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| 'POST' | `/api/v1/project/create` 🔄 | Создание | Да | project.manage | — |
| 'GET' | `/api/v1/project/list` 🔄 | Список | Да | project.manage | — |
| 'GET' | `/api/v1/project/get/{public_id}` 🔄 | Получение | Да | project.manage | — |
| 'PATCH', 'PUT' | `/api/v1/project/update/{public_id}` 🔄 | Обновление | Да | project.manage | — |
| 'DELETE' | `/api/v1/project/delete/{public_id}` 🔄 | Удаление | Да | project.manage | — |
| 'GET' | `/api/v1/project/timeline/{public_id}` | Timeline | Да | project.manage | — |
| 'GET' | `/api/v1/project/summary/{public_id}` | Сводка | Да | project.manage | — |
| 'GET' | `/api/v1/project/milestones-summary/{public_id}` | Milestones summary | Да | project.manage | — |
| 'GET' | `/api/v1/project/risks/{public_id}` | Risks | Да | project.manage | — |
| 'GET' | `/api/v1/project/workload/{public_id}` | Workload | Да | project.manage | — |

### Task — RPC Aliases

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| 'POST' | `/api/v1/task/create` 🔄 | Создание | Да | task.manage | — |
| 'GET' | `/api/v1/task/list` 🔄 | Список | Да | task.manage | — |
| 'GET' | `/api/v1/task/board` | Board | Да | task.manage | — |
| 'POST' | `/api/v1/task/bulk/update` | Обновление | Да | task.manage | — |
| 'POST' | `/api/v1/task/move/{public_id}` | Перемещение | Да | task.manage | — |
| 'GET' | `/api/v1/task/get/{public_id}` 🔄 | Получение | Да | task.manage | — |
| 'PATCH', 'PUT' | `/api/v1/task/update/{public_id}` 🔄 | Обновление | Да | task.manage | — |
| 'DELETE' | `/api/v1/task/delete/{public_id}` 🔄 | Удаление | Да | task.manage | — |

### Template — RPC Aliases

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| 'GET' | `/api/v1/template/task/list` | Список | Да | task.manage | — |
| 'POST' | `/api/v1/template/task/create` | Создание | Да | task.manage | — |
| 'GET' | `/api/v1/template/project/list` | Список | Да | project.manage | — |
| 'POST' | `/api/v1/template/project/create` | Создание | Да | project.manage | — |

### Recurring

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| 'GET' | `/api/v1/recurring/list` 🔄 | Список | Да | task.manage | — |
| 'POST' | `/api/v1/recurring/create` 🔄 | Создание | Да | task.manage | — |

### Custom Fields — RPC Aliases

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| 'GET' | `/api/v1/custom-field/list` | Список | Да | settings.manage | — |
| 'POST' | `/api/v1/custom-field/create` | Создание | Да | settings.manage | — |

### Workflow — RPC Aliases

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| 'GET' | `/api/v1/workflow/rule/list` | Список | Да | settings.manage | — |
| 'POST' | `/api/v1/workflow/rule/create` | Создание | Да | settings.manage | — |
| 'PATCH', 'PUT' | `/api/v1/workflow/rule/update/{public_id}` | Обновление | Да | settings.manage | — |

### SLA

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| 'GET' | `/api/v1/sla/report/get` | Получение | Да | settings.manage | — |

### SLA — RPC Aliases

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| 'GET' | `/api/v1/sla/list` 🔄 | Список | Да | settings.manage | — |
| 'POST' | `/api/v1/sla/create` 🔄 | Создание | Да | settings.manage | — |
| 'PATCH', 'PUT' | `/api/v1/sla/update/{public_id}` 🔄 | Обновление | Да | settings.manage | — |

### Approvals — RPC Aliases

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| 'GET' | `/api/v1/approval/list` 🔄 | Список | Да | approval.manage | — |

### Recycle Bin

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| 'GET' | `/api/v1/recycle-bin/list` | Список | Да | recycle_bin.manage | — |
| 'POST' | `/api/v1/recycle-bin/restore/{public_id}` | Восстановление | Да | recycle_bin.manage | — |
| 'DELETE', 'POST' | `/api/v1/recycle-bin/purge/{public_id}` | Очистка | Да | recycle_bin.manage | — |

### Import

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| 'POST' | `/api/v1/import/create` 🔄 | Создание | Да | import.manage | — |

### Export

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| 'POST' | `/api/v1/export/create` 🔄 | Создание | Да | export.manage | — |

### Comments — RPC Aliases

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| 'POST' | `/api/v1/comment/add/{public_id}` | Добавление | Да | task.manage | — |
| 'PATCH', 'PUT' | `/api/v1/comment/update/{public_id}` 🔄 | Обновление | Да | task.manage | — |
| 'DELETE' | `/api/v1/comment/delete/{public_id}` 🔄 | Удаление | Да | — | — |
| 'GET' | `/api/v1/comment/draft/get/{public_id}` | Получение | Да | task.manage | — |
| 'POST', 'PUT', 'PATCH' | `/api/v1/comment/draft/save/{public_id}` | Сохранение | Да | task.manage | — |
| 'DELETE' | `/api/v1/comment/draft/delete/{public_id}` | Удаление | Да | task.manage | — |

### Notifications — RPC Aliases

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| 'GET' | `/api/v1/notification/list` 🔄 | Список | Да | — | — |
| 'POST' | `/api/v1/notification/create` 🔄 | Создание | Да | — | — |
| 'GET' | `/api/v1/notification/counters` | Counters | Да | — | — |
| 'GET' | `/api/v1/notification/push-subscriptions` 🔄 | Список push-устройств | Да | — | — |
| 'POST' | `/api/v1/notification/push-subscriptions` 🔄 | Добавить push-устройство | Да | — | — |
| 'DELETE' | `/api/v1/notification/push-subscriptions/{public_id}` | Удалить push-устройство | Да | — | — |
| 'POST' | `/api/v1/notification/push-test` 🔄 | Тестовая отправка push | Да | — | — |
| 'POST' | `/api/v1/notification/mark-all-read` 🔄 | Отметить все прочитанными | Да | — | — |
| 'PATCH', 'PUT' | `/api/v1/notification/read/{public_id}` 🔄 | Отметить прочитанным | Да | — | — |
| 'PATCH', 'PUT' | `/api/v1/notification/unread/{public_id}` 🔄 | Отметить непрочитанным | Да | — | — |

### Reminders — RPC Aliases

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| 'GET' | `/api/v1/reminder/list` 🔄 | Список | Да | — | — |
| 'POST' | `/api/v1/reminder/create` 🔄 | Создание | Да | — | — |
| 'GET' | `/api/v1/reminder/get/{public_id}` 🔄 | Получение | Да | — | — |
| 'PATCH', 'PUT' | `/api/v1/reminder/update/{public_id}` 🔄 | Обновление | Да | — | — |
| 'DELETE' | `/api/v1/reminder/delete/{public_id}` 🔄 | Удаление | Да | — | — |

### Calendar — RPC Aliases

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| 'GET' | `/api/v1/calendar/event/list` | Список | Да | task.manage | — |
| 'POST' | `/api/v1/calendar/event/create` | Создание | Да | task.manage | — |
| 'GET' | `/api/v1/calendar/event/get/{public_id}` | Получение | Да | task.manage | — |
| 'PATCH', 'PUT' | `/api/v1/calendar/event/update/{public_id}` | Обновление | Да | task.manage | — |
| 'DELETE' | `/api/v1/calendar/event/delete/{public_id}` | Удаление | Да | task.manage | — |
| 'GET' | `/api/v1/calendar/day` | Day | Да | task.manage | — |
| 'GET' | `/api/v1/calendar/week` | Week | Да | task.manage | — |
| 'GET' | `/api/v1/calendar/month` | Month | Да | task.manage | — |

### Worklogs — RPC Aliases

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| 'GET' | `/api/v1/worklog/list` 🔄 | Список | Да | task.manage | — |
| 'POST' | `/api/v1/worklog/create` 🔄 | Создание | Да | task.manage | — |
| 'GET' | `/api/v1/worklog/get/{public_id}` 🔄 | Получение | Да | task.manage | — |
| 'PATCH', 'PUT' | `/api/v1/worklog/update/{public_id}` 🔄 | Обновление | Да | task.manage | — |
| 'DELETE' | `/api/v1/worklog/delete/{public_id}` 🔄 | Удаление | Да | task.manage | — |

### Dashboard & Analytics — RPC Aliases

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| 'GET' | `/api/v1/dashboard/get-summary` 🔄 | Получение сводки | Да | task.manage | — |
| 'GET' | `/api/v1/analytics/get-summary` 🔄 | Получение сводки | Да | task.manage | — |
| 'GET' | `/api/v1/analytics/get-projects` 🔄 | Получение проектов | Да | task.manage | — |
| 'GET' | `/api/v1/analytics/get-users` 🔄 | Получение пользователей | Да | task.manage | — |

### Search — RPC Aliases

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| 'GET' | `/api/v1/search/all` | All | Да | task.manage | — |
| 'GET' | `/api/v1/search/task` | Task | Да | task.manage | — |
| 'GET' | `/api/v1/search/project` | Project | Да | task.manage | — |
| 'GET' | `/api/v1/search/client` | Client | Да | task.manage | — |

### Mentions — RPC Aliases

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| 'GET' | `/api/v1/mention/list` 🔄 | Список | Да | task.manage | — |
| 'POST' | `/api/v1/mention/add` | Добавление | Да | task.manage | — |
| 'DELETE' | `/api/v1/mention/delete/{public_id}` 🔄 | Удаление | Да | task.manage | — |

### Reactions — RPC Aliases

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| 'GET' | `/api/v1/reaction/list` 🔄 | Список | Да | task.manage | — |
| 'POST' | `/api/v1/reaction/add` | Добавление | Да | task.manage | — |
| 'DELETE' | `/api/v1/reaction/remove/{public_id}` 🔄 | Удаление | Да | task.manage | — |

### Subscriptions — RPC Aliases

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| 'GET' | `/api/v1/subscription/list` 🔄 | Список | Да | task.manage | — |
| 'POST' | `/api/v1/subscription/create` 🔄 | Создание | Да | task.manage | — |
| 'DELETE' | `/api/v1/subscription/delete/{public_id}` 🔄 | Удаление | Да | task.manage | — |

### Favorites — RPC Aliases

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| 'GET' | `/api/v1/favorite/list` 🔄 | Список | Да | task.manage | — |
| 'POST' | `/api/v1/favorite/create` 🔄 | Создание | Да | task.manage | — |
| 'DELETE' | `/api/v1/favorite/delete/{public_id}` 🔄 | Удаление | Да | task.manage | — |

### Saved Views — RPC Aliases

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| 'GET' | `/api/v1/view/list` 🔄 | Список | Да | task.manage | — |
| 'POST' | `/api/v1/view/save` 🔄 | Сохранение | Да | task.manage | — |
| 'PATCH', 'PUT' | `/api/v1/view/update/{public_id}` 🔄 | Обновление | Да | task.manage | — |
| 'DELETE' | `/api/v1/view/delete/{public_id}` 🔄 | Удаление | Да | task.manage | — |

### Activity & Audit — RPC Aliases

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| 'GET' | `/api/v1/activity/list` 🔄 | Список | Да | logs.view | — |
| 'GET' | `/api/v1/history/entity` | Entity | Да | logs.view | — |

### Audit Logs — RPC Aliases

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| 'GET' | `/api/v1/audit/get-list` 🔄 | Получение списка | Да | logs.view | — |
| 'GET' | `/api/v1/audit/by-user/{public_id}` 🔄 | По пользователю | Да | logs.view | — |
| 'GET' | `/api/v1/audit/by-entity/{entity_type}/{public_id}` | — | Да | logs.view | — |

### Settings — RPC Aliases

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| 'GET' | `/api/v1/setting/get` 🔄 | Получение | Да | settings.manage | — |
| 'GET' | `/api/v1/setting/get/{name}` 🔄 | Получение | Да | settings.manage | — |
| 'POST', 'PUT', 'PATCH' | `/api/v1/setting/set` 🔄 | Установка | Да | settings.manage | — |
| 'POST', 'PUT', 'PATCH' | `/api/v1/setting/set/{name}` 🔄 | Установка | Да | settings.manage | — |

### Settings — Retention

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| 'GET' | `/api/v1/retention/get` 🔄 | Получение | Да | settings.manage | — |
| 'POST', 'PUT', 'PATCH' | `/api/v1/retention/set` 🔄 | Установка | Да | settings.manage | — |

### Organizations — RPC Aliases

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| 'GET' | `/api/v1/organization/list` 🔄 | Список | Да | organization.manage | — |
| 'POST' | `/api/v1/organization/create` 🔄 | Создание | Да | organization.manage | — |
| 'GET' | `/api/v1/organization/get/{public_id}` 🔄 | Получение | Да | organization.manage | — |
| 'PATCH', 'PUT' | `/api/v1/organization/update/{public_id}` 🔄 | Обновление | Да | organization.manage | — |
| 'DELETE' | `/api/v1/organization/delete/{public_id}` 🔄 | Удаление | Да | organization.manage | — |

### Statuses — RPC Aliases

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| 'GET' | `/api/v1/status/list` 🔄 | Список | Да | task.manage | — |
| 'POST' | `/api/v1/status/create` 🔄 | Создание | Да | task.manage | — |
| 'GET' | `/api/v1/status/get/{public_id}` 🔄 | Получение | Да | task.manage | — |
| 'PATCH', 'PUT' | `/api/v1/status/update/{public_id}` 🔄 | Обновление | Да | task.manage | — |
| 'DELETE' | `/api/v1/status/delete/{public_id}` 🔄 | Удаление | Да | task.manage | — |
| 'POST' | `/api/v1/status/remap-delete/{public_id}` | Удаление с переназначением | Да | task.manage | — |

### Admin — Role Matrix

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| 'GET' | `/api/v1/admin/role-matrix/get` | Получение | Да | role.manage | — |
| 'POST', 'PUT', 'PATCH' | `/api/v1/admin/role-matrix/set` | Установка | Да | role.manage | — |

### Admin — Widgets

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| 'GET' | `/api/v1/admin/widget/summary` | Сводка | Да | logs.view | — |
| 'GET' | `/api/v1/admin/widget/system` | Информация о системе | Да | logs.view | — |

### API Clients — RPC Aliases

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| 'GET' | `/api/v1/api-client/list` | Список | Да | api_client.view | — |
| 'POST' | `/api/v1/api-client/create` | Создание | Да | api_client.manage | — |
| 'GET' | `/api/v1/api-client/get/{public_id}` | Получение | Да | api_client.view | — |
| 'PATCH', 'PUT', 'POST' | `/api/v1/api-client/update/{public_id}` | Обновление | Да | api_client.manage | — |
| 'DELETE', 'POST' | `/api/v1/api-client/delete/{public_id}` | Удаление | Да | api_client.manage | — |
| 'GET' | `/api/v1/api-client/keys/{public_id}` | Keys | Да | api_client.view | — |
| 'POST' | `/api/v1/api-client/key/issue/{public_id}` | Issue | Да | api_client.manage | — |
| 'POST' | `/api/v1/api-client/key/rotate/{public_id}` | Ротация | Да | api_client.manage | — |
| 'POST', 'DELETE' | `/api/v1/api-client/key/revoke/{public_id}` | Отзыв | Да | api_client.manage | — |
| 'GET' | `/api/v1/api-client/key/usage/{public_id}` | Статистика использования | Да | api_client.view | — |

### Ops — RPC Aliases

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| 'GET' | `/api/v1/ops/system/get` | Получение | Да | logs.view | — |
| 'GET' | `/api/v1/ops/metrics/get` | Получение | Да | logs.view | — |
| 'POST' | `/api/v1/ops/jobs/run-now` | Запуск заданий | Да | logs.view | Только главный администратор. Дополнительно запускает до пяти заданий модулей в рамках восьмисекундного лимита между заданиями; ответ содержит счётчики `module_jobs`: `processed`, `completed`, `retrying`, `failed`, `paused`. |

### Telemetry — RPC Aliases

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| 'POST' | `/api/v1/telemetry/frontend-event/create` | Создание | Да | — | — |

### Webhooks — RPC Aliases

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| 'GET' | `/api/v1/webhook/list` 🔄 | Список | Да | webhook.manage | — |
| 'POST' | `/api/v1/webhook/create` 🔄 | Создание | Да | webhook.manage | — |
| 'PATCH', 'PUT', 'POST' | `/api/v1/webhook/update/{public_id}` 🔄 | Обновление | Да | webhook.manage | — |
| 'DELETE', 'POST' | `/api/v1/webhook/delete/{public_id}` 🔄 | Удаление | Да | webhook.manage | — |
| 'GET' | `/api/v1/webhook/deliveries` | Доставки | Да | webhook.manage | — |
| 'GET' | `/api/v1/webhook/deliveries/{public_id}` | Доставки | Да | webhook.manage | — |
| 'POST' | `/api/v1/webhook/test/{public_id}` | Тест | Да | webhook.manage | — |

### Priorities — RPC Aliases

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| 'GET' | `/api/v1/priority/list` 🔄 | Список | Да | task.manage | — |
| 'POST' | `/api/v1/priority/create` 🔄 | Создание | Да | task.manage | — |
| 'GET' | `/api/v1/priority/get/{public_id}` 🔄 | Получение | Да | task.manage | — |
| 'PATCH', 'PUT' | `/api/v1/priority/update/{public_id}` 🔄 | Обновление | Да | task.manage | — |
| 'DELETE' | `/api/v1/priority/delete/{public_id}` 🔄 | Удаление | Да | task.manage | — |

### Tags — RPC Aliases

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| 'GET' | `/api/v1/tag/list` 🔄 | Список | Да | task.manage | — |
| 'POST' | `/api/v1/tag/create` 🔄 | Создание | Да | task.manage | — |
| 'GET' | `/api/v1/tag/get/{public_id}` 🔄 | Получение | Да | task.manage | — |
| 'PATCH', 'PUT' | `/api/v1/tag/update/{public_id}` 🔄 | Обновление | Да | task.manage | — |
| 'DELETE' | `/api/v1/tag/delete/{public_id}` 🔄 | Удаление | Да | task.manage | — |

### Task-Tag Binding — RPC Aliases

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| 'GET' | `/api/v1/task/tags/{task_public_id}` | Tags | Да | task.manage | — |
| 'POST' | `/api/v1/task/tag/attach/{task_public_id}/{tag_public_id}` | — | Да | task.manage | — |
| 'DELETE' | `/api/v1/task/tag/detach/{task_public_id}/{tag_public_id}` | — | Да | task.manage | — |

### Milestones — RPC Aliases

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| 'GET' | `/api/v1/milestone/list` 🔄 | Список | Да | project.manage | — |
| 'POST' | `/api/v1/milestone/create` 🔄 | Создание | Да | project.manage | — |
| 'GET' | `/api/v1/milestone/get/{public_id}` 🔄 | Получение | Да | project.manage | — |
| 'PATCH', 'PUT' | `/api/v1/milestone/update/{public_id}` 🔄 | Обновление | Да | project.manage | — |
| 'DELETE' | `/api/v1/milestone/delete/{public_id}` 🔄 | Удаление | Да | project.manage | — |

### Dependencies — RPC Aliases

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| 'GET' | `/api/v1/dependency/list` 🔄 | Список | Да | task.manage | — |
| 'POST' | `/api/v1/dependency/create` 🔄 | Создание | Да | task.manage | — |
| 'DELETE' | `/api/v1/dependency/delete/{public_id}` 🔄 | Удаление | Да | task.manage | — |

### Subtasks — RPC Aliases

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| 'GET' | `/api/v1/task/subtasks/{public_id}` | Subtasks | Да | task.manage | — |
| 'POST' | `/api/v1/task/subtasks/{public_id}` | Subtasks | Да | task.manage | — |
| 'GET' | `/api/v1/subtask/get/{public_id}` 🔄 | Получение | Да | task.manage | — |
| 'PATCH', 'PUT' | `/api/v1/subtask/update/{public_id}` 🔄 | Обновление | Да | task.manage | — |
| 'DELETE' | `/api/v1/subtask/delete/{public_id}` 🔄 | Удаление | Да | task.manage | — |

### Checklists — RPC Aliases

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| 'GET' | `/api/v1/task/checklists/{public_id}` | Checklists | Да | task.manage | — |
| 'POST' | `/api/v1/task/checklists/{public_id}` | Checklists | Да | task.manage | — |
| 'GET' | `/api/v1/checklist/get/{public_id}` 🔄 | Получение | Да | task.manage | — |
| 'PATCH', 'PUT' | `/api/v1/checklist/update/{public_id}` 🔄 | Обновление | Да | task.manage | — |
| 'DELETE' | `/api/v1/checklist/delete/{public_id}` 🔄 | Удаление | Да | task.manage | — |
| 'GET' | `/api/v1/checklist/items/{public_id}` | Items | Да | task.manage | — |
| 'POST' | `/api/v1/checklist/item/add/{public_id}` | Добавление | Да | task.manage | — |
| 'GET' | `/api/v1/checklist/item/get/{public_id}` | Получение | Да | task.manage | — |
| 'PATCH', 'PUT' | `/api/v1/checklist/item/update/{public_id}` | Обновление | Да | task.manage | — |
| 'DELETE' | `/api/v1/checklist/item/delete/{public_id}` | Удаление | Да | task.manage | — |

### Users — RPC Aliases

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| 'GET' | `/api/v1/user/list` 🔄 | Список | Да | user.view | — |
| 'GET' | `/api/v1/user/get/{public_id}` 🔄 | Получение | Да | user.view | — |
| 'POST' | `/api/v1/user/create` 🔄 | Создание | Да | user.manage | — |
| 'PATCH', 'PUT' | `/api/v1/user/update/{public_id}` 🔄 | Обновление | Да | user.manage | — |
| 'DELETE' | `/api/v1/user/delete/{public_id}` 🔄 | Удаление | Да | user.manage | — |
| 'GET' | `/api/v1/user/tokens/{public_id}` | Tokens | Да | user.view | — |
| 'POST' | `/api/v1/user/tokens/rotate/{public_id}` | Ротация | Да | user.manage | — |
| 'DELETE' | `/api/v1/user/tokens/{public_id}` | Tokens | Да | user.manage | — |
| 'GET' | `/api/v1/user/activity/{public_id}` | Activity | Да | user.view | — |

### Roles — RPC Aliases

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| 'GET' | `/api/v1/role/list` 🔄 | Список | Да | role.view | — |
| 'POST' | `/api/v1/role/create` 🔄 | Создание | Да | role.manage | — |
| 'PATCH', 'PUT' | `/api/v1/role/update/{public_id}` 🔄 | Обновление | Да | role.manage | — |
| 'DELETE' | `/api/v1/role/delete/{public_id}` 🔄 | Удаление | Да | role.manage | — |

### Permissions — RPC Aliases

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| 'GET' | `/api/v1/permission/list` 🔄 | Список | Да | role.view | — |

### Teams — RPC Aliases

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| 'GET' | `/api/v1/team/list` 🔄 | Список | Да | team.manage | — |
| 'POST' | `/api/v1/team/create` 🔄 | Создание | Да | team.manage | — |
| 'GET' | `/api/v1/team/get/{public_id}` 🔄 | Получение | Да | team.manage | — |
| 'PATCH', 'PUT' | `/api/v1/team/update/{public_id}` 🔄 | Обновление | Да | team.manage | — |
| 'DELETE' | `/api/v1/team/delete/{public_id}` 🔄 | Удаление | Да | team.manage | — |

### Departments — RPC Aliases

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| 'GET' | `/api/v1/department/list` 🔄 | Список | Да | department.manage | — |
| 'POST' | `/api/v1/department/create` 🔄 | Создание | Да | department.manage | — |
| 'GET' | `/api/v1/department/get/{public_id}` 🔄 | Получение | Да | department.manage | — |
| 'PATCH', 'PUT' | `/api/v1/department/update/{public_id}` 🔄 | Обновление | Да | department.manage | — |
| 'DELETE' | `/api/v1/department/delete/{public_id}` 🔄 | Удаление | Да | department.manage | — |

### Clients — RPC Aliases

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| 'GET' | `/api/v1/client/list` 🔄 | Список | Да | client.manage | — |
| 'POST' | `/api/v1/client/create` 🔄 | Создание | Да | client.manage | — |
| 'GET' | `/api/v1/client/get/{public_id}` 🔄 | Получение | Да | client.manage | — |
| 'PATCH', 'PUT' | `/api/v1/client/update/{public_id}` 🔄 | Обновление | Да | client.manage | — |
| 'DELETE' | `/api/v1/client/delete/{public_id}` 🔄 | Удаление | Да | client.manage | — |
| 'GET' | `/api/v1/client/cabinet/projects` | Projects | Да | client.manage | — |
| 'GET' | `/api/v1/client/cabinet/project/{public_id}` | Project | Да | client.manage | — |
| 'GET' | `/api/v1/client/cabinet/project/{public_id}/tasks` | Tasks | Да | client.manage | — |

### Contacts — RPC Aliases

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| 'GET' | `/api/v1/contact/list` 🔄 | Список | Да | contact.manage | — |
| 'POST' | `/api/v1/contact/create` 🔄 | Создание | Да | contact.manage | — |
| 'GET' | `/api/v1/contact/get/{public_id}` 🔄 | Получение | Да | contact.manage | — |
| 'PATCH', 'PUT' | `/api/v1/contact/update/{public_id}` 🔄 | Обновление | Да | contact.manage | — |
| 'DELETE' | `/api/v1/contact/delete/{public_id}` 🔄 | Удаление | Да | contact.manage | — |

### Profile

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| 'GET' | `/api/v1/profile/get` 🔄 | Получение | Да | — | — |
| 'PATCH', 'PUT', 'POST' | `/api/v1/profile/update` 🔄 | Обновление | Да | — | — |
| 'GET' | `/api/v1/profile/preferences/get` | Получение | Да | — | — |
| 'PATCH', 'PUT', 'POST' | `/api/v1/profile/preferences/set` | Установка | Да | — | — |
| 'POST' | `/api/v1/profile/password/change` | Change | Да | — | — |

### Health & Version

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| 'GET' | `/.well-known/agent-card.json` | — | Нет | — | — |

### Feature Flags — RPC Aliases

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| 'GET' | `/api/v1/feature-flags/list` | Список | Да | feature_flag.manage | — |
| 'PATCH', 'PUT' | `/api/v1/feature-flags/update/{public_id}` | Обновление | Да | feature_flag.manage | — |

### Logs — Audit

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| 'GET' | `/api/v1/logs/audit/list` | Список | Да | logs.view | — |

### Companies — RPC Aliases

| Метод | Endpoint | Назначение | Auth | Permissions | Описание |
|-------|----------|------------|:---:|-------------|----------|
| 'GET' | `/api/v1/company/list` 🔄 | Список | Да | company.manage | — |
| 'POST' | `/api/v1/company/create` 🔄 | Создание | Да | company.manage | — |
| 'GET' | `/api/v1/company/get/{public_id}` 🔄 | Получение | Да | company.manage | — |
| 'PATCH', 'PUT' | `/api/v1/company/update/{public_id}` 🔄 | Обновление | Да | company.manage | — |
| 'DELETE' | `/api/v1/company/delete/{public_id}` 🔄 | Удаление | Да | company.manage | — |

---
**Итого незадокументированных маршрутов:** 234

**По секциям:**
- Security — Invitations: 3
- Security — Sessions: 3
- Security — Password Reset: 1
- Project — RPC Aliases: 10
- Task — RPC Aliases: 8
- Template — RPC Aliases: 4
- Recurring: 2
- Custom Fields — RPC Aliases: 2
- Workflow — RPC Aliases: 3
- SLA: 1
- SLA — RPC Aliases: 3
- Approvals — RPC Aliases: 1
- Recycle Bin: 3
- Import: 1
- Export: 1
- Comments — RPC Aliases: 6
- Notifications — RPC Aliases: 6
- Reminders — RPC Aliases: 5
- Calendar — RPC Aliases: 8
- Worklogs — RPC Aliases: 5
- Dashboard & Analytics — RPC Aliases: 4
- Search — RPC Aliases: 4
- Mentions — RPC Aliases: 3
- Reactions — RPC Aliases: 3
- Subscriptions — RPC Aliases: 3
- Favorites — RPC Aliases: 3
- Saved Views — RPC Aliases: 4
- Activity & Audit — RPC Aliases: 2
- Audit Logs — RPC Aliases: 3
- Settings — RPC Aliases: 4
- Settings — Retention: 2
- Organizations — RPC Aliases: 5
- Statuses — RPC Aliases: 6
- Admin — Role Matrix: 2
- Admin — Widgets: 2
- API Clients — RPC Aliases: 10
- Ops — RPC Aliases: 3
- Telemetry — RPC Aliases: 1
- Webhooks — RPC Aliases: 7
- Priorities — RPC Aliases: 5
- Tags — RPC Aliases: 5
- Task-Tag Binding — RPC Aliases: 3
- Milestones — RPC Aliases: 5
- Dependencies — RPC Aliases: 3
- Subtasks — RPC Aliases: 5
- Checklists — RPC Aliases: 10
- Users — RPC Aliases: 9
- Roles — RPC Aliases: 4
- Permissions — RPC Aliases: 1
- Teams — RPC Aliases: 5
- Departments — RPC Aliases: 5
- Clients — RPC Aliases: 8
- Contacts — RPC Aliases: 5
- Profile: 5
- Health & Version: 1
- Feature Flags — RPC Aliases: 2
- Logs — Audit: 1
- Companies — RPC Aliases: 5

### Возобновляемое выполнение в AI-чате

Отправка сообщения в чат `ai_agent` немедленно возвращает `ai_run`, `public_id` и `message_seq`. Клиент вызывает `POST /api/v1/chats/{public_id}/ai-run/step` для очередного шага и опрашивает статус, пока шаг выполняет другой клиент. После перезагрузки страницы выполнение восстанавливается. Статус содержит план с подтверждёнными результатами, прогресс, число шагов, ошибки и `retry_at` (Unix-секунды, 0 — можно продолжать). При паузе circuit breaker клиент опрашивает статус и автоматически продолжает после `retry_at`. Контекст инструментов остаётся приватным. Неизвестные результаты действий проверяются чтением записей, без автоматического повтора изменений. `waiting_input` требует ответа пользователя; `failed`, `paused` и `interrupted` сохраняют контекст для продолжения. Закрытие всех вкладок приостанавливает выполнение до повторного открытия чата.

Безопасность AI-чата: любое разрешённое изменение CRM требует `waiting_confirmation`. Только автор запроса может подтвердить конкретные сохранённые действия одноразовым `confirmation_token` (10 минут). Текст переписки не подтверждает операции. Перед исполнением повторно проверяются текущие RBAC и рабочее пространство; отмена очищает контекст. `confirmation` (токен, срок, действия) виден только автору. Ответы из общих и клиентских чатов доставляются в личный AI-чат автора: переход через `reply_chat_public_id`. Загрузка вложения не запускает AI. Каждая фактическая попытка провайдера резервирует глобальный и пользовательский бюджет запросов, токенов и параллельности, включая root; при превышении запуск приостанавливается с `retry_at`. TTL контекста задаётся `chat_runs_ttl_days` (по умолчанию 30 дней). Существующий AI cron и ограниченный CLI `api/scripts/ai_chat_budget_cleanup.php` очищают просроченные контексты и сирот. `/clear` очищает также скрытый контекст запусков. Источники с `[no-ai]` или `[confidential]` в заголовке либо `content_json.ai_excluded=true` исключаются из данных внешнего AI. Перед каждой попыткой удаляются распознаваемые секретные поля и фрагменты текста; шаблоны не распознают все произвольные секреты.


### Повтор отправки в AI-чат

Для сообщений сотрудников в любом чате можно передать `client_request_id` (16–80 ASCII букв, цифр, дефисов или подчёркиваний). После неопределённого сетевого результата повторите тот же идентификатор, текст и ID цитируемого сообщения. Сервер вернёт исходное сообщение и запуск без повторного выполнения. Идентификатор ограничен чатом и отправителем. Изменение содержимого при том же идентификаторе вызывает HTTP 409 `MESSAGE_REPLAY_CONFLICT`. Для нового сообщения используйте новый идентификатор. Сообщения без вызова AI сохраняются как обычная переписка.

### Адресация AI в чатах

Список и детали чата возвращают `ai_assistant` (доступность и идентификатор бота). В любом доступном сотруднику чате вызов через `@ai_agent`, `@agent`, login бота или ответ на сообщение бота. Цитата самого себя/другого человека без тега не вызывает AI. Простое сообщение без цитаты вызывает AI только без других людей и при наличии бота в участниках либо в чате `ai_agent`. Явный тег действует и с цитатой человека. Контекст — до 100 сообщений только этого чата до вызывающего сообщения; прошлый диалог не является разрешением на действия. Права — автора обращения; внешние пользователи не вызывают AI. Сотрудник с доступом к проектному клиентскому чату может продолжить свой run через staff fallback. Проверка шлюза должна быть успешна: health ok, нет incident/recheck. Недоступное обращение сохраняется с `ai_unavailable: true`, без запуска. Общая команда clear не удаляет историю. `ai_run` может возвращаться для любого типа чата. `client_request_id` поддерживается во всех чатах с прежними правилами replay/409.

Очередь AI-запросов последовательна для каждого вызывающего пользователя. Незавершённый запрос другого участника не блокирует его обращения; приватный статус и инструменты чужого запуска недоступны.

AI-транспорт использует общий временной бюджет для повторов и fallback (не более 110 секунд, меньше при установленном лимите PHP). `AI_PROVIDER_OUTPUT_TRUNCATED` означает неполную генерацию: обрезанный текст и инструменты не считаются выполненным действием; чат повторяет запрос с ограниченным увеличенным бюджетом токенов. Проверка шлюза учитывает токены рассуждений. Base URL с `/v1` не дублирует путь версии.

## Эндпоинты роя, безопасности и диагностики

| Метод | Endpoint | Auth | Права | Описание |
|---|---|---|---|---|
| GET | `/api/v1/api-clients/{public_id}/effective-access` | Yes | `api_client.view` | Read-only сводка эффективного доступа клиента в рамках организации: `scopes`, флаги `capabilities` (`is_read_only`, `can_delete`, `can_manage_roles`, `can_read_finance`, `can_coordinate_swarm`) и число доступных инструментов по MCP-профилям. Никогда не возвращает `plain_key` и `key_hash`. |
| POST | `/api/v1/tasks/{public_id}/description-patch` | Yes | `task.manage` | Атомарное обновление описания задачи (`mode: "patch"` со списком exact-once `{search, replace}` или `mode: "append_section"` с `{heading, body}`), лимит 100 KiB. Возвращает `422` при отсутствующей или неоднозначной цели патча. |
| GET | `/api/v1/projects/{public_id}/knowledge-bundle` | Yes | `project.manage`, `project.view` | Экспорт очищенного JSON-пакета (`bundle_version: 1`) из `project_lessons`, проектной `agent_memory` и `swarm_decisions` (до 100 записей на секцию; проходит через `SecretOutputRedactor`). |
| POST | `/api/v1/projects/{public_id}/knowledge-bundle/import` | Yes | `project.manage` | Идемпотентный импорт пакета знаний (до 512 KiB, до 100 записей на секцию) с дедупликацией в рамках организации актора. |

- `GET /api/v1/ops/system` (только root) дополнительно возвращает `storage_health` (boolean-флаги доступности записи для `locks`, `webhook_dedup`, `temp`, `logs` без утечки путей ФС) и `swarm_table_health` (оценку строк и размера таблиц роя/MCP на MySQL).
- `GET /api/v1/swarm/{run_id}/sync` поддерживает `ETag` и `If-None-Match` → `304 Not Modified`.
