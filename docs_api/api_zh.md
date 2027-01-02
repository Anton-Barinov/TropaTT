# TropaTT CRM — API 文档

[兼容性与升级](../docs_api/compatibility.md) · [HTTP 操作](../docs_api/contracts.md) · [MCP 操作](../docs_mcp/contracts.md)

`focus` 提供八个任务工具，实际可见范围取决于权限。新安装默认启用 `agent-hardened`。更新个人资料、子任务、便签或费率时请核对各操作的版本及审批要求。编辑后的工作手册由另一位管理员审核启用。指标支持 `format=prometheus` 和 `format=otlp`。客户端负责规划和评估，cron 执行指定步骤。

TropaTT 自托管 CRM 的完整 REST API 参考：基础 URL、认证、RBAC 权限、通用约定以及完整端点清单。

**语言：** [Русский](api_ru.md) · [English](api_en.md) · **中文**

> 最后更新：2026-12-18。权威来源：`upload/api/config/routes.php` 及模块路由文件。
>
> **路由清单（2026-12-18）：** 核心 API：1069 条路由定义（按方法计 1224 个 method×route 操作；生成 1208 个 OpenAPI 操作并显式排除 16 个内部操作）。Web：80 个命名路由和一个空的默认键。旧版 CRUD 别名以 🔄 标记，并在适用处记录。

## 概述

TropaTT 提供版本化的 JSON REST API。服务器检查受保护路由的访问权限。集成客户端使用 Bearer 认证，支持浏览器会话的请求也可以使用 Cookie。

### 基础 URL

```
https://{host}/api/v1/
```

### 版本

所有主要端点都以 `/api/v1/` 开头。部分内部端点没有版本前缀：

- `/install/*` — 浏览器安装器
- `/internal/migration/*` — 迁移

### 数据格式

| 格式 | 用途 |
|------|------|
| `application/json` | 主要请求/响应格式 |
| `multipart/form-data` | 文件上传 |
| Server-Sent Events | 实时更新（`/api/v1/events/stream`） |
| JSON-RPC | MCP 端点（`/api/v1/mcp`） |

## 认证

### Bearer 令牌

在 `Authorization` 头中传递访问令牌：

```
Authorization: Bearer <token>
```

浏览器默认使用 `crm_api_session` Cookie。通过 Cookie 认证的 POST、PUT、PATCH 和 DELETE 请求还需要 `X-CSRF-Token` 请求头。

### 公开端点（无需认证）

`GET /api/v1/version`、`POST /api/v1/auth/login`、`POST /api/v1/security/password-reset`、`POST /api/v1/security/password-reset/confirm`、`POST /api/v1/security/invitations/accept` 以及安装器端点。

### 面向 MCP 客户端的 OAuth 2.1

| 方法 | 端点 | 用途 | 认证 |
|------|------|------|------|
| GET | `/.well-known/oauth-protected-resource` | Protected Resource Metadata (RFC 9728) | 无 |
| GET | `/.well-known/oauth-authorization-server` | Authorization Server Metadata (RFC 8414) | 无 |
| POST | `/api/index.php?route=oauth/register` | 公共客户端动态注册（PKCE，限流） | 无 |
| POST | `/api/index.php?route=oauth/token` | Authorization Code + PKCE S256 交换 / refresh 轮换 | Client ID + PKCE |
| POST | `/api/index.php?route=oauth/revoke` | 撤销 access 或 refresh 令牌 | Client ID 可选 |

授权同意页面：`GET/POST /web/index.php?route=oauth-authorize`（需要已登录的 CRM 会话和 CSRF 令牌）。Scope 使用 `scopes_supported` 中的 CRM 权限码；OAuth 令牌受 scope 限制、永不为 root、仅在 `/api/v1/mcp` 接受并以哈希存储。静态 bearer 令牌与 `apk_` API 密钥继续受支持。

### RBAC 权限

每个受保护端点都声明所需权限（例如 `task.manage`、`user.view`）。令牌有效但缺少所需权限返回 `403`；令牌无效或缺失返回 `401`。

| 分组 | 权限键 |
|------|--------|
| 用户 | `user.view`、`user.manage` |
| 角色 | `role.view`、`role.manage` |
| 团队与部门 | `team.manage`、`department.manage` |
| 项目 | `project.manage`、`project.view` |
| 任务 | `task.manage`、`task.view` |
| 客户与公司 | `client.manage`、`client.view`、`company.manage`、`contact.manage`、`counterparty.manage` |
| 组织 | `organization.manage` |
| 知识 | `knowledge.view`、`knowledge.create`、`knowledge.edit`、`knowledge.delete`、`knowledge.publish`、`knowledge.comment`、`knowledge.manage`、`knowledge.analytics_view`、`knowledge.template_manage`、`knowledge.permission_manage`、`knowledge.admin`、`knowledge.import` |
| 设置 | `settings.manage`、`settings.view` |
| Webhook | `webhook.manage` |
| 日志 | `logs.view` |
| AI | `ai.use`、`ai.admin`、`ai.view_cron_results`、`ai.manage_cron_jobs` |
| 工时记录 | `worklog.view`、`worklog.manage` |
| 功能标志 | `feature_flag.manage` |
| 财务 | `finance.ratecard.manage`、`finance.rate.manage`、`finance.rate.view_own_payout` |
| 导入 / 导出 | `import.manage`、`export.manage` |
| 审批 | `approval.manage` |
| 回收站 | `recycle_bin.manage` |
| API 客户端 | `api_client.view`、`api_client.manage` |
| 收件 | `intake.view`、`intake.create`、`intake.manage`、`intake.delete`、`intake.accept` |
| 想法 | `idea.view`、`idea.manage` |
| 聊天 | `chat.use` |

## 通用约定

### Headers（请求头）

| 请求头 | 必需 | 说明 |
|--------|:---:|------|
| `Authorization` | 使用 Bearer 认证时 | `Bearer <token>` |
| `Content-Type` | POST/PUT/PATCH | `application/json` 或 `multipart/form-data` |
| `Accept` | 否 | `application/json`（默认） |
| `X-CSRF-Token` | Cookie 认证 | CSRF 令牌 |
| `X-Request-Id` | 否 | 用于追踪的请求 ID |
| `X-Correlation-Id` | 否 | 关联 ID |
| `X-Idempotency-Key` | 否 | 幂等键（防重放与重复变更保护） |
| `X-Hub-Signature-256` | 入站 / Webhooks | 入站 Webhook 与电商连接器的 HMAC-SHA256 签名（`sha256=<hex>`） |
| `X-Webhook-Signature` | 出站 Webhooks | 出站事件交付时附带的 HMAC-SHA256 签名 |
| `X-Webhook-Event` | 出站 Webhooks | 触发的事件编码（例如 `task.created`, `order.updated`） |
| `X-Webhook-Timestamp` | 出站 Webhooks | ISO 8601 UTC 交付时间戳 |
| `X-Locale` | 否 | 语言：`ru-ru` 或 `en-gb` |

### 成功响应（2xx）

```json
{
  "success": true,
  "data": { },
  "meta": { "cursor": "next_cursor_string", "has_more": true }
}
```

### 错误响应（4xx/5xx）

```json
{
  "success": false,
  "error": { "code": "ERROR_CODE", "message": "人类可读的描述" }
}
```

### 校验错误（422）

```json
{
  "success": false,
  "error": {
    "code": "VALIDATION_ERROR",
    "message": "Validation failed",
    "errors": { "field_name": ["错误消息"] }
  }
}
```

### HTTP 状态码

| 状态 | 用途 |
|------|------|
| 200 | 成功的 GET/PATCH/PUT/DELETE |
| 201 | 成功的 POST（已创建） |
| 204 | 成功且无响应体的 DELETE |
| 400 | 错误请求 / 无效 JSON |
| 401 | 未认证 / 无效令牌 |
| 403 | 权限不足 |
| 404 | 资源不存在 |
| 409 | 冲突 |
| 422 | 校验错误 |
| 429 | 超过速率限制 |
| 500 | 服务器内部错误 |

### 分页

基于游标：使用 `cursor` 查询参数和 `limit`，从响应中读取 `meta.cursor` 和 `meta.has_more`。

### 标识符

所有 ID 均为 ULID（26 个字符）。`row_version` 是用于更新时乐观锁的整数。

### 幂等性

`X-Idempotency-Key` 请求头可防止重复操作，在网络波动和状态突变中提供防重放保护。存储记录绑定到操作者、当前 workspace、路由以及请求体精确哈希：

- 完全相同的重试（同一操作者、workspace、路由、密钥和请求体）将重放原始响应，并带有 `meta.idempotency_replayed: true`。
- 同一密钥但请求体不同将返回 `409`（`IDEMPOTENCY_PAYLOAD_MISMATCH`）。
- 原始请求仍在执行时收到同一密钥将返回 `409`（`IDEMPOTENCY_IN_PROGRESS`），并在 `meta.retry_after` 中给出秒数；请在该窗口后重试。崩溃请求遗留的占用会在 120 秒后被自动接管。
- 在其他 workspace 签发的密钥绝不会跨 workspace 重放（`IDEMPOTENCY_ORG_MISMATCH` 作为纵深防御）。
- 已完成的记录保留 7 天后自动清除。

### 乐观并发控制 (STORM)

对带版本的核心实体（`tasks`、`projects`、`intake items`、知识库空间/页面、规范/变更提案、`clients`、`counterparties`、`companies`、`contacts`、`users`、团队/部门（`teams`/`departments`）、任务评论（`comments`）、`organizations`、`recurring_rules`、已保存视图（`views`）、`ideas`、`calendar_events`、`milestones`、`work_logs`、`chat_messages`、`webhook_subscriptions`、`automation_rules`、`custom_fields`、项目课程（`project_lessons`）、代理经验条目（`agent_experience`）以及自定义 MCP playbook（`agent_playbooks`））的变更操作支持基于整数标记 `row_version` 的乐观并发控制（部分实体使用专属冲突码：`SPEC_VERSION_CONFLICT`、`EXPERIENCE_VERSION_CONFLICT`、`LESSON_VERSION_CONFLICT`、`PLAYBOOK_VERSION_CONFLICT`）：
- 检索实体时记录其当前的 `row_version`（响应 `meta.row_version` 也会返回）。
- 提交更新（`PATCH` / `PUT`）时传入 `row_version`、其别名 `expected_row_version` 或 HTTP 头 `If-Match: "3"`（支持 weak `W/"3"`）。
- 无效或冲突的前置条件返回 `400 INVALID_ROW_VERSION`。若此期间实体已被其他用户修改，服务端返回 `409 ROW_VERSION_CONFLICT`（规范为 `409 SPEC_VERSION_CONFLICT`）并附带 `meta.current_row_version`。
- **通过 API 密钥认证的变更默认要求版本前置条件**；缺失时返回 `428 ROW_VERSION_REQUIRED` 及 `meta.required`。Cookie 认证的 Web UI 请求保持前置条件可选。该强制要求不可通过环境变量关闭（旧的 `CRM_REST_REQUIRE_ROW_VERSION` 值将被忽略）。

### 任务状态别名与快速过滤

消除外部电商系统、AI 代理与 CRM 枚举之间的映射阻抗：
- **双向状态别名**：`todo` $\leftrightarrow$ `new`，`done` $\leftrightarrow$ `completed`，`canceled` $\leftrightarrow$ `cancelled`。使用 `status=todo` 查询可透明匹配 `todo` 与 `new` 状态的记录。
- **负责人字段别名**：`assignee_user_public_id`（响应与本文件所用名称）在 `POST /api/v1/tasks` 与 `PATCH /api/v1/tasks/{public_id}` 中作为 `assignee_user_id` 的同义词被接受。显式传入的 `assignee_user_id` 优先；`assignee_user_id: null` 仍表示取消分配。指向不存在的用户将返回 `404 ASSIGNEE_NOT_FOUND` 而不再被忽略，因此无法再意外创建未分配负责人的任务（见 CHANGELOG，PRJ-434）。
- **快速活动过滤器**：
  - `hide_done=1`：排除已完成、已取消和已归档的任务（`done`, `completed`, `canceled`, `cancelled`, `archived`）。
  - `active_only=1`：等价于 `hide_done=1` 的别名。
  - `exclude_statuses=done,archived`：显式逗号分隔的排除项列表，支持自动展开别名。
  - `include_archived_projects=1`：返回属于已归档项目的任务。默认情况下这些任务**被隐藏**，因此 `GET /tasks?hide_done=1` 与仪表板「活跃任务」/ `overdue_tasks` 计数完全一致（行为变更，见 CHANGELOG）。无项目的任务始终可见，归档视图（`archived=1`）不会被收窄。
  - `include_ancestors=1`：与 `status` 筛选器配合使用时，额外返回匹配子任务的父任务，即使父任务处于不同状态。专为层级/树形视图设计，以便在按状态筛选时保持树结构。仅统计**可见**的子任务——已软删除、已归档或属于已归档项目的子任务不会把父任务带入列表；`exclude_statuses` / `hide_done` 仅对父任务行放宽，因此已完成任务只会作为匹配子任务的树形框架返回，而不是独立行。

### A2A Agent Card 清单

- 符合 RFC 8615 标准的代理自描述卡片公开可供发现：
  - `GET /.well-known/agent-card.json`
  - `GET /api/v1/agent-card`
- 无需认证即可获取代理功能清单、MCP 端点及支持的身份验证方案。

## OpenAPI 与 MCP

- **OpenAPI 规范** — 运行中的实例在 `GET /api/v1/docs/openapi` 提供机器可读的规范。
- **MCP（Model Context Protocol）** — CRM 在 `POST /api/v1/mcp` 暴露面向 AI 代理的 JSON-RPC MCP 端点。参见仓库中的 MCP 文档。

## 端点参考

> **注意：** 许多端点有两种 URL 变体 — RESTful 路径（`/api/v1/resources`）和别名（`/api/v1/resource/list`、`/api/v1/resource/create`）。别名以 `🔄` 标记。

### 安装与迁移

| 方法 | 端点 | 说明 | 认证 | 权限 | 备注 |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/install/status` | 安装状态 | 否 | — | 检查 CRM 是否已安装 |
| GET, POST | `/install/check` | 检查数据库连接 | 否 | — | 连接参数验证 |
| POST | `/install/setup` | 启动安装 | 否 | — | 创建表、root 用户 |
| GET | `/internal/migration/status` | 迁移状态 | 是 | `settings.manage` | 当前迁移状态 |
| POST | `/internal/migration/up` | 应用迁移 | 是 | `settings.manage` | 运行待处理迁移 |
| GET | `/internal/migration/dry-run` | 试运行迁移 | 是 | `settings.manage` | 预览更改 |
| GET | `/internal/migration/rollback-check` | 检查回滚 | 是 | `settings.manage` | 检查回滚可行性 |

### 健康与版本

| 方法 | 端点 | 说明 | 认证 | 权限 | 备注 |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/health/status` | 基本健康检查 | 是 | — | 服务状态 |
| GET | `/api/v1/health/deep` | 深度健康检查 | 是（仅root） | — | 检查数据库、缓存、AI |
| GET | `/api/v1/health/agent-config` | 代理配置健康检查 | 是 | `settings.manage` | 安全报告：root MCP 策略、严格前置条件、出站/导出审批、mutation 契约、API 密钥范围；不含密钥 |
| GET | `/api/v1/version` | CRM 版本（公开） | 否 | — | 无需认证的当前版本；包含 `documentation` 对象，提供 API/MCP/Modules 文档链接 |
| GET | `/api/v1/agent-card` | A2A Agent Card 清单 | 否 | — | RFC 8615 代理协议发现卡片 |
| POST | `/api/v1/mcp` | Model Context Protocol | 是（按工具委托RBAC） | — | 面向 AI 代理的 JSON-RPC |

### 核心更新

| 方法 | 端点 | 说明 | 认证 | 权限 | 备注 |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/core/version` | 核心版本 | 是 | `settings.manage` | 详细的版本信息 |
| GET | `/api/v1/core/updates/status` | 更新状态 | 是 | `settings.manage` | 可用更新 |
| POST | `/api/v1/core/updates/check` | 检查更新 | 是 | `settings.manage` | 请求检查新版本 |
| GET | `/api/v1/core/updates/changes` | 变更列表 | 是 | `settings.manage` | 版本间变更日志 |
| POST | `/api/v1/core/updates/preflight` | 预检检查 | 是 | `settings.manage` | 更新就绪检查 |
| POST | `/api/v1/core/updates/session` | 更新会话 | 是 | `settings.manage` | 创建更新会话 |
| GET | `/api/v1/core/updates/history` | 更新历史 | 是 | `settings.manage` | 历史更新日志 |
| GET | `/api/v1/core/updates/log/{job_id}` | 更新日志 | 是 | `settings.manage` | 特定更新的详情 |
| POST | `/api/v1/core/updates/recovery-key` | 恢复密钥 | 是 | `settings.manage` | 为更新会话签发恢复密钥 |

### 认证

| 方法 | 端点 | 说明 | 认证 | 权限 | 备注 |
|-------|----------|------------|:---:|-------------|----------|
| POST | `/api/v1/auth/login` | 登录 | 否 | — | 认证，签发令牌 |
| POST | `/api/v1/auth/logout` | 退出登录 | 是 | — | 会话终止 |
| GET | `/api/v1/auth/me` | 当前用户 | 是 | — | 已认证用户数据 |
| GET | `/api/v1/auth/menu` | 用户菜单 | 是 | — | 角色菜单结构 |
| GET | `/api/v1/auth/menu/preferences` | 菜单偏好 | 是 | — | 条目可见性设置 |
| PUT, PATCH | `/api/v1/auth/menu/preferences` | 保存菜单偏好 | 是 | — | 更新可见性设置 |
| GET | `/api/v1/roles/{public_id}/menu-template` | 角色菜单模板 | 是 | `role.manage` | 角色菜单模板 |
| PUT, PATCH | `/api/v1/roles/{public_id}/menu-template` | 保存角色菜单模板 | 是 | `role.manage` | 更新模板。严格模式隐藏角色模板中未列出的项目。保存时在 items 中同时传入 strict: true 的同级字段。现有模板保持原有行为。 |
| GET | `/api/v1/teams/{public_id}/menu-template` | 团队菜单模板 | 是 | `team.manage` | 团队菜单模板 |
| PUT, PATCH | `/api/v1/teams/{public_id}/menu-template` | 保存团队菜单模板 | 是 | `team.manage` | 更新模板 |
| GET | `/api/v1/users/{public_id}/menu-preferences` | 用户菜单偏好（管理员） | 是 | `user.manage` | 管理员管理 |
| PUT, PATCH | `/api/v1/users/{public_id}/menu-preferences` | 保存用户菜单偏好（管理员） | 是 | `user.manage` | 管理员管理 |

### 应用

| 方法 | 端点 | 说明 | 认证 | 权限 | 备注 |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/app/capabilities` | 能力清单 | 是 | — | 移动客户端引导：操作者、工作区、权限、协议约定（幂等、row_version、工作区请求头）；允许外部访客 |

### 遥测

| 方法 | 端点 | 说明 | 认证 | 权限 | 备注 |
|-------|----------|------------|:---:|-------------|----------|
| POST | `/api/v1/telemetry/frontend-event` | 前端事件 | 是 | — | 允许外部访客；客户端遥测 |
| POST | `/api/v1/telemetry/csp-report` | CSP 报告 | 否 | — | Content Security Policy 违规 |
| POST | `/api/v1/telemetry/login-debug` | 登录调试日志 | 是 | `logs.view` | 登录调试信息 |

### 用户

| 方法 | 端点 | 说明 | 认证 | 权限 | 备注 |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/users` 🔄 | 用户列表 | 是 | `user.view` | 基于游标的分页 |
| POST | `/api/v1/users` 🔄 | 创建用户 | 是 | `user.manage` | — |
| GET | `/api/v1/users/{public_id}` 🔄 | 用户详情 | 是 | `user.view` | — |
| PATCH, PUT | `/api/v1/users/{public_id}` 🔄 | 更新用户 | 是 | `user.manage` | 乐观锁（`row_version`）；API 密钥请求必须提供版本前置条件 |
| DELETE | `/api/v1/users/{public_id}` 🔄 | 停用用户 | 是 | `user.manage` | 软删除 |
| GET | `/api/v1/users/{public_id}/tokens` 🔄 | 用户令牌 | 是 | `user.view` | — |
| GET | `/api/v1/users/{public_id}/avatar` | 用户头像图片 | 是 | — | 二进制；任何已认证用户均可读取 |
| POST | `/api/v1/users/{public_id}/tokens/rotate` 🔄 | 轮换令牌 | 是 | `user.manage` | — |
| DELETE | `/api/v1/users/{public_id}/tokens` 🔄 | 撤销令牌 | 是 | `user.manage` | — |
| GET | `/api/v1/users/{public_id}/activity` 🔄 | 用户活动 | 是 | `user.view` | 活动流 |

### 角色

| 方法 | 端点 | 说明 | 认证 | 权限 | 备注 |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/roles` 🔄 | 角色列表 | 是 | `role.view` | — |
| POST | `/api/v1/roles` 🔄 | 创建角色 | 是 | `role.manage` | 仅 root。必填：`code`（唯一标识）、`title`。可选：`permission_codes`（数组） |
| PATCH, PUT | `/api/v1/roles/{public_id}` 🔄 | 更新角色 | 是 | `role.manage` | 仅 root |
| DELETE | `/api/v1/roles/{public_id}` 🔄 | 删除角色 | 是 | `role.manage` | 仅 root |

### 权限

| 方法 | 端点 | 说明 | 认证 | 权限 | 备注 |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/permissions` 🔄 | 所有系统权限 | 是 | `role.view` | 参考 |
| GET | `/api/v1/roles/{public_id}/permissions` 🔄 | 角色权限 | 是 | `role.view` | — |
| PUT, PATCH | `/api/v1/roles/{public_id}/permissions` 🔄 | 分配角色权限 | 是 | `role.manage` | 仅 root |
| GET | `/api/v1/admin/role-matrix` 🔄 | 角色矩阵 | 是 | `role.manage` | — |
| PUT, PATCH | `/api/v1/admin/role-matrix` 🔄 | 更新角色矩阵 | 是 | `role.manage` | 仅 root |

### API 客户端

| 方法 | 端点 | 说明 | 认证 | 权限 | 备注 |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/api-clients` 🔄 | API 客户端列表 | 是 | `api_client.view` | — |
| POST | `/api/v1/api-clients` 🔄 | 创建API 客户端 | 是 | `api_client.manage` | 自动签发首个密钥；可传 scopes、full_access（显式允许无限制访问，默认 false）；未传 scopes 时使用只读预设 |
| GET | `/api/v1/api-clients/{public_id}` 🔄 | API 客户端详情 | 是 | `api_client.view` | — |
| PATCH, PUT | `/api/v1/api-clients/{public_id}` 🔄 | 更新API 客户端 | 是 | `api_client.manage` | title、is_active、scopes、full_access |
| DELETE | `/api/v1/api-clients/{public_id}` 🔄 | 删除API 客户端 | 是 | `api_client.manage` | — |
| GET | `/api/v1/api-clients/{public_id}/keys` 🔄 | 客户端密钥列表 | 是 | `api_client.view` | — |
| POST | `/api/v1/api-clients/{public_id}/keys` 🔄 | 签发密钥 | 是 | `api_client.manage` | name、scopes、full_access（默认 false）、expires_at，可选不可变资源绑定 `bound_resource_type`（`project` \| `task`）+ `bound_resource_public_id`；plain_key 仅返回一次 |
| POST | `/api/v1/api-keys/{public_id}/rotate` 🔄 | 轮换密钥 | 是 | `api_client.manage` | — |
| POST, DELETE | `/api/v1/api-keys/{public_id}/revoke` 🔄 | 撤销密钥 | 是 | `api_client.manage` | — |
| GET | `/api/v1/api-keys/{public_id}/usage` 🔄 | 密钥使用 | 是 | `api_client.view` | — |

### 团队与部门

| 方法 | 端点 | 说明 | 认证 | 权限 | 备注 |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/teams` 🔄 | 团队列表 | 是 | `team.manage` | — |
| POST | `/api/v1/teams` 🔄 | 创建团队 | 是 | `team.manage` | — |
| GET | `/api/v1/teams/{public_id}` 🔄 | 团队详情 | 是 | `team.manage` | — |
| PATCH, PUT | `/api/v1/teams/{public_id}` 🔄 | 更新团队 | 是 | `team.manage` | 乐观锁（`row_version`）；API 密钥请求必须提供版本前置条件 |
| DELETE | `/api/v1/teams/{public_id}` 🔄 | 删除团队 | 是 | `team.manage` | — |
| GET | `/api/v1/departments` 🔄 | 部门列表 | 是 | `department.manage` | — |
| POST | `/api/v1/departments` 🔄 | 创建部门 | 是 | `department.manage` | — |
| GET | `/api/v1/departments/{public_id}` 🔄 | 部门详情 | 是 | `department.manage` | — |
| PATCH, PUT | `/api/v1/departments/{public_id}` 🔄 | 更新部门 | 是 | `department.manage` | 乐观锁（`row_version`） |
| DELETE | `/api/v1/departments/{public_id}` 🔄 | 删除部门 | 是 | `department.manage` | — |

### 公司、客户、联系人、交易方

| 方法 | 端点 | 说明 | 认证 | 权限 | 备注 |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/companies` 🔄 | 公司列表 | 是 | `company.manage` | — |
| POST | `/api/v1/companies` 🔄 | 创建公司 | 是 | `company.manage` | — |
| GET | `/api/v1/companies/{public_id}` 🔄 | 公司详情 | 是 | `company.manage` | — |
| PATCH, PUT | `/api/v1/companies/{public_id}` 🔄 | 更新公司 | 是 | `company.manage` | — |
| DELETE | `/api/v1/companies/{public_id}` 🔄 | 删除公司 | 是 | `company.manage` | — |
| GET | `/api/v1/clients` 🔄 | 客户列表 | 是 | `client.manage | client.view` | — |
| POST | `/api/v1/clients` 🔄 | 创建客户 | 是 | `client.manage` | — |
| GET | `/api/v1/clients/{public_id}` 🔄 | 客户详情 | 是 | `client.manage | client.view` | — |
| PATCH, PUT | `/api/v1/clients/{public_id}` 🔄 | 更新客户 | 是 | `client.manage` | — |
| DELETE | `/api/v1/clients/{public_id}` 🔄 | 删除客户 | 是 | `client.manage` | — |
| GET | `/api/v1/counterparties` 🔄 | 交易方列表 | 是 | `counterparty.manage` | 按类型、搜索过滤 |
| POST | `/api/v1/counterparties` 🔄 | 创建交易方 | 是 | `counterparty.manage` | 必填：`title`。可选：`type`、`description` |
| GET | `/api/v1/counterparties/{public_id}` 🔄 | 交易方详情 | 是 | `counterparty.manage` | — |
| PATCH, PUT | `/api/v1/counterparties/{public_id}` 🔄 | 更新交易方 | 是 | `counterparty.manage` | — |
| DELETE | `/api/v1/counterparties/{public_id}` 🔄 | 删除交易方 | 是 | `counterparty.manage` | — |
| GET | `/api/v1/contacts` 🔄 | 联系人列表 | 是 | `contact.manage` | — |
| POST | `/api/v1/contacts` 🔄 | 创建联系人 | 是 | `contact.manage` | 需要 `full_name`（最大 255） |
| GET | `/api/v1/contacts/{public_id}` 🔄 | 联系人详情 | 是 | `contact.manage` | — |
| PATCH, PUT | `/api/v1/contacts/{public_id}` 🔄 | 更新联系人 | 是 | `contact.manage` | — |
| DELETE | `/api/v1/contacts/{public_id}` 🔄 | 删除联系人 | 是 | `contact.manage` | — |

### 外部用户（客户端门户账号）

| 方法 | 端点 | 说明 | 认证 | 权限 | 备注 |
|-------|----------|------------|:---:|-------------|----------|
| POST | `/api/v1/external-users/invite` | 邀请联系人加入客户门户 | 是 | `contact.manage` | 为联系人创建 `external_guest` 账户；要求已关联交易方且邮箱有效。请求体：`external_role`（`observer` \| `executor`，默认 `observer`） |
| POST | `/api/v1/external-users/accept` | 接受邀请并设置密码 | 否 | — | 公开接口；需要邀请 `token` 和 `password`（至少 8 位） |
| GET | `/api/v1/external-users` | 外部（门户）用户列表 | 是 | `contact.manage` | 每一项都包含 `external_role` |
| POST | `/api/v1/external-users/{public_id}/deactivate` | 撤销门户访问权限 | 是 | `contact.manage` | 停用外部用户账户 |
| GET | `/api/v1/external-users/{public_id}/project-access` | 列出已授予执行者的项目 | 是 | `contact.manage` | 仅限 executor 角色 |
| POST | `/api/v1/external-users/{public_id}/project-access` | 向执行者授予某个项目的访问权限 | 是 | `project.manage` | 请求体：`project_public_id`。幂等（按用户+项目唯一） |
| DELETE | `/api/v1/external-users/{public_id}/project-access/{project_public_id}` | 撤销某个项目的授权 | 是 | `project.manage` | — |

