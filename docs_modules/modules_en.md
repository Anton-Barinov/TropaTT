# TropaTT CRM Module Developer Guide

Start with the [WIP limit example](examples/modules/crm.wip-limit/). Compare its manifest with the [manifest reader](../upload/api/system/library/module/Manifest.php) and [module guide](../MODULE_DEVELOPMENT.md). Examples are separate from the stock installation.

---

## Table of Contents

1. [Module Subsystem Architecture](#1-module-subsystem-architecture)
2. [Module Anatomy, Directory Structure, and Autoloading (PSR-4 / ModuleAutoloader)](#2-module-anatomy-directory-structure-and-autoloading-psr-4--moduleautoloader)
3. [Manifest Specification (manifest.json)](#3-manifest-specification-manifestjson)
4. [Service Provider (AbstractModuleServiceProvider), DI Container, and RBAC](#4-service-provider-abstractmoduleserviceprovider-di-container-and-rbac)
5. [Event Bus: Complete ModuleEvents Catalog and HookManager](#5-event-bus-complete-moduleevents-catalog-and-hookmanager)
6. [Web UI Integration: Position Slots (PositionRegistry), Render Hooks, and i18n](#6-web-ui-integration-position-slots-positionregistry-render-hooks-and-i18n)
7. [Web and REST API Routing](#7-web-and-rest-api-routing)
8. [Asset Management (CSS, JS)](#8-asset-management-css-js)
9. [Database Migrations and Schema Lifecycle](#9-database-migrations-and-schema-lifecycle)
10. [Background Tasks: Cron Scheduler and Transactional Job Dispatcher](#10-background-tasks-cron-scheduler-and-transactional-job-dispatcher)
11. [Security, Static Code Validation, and Fault Isolation (Circuit Breaker)](#11-security-static-code-validation-and-fault-isolation-circuit-breaker)
12. [Packaging, Versioning, and Remote Installation](#12-packaging-versioning-and-remote-installation)
13. [Complete Reference Module: Acme Telegram Notifier](#13-complete-reference-module-acme-telegram-notifier)
14. [Model Context Protocol (MCP) Tools for AI Agents](#14-model-context-protocol-mcp-tools-for-ai-agents)

---

## 1. Module Subsystem Architecture

The TropaTT CRM module subsystem is designed according to **Zero-Daemon** principles, optimal performance under shared-hosting resource constraints (< 32 MB RAM, execution timeouts up to 25 seconds), and strict isolation of third-party extensions from the core.

### Core Architectural Principles

- **Zero-Core-Edits:** Modules extend CRM capabilities strictly via declarative contracts (`manifest.json`), UI injection points (`PositionRegistry`), event hooks (`HookManager`), and route definitions (`api_routes`, `web_routes`). Modifying the core codebase is forbidden.
- **Fault Tolerance:** Any failure or uncaught exception originating inside a module must never break core user flows. The core wraps each hook execution in `try-catch` blocks and employs an automated **Circuit Breaker** (`ModuleCircuitBreaker`) that trips upon 5 consecutive failures.
- **Static Security Audit:** Prior to installation and activation, every PHP file in the module is scanned by `ModuleCodeValidator` using lexical token analysis (`token_get_all`). Dangerous functions and system execution calls (`eval`, `exec`, `shell_exec`, `passthru`, `file_put_contents`, `unlink`, `dl`, `ffi`, etc.) cause immediate rejection.
- **Transactional Schema Migrations:** Modules can manage their own database tables and indices. Schema state transitions are tracked in the system table `module_migrations`, supporting automated rollbacks upon uninstallation (`_rollback.sql` or `.down.sql`).
- **Standardized Namespace Scheme:** Module classes are automatically registered under standard namespaces `Module\<VendorName>\<ModuleName>\...` by the core runtime class loader `ModuleAutoloader`.

### Architectural Scheme

```
+-----------------------------------------------------------------------------------+
|                                 TropaTT Core                                      |
|                                                                                   |
|   +-------------------+       +--------------------+       +------------------+   |
|   |   FrontController |       |    PositionRegistry|       |   HookManager    |   |
|   |   (Web & REST)    |       |  (UI Slots Engine) |       |  (Event Bus)     |   |
|   +---------+---------+       +---------+----------+       +--------+---------+   |
|             |                           |                           |             |
+-------------|---------------------------|---------------------------|-------------+
              |                           |                           |
              v                           v                           v
+-----------------------------------------------------------------------------------+
|                             PluginManager Runtime                                 |
|                                                                                   |
|  +--------------------+   +-----------------------+   +------------------------+  |
|  | ModuleCodeValidator|   | ModuleCircuitBreaker  |   | ModuleMigrationRunner  |  |
|  +--------------------+   +-----------------------+   +------------------------+  |
|                                                                                   |
|  +--------------------+   +-----------------------+   +------------------------+  |
|  | ModuleAssetManager |   |  ModuleCronScheduler  |   |  ModuleJobDispatcher   |  |
|  +--------------------+   +-----------------------+   +------------------------+  |
+-------------------------------------+---------------------------------------------+
                                      |
                                      v
+-----------------------------------------------------------------------------------+
|                        Extension Module (Vendor / Package)                        |
|                                                                                   |
|  +---------------+  +--------------------------+  +----------------------------+  |
|  | manifest.json |  | ServiceProvider.php      |  | Controllers & Models       |  |
|  +---------------+  +--------------------------+  +----------------------------+  |
|  +---------------+  +--------------------------+  +----------------------------+  |
|  | migrations/*.sql | assets/ (css, js)       |  | templates/ (*.twig / *.php)|  |
|  +---------------+  +--------------------------+  +----------------------------+  |
+-----------------------------------------------------------------------------------+
```

---

## 2. Module Anatomy, Directory Structure, and Autoloading (PSR-4 / ModuleAutoloader)

Each module resides in its dedicated directory inside the CRM modules directory:
`modules/{vendor}.{name}/` (in git/server root: `upload/modules/{vendor}.{name}/`).

A stock installation ships that directory empty — only its `.htaccess` is present. Modules are
installed on demand from the official marketplace (`marketplace.tropatt.com`) or by copying a
package into `modules/`; the ready-made examples live in `docs_modules/examples/modules/`.

### Module Naming Convention
- Identifier pattern: `^[a-z0-9]+\.[a-z0-9\-]+$` (lowercase letters, numbers, and dashes, max 64 chars).
- Examples: `crm.wip-limit`, `crm.slack-integration`, `acme.telegram-notifier`.

### Class Autoloading (`ModuleAutoloader`)
1. Vendor and module names with dashes are converted to **CamelCase**:
   - Directory: `modules/acme.telegram-notifier/`
   - Base namespace: `Module\Acme\TelegramNotifier\`
2. Classes are resolved across two subdirectories: first `api/`, then `web/`:
   - `Module\Acme\TelegramNotifier\Service\Notifier` is looked up in:
     1. `modules/acme.telegram-notifier/api/Service/Notifier.php`
     2. `modules/acme.telegram-notifier/api/service/Notifier.php`
     3. `modules/acme.telegram-notifier/web/Service/Notifier.php`
     4. `modules/acme.telegram-notifier/web/service/Notifier.php`

### Canonical Directory Tree

```
modules/acme.telegram-notifier/
├── manifest.json                      # Declarative module manifest (mandatory)
├── README.md                          # Module documentation and usage
├── api/                               # Backend & REST API logic
│   ├── TelegramNotifierServiceProvider.php  # Module Service Provider
│   ├── config/
│   │   └── routes.php                 # REST API route definitions
│   ├── controller/
│   │   └── ApiTelegramController.php  # API Controller
│   ├── service/
│   │   ├── TelegramService.php        # Business service
│   │   └── TelegramQueue.php          # Outbox queue
│   ├── hook/
│   │   └── StatusHook.php             # Core event listeners
│   ├── cron/
│   │   └── QueueWorkerHandler.php     # Scheduled cron handler
│   └── migrations/                    # SQL migrations
│       ├── 001_create_tables.sql
│       └── 001_create_tables_rollback.sql
└── web/                               # Frontend & UI positions
    ├── config/
    │   └── routes.php                 # Web page routes
    ├── controller/
    │   └── WebSettingsController.php  # Web page controller
    ├── position/
    │   └── TaskSidebarPanel.php       # UI slot renderer for task sidebar
    ├── template/
    │   └── page/
    │       └── settings.php           # Page view template
    ├── language/                      # i18n translations
    │   ├── ru-ru.php
    │   └── en-us.php
    └── assets/                        # Public static assets
        ├── css/
        │   └── widget.css
        └── js/
            └── widget.js
```

---

## 3. Manifest Specification (manifest.json)

The `manifest.json` file is parsed and validated by `Api\System\Library\Module\PluginManager`.

| Field | Type | Required | Description | Example |
|---|---|:---:|---|---|
| `name` | `string` | **Yes** | Unique module identifier (`^[a-z0-9]+\.[a-z0-9\-]+$`) | `"acme.telegram-notifier"` |
| `version` | `string` | **Yes** | Semantic version string (`SemVer`: `X.Y.Z`) | `"1.2.0"` |
| `vendor` | `string` | **Yes** | Organization or vendor handle | `"acme"` |
| `author` | `string` | **Yes** | Author name or handle | `"Anton Barinov"` |
| `author_url` | `string` | No | Link to developer profile or project site | `"https://github.com/Anton-Barinov"` |
| `title` | `string` | **Yes** | Human-readable title displayed in the CRM UI | `"Telegram Notifier"` |
| `description` | `string` | **Yes** | Concise description of the module | `"Sends instant Telegram alerts on task updates."` |
| `license` | `string` | No | License identifier | `"MIT"` |
| `category` | `string` | No | Catalog category (`integration`, `productivity`, `crm`, `finance`, `migration`) | `"integration"` |
| `core_version` | `string` | No | Required core version constraint (default: `>=1.0.0`) | `">=1.0.0"` |
| `dependencies` | `array` | No | Dependent module objects `[{"name": "..."}]` | `[]` |
| `require_permissions` | `array` | No | Required core RBAC permissions | `["tasks.read"]` |
| `events` | `array` | No | Subscribed core domain events | `["task.created", "intake.created"]` |
| `service_provider` | `string` | No | FQCN of the service provider | `"Module\\Acme\\TelegramNotifier\\TelegramNotifierServiceProvider"` |
| `api_routes` | `string` | No | Relative path to REST API routes file | `"api/config/routes.php"` |
| `web_routes` | `string` | No | Relative path to Web routes file | `"web/config/routes.php"` |
| `mcp_tools` | `array` | No | Module MCP tools declared for AI agents | See Section 14 |
| `migrations` | `string` | No | Relative path to SQL migrations directory | `"api/migrations/"` |
| `positions` | `object` | No | UI slot renderers map | See Section 6 |
| `assets` | `object` | No | CSS and JS assets map | See Section 8 |

---

## 4. Service Provider (AbstractModuleServiceProvider), DI Container, and RBAC

The service provider extends `Api\System\Library\Module\AbstractModuleServiceProvider`.

### Lifecycle Methods
- **`register(Container $container): void`**: Binds services and singletons into the container. Never execute side effects or query other modules here.
- **`boot(Container $container): void`**: Executed after all providers are registered. Used to subscribe to hooks in `HookManager`.

### RBAC Permission Registration
Permission strings returned by `getPermissions()` are automatically registered by the core into `PermissionRepository::ensureRegistry()`, making them immediately assignable to user roles in the CRM settings.

---

## 5. Event Bus: Complete ModuleEvents Catalog and HookManager

Hook handlers receive the event context **by reference**:
```php
function (array &$context): void
```

### Complete ModuleEvents Constants Catalog (35+ events)

```php
namespace Api\System\Library\Module;

final class ModuleEvents
{
    // Task lifecycle (TaskController)
    public const TASK_CREATED          = 'task.created';
    public const TASK_UPDATED          = 'task.updated';
    public const TASK_STATUS_CHANGED   = 'task.status_changed';
    public const TASK_ASSIGNEE_CHANGED = 'task.assignee_changed';
    public const TASK_DELETED          = 'task.deleted';

    // Project lifecycle (ProjectController)
    public const PROJECT_CREATED       = 'project.created';
    public const PROJECT_UPDATED       = 'project.updated';
    public const PROJECT_DELETED       = 'project.deleted';

    // User lifecycle (UserController)
    public const USER_CREATED          = 'user.created';
    public const USER_UPDATED          = 'user.updated';
    public const USER_DELETED          = 'user.deleted';

    // Work cycles / sprints (WorkCycleController)
    public const CYCLE_CREATED         = 'cycle.created';
    public const CYCLE_STARTED         = 'cycle.started';
    public const CYCLE_COMPLETED       = 'cycle.completed';
    public const CYCLE_REOPENED        = 'cycle.reopened';
    public const CYCLE_ARCHIVED        = 'cycle.archived';
    public const CYCLE_DELETED         = 'cycle.deleted';

    // CRM records (clients, counterparties, contacts, companies, organizations)
    public const CLIENT_CREATED        = 'client.created';
    public const CLIENT_UPDATED        = 'client.updated';
    public const CLIENT_DELETED        = 'client.deleted';
    public const COUNTERPARTY_CREATED  = 'counterparty.created';
    public const COUNTERPARTY_UPDATED  = 'counterparty.updated';
    public const COUNTERPARTY_DELETED  = 'counterparty.deleted';
    public const CONTACT_CREATED       = 'contact.created';
    public const CONTACT_UPDATED       = 'contact.updated';
    public const CONTACT_DELETED       = 'contact.deleted';
    public const COMPANY_CREATED       = 'company.created';
    public const COMPANY_UPDATED       = 'company.updated';
    public const COMPANY_DELETED       = 'company.deleted';
    public const ORGANIZATION_CREATED  = 'organization.created';
    public const ORGANIZATION_UPDATED  = 'organization.updated';
    public const ORGANIZATION_DELETED  = 'organization.deleted';

    // Taxonomy and configuration entities
    public const TAG_CREATED           = 'tag.created';
    public const TAG_UPDATED           = 'tag.updated';
    public const TAG_DELETED           = 'tag.deleted';
    public const STATUS_CREATED        = 'status.created';
    public const STATUS_UPDATED        = 'status.updated';
    public const STATUS_DELETED        = 'status.deleted';
    public const PRIORITY_CREATED      = 'priority.created';
    public const PRIORITY_UPDATED      = 'priority.updated';
    public const PRIORITY_DELETED      = 'priority.deleted';
    public const CUSTOM_FIELD_CREATED  = 'custom_field.created';
    public const CUSTOM_FIELD_UPDATED  = 'custom_field.updated';
    public const CUSTOM_FIELD_DELETED  = 'custom_field.deleted';

    // Collaboration, files and chat
    public const COMMENT_ADDED         = 'comment.added';
    public const FILE_UPLOADED         = 'file.uploaded';
    public const CHAT_MESSAGE_CREATED  = 'chat.message_created';
    public const CHAT_MESSAGE_UPDATED  = 'chat.message_updated';
    public const CHAT_MESSAGE_DELETED  = 'chat.message_deleted';

    // Intake pipeline (IntakeController / IntakeService)
    public const INTAKE_CREATED        = 'intake.created';
    public const INTAKE_UPDATED        = 'intake.updated';
    public const INTAKE_ACCEPTED       = 'intake.accepted';
    public const INTAKE_REJECTED       = 'intake.rejected';
    public const INTAKE_REOPENED       = 'intake.reopened';
    public const INTAKE_DELETED        = 'intake.deleted';

    // Calendar events (CalendarController)
    public const CALENDAR_EVENT_CREATED = 'calendar_event.created';
    public const CALENDAR_EVENT_UPDATED = 'calendar_event.updated';
    public const CALENDAR_EVENT_DELETED = 'calendar_event.deleted';

    // Worklog (WorklogController / WorklogService)
    public const WORKLOG_CREATED       = 'worklog.created';
    public const WORKLOG_UPDATED       = 'worklog.updated';
    public const WORKLOG_DELETED       = 'worklog.deleted';

    // Knowledge Base (KnowledgeController / KnowledgeService)
    public const KNOWLEDGE_PAGE_CREATED   = 'knowledge_page.created';
    public const KNOWLEDGE_PAGE_UPDATED   = 'knowledge_page.updated';
    public const KNOWLEDGE_PAGE_PUBLISHED = 'knowledge_page.published';
    public const KNOWLEDGE_PAGE_ARCHIVED  = 'knowledge_page.archived';
    public const KNOWLEDGE_PAGE_DELETED   = 'knowledge_page.deleted';

    // Core UI rendering (Web\Core\Controller)
    public const RENDER_BEFORE         = 'render.before';
    public const RENDER_AFTER          = 'render.after';
}
```

---

## 6. Web UI Integration: Position Slots (PositionRegistry), Render Hooks, and i18n

### Supported Template Slots
- `task.detail.sidebar`: Sidebar of task detail page (`view/template/page/task_detail.php`).
- `project.detail.sidebar`: Sidebar of project details.
- `gantt.content.after`: Under Gantt chart.
- `kanban.board.after`: Under Kanban board.
- `tasks.list.after`: Under task list table.
- `calendar.content.after`: Under calendar view.
- `counterparties.content.after`: Under counterparties list.
- `profile.content.after`: Under profile page.
- `dashboard.content.after`: Under dashboard widgets.

### Slot Renderer Implementation
```php
<?php
declare(strict_types=1);

namespace Module\Acme\TelegramNotifier\Position;

final class TaskSidebarPanel
{
    public static function render(array $context): string
    {
        $taskPublicId = htmlspecialchars((string)($context['task_public_id'] ?? ''), ENT_QUOTES, 'UTF-8');
        return '<div class="crm-card mb-3" data-task-public-id="' . $taskPublicId . '">'
            . '<div class="crm-side-card-head"><h2 class="h6 mb-0">Telegram Notifier</h2></div>'
            . '<div class="p-3 small text-muted">Telegram alerts active for this task.</div>'
            . '</div>';
    }
}
```

---

## 7. Web and REST API Routing

### REST API Routing (`api/config/routes.php`)
**Core Prefixing Rule:** The core router automatically mounts module API routes under:
`/_module/{vendor}.{name}`

```php
<?php
declare(strict_types=1);

use Module\Acme\TelegramNotifier\Controller\ApiTelegramController;

return [
    [
        'methods'    => ['GET'],
        'route'      => '/settings', // Mounted as /_module/acme.telegram-notifier/settings
        'controller' => ApiTelegramController::class,
        'action'     => 'getSettings',
        'auth'       => true,
    ],
];
```

Controllers return `Api\System\Library\Http\JsonResponse::success(...)` or `JsonResponse::error(...)`.

### Route Validation (`ModuleRouteValidator`) and Connector Primitives
To guarantee core stability and strict tenant isolation, all module routes are inspected via `ModuleRouteValidator`:
- **Allowed HTTP methods:** `GET`, `POST`, `PUT`, `PATCH`, `DELETE`.
- **Path Traversal Guard:** Segments containing `..` or unsafe path characters are rejected.
- **Namespace Confinement:** Controller classes must reside under the `Module\<VendorName>\<ModuleName>\...` namespace.
- **No Wildcard Permissions:** Permissions such as `all`, `*`, or `superadmin` fail closed.
- **Workspace Scoping (`workspace_required: true`):**
  - Requires an active authenticated session and valid organization context.
  - Automatically initializes and binds an immutable `ModuleExecutionContext` to the execution pipeline.
- **Idempotency (`idempotency: true`):**
  - Prevents duplicate webhook processing via `ConnectorIdempotencyStore`.
  - Claims transactions using the `Idempotency-Key` HTTP header or payload hash.

#### Shared Connector Primitives:
- **`ConnectorCredentialStore`:** Secure per-module, per-organization AES-256-GCM encrypted credential storage (`setSecret`, `getSecret`, `hasSecret`, `deleteSecret`).
- **`SignatureService`:** Cryptographic HMAC signature verification over the raw incoming request body (`php://input`) with replay attack protection.

### Web Interface Routing (`web/config/routes.php`)
```php
<?php
declare(strict_types=1);

use Module\Acme\TelegramNotifier\Controller\WebSettingsController;

return [
    'module-telegram-settings' => [WebSettingsController::class, 'index'],
];
```

---

## 8. Asset Management (CSS, JS)

Declared in `manifest.json` under `assets`:
- `css` & `js`: Global resources loaded on every CRM view.
- `css_routes` & `js_routes`: Scoped resources loaded only on specific route keys (e.g. `"task-detail"`).

---

## 9. Database Migrations and Schema Lifecycle

Migrations live in `api/migrations/` and run transactionally during install/upgrade, recorded in `module_migrations`.
Supported file conventions:
- `001_create_tables.sql` (up) and `001_create_tables_rollback.sql` (down)
- `001_init.up.sql` (up) and `001_init.down.sql` (down)

Guidelines:
- Keep migrations idempotent and MySQL 8.0+ / MariaDB 10.4+ compatible.
- Never alter an already released migration; add a new numbered file.
- Include explicit `organization_id` scoping columns and indexes on tenant-owned tables.
- Do not rely on `PDO::ATTR_EMULATE_PREPARES` being enabled — use distinct placeholder names in queries.
- See the detailed Russian reference in [modules_ru.md](modules_ru.md) and the example modules under [examples/modules/](examples/modules/).

---

## 10. Background Tasks: Cron Scheduler and Transactional Job Dispatcher

- **`ModuleCronScheduler`**: Handler classes must be under `Api\...` or `Module\...` namespaces. Allowed method names: `run`, `execute`, `handle`, `process`, `freshnessScan`, `draftsCleanup`, `versionsCleanup`, `reindexSearch`, `purgeTrash`, `captureDaily`, `autoClosePeriods`, `dispatchQueue`. The list mirrors the registrations in `App::initModuleSystem()` and is pinned by the `cron_handler_allowlist_contract_unit.php` unit test.
- **`ModuleJobDispatcher`**: Enqueue workspace-scoped jobs with an explicit `ModuleExecutionContext`. Full payload, workspace, correlation and idempotency key are stored in the additive `module_job_contexts` table, so old `module_jobs` tables need no blocking rewrite. The handler must be under its module namespace and implement `WorkspaceModuleJobInterface::handle(array $payload, ModuleExecutionContext $context): void` with a no-argument constructor. Jobs without authoritative legacy context pause for review; inactive modules cannot run jobs. Payloads are capped at 1 MiB, a stale running lease is reclaimed after ten minutes, and handlers must be idempotent. The existing web/CLI cron and the authorized admin job runner process bounded batches (up to five jobs or eight seconds between jobs), without a daemon or Redis. Without cron, interactive CRM remains available and an admin can run jobs manually.
- **Queue Execution & Observability**:
  - `POST /api/v1/modules/queue/tick`: Admin-authorized endpoint to trigger processing of the next bounded job batch (`ModuleJobDispatcher::runBatch()`).
  - `GET /api/v1/modules/diagnostics`: Aggregates module health status, queue volumes (`pending`, `failed`, `paused_legacy`), and diagnostic error logs.

---

## 11. Security, Static Code Validation, and Fault Isolation (Circuit Breaker)

- **`ModuleCodeValidator`**: Lexical analysis disallows `eval`, `exec`, `system`, `shell_exec`, `passthru`, `popen`, `proc_open`, `pcntl_exec`, `assert`, `create_function`, `include`, `file_put_contents`, `unlink`, `rmdir`, `chmod`, `chown`, `dl`, `ffi`.
- **`ModuleCircuitBreaker`**: 5 consecutive failures switch state to `OPEN`, isolating the module. After 60 seconds, `HALF_OPEN` permits trial requests.
- **Asset Delivery**: Serve CSS/JS via `upload/web/module-asset.php?f=...` to avoid Apache/shared-hosting `403 Forbidden` rules on module directories.
- **RBAC & Workspace Isolation**: Enforce `required_permissions`, `ModuleExecutionContext`, and `organization_id` scoping on every REST route, MCP tool, and background job. Do not expose `cost_rate`, `bill_rate`, `cost_amount`, or `bill_amount` to non-root actors.
- **File Uploads & External Calls**: Validate request size, MIME/signature, generated filenames, and deny traversal/symlinks. Outbound HTTP requests must validate URLs against private/loopback IPs (SSRF) and disable automatic redirects (`CURLOPT_FOLLOWLOCATION = false`).

---

## 12. Packaging, Versioning, and Remote Installation

- Package as a flat ZIP archive containing `manifest.json` at the archive root (semantic `version`, unique `name`, declared permissions, routes, assets, and optional `mcp_tools`).
- Direct URL/ZIP installs via `ModuleRemoteInstaller::installFromUrl()` enforce SSRF protection, archive safety checks (no path traversal or symlinks), and `MODULE_SIGNING_KEY` signature verification (fail-closed when missing).
- Official marketplace packages are verified using TLS + SHA-256 hash pinning.
- After unpacking, the installer sets `0755` on directories, `0644` on files, and resets OPcache when `opcache_reset()` is available.

---

## 13. Complete Reference Module: Acme Telegram Notifier

### manifest.json
```json
{
  "name": "acme.telegram-notifier",
  "version": "1.0.0",
  "vendor": "acme",
  "author": "Anton Barinov",
  "author_url": "https://github.com/Anton-Barinov",
  "title": "Telegram Notifier",
  "description": "Telegram notifications for task events in TropaTT CRM",
  "category": "integration",
  "license": "MIT",
  "core_version": ">=1.0.0",
  "dependencies": [],
  "require_permissions": ["tasks.read"],
  "service_provider": "Module\\Acme\\TelegramNotifier\\TelegramNotifierServiceProvider",
  "api_routes": "api/config/routes.php",
  "web_routes": "web/config/routes.php",
  "migrations": "api/migrations/",
  "config_defaults": {
    "bot_token": "",
    "chat_id": ""
  },
  "positions": {
    "task.detail.sidebar": [
      {
        "renderer": "Module\\Acme\\TelegramNotifier\\Position\\TaskSidebarPanel::render",
        "priority": 15,
        "key": "telegram_panel"
      }
    ]
  },
  "hooks": {}
}
```

> 💡 **Reference Integration Connector (`crm.fixture-connector`):**  
> A complete reference connector demonstrating the full integration pipeline:  
> `Core Event → Background Job → Workspace Context (ModuleExecutionContext) → Secured REST API → MCP Tool (ModuleMcpToolInterface) → Diagnostics & Observability`  
> is published at [`docs_modules/examples/modules/crm.fixture-connector/`](examples/modules/crm.fixture-connector).

---

### Reference Source (`ServiceProvider` and full example)
The full runnable reference connector (manifest, service provider, event subscribers, queue jobs, workspace-scoped migrations, REST routes, and MCP tools) lives in [`docs_modules/examples/modules/crm.fixture-connector/`](examples/modules/crm.fixture-connector).

## 14. Model Context Protocol (MCP) Tools for AI Agents

TropaTT CRM provides native integration with autonomous AI agents via the Model Context Protocol (MCP). Extension modules can declare their own tools, automatically discoverable and callable by AI agents.

### 1. Declaration in `manifest.json`

Modules declare their tools in the `mcp_tools` array:

```json
"mcp_tools": [
  {
    "name": "fixture_connector_ping",
    "description": "Ping the fixture connector and return workspace diagnostic status",
    "handler": "Module\\Crm\\FixtureConnector\\Mcp\\PingTool",
    "permissions": ["settings.view"],
    "mode": "all",
    "workspace_required": true,
    "input_schema": {
      "type": "object",
      "properties": {
        "echo": {
          "type": "string",
          "description": "Optional echo text"
        }
      },
      "additionalProperties": false
    }
  }
]
```

### 2. The `ModuleMcpToolInterface`

Tool handlers must implement `Api\System\Library\Module\Mcp\ModuleMcpToolInterface`:

```php
namespace Module\Crm\FixtureConnector\Mcp;

use Api\System\Library\Container;
use Api\System\Library\Module\Mcp\ModuleMcpToolInterface;
use Api\System\Library\Module\ModuleExecutionContext;

final class PingTool implements ModuleMcpToolInterface
{
    public function execute(array $arguments, ModuleExecutionContext $context, Container $container): array
    {
        return [
            'status' => 'ok',
            'organization_id' => $context->organizationId,
            'echo' => (string)($arguments['echo'] ?? 'pong'),
        ];
    }
}
```

### 3. Profiles and Discovery (Toolsets)

- **`core` (default)**: Restricted strictly to the 27 core mega-tools. Module tools are excluded to prevent context inflation.
- **`all`**: Full core catalog + tools of all active modules.
- **`modules`**: Tools of all active modules without repeating core tools.
- **`module:<vendor.name>`**: Tools of a specific module (e.g. `module:crm.fixture-connector`).

### 4. Security and Redaction

- **Strict schema**: JSON schemas must declare `additionalProperties: false`.
- **Tenant scoping**: When `workspace_required: true`, calls fail closed without an authorized workspace context.
- **Secret redaction**: Sensitive keys (tokens, passwords, API keys) in results are sanitized before returning to AI agents.
- **Fail-Closed**: Disabling or uninstalling a module immediately removes its tools from discovery and blocks execution.

- **Governance hints**: optional `annotations` (`readOnlyHint`, `destructiveHint`, `idempotentHint`, `openWorldHint`) or shorthand `read_only`, `destructive`, `idempotent`, `open_world` booleans; defaults are conservative (non-read-only, destructive, non-idempotent, open-world).
- **Output contracts**: optional `output_schema` JSON object schema (with `type`) validates structured MCP output; violations fail closed with `INVALID_OUTPUT`. Module list results are wrapped as `{"items": [...]}` for object-shaped `structuredContent`.
- **Approval & idempotency**: mutating module tools support `Idempotency-Key` replay; set `requires_approval: true` to add `dry_run` previews and the shared single-use MCP approval workflow. The global `CRM_MCP_MODULES_ENABLED=0` kill switch disables all module tools.
---

*Documentation updated for TropaTT CRM 2026 Core Release.*
