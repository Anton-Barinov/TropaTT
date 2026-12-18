# TropaTT CRM 模块开发者指南

从 [WIP 限制示例](examples/modules/crm.wip-limit/) 开始，对照[清单读取代码](../upload/api/system/library/module/Manifest.php)和[模块指南](../MODULE_DEVELOPMENT.md)检查其清单。示例与标准安装包分开提供。

---

## 目录

1. [模块子系统架构](#1-模块子系统架构)
2. [模块剖析、目录结构与自动加载 (PSR-4 / ModuleAutoloader)](#2-模块剖析目录结构与自动加载-psr-4--moduleautoloader)
3. [清单规范 (manifest.json)](#3-清单规范-manifestjson)
4. [服务提供者 (AbstractModuleServiceProvider)、DI 容器与 RBAC](#4-服务提供者-abstractmoduleserviceproviderdi-容器与-rbac)
5. [事件总线：ModuleEvents 完整目录与 HookManager](#5-事件总线moduleevents-完整目录与-hookmanager)
6. [Web UI 集成：位置插槽 (PositionRegistry)、渲染钩子与国际化 (i18n)](#6-web-ui-集成位置插槽-positionregistry渲染钩子与国际化-i18n)
7. [Web 与 REST API 路由系统](#7-web-与-rest-api-路由系统)
8. [静态资源管理 (Assets: CSS, JS)](#8-静态资源管理-assets-css-js)
9. [数据库迁移与模式生命周期](#9-数据库迁移与模式生命周期)
10. [后台任务：Cron 调度器与事务任务队列](#10-后台任务cron-调度器与事务任务队列)
11. [安全性、静态代码审查与故障隔离 (熔断器 Circuit Breaker)](#11-安全性静态代码审查与故障隔离-熔断器-circuit-breaker)
12. [打包、版本控制与远程安全安装](#12-打包版本控制与远程安全安装)
13. [完整参考模块：Acme Telegram Notifier](#13-完整参考模块acme-telegram-notifier)
14. [面向 AI Agent 的 Model Context Protocol (MCP) 工具集成](#14-面向-ai-agent-的-model-context-protocol-mcp-工具集成)

---

## 1. 模块子系统架构

TropaTT CRM 模块子系统遵循 **Zero-Daemon** 原则构建，专门针对共享主机环境（< 32 MB 内存，25 秒超时限制）进行极致优化，并实现扩展模块与核心代码之间的严格解耦。

### 核心架构原则

- **零核心修改 (Zero-Core-Edits):** 模块仅通过声明式清单 (`manifest.json`)、UI 插槽 (`PositionRegistry`)、事件钩子 (`HookManager`) 以及专用路由定义 (`api_routes`, `web_routes`) 扩展功能。严禁修改核心代码。
- **故障容错与熔断隔离:** 模块内的任何异常绝不能导致核心业务崩溃。核心层对所有 Hook 执行采用 `try-catch` 隔离，并由 `ModuleCircuitBreaker` 提供连续 5 次错误后的自动熔断保护。
- **静态安全代码审计:** 在安装和激活前，模块内的所有 PHP 文件都会经由 `ModuleCodeValidator` 进行词法标记分析 (`token_get_all`)。任何危险系统调用 (`eval`, `exec`, `shell_exec`, `passthru`, `file_put_contents`, `unlink`, `dl`, `ffi` 等) 均会导致模块被立即拒绝。
- **事务性模式迁移:** 模块可维护独立的数据库表和索引。所有架构变更均受控记录在系统表 `module_migrations` 中，卸载时支持逆向自动回滚 (`_rollback.sql` 或 `.down.sql`)。
- **统一命名空间规则:** 模块类均由核心加载器 `ModuleAutoloader` 自动注册在命名空间 `Module\<VendorName>\<ModuleName>\...` 下。

---

## 2. 模块剖析、目录结构与自动加载 (PSR-4 / ModuleAutoloader)

模块放置在 CRM 模块根目录下的专用子文件夹中：`modules/{vendor}.{name}/`。

标准安装的模块目录是空的，其中只有 `.htaccess`。模块按需从官方市场（`marketplace.tropatt.com`）安装，
或直接将安装包复制到 `modules/` 目录；现成的示例模块发布在 `docs_modules/examples/modules/`。

### 模块命名规范
- 格式正则：`^[a-z0-9]+\.[a-z0-9\-]+$`（仅允许小写字母、数字及中划线，最多 64 字符）。
- 示例：`crm.wip-limit`, `crm.slack-integration`, `acme.telegram-notifier`。

### 类自动加载规则 (`ModuleAutoloader`)
1. 连字符自动转为 **CamelCase**：
   - 目录：`modules/acme.telegram-notifier/`
   - 基础命名空间：`Module\Acme\TelegramNotifier\`
2. 跨目录解析（依次在 `api/` 和 `web/` 下检索）：
   - `Module\Acme\TelegramNotifier\Service\Notifier` 将自动在 `api/Service/` 或 `web/Service/` 找到对应文件。

### 标准模块目录结构

```
modules/acme.telegram-notifier/
├── manifest.json                      # 模块声明清单（必填）
├── README.md                          # 模块使用说明
├── api/                               # 后端与 REST API 业务逻辑
│   ├── TelegramNotifierServiceProvider.php  # 服务提供者
│   ├── config/
│   │   └── routes.php                 # REST API 路由配置
│   ├── controller/
│   │   └── ApiTelegramController.php  # API 控制器
│   ├── service/
│   │   ├── TelegramService.php        # 核心服务
│   │   └── TelegramQueue.php          # 队列模型
│   ├── hook/
│   │   └── StatusHook.php             # 事件钩子监听器
│   ├── cron/
│   │   └── QueueWorkerHandler.php     # 定时任务处理器
│   └── migrations/                    # SQL 数据库迁移脚本
│       ├── 001_create_tables.sql
│       └── 001_create_tables_rollback.sql
└── web/                               # 前端与界面插槽
    ├── config/
    │   └── routes.php                 # Web 界面路由
    ├── controller/
    │   └── WebSettingsController.php  # Web 页面控制器
    ├── position/
    │   └── TaskSidebarPanel.php       # 任务侧边栏 UI 插槽渲染器
    ├── template/
    │   └── page/
    │       └── settings.php           # 页面视图模板
    ├── language/                      # 多语言包
    │   ├── ru-ru.php
    │   └── en-us.php
    └── assets/                        # 静态资源
        ├── css/
        │   └── widget.css
        └── js/
            └── widget.js
```

---

## 3. 清单规范 (manifest.json)

`manifest.json` 由 `Api\System\Library\Module\PluginManager` 在启动阶段解析校验：

| 字段 | 类型 | 必填 | 说明 | 示例 |
|---|---|:---:|---|---|
| `name` | `string` | **是** | 唯一模块标识符 (`^[a-z0-9]+\.[a-z0-9\-]+$`) | `"acme.telegram-notifier"` |
| `version` | `string` | **是** | 语义化版本号 (`SemVer`: `X.Y.Z`) | `"1.2.0"` |
| `vendor` | `string` | **是** | 开发者或组织标识 | `"acme"` |
| `author` | `string` | **是** | 作者姓名或标识 | `"Anton Barinov"` |
| `title` | `string` | **是** | CRM 界面显示的模块友好名称 | `"Telegram 通知中心"` |
| `description` | `string` | **是** | 模块功能描述 | `"在任务状态变更时发送实时 Telegram 提醒。"` |
| `license` | `string` | 否 | 开源或商业许可证 | `"MIT"` |
| `category` | `string` | 否 | 模块分类 (`integration`, `productivity`, `crm`, `finance`, `migration`) | `"integration"` |
| `core_version` | `string` | 否 | 核心版本依赖限制 (默认 `>=1.0.0`) | `">=1.0.0"` |
| `dependencies` | `array` | 否 | 依赖模块列表 | `[]` |
| `require_permissions` | `array` | 否 | 模块所需的系统 RBAC 权限代码 | `["tasks.read"]` |
| `events` | `array` | 否 | 订阅的核心领域事件列表 | `["task.created", "intake.created"]` |
| `service_provider` | `string` | 否 | 服务提供者类完整命名空间 (FQCN) | `"Module\\Acme\\TelegramNotifier\\TelegramNotifierServiceProvider"` |
| `api_routes` | `string` | 否 | API 路由配置文件路径 | `"api/config/routes.php"` |
| `web_routes` | `string` | 否 | Web 路由配置文件路径 | `"web/config/routes.php"` |
| `mcp_tools` | `array` | 否 | 声明的 AI Agent MCP 工具列表 | 见第 14 节 |
| `migrations` | `string` | 否 | 数据库迁移目录路径 | `"api/migrations/"` |
| `positions` | `object` | 否 | UI 插槽渲染器映射表 | 见第 6 节 |
| `assets` | `object` | 否 | 静态 CSS/JS 资源映射配置 | 见第 8 节 |

---

## 4. 服务提供者 (AbstractModuleServiceProvider)、DI 容器与 RBAC

模块继承 `Api\System\Library\Module\AbstractModuleServiceProvider`：
- **`register(Container $container): void`**: 注册服务与单例。禁止在此阶段调用其他外部服务。
- **`boot(Container $container): void`**: 运行期初始化。注册 HookManager 监听器。
- **`getPermissions(): array`**: 声明的权限会自动同步到系统角色权限列表 (`PermissionRepository::ensureRegistry()`)。

---

## 5. 事件总线：ModuleEvents 完整目录与 HookManager

Hook 处理器的上下文通过引用传递：`function (array &$context): void`。
### ModuleEvents 完整常量目录（35+ 事件）

```php
namespace Api\System\Library\Module;

final class ModuleEvents
{
    // 任务生命周期 (TaskController)
    public const TASK_CREATED          = 'task.created';
    public const TASK_UPDATED          = 'task.updated';
    public const TASK_STATUS_CHANGED   = 'task.status_changed';
    public const TASK_ASSIGNEE_CHANGED = 'task.assignee_changed';
    public const TASK_DELETED          = 'task.deleted';

    // 项目生命周期 (ProjectController)
    public const PROJECT_CREATED       = 'project.created';
    public const PROJECT_UPDATED       = 'project.updated';
    public const PROJECT_DELETED       = 'project.deleted';

    // 用户生命周期 (UserController)
    public const USER_CREATED          = 'user.created';
    public const USER_UPDATED          = 'user.updated';
    public const USER_DELETED          = 'user.deleted';

    // 工作周期 / 迭代 (WorkCycleController)
    public const CYCLE_CREATED         = 'cycle.created';
    public const CYCLE_STARTED         = 'cycle.started';
    public const CYCLE_COMPLETED       = 'cycle.completed';
    public const CYCLE_REOPENED        = 'cycle.reopened';
    public const CYCLE_ARCHIVED        = 'cycle.archived';
    public const CYCLE_DELETED         = 'cycle.deleted';

    // CRM 记录（客户、交易对手、联系人、公司、组织）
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

    // 分类与配置实体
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

    // 协作、文件与聊天
    public const COMMENT_ADDED         = 'comment.added';
    public const FILE_UPLOADED         = 'file.uploaded';
    public const CHAT_MESSAGE_CREATED  = 'chat.message_created';
    public const CHAT_MESSAGE_UPDATED  = 'chat.message_updated';
    public const CHAT_MESSAGE_DELETED  = 'chat.message_deleted';

    // 进件处理 (IntakeController / IntakeService)
    public const INTAKE_CREATED        = 'intake.created';
    public const INTAKE_UPDATED        = 'intake.updated';
    public const INTAKE_ACCEPTED       = 'intake.accepted';
    public const INTAKE_REJECTED       = 'intake.rejected';
    public const INTAKE_REOPENED       = 'intake.reopened';
    public const INTAKE_DELETED        = 'intake.deleted';

    // 日历事件 (CalendarController)
    public const CALENDAR_EVENT_CREATED = 'calendar_event.created';
    public const CALENDAR_EVENT_UPDATED = 'calendar_event.updated';
    public const CALENDAR_EVENT_DELETED = 'calendar_event.deleted';

    // 工时日志 (WorklogController / WorklogService)
    public const WORKLOG_CREATED       = 'worklog.created';
    public const WORKLOG_UPDATED       = 'worklog.updated';
    public const WORKLOG_DELETED       = 'worklog.deleted';

    // 知识库 (KnowledgeController / KnowledgeService)
    public const KNOWLEDGE_PAGE_CREATED   = 'knowledge_page.created';
    public const KNOWLEDGE_PAGE_UPDATED   = 'knowledge_page.updated';
    public const KNOWLEDGE_PAGE_PUBLISHED = 'knowledge_page.published';
    public const KNOWLEDGE_PAGE_ARCHIVED  = 'knowledge_page.archived';
    public const KNOWLEDGE_PAGE_DELETED   = 'knowledge_page.deleted';

    // 核心视图渲染 (Web\Core\Controller)
    public const RENDER_BEFORE         = 'render.before';
    public const RENDER_AFTER          = 'render.after';
}
```

---

## 6. Web UI 集成：位置插槽 (PositionRegistry)、渲染钩子与国际化 (i18n)

### 核心支持的位置插槽
- `task.detail.sidebar`: 任务详情侧边栏。
- `project.detail.sidebar`: 项目详情侧边栏。
- `gantt.content.after`: 甘特图下方扩展区。
- `kanban.board.after`: 看板视图下方扩展区。
- `tasks.list.after`: 任务列表视图下方扩展区。
- `calendar.content.after`: 日历视图下方扩展区。
- `counterparties.content.after`: 交易对手列表下方扩展区。
- `profile.content.after`: 用户个人资料下方扩展区。
- `dashboard.content.after`: 控制面板小组件下方扩展区。

### 插槽渲染器示例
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
            . '<div class="crm-side-card-head"><h2 class="h6 mb-0">Telegram 通知</h2></div>'
            . '<div class="p-3 small text-muted">当前任务已关联 Telegram 提醒。</div>'
            . '</div>';
    }
}
```

---

## 7. Web 与 REST API 路由系统

### REST API 路由 (`api/config/routes.php`)
**核心前缀机制：** 核心路由模块会自动为所有 API 路由附加统一前缀：
`/_module/{vendor}.{name}`

```php
<?php
declare(strict_types=1);

use Module\Acme\TelegramNotifier\Controller\ApiTelegramController;

return [
    [
        'methods'    => ['GET'],
        'route'      => '/settings', // 最终路径：/_module/acme.telegram-notifier/settings
        'controller' => ApiTelegramController::class,
        'action'     => 'getSettings',
        'auth'       => true,
    ],
];
```

控制器返回标准的 `Api\System\Library\Http\JsonResponse`。

### 路由校验 (`ModuleRouteValidator`) 与连接器原语
为保障核心稳定性及多租户数据隔离，所有模块路由均通过 `ModuleRouteValidator` 审查：
- **HTTP 方法白名单:** 仅允许 `GET`, `POST`, `PUT`, `PATCH`, `DELETE`。
- **路径遍历防御:** 包含 `..` 或非法字符的路由直接拒绝。
- **命名空间限制:** 控制器类必须严格位于 `Module\<VendorName>\<ModuleName>\...` 命名空间下。
- **禁止泛通配权限:** 拒绝如 `all`, `*`, `superadmin` 等宽松权限声明。
- **工作区上下文强制 (`workspace_required: true`):**
  - 要求合法已认证会话及有效组织上下文。
  - 自动创建不可变的 `ModuleExecutionContext` 并绑定到当前执行流程。
- **幂等性保障 (`idempotency: true`):**
  - 通过 `ConnectorIdempotencyStore` 防止 Webhook 请求被重复消费。
  - 基于请求头 `Idempotency-Key` 或负载哈希锁定事务。

#### 共享连接器核心原语：
- **`ConnectorCredentialStore`:** 提供基于 AES-256-GCM 的模块与工作区分离凭证安全加密存储。
- **`SignatureService`:** 对 Webhook 请求的原始负载 (`php://input`) 进行 HMAC 签名校验与防重放保护。

---

## 8. 静态资源与安全规范

- **静态资源:** 支持全局加载 (`assets.css`, `assets.js`) 以及按路由按需加载 (`assets.css_routes`, `assets.js_routes`)。
- **共享主机分发:** CSS/JS 通过 `upload/web/module-asset.php?f=...` 输出，避免共享主机上的 `403 Forbidden`。

---

## 9. 数据库迁移与表结构生命周期

迁移文件放在 `api/migrations/` 下，安装/升级时按顺序执行并记录在 `module_migrations` 表中：
- `001_create_tables.sql`（升级）与 `001_create_tables_rollback.sql`（回滚）
- `001_init.up.sql`（升级）与 `001_init.down.sql`（回滚）

要求：
- 迁移必须幂等并兼容 MySQL 8.0+ / MariaDB 10.4+。
- 不要修改已发布的迁移，新增变更请创建新编号文件。
- 租户表须包含 `organization_id` 与对应索引；SQL 中不要重复使用同名命名占位符。

---

## 10. 后台任务：Cron 调度器与事务任务队列

模块后台任务必须通过 `ModuleJobDispatcher::dispatch()` 显式传入已授权的 `ModuleExecutionContext`。处理类须位于自身模块的命名空间内，实现 `WorkspaceModuleJobInterface`，并依据传入的工作空间读取和写入数据。旧任务缺少可靠工作空间时会暂停为 `paused_legacy`，不会猜测默认空间。Web/CLI cron 和仅限主管理员的手动运行以小批量处理任务；共享主机无需常驻进程、Redis 或 SSH。

- **手动触发队列处理:** `POST /api/v1/modules/queue/tick` 可由管理员触发批次处理。
- **状态监控与诊断:** `GET /api/v1/modules/diagnostics` 提供队列任务量 (`pending`, `failed`, `paused_legacy`) 与健康日志汇总。

---

## 11. 安全、静态代码验证与故障隔离 (Circuit Breaker)

- **静态代码审查 (`ModuleCodeValidator`):** 严禁执行系统命令 (`eval`, `exec`, `passthru`, `system`, `shell_exec`, `proc_open`, `pcntl_exec`) 及危险文件写入函数 (`file_put_contents`, `unlink`, `rmdir`, `chmod`, `chown`)。
- **熔断保护 (`ModuleCircuitBreaker`):** 连续 5 次故障自动开启熔断 (`OPEN`)，60 秒后自动半开 (`HALF_OPEN`) 试探恢复。
- **权限与隔离:** 所有 REST 路由、MCP 工具与后台任务都必须校验 `required_permissions`、`ModuleExecutionContext` 与 `organization_id`。非 root 不得暴露 `cost_rate`、`bill_rate`、`cost_amount`、`bill_amount`。
- **上传与外呼:** 上传须校验大小、MIME/签名、生成随机文件名并阻止路径穿越/符号链接；外呼须校验 SSRF 并禁用自动重定向 (`CURLOPT_FOLLOWLOCATION = false`)。

---

## 12. 打包、版本管理与远程安装

- 使用根目录包含 `manifest.json` 的扁平 ZIP 包（语义化 `version`、唯一 `name`、权限、路由、静态资源及可选 `mcp_tools`）。
- 通过 `ModuleRemoteInstaller::installFromUrl()` 从 URL 安装时会执行 SSRF 防护、压缩包路径安全检查以及 `MODULE_SIGNING_KEY` 签名验证（缺失则 fail-closed）。
- 官方市场包通过 TLS 与 SHA-256 哈希固定校验。
- 解压后自动设置目录 `0755`、文件 `0644`，并在可用时调用 `opcache_reset()`。

---

## 13. 参考示例模块：Acme Telegram Notifier

完整示例源码与清单结构见 [modules_en.md](modules_en.md)、[modules_ru.md](modules_ru.md) 以及 [examples/modules/](examples/modules/) 目录（包含 `manifest.json`、服务提供者、事件监听、迁移与路由示例）。

---

## 14. 面向 AI Agent 的 Model Context Protocol (MCP) 工具集成

TropaTT CRM 原生支持基于 Model Context Protocol (MCP) 与 AI Agent 协同。活跃模块可在 `manifest.json` 中声明自建工具：

### 1. 清单声明
```json
"mcp_tools": [
  {
    "name": "fixture_connector_ping",
    "description": "Ping the connector and return workspace diagnostics",
    "handler": "Module\\Crm\\FixtureConnector\\Mcp\\PingTool",
    "permissions": ["settings.view"],
    "mode": "all",
    "workspace_required": true,
    "input_schema": {
      "type": "object",
      "properties": {
        "echo": { "type": "string", "description": "Optional echo text" }
      },
      "additionalProperties": false
    }
  }
]
```

### 2. 工具处理类实现
实现 `Api\System\Library\Module\Mcp\ModuleMcpToolInterface`：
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

### 3. 工具集配置文件 (Toolsets)
- **`core` (默认)**: 仅包含核心 27 个 mega-tools，隔离模块工具以避免提示词膨胀。
- **`all` / `modules` / `module:<模块名>`**: 支持按需发现和调用已启用的模块工具。
- **敏感数据脱敏**: 返回内容经由 `redactSensitiveOutput` 自动过滤 Token、密钥与密码。
- **安全熔断 (`fail-closed`)**: 停用模块时其工具立即从目录移除并拒绝执行。
- **治理提示**：可选 `annotations`（`readOnlyHint`、`destructiveHint`、`idempotentHint`、`openWorldHint`）或简写布尔字段 `read_only`、`destructive`、`idempotent`、`open_world`；默认采用保守值（非只读、破坏性、非幂等、开放世界）。
- **输出契约**：可选 `output_schema`（带 `type` 的对象 JSON schema）用于校验模块 MCP 的结构化输出；违反时 fail-closed 返回 `INVALID_OUTPUT`。顶层列表会包装为 `{"items": [...]}` 以保证 `structuredContent` 为对象。
- **审批与幂等**：变更类模块工具支持 `Idempotency-Key` 重放；设置 `requires_approval: true` 可启用 `dry_run` 预览和共享的单次 MCP 审批流程。全局开关 `CRM_MCP_MODULES_ENABLED=0` 可禁用所有模块工具。

### 4. 安全与敏感数据脱敏
- 所有模块 MCP 工具在调用前均强制校验用户身份、工作空间归属（`organization_id`）及 `permissions`；若为受限资源绑定 API Key（`bound_resource_type` / `bound_resource_public_id`），默认 fail-closed 拒绝访问未授权工具。
- 响应体在返回前经过 `redactSensitiveOutput` 脱敏，并统一附加 `_meta["io.tropatt/provenance"]`（`source: crm`, `trust: untrusted`），防止模块内容混入指令上下文。
- 错误响应保留真实业务错误码（如 `RESOURCE_KEY_SCOPE_DENIED`、`APPROVAL_REQUIRED`、`ROW_VERSION_CONFLICT`），仅对正常成功响应校验 `output_schema`。

> 💡 **参考集成连接器 (`crm.fixture-connector`):**  
> 包含完整事件订阅、队列、工作区隔离、REST 路由和 MCP 工具的参考实现位于 [`docs_modules/examples/modules/crm.fixture-connector/`](examples/modules/crm.fixture-connector)。

---

*文档版本适用于 TropaTT CRM 2026 核心发布系列。*