**访问模型：** 外部用户（`is_external = true`）使用受邀邮箱作为登录名，并拥有以下两种角色之一（`external_role`）：

- **`observer`**（默认）—— 通过行级安全策略仅能看到自己所属交易方的项目和任务（`ProjectService`/`TaskService` 在 SQL 层按 `client_public_id` 过滤，而非在 PHP 数组中过滤）。这是经典的客户门户查看/评论体验。
- **`executor`** —— 自由职业者/承包商，其访问权限改为由 `external_user_project_access` 表中逐项目的显式授权决定（见上方 project-access 接口）。授权粒度很细（每次一个项目）、可审计、可撤销；授权不与单一交易方绑定，因此同一个执行者账户可以被授予来自多个互不相关交易方的项目，而不会获得整个交易方范围的可见性。邀请执行者时会自动授予邀请方交易方下所有未归档的项目；其他项目（包括来自其他交易方的项目）需通过 `POST .../project-access` 显式授予。

除权限校验外，`routes.php` 中的硬性路由白名单（`external_ok`，在 `App::run()` 中集中校验）将外部会话限制在 `auth/me`、`auth/logout`、`auth/menu`、`projects`（列表/详情）、`tasks`（列表/详情/创建/评论/文件）、`files`（上传/获取/下载）和 `notifications` 范围内——其余任何接口即便权限检查本身允许，也会返回 `403 EXTERNAL_ACCESS_DENIED`。第二个更窄的白名单（`external_executor_ok`，作用于 `GET`/`POST /api/v1/worklogs`）额外要求 `external_role === 'executor'`，因此只有执行者才能对任务记录工时——观察者永远不能，即使两者都共享 `is_external = true`。前端页面同样在页面级别做了镜像限制：外部账户的导航菜单和可访问路由仅限于「项目」「任务」「通知」。

### 客户门户

| 方法 | 端点 | 说明 | 认证 | 权限 | 备注 |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/client-cabinet/projects` 🔄 | 客户项目 | 是 | `client.manage` | 仅自己的项目 |
| GET | `/api/v1/client-cabinet/projects/{public_id}` 🔄 | 客户项目详情 | 是 | `client.manage` | — |
| GET | `/api/v1/client-cabinet/projects/{public_id}/tasks` 🔄 | 客户项目任务 | 是 | `client.manage` | — |

### 组织

| 方法 | 端点 | 说明 | 认证 | 权限 | 备注 |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/organizations/available` 🔄 | 用户可用的组织 | 是 | — | 返回可访问的组织 + is_root 标志 |
| GET | `/api/v1/organizations` 🔄 | 组织列表 | 是 | `organization.manage` | 过滤器：`q`、`type` |
| POST | `/api/v1/organizations` 🔄 | 创建组织 | 是 | `organization.manage` | — |
| GET | `/api/v1/organizations/{public_id}` 🔄 | 组织详情 | 是 | `organization.manage` | — |
| PATCH, PUT | `/api/v1/organizations/{public_id}` 🔄 | 更新组织 | 是 | `organization.manage` | 乐观锁 |
| DELETE | `/api/v1/organizations/{public_id}` 🔄 | 删除组织 | 是 | `organization.manage` | — |
| GET | `/api/v1/organizations/{public_id}/members` 🔄 | 组织成员列表 | 是 | `organization.manage` | — |
| POST | `/api/v1/organizations/{public_id}/members` 🔄 | 添加成员 | 是 | `organization.manage` | 请求体：`user_public_id`、`role_code` |
| PATCH, PUT | `/api/v1/organizations/{public_id}/members/{user_public_id}` 🔄 | 更新成员角色 | 是 | `organization.manage` | 请求体：`role_code` |
| DELETE | `/api/v1/organizations/{public_id}/members/{user_public_id}` 🔄 | 删除成员 | 是 | `organization.manage` | — |
| GET | `/api/v1/organizations/{public_id}/invitations` 🔄 | 邀请列表 | 是 | `organization.manage` | — |
| POST | `/api/v1/organizations/{public_id}/invitations` 🔄 | 创建邀请 | 是 | `organization.manage` | 请求体：`email` |
| POST | `/api/v1/organizations/{public_id}/invitations/{invitation_public_id}/resend` 🔄 | 重新发送邀请 | 是 | `organization.manage` | — |
| DELETE | `/api/v1/organizations/{public_id}/invitations/{invitation_public_id}` 🔄 | 撤销邀请 | 是 | `organization.manage` | — |
| POST | `/api/v1/organizations/{public_id}/invitations/accept` 🔄 | 接受邀请 | 否 | — | 请求体：`token` |

### 状态、优先级、标签

| 方法 | 端点 | 说明 | 认证 | 权限 | 备注 |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/statuses` 🔄 | 状态列表 | 是 | `task.manage` | 允许外部执行者访问（工时活动代码） |
| POST | `/api/v1/statuses` 🔄 | 创建状态 | 是 | `task.manage` | 需要 `title`、`code`（唯一）、`scope`（task/project）、`color`（HEX） |
| GET | `/api/v1/statuses/{public_id}` 🔄 | 状态详情 | 是 | `task.manage` | — |
| PATCH, PUT | `/api/v1/statuses/{public_id}` 🔄 | 更新状态 | 是 | `task.manage` | — |
| DELETE | `/api/v1/statuses/{public_id}` 🔄 | 删除状态 | 是 | `task.manage` | — |
| POST | `/api/v1/statuses/{public_id}/remap-delete` 🔄 | 删除并重新分配 | 是 | `task.manage` | 将任务移至其他状态 |
| GET | `/api/v1/priorities` 🔄 | 优先级列表 | 是 | `task.manage` | — |
| POST | `/api/v1/priorities` 🔄 | 创建优先级 | 是 | `task.manage` | — |
| GET | `/api/v1/priorities/{public_id}` 🔄 | 优先级详情 | 是 | `task.manage` | — |
| PATCH, PUT | `/api/v1/priorities/{public_id}` 🔄 | 更新优先级 | 是 | `task.manage` | — |
| DELETE | `/api/v1/priorities/{public_id}` 🔄 | 删除优先级 | 是 | `task.manage` | — |
| GET | `/api/v1/tags` 🔄 | 标签列表 | 是 | `task.manage` | — |
| POST | `/api/v1/tags` 🔄 | 创建标签 | 是 | `task.manage` | — |
| GET | `/api/v1/tags/{public_id}` 🔄 | 标签详情 | 是 | `task.manage` | — |
| PATCH, PUT | `/api/v1/tags/{public_id}` 🔄 | 更新标签 | 是 | `task.manage` | — |
| DELETE | `/api/v1/tags/{public_id}` 🔄 | 删除标签 | 是 | `task.manage` | — |

### 任务-标签绑定

| 方法 | 端点 | 说明 | 认证 | 权限 | 备注 |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/tasks/{task_public_id}/tags` 🔄 | 任务标签 | 是 | `task.manage` | — |
| POST | `/api/v1/tasks/{task_public_id}/tags/{tag_public_id}` 🔄 | 关联标签 | 是 | `task.manage` | — |
| DELETE | `/api/v1/tasks/{task_public_id}/tags/{tag_public_id}` 🔄 | 取消关联标签 | 是 | `task.manage` | — |

### 项目

| 方法 | 端点 | 说明 | 认证 | 权限 | 备注 |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/projects` 🔄 | 项目列表 | 是 | `project.manage | project.view` | 基于游标，过滤器：`status`、`client_public_id`、`q` |
| POST | `/api/v1/projects` 🔄 | 创建项目 | 是 | `project.manage` | — |
| GET | `/api/v1/projects/{public_id}` 🔄 | 项目详情 | 是 | `project.manage | project.view` | — |
| PATCH, PUT | `/api/v1/projects/{public_id}` 🔄 | 更新项目 | 是 | `project.manage` | 乐观锁 |
| DELETE | `/api/v1/projects/{public_id}` 🔄 | 归档项目 | 是 | `project.manage` | 软删除 |
| GET | `/api/v1/projects/{public_id}/timeline` 🔄 | 时间线（甘特图） | 是 | `project.manage` | — |
| GET | `/api/v1/projects/{public_id}/summary` 🔄 | 项目摘要 | 是 | `project.manage` | 进度、任务、里程碑 |
| GET | `/api/v1/projects/{public_id}/milestones-summary` 🔄 | 里程碑摘要 | 是 | `project.manage` | — |
| GET | `/api/v1/projects/{public_id}/risks` 🔄 | 项目风险 | 是 | `project.manage` | — |
| GET | `/api/v1/projects/{public_id}/workload` 🔄 | 上传成员 | 是 | `project.manage` | — |

### 任务

| 方法 | 端点 | 说明 | 认证 | 权限 | 备注 |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/tasks` 🔄 | 任务列表 | 是 | `task.manage | task.view` | 基于游标，带过滤器 |
| POST | `/api/v1/tasks` 🔄 | 创建任务 | 是 | `task.manage` | — |
| GET | `/api/v1/tasks/assignee-options` | 任务负责人选项 | 是 | `task.manage` | 返回当前工作空间的有效成员，仅含 public_id、full_name 和 login。需要 task.manage。 |
| GET | `/api/v1/tasks/board` 🔄 | 看板 | 是 | `task.manage` | 按状态分组 |
| POST | `/api/v1/tasks/bulk` 🔄 | 批量更新 | 是 | `task.manage` | — |
| GET | `/api/v1/tasks/by-key/{task_key}` | 按键获取任务 | 是 | `task.manage` | 人类可读的键 |
| GET | `/api/v1/tasks/{public_id}` 🔄 | 任务详情 | 是 | `task.manage | task.view` | 包含评论、文件等 |
| PATCH, PUT | `/api/v1/tasks/{public_id}` 🔄 | 更新任务 | 是 | `task.manage` | 乐观锁，`identity_edit_forbidden` |
| DELETE | `/api/v1/tasks/{public_id}` 🔄 | 删除任务（回收站） | 是 | `task.manage` | 软删除 |
| POST | `/api/v1/tasks/{public_id}/move` 🔄 | 移动看板上的任务 | 是 | `task.manage` | 请求体：`to_status_public_id`（或 `to_status`） |
| GET | `/api/v1/tasks/{public_id}/activity` | 任务活动 | 是 | `task.manage` | 允许外部执行者访问 |
| GET | `/api/v1/tasks/{public_id}/comments` 🔄 | 任务评论 | 是 | `task.manage` | — |
| POST | `/api/v1/tasks/{public_id}/comments` 🔄 | 添加评论 | 是 | `task.manage` | 请求体：`body`（字符串，最大 8000）。返回带 `public_id` 的新评论 |
| GET | `/api/v1/tasks/{public_id}/files` | 任务文件 | 是 | `task.manage` | — |
| POST | `/api/v1/tasks/{public_id}/knowledge-pages` | 关联知识页面 | 是 | `task.manage`, `knowledge.view` | 将知识页面关联到任务 |

### 任务关联

| 方法 | 端点 | 说明 | 认证 | 权限 | 备注 |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/tasks/{public_id}/relations` | 任务关联 | 是 | `task.manage` | — |
| POST | `/api/v1/tasks/{public_id}/relations` | 创建关联 | 是 | `task.manage` | — |
| DELETE | `/api/v1/task-relations/{public_id}` | 删除关联 | 是 | `task.manage` | — |
| GET | `/api/v1/task-relations/search-tasks` | 搜索关联任务 | 是 | `task.manage` | — |

### 评论

| 方法 | 端点 | 说明 | 认证 | 权限 | 备注 |
|-------|----------|------------|:---:|-------------|----------|
| PATCH, PUT | `/api/v1/comments/{public_id}` 🔄 | 更新评论 | 是 | — | 乐观锁（`row_version`）；评论作者或任务参与者 |
| DELETE | `/api/v1/comments/{public_id}` 🔄 | 删除评论 | 是 | — | 软删除；递增 `row_version` |

### 评论草稿

| 方法 | 端点 | 说明 | 认证 | 权限 | 备注 |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/tasks/{public_id}/comment-draft` 🔄 | 获取草稿 | 是 | `task.manage` | — |
| POST, PUT, PATCH | `/api/v1/tasks/{public_id}/comment-draft` 🔄 | 保存草稿 | 是 | `task.manage` | — |
| DELETE | `/api/v1/tasks/{public_id}/comment-draft` 🔄 | 删除草稿 | 是 | `task.manage` | — |

### 子任务

| 方法 | 端点 | 说明 | 认证 | 权限 | 备注 |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/tasks/{public_id}/subtasks` 🔄 | 任务子任务 | 是 | `task.manage` | — |
| POST | `/api/v1/tasks/{public_id}/subtasks` 🔄 | 创建子任务 | 是 | `task.manage` | — |
| GET | `/api/v1/subtasks/{public_id}` 🔄 | 子任务详情 | 是 | `task.manage` | — |
| PATCH, PUT | `/api/v1/subtasks/{public_id}` 🔄 | 更新子任务 | 是 | `task.manage` | — |
| DELETE | `/api/v1/subtasks/{public_id}` 🔄 | 删除子任务 | 是 | `task.manage` | — |

### 清单

| 方法 | 端点 | 说明 | 认证 | 权限 | 备注 |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/tasks/{public_id}/checklists` 🔄 | 任务清单 | 是 | `task.manage` | — |
| POST | `/api/v1/tasks/{public_id}/checklists` 🔄 | 创建清单 | 是 | `task.manage` | — |
| GET | `/api/v1/checklists/{public_id}` 🔄 | 清单详情 | 是 | `task.manage` | — |
| PATCH, PUT | `/api/v1/checklists/{public_id}` 🔄 | 更新清单 | 是 | `task.manage` | — |
| DELETE | `/api/v1/checklists/{public_id}` 🔄 | 删除清单 | 是 | `task.manage` | — |
| GET | `/api/v1/checklists/{public_id}/items` 🔄 | 清单条目 | 是 | `task.manage` | — |
| POST | `/api/v1/checklists/{public_id}/items` 🔄 | 添加条目 | 是 | `task.manage` | — |
| GET | `/api/v1/checklist-items/{public_id}` 🔄 | 条目详情 | 是 | `task.manage` | — |
| PATCH, PUT | `/api/v1/checklist-items/{public_id}` 🔄 | 更新条目 | 是 | `task.manage` | — |
| DELETE | `/api/v1/checklist-items/{public_id}` 🔄 | 删除条目 | 是 | `task.manage` | — |

### 工作周期

| 方法 | 端点 | 说明 | 认证 | 权限 | 备注 |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/cycles` | 周期列表 | 是 | `task.manage` | — |
| POST | `/api/v1/cycles` | 创建周期 | 是 | `project.manage` | — |
| GET | `/api/v1/cycles/{public_id}` | 周期详情 | 是 | `task.manage` | — |
| PATCH, PUT | `/api/v1/cycles/{public_id}` | 更新周期 | 是 | `project.manage` | — |
| DELETE | `/api/v1/cycles/{public_id}` | 删除周期 | 是 | `project.manage` | — |
| POST | `/api/v1/cycles/{public_id}/start` | 启动周期 | 是 | `project.manage` | — |
| POST | `/api/v1/cycles/{public_id}/complete` | 完成周期 | 是 | `project.manage` | — |
| POST | `/api/v1/cycles/{public_id}/reopen` | 重新打开周期 | 是 | `project.manage` | — |
| POST | `/api/v1/cycles/{public_id}/archive` | 归档周期 | 是 | `project.manage` | — |
| GET | `/api/v1/cycles/{public_id}/tasks` | 周期任务 | 是 | `task.manage` | — |
| POST | `/api/v1/cycles/{public_id}/tasks` | 添加任务到周期 | 是 | `project.manage` | — |
| DELETE | `/api/v1/cycles/{public_id}/tasks/{task_public_id}` | 删除周期中的任务 | 是 | `project.manage` | — |
| GET | `/api/v1/cycles/{public_id}/summary` | 周期摘要 | 是 | `task.manage` | — |
| POST | `/api/v1/cycles/{public_id}/transfer-unfinished` | 转移未完成项 | 是 | `project.manage` | — |

### 项目模块

| 方法 | 端点 | 说明 | 认证 | 权限 | 备注 |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/project-modules` | 项目模块列表 | 是 | `project.manage` | — |
| POST | `/api/v1/project-modules` | 创建模块 | 是 | `project.manage` | — |
| GET | `/api/v1/project-modules/{public_id}` | 模块详情 | 是 | `project.manage` | — |
| PATCH, PUT | `/api/v1/project-modules/{public_id}` | 更新模块 | 是 | `project.manage` | — |
| DELETE | `/api/v1/project-modules/{public_id}` | 删除模块 | 是 | `project.manage` | — |
| POST | `/api/v1/project-modules/{public_id}/archive` | 归档模块 | 是 | `project.manage` | — |
| GET | `/api/v1/project-modules/{public_id}/tasks` | 模块任务 | 是 | `project.manage` | — |
| POST | `/api/v1/project-modules/{public_id}/tasks` | 添加任务到模块 | 是 | `project.manage` | — |
| DELETE | `/api/v1/project-modules/{public_id}/tasks/{task_public_id}` | 删除模块中的任务 | 是 | `project.manage` | — |
| GET | `/api/v1/project-modules/{public_id}/members` | 模块成员 | 是 | `project.manage` | — |
| POST | `/api/v1/project-modules/{public_id}/members` | 添加成员 | 是 | `project.manage` | — |
| DELETE | `/api/v1/project-modules/{public_id}/members/{user_public_id}` | 删除成员 | 是 | `project.manage` | — |
| GET | `/api/v1/project-modules/{public_id}/links` | 模块链接 | 是 | `project.manage` | — |
| POST | `/api/v1/project-modules/{public_id}/links` | 添加链接 | 是 | `project.manage` | — |
| PATCH, PUT | `/api/v1/project-module-links/{public_id}` | 更新链接 | 是 | `project.manage` | — |
| DELETE | `/api/v1/project-module-links/{public_id}` | 删除链接 | 是 | `project.manage` | — |
| GET | `/api/v1/project-modules/{public_id}/summary` | 模块摘要 | 是 | `project.manage` | — |

### 里程碑

| 方法 | 端点 | 说明 | 认证 | 权限 | 备注 |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/milestones` 🔄 | 里程碑列表 | 是 | `project.manage` | 需要 `project_public_id` 或 `project_public_ids`（逗号分隔） |
| POST | `/api/v1/milestones` 🔄 | 创建里程碑 | 是 | `project.manage` | 需要 `title`、`project_public_id`。可选：`due_at`（YYYY-MM-DD） |
| GET | `/api/v1/milestones/{public_id}` 🔄 | 里程碑详情 | 是 | `project.manage` | — |
| PATCH, PUT | `/api/v1/milestones/{public_id}` 🔄 | 更新里程碑 | 是 | `project.manage` | — |
| DELETE | `/api/v1/milestones/{public_id}` 🔄 | 删除里程碑 | 是 | `project.manage` | — |

### 依赖

| 方法 | 端点 | 说明 | 认证 | 权限 | 备注 |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/dependencies` 🔄 | 依赖列表 | 是 | `task.manage` | — |
| POST | `/api/v1/dependencies` 🔄 | 创建依赖 | 是 | `task.manage` | 类型：FS、SS、FF、SF、BLOCKS |
| DELETE | `/api/v1/dependencies/{public_id}` 🔄 | 删除依赖 | 是 | `task.manage` | — |

### 文件

| 方法 | 端点 | 说明 | 认证 | 权限 | 备注 |
|-------|----------|------------|:---:|-------------|----------|
| POST | `/api/v1/files` | 上传文件 | 是 | `task.manage` | `multipart/form-data`，最大 20MB |
| GET | `/api/v1/files/{public_id}` | 文件元数据 | 是 | `task.manage` | — |
| GET | `/api/v1/files/{public_id}/download` | 下载文件 | 是 | `task.manage` | 二进制响应 |
| DELETE | `/api/v1/files/{public_id}` | 删除文件 | 是 | `task.manage` | — |

### 模板

| 方法 | 端点 | 说明 | 认证 | 权限 | 备注 |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/template/tasks` 🔄 | 任务模板列表 | 是 | `task.manage` | — |
| POST | `/api/v1/template/tasks` 🔄 | 创建任务模板 | 是 | `task.manage` | — |
| GET | `/api/v1/template/tasks/{public_id}` 🔄 | 任务模板详情 | 是 | `task.manage` | — |
| PATCH, PUT | `/api/v1/template/tasks/{public_id}` 🔄 | 更新任务模板 | 是 | `task.manage` | — |
| DELETE | `/api/v1/template/tasks/{public_id}` 🔄 | 删除任务模板 | 是 | `task.manage` | — |
| POST | `/api/v1/template/tasks/{public_id}/apply` 🔄 | 应用任务模板 | 是 | `task.manage` | 从模板创建任务 |
| GET | `/api/v1/template/projects` 🔄 | 项目模板列表 | 是 | `project.manage` | — |
| POST | `/api/v1/template/projects` 🔄 | 创建项目模板 | 是 | `project.manage` | — |
| GET | `/api/v1/template/projects/{public_id}` 🔄 | 项目模板详情 | 是 | `project.manage` | — |
| PATCH, PUT | `/api/v1/template/projects/{public_id}` 🔄 | 更新项目模板 | 是 | `project.manage` | — |
| DELETE | `/api/v1/template/projects/{public_id}` 🔄 | 删除项目模板 | 是 | `project.manage` | — |
| POST | `/api/v1/template/projects/{public_id}/apply` 🔄 | 应用项目模板 | 是 | `project.manage` | 从模板创建项目 |

### 通知

| 方法 | 端点 | 说明 | 认证 | 权限 | 备注 |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/notifications` 🔄 | 通知列表 | 是 | `task.manage` | — |
| POST | `/api/v1/notifications` 🔄 | 创建通知 | 是 | `task.manage` | — |
| GET | `/api/v1/notifications/counters` 🔄 | 未读计数 | 是 | `task.manage` | — |
| PATCH, PUT | `/api/v1/notifications/{public_id}/read` 🔄 | 标记为已读 | 是 | `task.manage` | — |
| PATCH, PUT | `/api/v1/notifications/{public_id}/unread` 🔄 | 标记为未读 | 是 | `task.manage` | — |
| POST | `/api/v1/notifications/mark-all-read` 🔄 | 全部标记为已读 | 是 | `task.manage` | — |
| GET | `/api/v1/notifications/push-subscriptions` 🔄 | 推送订阅 | 是 | `task.manage` | — |
| POST | `/api/v1/notifications/push-subscriptions` 🔄 | 创建推送订阅 | 是 | `task.manage` | — |
| DELETE | `/api/v1/notifications/push-subscriptions/{public_id}` 🔄 | 删除推送订阅 | 是 | `task.manage` | — |
| POST | `/api/v1/notifications/push-test` 🔄 | 测试推送通知 | 是 | `task.manage` | — |

### 提醒

| 方法 | 端点 | 说明 | 认证 | 权限 | 备注 |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/reminders` 🔄 | 提醒列表 | 是 | `task.manage` | — |
| POST | `/api/v1/reminders` 🔄 | 创建提醒 | 是 | `task.manage` | — |
| GET | `/api/v1/reminders/{public_id}` 🔄 | 提醒详情 | 是 | `task.manage` | — |
| PATCH, PUT | `/api/v1/reminders/{public_id}` 🔄 | 更新提醒 | 是 | `task.manage` | — |
| DELETE | `/api/v1/reminders/{public_id}` 🔄 | 删除提醒 | 是 | `task.manage` | — |

### 日历

| 方法 | 端点 | 说明 | 认证 | 权限 | 备注 |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/calendar/events` 🔄 | 日历事件 | 是 | `task.manage` | 参数：`from`、`to` |
| POST | `/api/v1/calendar/events` 🔄 | 创建事件 | 是 | `task.manage` | — |
| GET | `/api/v1/calendar/events/{public_id}` 🔄 | 事件详情 | 是 | `task.manage` | — |
| PATCH, PUT | `/api/v1/calendar/events/{public_id}` 🔄 | 更新事件 | 是 | `task.manage` | — |
| DELETE | `/api/v1/calendar/events/{public_id}` 🔄 | 删除事件 | 是 | `task.manage` | — |
| GET | `/api/v1/calendar/my-day` 🔄 | 我的一天 | 是 | `task.manage` | 按天聚合 |
| GET | `/api/v1/calendar/my-week` 🔄 | 我的一周 | 是 | `task.manage` | 按周聚合 |
| GET | `/api/v1/calendar/my-month` 🔄 | 我的一个月 | 是 | `task.manage` | 按月聚合 |
| GET | `/api/v1/calendar/business` 🔄 | 业务日历 | 是 | `settings.manage` | — |
| POST | `/api/v1/calendar/business` 🔄 | 创建业务日历 | 是 | `settings.manage` | — |
| GET | `/api/v1/calendar/business/{public_id}` 🔄 | 业务日历详情 | 是 | `settings.manage` | — |
| PATCH, PUT | `/api/v1/calendar/business/{public_id}` 🔄 | 更新业务日历 | 是 | `settings.manage` | — |
| DELETE | `/api/v1/calendar/business/{public_id}` 🔄 | 删除业务日历 | 是 | `settings.manage` | — |
| GET | `/api/v1/calendar/holidays` 🔄 | 假期 | 是 | `settings.manage` | — |
| POST | `/api/v1/calendar/holidays` 🔄 | 创建假期 | 是 | `settings.manage` | — |
| GET | `/api/v1/calendar/holidays/{public_id}` 🔄 | 假期详情 | 是 | `settings.manage` | — |
| PATCH, PUT | `/api/v1/calendar/holidays/{public_id}` 🔄 | 更新假期 | 是 | `settings.manage` | — |
| DELETE | `/api/v1/calendar/holidays/{public_id}` 🔄 | 删除假期 | 是 | `settings.manage` | — |
| GET | `/api/v1/calendar/working-hours` 🔄 | 工作时间 | 是 | `settings.manage` | — |
| POST | `/api/v1/calendar/working-hours` 🔄 | 创建工作时间 | 是 | `settings.manage` | — |
| GET | `/api/v1/calendar/working-hours/{public_id}` 🔄 | 工作时间详情 | 是 | `settings.manage` | — |
| PATCH, PUT | `/api/v1/calendar/working-hours/{public_id}` 🔄 | 更新工作时间 | 是 | `settings.manage` | — |
| DELETE | `/api/v1/calendar/working-hours/{public_id}` 🔄 | 删除工作时间 | 是 | `settings.manage` | — |

### 页面数据（前端 API）

| 方法 | 端点 | 说明 | 认证 | 权限 | 备注 |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/pages/my-day` | "我的一天"数据 | 是 | `task.manage` | SPA 页面数据 |
| GET | `/api/v1/pages/kanban` | 看板数据 | 是 | `task.manage` | SPA 页面数据 |
| GET | `/api/v1/pages/my-week` | "我的一周"数据 | 是 | `task.manage` | SPA 页面数据 |

### 持久化代理运行

由有界 cron 工作器执行的自作用域持久化多步骤运行。步骤参数和结果静态加密；步骤工具以提交者身份执行并重新校验账号/角色/工作空间。`cancel` 与 `retry` 需要 `row_version` / `If-Match`（422 校验，409 冲突并带 `meta.current_row_version`）。

| 方法 | 端点 | 说明 | 认证 | 权限 | 备注 |
|------|------|------|:---:|------|------|
| GET | `/api/v1/agent-runs` | 列出自己的运行 | 是 | self | 过滤 `status`，分页 `limit`/`page`；root 可见所有工作空间 |
| POST | `/api/v1/agent-runs` | 排队运行 | 是 | self | `title`、`steps`（1–20：`title`、`tool`、`arguments`、`max_attempts` 1–10、`retry_delay_seconds` 0–3600、`requires_approval`）、`approval_reviewers`（工作空间内其他用户）；破坏性/出站步骤需要审批 |
| GET | `/api/v1/agent-runs/{public_id}` | 运行详情 | 是 | self | 所有者可看运行/步骤元数据及解密结果（不含原始参数） |
| POST | `/api/v1/agent-runs/{public_id}/cancel` | 取消运行 | 是 | self | `row_version` / `If-Match`；立即取消未完成步骤 |
| POST | `/api/v1/agent-runs/{public_id}/retry` | 重试失败/已取消运行 | 是 | self | `row_version` / `If-Match`；保留已完成步骤并重排其余步骤 |
| POST | `/api/v1/agent-runs/{public_id}/tick` | 有界即时运行步进 | 是 | self | 在 `max_seconds`（1–10，默认 5）内同步推进待执行步骤；返回 `tick_status`（`completed`/`failed`/`cancelled`/`waiting_approval`/`already_terminal`/`expired`/`busy`） |

### 代理经验

按当前工作空间和所有者隔离的结构化经验条目（外部客户门户用户会被拒绝）。`PATCH`/`PUT` 与 `feedback` 需要 `row_version` 或 `expected_row_version` / `If-Match`；过期版本返回带 `meta.current_row_version` 的 `409 EXPERIENCE_VERSION_CONFLICT`。 记录条目会返回 `possible_duplicates`（规范化词元相似度与相同 `transfer_key`），`duplicates` 列出候选对，`merge` 将重复项标记为已替代（需要重复项的 `row_version`/`If-Match`），之后列表/搜索默认隐藏，除非传 `include_superseded=true`。条目包含 `lifecycle`（`age_days`、`decay_factor`、`quality_score`、`stale`），`overview.quality` 提供活跃/已替代/过期/高质量数量、平均质量、反馈覆盖率与重复对数量。

| 方法 | 端点 | 说明 | 认证 | 权限 | 备注 |
|------|------|------|:---:|------|------|
| GET | `/api/v1/agent-experience/overview` | 经验概览 | 是 | self | 总条目数、`outcome` 分组、适用性汇总、已使用的 `context_type` 及 `quality` 生命周期指标 |
| GET | `/api/v1/agent-experience/duplicates` | 重复候选 | 是 | self | 可选 `threshold`（0.1–0.99，默认 0.65）；仅针对所有者活跃条目的候选对 |
| GET | `/api/v1/agent-experience` | 列表/搜索 | 是 | self | 过滤：`query`、`search_mode=semantic`（`semantic=true` 启用本地中英/俄英语义排序并返回 `search_signals`）、`transfer_key`、`context_type`、`outcome`、`tag`、`project_public_id`、`task_public_id`、`limit`、`page` |
| POST | `/api/v1/agent-experience` | 记录条目 | 是 | self | 字段：`context_type`、`transfer_key`、`outcome`、`confidence`、`situation`、`action_taken`、`expected_result`、`actual_result`、`lesson`、`tags`、`project_public_id`、`task_public_id`、`metadata`；项目/任务关联需要相应权限和对象级访问 |
| GET | `/api/v1/agent-experience/{public_id}` | 条目详情 | 是 | self | 仅当前工作空间中自己的条目 |
| PATCH, PUT | `/api/v1/agent-experience/{public_id}` | 更新条目 | 是 | self | 使用 `row_version`（或 `If-Match`）进行乐观并发控制 |
| POST | `/api/v1/agent-experience/{public_id}/feedback` | 适用性反馈 | 是 | self | `row_version`、`applied`（`true`/`false`）、可选 `note`；更新 `applicability` 计数 |
| POST | `/api/v1/agent-experience/{public_id}/merge` | 合并重复项 | 是 | self | 规范条目 `{public_id}`；`duplicate_public_id`、重复项的 `row_version`/`If-Match`、可选 `note`；将重复项标记为已替代 |
| DELETE | `/api/v1/agent-experience/{public_id}` | 删除条目 | 是 | self | 不可恢复 |

### 项目课程（带审核的团队课程）

项目课程存储在 `project_lessons` 表中，按工作空间和项目隔离（通过 `ProjectService::get` 检查对象级访问，外部客户门户用户会被拒绝）。具有项目访问权限的成员可以提交课程（`pending`）；项目审核人（项目创建者、负责人、团队负责人或拥有工作空间级 `project.manage` 的用户）可以批准或拒绝。已批准的课程对项目所有可读成员可见；`pending`/`rejected` 提案仅作者和审核人可见。作者编辑已拒绝课程会重新提交审核；已批准课程只能由审核人修改。`PATCH`/`PUT`、`approve` 和 `reject` 需要 `row_version`（版本过期返回带 `meta.current_row_version` 的 `409 LESSON_VERSION_CONFLICT`），`reject` 必须提供 `note`。可选字段 `source_experience_public_id`（`exp_...`）将课程关联到作者在同一工作空间中的个人经验条目：服务器会验证条目归属，只有课程作者可以更改或清除该关联（审核人不可）。 可选字段 `task_public_id`（`tsk_...`）将课程关联到同一项目中可访问的任务（通过 `TaskService` 校验）。提交会返回 `possible_duplicates`；审核人可查看 `duplicates`、`metrics`（状态、批准率、过期已批准、任务/经验关联覆盖率、重复对）并执行 `merge`（规范 `{public_id}`、`duplicate_public_id`、重复项 `row_version`/`If-Match`）。已替代课程从列表中隐藏；响应包含 decay/freshness `lifecycle` 与 `superseded_by_public_id`。

| 方法 | 端点 | 说明 | 认证 | 权限 | 备注 |
|------|------|------|:---:|------|------|
| GET | `/api/v1/projects/{project_public_id}/lessons` | 项目课程列表 | 是 | `project.manage` / `project.view` | 过滤：`status`（默认 `approved`，可选 `pending`、`rejected`、`all`）、`query`、`tag`、`transfer_key`、`limit`、`page`；非审核人仅见已批准课程及自己的提案 |
| POST | `/api/v1/projects/{project_public_id}/lessons` | 提交课程 | 是 | `project.manage` / `project.view` | 字段：`title`（≤200）、`situation`（≤4000）、`lesson`（≤4000）、`tags`（≤20）、`transfer_key`（≤160）、可选 `source_experience_public_id`（自己的经验条目）、可选 `task_public_id`（同一项目中可访问的任务）；创建为 `pending` 并返回 `possible_duplicates` |
| GET | `/api/v1/projects/{project_public_id}/lessons/duplicates` | 课程重复候选 | 是 | `project.manage` / `project.view` | 可选 `threshold`；针对当前用户可见课程的候选对 |
| GET | `/api/v1/projects/{project_public_id}/lessons/metrics` | 课程质量指标 | 是 | `project.manage` / `project.view` | 活跃/已替代数量、状态分布、批准率、过期已批准、任务/经验关联覆盖率、重复对 |
| GET | `/api/v1/project-lessons/{public_id}` | 课程详情 | 是 | `project.manage` / `project.view` | 仅可访问项目；`pending`/`rejected` 仅作者和审核人可见 |
| PATCH, PUT | `/api/v1/project-lessons/{public_id}` | 更新课程 | 是 | `project.manage` / `project.view` | 作者仅可编辑 `pending`/`rejected`（编辑 `rejected` 会重新提交为 `pending`）；审核人可编辑任意状态；需要 `row_version` / `If-Match` |
| POST | `/api/v1/project-lessons/{public_id}/approve` | 批准课程 | 是 | `project.manage` | 仅项目审核人；`row_version`，可选 `note`；`pending` → `approved` |
| POST | `/api/v1/project-lessons/{public_id}/reject` | 拒绝课程 | 是 | `project.manage` | 仅项目审核人；`row_version` 和必填 `note`；`pending` → `rejected` |
| POST | `/api/v1/project-lessons/{public_id}/merge` | 合并重复课程 | 是 | `project.manage` | 仅项目审核人；规范 `{public_id}`、`duplicate_public_id`、重复项 `row_version`/`If-Match`；将重复项标记为已替代 |
| DELETE | `/api/v1/project-lessons/{public_id}` | 删除课程 | 是 | `project.manage` / `project.view` | 作者仅可撤回自己的 `pending`/`rejected`；已批准课程仅审核人可删除（软删除） |

### 自定义 MCP playbook


工作空间自定义 playbook 提示词管理（权限 `settings.manage`）。内置名称（`experience_transfer`、`bug_fix`、`spec_change`、`swarm_plan`、`review_gate`）已保留；`name` 创建后不可修改；`PATCH`/`PUT` 需要 `row_version` / `expected_row_version` / `If-Match`（API 密钥默认必须，过期版本返回带 `meta.current_row_version` 的 `409 PLAYBOOK_VERSION_CONFLICT`）。 每次创建/更新都会保存不可变版本；历史支持列出版本、读取版本、任意两版本的逐行差异，以及将版本恢复为新修订（需要当前 `row_version`/`If-Match`）。

| 方法 | 端点 | 说明 | 认证 | 权限 | 备注 |
|------|------|------|:---:|------|------|
| GET | `/api/v1/admin/agent-playbooks` | 列表 | 是 | `settings.manage` | 当前工作空间的全部自定义 playbook（包括已停用） |
| POST | `/api/v1/admin/agent-playbooks` | 创建 | 是 | `settings.manage` | 字段：`name`（`[a-z0-9][a-z0-9_-]{2,63}`）、`title`、`description`、`body_markdown`、`is_enabled` |
| GET | `/api/v1/admin/agent-playbooks/{public_id}` | 详情 | 是 | `settings.manage` | 仅当前工作空间 |
| PATCH, PUT | `/api/v1/admin/agent-playbooks/{public_id}` | 更新 | 是 | `settings.manage` | `title`、`description`、`body_markdown`、`is_enabled`；必需 `row_version` / `If-Match` |
| DELETE | `/api/v1/admin/agent-playbooks/{public_id}` | 删除 | 是 | `settings.manage` | 从 `prompts/list` 和 `prompts/get` 中移除 |
| GET | `/api/v1/admin/agent-playbooks/{public_id}/versions` | 版本历史 | 是 | `settings.manage` | 带 `change_note` 与 `current_row_version` 的不可变快照 |
| GET | `/api/v1/admin/agent-playbooks/{public_id}/versions/{version}` | 版本快照 | 是 | `settings.manage` | 指定版本的完整快照 |
| GET | `/api/v1/admin/agent-playbooks/{public_id}/diff` | 版本差异 | 是 | `settings.manage` | 查询参数 `from`、`to`（默认最新一对）；字段变更标记与行级差异操作 |
| POST | `/api/v1/admin/agent-playbooks/{public_id}/restore` | 恢复版本 | 是 | `settings.manage` | 请求体 `version`、当前 `row_version`/`If-Match`、可选 `change_note`；创建新修订 |

### 工时记录



| 方法 | 端点 | 说明 | 认证 | 权限 | 备注 |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/worklogs` 🔄 | 时间记录列表 | 是 | `task.manage | worklog.view` | — |
| POST | `/api/v1/worklogs` 🔄 | 创建时间记录 | 是 | `task.manage | worklog.manage` | 需要 `task_public_id`、`minutes_spent`（整数，分钟）、`logged_at`（YYYY-MM-DD）、`activity_code`（字符串） |
| GET | `/api/v1/worklogs/summary` | 时间摘要 | 是 | `task.manage` | — |
| GET | `/api/v1/worklogs/earnings` | 时间收益 | 是 | `task.manage` | — |
| GET | `/api/v1/worklogs/matrix` | 时间矩阵 | 是 | `task.manage` | — |
| GET | `/api/v1/worklogs/detail` | 时间记录详情 | 是 | `task.manage` | 需要 `project_public_id` |
| GET | `/api/v1/worklogs/{public_id}` 🔄 | 记录详情 | 是 | `task.manage` | — |
| PATCH, PUT | `/api/v1/worklogs/{public_id}` 🔄 | 更新记录 | 是 | `task.manage` | 可更新字段：`minutes_spent`、`description`、`logged_at` |
| DELETE | `/api/v1/worklogs/{public_id}` 🔄 | 删除记录 | 是 | `task.manage` | — |
| GET | `/api/v1/worklogs/task/{public_id}` | 按任务的时间 | 是 | `task.manage` | — |

### 财务：费率与收益

价目表（`rate_cards`）定义三种费率——成本（`cost`）、售价（`bill`）和执行人报酬（`payout`）——并关联到客户和项目。创建时间记录时费率会快照到该记录；修改价目表不会重写历史，重算（`recalculate`）是显式的管理操作，已关闭的期间（`lock`）不会被重算。

| 方法 | 端点 | 说明 | 认证 | 权限 | 备注 |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/rate-cards` | 价目表列表 | 是 | `finance.ratecard.manage` | — |
| POST | `/api/v1/rate-cards` | 创建价目表 | 是 | `finance.ratecard.manage` | — |
| GET | `/api/v1/rate-cards/{public_id}` | 获取价目表 | 是 | `finance.ratecard.manage` | — |
| PATCH, PUT | `/api/v1/rate-cards/{public_id}` | 更新价目表 | 是 | `finance.ratecard.manage` | — |
| DELETE | `/api/v1/rate-cards/{public_id}` | 归档价目表 | 是 | `finance.ratecard.manage` | 已关联的价目表只能归档 |
| GET | `/api/v1/rate-cards/{public_id}/lines` | 价目表行 | 是 | `finance.ratecard.manage` | — |
| POST | `/api/v1/rate-cards/{public_id}/lines` | 创建行 | 是 | `finance.ratecard.manage` | — |
| PATCH, PUT | `/api/v1/rate-card-lines/{public_id}` | 更新行 | 是 | `finance.ratecard.manage` | — |
| DELETE | `/api/v1/rate-card-lines/{public_id}` | 删除行 | 是 | `finance.ratecard.manage` | — |
| GET | `/api/v1/rate-card-assignments` | 关联列表 | 是 | `finance.ratecard.manage` | — |
| POST | `/api/v1/rate-card-assignments` | 创建关联 | 是 | `finance.ratecard.manage` | — |
| DELETE | `/api/v1/rate-card-assignments/{public_id}` | 删除关联 | 是 | `finance.ratecard.manage` | — |
| GET | `/api/v1/rates/preview` | 费率诊断 | 是 | `task.manage` | 需要任务或项目+客户；无财务查看权限时 403 |
| POST | `/api/v1/rates/recalculate` | 重算费率 | 是 | `finance.rate.manage` | `date_from`、`date_to`、`dry_run`（默认 `true`） |
| POST | `/api/v1/rates/lock` | 关闭期间 | 是 | `finance.rate.manage` | — |
| POST | `/api/v1/rates/unlock` | 打开期间 | 是 | `finance.rate.manage` | — |
| GET | `/api/v1/rates/locks` | 已关闭期间 | 是 | `finance.rate.manage` | — |
| GET | `/api/v1/me/earnings` | 我的收益 | 是 | `task.manage` | 仅限本人；外部执行人可用（`external_executor_ok`） |
| GET | `/api/v1/me/earnings/available` | 是否有收益 | 是 | `task.manage` | `{available: bool}` |

**设置（scope `system`，权限 `settings.manage`）：** `finance.default_currency`（组织货币）、`finance.cost_from_payout_markup_percent`（由报酬推导成本，`null` 为关闭）、`finance.auto_close.mode`（`off`/`weekly`/`monthly`）、`finance.auto_close.lag_days`（自动关闭延迟）。

**权限：** `finance.rate.view_own_payout`（本人报酬；默认授予 `external_guest`）、`finance.rate.view_own_cost`、`finance.rate.view_cost`、`finance.rate.view_bill`、`finance.rate.manage`、`finance.ratecard.manage`。推荐组合：团队负责人 — `view_cost`；商务 — `view_bill` + `ratecard.manage`；财务管理员 — 全部 `finance.*`。

### 仪表盘与分析

| 方法 | 端点 | 说明 | 认证 | 权限 | 备注 |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/dashboard/summary` 🔄 | 仪表盘摘要 | 是 | `task.manage` | 逾期任务、未分配 |
| GET | `/api/v1/analytics/summary` 🔄 | 分析摘要 | 是 | `task.manage` | — |
| GET | `/api/v1/analytics/projects` 🔄 | 按项目分析 | 是 | `task.manage` | — |
| GET | `/api/v1/analytics/users` 🔄 | 按用户分析 | 是 | `task.manage` | — |
| GET | `/api/v1/dashboard/widgets` | 仪表盘小组件 | 是 | — | 当前用户小组件 |
| PUT | `/api/v1/dashboard/widgets` | 保存小组件 | 是 | — | 更新当前用户小组件 |

### 搜索

| 方法 | 端点 | 说明 | 认证 | 权限 | 备注 |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/search/global` 🔄 | 全局搜索 | 是 | `task.manage` | 跨所有实体 |
| GET | `/api/v1/search/suggestions` | 搜索建议 | 是 | `task.manage` | — |
| GET | `/api/v1/search/tasks` 🔄 | 搜索任务 | 是 | `task.manage` | — |
| GET | `/api/v1/search/projects` 🔄 | 搜索项目 | 是 | `task.manage` | — |
| GET | `/api/v1/search/clients` 🔄 | 搜索客户 | 是 | `task.manage` | — |
| GET | `/api/v1/search/counterparties` | 搜索交易方 | 是 | `task.manage` | — |

### 提及与回应

| 方法 | 端点 | 说明 | 认证 | 权限 | 备注 |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/mentions` 🔄 | 提及列表 | 是 | `task.manage` | — |
| POST | `/api/v1/mentions` 🔄 | 创建提及 | 是 | `task.manage` | — |
| DELETE | `/api/v1/mentions/{public_id}` 🔄 | 删除提及 | 是 | `task.manage` | — |
| GET | `/api/v1/reactions` 🔄 | 回应列表 | 是 | `task.manage` | — |
| POST | `/api/v1/reactions` 🔄 | 添加回应 | 是 | `task.manage` | — |
| DELETE | `/api/v1/reactions/{public_id}` 🔄 | 删除回应 | 是 | `task.manage` | — |

### 订阅与收藏

| 方法 | 端点 | 说明 | 认证 | 权限 | 备注 |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/subscriptions` 🔄 | 订阅列表 | 是 | `task.manage` | — |
| POST | `/api/v1/subscriptions` 🔄 | 创建订阅 | 是 | `task.manage` | — |
| DELETE | `/api/v1/subscriptions/{public_id}` 🔄 | 删除订阅 | 是 | `task.manage` | — |
| GET | `/api/v1/favorites` 🔄 | 收藏列表 | 是 | `task.manage` | — |
| POST | `/api/v1/favorites` 🔄 | 添加收藏 | 是 | `task.manage` | — |
| DELETE | `/api/v1/favorites/{public_id}` 🔄 | 删除从收藏 | 是 | `task.manage` | — |

### 已保存视图

已保存视图支持严格乐观并发控制：列表和详情响应包含 `row_version`；`PATCH`/`PUT /api/v1/views/{public_id}` 接受 `row_version` / `expected_row_version` / `If-Match`（API 密钥调用默认必须提供前置条件），版本过期返回带 `meta.current_row_version` 的 `409 ROW_VERSION_CONFLICT`，归档或任何成功更新都会原子递增 `row_version`。

| 方法 | 端点 | 说明 | 认证 | 权限 | 备注 |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/views` 🔄 | 已保存视图列表 | 是 | `task.manage` | — |
| POST | `/api/v1/views` 🔄 | 创建已保存视图 | 是 | `task.manage` | — |
| GET | `/api/v1/views/{public_id}` | 已保存视图详情 | 是 | `task.manage` | — |
| PATCH, PUT | `/api/v1/views/{public_id}` 🔄 | 更新已保存视图 | 是 | `task.manage` | 乐观锁（`row_version`/`If-Match`；API 密钥调用必须提供前置条件；返回带 `meta.current_row_version` 的 `409 ROW_VERSION_CONFLICT`） |
| DELETE | `/api/v1/views/{public_id}` 🔄 | 删除已保存视图 | 是 | `task.manage` | — |
| POST | `/api/v1/views/{public_id}/archive` | 归档已保存视图 | 是 | `task.manage` | — |
| POST | `/api/v1/views/{public_id}/duplicate` | 复制已保存视图 | 是 | `task.manage` | — |
| POST | `/api/v1/views/{public_id}/pin` | 固定视图 | 是 | `task.manage` | — |
| POST | `/api/v1/views/{public_id}/touch-last-used` | 更新last_used_at | 是 | `task.manage` | — |
| GET | `/api/v1/views/{public_id}/task-filters` | 视图任务过滤器 | 是 | `task.manage` | — |

### 活动与审计

| 方法 | 端点 | 说明 | 认证 | 权限 | 备注 |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/activity/feed` 🔄 | 活动流 | 是 | `logs.view` | — |
| GET | `/api/v1/history/entity/{entity_type}/{public_id}` 🔄 | 实体历史 | 是 | `logs.view` | — |
| GET | `/api/v1/audit/list` 🔄 | 审计列表 | 是 | `logs.view` | — |
| GET | `/api/v1/audit/user/{public_id}` 🔄 | 按用户审计 | 是 | `logs.view` | — |
| GET | `/api/v1/audit/entity/{entity_type}/{public_id}` 🔄 | 按实体审计 | 是 | `logs.view` | — |

### 日志

| 方法 | 端点 | 说明 | 认证 | 权限 | 备注 |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/logs/request` | 请求日志 | 是 | `logs.view` | — |
| GET | `/api/v1/logs/security` | 安全日志 | 是 | `logs.view` | — |
| GET | `/api/v1/logs/audit` | 审计日志 | 是 | `logs.view` | — |
| GET | `/api/v1/logs/frontend-errors/chart` | 前端错误图表 | 是 | `logs.view` | 前端错误聚合 |

### 设置与功能开关

| 方法 | 端点 | 说明 | 认证 | 权限 | 备注 |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/settings` 🔄 | 设置列表 | 是 | `settings.manage | settings.view` | — |
| GET | `/api/v1/settings/{name}` 🔄 | 设置值 | 是 | `settings.manage` | — |
| POST, PUT, PATCH | `/api/v1/settings/{name}` 🔄 | 设置设置 | 是 | `settings.manage` | — |
| POST | `/api/v1/settings/branding/logo` | 上传品牌 Logo（multipart 字段 `file`） | 是 | `settings.manage` | 写入 `branding.logo`；光栅图像 ≤2 MiB；替换之前的 Logo |
| DELETE | `/api/v1/settings/branding/logo` | 删除品牌 Logo | 是 | `settings.manage` | 清除 `branding.logo` 并删除已保存的文件 |
| GET | `/api/v1/retention/metadata` 🔄 | 保留元数据 | 是 | `settings.manage` | — |
| POST, PUT, PATCH | `/api/v1/retention/metadata` 🔄 | 设置保留 | 是 | `settings.manage` | — |
| GET | `/api/v1/feature-flags` 🔄 | 功能开关列表 | 是 | `feature_flag.manage` | — |
| PATCH, PUT | `/api/v1/feature-flags/{public_id}` 🔄 | 更新功能开关 | 是 | `feature_flag.manage` | — |
| GET | `/api/v1/settings/public` | 公开设置 | 是 | `task.manage` | 允许外部执行者访问 |

### 自定义字段

| 方法 | 端点 | 说明 | 认证 | 权限 | 备注 |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/custom-fields` 🔄 | 字段列表 | 是 | `settings.manage` | — |
| POST | `/api/v1/custom-fields` 🔄 | 创建字段 | 是 | `settings.manage` | — |
| GET | `/api/v1/custom-fields/{public_id}` 🔄 | 字段详情 | 是 | `settings.manage` | — |
| PATCH, PUT | `/api/v1/custom-fields/{public_id}` 🔄 | 更新字段 | 是 | `settings.manage` | — |
| DELETE | `/api/v1/custom-fields/{public_id}` 🔄 | 删除字段 | 是 | `settings.manage` | — |
| GET | `/api/v1/custom-fields/values` 🔄 | 字段值 | 是 | `task.manage \| task.view \| project.manage \| project.view \| client.manage \| company.manage \| contact.manage \| user.view \| user.manage \| settings.manage` | 需要实体访问权限 |
| POST, PUT, PATCH | `/api/v1/custom-fields/values` 🔄 | 设置值 | 是 | `task.manage \| project.manage \| client.manage \| company.manage \| contact.manage \| user.manage \| settings.manage` | 需要实体访问权限 |

### 工作流规则

| 方法 | 端点 | 说明 | 认证 | 权限 | 备注 |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/workflow/rules` 🔄 | 规则列表 | 是 | `settings.manage` | — |
| POST | `/api/v1/workflow/rules` 🔄 | 创建规则 | 是 | `settings.manage` | — |
| GET | `/api/v1/workflow/rules/{public_id}` 🔄 | 规则详情 | 是 | `settings.manage` | — |
| PATCH, PUT | `/api/v1/workflow/rules/{public_id}` 🔄 | 更新规则 | 是 | `settings.manage` | — |
| DELETE | `/api/v1/workflow/rules/{public_id}` 🔄 | 删除规则 | 是 | `settings.manage` | — |
| POST | `/api/v1/workflow/rules/{public_id}/run-test` 🔄 | 测试规则运行 | 是 | `settings.manage` | — |
| GET | `/api/v1/workflow/runs` 🔄 | 运行历史 | 是 | `settings.manage` | — |

### SLA

| 方法 | 端点 | 说明 | 认证 | 权限 | 备注 |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/sla/policies` 🔄 | SLA 策略列表 | 是 | `settings.manage` | — |
| POST | `/api/v1/sla/policies` 🔄 | 创建SLA 策略 | 是 | `settings.manage` | — |
| GET | `/api/v1/sla/policies/{public_id}` 🔄 | SLA 策略详情 | 是 | `settings.manage` | — |
| PATCH, PUT | `/api/v1/sla/policies/{public_id}` 🔄 | 更新SLA 策略 | 是 | `settings.manage` | — |
| DELETE | `/api/v1/sla/policies/{public_id}` 🔄 | 删除SLA 策略 | 是 | `settings.manage` | — |
| GET | `/api/v1/sla/report` 🔄 | SLA 报告 | 是 | `settings.manage` | — |
| POST | `/api/v1/sla/assign/{public_id}` 🔄 | 分配任务 SLA | 是 | `settings.manage` | — |

### 审批

| 方法 | 端点 | 说明 | 认证 | 权限 | 备注 |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/approvals` 🔄 | 审批列表 | 是 | `approval.manage` | — |
| POST | `/api/v1/approvals` 🔄 | 创建审批 | 是 | `approval.manage` | — |
| GET | `/api/v1/approvals/{public_id}` 🔄 | 审批详情 | 是 | `approval.manage` | — |
| POST | `/api/v1/approvals/{public_id}/approve` 🔄 | 审批 | 是 | `approval.manage` | — |
| POST | `/api/v1/approvals/{public_id}/reject` 🔄 | 拒绝审批 | 是 | `approval.manage` | — |

### Webhook

| 方法 | 端点 | 说明 | 认证 | 权限 | 备注 |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/webhooks` 🔄 | Webhook列表 | 是 | `webhook.manage` | — |
| POST | `/api/v1/webhooks` 🔄 | 创建Webhook | 是 | `webhook.manage` | 需要 `endpoint`（URL，最大 2048）、`events`（字符串数组） |
| PATCH, PUT | `/api/v1/webhooks/{public_id}` 🔄 | 更新Webhook | 是 | `webhook.manage` | — |
| DELETE | `/api/v1/webhooks/{public_id}` 🔄 | 删除Webhook | 是 | `webhook.manage` | — |
| GET | `/api/v1/webhooks/deliveries` 🔄 | 所有投递 | 是 | `webhook.manage` | — |
| GET | `/api/v1/webhooks/{public_id}/deliveries` 🔄 | Webhook 投递 | 是 | `webhook.manage` | — |
| POST | `/api/v1/webhooks/{public_id}/test` 🔄 | 测试Webhook | 是 | `webhook.manage` | — |

#### 通用电商网关与 Webhook 协议（v1.0 标准规范）

TropaTT 为 CRM 出站事件与外部电商 CMS 连接器（OpenCart 1.5–4.x, 1C-Bitrix, WooCommerce, InSales, CS-Cart, PrestaShop, Shop-Script, Moguta, Tilda, Shopify, Magento 2）提供统一的 Webhook 协议：

- **入站连接器签名验证**：
  - 所有传入的 Webhook 请求必须包含基于店铺共享密钥计算的 `X-Hub-Signature-256: sha256=<hex_hmac>` 请求头。
  - 防重放攻击机制：严格校验 `X-Idempotency-Key`（UUIDv4），且请求时间戳与服务端时钟偏差不得超过 $\pm 300$ 秒。
- **出站交付架构**：
  - 出站事件通过队列执行器异步分发，支持指数退避重试（1分钟、5分钟、15分钟、1小时）。
  - 出站请求头：
    - `X-Webhook-Event`：触发的事件标识（如 `order.created`, `task.status_changed`）。
    - `X-Webhook-Timestamp`：ISO 8601 UTC 交付时间戳。
    - `X-Webhook-Signature`：基于订阅密钥计算的原始主体 `sha256=<hex_hmac>` 签名。
  - SSRF 出站防御：解析到回环地址（`127.0.0.0/8`）、私有网络（`10.0.0.0/8`, `172.16.0.0/12`, `192.168.0.0/16`）、IPv6 链路本地或云元数据服务的端点，将被出口安全校验层直接阻断。
  - 敏感数据脱敏：出站载荷在序列化前自动过滤密码、访问令牌、API 密钥、密码哈希及敏感内部费率（`cost_rate`, `bill_rate`, `cost_amount`, `bill_amount`）。
- **标准事件类型编码**：
  - 电商领域：`order.created`, `order.updated`, `customer.sync`, `inventory.sync`, `product.sync`。
  - 核心 CRM：`task.created`, `task.updated`, `task.deleted`, `task.status_changed`, `project.created`, `project.updated`, `project.deleted`, `user.created`, `user.updated`, `user.deleted`, `cycle.*`, `client.*`, `counterparty.*`, `contact.*`, `company.*`, `organization.*`, `file.uploaded`。

### 导入与导出

| 方法 | 端点 | 说明 | 认证 | 权限 | 备注 |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/import/jobs` | 导入任务列表 | 是 | `import.manage` | — |
| POST | `/api/v1/import/jobs` | 创建导入任务 | 是 | `import.manage` | `multipart/form-data` |
| GET | `/api/v1/import/jobs/{public_id}` | 导入任务状态 | 是 | `import.manage` | — |
| POST | `/api/v1/import/jobs/{public_id}/cancel` | 取消导入 | 是 | `import.manage` | — |
| POST | `/api/v1/import/jobs/{public_id}/retry` | 重试导入 | 是 | `import.manage` | — |
| GET | `/api/v1/export/jobs` | 导出任务列表 | 是 | `export.manage` | — |
| POST | `/api/v1/export/jobs` | 创建导出任务 | 是 | `export.manage` | — |
| GET | `/api/v1/export/jobs/{public_id}` | 导出任务状态 | 是 | `export.manage` | — |
| GET | `/api/v1/export/jobs/{public_id}/download` | 下载导出 | 是 | `export.manage` | 二进制 |
| POST | `/api/v1/export/jobs/{public_id}/cancel` | 取消导出 | 是 | `export.manage` | — |
| POST | `/api/v1/export/jobs/{public_id}/retry` | 重试导出 | 是 | `export.manage` | — |

### 回收站

| 方法 | 端点 | 说明 | 认证 | 权限 | 备注 |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/recycle-bin` 🔄 | 回收站列表 | 是 | `recycle_bin.manage` | — |
| POST | `/api/v1/recycle-bin/{public_id}/restore` 🔄 | 恢复 | 是 | `recycle_bin.manage` | — |
| DELETE, POST | `/api/v1/recycle-bin/{public_id}/purge` 🔄 | 清除（永久删除） | 是 | `recycle_bin.manage` | — |

### 重复任务

| 方法 | 端点 | 说明 | 认证 | 权限 | 备注 |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/recurring` 🔄 | 重复规则列表 | 是 | `task.manage` | 过滤器：`project_public_id`、`is_active` |
| POST | `/api/v1/recurring` 🔄 | 创建规则 | 是 | `task.manage` | — |
| GET | `/api/v1/recurring/{public_id}` 🔄 | 规则详情 | 是 | `task.manage` | — |
| PATCH, PUT | `/api/v1/recurring/{public_id}` 🔄 | 更新规则 | 是 | `task.manage` | 乐观锁（`row_version`）；API 密钥请求必须提供版本前置条件 |
| DELETE | `/api/v1/recurring/{public_id}` 🔄 | 删除规则 | 是 | `task.manage` | — |
| POST | `/api/v1/recurring/{public_id}/pause` 🔄 | 暂停规则 | 是 | `task.manage` | 乐观锁（`row_version`/`If-Match`） |
| POST | `/api/v1/recurring/{public_id}/resume` 🔄 | 恢复规则 | 是 | `task.manage` | 乐观锁（`row_version`/`If-Match`） |

### 评估集

| 方法 | 端点 | 说明 | 认证 | 权限 | 备注 |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/estimate-sets` | 评估集列表 | 是 | `project.manage` | — |
| POST | `/api/v1/estimate-sets` | 创建评估集 | 是 | `project.manage` | — |
| GET | `/api/v1/estimate-sets/{public_id}` | 评估集详情 | 是 | `project.manage` | — |
| PATCH, PUT | `/api/v1/estimate-sets/{public_id}` | 更新评估集 | 是 | `project.manage` | — |
| POST | `/api/v1/estimate-sets/{public_id}/archive` | 归档评估集 | 是 | `project.manage` | — |
| DELETE | `/api/v1/estimate-sets/{public_id}` | 删除评估集 | 是 | `project.manage` | — |
| GET | `/api/v1/estimate-sets/{public_id}/options` | 集合选项 | 是 | `project.manage` | — |
| POST | `/api/v1/estimate-sets/{public_id}/options` | 创建选项 | 是 | `project.manage` | — |
| PATCH, PUT | `/api/v1/estimate-options/{public_id}` | 更新选项 | 是 | `project.manage` | — |
| POST | `/api/v1/estimate-options/{public_id}/archive` | 归档选项 | 是 | `project.manage` | — |
| DELETE | `/api/v1/estimate-options/{public_id}` | 删除选项 | 是 | `project.manage` | — |
| GET | `/api/v1/tasks/{public_id}/estimates` | 任务估算 | 是 | `task.manage` | — |
| POST | `/api/v1/tasks/{public_id}/estimates` | 分配估算 | 是 | `task.manage` | — |
| DELETE | `/api/v1/tasks/{public_id}/estimates/{set_public_id}` | 删除估算 | 是 | `task.manage` | — |
| GET | `/api/v1/projects/{public_id}/estimate-summary` | 项目估算摘要 | 是 | `project.manage` | — |
| GET | `/api/v1/cycles/{public_id}/estimate-summary` | 周期估算摘要 | 是 | `task.manage` | — |
| GET | `/api/v1/project-modules/{public_id}/estimate-summary` | 模块估算摘要 | 是 | `project.manage` | — |

### 便签

| 方法 | 端点 | 说明 | 认证 | 权限 | 备注 |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/sticky-notes` | 便签列表 | 是 | `task.manage` | — |
| POST | `/api/v1/sticky-notes` | 创建便签 | 是 | `task.manage` | — |
| GET | `/api/v1/sticky-notes/{public_id}` | 便签详情 | 是 | `task.manage` | — |
| PATCH, PUT | `/api/v1/sticky-notes/{public_id}` | 更新便签 | 是 | `task.manage` | — |
| DELETE | `/api/v1/sticky-notes/{public_id}` | 删除便签 | 是 | `task.manage` | — |
| POST | `/api/v1/sticky-notes/{public_id}/archive` | 归档便签 | 是 | `task.manage` | — |
| POST | `/api/v1/sticky-notes/{public_id}/unarchive` | 取消归档便签 | 是 | `task.manage` | — |
| POST | `/api/v1/sticky-notes/reorder` | 重新排序便签 | 是 | `task.manage` | — |
| POST | `/api/v1/sticky-notes/{public_id}/convert-to-task` | 转换为任务 | 是 | `task.manage` | — |
| POST | `/api/v1/sticky-notes/{public_id}/convert-to-page` | 转换为知识页面 | 是 | `task.manage` | — |

### 知识库

| 方法 | 端点 | 说明 | 认证 | 权限 | 备注 |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/knowledge/overview` | 知识库概览 | 是 | `knowledge.view` | — |
| GET | `/api/v1/knowledge/search` | 搜索知识 | 是 | `knowledge.view` | — |
| GET | `/api/v1/knowledge/recent` | 最近页面 | 是 | `knowledge.view` | — |
| GET | `/api/v1/knowledge/popular` | 热门页面 | 是 | `knowledge.view` | — |
| GET | `/api/v1/knowledge/review-queue` | 审核队列 | 是 | `knowledge.publish` | — |
| GET | `/api/v1/knowledge/outdated` | 过时页面 | 是 | `knowledge.view` | — |
| GET | `/api/v1/knowledge/favorites` | 收藏页面 | 是 | `knowledge.view` | — |
| GET | `/api/v1/knowledge/suggest` | 建议 | 是 | `knowledge.view` | — |
| GET | `/api/v1/knowledge/analytics` | 知识分析 | 是 | `knowledge.analytics_view` | — |
| GET | `/api/v1/knowledge/templates` | 页面模板 | 是 | `knowledge.view` | — |
| POST | `/api/v1/knowledge/templates` | 创建模板 | 是 | `knowledge.template_manage` | — |
| GET | `/api/v1/knowledge/entities/{entity_type}/{entity_public_id}/pages` | 实体页面 | 是 | `knowledge.view` | — |
| GET | `/api/v1/knowledge/client-page/{public_id}` | 客户公开页面 | 是 | — | 允许外部用户访问 |
| GET | `/api/v1/knowledge/project/{project_public_id}/client-pages` | 项目客户页面 | 是 | — | 允许外部用户访问 |

### 知识 — 空间

| 方法 | 端点 | 说明 | 认证 | 权限 | 备注 |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/knowledge/spaces` | 空间 | 是 | `knowledge.view` | — |
| GET | `/api/v1/knowledge/spaces-tree` | 空间树 | 是 | `knowledge.view` | — |
| POST | `/api/v1/knowledge/spaces` | 创建空间 | 是 | `knowledge.manage` | — |
| GET | `/api/v1/knowledge/spaces/{public_id}` | 空间详情 | 是 | `knowledge.view` | — |
| PATCH, PUT | `/api/v1/knowledge/spaces/{public_id}` | 更新空间 | 是 | `knowledge.manage` | — |
| DELETE | `/api/v1/knowledge/spaces/{public_id}` | 归档空间 | 是 | `knowledge.manage` | — |
| POST | `/api/v1/knowledge/spaces/{public_id}/archive` | 归档（备选） | 是 | `knowledge.manage` | — |
| POST | `/api/v1/knowledge/spaces/{public_id}/restore` | 恢复 | 是 | `knowledge.manage` | — |
| POST | `/api/v1/knowledge/spaces/{public_id}/delete` | 将空间移入回收站 | 是 | `knowledge.manage` | 软删除；在保留期结束前可恢复 |
| POST | `/api/v1/knowledge/spaces/{public_id}/restore-deleted` | 从回收站恢复 | 是 | `knowledge.manage` | — |
| POST | `/api/v1/knowledge/spaces/{public_id}/purge` | 彻底删除 | 是 | `knowledge.manage` | 无法撤销 |
| GET | `/api/v1/knowledge/trash` | 回收站中的空间 | 是 | `knowledge.view` | 返回 `retention_days` 与 `purge_at` |
| POST | `/api/v1/admin/knowledge/trash/purge` | 清空回收站 | 是 | `knowledge.admin` | 仅 root；立即删除所有已过期的空间 |
| GET | `/api/v1/knowledge/spaces/{public_id}/tree` | 页面树 | 是 | `knowledge.view` | — |
| GET | `/api/v1/knowledge/spaces/{public_id}/permissions` | 空间权限 | 是 | `knowledge.permission_manage` | — |
| POST | `/api/v1/knowledge/spaces/{public_id}/permissions` | 添加权限 | 是 | `knowledge.permission_manage` | — |
| DELETE | `/api/v1/knowledge/permissions/{permission_id}` | 删除权限 | 是 | `knowledge.permission_manage` | — |

### 知识 — 页面

| 方法 | 端点 | 说明 | 认证 | 权限 | 备注 |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/knowledge/pages` | 页面列表 | 是 | `knowledge.view` | — |
| POST | `/api/v1/knowledge/pages` | 创建页面 | 是 | `knowledge.create` | — |
| GET | `/api/v1/knowledge/pages/{public_id}` | 页面详情 | 是 | `knowledge.view` | — |
| PATCH, PUT | `/api/v1/knowledge/pages/{public_id}` | 更新页面 | 是 | `knowledge.edit` | — |
| DELETE | `/api/v1/knowledge/pages/{public_id}` | 删除页面 | 是 | `knowledge.delete` | — |
| POST | `/api/v1/knowledge/pages/{public_id}/publish` | 发布页面 | 是 | `knowledge.publish` | — |
| POST | `/api/v1/knowledge/pages/{public_id}/archive` | 归档页面 | 是 | `knowledge.delete` | — |
| POST | `/api/v1/knowledge/pages/{public_id}/restore` | 恢复页面 | 是 | `knowledge.edit` | — |
| POST | `/api/v1/knowledge/pages/{public_id}/move` | 移动页面 | 是 | `knowledge.edit` | — |
| POST | `/api/v1/knowledge/pages/{public_id}/copy` | 复制页面 | 是 | `knowledge.create` | — |
| POST | `/api/v1/knowledge/pages/{public_id}/duplicate` | 复制页面 | 是 | `knowledge.create` | — |
| POST | `/api/v1/knowledge/pages/{public_id}/request-review` | 请求审核 | 是 | `knowledge.edit` | — |
| POST | `/api/v1/knowledge/pages/{public_id}/approve` | 批准审核 | 是 | `knowledge.publish` | — |
| POST | `/api/v1/knowledge/pages/{public_id}/review` | 批准（备选） | 是 | `knowledge.publish` | — |
| POST | `/api/v1/knowledge/pages/{public_id}/reject` | 拒绝审核 | 是 | `knowledge.publish` | — |

### 知识 — 页面草稿、链接、标签、文件

| 方法 | 端点 | 说明 | 认证 | 权限 | 备注 |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/knowledge/pages/{public_id}/draft` | 草稿 | 是 | `knowledge.edit` | — |
| POST, PUT, PATCH | `/api/v1/knowledge/pages/{public_id}/draft` | 保存草稿 | 是 | `knowledge.edit` | — |
| DELETE | `/api/v1/knowledge/pages/{public_id}/draft` | 删除草稿 | 是 | `knowledge.edit` | — |
| GET | `/api/v1/knowledge/pages/{public_id}/links` | 页面链接 | 是 | `knowledge.view` | — |
| POST | `/api/v1/knowledge/pages/{public_id}/links` | 添加链接 | 是 | `knowledge.edit` | — |
| DELETE | `/api/v1/knowledge/pages/{public_id}/links/{link_public_id}` | 删除链接 | 是 | `knowledge.edit` | — |
| GET | `/api/v1/knowledge/pages/{public_id}/tags` | 页面标签 | 是 | `knowledge.view` | — |
| POST | `/api/v1/knowledge/pages/{public_id}/tags/{tag_public_id}` | 关联标签 | 是 | `knowledge.edit` | — |
| DELETE | `/api/v1/knowledge/pages/{public_id}/tags/{tag_public_id}` | 取消关联标签 | 是 | `knowledge.edit` | — |
| GET | `/api/v1/knowledge/pages/{public_id}/files` | 页面文件 | 是 | `knowledge.view` | — |
| POST | `/api/v1/knowledge/pages/{public_id}/files` | 上传文件 | 是 | `knowledge.edit` | `multipart/form-data` |
| DELETE | `/api/v1/knowledge/files/{file_public_id}` | 删除文件 | 是 | `knowledge.edit` | — |

### 知识 — 评论

| 方法 | 端点 | 说明 | 认证 | 权限 | 备注 |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/knowledge/pages/{public_id}/comments` | 页面评论 | 是 | `knowledge.view` | — |
| POST | `/api/v1/knowledge/pages/{public_id}/comments` | 添加评论 | 是 | `knowledge.comment` | — |
| DELETE | `/api/v1/knowledge/comments/{comment_public_id}` | 删除评论 | 是 | `knowledge.comment` | — |
| POST | `/api/v1/knowledge/comments/{comment_public_id}/resolve` | 解决评论 | 是 | `knowledge.comment` | — |
| POST | `/api/v1/knowledge/comments/{comment_public_id}/reopen` | 重新打开评论 | 是 | `knowledge.comment` | — |

### 知识 — 收藏与订阅

| 方法 | 端点 | 说明 | 认证 | 权限 | 备注 |
|-------|----------|------------|:---:|-------------|----------|
| POST | `/api/v1/knowledge/pages/{public_id}/favorite` | 添加收藏 | 是 | `knowledge.view` | — |
| DELETE | `/api/v1/knowledge/pages/{public_id}/favorite` | 删除从收藏 | 是 | `knowledge.view` | — |
| POST | `/api/v1/knowledge/pages/{public_id}/subscribe` | 订阅页面 | 是 | `knowledge.view` | — |
| DELETE | `/api/v1/knowledge/pages/{public_id}/subscribe` | 取消订阅页面 | 是 | `knowledge.view` | — |

### 知识 — 导出与导入

| 方法 | 端点 | 说明 | 认证 | 权限 | 备注 |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/knowledge/export` | 导出所有页面 | 是 | `knowledge.view` | — |
| GET | `/api/v1/knowledge/pages/{public_id}/export` | 导出页面 | 是 | `knowledge.view` | — |
| GET | `/api/v1/knowledge/spaces/{public_id}/export` | 导出空间 | 是 | `knowledge.view` | — |
| POST | `/api/v1/knowledge/pages/import` | 导入页面 | 是 | `knowledge.import` | — |

### 知识 — 页面版本与锁定

| 方法 | 端点 | 说明 | 认证 | 权限 | 备注 |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/knowledge/pages/{public_id}/versions` | 页面版本 | 是 | `knowledge.view` | — |
| GET | `/api/v1/knowledge/pages/{public_id}/versions/{version_public_id}` | 版本详情 | 是 | `knowledge.view` | — |
| POST | `/api/v1/knowledge/pages/{public_id}/versions/{version_public_id}/restore` | 恢复版本 | 是 | `knowledge.publish` | — |
| GET | `/api/v1/knowledge/pages/{public_id}/versions/{version_public_id}/diff` | 版本差异 | 是 | `knowledge.view` | — |
| POST | `/api/v1/knowledge/pages/{public_id}/lock` | 锁定页面 | 是 | `knowledge.publish` | — |
| POST | `/api/v1/knowledge/pages/{public_id}/unlock` | 解锁页面 | 是 | `knowledge.publish` | — |

### 知识 — AI

| 方法 | 端点 | 说明 | 认证 | 权限 | 备注 |
|-------|----------|------------|:---:|-------------|----------|
| POST | `/api/v1/knowledge/pages/{public_id}/ai/summary` | AI 页面摘要 | 是 | `knowledge.view` | — |
| POST | `/api/v1/knowledge/pages/{public_id}/ai/explain` | AI 说明 | 是 | `knowledge.view` | — |
| POST | `/api/v1/knowledge/pages/{public_id}/ai/similar` | 相似页面 | 是 | `knowledge.view` | — |
| POST | `/api/v1/knowledge/pages/{public_id}/ai/checklist` | AI 清单 | 是 | `knowledge.view` | — |
| POST | `/api/v1/knowledge/pages/{public_id}/ai/faq-from-comments` | 从评论生成 FAQ | 是 | `knowledge.view` | — |
| POST | `/api/v1/knowledge/ai/suggest-for-task/{task_public_id}` | 任务建议 | 是 | `knowledge.view` | — |
| POST | `/api/v1/knowledge/ai/admin/find-duplicates` | 搜索重复项 | 是 | `knowledge.admin` | — |
| GET | `/api/v1/knowledge/ai/admin/find-orphans` | 搜索孤立项 | 是 | `knowledge.admin` | — |
| POST | `/api/v1/knowledge/ai/admin/suggest-structure/{public_id}` | 结构建议 | 是 | `knowledge.admin` | — |

### 知识 — 管理

| 方法 | 端点 | 说明 | 认证 | 权限 | 备注 |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/admin/knowledge/settings` | 知识设置 | 是 | `knowledge.admin` | — |
| PATCH, PUT | `/api/v1/admin/knowledge/settings` | 更新设置 | 是 | `knowledge.admin` | — |
| POST | `/api/v1/admin/knowledge/reindex` | 重建索引 | 是 | `knowledge.admin` | — |
| POST | `/api/v1/admin/knowledge/rebuild-permissions` | 重新计算权限 | 是 | `knowledge.admin` | — |
| POST | `/api/v1/admin/knowledge/cleanup-drafts` | 清理草稿 | 是 | `knowledge.admin` | — |

### 收件项

| 方法 | 端点 | 说明 | 认证 | 权限 | 备注 |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/intake-items` | 收件项列表 | 是 | `intake.view` | — |
| POST | `/api/v1/intake-items` | 创建收件项 | 是 | `intake.create` | — |
| GET | `/api/v1/intake-items/{public_id}` | 收件项详情 | 是 | `intake.view` | — |
| PATCH, PUT | `/api/v1/intake-items/{public_id}` | 更新收件项 | 是 | `intake.manage` | — |
| DELETE | `/api/v1/intake-items/{public_id}` | 删除收件项 | 是 | `intake.delete` | — |
| POST | `/api/v1/intake-items/{public_id}/accept` | 接受收件项 | 是 | `intake.accept` | — |
| POST | `/api/v1/intake-items/{public_id}/reject` | 拒绝收件项 | 是 | `intake.manage` | — |
| POST | `/api/v1/intake-items/{public_id}/snooze` | 推迟收件项 | 是 | `intake.manage` | — |
| POST | `/api/v1/intake-items/{public_id}/duplicate` | 复制收件项 | 是 | `intake.manage` | — |
| POST | `/api/v1/intake-items/{public_id}/reopen` | 重新打开收件项 | 是 | `intake.manage` | — |
| GET | `/api/v1/intake-items/{public_id}/activities` | 收件活动 | 是 | `intake.view` | — |

### 运维 / 管理

| 方法 | 端点 | 说明 | 认证 | 权限 | 备注 |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/ops/system` 🔄 | 系统信息 | 是 | `logs.view` | — |
| GET | `/api/v1/ops/metrics` 🔄 | 指标 | 是 | `logs.view` | — |
| GET | `/api/v1/ops/agent-observability` | MCP 可观测性仪表盘 | 是 | `logs.view` / `settings.manage` | 时间窗口 `hours`（1–168）：MCP 调用/错误/延迟、按请求分组的运行、异步任务、按代码/来源的锁冲突、按提供商/动作的 AI Token 费用；root 可见全部，非 root 仅见当前工作空间/自身请求 |
| GET | `/api/v1/ops/agent-observability/export` | 遥测附件导出 | 是 | `logs.view` / `settings.manage` | 查询 `format=json\|csv\|prometheus\|otlp\|otlp_traces`、`section=all\|mcp_ledger\|ai_usage\|runs\|conflicts`（CSV 需指定行分区）、`hours`、`limit`（≤1000）；仅安全元数据，CSV 公式单元格会中和 |
| POST | `/api/v1/ops/jobs/run` 🔄 | 启动后台任务 | 是 | `logs.view` | — |
| GET | `/api/v1/admin/widgets/summary` 🔄 | 摘要小组件 | 是 | `logs.view` | — |
| GET | `/api/v1/admin/widgets/system` 🔄 | 系统小组件 | 是 | `logs.view` | — |
| GET | `/api/v1/admin/cache` | 缓存统计 | 是 | `settings.manage` | — |
| POST | `/api/v1/admin/cache/clear` | 清除缓存 | 是 | `settings.manage` | — |
| GET | `/api/v1/admin/languages` | 管理面板语言列表 | 是 | `settings.manage` | 列出所有已安装的语言及其状态 |
| POST | `/api/v1/admin/languages/toggle` | 切换语言启用状态 | 是 | `settings.manage` | 启用或禁用区域设置 |
| POST | `/api/v1/admin/languages/default` | 设置默认语言 | 是 | `settings.manage` | 更改 CRM 默认区域设置 |
| POST | `/api/v1/admin/languages/install` | 安装语言包 | 是 | `language_pack.install` | 从 ZIP 上传或市场 URL 安装 |
| GET | `/api/v1/admin/languages/{code}/export` | 导出语言包 | 是 | `settings.manage` | 下载本地化包 ZIP |
| DELETE | `/api/v1/admin/languages/{code}` | 删除语言包 | 是 | `settings.manage` | 删除自定义语言包 |

### 文档与事件

| 方法 | 端点 | 说明 | 认证 | 权限 | 备注 |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/docs/openapi` | OpenAPI 规范 | 是 | `logs.view` | — |
| GET | `/api/v1/docs/schema` | JSON Schema | 是 | `logs.view` | — |
| GET | `/api/v1/events/stream` | SSE 流 | 是 | — | 实时更新 |
| POST | `/api/v1/visual-editor/upload-image` | 上传图片 | 是 | — | `multipart/form-data`，用于可视化编辑器 |

### 安全（会话、邀请、2FA、模拟）

| 方法 | 端点 | 说明 | 认证 | 权限 | 备注 |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/security/sessions` 🔄 | 会话列表 | 是 | — | — |
| DELETE | `/api/v1/security/sessions/{public_id}` 🔄 | 撤销会话 | 是 | — | — |
| POST | `/api/v1/security/sessions/revoke-others` 🔄 | 撤销其他会话 | 是 | — | — |
| POST | `/api/v1/security/sessions/revoke-all` | 撤销所有会话，包括当前会话 | 是 | — | 请求后需要重新登录 |
| POST | `/api/v1/security/sessions/revoke-device` 🔄 | 撤销设备会话 | 是 | — | — |
| GET | `/api/v1/security/invitations` 🔄 | 邀请列表 | 是 | `user.manage` | — |
| POST | `/api/v1/security/invitations` 🔄 | 创建邀请 | 是 | `user.manage` | — |
| POST | `/api/v1/security/invitations/accept` | 接受邀请 | 否 | — | 公开 |
| GET | `/api/v1/security/invitations/{public_id}` 🔄 | 邀请详情 | 是 | `user.manage` | — |
| POST | `/api/v1/security/password-reset` 🔄 | 请求重置密码 | 否 | — | 公开 |
| POST | `/api/v1/security/password-reset/confirm` 🔄 | 确认重置 | 否 | — | 公开 |
| GET | `/api/v1/security/2fa/status` | 2FA 状态 | 是 | — | — |
| POST | `/api/v1/security/2fa/enable` | 启用 2FA | 是 | — | — |
| POST | `/api/v1/security/2fa/disable` | 禁用 2FA | 是 | — | — |
| POST | `/api/v1/security/2fa/verify` | 检查2FA 验证码 | 否 | — | 内部 challenge 端点（公开，无会话） |
| POST | `/api/v1/security/impersonation/start` | 开始模拟 | 是 | `user.manage` | — |
| GET | `/api/v1/security/impersonation/status` | 模拟状态 | 是 | — | — |
| POST | `/api/v1/security/impersonation/stop` | 停止模拟 | 是 | — | — |

### 个人资料

| 方法 | 端点 | 说明 | 认证 | 权限 | 备注 |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/profile/me` 🔄 | 我的资料 | 是 | — | — |
| PATCH, PUT | `/api/v1/profile/me` 🔄 | 更新个人资料 | 是 | — | — |
| GET | `/api/v1/profile/preferences` 🔄 | 我的偏好 | 是 | — | — |
| PATCH, PUT | `/api/v1/profile/preferences` 🔄 | 更新偏好 | 是 | — | — |
| POST | `/api/v1/profile/change-password` 🔄 | 更改密码 | 是 | — | — |
| POST | `/api/v1/profile/avatar` | 上传本人头像（multipart，光栅图像，≤2 MB） | 是 | — | multipart 字段 `file`；仅 PNG/JPEG/GIF/WebP |
| DELETE | `/api/v1/profile/avatar` | 删除本人头像 | 是 | — | — |

### AI — 提供商与模型

| 方法 | 端点 | 说明 | 认证 | 权限 | 备注 |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/ai/providers` | AI 提供商列表 | 是 | `ai.admin` | — |
| POST | `/api/v1/ai/providers` | 创建提供商 | 是 | `ai.admin` | — |
| GET | `/api/v1/ai/providers/{public_id}` | 提供商详情 | 是 | `ai.admin` | — |
| PATCH, PUT | `/api/v1/ai/providers/{public_id}` | 更新提供商 | 是 | `ai.admin` | — |
| DELETE | `/api/v1/ai/providers/{public_id}` | 删除提供商 | 是 | `ai.admin` | — |
| POST | `/api/v1/ai/providers/{public_id}/test` | 测试提供商 | 是 | `ai.admin` | — |
| PUT | `/api/v1/ai/providers/{public_id}/secret` | 设置密钥 | 是 | `ai.admin` | — |
| DELETE | `/api/v1/ai/providers/{public_id}/secret` | 删除密钥 | 是 | `ai.admin` | — |
| GET | `/api/v1/ai/models` | 模型列表 | 是 | `ai.admin` | — |
| POST | `/api/v1/ai/models/sync` | 同步模型 | 是 | `ai.admin` | — |
| GET | `/api/v1/ai/retention-policies` | AI 保留策略 | 是 | `ai.admin` | — |
| PATCH, PUT | `/api/v1/ai/retention-policies/{policy_code}` | 更新策略 | 是 | `ai.admin` | — |

### AI — 设置与偏好

| 方法 | 端点 | 说明 | 认证 | 权限 | 备注 |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/ai/settings` | AI 设置 | 是 | `ai.admin` | — |
| PATCH, PUT | `/api/v1/ai/settings` | 更新AI 设置 | 是 | `ai.admin` | — |
| GET | `/api/v1/ai/preferences` | AI 偏好 | 是 | `ai.use` | — |
| PATCH, PUT | `/api/v1/ai/preferences` | 更新偏好 | 是 | `ai.use` | — |
| GET | `/api/v1/ai/action-types` | AI 操作类型 | 是 | `ai.use` | — |
| GET | `/api/v1/ai/availability` | AI 可用性 | 是 | — | — |

### AI — 操作与建议

| 方法 | 端点 | 说明 | 认证 | 权限 | 备注 |
|-------|----------|------------|:---:|-------------|----------|
| POST | `/api/v1/ai/actions/{action_type}` | 执行 AI 操作 | 是 | `ai.use` | 动态类型 |
| POST | `/api/v1/ai/tasks/{task_public_id}/summary` | AI 任务摘要 | 是 | `ai.use` | — |
| POST | `/api/v1/ai/tasks/{task_public_id}/decompose` | AI 任务拆解 | 是 | `ai.use` | — |
| POST | `/api/v1/ai/tasks/{task_public_id}/checklist` | AI 任务清单 | 是 | `ai.use` | — |
| POST | `/api/v1/ai/tasks/{task_public_id}/quality` | AI 质量评估 | 是 | `ai.use` | — |
| POST | `/api/v1/ai/tasks/{task_public_id}/next-action` | AI 下一步行动 | 是 | `ai.use` | — |
| POST | `/api/v1/ai/tasks/{task_public_id}/comment-draft` | AI 评论草稿 | 是 | `ai.use` | — |
| POST | `/api/v1/ai/tasks/priority` | AI 优先级排序 | 是 | `ai.use` | — |
| POST | `/api/v1/ai/projects/{project_public_id}/summary` | AI 项目摘要 | 是 | `ai.use` | — |
| POST | `/api/v1/ai/projects/{project_public_id}/risks` | AI 项目风险 | 是 | `ai.use` | — |
| POST | `/api/v1/ai/projects/{project_public_id}/client-report` | AI 客户报告 | 是 | `ai.use` | — |
| POST | `/api/v1/ai/clients/{client_public_id}/summary` | AI 客户摘要 | 是 | `ai.use` | — |
| POST | `/api/v1/ai/clients/{client_public_id}/meeting-prep` | AI 会议准备 | 是 | `ai.use` | — |
| POST | `/api/v1/ai/clients/{client_public_id}/data-quality` | AI 客户数据质量 | 是 | `ai.use` | — |
| POST | `/api/v1/ai/clients/{client_public_id}/client-safe-report` | AI 安全报告 | 是 | `ai.use` | — |
| POST | `/api/v1/ai/calendar/events/{event_public_id}/agenda` | AI 会议议程 | 是 | `ai.use` | — |
| POST | `/api/v1/ai/dashboard/digest` | AI 仪表盘摘要 | 是 | `ai.use` | — |
| POST | `/api/v1/ai/analytics/kpi-explanation` | AI KPI 说明 | 是 | `ai.use` | — |
| POST | `/api/v1/ai/analytics/risks-explanation` | AI 风险说明 | 是 | `ai.use` | — |
| POST | `/api/v1/ai/analytics/team-workload-summary` | AI 负载摘要 | 是 | `ai.use` | — |
| POST | `/api/v1/ai/admin/log-review` | AI 日志审查 | 是 | `ai.admin` | — |
| POST | `/api/v1/ai/admin/webhook-health` | AI Webhook 健康 | 是 | `ai.admin` | — |
| POST | `/api/v1/ai/admin/workflow-audit` | AI 工作流审计 | 是 | `ai.admin` | — |
| POST | `/api/v1/ai/my-day/plan` | AI 每日计划 | 是 | `ai.use` | — |
| POST | `/api/v1/ai/my-week/plan` | AI 每周计划 | 是 | `ai.use` | — |
| POST | `/api/v1/ai/search/semantic` | 语义搜索 | 是 | `ai.use` | — |

### AI — 建议管理

| 方法 | 端点 | 说明 | 认证 | 权限 | 备注 |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/ai/suggestions` | 建议列表 | 是 | `ai.use` | — |
| GET | `/api/v1/ai/suggestions/{public_id}` | 建议详情 | 是 | `ai.use` | — |
| POST | `/api/v1/ai/suggestions/{public_id}/dismiss` | 拒绝建议 | 是 | `ai.use` | — |
| POST | `/api/v1/ai/suggestions/{public_id}/apply-preview` | 预览应用 | 是 | `ai.use` | — |
| POST | `/api/v1/ai/suggestions/{public_id}/confirm` | 应用建议 | 是 | `ai.use` | — |

### AI — 意图、提示词、架构、用量、任务

| 方法 | 端点 | 说明 | 认证 | 权限 | 备注 |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/ai/intent-settings` | 意图设置 | 是 | `ai.admin` | — |
| PATCH, PUT | `/api/v1/ai/intent-settings/{intent_code}` | 更新意图 | 是 | `ai.admin` | — |
| GET | `/api/v1/ai/prompt-templates` | 提示词模板 | 是 | `ai.admin` | — |
| POST | `/api/v1/ai/prompt-templates` | 创建模板 | 是 | `ai.admin` | — |
| PATCH, PUT | `/api/v1/ai/prompt-templates/{public_id}` | 更新模板 | 是 | `ai.admin` | — |
| GET | `/api/v1/ai/json-schemas` | JSON 架构 | 是 | `ai.admin` | — |
| POST | `/api/v1/ai/json-schemas` | 创建架构 | 是 | `ai.admin` | — |
| PATCH, PUT | `/api/v1/ai/json-schemas/{public_id}` | 更新架构 | 是 | `ai.admin` | — |
| GET | `/api/v1/ai/usage` | AI 使用 | 是 | `ai.view_cron_results` | — |
| GET | `/api/v1/ai/audit` | AI 审计 | 是 | `ai.view_cron_results` | — |
| GET | `/api/v1/ai/jobs` | AI 任务 | 是 | `ai.view_cron_results` | — |
| GET | `/api/v1/ai/jobs/{public_id}` | AI 任务详情 | 是 | `ai.view_cron_results` | — |
| POST | `/api/v1/ai/jobs/{public_id}/retry` | 重试AI 任务 | 是 | `ai.manage_cron_jobs` | — |
| POST | `/api/v1/ai/jobs/{job_code}/dry-run` | 试运行 AI 任务 | 是 | `ai.manage_cron_jobs` | — |
| POST | `/api/v1/ai/jobs/{job_code}/run-once` | 单次运行 | 是 | `ai.manage_cron_jobs` | — |

### 模块

`GET /api/v1/modules` 和 `GET /api/v1/modules/{name}` 返回的模块对象包含作者元数据字段 `author`（作者显示名）和 `author_url`（作者链接，如 GitHub 主页），以及 `name`、`version`、`vendor`、`title`、`description`、`category`、`is_active`、`status`、`installed_at`、`activated_at`。

| 方法 | 端点 | 说明 | 认证 | 权限 | 备注 |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/modules` | 模块列表 | 是 | `settings.manage` | — |
| GET | `/api/v1/modules/{name}` | 模块信息 | 是 | `settings.manage` | — |
| POST | `/api/v1/modules/{name}/install` | 设置模块 | 是 | `module.install` | — |
| POST | `/api/v1/modules/{name}/activate` | 激活模块 | 是 | `settings.manage` | — |
| POST | `/api/v1/modules/{name}/deactivate` | 停用模块 | 是 | `settings.manage` | — |
| POST | `/api/v1/modules/{name}/uninstall` | 删除模块 | 是 | `settings.manage` | — |
| POST | `/api/v1/modules/{name}/purge` | 彻底删除模块（含文件） | 是 | `settings.manage` | — |
| POST | `/api/v1/modules/bulk` | 批量操作模块 | 是 | `settings.manage` | Body: `action` + `modules[]` |
| GET | `/api/v1/modules/{name}/config` | 模块配置 | 是 | `settings.manage` | — |
| PUT | `/api/v1/modules/{name}/config` | 更新配置 | 是 | `settings.manage` | — |
| GET | `/api/v1/modules/{name}/health` | 模块健康检查 | 是 | `settings.manage` | — |
| GET | `/api/v1/modules/{name}/migrations` | 模块迁移 | 是 | `settings.manage` | — |
| GET | `/api/v1/modules/{name}/errors` | 模块错误 | 是 | `settings.manage` | — |
| DELETE | `/api/v1/modules/{name}/errors` | 清除错误 | 是 | `settings.manage` | — |
| POST | `/api/v1/modules/install-from-url` | 设置从 URL | 是 | `module.install` | — |
| POST | `/api/v1/modules/install-from-file` | 设置从文件 | 是 | `module.install` | — |

### 模块市场

模块更新与 CRM 核心更新相互独立。管理界面按顺序更新模块，每个模块使用一个 HTTP 请求。批量 `POST /api/v1/marketplace/update`（`full_codes` 或 `all`）和 `POST /api/v1/modules/bulk`（`action=update`）每次最多处理一个模块，并返回 `remaining` 和 `complete`；后续请求只需提交 `remaining`。连接中断后应先核实结果，再决定是否重试。`GET /api/v1/modules/{name}` 除文件版本 `version` 外，还返回 `registry_version` 和 `update_in_progress`。只有两个版本均为目标版本且没有更新锁时，才能确认更新完成。`GET /api/v1/marketplace/updates?refresh=1` 可绕过模块市场缓存。安装、更新、卸载、启用、停用和配置修改共用每模块互斥锁；并发冲突返回 HTTP 409（`MODULE_OPERATION_BUSY`），且不会自动重试。语言包使用同一锁保护目标语言文件、Marketplace 代理模块和语言状态；更新验证 SHA-256，只处理目标语言文件，并逐个原子替换文件。

官方模块市场（`https://marketplace.tropatt.com`）的只读代理。地址来自服务器配置（`TROPATT_MARKETPLACE_URL`），绝不来自请求参数。目录响应包含 `status`（是否启用、是否配置、是否可达）以及规范化的 `items` 和分页 `meta`。

| 方法 | 端点 | 说明 | 认证 | 权限 | 备注 |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/marketplace/catalog` | 市场目录 | 是 | `settings.manage` | 过滤器：`q`、`category`、`page`、`limit` |
| GET | `/api/v1/marketplace/categories` | 市场分类 | 是 | `settings.manage` | — |
| GET | `/api/v1/marketplace/modules/{full_code}` | 市场模块详情 | 是 | `settings.manage` | 包含已发布版本 |
| GET | `/api/v1/marketplace/updates` | 已安装且有新版本的 Marketplace 模块 | 是 | `settings.manage` | 包含语言包；`?refresh=1` 绕过缓存 |
| POST | `/api/v1/marketplace/install` | 从市场安装模块 | 是 | `module.install` | 仅 root。Body：`full_code`、`activate` |
| POST | `/api/v1/marketplace/update` | 更新一个已安装 Marketplace 模块 | 是 | `module.install` | 仅 root。Body：`full_code`；批次最多更新一个模块并返回 `remaining`、`complete` |

安装接口会明确返回安装状态：`ALREADY_INSTALLED`（409）表示模块已注册，`MODULE_DISCOVERED_LOCALLY`（409）表示模块文件已在 CRM 中但未注册（请安装本地副本：`POST /api/v1/modules/{code}/install`，远程安装器不会覆盖已存在的目录），`MARKETPLACE_PACKAGE_MISMATCH`（502）表示市场包声明的模块代码与目录不一致，`INVALID_PARAM`（400）表示 `full_code` 不是 `<vendor>.<module>` 形式的代码。

### 想法

| 方法 | 端点 | 说明 | 认证 | 权限 | 备注 |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/ideas` | 想法列表 | 是 | `idea.view` | 过滤器：`status`、`q` |
| POST | `/api/v1/ideas` | 创建想法 | 是 | `idea.manage` | — |
| GET | `/api/v1/ideas/{public_id}` | 想法详情 | 是 | `idea.view` | — |
| PATCH | `/api/v1/ideas/{public_id}` | 更新想法 | 是 | `idea.manage` | — |
| DELETE | `/api/v1/ideas/{public_id}` | 删除想法 | 是 | `idea.manage` | — |
| POST | `/api/v1/ideas/{public_id}/vote` | 投票 | 是 | `idea.manage` | — |
| PATCH | `/api/v1/ideas/{public_id}/status` | 更改状态 | 是 | `idea.manage` | — |
| POST | `/api/v1/ideas/{public_id}/reset-analysis` | 重置 AI 分析 | 是 | `idea.manage` | — |
| GET, DELETE | `/api/v1/ideas/{public_id}/debug-log` | 调试日志 | 是 | `ai.admin` | — |
| GET | `/api/v1/ideas/{public_id}/questions` | 访谈问题 | 是 | `idea.view` | — |
| GET, POST, DELETE | `/api/v1/ideas/{public_id}/additional-questions` | 补充问题 | 是 | `idea.manage` | — |
| GET, POST, DELETE | `/api/v1/ideas/{public_id}/gap-questions` | 差距问题 | 是 | `idea.manage` | — |
| GET, POST, DELETE | `/api/v1/ideas/{public_id}/understanding-card` | 理解卡片 | 是 | `idea.manage` | — |
| GET, POST, DELETE | `/api/v1/ideas/{public_id}/refined-card` | 精炼卡片 | 是 | `idea.manage` | — |
| GET, POST, DELETE | `/api/v1/ideas/{public_id}/potential` | 潜力评估 | 是 | `idea.manage` | — |
| GET, POST, DELETE | `/api/v1/ideas/{public_id}/risk-report` | 风险报告 | 是 | `idea.manage` | — |
| GET, POST, DELETE | `/api/v1/ideas/{public_id}/pitfalls` | 风险点分析 | 是 | `idea.manage` | — |
| GET, POST, DELETE | `/api/v1/ideas/{public_id}/implementation-plan` | 实施计划 | 是 | `idea.manage` | — |
| GET, POST, DELETE | `/api/v1/ideas/{public_id}/final-recommendation` | 最终建议 | 是 | `idea.manage` | — |
| GET, POST, DELETE | `/api/v1/ideas/{public_id}/suggested-tasks` | 建议任务 | 是 | `idea.manage` | — |
| POST | `/api/v1/ideas/{public_id}/create-project-tasks` | 创建由想法生成任务 | 是 | `idea.manage` | — |
| GET | `/api/v1/ideas/{public_id}/ai-iterations` | AI 迭代 | 是 | `idea.view` | — |
| POST, DELETE | `/api/v1/ideas/{public_id}/interview` | AI 访谈 | 是 | `idea.manage` | — |
| POST | `/api/v1/ideas/{public_id}/interview-answers` | 保存答案 | 是 | `idea.manage` | — |
| POST | `/api/v1/ideas/{public_id}/comments` | 添加评论 | 是 | `idea.manage` | — |
| GET | `/api/v1/ideas/{public_id}/comments` | 想法评论 | 是 | `idea.view` | — |

### 聊天

| 方法 | 端点 | 说明 | 认证 | 权限 | 备注 |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/chats` | 聊天列表 | 是 | `chat.use` | — |
| POST | `/api/v1/chats` | 创建聊天 | 是 | `chat.use` | — |
| GET | `/api/v1/chats/unread-count` | 未读消息 | 是 | `chat.use` | — |
| GET | `/api/v1/chats/{public_id}` | 聊天详情 | 是 | `chat.use` | — |
| PATCH | `/api/v1/chats/{public_id}/settings` | 聊天设置 | 是 | `chat.use` | — |
| GET | `/api/v1/chats/{public_id}/participants` | 聊天参与者 | 是 | `chat.use` | — |
| GET | `/api/v1/chats/{public_id}/messages` | 聊天消息 | 是 | `chat.use` | 基于游标 |
| POST | `/api/v1/chats/{public_id}/messages` | 发送消息 | 是 | `chat.use` | — |
| PATCH | `/api/v1/chats/{public_id}/messages/{message_public_id}` | 编辑消息 | 是 | `chat.use` | — |
| DELETE | `/api/v1/chats/{public_id}/messages/{message_public_id}` | 删除消息 | 是 | `chat.use` | 软删除 |
| POST | `/api/v1/chats/{public_id}/attachments` | 上传附件 | 是 | `chat.use` | `multipart/form-data` |
| GET | `/api/v1/chats/{public_id}/attachments/{file_public_id}/download` | 下载附件 | 是 | `chat.use` | 二进制 |
| POST | `/api/v1/chats/{public_id}/read` | 标记为已读 | 是 | `chat.use` | — |
| POST | `/api/v1/chats/{public_id}/archive` | 归档聊天 | 是 | `chat.use` | — |
| POST | `/api/v1/chats/{public_id}/restore` | 恢复聊天 | 是 | `chat.use` | — |

### 模块：ActiveCollab 迁移（如已安装）

| 方法 | 端点 | 说明 | 认证 | 权限 | 备注 |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/_module/crm.activecollab-migration/connections` | 连接列表 | 是 | `module.activecollab-migration.view` | — |
| POST | `/_module/crm.activecollab-migration/connections` | 创建连接 | 是 | `module.activecollab-migration.manage`, `module.activecollab-migration.secret_manage` | — |
| GET | `/_module/crm.activecollab-migration/connections/{public_id}` | 连接详情 | 是 | `module.activecollab-migration.view` | — |
| PATCH | `/_module/crm.activecollab-migration/connections/{public_id}` | 更新连接 | 是 | `module.activecollab-migration.manage`, `module.activecollab-migration.secret_manage` | — |
| DELETE | `/_module/crm.activecollab-migration/connections/{public_id}` | 删除连接 | 是 | `module.activecollab-migration.delete` | — |
| POST | `/_module/crm.activecollab-migration/connections/{public_id}/test` | 测试连接 | 是 | `module.activecollab-migration.manage` | — |
| GET | `/_module/crm.activecollab-migration/connections/{public_id}/workspaces` | 工作区列表 | 是 | `module.activecollab-migration.view` | — |
| POST | `/_module/crm.activecollab-migration/connections/{public_id}/discover` | 发现数据 | 是 | `module.activecollab-migration.run` | — |
| GET | `/_module/crm.activecollab-migration/connections/{public_id}/user-mappings` | 用户映射 | 是 | `module.activecollab-migration.view` | — |
| PATCH | `/_module/crm.activecollab-migration/connections/{public_id}/user-mappings/{mapping_id}` | 更新用户映射 | 是 | `module.activecollab-migration.manage` | — |
| GET | `/_module/crm.activecollab-migration/jobs` | 迁移任务列表 | 是 | `module.activecollab-migration.view` | — |
| POST | `/_module/crm.activecollab-migration/jobs` | 创建迁移任务 | 是 | `module.activecollab-migration.run`, `project.manage`, `task.manage`, `import.manage` | — |
| GET | `/_module/crm.activecollab-migration/jobs/{public_id}` | 迁移任务详情 | 是 | `module.activecollab-migration.view` | — |
| POST | `/_module/crm.activecollab-migration/jobs/{public_id}/run` | 启动任务 | 是 | `module.activecollab-migration.run` | — |
| POST | `/_module/crm.activecollab-migration/jobs/{public_id}/pause` | 暂停任务 | 是 | `module.activecollab-migration.run` | — |
| POST | `/_module/crm.activecollab-migration/jobs/{public_id}/resume` | 恢复任务 | 是 | `module.activecollab-migration.run` | — |
| POST | `/_module/crm.activecollab-migration/jobs/{public_id}/cancel` | 取消任务 | 是 | `module.activecollab-migration.run` | — |
| POST | `/_module/crm.activecollab-migration/jobs/{public_id}/retry-failed` | 重试失败项 | 是 | `module.activecollab-migration.run` | — |
| POST | `/_module/crm.activecollab-migration/jobs/{public_id}/rollback` | 回滚任务 | 是 | `module.activecollab-migration.delete` | — |
| GET | `/_module/crm.activecollab-migration/jobs/{public_id}/items` | 任务条目 | 是 | `module.activecollab-migration.view` | — |
| GET | `/_module/crm.activecollab-migration/jobs/{public_id}/logs` | 任务日志 | 是 | `module.activecollab-migration.view` | — |
| GET | `/_module/crm.activecollab-migration/jobs/{public_id}/report` | 任务报告 | 是 | `module.activecollab-migration.report_view` | — |

### 模块：Asana 迁移（如已安装）

| 方法 | 端点 | 说明 | 认证 | 权限 | 备注 |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/_module/crm.asana-migration/connections` | 连接列表 | 是 | `module.asana-migration.view` | — |
| POST | `/_module/crm.asana-migration/connections` | 创建连接 | 是 | `module.asana-migration.manage`, `module.asana-migration.secret_manage` | — |
| GET | `/_module/crm.asana-migration/connections/{public_id}` | 连接详情 | 是 | `module.asana-migration.view` | — |
| PATCH | `/_module/crm.asana-migration/connections/{public_id}` | 更新连接 | 是 | `module.asana-migration.manage`, `module.asana-migration.secret_manage` | — |
| DELETE | `/_module/crm.asana-migration/connections/{public_id}` | 删除连接 | 是 | `module.asana-migration.delete` | — |
| POST | `/_module/crm.asana-migration/connections/{public_id}/test` | 测试连接 | 是 | `module.asana-migration.manage` | — |
| GET | `/_module/crm.asana-migration/connections/{public_id}/workspaces` | 工作区列表 | 是 | `module.asana-migration.view` | — |
| POST | `/_module/crm.asana-migration/connections/{public_id}/discover` | 发现数据 | 是 | `module.asana-migration.run` | — |
| GET | `/_module/crm.asana-migration/connections/{public_id}/user-mappings` | 用户映射 | 是 | `module.asana-migration.view` | — |
| PATCH | `/_module/crm.asana-migration/connections/{public_id}/user-mappings/{mapping_id}` | 更新用户映射 | 是 | `module.asana-migration.manage` | — |
| GET | `/_module/crm.asana-migration/jobs` | 迁移任务列表 | 是 | `module.asana-migration.view` | — |
| POST | `/_module/crm.asana-migration/jobs` | 创建迁移任务 | 是 | `module.asana-migration.run`, `project.manage`, `task.manage`, `import.manage` | — |
| GET | `/_module/crm.asana-migration/jobs/{public_id}` | 迁移任务详情 | 是 | `module.asana-migration.view` | — |
| POST | `/_module/crm.asana-migration/jobs/{public_id}/run` | 启动任务 | 是 | `module.asana-migration.run` | — |
| POST | `/_module/crm.asana-migration/jobs/{public_id}/pause` | 暂停任务 | 是 | `module.asana-migration.run` | — |
| POST | `/_module/crm.asana-migration/jobs/{public_id}/resume` | 恢复任务 | 是 | `module.asana-migration.run` | — |
| POST | `/_module/crm.asana-migration/jobs/{public_id}/cancel` | 取消任务 | 是 | `module.asana-migration.run` | — |
| POST | `/_module/crm.asana-migration/jobs/{public_id}/retry-failed` | 重试失败项 | 是 | `module.asana-migration.run` | — |
| POST | `/_module/crm.asana-migration/jobs/{public_id}/rollback` | 回滚任务 | 是 | `module.asana-migration.delete` | — |
| GET | `/_module/crm.asana-migration/jobs/{public_id}/items` | 任务条目 | 是 | `module.asana-migration.view` | — |
| GET | `/_module/crm.asana-migration/jobs/{public_id}/logs` | 任务日志 | 是 | `module.asana-migration.view` | — |
| GET | `/_module/crm.asana-migration/jobs/{public_id}/report` | 任务报告 | 是 | `module.asana-migration.report_view` | — |

### 模块：Bitrix24 迁移（如已安装）

| 方法 | 端点 | 说明 | 认证 | 权限 | 备注 |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/_module/crm.bitrix24-migration/connections` | 连接列表 | 是 | `module.bitrix24-migration.view` | — |
| POST | `/_module/crm.bitrix24-migration/connections` | 创建连接 | 是 | `module.bitrix24-migration.manage`, `module.bitrix24-migration.secret_manage` | — |
| GET | `/_module/crm.bitrix24-migration/connections/{public_id}` | 连接详情 | 是 | `module.bitrix24-migration.view` | — |
| PATCH | `/_module/crm.bitrix24-migration/connections/{public_id}` | 更新连接 | 是 | `module.bitrix24-migration.manage`, `module.bitrix24-migration.secret_manage` | — |
| DELETE | `/_module/crm.bitrix24-migration/connections/{public_id}` | 删除连接 | 是 | `module.bitrix24-migration.delete` | — |
| POST | `/_module/crm.bitrix24-migration/connections/{public_id}/test` | 测试连接 | 是 | `module.bitrix24-migration.manage` | — |
| POST | `/_module/crm.bitrix24-migration/connections/{public_id}/discover` | 发现数据 | 是 | `module.bitrix24-migration.run` | — |
| GET | `/_module/crm.bitrix24-migration/connections/{public_id}/user-mappings` | 用户映射 | 是 | `module.bitrix24-migration.view` | — |
| PATCH | `/_module/crm.bitrix24-migration/connections/{public_id}/user-mappings/{mapping_id}` | 更新用户映射 | 是 | `module.bitrix24-migration.manage` | — |
| GET | `/_module/crm.bitrix24-migration/jobs` | 迁移任务列表 | 是 | `module.bitrix24-migration.view` | — |
| POST | `/_module/crm.bitrix24-migration/jobs` | 创建迁移任务 | 是 | `module.bitrix24-migration.run` | — |
| GET | `/_module/crm.bitrix24-migration/jobs/{public_id}` | 迁移任务详情 | 是 | `module.bitrix24-migration.view` | — |
| POST | `/_module/crm.bitrix24-migration/jobs/{public_id}/run` | 启动任务 | 是 | `module.bitrix24-migration.run` | — |
| POST | `/_module/crm.bitrix24-migration/jobs/{public_id}/pause` | 暂停任务 | 是 | `module.bitrix24-migration.run` | — |
| POST | `/_module/crm.bitrix24-migration/jobs/{public_id}/resume` | 恢复任务 | 是 | `module.bitrix24-migration.run` | — |
| POST | `/_module/crm.bitrix24-migration/jobs/{public_id}/cancel` | 取消任务 | 是 | `module.bitrix24-migration.run` | — |
| POST | `/_module/crm.bitrix24-migration/jobs/{public_id}/retry-failed` | 重试失败项 | 是 | `module.bitrix24-migration.run` | — |
| POST | `/_module/crm.bitrix24-migration/jobs/{public_id}/rollback` | 回滚任务 | 是 | `module.bitrix24-migration.delete` | — |
| GET | `/_module/crm.bitrix24-migration/jobs/{public_id}/items` | 任务条目 | 是 | `module.bitrix24-migration.view` | — |
| GET | `/_module/crm.bitrix24-migration/jobs/{public_id}/logs` | 任务日志 | 是 | `module.bitrix24-migration.view` | — |
| GET | `/_module/crm.bitrix24-migration/jobs/{public_id}/report` | 任务报告 | 是 | `module.bitrix24-migration.report_view` | — |

### 模块：ClickUp 迁移（如已安装）

| 方法 | 端点 | 说明 | 认证 | 权限 | 备注 |
|-------|----------|------------|:---:|-------------|----------|
| POST | `/_module/crm.clickup-migration/oauth/authorize-url` | OAuth 授权 URL | 是 | `module.clickup-migration.manage`, `module.clickup-migration.secret_manage` | — |
| POST | `/_module/crm.clickup-migration/oauth/exchange` | 交换OAuth 代码 | 是 | `module.clickup-migration.manage`, `module.clickup-migration.secret_manage` | — |
| GET | `/_module/crm.clickup-migration/connections` | 连接列表 | 是 | `module.clickup-migration.view` | — |
| POST | `/_module/crm.clickup-migration/connections` | 创建连接 | 是 | `module.clickup-migration.manage`, `module.clickup-migration.secret_manage` | — |
| GET | `/_module/crm.clickup-migration/connections/{public_id}` | 连接详情 | 是 | `module.clickup-migration.view` | — |
| PATCH | `/_module/crm.clickup-migration/connections/{public_id}` | 更新连接 | 是 | `module.clickup-migration.manage`, `module.clickup-migration.secret_manage` | — |
| DELETE | `/_module/crm.clickup-migration/connections/{public_id}` | 删除连接 | 是 | `module.clickup-migration.delete` | — |
| POST | `/_module/crm.clickup-migration/connections/{public_id}/test` | 测试连接 | 是 | `module.clickup-migration.manage` | — |
| GET | `/_module/crm.clickup-migration/connections/{public_id}/projects` | 发现数据 | 是 | `module.clickup-migration.view` | — |
| GET | `/_module/crm.clickup-migration/connections/{public_id}/user-mappings` | 用户映射 | 是 | `module.clickup-migration.view` | — |
| PATCH | `/_module/crm.clickup-migration/connections/{public_id}/user-mappings/{mapping_id}` | 更新用户映射 | 是 | `module.clickup-migration.manage` | — |
| GET | `/_module/crm.clickup-migration/jobs` | 迁移任务列表 | 是 | `module.clickup-migration.view` | — |
| POST | `/_module/crm.clickup-migration/jobs` | 创建迁移任务 | 是 | `module.clickup-migration.run`, `project.manage`, `task.manage`, `import.manage` | — |
| GET | `/_module/crm.clickup-migration/jobs/{public_id}` | 迁移任务详情 | 是 | `module.clickup-migration.view` | — |
| POST | `/_module/crm.clickup-migration/jobs/{public_id}/run` | 启动任务 | 是 | `module.clickup-migration.run` | — |
| POST | `/_module/crm.clickup-migration/jobs/{public_id}/pause` | 暂停任务 | 是 | `module.clickup-migration.run` | — |
| POST | `/_module/crm.clickup-migration/jobs/{public_id}/resume` | 恢复任务 | 是 | `module.clickup-migration.run` | — |
| POST | `/_module/crm.clickup-migration/jobs/{public_id}/cancel` | 取消任务 | 是 | `module.clickup-migration.run` | — |
| POST | `/_module/crm.clickup-migration/jobs/{public_id}/retry-failed` | 重试失败项 | 是 | `module.clickup-migration.run` | — |
| POST | `/_module/crm.clickup-migration/jobs/{public_id}/rollback` | 回滚任务 | 是 | `module.clickup-migration.delete` | — |
| GET | `/_module/crm.clickup-migration/jobs/{public_id}/items` | 任务条目 | 是 | `module.clickup-migration.view` | — |
| GET | `/_module/crm.clickup-migration/jobs/{public_id}/logs` | 任务日志 | 是 | `module.clickup-migration.view` | — |
| GET | `/_module/crm.clickup-migration/jobs/{public_id}/report` | 任务报告 | 是 | `module.clickup-migration.report_view` | — |

### 模块：Confluence 迁移（如已安装）

| 方法 | 端点 | 说明 | 认证 | 权限 | 备注 |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/_module/crm.confluence-migration/connections` | 连接列表 | 是 | — | — |
| POST | `/_module/crm.confluence-migration/connections` | 创建连接 | 是 | `module.confluence-migration.manage`, `module.confluence-migration.secret_manage` | — |
| GET | `/_module/crm.confluence-migration/connections/{public_id}` | 连接详情 | 是 | — | — |
| PATCH | `/_module/crm.confluence-migration/connections/{public_id}` | 更新连接 | 是 | `module.confluence-migration.manage`, `module.confluence-migration.secret_manage` | — |
| DELETE | `/_module/crm.confluence-migration/connections/{public_id}` | 删除连接 | 是 | `module.confluence-migration.delete` | — |
| POST | `/_module/crm.confluence-migration/connections/{public_id}/test` | 测试连接 | 是 | `module.confluence-migration.manage` | — |
| POST | `/_module/crm.confluence-migration/connections/{public_id}/discover` | 发现空间 | 是 | `module.confluence-migration.run` | — |
| GET | `/_module/crm.confluence-migration/jobs` | 迁移任务列表 | 是 | — | — |
| POST | `/_module/crm.confluence-migration/jobs` | 创建迁移任务 | 是 | `module.confluence-migration.run`, `knowledge.import`, `knowledge.create`, `knowledge.edit`, `knowledge.publish` | — |
| GET | `/_module/crm.confluence-migration/jobs/{public_id}` | 迁移任务详情 | 是 | — | — |
| POST | `/_module/crm.confluence-migration/jobs/{public_id}/start` | 启动任务 | 是 | `module.confluence-migration.run` | — |
| POST | `/_module/crm.confluence-migration/jobs/{public_id}/pause` | 暂停任务 | 是 | `module.confluence-migration.run` | — |
| POST | `/_module/crm.confluence-migration/jobs/{public_id}/resume` | 恢复任务 | 是 | `module.confluence-migration.run` | — |
| POST | `/_module/crm.confluence-migration/jobs/{public_id}/cancel` | 取消任务 | 是 | `module.confluence-migration.run` | — |
| POST | `/_module/crm.confluence-migration/jobs/{public_id}/retry-failed` | 重试失败项 | 是 | `module.confluence-migration.run` | — |
| GET | `/_module/crm.confluence-migration/jobs/{public_id}/items` | 任务条目 | 是 | — | — |
| GET | `/_module/crm.confluence-migration/jobs/{public_id}/logs` | 任务日志 | 是 | — | — |
| GET | `/_module/crm.confluence-migration/jobs/{public_id}/report` | 任务报告 | 是 | — | — |
| GET | `/_module/crm.confluence-migration/jobs/{public_id}/unresolved-links` | 未解析链接 | 是 | — | — |
| GET | `/_module/crm.confluence-migration/jobs/{public_id}/unsupported-macros` | 不支持的宏 | 是 | — | — |
| GET | `/_module/crm.confluence-migration/jobs/{public_id}/download-report` | 下载报告 | 是 | — | — |
| GET | `/_module/crm.confluence-migration/connections/{public_id}/user-mappings` | 用户映射 | 是 | — | — |
| PATCH | `/_module/crm.confluence-migration/connections/{public_id}/user-mappings/{mapping_id}` | 更新用户映射 | 是 | `module.confluence-migration.manage` | — |
| GET | `/_module/crm.confluence-migration/connections/{public_id}/group-mappings` | 分组映射 | 是 | — | — |
| PATCH | `/_module/crm.confluence-migration/connections/{public_id}/group-mappings/{mapping_id}` | 更新分组映射 | 是 | `module.confluence-migration.manage` | — |
| GET | `/_module/crm.confluence-migration/settings` | 模块设置 | 是 | — | — |
| PATCH | `/_module/crm.confluence-migration/settings` | 更新设置 | 是 | `module.confluence-migration.manage` | — |

### 模块：draw.io 图表（如已安装）

| 方法 | 端点 | 说明 | 认证 | 权限 | 备注 |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/_module/crm.drawio/diagrams` | 图表列表 | 是 | `module.drawio.view` | — |
| POST | `/_module/crm.drawio/diagrams` | 创建图表 | 是 | `module.drawio.manage` | — |
| GET | `/_module/crm.drawio/diagrams/{public_id}` | 图表详情 | 是 | `module.drawio.view` | — |
| PATCH | `/_module/crm.drawio/diagrams/{public_id}` | 更新图表 | 是 | `module.drawio.manage` | — |
| DELETE | `/_module/crm.drawio/diagrams/{public_id}` | 删除图表 | 是 | `module.drawio.manage` | — |

### 模块：电商网关（如已安装）

店铺到 CRM 的接入使用基于店铺密钥的 HMAC-SHA256 签名，而非用户 Bearer 令牌，因此接入端点在路由层为公开接口，由模块内部校验。

| 方法 | 端点 | 说明 | 认证 | 权限 | 备注 |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/_module/crm.ecommerce-gateway/v1/ping` | 协议握手 | 否 | — | 店铺签名校验 |
| POST | `/_module/crm.ecommerce-gateway/v1/orders` | 接收入库订单 | 否 | — | 店铺签名校验；幂等（201 新建 / 200 重复） |
| POST | `/_module/crm.ecommerce-gateway/v1/quick-orders` | 接收一键购买 | 否 | — | 店铺签名校验；幂等 |
| POST | `/_module/crm.ecommerce-gateway/v1/callbacks` | 接收回电请求 | 否 | — | 店铺签名校验；幂等 |
| POST | `/_module/crm.ecommerce-gateway/v1/feedback` | 接收反馈表单 | 否 | — | 店铺签名校验；幂等 |
| POST | `/_module/crm.ecommerce-gateway/v1/forms` | 接收自定义表单 / 线索 | 否 | — | 店铺签名校验；幂等 |
| POST | `/_module/crm.ecommerce-gateway/v1/stock` | 接收库存批次（连接器 `syncStock` 的 CRM 侧） | 否 | — | 店铺签名校验；最多 500 行；按 `{store_key}:stock:{sku}` 幂等 |
| GET | `/_module/crm.ecommerce-gateway/v1/stores` | 店铺列表 | 是 | `module.ecommerce-gateway.view` | — |
| POST | `/_module/crm.ecommerce-gateway/v1/stores` | 创建店铺 | 是 | `module.ecommerce-gateway.manage`, `module.ecommerce-gateway.secret_manage` | 密钥仅返回一次 |
| GET | `/_module/crm.ecommerce-gateway/v1/stores/{public_id}` | 店铺详情 | 是 | `module.ecommerce-gateway.view` | — |
| PATCH | `/_module/crm.ecommerce-gateway/v1/stores/{public_id}` | 更新店铺 | 是 | `module.ecommerce-gateway.manage` | — |
| DELETE | `/_module/crm.ecommerce-gateway/v1/stores/{public_id}` | 删除店铺 | 是 | `module.ecommerce-gateway.manage` | 软删除 |
| POST | `/_module/crm.ecommerce-gateway/v1/stores/{public_id}/rotate-secret` | 轮换店铺密钥 | 是 | `module.ecommerce-gateway.manage`, `module.ecommerce-gateway.secret_manage` | 1 小时宽限期 |
| GET | `/_module/crm.ecommerce-gateway/v1/stores/{public_id}/status-mappings` | 店铺状态映射 | 是 | `module.ecommerce-gateway.view` | — |
| PUT | `/_module/crm.ecommerce-gateway/v1/stores/{public_id}/status-mappings` | 保存状态映射 | 是 | `module.ecommerce-gateway.manage` | — |
| GET | `/_module/crm.ecommerce-gateway/v1/stores/{public_id}/sync-log` | 店铺同步日志与 Outbox | 是 | `module.ecommerce-gateway.view` | — |
| POST | `/_module/crm.ecommerce-gateway/v1/stores/{public_id}/sync-log/{log_id}/retry` | 重试失败同步包 | 是 | `module.ecommerce-gateway.manage` | — |
| POST | `/_module/crm.ecommerce-gateway/v1/stores/{public_id}/ping-test` | 测试店铺连通性 (Ping) | 是 | `module.ecommerce-gateway.manage` | — |

### 模块：GitHub（如已安装）

| 方法 | 端点 | 说明 | 认证 | 权限 | 备注 |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/_module/crm.github-integration/connections` | 连接列表 | 是 | `module.github-integration.view` | — |
| POST | `/_module/crm.github-integration/connections` | 创建连接 | 是 | `module.github-integration.manage`, `module.github-integration.secret_manage` | — |
| PATCH | `/_module/crm.github-integration/connections/{public_id}` | 更新连接 | 是 | `module.github-integration.manage` | — |
| DELETE | `/_module/crm.github-integration/connections/{public_id}` | 删除连接 | 是 | `module.github-integration.manage` | — |
| POST | `/_module/crm.github-integration/connections/{public_id}/test` | 测试连接 | 是 | `module.github-integration.manage` | — |
| POST | `/_module/crm.github-integration/connections/{public_id}/discover` | 发现仓库 | 是 | `module.github-integration.manage` | — |
| GET | `/_module/crm.github-integration/links` | 仓库关联列表 | 是 | `module.github-integration.view` | — |
| POST | `/_module/crm.github-integration/links` | 创建仓库关联 | 是 | `module.github-integration.manage`, `project.manage`, `task.manage` | — |
| DELETE | `/_module/crm.github-integration/links/{public_id}` | 删除仓库关联 | 是 | `module.github-integration.manage` | — |
| POST | `/_module/crm.github-integration/links/{public_id}/sync` | 立即同步 | 是 | `module.github-integration.run`, `project.manage`, `task.manage` | — |
| GET | `/_module/crm.github-integration/links/{public_id}/logs` | 关联日志 | 是 | `module.github-integration.view` | — |
| POST | `/_module/crm.github-integration/webhook/{public_id}` | 入站 Webhook | 否 | — | HMAC 验证 |

### 模块：GitLab（如已安装）

| 方法 | 端点 | 说明 | 认证 | 权限 | 备注 |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/_module/crm.gitlab-integration/connections` | 连接列表 | 是 | `module.gitlab-integration.view` | — |
| POST | `/_module/crm.gitlab-integration/connections` | 创建连接 | 是 | `module.gitlab-integration.manage`, `module.gitlab-integration.secret_manage` | — |
| PATCH | `/_module/crm.gitlab-integration/connections/{public_id}` | 更新连接 | 是 | `module.gitlab-integration.manage` | — |
| DELETE | `/_module/crm.gitlab-integration/connections/{public_id}` | 删除连接 | 是 | `module.gitlab-integration.manage` | — |
| POST | `/_module/crm.gitlab-integration/connections/{public_id}/test` | 测试连接 | 是 | `module.gitlab-integration.manage` | — |
| POST | `/_module/crm.gitlab-integration/connections/{public_id}/discover` | 发现项目 | 是 | `module.gitlab-integration.manage` | — |
| GET | `/_module/crm.gitlab-integration/links` | 项目关联列表 | 是 | `module.gitlab-integration.view` | — |
| POST | `/_module/crm.gitlab-integration/links` | 创建项目关联 | 是 | `module.gitlab-integration.manage`, `project.manage`, `task.manage` | — |
| DELETE | `/_module/crm.gitlab-integration/links/{public_id}` | 删除项目关联 | 是 | `module.gitlab-integration.manage` | — |
| POST | `/_module/crm.gitlab-integration/links/{public_id}/sync` | 立即同步 | 是 | `module.gitlab-integration.run`, `project.manage`, `task.manage` | — |
| GET | `/_module/crm.gitlab-integration/links/{public_id}/logs` | 关联日志 | 是 | `module.gitlab-integration.view` | — |
| POST | `/_module/crm.gitlab-integration/webhook/{public_id}` | 入站 Webhook | 否 | — | 令牌验证 |

### 模块：Google Calendar（如已安装）

| 方法 | 端点 | 说明 | 认证 | 权限 | 备注 |
|-------|----------|------------|:---:|-------------|----------|
| POST | `/_module/crm.google-calendar/oauth/start` | OAuth 启动 | 是 | `module.google-calendar.manage` | — |
| GET | `/_module/crm.google-calendar/oauth/callback` | OAuth 回调 | 是 | `module.google-calendar.manage` | — |
| GET | `/_module/crm.google-calendar/connections` | 连接列表 | 是 | `module.google-calendar.view` | — |
| PUT | `/_module/crm.google-calendar/credentials` | 保存凭据 | 是 | `module.google-calendar.manage` | — |
| DELETE | `/_module/crm.google-calendar/credentials` | 删除凭据 | 是 | `module.google-calendar.manage` | — |
| DELETE | `/_module/crm.google-calendar/connections/{public_id}` | 禁用 | 是 | `module.google-calendar.manage` | — |
| POST | `/_module/crm.google-calendar/connections/{public_id}/test` | 测试连接 | 是 | `module.google-calendar.manage` | — |
| POST | `/_module/crm.google-calendar/connections/{public_id}/sync` | 同步 | 是 | `module.google-calendar.sync` | — |
| PATCH | `/_module/crm.google-calendar/calendars/{public_id}` | 更新日历 | 是 | `module.google-calendar.manage` | — |
| POST | `/_module/crm.google-calendar/webhook` | 接收 Webhook | 否 | — | — |

### 模块：Jira 迁移（如已安装）

| 方法 | 端点 | 说明 | 认证 | 权限 | 备注 |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/_module/crm.jira-migration/connections` | 连接列表 | 是 | — | — |
| POST | `/_module/crm.jira-migration/connections` | 创建连接 | 是 | `module.jira-migration.manage`, `module.jira-migration.secret_manage` | — |
| GET | `/_module/crm.jira-migration/connections/{public_id}` | 连接详情 | 是 | — | — |
| PATCH | `/_module/crm.jira-migration/connections/{public_id}` | 更新连接 | 是 | `module.jira-migration.manage`, `module.jira-migration.secret_manage` | — |
| DELETE | `/_module/crm.jira-migration/connections/{public_id}` | 删除连接 | 是 | `module.jira-migration.delete` | — |
| POST | `/_module/crm.jira-migration/connections/{public_id}/test` | 测试连接 | 是 | `module.jira-migration.manage` | — |
| POST | `/_module/crm.jira-migration/discover` | 发现数据 | 是 | `module.jira-migration.view` | — |
| POST | `/_module/crm.jira-migration/dry-run` | 试运行迁移 | 是 | `module.jira-migration.run` | — |
| GET | `/_module/crm.jira-migration/jobs` | 迁移任务列表 | 是 | — | — |
| POST | `/_module/crm.jira-migration/jobs` | 创建迁移任务 | 是 | `module.jira-migration.run` | — |
| GET | `/_module/crm.jira-migration/jobs/{public_id}` | 迁移任务详情 | 是 | — | — |
| POST | `/_module/crm.jira-migration/jobs/{public_id}/run` | 启动任务 | 是 | `module.jira-migration.run` | — |
| POST | `/_module/crm.jira-migration/jobs/{public_id}/pause` | 暂停任务 | 是 | `module.jira-migration.run` | — |
| POST | `/_module/crm.jira-migration/jobs/{public_id}/cancel` | 取消任务 | 是 | `module.jira-migration.run` | — |
| POST | `/_module/crm.jira-migration/jobs/{public_id}/retry-failed` | 重试失败项 | 是 | `module.jira-migration.run` | — |
| GET | `/_module/crm.jira-migration/jobs/{public_id}/items` | 任务条目 | 是 | — | — |
| GET | `/_module/crm.jira-migration/jobs/{public_id}/logs` | 任务日志 | 是 | — | — |
| GET | `/_module/crm.jira-migration/jobs/{public_id}/report` | 任务报告 | 是 | — | — |
| GET | `/_module/crm.jira-migration/mappings` | 映射 | 是 | — | — |
| POST | `/_module/crm.jira-migration/mappings/discover` | 发现映射 | 是 | `module.jira-migration.manage` | — |
| PATCH | `/_module/crm.jira-migration/mappings/{public_id}` | 更新映射 | 是 | `module.jira-migration.manage` | — |
| GET | `/_module/crm.jira-migration/unresolved` | 未解析项 | 是 | — | — |

### 模块：Kaiten 迁移（如已安装）

| 方法 | 端点 | 说明 | 认证 | 权限 | 备注 |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/_module/crm.kaiten-migration/connections` | 连接列表 | 是 | `module.kaiten-migration.view` | — |
| POST | `/_module/crm.kaiten-migration/connections` | 创建连接 | 是 | `module.kaiten-migration.manage`, `module.kaiten-migration.secret_manage` | — |
| GET | `/_module/crm.kaiten-migration/connections/{public_id}` | 连接详情 | 是 | `module.kaiten-migration.view` | — |
| PATCH | `/_module/crm.kaiten-migration/connections/{public_id}` | 更新连接 | 是 | `module.kaiten-migration.manage`, `module.kaiten-migration.secret_manage` | — |
| DELETE | `/_module/crm.kaiten-migration/connections/{public_id}` | 删除连接 | 是 | `module.kaiten-migration.delete` | — |
| POST | `/_module/crm.kaiten-migration/connections/{public_id}/test` | 测试连接 | 是 | `module.kaiten-migration.manage` | — |
| GET | `/_module/crm.kaiten-migration/connections/{public_id}/spaces` | 空间列表 | 是 | `module.kaiten-migration.view` | — |
| GET | `/_module/crm.kaiten-migration/connections/{public_id}/workspaces` | 工作区列表 | 是 | `module.kaiten-migration.view` | — |
| POST | `/_module/crm.kaiten-migration/connections/{public_id}/discover` | 发现数据 | 是 | `module.kaiten-migration.run` | — |
| GET | `/_module/crm.kaiten-migration/connections/{public_id}/user-mappings` | 用户映射 | 是 | `module.kaiten-migration.view` | — |
| PATCH | `/_module/crm.kaiten-migration/connections/{public_id}/user-mappings/{mapping_id}` | 更新用户映射 | 是 | `module.kaiten-migration.manage` | — |
| GET | `/_module/crm.kaiten-migration/jobs` | 迁移任务列表 | 是 | `module.kaiten-migration.view` | — |
| POST | `/_module/crm.kaiten-migration/jobs` | 创建迁移任务 | 是 | `module.kaiten-migration.run`, `project.manage`, `task.manage`, `import.manage` | — |
| GET | `/_module/crm.kaiten-migration/jobs/{public_id}` | 迁移任务详情 | 是 | `module.kaiten-migration.view` | — |
| POST | `/_module/crm.kaiten-migration/jobs/{public_id}/run` | 启动任务 | 是 | `module.kaiten-migration.run` | — |
| POST | `/_module/crm.kaiten-migration/jobs/{public_id}/pause` | 暂停任务 | 是 | `module.kaiten-migration.run` | — |
| POST | `/_module/crm.kaiten-migration/jobs/{public_id}/resume` | 恢复任务 | 是 | `module.kaiten-migration.run` | — |
| POST | `/_module/crm.kaiten-migration/jobs/{public_id}/cancel` | 取消任务 | 是 | `module.kaiten-migration.run` | — |
| POST | `/_module/crm.kaiten-migration/jobs/{public_id}/retry-failed` | 重试失败项 | 是 | `module.kaiten-migration.run` | — |
| POST | `/_module/crm.kaiten-migration/jobs/{public_id}/rollback` | 回滚任务 | 是 | `module.kaiten-migration.delete` | — |
| GET | `/_module/crm.kaiten-migration/jobs/{public_id}/items` | 任务条目 | 是 | `module.kaiten-migration.view` | — |
| GET | `/_module/crm.kaiten-migration/jobs/{public_id}/logs` | 任务日志 | 是 | `module.kaiten-migration.view` | — |
| GET | `/_module/crm.kaiten-migration/jobs/{public_id}/report` | 任务报告 | 是 | `module.kaiten-migration.report_view` | — |

### 模块：Linear 迁移（如已安装）

| 方法 | 端点 | 说明 | 认证 | 权限 | 备注 |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/_module/crm.linear-migration/connections` | 连接列表 | 是 | `module.linear-migration.view` | — |
| POST | `/_module/crm.linear-migration/connections` | 创建连接 | 是 | `module.linear-migration.manage`, `module.linear-migration.secret_manage` | — |
| GET | `/_module/crm.linear-migration/connections/{public_id}` | 连接详情 | 是 | `module.linear-migration.view` | — |
| PATCH | `/_module/crm.linear-migration/connections/{public_id}` | 更新连接 | 是 | `module.linear-migration.manage` | — |
| DELETE | `/_module/crm.linear-migration/connections/{public_id}` | 删除连接 | 是 | `module.linear-migration.delete` | — |
| POST | `/_module/crm.linear-migration/connections/{public_id}/test` | 测试连接 | 是 | `module.linear-migration.manage` | — |
| POST | `/_module/crm.linear-migration/connections/{public_id}/discover` | 发现数据 | 是 | `module.linear-migration.run` | — |
| GET | `/_module/crm.linear-migration/jobs` | 迁移任务列表 | 是 | `module.linear-migration.view` | — |
| POST | `/_module/crm.linear-migration/jobs` | 创建迁移任务 | 是 | `module.linear-migration.run`, `project.manage`, `task.manage` | — |
| GET | `/_module/crm.linear-migration/jobs/{public_id}` | 任务详情 | 是 | `module.linear-migration.view` | — |
| POST | `/_module/crm.linear-migration/jobs/{public_id}/run` | 运行任务 | 是 | `module.linear-migration.run`, `project.manage`, `task.manage` | — |
| GET | `/_module/crm.linear-migration/jobs/{public_id}/items` | 任务条目 | 是 | `module.linear-migration.view` | — |
| GET | `/_module/crm.linear-migration/jobs/{public_id}/logs` | 任务日志 | 是 | `module.linear-migration.view` | — |

### 模块：Notion 迁移（如已安装）

| 方法 | 端点 | 说明 | 认证 | 权限 | 备注 |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/_module/crm.notion-migration/connections` | 连接列表 | 是 | — | — |
| POST | `/_module/crm.notion-migration/connections` | 创建连接 | 是 | `module.notion-migration.manage`, `module.notion-migration.secret_manage` | — |
| GET | `/_module/crm.notion-migration/connections/{public_id}` | 连接详情 | 是 | — | — |
| PATCH | `/_module/crm.notion-migration/connections/{public_id}` | 更新连接 | 是 | `module.notion-migration.manage`, `module.notion-migration.secret_manage` | — |
| DELETE | `/_module/crm.notion-migration/connections/{public_id}` | 删除连接 | 是 | `module.notion-migration.delete` | — |
| POST | `/_module/crm.notion-migration/connections/{public_id}/test` | 测试连接 | 是 | `module.notion-migration.manage` | — |
| POST | `/_module/crm.notion-migration/connections/{public_id}/discover` | 发现对象 | 是 | `module.notion-migration.run` | — |
| GET | `/_module/crm.notion-migration/jobs` | 迁移任务列表 | 是 | — | — |
| POST | `/_module/crm.notion-migration/jobs` | 创建迁移任务 | 是 | `module.notion-migration.run`, `knowledge.import`, `knowledge.create`, `knowledge.edit`, `knowledge.publish` | — |
| GET | `/_module/crm.notion-migration/jobs/{public_id}` | 任务详情 | 是 | — | — |
| POST | `/_module/crm.notion-migration/jobs/{public_id}/start` | 启动任务 | 是 | `module.notion-migration.run` | — |
| POST | `/_module/crm.notion-migration/jobs/{public_id}/pause` | 暂停任务 | 是 | `module.notion-migration.run` | — |
| POST | `/_module/crm.notion-migration/jobs/{public_id}/resume` | 恢复任务 | 是 | `module.notion-migration.run` | — |
| POST | `/_module/crm.notion-migration/jobs/{public_id}/cancel` | 取消任务 | 是 | `module.notion-migration.run` | — |
| POST | `/_module/crm.notion-migration/jobs/{public_id}/retry-failed` | 重试失败条目 | 是 | `module.notion-migration.run` | — |
| GET | `/_module/crm.notion-migration/jobs/{public_id}/items` | 任务条目 | 是 | — | — |
| GET | `/_module/crm.notion-migration/jobs/{public_id}/logs` | 任务日志 | 是 | — | — |
| GET | `/_module/crm.notion-migration/jobs/{public_id}/report` | 任务报告 | 是 | — | — |
| GET | `/_module/crm.notion-migration/jobs/{public_id}/download-report` | 下载报告 | 是 | — | — |
| GET | `/_module/crm.notion-migration/connections/{public_id}/user-mappings` | 用户映射 | 是 | — | — |
| PATCH | `/_module/crm.notion-migration/connections/{public_id}/user-mappings/{mapping_id}` | 更新用户映射 | 是 | `module.notion-migration.manage` | — |
| GET | `/_module/crm.notion-migration/settings` | 模块设置 | 是 | — | — |
| PATCH | `/_module/crm.notion-migration/settings` | 更新设置 | 是 | `module.notion-migration.manage` | — |

### 模块：Raycast（如已安装）

| 方法 | 端点 | 说明 | 认证 | 权限 | 备注 |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/_module/crm.raycast/config` | MCP 连接配置 | 是 | `module.raycast.view` | — |

### 模块：Shtab.app 迁移（如已安装）

| 方法 | 端点 | 说明 | 认证 | 权限 | 备注 |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/_module/crm.shtab-migration/connections` | 连接列表 | 是 | `module.shtab-migration.view` | — |
| POST | `/_module/crm.shtab-migration/connections` | 创建连接 | 是 | `module.shtab-migration.manage` | — |
| GET | `/_module/crm.shtab-migration/connections/{public_id}` | 连接详情 | 是 | `module.shtab-migration.view` | — |
| GET | `/_module/crm.shtab-migration/connections/{public_id}/test` | 测试连接 | 是 | `module.shtab-migration.view` | — |
| GET | `/_module/crm.shtab-migration/connections/{public_id}/user-mappings` | 用户映射 | 是 | `module.shtab-migration.view` | — |
| GET | `/_module/crm.shtab-migration/connections/{public_id}/crm-users` | CRM 用户 | 是 | `module.shtab-migration.view` | — |
| PATCH | `/_module/crm.shtab-migration/connections/{public_id}/user-mappings/{mapping_id}` | 更新用户映射 | 是 | `module.shtab-migration.manage` | — |
| DELETE | `/_module/crm.shtab-migration/connections/{public_id}` | 删除连接 | 是 | `module.shtab-migration.delete` | — |
| GET | `/_module/crm.shtab-migration/jobs` | 迁移任务列表 | 是 | `module.shtab-migration.view` | — |
| POST | `/_module/crm.shtab-migration/jobs` | 创建迁移任务 | 是 | `module.shtab-migration.run`, `project.manage`, `task.manage`, `import.manage` | — |
| GET | `/_module/crm.shtab-migration/jobs/{public_id}` | 迁移任务详情 | 是 | `module.shtab-migration.view` | — |
| POST | `/_module/crm.shtab-migration/jobs/{public_id}/run` | 启动任务 | 是 | `module.shtab-migration.run` | — |
| POST | `/_module/crm.shtab-migration/jobs/{public_id}/pause` | 暂停任务 | 是 | `module.shtab-migration.run` | — |
| POST | `/_module/crm.shtab-migration/jobs/{public_id}/cancel` | 取消任务 | 是 | `module.shtab-migration.run` | — |
| POST | `/_module/crm.shtab-migration/jobs/{public_id}/retry-failed` | 重试失败项 | 是 | `module.shtab-migration.run` | — |
| POST | `/_module/crm.shtab-migration/jobs/{public_id}/rollback` | 回滚任务 | 是 | `module.shtab-migration.delete` | — |
| GET | `/_module/crm.shtab-migration/jobs/{public_id}/items` | 任务条目 | 是 | `module.shtab-migration.view` | — |
| GET | `/_module/crm.shtab-migration/jobs/{public_id}/logs` | 任务日志 | 是 | `module.shtab-migration.view` | — |
| GET | `/_module/crm.shtab-migration/jobs/{public_id}/report` | 任务报告 | 是 | `module.shtab-migration.report_view` | — |

### 模块：Slack 通知（如已安装）

| 方法 | 端点 | 说明 | 认证 | 权限 | 备注 |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/_module/crm.slack-integration/connections` | 连接列表 | 是 | `module.slack-integration.view` | — |
| POST | `/_module/crm.slack-integration/connections` | 创建连接 | 是 | `module.slack-integration.manage`, `module.slack-integration.secret_manage` | — |
| GET | `/_module/crm.slack-integration/connections/{public_id}` | 连接详情 | 是 | `module.slack-integration.view` | — |
| PATCH | `/_module/crm.slack-integration/connections/{public_id}` | 更新连接 | 是 | `module.slack-integration.manage` | — |
| DELETE | `/_module/crm.slack-integration/connections/{public_id}` | 删除连接 | 是 | `module.slack-integration.manage` | — |
| POST | `/_module/crm.slack-integration/connections/{public_id}/test` | 测试连接 | 是 | `module.slack-integration.manage` | — |
| GET | `/_module/crm.slack-integration/rules` | 通知规则列表 | 是 | `module.slack-integration.view` | — |
| POST | `/_module/crm.slack-integration/rules` | 创建规则 | 是 | `module.slack-integration.manage` | — |
| DELETE | `/_module/crm.slack-integration/rules/{public_id}` | 删除规则 | 是 | `module.slack-integration.manage` | — |
| POST | `/_module/crm.slack-integration/notify` | 发送通知（工作流） | 否 | — | 服务端调用 |
| GET | `/_module/crm.slack-integration/deliveries` | 投递列表 | 是 | `module.slack-integration.view` | — |

### 模块：Todoist 迁移（如已安装）

| 方法 | 端点 | 说明 | 认证 | 权限 | 备注 |
|-------|----------|------------|:---:|-------------|----------|
| POST | `/_module/crm.todoist-migration/oauth/authorize-url` | OAuth 授权 URL | 是 | `module.todoist-migration.manage`, `module.todoist-migration.secret_manage` | — |
| POST | `/_module/crm.todoist-migration/oauth/exchange` | 交换OAuth 代码 | 是 | `module.todoist-migration.manage`, `module.todoist-migration.secret_manage` | — |
| GET | `/_module/crm.todoist-migration/connections` | 连接列表 | 是 | `module.todoist-migration.view` | — |
| POST | `/_module/crm.todoist-migration/connections` | 创建连接 | 是 | `module.todoist-migration.manage`, `module.todoist-migration.secret_manage` | — |
| GET | `/_module/crm.todoist-migration/connections/{public_id}` | 连接详情 | 是 | `module.todoist-migration.view` | — |
| PATCH | `/_module/crm.todoist-migration/connections/{public_id}` | 更新连接 | 是 | `module.todoist-migration.manage`, `module.todoist-migration.secret_manage` | — |
| DELETE | `/_module/crm.todoist-migration/connections/{public_id}` | 删除连接 | 是 | `module.todoist-migration.delete` | — |
| POST | `/_module/crm.todoist-migration/connections/{public_id}/test` | 测试连接 | 是 | `module.todoist-migration.manage` | — |
| GET | `/_module/crm.todoist-migration/connections/{public_id}/projects` | 发现数据 | 是 | `module.todoist-migration.view` | — |
| GET | `/_module/crm.todoist-migration/connections/{public_id}/user-mappings` | 用户映射 | 是 | `module.todoist-migration.view` | — |
| PATCH | `/_module/crm.todoist-migration/connections/{public_id}/user-mappings/{mapping_id}` | 更新用户映射 | 是 | `module.todoist-migration.manage` | — |
| GET | `/_module/crm.todoist-migration/jobs` | 迁移任务列表 | 是 | `module.todoist-migration.view` | — |
| POST | `/_module/crm.todoist-migration/jobs` | 创建迁移任务 | 是 | `module.todoist-migration.run`, `project.manage`, `task.manage`, `import.manage` | — |
| GET | `/_module/crm.todoist-migration/jobs/{public_id}` | 迁移任务详情 | 是 | `module.todoist-migration.view` | — |
| POST | `/_module/crm.todoist-migration/jobs/{public_id}/run` | 启动任务 | 是 | `module.todoist-migration.run` | — |
| POST | `/_module/crm.todoist-migration/jobs/{public_id}/pause` | 暂停任务 | 是 | `module.todoist-migration.run` | — |
| POST | `/_module/crm.todoist-migration/jobs/{public_id}/resume` | 恢复任务 | 是 | `module.todoist-migration.run` | — |
| POST | `/_module/crm.todoist-migration/jobs/{public_id}/cancel` | 取消任务 | 是 | `module.todoist-migration.run` | — |
| POST | `/_module/crm.todoist-migration/jobs/{public_id}/retry-failed` | 重试失败项 | 是 | `module.todoist-migration.run` | — |
| POST | `/_module/crm.todoist-migration/jobs/{public_id}/rollback` | 回滚任务 | 是 | `module.todoist-migration.delete` | — |
| GET | `/_module/crm.todoist-migration/jobs/{public_id}/items` | 任务条目 | 是 | `module.todoist-migration.view` | — |
| GET | `/_module/crm.todoist-migration/jobs/{public_id}/logs` | 任务日志 | 是 | `module.todoist-migration.view` | — |
| GET | `/_module/crm.todoist-migration/jobs/{public_id}/report` | 任务报告 | 是 | `module.todoist-migration.report_view` | — |

### 模块：Toggl 迁移（如已安装）

| 方法 | 端点 | 说明 | 认证 | 权限 | 备注 |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/_module/crm.toggl-migration/connections` | 连接列表 | 是 | `module.toggl-migration.view` | — |
| POST | `/_module/crm.toggl-migration/connections` | 创建连接 | 是 | `module.toggl-migration.manage`, `module.toggl-migration.secret_manage` | — |
| GET | `/_module/crm.toggl-migration/connections/{public_id}` | 连接详情 | 是 | `module.toggl-migration.view` | — |
| PATCH | `/_module/crm.toggl-migration/connections/{public_id}` | 更新连接 | 是 | `module.toggl-migration.manage`, `module.toggl-migration.secret_manage` | — |
| DELETE | `/_module/crm.toggl-migration/connections/{public_id}` | 删除连接 | 是 | `module.toggl-migration.delete` | — |
| POST | `/_module/crm.toggl-migration/connections/{public_id}/test` | 测试连接 | 是 | `module.toggl-migration.manage` | — |
| GET | `/_module/crm.toggl-migration/connections/{public_id}/workspaces` | 工作区列表 | 是 | `module.toggl-migration.view` | — |
| POST | `/_module/crm.toggl-migration/connections/{public_id}/discover` | 发现数据 | 是 | `module.toggl-migration.run` | — |
| GET | `/_module/crm.toggl-migration/connections/{public_id}/user-mappings` | 用户映射 | 是 | `module.toggl-migration.view` | — |
| PATCH | `/_module/crm.toggl-migration/connections/{public_id}/user-mappings/{mapping_id}` | 更新用户映射 | 是 | `module.toggl-migration.manage` | — |
| GET | `/_module/crm.toggl-migration/jobs` | 迁移任务列表 | 是 | `module.toggl-migration.view` | — |
| POST | `/_module/crm.toggl-migration/jobs` | 创建迁移任务 | 是 | `module.toggl-migration.run`, `project.manage`, `task.manage`, `import.manage` | — |
| GET | `/_module/crm.toggl-migration/jobs/{public_id}` | 迁移任务详情 | 是 | `module.toggl-migration.view` | — |
| POST | `/_module/crm.toggl-migration/jobs/{public_id}/run` | 启动任务 | 是 | `module.toggl-migration.run` | — |
| POST | `/_module/crm.toggl-migration/jobs/{public_id}/pause` | 暂停任务 | 是 | `module.toggl-migration.run` | — |
| POST | `/_module/crm.toggl-migration/jobs/{public_id}/resume` | 恢复任务 | 是 | `module.toggl-migration.run` | — |
| POST | `/_module/crm.toggl-migration/jobs/{public_id}/cancel` | 取消任务 | 是 | `module.toggl-migration.run` | — |
| POST | `/_module/crm.toggl-migration/jobs/{public_id}/retry-failed` | 重试失败项 | 是 | `module.toggl-migration.run` | — |
| POST | `/_module/crm.toggl-migration/jobs/{public_id}/rollback` | 回滚任务 | 是 | `module.toggl-migration.delete` | — |
| GET | `/_module/crm.toggl-migration/jobs/{public_id}/items` | 任务条目 | 是 | `module.toggl-migration.view` | — |
| GET | `/_module/crm.toggl-migration/jobs/{public_id}/logs` | 任务日志 | 是 | `module.toggl-migration.view` | — |
| GET | `/_module/crm.toggl-migration/jobs/{public_id}/report` | 任务报告 | 是 | `module.toggl-migration.report_view` | — |

### 模块：Trello 迁移（如已安装）

| 方法 | 端点 | 说明 | 认证 | 权限 | 备注 |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/_module/crm.trello-migration/connections` | 连接列表 | 是 | `module.trello-migration.view` | — |
| POST | `/_module/crm.trello-migration/connections` | 创建连接 | 是 | `module.trello-migration.manage`, `module.trello-migration.secret_manage` | — |
| GET | `/_module/crm.trello-migration/connections/{public_id}` | 连接详情 | 是 | `module.trello-migration.view` | — |
| PATCH | `/_module/crm.trello-migration/connections/{public_id}` | 更新连接 | 是 | `module.trello-migration.manage`, `module.trello-migration.secret_manage` | — |
| DELETE | `/_module/crm.trello-migration/connections/{public_id}` | 删除连接 | 是 | `module.trello-migration.delete` | — |
| POST | `/_module/crm.trello-migration/connections/{public_id}/test` | 测试连接 | 是 | `module.trello-migration.manage` | — |
| POST | `/_module/crm.trello-migration/connections/{public_id}/discover` | 发现数据 | 是 | `module.trello-migration.run` | — |
| GET | `/_module/crm.trello-migration/connections/{public_id}/user-mappings` | 用户映射 | 是 | `module.trello-migration.view` | — |
| PATCH | `/_module/crm.trello-migration/connections/{public_id}/user-mappings/{mapping_id}` | 更新用户映射 | 是 | `module.trello-migration.manage` | — |
| GET | `/_module/crm.trello-migration/connections/{public_id}/board-configs` | 看板配置 | 是 | `module.trello-migration.view` | — |
| PUT | `/_module/crm.trello-migration/connections/{public_id}/board-configs/{board_id}` | 保存看板配置 | 是 | `module.trello-migration.manage` | — |
| GET | `/_module/crm.trello-migration/jobs` | 迁移任务列表 | 是 | `module.trello-migration.view` | — |
| POST | `/_module/crm.trello-migration/jobs` | 创建迁移任务 | 是 | `module.trello-migration.run`, `project.manage`, `task.manage` | — |
| GET | `/_module/crm.trello-migration/jobs/{public_id}` | 迁移任务详情 | 是 | `module.trello-migration.view` | — |
| POST | `/_module/crm.trello-migration/jobs/{public_id}/run` | 启动任务 | 是 | `module.trello-migration.run` | — |
| POST | `/_module/crm.trello-migration/jobs/{public_id}/pause` | 暂停任务 | 是 | `module.trello-migration.run` | — |
| POST | `/_module/crm.trello-migration/jobs/{public_id}/resume` | 恢复任务 | 是 | `module.trello-migration.run` | — |
| POST | `/_module/crm.trello-migration/jobs/{public_id}/cancel` | 取消任务 | 是 | `module.trello-migration.run` | — |
| POST | `/_module/crm.trello-migration/jobs/{public_id}/retry-failed` | 重试失败项 | 是 | `module.trello-migration.run` | — |
| POST | `/_module/crm.trello-migration/jobs/{public_id}/rollback` | 回滚任务 | 是 | `module.trello-migration.delete` | — |
| GET | `/_module/crm.trello-migration/jobs/{public_id}/items` | 任务条目 | 是 | `module.trello-migration.view` | — |
| GET | `/_module/crm.trello-migration/jobs/{public_id}/logs` | 任务日志 | 是 | `module.trello-migration.view` | — |
| GET | `/_module/crm.trello-migration/jobs/{public_id}/report` | 任务报告 | 是 | `module.trello-migration.report_view` | — |
| POST | `/_module/crm.trello-migration/webhooks/{webhook_public_id}` | 接收 Webhook | 否 | — | — |
| POST | `/_module/crm.trello-migration/connections/{public_id}/webhooks` | 创建Webhook | 是 | `module.trello-migration.manage`, `module.trello-migration.secret_manage` | — |
| DELETE | `/_module/crm.trello-migration/webhooks/{webhook_public_id}` | 删除Webhook | 是 | `module.trello-migration.manage` | — |
| HEAD | `/_module/crm.trello-migration/webhooks/{webhook_public_id}` | 检查Webhook | 否 | — | — |

### 模块：WIP Limit（如已安装）

| 方法 | 端点 | 说明 | 认证 | 权限 | 备注 |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/_module/crm.wip-limit/limits` | 限额列表 | 是 | — | — |
| GET | `/_module/crm.wip-limit/limits/{user_id}` | 用户限额 | 是 | — | — |
| POST | `/_module/crm.wip-limit/limits` | 设置限额 | 是 | — | — |
| DELETE | `/_module/crm.wip-limit/limits/{user_id}` | 删除限额 | 是 | — | — |
| GET | `/_module/crm.wip-limit/summary` | 限额摘要 | 是 | — | — |

### 模块：Worksection 迁移（如已安装）

| 方法 | 端点 | 说明 | 认证 | 权限 | 备注 |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/_module/crm.worksection-migration/connections` | 连接列表 | 是 | `module.worksection-migration.view` | — |
| POST | `/_module/crm.worksection-migration/connections` | 创建连接 | 是 | `module.worksection-migration.manage`, `module.worksection-migration.secret_manage` | — |
| GET | `/_module/crm.worksection-migration/connections/{public_id}` | 连接详情 | 是 | `module.worksection-migration.view` | — |
| PATCH | `/_module/crm.worksection-migration/connections/{public_id}` | 更新连接 | 是 | `module.worksection-migration.manage`, `module.worksection-migration.secret_manage` | — |
| DELETE | `/_module/crm.worksection-migration/connections/{public_id}` | 删除连接 | 是 | `module.worksection-migration.delete` | — |
| POST | `/_module/crm.worksection-migration/connections/{public_id}/test` | 测试连接 | 是 | `module.worksection-migration.manage` | — |
| GET | `/_module/crm.worksection-migration/connections/{public_id}/workspaces` | 工作区列表 | 是 | `module.worksection-migration.view` | — |
| POST | `/_module/crm.worksection-migration/connections/{public_id}/discover` | 发现数据 | 是 | `module.worksection-migration.run` | — |
| GET | `/_module/crm.worksection-migration/connections/{public_id}/user-mappings` | 用户映射 | 是 | `module.worksection-migration.view` | — |
| PATCH | `/_module/crm.worksection-migration/connections/{public_id}/user-mappings/{mapping_id}` | 更新用户映射 | 是 | `module.worksection-migration.manage` | — |
| GET | `/_module/crm.worksection-migration/jobs` | 迁移任务列表 | 是 | `module.worksection-migration.view` | — |
| POST | `/_module/crm.worksection-migration/jobs` | 创建迁移任务 | 是 | `module.worksection-migration.run`, `project.manage`, `task.manage`, `import.manage` | — |
| GET | `/_module/crm.worksection-migration/jobs/{public_id}` | 迁移任务详情 | 是 | `module.worksection-migration.view` | — |
| POST | `/_module/crm.worksection-migration/jobs/{public_id}/run` | 启动任务 | 是 | `module.worksection-migration.run` | — |
| POST | `/_module/crm.worksection-migration/jobs/{public_id}/pause` | 暂停任务 | 是 | `module.worksection-migration.run` | — |
| POST | `/_module/crm.worksection-migration/jobs/{public_id}/resume` | 恢复任务 | 是 | `module.worksection-migration.run` | — |
| POST | `/_module/crm.worksection-migration/jobs/{public_id}/cancel` | 取消任务 | 是 | `module.worksection-migration.run` | — |
| POST | `/_module/crm.worksection-migration/jobs/{public_id}/retry-failed` | 重试失败项 | 是 | `module.worksection-migration.run` | — |
| POST | `/_module/crm.worksection-migration/jobs/{public_id}/rollback` | 回滚任务 | 是 | `module.worksection-migration.delete` | — |
| GET | `/_module/crm.worksection-migration/jobs/{public_id}/items` | 任务条目 | 是 | `module.worksection-migration.view` | — |
| GET | `/_module/crm.worksection-migration/jobs/{public_id}/logs` | 任务日志 | 是 | `module.worksection-migration.view` | — |
| GET | `/_module/crm.worksection-migration/jobs/{public_id}/report` | 任务报告 | 是 | `module.worksection-migration.report_view` | — |

### 模块：Yandex.Calendar（如已安装）

| 方法 | 端点 | 说明 | 认证 | 权限 | 备注 |
|-------|----------|------------|:---:|-------------|----------|
| POST | `/_module/crm.yandex-calendar/connections` | 连接 | 是 | `module.yandex-calendar.manage` | — |
| GET | `/_module/crm.yandex-calendar/connections` | 连接列表 | 是 | `module.yandex-calendar.view` | — |
| DELETE | `/_module/crm.yandex-calendar/connections/{public_id}` | 禁用 | 是 | `module.yandex-calendar.manage` | — |
| POST | `/_module/crm.yandex-calendar/connections/{public_id}/test` | 测试连接 | 是 | `module.yandex-calendar.manage` | — |
| POST | `/_module/crm.yandex-calendar/connections/{public_id}/sync` | 同步 | 是 | `module.yandex-calendar.sync` | — |
| PATCH | `/_module/crm.yandex-calendar/calendars/{public_id}` | 更新日历 | 是 | `module.yandex-calendar.manage` | — |

## 系统运维（定时任务）

| 方法 | 端点 | 说明 | 认证 | 权限 | 备注 |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/ops/cron/tasks` | 定时任务列表 + 心跳 | 是 | `logs.view` | root-only；返回 `tasks`、`cron_heartbeat`、`stale`、`stale_threshold_minutes` |
| GET | `/api/v1/ops/cron/executions` | 任务执行历史 | 是 | `logs.view` | root-only；筛选 `module`、`task`、`status`；`limit` 1–200 |
| POST | `/api/v1/ops/cron/run-due` | 立即执行所有到期任务 | 是 | `logs.view` | root-only；返回 `executed`、`failed`、`results` |

Web cron (`web/cron.php?key=<CRON_SECRET_KEY>`) 每分钟由主机面板或外部调度器调用，分发 push 通知、运行定时任务、创建日历提醒。心跳时间戳在每次成功调用时记录，通过 `GET /ops/cron/tasks` 的 `cron_heartbeat` 返回。若超阈值（默认 60 分钟，可通过 `cron.stale_threshold_minutes` 设置）未检测到心跳，`stale` 为 `true`。

## 外部用户

外部用户为受邀的客户联系人，角色为 `observer`（只读）或 `executor`（读取+评论）。通过一次性邀请链接认证，不计入许可证席位。

**流程：** `POST /api/v1/external/invitations` → 链接 → 设密码 → 账户激活，访问权限限定于分配的项目。

**字段裁剪：** 外部用户收到缩减的字段集。财务字段被移除。用户列表和客户列表返回 `FORBIDDEN`。标记为 `external_ok` 的路由可访问；其余 → `EXTERNAL_ACCESS_DENIED`。

## 自定义费率

通过价目表 (`rate_cards`) 分配三种费率：

| 字段 | 说明 |
|-------|-----------|
| `cost_rate` | 成本费率 |
| `bill_rate` | 售价费率 |
| `payout_rate` | 执行人报酬 |

**解析链：** 任务 → 项目 → 客户 → 默认 → 用户费率 → 派生 → 无。

**可见性** (`FinancialFieldPolicy`)：仅 `finance.view` / `is_root`。外部用户不可见。`/profile/me` 中已剥离。

**快照：** 创建时间记录时，费率快照到 `work_logs`。修改价目表不改变历史。

**期间锁定：** `/api/v1/rates/lock` 关闭，`/api/v1/rates/unlock` 打开，`/api/v1/rates/locks` 查看状态，`/api/v1/rates/recalculate` 重新计算（仅开放期间）。

## Push 通知

浏览器推送通知（Web Push, RFC 8291），通过 `web/cron.php` 或 `push.dispatch_queue` 任务分发。

| 方法 | 端点 | 说明 | 认证 | 权限 | 备注 |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/notifications/push-subscriptions` | 设备列表 | 是 | self-service | 加密密钥 (`auth`, `p256dh`) 不返回 |
| POST | `/api/v1/notifications/push-subscriptions` | 添加设备 | 是 | self-service | |
| DELETE | `/api/v1/notifications/push-subscriptions/{public_id}` | 删除设备 | 是 | self-service | |
| POST | `/api/v1/notifications/push-test` | 测试推送 | 是 | self-service | `dispatch.attempted/delivered/deactivated/failures[]` |

**要求：** 服务器需出站 HTTPS 连接到浏览器推送服务；`openssl` 需支持 `prime256v1` 用于 VAPID。已弃用的别名 `/api/v1/notification/push-*` 已从 OpenAPI 中移除。

---

## 补充端点索引（与 `api_en.md` 同步）

以下端点直接同步自 [api_en.md](api_en.md) 与当前 `routes.php`，以确保中文文档覆盖全部 `/api/v1/` 路径（精确契约请同时参考 [contracts.md](contracts.md)）。

| 方法 | 路径 | 说明 | 认证 | 权限 | 备注 |
|---|---|---|---|---|---|
| GET | `/api/v1/languages` | Public languages list | No | — | List of enabled locales with display names |
| GET | `/api/v1/api-clients/options` | Permission catalog + grantable codes for the admin UI | Yes | `api_client.view` | `catalog` (all permission codes), `grantable_codes` (what the actor may grant) |
| GET | `/api/v1/projects/{public_id}/statuses` | Project workflow statuses | Yes | `project.manage`, `project.view` | Returns the effective project workflow (`mode`, `items`) |
| POST | `/api/v1/projects/{project_public_id}/client-chat` | Create project client chat | Yes | `project.manage` | — |
| POST | `/api/v1/projects/{project_public_id}/client-chat/participants` | Add client chat participant | Yes | `project.manage` | — |
| DELETE | `/api/v1/projects/{project_public_id}/client-chat/participants/{user_public_id}` | Remove chat participant | Yes | `project.manage` | — |
| GET | `/api/v1/tasks/sidebar` | Task sidebar stats | Yes | `task.manage` | — |
| GET | `/api/v1/cycles/velocity` | Cycle velocity metrics | Yes | `task.manage` | — |
| GET | `/api/v1/cycles/{public_id}/burndown` | Burndown chart data | Yes | `task.manage` | — |
| GET | `/api/v1/cycles/{public_id}/capacity` | Team capacity analysis | Yes | `task.manage` | — |
| GET | `/api/v1/cycles/{public_id}/scope` | Scope change metrics | Yes | `task.manage` | — |
| GET | `/api/v1/clients/{public_id}/files` | Client files | Yes | `client.manage`, `counterparty.manage` | Files attached to the counterparty/client |
| GET | `/api/v1/projects/{public_id}/files` | Project files | Yes | `project.manage`, `task.manage` | Files attached to the project |
| GET | `/api/v1/visual-editor/image/{year}/{month}/{name}` | Visual editor image stream | Yes | — | Authenticated binary stream |
| GET | `/api/v1/dashboard/insights` | Dashboard widget metrics | Yes | `task.manage` | `widget` = `my_workload_efficiency` \| `tasks_actual_time` \| `my_kpi_scorecard` \| `assignee_department_load` \| `tasks_completion_velocity` \| `workload_efficiency_management` \| `streams_load_efficiency` \| `stream_detail_load_efficiency`, `period` = 7 \| 30 \| 90, `project_public_id` for the stream detail |
| GET | `/api/v1/search/task` 🔄 | Search tasks (alias) | Yes | `task.manage` | — |
| GET | `/api/v1/search/project` 🔄 | Search projects (alias) | Yes | `task.manage` | — |
| GET | `/api/v1/search/client` 🔄 | Search clients (alias) | Yes | `task.manage` | — |
| GET | `/api/v1/history/entity` 🔄 | Entity history (alias) | Yes | `logs.view` | — |
| GET | `/api/v1/logs/all-errors` | All system errors | Yes | `logs.view` | — |
| GET | `/api/v1/logs/module-errors` | Module errors | Yes | `logs.view` | — |
| GET | `/api/v1/logs/server-errors` | Server error logs | Yes | `logs.view` | — |
| GET | `/api/v1/workflow/rule/logs` | Workflow rule logs | Yes | `settings.manage` | — |
| POST | `/api/v1/approval/approve/{public_id}` | Approve request | Yes | `approval.manage` | — |
| POST | `/api/v1/approval/reject/{public_id}` | Reject request | Yes | `approval.manage` | — |
| POST | `/api/v1/approval/request` | Submit approval request | Yes | `approval.manage` | — |
| GET | `/api/v1/export/download/{public_id}` | Download export file | Yes | `export.manage` | — |
| GET | `/api/v1/export/status` | Export jobs status | Yes | `export.manage` | — |
| GET | `/api/v1/export/status/{public_id}` | Single export status | Yes | `export.manage` | — |
| GET | `/api/v1/import/status` | Import jobs status | Yes | `import.manage` | — |
| GET | `/api/v1/import/status/{public_id}` | Single import status | Yes | `import.manage` | — |
| GET | `/api/v1/knowledge/team-materials-counts` | Team materials count | Yes | `knowledge.view` | — |
| GET | `/api/v1/knowledge/entities/{entity_type}/{entity_public_id}/team-pages` | Entity team pages | Yes | `knowledge.view` | — |
| GET | `/api/v1/knowledge/pages/{public_id}/permissions` | Page permissions | Yes | `knowledge.permission_manage` | — |
| DELETE | `/api/v1/knowledge/page-permissions/{permission_id}` | Delete page permission | Yes | `knowledge.permission_manage` | — |
| GET | `/api/v1/specs/overview` | Specification workspace overview | Yes | `spec.view` | Workspace-scoped (`organization_public_id` or active workspace; root may omit); returns `stats` (`specs`, `active_specs`, `requirements`, `active_changes`, `changes_by_status`, `open_tasks`, `done_tasks`), `recent_changes` and `recent_events` |
| GET | `/api/v1/specs` | List specifications | Yes | `spec.view` | Filters: `status` (`active` or `deprecated`), `project_public_id`, `q` (max 200, matches title, purpose or slug); pagination `page`, `limit` (default 50, max 100); items include `open_changes_count` |
| POST | `/api/v1/specs/import` | Import specification from Markdown | Yes | `spec.manage` | Requires `markdown` (max 512 KB, `# Title` and `## Requirements` format; title may be overridden with `title`); optional `project_public_id`, `slug`; max 500 requirements; idempotent; returns `201` and `row_version` |
| GET | `/api/v1/specs/{public_id}` | Specification details | Yes | `spec.view` | Includes requirements with strength (`must`, `should`, `may`), Given/When/Then scenarios and `row_version` |
| GET | `/api/v1/specs/{public_id}/export` | Export specification as Markdown | Yes | `spec.view` | Returns `markdown`, `spec_public_id`, `slug` and `title` |
| GET | `/api/v1/spec-changes` | List change proposals | Yes | `spec.view` | Filters: `status` (`draft`, `review`, `approved`, `in_progress`, `done`, `cancelled`, `archived`), `project_public_id`, `spec_public_id`, `label`, `q` (max 200); `include_archived`; archived changes are excluded by default; pagination `page`, `limit` (default 100, max 100); non-archived items include `conflict_count` |
| GET | `/api/v1/spec-changes/{public_id}` | Change proposal details | Yes | `spec.view` | Includes targets, deltas, conflict count, tasks and `row_version` |
| GET | `/api/v1/spec-changes/{public_id}/export` | Export change proposal as Markdown | Yes | `spec.view` | Returns stored Markdown for archived changes and rendered Markdown otherwise |
| POST | `/api/v1/spec-changes/{public_id}/archive` | Archive change proposal | Yes | `spec.manage` | Verifies `row_version`; rejects open tasks (`422 SPEC_TASKS_INCOMPLETE` unless `force`/`allow_incomplete_tasks`) and missing deltas (`422 SPEC_NO_DELTAS`); detects requirement conflicts (`409 SPEC_CONFLICT` with `errors.conflicts`); applies `ADDED`/`MODIFIED`/`REMOVED` deltas atomically to living specifications; idempotent; returns `row_version` |
| GET | `/api/v1/spec-changes/{public_id}/events` | Change proposal events | Yes | `spec.view` | Newest first; `limit` default 100, max 200 |
| POST | `/api/v1/spec-changes/{public_id}/targets` | Save change target | Yes | `spec.manage` | Target the linked specification by `spec_public_id`, `target_slug` or `title`; optional `title`, `purpose_markdown`; archive links the target or creates the specification by `target_slug` |
| DELETE | `/api/v1/spec-change-targets/{public_id}` | Delete change target | Yes | `spec.manage` | Removes the target and its deltas from an editable change (`409 SPEC_ALREADY_ARCHIVED` after archive) |
| POST | `/api/v1/spec-change-targets/{public_id}/deltas` | Save requirement delta | Yes | `spec.manage` | `op`: `ADDED`, `MODIFIED` or `REMOVED`; `requirement_key` required for `MODIFIED`/`REMOVED`; `title` and `statement_markdown` required for `ADDED`; optional `strength` (`must`, `should`, `may`) and `scenarios`; validates base requirement and conflicts |
| DELETE | `/api/v1/spec-change-deltas/{public_id}` | Delete requirement delta | Yes | `spec.manage` | Removes a delta from an editable change |
| POST | `/api/v1/spec-changes/{public_id}/tasks` | Add implementation task | Yes | `spec.manage` | Requires `title` (max 255); optional `details` (max 5000), `is_done`, `sort_order`; max 500 tasks per change; returns `201` |
| PATCH, PUT | `/api/v1/spec-change-tasks/{public_id}` | Update implementation task | Yes | `spec.manage` | Updates `title`, `details`, `is_done`, `sort_order`; returns task, progress and change metadata |
| POST | `/api/v1/intake-items/bulk` | Bulk intake items | Yes | `intake.manage` | — |
| POST | `/api/v1/ai/suggestions/{public_id}/preview-apply` | Preview apply | Yes | `ai.use` | — |
| POST | `/api/v1/modules/queue/tick` | Process module jobs queue batch | Yes | `settings.manage` | Body: `limit`, `max_seconds` |
| GET | `/api/v1/modules/diagnostics` | System diagnostics for all modules | Yes | `settings.manage` | — |
| GET | `/api/v1/chats/{public_id}/ai-run` | AI execution status and plan | Yes | `chat.use` | Participant and originating actor only; internal context never returned |
| POST | `/api/v1/chats/{public_id}/ai-run/step` | Advance, resume, confirm or cancel AI execution | Yes | `chat.use` | Body: `run_public_id`, `action` (`step`, `resume`, `confirm`, `cancel`), `confirmation_token` for confirm; one provider turn; persisted checkpoints and atomic lease |
| GET | `/api/v1/chats/{public_id}/messages/{message_public_id}/history` | Message edit history | Yes | `chat.use` | Audit trail |
| GET | `/api/v1/security/invitations/list` 🔄 | — | Yes | user.manage | — |
| POST | `/api/v1/security/invitations/create` 🔄 | — | Yes | user.manage | — |
| GET | `/api/v1/security/sessions/list` 🔄 | — | Yes |  | — |
| DELETE | `/api/v1/security/sessions/revoke/{public_id}` | — | Yes |  | — |
| POST | `/api/v1/security/devices/revoke` 🔄 | — | Yes |  | — |
| GET | `/api/v1/security/invitations/get/{public_id}` | — | Yes | user.manage | — |
| POST | `/api/v1/security/password-reset/request` 🔄 | — | No |  | — |
| POST | `/api/v1/project/create` 🔄 | — | Yes | project.manage | — |
| GET | `/api/v1/project/list` 🔄 | — | Yes | project.manage | — |
| GET | `/api/v1/project/get/{public_id}` | — | Yes | project.manage | — |
| PATCH, PUT | `/api/v1/project/update/{public_id}` | — | Yes | project.manage | — |
| DELETE | `/api/v1/project/delete/{public_id}` | — | Yes | project.manage | — |
| GET | `/api/v1/project/timeline/{public_id}` | — | Yes | project.manage | — |
| GET | `/api/v1/project/summary/{public_id}` | — | Yes | project.manage | — |
| GET | `/api/v1/project/milestones-summary/{public_id}` | — | Yes | project.manage | — |
| GET | `/api/v1/project/risks/{public_id}` | — | Yes | project.manage | — |
| GET | `/api/v1/project/workload/{public_id}` | — | Yes | project.manage | — |
| POST | `/api/v1/task/create` 🔄 | — | Yes | task.manage | — |
| GET | `/api/v1/task/list` 🔄 | — | Yes | task.manage | — |
| GET | `/api/v1/task/board` 🔄 | — | Yes | task.manage | — |
| POST | `/api/v1/task/bulk/update` 🔄 | — | Yes | task.manage | — |
| POST | `/api/v1/task/move/{public_id}` | — | Yes | task.manage | — |
| GET | `/api/v1/task/get/{public_id}` | — | Yes | task.manage | — |
| PATCH, PUT | `/api/v1/task/update/{public_id}` | — | Yes | task.manage | — |
| DELETE | `/api/v1/task/delete/{public_id}` | — | Yes | task.manage | — |
| GET | `/api/v1/task/tags/{task_public_id}` | — | Yes | task.manage | — |
| POST | `/api/v1/task/tag/attach/{task_public_id}/{tag_public_id}` | — | Yes | task.manage | — |
| DELETE | `/api/v1/task/tag/detach/{task_public_id}/{tag_public_id}` | — | Yes | task.manage | — |
| GET | `/api/v1/task/subtasks/{public_id}` | — | Yes | task.manage | — |
| GET | `/api/v1/task/checklists/{public_id}` | — | Yes | task.manage | — |
| GET | `/api/v1/template/task/list` 🔄 | — | Yes | task.manage | — |
| POST | `/api/v1/template/task/create` 🔄 | — | Yes | task.manage | — |
| GET | `/api/v1/template/project/list` 🔄 | — | Yes | project.manage | — |
| POST | `/api/v1/template/project/create` 🔄 | — | Yes | project.manage | — |
| GET | `/api/v1/recurring/list` 🔄 | — | Yes | task.manage | — |
| POST | `/api/v1/recurring/create` 🔄 | — | Yes | task.manage | — |
| GET | `/api/v1/custom-field/list` 🔄 | — | Yes | settings.manage | — |
| POST | `/api/v1/custom-field/create` 🔄 | — | Yes | settings.manage | — |
| GET | `/api/v1/workflow/rule/list` 🔄 | — | Yes | settings.manage | — |
| POST | `/api/v1/workflow/rule/create` 🔄 | — | Yes | settings.manage | — |
| PATCH, PUT | `/api/v1/workflow/rule/update/{public_id}` | — | Yes | settings.manage | — |
| GET | `/api/v1/sla/list` 🔄 | — | Yes | settings.manage | — |
| POST | `/api/v1/sla/create` 🔄 | — | Yes | settings.manage | — |
| PATCH, PUT | `/api/v1/sla/update/{public_id}` | — | Yes | settings.manage | — |
| GET | `/api/v1/sla/report/get` 🔄 | — | Yes | settings.manage | — |
| GET | `/api/v1/approval/list` 🔄 | — | Yes | approval.manage | — |
| GET | `/api/v1/recycle-bin/list` 🔄 | — | Yes | recycle_bin.manage | — |
| POST | `/api/v1/recycle-bin/restore/{public_id}` | — | Yes | recycle_bin.manage | — |
| DELETE, POST | `/api/v1/recycle-bin/purge/{public_id}` | — | Yes | recycle_bin.manage | — |
| POST | `/api/v1/import/create` 🔄 | — | Yes | import.manage | — |
| POST | `/api/v1/export/create` 🔄 | — | Yes | export.manage | — |
| POST | `/api/v1/comment/add/{public_id}` | — | Yes | task.manage | — |
| PATCH, PUT | `/api/v1/comment/update/{public_id}` | — | Yes | task.manage | — |
| DELETE | `/api/v1/comment/delete/{public_id}` | — | Yes |  | — |
| GET | `/api/v1/comment/draft/get/{public_id}` | — | Yes | task.manage | — |
| POST, PUT, PATCH | `/api/v1/comment/draft/save/{public_id}` | — | Yes | task.manage | — |
| DELETE | `/api/v1/comment/draft/delete/{public_id}` | — | Yes | task.manage | — |
| GET | `/api/v1/notification/list` 🔄 | — | Yes |  | — |
| POST | `/api/v1/notification/create` 🔄 | — | Yes |  | — |
| GET | `/api/v1/notification/counters` 🔄 | — | Yes |  | — |
| GET | `/api/v1/notification/push-subscriptions` 🔄 | — | Yes |  | — |
| DELETE | `/api/v1/notification/push-subscriptions/{public_id}` | — | Yes |  | — |
| POST | `/api/v1/notification/push-test` 🔄 | — | Yes |  | — |
| POST | `/api/v1/notification/mark-all-read` 🔄 | — | Yes |  | — |
| PATCH, PUT | `/api/v1/notification/read/{public_id}` | — | Yes |  | — |
| PATCH, PUT | `/api/v1/notification/unread/{public_id}` | — | Yes |  | — |
| GET | `/api/v1/reminder/list` 🔄 | — | Yes |  | — |
| POST | `/api/v1/reminder/create` 🔄 | — | Yes |  | — |
| GET | `/api/v1/reminder/get/{public_id}` | — | Yes |  | — |
| PATCH, PUT | `/api/v1/reminder/update/{public_id}` | — | Yes |  | — |
| DELETE | `/api/v1/reminder/delete/{public_id}` | — | Yes |  | — |
| GET | `/api/v1/calendar/event/list` 🔄 | — | Yes | task.manage | — |
| POST | `/api/v1/calendar/event/create` 🔄 | — | Yes | task.manage | — |
| GET | `/api/v1/calendar/event/get/{public_id}` | — | Yes | task.manage | — |
| PATCH, PUT | `/api/v1/calendar/event/update/{public_id}` | — | Yes | task.manage | — |
| DELETE | `/api/v1/calendar/event/delete/{public_id}` | — | Yes | task.manage | — |
| GET | `/api/v1/calendar/day` 🔄 | — | Yes | task.manage | — |
| GET | `/api/v1/calendar/week` 🔄 | — | Yes | task.manage | — |
| GET | `/api/v1/calendar/month` 🔄 | — | Yes | task.manage | — |
| GET | `/api/v1/worklog/list` 🔄 | — | Yes | task.manage | — |
| POST | `/api/v1/worklog/create` 🔄 | — | Yes | task.manage | — |
| GET | `/api/v1/worklog/get/{public_id}` | — | Yes | task.manage | — |
| PATCH, PUT | `/api/v1/worklog/update/{public_id}` | — | Yes | task.manage | — |
| DELETE | `/api/v1/worklog/delete/{public_id}` | — | Yes | task.manage | — |
| GET | `/api/v1/dashboard/get-summary` 🔄 | — | Yes | task.manage | — |
| GET | `/api/v1/analytics/get-summary` 🔄 | — | Yes | task.manage | — |
| GET | `/api/v1/analytics/get-projects` 🔄 | — | Yes | task.manage | — |
| GET | `/api/v1/analytics/get-users` 🔄 | — | Yes | task.manage | — |
| GET | `/api/v1/search/all` 🔄 | — | Yes | task.manage | — |
| GET | `/api/v1/mention/list` 🔄 | — | Yes | task.manage | — |
| POST | `/api/v1/mention/add` 🔄 | — | Yes | task.manage | — |
| DELETE | `/api/v1/mention/delete/{public_id}` | — | Yes | task.manage | — |
| GET | `/api/v1/reaction/list` 🔄 | — | Yes | task.manage | — |
| POST | `/api/v1/reaction/add` 🔄 | — | Yes | task.manage | — |
| DELETE | `/api/v1/reaction/remove/{public_id}` | — | Yes | task.manage | — |
| GET | `/api/v1/subscription/list` 🔄 | — | Yes | task.manage | — |
| POST | `/api/v1/subscription/create` 🔄 | — | Yes | task.manage | — |
| DELETE | `/api/v1/subscription/delete/{public_id}` | — | Yes | task.manage | — |
| GET | `/api/v1/favorite/list` 🔄 | — | Yes | task.manage | — |
| POST | `/api/v1/favorite/create` 🔄 | — | Yes | task.manage | — |
| DELETE | `/api/v1/favorite/delete/{public_id}` | — | Yes | task.manage | — |
| GET | `/api/v1/view/list` 🔄 | — | Yes | task.manage | — |
| POST | `/api/v1/view/save` 🔄 | — | Yes | task.manage | — |
| PATCH, PUT | `/api/v1/view/update/{public_id}` | — | Yes | task.manage | — |
| DELETE | `/api/v1/view/delete/{public_id}` | — | Yes | task.manage | — |
| GET | `/api/v1/activity/list` 🔄 | — | Yes | logs.view | — |
| GET | `/api/v1/setting/get` 🔄 | — | Yes | settings.manage | — |
| GET | `/api/v1/setting/get/{name}` | — | Yes | settings.manage | — |
| POST, PUT, PATCH | `/api/v1/setting/set` 🔄 | — | Yes | settings.manage | — |
| POST, PUT, PATCH | `/api/v1/setting/set/{name}` | — | Yes | settings.manage | — |
| GET | `/api/v1/retention/get` 🔄 | — | Yes | settings.manage | — |
| POST, PUT, PATCH | `/api/v1/retention/set` 🔄 | — | Yes | settings.manage | — |
| GET | `/api/v1/feature-flags/list` 🔄 | — | Yes | feature_flag.manage | — |
| PATCH, PUT | `/api/v1/feature-flags/update/{public_id}` | — | Yes | feature_flag.manage | — |
| GET | `/api/v1/organization/list` 🔄 | — | Yes | organization.manage | — |
| POST | `/api/v1/organization/create` 🔄 | — | Yes | organization.manage | — |
| GET | `/api/v1/organization/get/{public_id}` | — | Yes | organization.manage | — |
| PATCH, PUT | `/api/v1/organization/update/{public_id}` | — | Yes | organization.manage | — |
| DELETE | `/api/v1/organization/delete/{public_id}` | — | Yes | organization.manage | — |
| GET | `/api/v1/status/list` 🔄 | — | Yes | task.manage | — |
| POST | `/api/v1/status/create` 🔄 | — | Yes | task.manage | — |
| GET | `/api/v1/status/get/{public_id}` | — | Yes | task.manage | — |
| PATCH, PUT | `/api/v1/status/update/{public_id}` | — | Yes | task.manage | — |
| DELETE | `/api/v1/status/delete/{public_id}` | — | Yes | task.manage | — |
| POST | `/api/v1/status/remap-delete/{public_id}` | — | Yes | task.manage | — |
| GET | `/api/v1/admin/role-matrix/get` 🔄 | — | Yes | role.manage | — |
| POST, PUT, PATCH | `/api/v1/admin/role-matrix/set` 🔄 | — | Yes | role.manage | — |
| GET | `/api/v1/admin/widget/summary` 🔄 | — | Yes | logs.view | — |
| GET | `/api/v1/admin/widget/system` 🔄 | — | Yes | logs.view | — |
| GET | `/api/v1/api-client/list` 🔄 | — | Yes | api_client.view | — |
| POST | `/api/v1/api-client/create` 🔄 | — | Yes | api_client.manage | — |
| GET | `/api/v1/api-client/get/{public_id}` | — | Yes | api_client.view | — |
| PATCH, PUT, POST | `/api/v1/api-client/update/{public_id}` | — | Yes | api_client.manage | — |
| DELETE, POST | `/api/v1/api-client/delete/{public_id}` | — | Yes | api_client.manage | — |
| GET | `/api/v1/api-client/keys/{public_id}` | — | Yes | api_client.view | — |
| POST | `/api/v1/api-client/key/issue/{public_id}` | — | Yes | api_client.manage | — |
| POST | `/api/v1/api-client/key/rotate/{public_id}` | — | Yes | api_client.manage | — |
| POST, DELETE | `/api/v1/api-client/key/revoke/{public_id}` | — | Yes | api_client.manage | — |
| GET | `/api/v1/api-client/key/usage/{public_id}` | — | Yes | api_client.view | — |
| GET | `/api/v1/ops/system/get` 🔄 | — | Yes | logs.view | — |
| GET | `/api/v1/ops/metrics/get` 🔄 | — | Yes | logs.view | — |
| POST | `/api/v1/ops/jobs/run-now` 🔄 | Run queued jobs | Yes | logs.view | Root only. Also runs up to five workspace-scoped module jobs within an eight-second batch budget; response includes `module_jobs` counts (`processed`, `completed`, `retrying`, `failed`, `paused`). |
| POST | `/api/v1/telemetry/frontend-event/create` 🔄 | — | Yes |  | — |
| GET | `/api/v1/webhook/list` 🔄 | — | Yes | webhook.manage | — |
| POST | `/api/v1/webhook/create` 🔄 | — | Yes | webhook.manage | — |
| PATCH, PUT, POST | `/api/v1/webhook/update/{public_id}` | — | Yes | webhook.manage | — |
| DELETE, POST | `/api/v1/webhook/delete/{public_id}` | — | Yes | webhook.manage | — |
| GET | `/api/v1/webhook/deliveries` 🔄 | — | Yes | webhook.manage | — |
| GET | `/api/v1/webhook/deliveries/{public_id}` | — | Yes | webhook.manage | — |
| POST | `/api/v1/webhook/test/{public_id}` | — | Yes | webhook.manage | — |
| GET | `/api/v1/priority/list` 🔄 | — | Yes | task.manage | — |
| POST | `/api/v1/priority/create` 🔄 | — | Yes | task.manage | — |
| GET | `/api/v1/priority/get/{public_id}` | — | Yes | task.manage | — |
| PATCH, PUT | `/api/v1/priority/update/{public_id}` | — | Yes | task.manage | — |
| DELETE | `/api/v1/priority/delete/{public_id}` | — | Yes | task.manage | — |
| GET | `/api/v1/tag/list` 🔄 | — | Yes | task.manage | — |
| POST | `/api/v1/tag/create` 🔄 | — | Yes | task.manage | — |
| GET | `/api/v1/tag/get/{public_id}` | — | Yes | task.manage | — |
| PATCH, PUT | `/api/v1/tag/update/{public_id}` | — | Yes | task.manage | — |
| DELETE | `/api/v1/tag/delete/{public_id}` | — | Yes | task.manage | — |
| GET | `/api/v1/milestone/list` 🔄 | — | Yes | project.manage | — |
| POST | `/api/v1/milestone/create` 🔄 | — | Yes | project.manage | — |
| GET | `/api/v1/milestone/get/{public_id}` | — | Yes | project.manage | — |
| PATCH, PUT | `/api/v1/milestone/update/{public_id}` | — | Yes | project.manage | — |
| DELETE | `/api/v1/milestone/delete/{public_id}` | — | Yes | project.manage | — |
| GET | `/api/v1/dependency/list` 🔄 | — | Yes | task.manage | — |
| POST | `/api/v1/dependency/create` 🔄 | — | Yes | task.manage | — |
| DELETE | `/api/v1/dependency/delete/{public_id}` | — | Yes | task.manage | — |
| GET | `/api/v1/subtask/get/{public_id}` | — | Yes | task.manage | — |
| PATCH, PUT | `/api/v1/subtask/update/{public_id}` | — | Yes | task.manage | — |
| DELETE | `/api/v1/subtask/delete/{public_id}` | — | Yes | task.manage | — |
| GET | `/api/v1/checklist/get/{public_id}` | — | Yes | task.manage | — |
| PATCH, PUT | `/api/v1/checklist/update/{public_id}` | — | Yes | task.manage | — |
| DELETE | `/api/v1/checklist/delete/{public_id}` | — | Yes | task.manage | — |
| GET | `/api/v1/checklist/items/{public_id}` | — | Yes | task.manage | — |
| POST | `/api/v1/checklist/item/add/{public_id}` | — | Yes | task.manage | — |
| GET | `/api/v1/checklist/item/get/{public_id}` | — | Yes | task.manage | — |
| PATCH, PUT | `/api/v1/checklist/item/update/{public_id}` | — | Yes | task.manage | — |
| DELETE | `/api/v1/checklist/item/delete/{public_id}` | — | Yes | task.manage | — |
| GET | `/api/v1/user/list` 🔄 | — | Yes | user.view | — |
| GET | `/api/v1/user/get/{public_id}` | — | Yes | user.view | — |
| POST | `/api/v1/user/create` 🔄 | — | Yes | user.manage | — |
| PATCH, PUT | `/api/v1/user/update/{public_id}` | — | Yes | user.manage | — |
| DELETE | `/api/v1/user/delete/{public_id}` | — | Yes | user.manage | — |
| GET | `/api/v1/user/tokens/{public_id}` | — | Yes | user.view | — |
| POST | `/api/v1/user/tokens/rotate/{public_id}` | — | Yes | user.manage | — |
| GET | `/api/v1/user/activity/{public_id}` | — | Yes | user.view | — |
| GET | `/api/v1/role/list` 🔄 | — | Yes | role.view | — |
| POST | `/api/v1/role/create` 🔄 | — | Yes | role.manage | — |
| PATCH, PUT | `/api/v1/role/update/{public_id}` | — | Yes | role.manage | — |
| DELETE | `/api/v1/role/delete/{public_id}` | — | Yes | role.manage | — |
| GET | `/api/v1/permission/list` 🔄 | — | Yes | role.view | — |
| GET | `/api/v1/logs/audit/list` 🔄 | — | Yes | logs.view | — |
| GET | `/api/v1/audit/get-list` 🔄 | — | Yes | logs.view | — |
| GET | `/api/v1/audit/by-user/{public_id}` | — | Yes | logs.view | — |
| GET | `/api/v1/audit/by-entity/{entity_type}/{public_id}` | — | Yes | logs.view | — |
| GET | `/api/v1/team/list` 🔄 | — | Yes | team.manage | — |
| POST | `/api/v1/team/create` 🔄 | — | Yes | team.manage | — |
| GET | `/api/v1/team/get/{public_id}` | — | Yes | team.manage | — |
| PATCH, PUT | `/api/v1/team/update/{public_id}` | — | Yes | team.manage | — |
| DELETE | `/api/v1/team/delete/{public_id}` | — | Yes | team.manage | — |
| GET | `/api/v1/department/list` 🔄 | — | Yes | department.manage | — |
| POST | `/api/v1/department/create` 🔄 | — | Yes | department.manage | — |
| GET | `/api/v1/department/get/{public_id}` | — | Yes | department.manage | — |
| PATCH, PUT | `/api/v1/department/update/{public_id}` | — | Yes | department.manage | — |
| DELETE | `/api/v1/department/delete/{public_id}` | — | Yes | department.manage | — |
| GET | `/api/v1/company/list` 🔄 | — | Yes | company.manage | — |
| POST | `/api/v1/company/create` 🔄 | — | Yes | company.manage | — |
| GET | `/api/v1/company/get/{public_id}` | — | Yes | company.manage | — |
| PATCH, PUT | `/api/v1/company/update/{public_id}` | — | Yes | company.manage | — |
| DELETE | `/api/v1/company/delete/{public_id}` | — | Yes | company.manage | — |
| GET | `/api/v1/client/list` 🔄 | — | Yes | client.manage | — |
| POST | `/api/v1/client/create` 🔄 | — | Yes | client.manage | — |
| GET | `/api/v1/client/get/{public_id}` | — | Yes | client.manage | — |
| PATCH, PUT | `/api/v1/client/update/{public_id}` | — | Yes | client.manage | — |
| DELETE | `/api/v1/client/delete/{public_id}` | — | Yes | client.manage | — |
| GET | `/api/v1/client/cabinet/projects` 🔄 | — | Yes | client.manage | — |
| GET | `/api/v1/client/cabinet/project/{public_id}` | — | Yes | client.manage | — |
| GET | `/api/v1/client/cabinet/project/{public_id}/tasks` | — | Yes | client.manage | — |
| GET | `/api/v1/contact/list` 🔄 | — | Yes | contact.manage | — |
| POST | `/api/v1/contact/create` 🔄 | — | Yes | contact.manage | — |
| GET | `/api/v1/contact/get/{public_id}` | — | Yes | contact.manage | — |
| PATCH, PUT | `/api/v1/contact/update/{public_id}` | — | Yes | contact.manage | — |
| DELETE | `/api/v1/contact/delete/{public_id}` | — | Yes | contact.manage | — |
| GET | `/api/v1/profile/get` 🔄 | — | Yes |  | — |
| PATCH, PUT, POST | `/api/v1/profile/update` 🔄 | — | Yes |  | — |
| GET | `/api/v1/profile/preferences/get` 🔄 | — | Yes |  | — |
| PATCH, PUT, POST | `/api/v1/profile/preferences/set` 🔄 | — | Yes |  | — |
| POST | `/api/v1/profile/password/change` 🔄 | — | Yes |  | — |
| GET | `/api/v1/ideas/{public_id}/analysis/status` | — | Yes | idea.read | Analysis job status; each running step includes `is_stale` when its worker lease has expired |
| POST | `/api/v1/ideas/queue/run-worker` | — | Yes | idea.manage | Run queued idea analysis worker |
| POST | `/api/v1/ideas/{public_id}/analysis/run-async` | — | Yes | idea.manage | Start asynchronous idea analysis |
| POST | `/api/v1/ideas/{public_id}/analysis/run-worker` | — | Yes | idea.manage | Run idea analysis worker |

## 集群协作、安全与诊断接口

| 方法 | 路径 | Auth | 权限 | 说明 |
|---|---|---|---|---|
| GET | `/api/v1/api-clients/{public_id}/effective-access` | Yes | `api_client.view` | 在当前组织范围内只读返回 API 客户端的 `scopes`、`capabilities`（`is_read_only`、`can_delete`、`can_manage_roles`、`can_read_finance`、`can_coordinate_swarm`）及各 MCP 配置集可用工具数；不返回 `plain_key` 或 `key_hash`。 |
| POST | `/api/v1/tasks/{public_id}/description-patch` | Yes | `task.manage` | 原子更新任务描述（`mode: "patch"` 精确一次 `{search, replace}` 或 `mode: "append_section"` 追加 `{heading, body}`），上限 100 KiB。目标缺失或有歧义时返回 `422`。 |
| GET | `/api/v1/projects/{public_id}/knowledge-bundle` | Yes | `project.manage`, `project.view` | 导出脱敏的项目知识 JSON 包（`bundle_version: 1`），包含 `project_lessons`、项目级 `agent_memory` 与 `swarm_decisions`（每类最多 100 条）。 |
| POST | `/api/v1/projects/{public_id}/knowledge-bundle/import` | Yes | `project.manage` | 幂等导入知识包（上限 512 KiB、每类最多 100 条），按组织与标题/键去重。 |

- `GET /api/v1/ops/system`（仅 root）新增 `storage_health`（`locks`、`webhook_dedup`、`temp`、`logs` 的可写布尔值，不泄露路径）与 `swarm_table_health`。
- `GET /api/v1/swarm/{run_id}/sync` 支持 `ETag` / `If-None-Match` → `304 Not Modified`。
