# TropaTT CRM — API Documentation

[Compatibility and upgrade guide](../docs_api/compatibility.md) · [HTTP operations](../docs_api/contracts.md) · [MCP actions](../docs_mcp/contracts.md)

Use `focus` for eight task tools before permission filtering. New web installations enable `agent-hardened`. Check versions and approvals per operation, including profile updates, subtasks, sticky notes and rates. A second administrator enables edited playbooks. Metrics support `format=prometheus` and `format=otlp`. The client plans and reviews the steps executed by cron.

Complete reference for the TropaTT self-hosted CRM REST API: base URL, authentication, RBAC permissions, common conventions, and the full endpoint registry.

**Language:** [Русский](api_ru.md) · **English** · [中文](api_zh.md)

> Last updated: 2026-12-18. Source of truth: `upload/api/config/routes.php` and module route files.
>
> **Route inventory (2026-12-18):** Core API: 1069 route entries (1224 method×route operations; 1208 generated OpenAPI operations plus 16 explicit internal exclusions). Web: 80 named routes plus the empty default key. Legacy CRUD aliases are marked 🔄 and documented where relevant.

## Overview

TropaTT exposes a versioned JSON REST API. Protected routes enforce server-side access checks. Use Bearer authentication for integrations or a supported browser session.

### Base URL

```
https://{host}/api/v1/
```

### Versioning

All primary endpoints start with `/api/v1/`. Some internal endpoints have no version prefix:

- `/install/*` — browser installer
- `/internal/migration/*` — migrations

### Data formats

| Format | Usage |
|--------|-------|
| `application/json` | Main request/response format |
| `multipart/form-data` | File uploads |
| Server-Sent Events | Real-time updates (`/api/v1/events/stream`) |
| JSON-RPC | MCP endpoint (`/api/v1/mcp`) |

## Authentication

### Bearer token

Pass the access token in the `Authorization` header:

```
Authorization: Bearer <token>
```

The browser sends the `crm_api_session` cookie by default. Cookie-authenticated POST, PUT, PATCH and DELETE requests also require `X-CSRF-Token`.

### Public endpoints (no auth)

`GET /api/v1/version`, `POST /api/v1/auth/login`, `POST /api/v1/security/password-reset`, `POST /api/v1/security/password-reset/confirm`, `POST /api/v1/security/invitations/accept`, and installer endpoints.

### OAuth 2.1 for MCP clients

| Method | Endpoint | Purpose | Auth |
|--------|----------|---------|------|
| GET | `/.well-known/oauth-protected-resource` | Protected Resource Metadata (RFC 9728) | No |
| GET | `/.well-known/oauth-authorization-server` | Authorization Server Metadata (RFC 8414) | No |
| POST | `/api/index.php?route=oauth/register` | Dynamic public-client registration (PKCE, rate-limited) | No |
| POST | `/api/index.php?route=oauth/token` | Authorization Code + PKCE S256 exchange / refresh rotation | Client ID + PKCE |
| POST | `/api/index.php?route=oauth/revoke` | Revoke access or refresh token | Client ID optional |

Consent UI: `GET/POST /web/index.php?route=oauth-authorize` (requires a logged-in CRM session and CSRF token). Scopes are CRM permission codes from `scopes_supported`; OAuth tokens are scope-restricted, never root, accepted only on `/api/v1/mcp`, and stored hashed. Static bearer tokens and `apk_` API keys remain supported.

### RBAC permissions

Each protected endpoint declares required permissions (for example `task.manage`, `user.view`). A valid token without the required permission returns `403`, an invalid or missing token returns `401`.

| Group | Permission keys |
|-------|-----------------|
| Users | `user.view`, `user.manage` |
| Roles | `role.view`, `role.manage` |
| Teams & departments | `team.manage`, `department.manage` |
| Projects | `project.manage`, `project.view` |
| Specifications | `spec.view`, `spec.manage` |
| Tasks | `task.manage`, `task.view` |
| Clients & companies | `client.manage`, `client.view`, `company.manage`, `contact.manage`, `counterparty.manage` |
| Organizations | `organization.manage` |
| Knowledge | `knowledge.view`, `knowledge.create`, `knowledge.edit`, `knowledge.delete`, `knowledge.publish`, `knowledge.comment`, `knowledge.manage`, `knowledge.analytics_view`, `knowledge.template_manage`, `knowledge.permission_manage`, `knowledge.admin`, `knowledge.import` |
| Settings | `settings.manage`, `settings.view` |
| Feature flags | `feature_flag.manage` |
| Webhooks | `webhook.manage` |
| Logs | `logs.view` |
| AI | `ai.use`, `ai.admin`, `ai.view_cron_results`, `ai.manage_cron_jobs` |
| Worklogs | `worklog.view`, `worklog.manage` |
| Finance | `finance.ratecard.manage`, `finance.rate.manage`, `finance.rate.view_own_payout` |
| Import / export | `import.manage`, `export.manage` |
| Approvals | `approval.manage` |
| Recycle bin | `recycle_bin.manage` |
| API clients | `api_client.view`, `api_client.manage` |
| Intake | `intake.view`, `intake.create`, `intake.manage`, `intake.delete`, `intake.accept` |
| Ideas | `idea.view`, `idea.manage` |
| Chat | `chat.use` |

## Common conventions

### Headers

| Header | Required | Description |
|--------|:---:|-------------|
| `Authorization` | Bearer authentication | `Bearer <token>` |
| `Content-Type` | POST/PUT/PATCH | `application/json` or `multipart/form-data` |
| `Accept` | No | `application/json` (default) |
| `X-CSRF-Token` | Cookie auth | CSRF token |
| `X-Request-Id` | No | Request ID for tracing |
| `X-Correlation-Id` | No | Correlation ID |
| `X-Idempotency-Key` | No | Idempotency key (replay protection) |
| `X-Hub-Signature-256` | Inbound / Webhooks | HMAC-SHA256 signature for inbound webhooks and e-commerce connectors (`sha256=<hex>`) |
| `X-Webhook-Signature` | Outbound webhooks | HMAC-SHA256 signature delivered on outbound events |
| `X-Webhook-Event` | Outbound webhooks | Event type (e.g. `task.created`, `order.updated`) |
| `X-Webhook-Timestamp` | Outbound webhooks | ISO 8601 UTC timestamp of delivery |
| `X-Locale` | No | Locale: `ru-ru` or `en-gb` |

### Success response (2xx)

```json
{
  "success": true,
  "data": { },
  "meta": { "cursor": "next_cursor_string", "has_more": true }
}
```

### Error response (4xx/5xx)

```json
{
  "success": false,
  "error": { "code": "ERROR_CODE", "message": "Human-readable description" }
}
```

### Validation error (422)

```json
{
  "success": false,
  "error": {
    "code": "VALIDATION_ERROR",
    "message": "Validation failed",
    "errors": { "field_name": ["Error message"] }
  }
}
```

### HTTP status codes

| Status | Usage |
|--------|-------|
| 200 | Successful GET/PATCH/PUT/DELETE |
| 201 | Successful POST (created) |
| 204 | Successful DELETE without body |
| 400 | Bad request / invalid JSON |
| 401 | Unauthorized / invalid token |
| 403 | Forbidden (insufficient permissions) |
| 404 | Resource not found |
| 409 | Conflict |
| 422 | Validation error |
| 429 | Rate limit exceeded |
| 500 | Internal server error |

### Pagination

Cursor-based: use the `cursor` query parameter and `limit`, read `meta.cursor` and `meta.has_more` from the response.

### Identifiers

All IDs are ULIDs (26 characters). `row_version` is an integer used for optimistic locking on updates.

### Idempotency

The `X-Idempotency-Key` header prevents duplicate operations and provides replay protection across state mutations. The stored record is bound to the actor, the active workspace, the route and a hash of the exact request body:

- An identical retry (same actor, workspace, route, key and body) replays the original response with `meta.idempotency_replayed: true`.
- The same key with a different body returns `409` (`IDEMPOTENCY_PAYLOAD_MISMATCH`).
- The same key while the original request is still executing returns `409` (`IDEMPOTENCY_IN_PROGRESS`) with `meta.retry_after` in seconds; retry after that window. A claim abandoned by a crashed request is taken over automatically after 120 seconds.
- A key issued in another workspace never replays across workspaces (`IDEMPOTENCY_ORG_MISMATCH` as a defence-in-depth guard).
- Completed records are retained for 7 days and then removed automatically.

### Optimistic Concurrency Control (STORM)

Mutations on versioned core entities (`tasks`, `projects`, `intake items`, `knowledge spaces/pages`, `specifications/change proposals`, `clients`, `counterparties`, `companies`, `contacts`, `users`, `teams`/`departments`, task `comments`, `organizations`, `recurring_rules`, saved views (`views`), `ideas`, `calendar_events`, `milestones`, `work_logs`, `chat_messages`, `webhook_subscriptions`, `automation_rules`, `custom_fields`, moderated project lessons (`project_lessons`), agent experience episodes (`agent_experience`) and custom MCP playbooks (`agent_playbooks`)) support optimistic concurrency control via the integer field `row_version` (entity-specific conflict codes are used by some modules, e.g. `SPEC_VERSION_CONFLICT`, `EXPERIENCE_VERSION_CONFLICT`, `LESSON_VERSION_CONFLICT`, `PLAYBOOK_VERSION_CONFLICT`):
- When retrieving an entity, note its current `row_version` (also returned in response `meta.row_version`).
- When submitting `PATCH` or `PUT`, supply `row_version`, its alias `expected_row_version`, or the HTTP header `If-Match: "3"` (weak `W/"3"` is accepted).
- Invalid/mismatched preconditions return `400 INVALID_ROW_VERSION`. If another actor modified the entity concurrently, the API returns `409 ROW_VERSION_CONFLICT` (specifications: `409 SPEC_VERSION_CONFLICT`) with `meta.current_row_version`.
- **API-key authenticated mutations require a row-version precondition by default**; omitting it returns `428 ROW_VERSION_REQUIRED` with `meta.required`. Cookie-authenticated web UI requests keep the precondition optional. The strict API-key requirement is mandatory and cannot be disabled by environment variables (legacy `CRM_REST_REQUIRE_ROW_VERSION` values are ignored).

### Task Status Aliasing and Fast Filters

To eliminate enum friction across external systems, AI agents, and frontend clients:
- **Bidirectional status aliasing**: `todo` $\leftrightarrow$ `new`, `done` $\leftrightarrow$ `completed`, `canceled` $\leftrightarrow$ `cancelled`. Querying `status=todo` matches both `todo` and `new` records transparently.
- **Assignee field aliasing**: `assignee_user_public_id` — the name the responses and this document use — is accepted as a synonym of `assignee_user_id` on `POST /api/v1/tasks` and `PATCH /api/v1/tasks/{public_id}`. An explicit `assignee_user_id` wins; `assignee_user_id: null` still unassigns. A reference that names nobody is answered with `404 ASSIGNEE_NOT_FOUND` instead of being ignored, so a task can no longer be created unassigned by accident (see CHANGELOG, PRJ-434).
- **Agent lease context on task updates**: `PATCH /api/v1/tasks/{public_id}` may accept `agent_lease_context: {agent_id, run_id, token, generation}`. Supply only the active lease context for that task, obtained through `crm_agent_lease`; actor and workspace are always derived from the authenticated request. Never persist or log `token`. An active lease owned by someone else or a stale generation returns `409 TASK_LEASED` / `409 TASK_LEASE_OWNERSHIP_LOST`; regular human edits remain allowed when no active lease exists.
- **Fast activity filters**:
  - `hide_done=1`: Excludes finished, canceled, and archived tasks (`done`, `completed`, `canceled`, `cancelled`, `archived`).
  - `active_only=1`: Equivalent alias to `hide_done=1`.
  - `exclude_statuses=done,archived`: Comma-separated exclusion list with automatic alias expansion.
  - `include_archived_projects=1`: Includes tasks that belong to archived projects. They are **hidden by default**, so `GET /tasks?hide_done=1` returns exactly the same set as the dashboard KPI «Активные задачи» / `overdue_tasks` (a behaviour change — see CHANGELOG). Tasks without a project are always visible, and `archived=1` (the archive view) is never narrowed.
  - `include_ancestors=1`: When combined with a `status` filter, also returns parent tasks of matching children even if the parents have a different status. Intended for the hierarchy/tree view so that the tree structure is preserved during status filtering. Only **visible** children count — a soft-deleted subtask, an archived one or one living in an archived project never pulls its parent into the list — and the `exclude_statuses` / `hide_done` filter is relaxed for ancestor rows only, so a completed task is returned solely as the tree frame of a matching child, never as a standalone row.
  - `hierarchy=1`: Enables pagination by complete root groups. `limit` is the number of root groups per page and the response contains every accessible descendant in those groups. Active filters retain accessible ancestor paths; `meta.hierarchy` reports group, match and returned-item counts. Cursor pagination is replaced by offset pagination in this mode.

### A2A Agent Card Manifest

- RFC 8615 A2A protocol discovery cards are publicly accessible at:
  - `GET /.well-known/agent-card.json`
  - `GET /api/v1/agent-card`
- Provides machine-readable agent capabilities, MCP endpoints, and supported authentication schemes without authentication.

## OpenAPI and MCP

- **OpenAPI specification** — a machine-readable spec is served by the running installation at `GET /api/v1/docs/openapi`.
- **MCP (Model Context Protocol)** — the CRM exposes a JSON-RPC MCP endpoint at `POST /api/v1/mcp` for AI agents. See the MCP documentation in the repository.

## Endpoint reference

> **Note:** many endpoints have two URL variants — a RESTful path (`/api/v1/resources`) and an alias (`/api/v1/resource/list`, `/api/v1/resource/create`). Aliases are marked with `🔄`.

### Install & Migration

| Method | Endpoint | Description | Auth | Permissions | Notes |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/install/status` | Installation status | No | — | Check whether CRM is installed |
| GET, POST | `/install/check` | Check DB connection | No | — | Connection parameter validation |
| POST | `/install/setup` | Start installation | No | — | Create tables, root user |
| GET | `/internal/migration/status` | Migration status | Yes | `settings.manage` | Current migration state |
| POST | `/internal/migration/up` | Apply migrations | Yes | `settings.manage` | Run pending migrations |
| GET | `/internal/migration/dry-run` | Dry-run migrations | Yes | `settings.manage` | Preview changes |
| GET | `/internal/migration/rollback-check` | Check rollback | Yes | `settings.manage` | Check rollback availability |

### Health & Version

| Method | Endpoint | Description | Auth | Permissions | Notes |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/health/status` | Basic health check | Yes | — | Service status |
| GET | `/api/v1/health/deep` | Deep health check | Yes (root-only) | — | Check DB, cache, AI, agent config health |
| GET | `/api/v1/health/agent-config` | Agent configuration health check | Yes | `settings.manage` | Safe report: root MCP policy, strict preconditions, outbound/export approvals, mutation contract, active API-key scoping; no secrets |
| GET | `/api/v1/version` | CRM version (public) | No | — | Current version without auth; includes a `documentation` object with links to the API/MCP/Modules docs |
| GET | `/api/v1/languages` | Public languages list | No | — | List of enabled locales with display names |
| GET | `/api/v1/agent-card` | A2A Agent Card manifest | No | — | RFC 8615 A2A protocol discovery card |
| POST | `/api/v1/mcp` | Model Context Protocol | Yes (delegated per-tool RBAC) | — | JSON-RPC for AI agents |

### Core Update

| Method | Endpoint | Description | Auth | Permissions | Notes |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/core/version` | Core version | Yes | `settings.manage` | Detailed version information |
| GET | `/api/v1/core/updates/status` | Update status | Yes | `settings.manage` | Available updates |
| POST | `/api/v1/core/updates/check` | Check updates | Yes | `settings.manage` | Request to check for new versions |
| GET | `/api/v1/core/updates/changes` | List changes | Yes | `settings.manage` | Changelog between versions |
| POST | `/api/v1/core/updates/preflight` | Preflight check | Yes | `settings.manage` | Update readiness check |
| POST | `/api/v1/core/updates/session` | Update session | Yes | `settings.manage` | Create update session |
| GET | `/api/v1/core/updates/history` | Update history | Yes | `settings.manage` | Past updates log |
| GET | `/api/v1/core/updates/log/{job_id}` | Update log | Yes | `settings.manage` | Details of a specific update |
| POST | `/api/v1/core/updates/recovery-key` | Recovery key | Yes | `settings.manage` | Issue a recovery key for an update session |

### Auth

| Method | Endpoint | Description | Auth | Permissions | Notes |
|-------|----------|------------|:---:|-------------|----------|
| POST | `/api/v1/auth/login` | Log in | No | — | Authentication, token issuance |
| POST | `/api/v1/auth/logout` | Log out | Yes | — | Session termination |
| GET | `/api/v1/auth/me` | Current user | Yes | — | Authenticated user data |
| GET | `/api/v1/auth/menu` | User menu | Yes | — | Menu structure for a role |
| GET | `/api/v1/auth/menu/preferences` | Menu preferences | Yes | — | Item visibility settings |
| PUT, PATCH | `/api/v1/auth/menu/preferences` | Save menu preferences | Yes | — | Update visibility settings |
| GET | `/api/v1/roles/{public_id}/menu-template` | Role menu template | Yes | `role.manage` | Menu template for a role |
| PUT, PATCH | `/api/v1/roles/{public_id}/menu-template` | Save role menu template | Yes | `role.manage` | Update template. Optional strict mode hides items absent from the role template. Send strict: true with items. Existing templates retain their previous behavior. |
| GET | `/api/v1/teams/{public_id}/menu-template` | Team menu template | Yes | `team.manage` | Menu template for a team |
| PUT, PATCH | `/api/v1/teams/{public_id}/menu-template` | Save team menu template | Yes | `team.manage` | Update template |
| GET | `/api/v1/users/{public_id}/menu-preferences` | User menu preferences (admin) | Yes | `user.manage` | Admin management |
| PUT, PATCH | `/api/v1/users/{public_id}/menu-preferences` | Save user menu preferences (admin) | Yes | `user.manage` | Admin management |

### App

| Method | Endpoint | Description | Auth | Permissions | Notes |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/app/capabilities` | Capabilities manifest | Yes | — | Mobile client bootstrap: actor, workspace, permissions, protocol contract (idempotency, row_version, workspace header); External guests allowed |

### Telemetry

| Method | Endpoint | Description | Auth | Permissions | Notes |
|-------|----------|------------|:---:|-------------|----------|
| POST | `/api/v1/telemetry/frontend-event` | Frontend event | Yes | — | External guests allowed |
| POST | `/api/v1/telemetry/csp-report` | CSP report | No | — | Content Security Policy violations |
| POST | `/api/v1/telemetry/login-debug` | Login debug log | Yes | `logs.view` | Login debug information |

### Users

| Method | Endpoint | Description | Auth | Permissions | Notes |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/users` 🔄 | List users | Yes | `user.view` | Cursor-based pagination |
| POST | `/api/v1/users` 🔄 | Create user | Yes | `user.manage` | — |
| GET | `/api/v1/users/{public_id}` 🔄 | user details | Yes | `user.view` | — |
| PATCH, PUT | `/api/v1/users/{public_id}` 🔄 | Update user | Yes | `user.manage` | Optimistic locking (`row_version`); API-key callers require a precondition |
| DELETE | `/api/v1/users/{public_id}` 🔄 | Deactivate user | Yes | `user.manage` | Soft-delete |
| GET | `/api/v1/users/{public_id}/tokens` 🔄 | User tokens | Yes | `user.view` | — |
| GET | `/api/v1/users/{public_id}/avatar` | User avatar image | Yes | — | Binary; any authenticated user may read it |
| POST | `/api/v1/users/{public_id}/tokens/rotate` 🔄 | Rotate token | Yes | `user.manage` | — |
| DELETE | `/api/v1/users/{public_id}/tokens` 🔄 | Revoke token | Yes | `user.manage` | — |
| GET | `/api/v1/users/{public_id}/activity` 🔄 | User activity | Yes | `user.view` | Activity feed |

### Roles

| Method | Endpoint | Description | Auth | Permissions | Notes |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/roles` 🔄 | List roles | Yes | `role.view` | — |
| POST | `/api/v1/roles` 🔄 | Create role | Yes | `role.manage` | Root only. Requires `code` (unique slug), `title`. Optional: `permission_codes` (array) |
| PATCH, PUT | `/api/v1/roles/{public_id}` 🔄 | Update role | Yes | `role.manage` | Root only |
| DELETE | `/api/v1/roles/{public_id}` 🔄 | Delete role | Yes | `role.manage` | Root only |

### Permissions

| Method | Endpoint | Description | Auth | Permissions | Notes |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/permissions` 🔄 | All system permissions | Yes | `role.view` | Reference |
| GET | `/api/v1/roles/{public_id}/permissions` 🔄 | Role permissions | Yes | `role.view` | — |
| PUT, PATCH | `/api/v1/roles/{public_id}/permissions` 🔄 | Assign role permissions | Yes | `role.manage` | Root only |
| GET | `/api/v1/admin/role-matrix` 🔄 | Role matrix | Yes | `role.manage` | — |
| PUT, PATCH | `/api/v1/admin/role-matrix` 🔄 | Update role matrix | Yes | `role.manage` | Root only |

### API Clients

| Method | Endpoint | Description | Auth | Permissions | Notes |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/api-clients` 🔄 | List API clients | Yes | `api_client.view` | Each item: `keys_count`, `active_keys_count` |
| GET | `/api/v1/api-clients/options` | Permission catalog + grantable codes for the admin UI | Yes | `api_client.view` | `catalog` (all permission codes), `grantable_codes` (what the actor may grant) |
| POST | `/api/v1/api-clients` 🔄 | Create API client | Yes | `api_client.manage` | Auto-issues the first key (`api_key` + `plain_key`, shown once). Body: `title`, `is_active`, optional `scopes` (array of permission codes), `full_access` (explicit unrestricted opt-in; default false), `key_name`, `key_expires_at`. Without `scopes` the read-only preset scoped to the creator is stored |
| GET | `/api/v1/api-clients/{public_id}` 🔄 | API client details | Yes | `api_client.view` | — |
| PATCH, PUT | `/api/v1/api-clients/{public_id}` 🔄 | Update API client | Yes | `api_client.manage` | `title`, `is_active`, `scopes`, `full_access` (explicit unrestricted opt-in) |
| DELETE | `/api/v1/api-clients/{public_id}` 🔄 | Delete API client | Yes | `api_client.manage` | Body `revoke_keys: true` revokes all issued keys first |
| GET | `/api/v1/api-clients/{public_id}/keys` 🔄 | List client keys | Yes | `api_client.view` | Keys carry `name`, `scopes`, `expires_at`, `revoked_at` |
| POST | `/api/v1/api-clients/{public_id}/keys` 🔄 | Issue key | Yes | `api_client.manage` | Body: `name`, optional `scopes` (array), `full_access` (explicit unrestricted opt-in; default false), `expires_at`, optional immutable `bound_resource_type` (`project` \| `task`) + `bound_resource_public_id`. Returns `plain_key` exactly once |
| POST | `/api/v1/api-keys/{public_id}/rotate` 🔄 | Rotate key | Yes | `api_client.manage` | Revokes the old key and returns a new `plain_key` |
| POST, DELETE | `/api/v1/api-keys/{public_id}/revoke` 🔄 | Revoke key | Yes | `api_client.manage` | One-way: revoked keys cannot be re-enabled |
| GET | `/api/v1/api-keys/{public_id}/usage` 🔄 | Key usage | Yes | `api_client.view` | — |

**Scope model:** a client and each of its keys store an optional `scopes` allow-list of permission codes. Empty = full access (the key inherits the bound account's own permissions at every request). Explicit scopes are always intersected with the creating account's rights and (for keys) with the owning client's scope set — a key can only ever narrow the rights of the account that issued it, never exceed them. Scope-restricted keys authenticate with `is_root = false` and a bounded `permission_codes` list; an empty intersection denies everything (no fallback to role codes).

### Teams & Departments

| Method | Endpoint | Description | Auth | Permissions | Notes |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/teams` 🔄 | List teams | Yes | `team.manage` | — |
| POST | `/api/v1/teams` 🔄 | Create team | Yes | `team.manage` | — |
| GET | `/api/v1/teams/{public_id}` 🔄 | team details | Yes | `team.manage` | — |
| PATCH, PUT | `/api/v1/teams/{public_id}` 🔄 | Update team | Yes | `team.manage` | Optimistic locking (`row_version`); API-key callers require a precondition |
| DELETE | `/api/v1/teams/{public_id}` 🔄 | Delete team | Yes | `team.manage` | — |
| GET | `/api/v1/departments` 🔄 | List departments | Yes | `department.manage` | — |
| POST | `/api/v1/departments` 🔄 | Create department | Yes | `department.manage` | — |
| GET | `/api/v1/departments/{public_id}` 🔄 | department details | Yes | `department.manage` | — |
| PATCH, PUT | `/api/v1/departments/{public_id}` 🔄 | Update department | Yes | `department.manage` | Optimistic locking (`row_version`) |
| DELETE | `/api/v1/departments/{public_id}` 🔄 | Delete department | Yes | `department.manage` | — |

### Companies, Clients, Contacts, Counterparties

| Method | Endpoint | Description | Auth | Permissions | Notes |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/companies` 🔄 | List companies | Yes | `company.manage` | — |
| POST | `/api/v1/companies` 🔄 | Create company | Yes | `company.manage` | — |
| GET | `/api/v1/companies/{public_id}` 🔄 | company details | Yes | `company.manage` | — |
| PATCH, PUT | `/api/v1/companies/{public_id}` 🔄 | Update company | Yes | `company.manage` | — |
| DELETE | `/api/v1/companies/{public_id}` 🔄 | Delete company | Yes | `company.manage` | — |
| GET | `/api/v1/clients` 🔄 | List clients | Yes | `client.manage | client.view` | — |
| POST | `/api/v1/clients` 🔄 | Create client | Yes | `client.manage` | — |
| GET | `/api/v1/clients/{public_id}` 🔄 | client details | Yes | `client.manage | client.view` | — |
| PATCH, PUT | `/api/v1/clients/{public_id}` 🔄 | Update client | Yes | `client.manage` | — |
| DELETE | `/api/v1/clients/{public_id}` 🔄 | Delete client | Yes | `client.manage` | — |
| GET | `/api/v1/counterparties` 🔄 | List counterparties | Yes | `counterparty.manage` | Filter by type, search |
| POST | `/api/v1/counterparties` 🔄 | Create counterparty | Yes | `counterparty.manage` | Requires `title`. Optional: `type`, `description` |
| GET | `/api/v1/counterparties/{public_id}` 🔄 | counterparty details | Yes | `counterparty.manage` | — |
| PATCH, PUT | `/api/v1/counterparties/{public_id}` 🔄 | Update counterparty | Yes | `counterparty.manage` | — |
| DELETE | `/api/v1/counterparties/{public_id}` 🔄 | Delete counterparty | Yes | `counterparty.manage` | — |
| GET | `/api/v1/contacts` 🔄 | List contacts | Yes | `contact.manage` | — |
| POST | `/api/v1/contacts` 🔄 | Create contact | Yes | `contact.manage` | Requires `full_name` (max 255) |
| GET | `/api/v1/contacts/{public_id}` 🔄 | contact details | Yes | `contact.manage` | — |
| PATCH, PUT | `/api/v1/contacts/{public_id}` 🔄 | Update contact | Yes | `contact.manage` | — |
| DELETE | `/api/v1/contacts/{public_id}` 🔄 | Delete contact | Yes | `contact.manage` | — |

### External Users (Client Portal)

| Method | Endpoint | Description | Auth | Permissions | Notes |
|-------|----------|------------|:---:|-------------|----------|
| POST | `/api/v1/external-users/invite` | Invite a contact to the client portal | Yes | `contact.manage` | Creates an `external_guest` account for the contact; requires a linked counterparty and a valid email. Body: `external_role` (`observer` \| `executor`, default `observer`) |
| POST | `/api/v1/external-users/accept` | Accept invitation, set password | No | — | Public; requires invite `token` + `password` (min. 8 chars) |
| GET | `/api/v1/external-users` | List external (portal) users | Yes | `contact.manage` | Each item includes `external_role` |
| POST | `/api/v1/external-users/{public_id}/deactivate` | Revoke portal access | Yes | `contact.manage` | Deactivates the external user account |
| GET | `/api/v1/external-users/{public_id}/project-access` | List an executor's granted projects | Yes | `contact.manage` | Executor role only |
| POST | `/api/v1/external-users/{public_id}/project-access` | Grant a project to an executor | Yes | `project.manage` | Body: `project_public_id`. Idempotent (unique on user+project) |
| DELETE | `/api/v1/external-users/{public_id}/project-access/{project_public_id}` | Revoke a project grant | Yes | `project.manage` | — |

**Access model:** an external user (`is_external = true`) logs in with their invited email as their login, and holds one of two roles (`external_role`):

- **`observer`** (default) — scoped by row-level security to their own counterparty's projects and tasks only (`ProjectService`/`TaskService` filter by `client_public_id` at the SQL level, not in PHP). This is the classic client-portal read/comment experience.
- **`executor`** — a freelancer/contractor scoped instead by explicit, per-project grants in `external_user_project_access` (see the project-access endpoints above). Grants are narrow (one project each), auditable, and revocable; they are not tied to a single counterparty, so one executor account can be granted projects across multiple, unrelated counterparties without ever gaining counterparty-wide visibility. On invite, an executor is auto-granted every non-archived project already belonging to the inviting counterparty; further projects (including from other counterparties) are granted explicitly via `POST .../project-access`.

Beyond permission checks, a hard route allowlist (`external_ok` in `routes.php`, enforced centrally in `App::run()`) restricts external sessions to `auth/me`, `auth/logout`, `auth/menu`, `projects` (list/get), `tasks` (list/get/create/comments/files), `files` (upload/get/download), `notifications` and the client portal chat (`chats` list/get, messages read/send, own-message edit/delete within the 60/10-minute windows, mark read) — any other endpoint returns `403 EXTERNAL_ACCESS_DENIED` even where a permission check alone would allow it. Edit/delete of chat messages is self-service moderation only: the controller's external branch enforces `project_client` type + participant membership + sender = actor + time window server-side, so a guest can never touch another user's message. A second, narrower allowlist (`external_executor_ok`, on `GET`/`POST /api/v1/worklogs`) additionally requires `external_role === 'executor'`, so only executors can log time against a task — observers never can, even though both roles share `is_external = true`. The web app mirrors this at the page level: the nav menu and route access for external accounts are limited to Projects/Tasks/Notifications.

### Client Cabinet

| Method | Endpoint | Description | Auth | Permissions | Notes |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/client-cabinet/projects` 🔄 | Client projects | Yes | `client.manage` | Own projects only |
| GET | `/api/v1/client-cabinet/projects/{public_id}` 🔄 | client project details | Yes | `client.manage` | — |
| GET | `/api/v1/client-cabinet/projects/{public_id}/tasks` 🔄 | Client project tasks | Yes | `client.manage` | — |

### Organizations

| Method | Endpoint | Description | Auth | Permissions | Notes |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/organizations/available` 🔄 | Organizations available to user | Yes | — | Returns accessible orgs + is_root flag |
| GET | `/api/v1/organizations` 🔄 | List organizations | Yes | `organization.manage` | Filter: `q`, `type` |
| POST | `/api/v1/organizations` 🔄 | Create organization | Yes | `organization.manage` | — |
| GET | `/api/v1/organizations/{public_id}` 🔄 | Organization details | Yes | `organization.manage` | — |
| PATCH, PUT | `/api/v1/organizations/{public_id}` 🔄 | Update organization | Yes | `organization.manage` | Optimistic locking (`row_version`); API-key callers require a precondition |
| DELETE | `/api/v1/organizations/{public_id}` 🔄 | Delete organization | Yes | `organization.manage` | — |
| GET | `/api/v1/organizations/{public_id}/members` 🔄 | List organization members | Yes | `organization.manage` | — |
| POST | `/api/v1/organizations/{public_id}/members` 🔄 | Add member | Yes | `organization.manage` | Body: `user_public_id`, `role_code` |
| PATCH, PUT | `/api/v1/organizations/{public_id}/members/{user_public_id}` 🔄 | Update member role | Yes | `organization.manage` | Body: `role_code` |
| DELETE | `/api/v1/organizations/{public_id}/members/{user_public_id}` 🔄 | Remove member | Yes | `organization.manage` | — |
| GET | `/api/v1/organizations/{public_id}/invitations` 🔄 | List invitations | Yes | `organization.manage` | — |
| POST | `/api/v1/organizations/{public_id}/invitations` 🔄 | Create invitation | Yes | `organization.manage` | Body: `email` |
| POST | `/api/v1/organizations/{public_id}/invitations/{invitation_public_id}/resend` 🔄 | Resend invitation | Yes | `organization.manage` | — |
| DELETE | `/api/v1/organizations/{public_id}/invitations/{invitation_public_id}` 🔄 | Revoke invitation | Yes | `organization.manage` | — |
| POST | `/api/v1/organizations/{public_id}/invitations/accept` 🔄 | Accept invitation | No | — | Body: `token` |

### Statuses, Priorities, Tags

| Method | Endpoint | Description | Auth | Permissions | Notes |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/statuses` 🔄 | List statuses | Yes | `task.manage` | External executors allowed (worklog_activity codes) |
| POST | `/api/v1/statuses` 🔄 | Create status | Yes | `task.manage` | Requires `title`, `code` (unique), `scope` (task/project), `color` (HEX) |
| GET | `/api/v1/statuses/{public_id}` 🔄 | status details | Yes | `task.manage` | — |
| PATCH, PUT | `/api/v1/statuses/{public_id}` 🔄 | Update status | Yes | `task.manage` | — |
| DELETE | `/api/v1/statuses/{public_id}` 🔄 | Delete status | Yes | `task.manage` | — |
| POST | `/api/v1/statuses/{public_id}/remap-delete` 🔄 | Delete with reassignment | Yes | `task.manage` | Move tasks to another status |
| GET | `/api/v1/projects/{public_id}/statuses` | Project workflow statuses | Yes | `project.manage`, `project.view` | Returns the effective project workflow (`mode`, `items`) |
| PUT | `/api/v1/projects/{public_id}/statuses` | Save project workflow | Yes | `project.manage` | Body: `mode` (`default` or `custom`), `items` (required for custom); replaces the project workflow |
| POST | `/api/v1/projects/{public_id}/statuses` | Create project status | Yes | `project.manage` | Requires `code` (max 64) and `title` (max 255); creates a task-scoped status for the project; returns `201` with `status` and `workflow` |
| GET | `/api/v1/priorities` 🔄 | List priorities | Yes | `task.manage` | — |
| POST | `/api/v1/priorities` 🔄 | Create priority | Yes | `task.manage` | — |
| GET | `/api/v1/priorities/{public_id}` 🔄 | priority details | Yes | `task.manage` | — |
| PATCH, PUT | `/api/v1/priorities/{public_id}` 🔄 | Update priority | Yes | `task.manage` | — |
| DELETE | `/api/v1/priorities/{public_id}` 🔄 | Delete priority | Yes | `task.manage` | — |
| GET | `/api/v1/tags` 🔄 | List tags | Yes | `task.manage` | — |
| POST | `/api/v1/tags` 🔄 | Create tag | Yes | `task.manage` | — |
| GET | `/api/v1/tags/{public_id}` 🔄 | tag details | Yes | `task.manage` | — |
| PATCH, PUT | `/api/v1/tags/{public_id}` 🔄 | Update tag | Yes | `task.manage` | — |
| DELETE | `/api/v1/tags/{public_id}` 🔄 | Delete tag | Yes | `task.manage` | — |

### Task-Tag Binding

| Method | Endpoint | Description | Auth | Permissions | Notes |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/tasks/{task_public_id}/tags` 🔄 | Task tags | Yes | `task.manage` | — |
| POST | `/api/v1/tasks/{task_public_id}/tags/{tag_public_id}` 🔄 | Attach tag | Yes | `task.manage` | — |
| DELETE | `/api/v1/tasks/{task_public_id}/tags/{tag_public_id}` 🔄 | Detach tag | Yes | `task.manage` | — |

### Projects

| Method | Endpoint | Description | Auth | Permissions | Notes |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/projects` 🔄 | List projects | Yes | `project.manage | project.view` | Cursor-based, filters: `status`, `client_public_id`, `q` |
| POST | `/api/v1/projects` 🔄 | Create project | Yes | `project.manage` | — |
| GET | `/api/v1/projects/{public_id}` 🔄 | project details | Yes | `project.manage | project.view` | — |
| PATCH, PUT | `/api/v1/projects/{public_id}` 🔄 | Update project | Yes | `project.manage` | Optimistic locking |
| DELETE | `/api/v1/projects/{public_id}` 🔄 | Archive project | Yes | `project.manage` | Soft-delete |
| GET | `/api/v1/projects/{public_id}/timeline` 🔄 | Timeline (Gantt) | Yes | `project.manage` | — |
| GET | `/api/v1/projects/{public_id}/summary` 🔄 | Project summary | Yes | `project.manage` | Progress, tasks, milestones |
| GET | `/api/v1/projects/{public_id}/milestones-summary` 🔄 | Milestones summary | Yes | `project.manage` | — |
| GET | `/api/v1/projects/{public_id}/risks` 🔄 | Project risks | Yes | `project.manage` | — |
| GET | `/api/v1/projects/{public_id}/workload` 🔄 | Upload members | Yes | `project.manage` | — |
| POST | `/api/v1/projects/{project_public_id}/client-chat` | Create project client chat | Yes | `project.manage` | — |
| POST | `/api/v1/projects/{project_public_id}/client-chat/participants` | Add client chat participant | Yes | `project.manage` | — |
| DELETE | `/api/v1/projects/{project_public_id}/client-chat/participants/{user_public_id}` | Remove chat participant | Yes | `project.manage` | — |

### Tasks

| Method | Endpoint | Description | Auth | Permissions | Notes |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/tasks` 🔄 | List tasks | Yes | `task.manage | task.view` | Cursor-based, filters; `start_at_from` and `start_at_to` filter the inclusive scheduled-start range (up to 62 days) |
| POST | `/api/v1/tasks` 🔄 | Create task | Yes | `task.manage` | — |
| GET | `/api/v1/tasks/assignee-options` | Task assignee options | Yes | `task.manage` | Active members of the selected workspace. Returns public_id, full_name and login. Requires task.manage. |
| GET | `/api/v1/tasks/board` 🔄 | Kanban board | Yes | `task.manage` | Grouped by statuses |
| POST | `/api/v1/tasks/bulk` 🔄 | Bulk update | Yes | `task.manage` | — |
| GET | `/api/v1/tasks/by-key/{task_key}` | Task by key | Yes | `task.manage` | Human-readable key |
| GET | `/api/v1/tasks/{public_id}` 🔄 | task details | Yes | `task.manage | task.view` | With comments, files, etc. |
| PATCH, PUT | `/api/v1/tasks/{public_id}` 🔄 | Update task | Yes | `task.manage` | Optimistic locking; optional `agent_lease_context` for fenced update; lease conflicts return HTTP 409 |
| DELETE | `/api/v1/tasks/{public_id}` 🔄 | Delete task (recycle bin) | Yes | `task.manage` | Soft-delete |
| POST | `/api/v1/tasks/{public_id}/move` 🔄 | Move task on board | Yes | `task.manage` | Body: `to_status_public_id` (or `to_status`) |
| GET | `/api/v1/tasks/{public_id}/activity` | Task activity | Yes | `task.manage` | External executors allowed |
| GET | `/api/v1/tasks/{public_id}/comments` 🔄 | Task comments | Yes | `task.manage` | — |
| POST | `/api/v1/tasks/{public_id}/comments` 🔄 | Add comment | Yes | `task.manage` | Body: `body` (string, max 8000). Returns the created comment with `public_id` |
| GET | `/api/v1/tasks/{public_id}/files` | Task files | Yes | `task.manage` | — |
| POST | `/api/v1/tasks/{public_id}/knowledge-pages` | Attach knowledge page | Yes | `task.manage`, `knowledge.view` | Attach a knowledge page to a task |
| GET | `/api/v1/tasks/sidebar` | Task sidebar stats | Yes | `task.manage` | — |
| PUT | `/api/v1/tasks/sidebar` | Update task sidebar | Yes | `task.manage` | — |

### Task Relations

| Method | Endpoint | Description | Auth | Permissions | Notes |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/tasks/{public_id}/relations` | Task relations | Yes | `task.manage` | — |
| POST | `/api/v1/tasks/{public_id}/relations` | Create relation | Yes | `task.manage` | — |
| DELETE | `/api/v1/task-relations/{public_id}` | Delete relation | Yes | `task.manage` | — |
| GET | `/api/v1/task-relations/search-tasks` | Search tasks for relation | Yes | `task.manage` | — |

### Comments

| Method | Endpoint | Description | Auth | Permissions | Notes |
|-------|----------|------------|:---:|-------------|----------|
| PATCH, PUT | `/api/v1/comments/{public_id}` 🔄 | Update comment | Yes | — | Optimistic locking (`row_version`); comment author or task participant |
| DELETE | `/api/v1/comments/{public_id}` 🔄 | Delete comment | Yes | — | Soft delete; increments `row_version` |

### Comment Drafts

| Method | Endpoint | Description | Auth | Permissions | Notes |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/tasks/{public_id}/comment-draft` 🔄 | Get draft | Yes | `task.manage` | — |
| POST, PUT, PATCH | `/api/v1/tasks/{public_id}/comment-draft` 🔄 | Save draft | Yes | `task.manage` | — |
| DELETE | `/api/v1/tasks/{public_id}/comment-draft` 🔄 | Delete draft | Yes | `task.manage` | — |

### Subtasks

| Method | Endpoint | Description | Auth | Permissions | Notes |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/tasks/{public_id}/subtasks` 🔄 | Task subtasks | Yes | `task.manage` | — |
| POST | `/api/v1/tasks/{public_id}/subtasks` 🔄 | Create subtask | Yes | `task.manage` | — |
| GET | `/api/v1/subtasks/{public_id}` 🔄 | subtask details | Yes | `task.manage` | — |
| PATCH, PUT | `/api/v1/subtasks/{public_id}` 🔄 | Update subtask | Yes | `task.manage` | — |
| DELETE | `/api/v1/subtasks/{public_id}` 🔄 | Delete subtask | Yes | `task.manage` | — |

### Checklists

| Method | Endpoint | Description | Auth | Permissions | Notes |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/tasks/{public_id}/checklists` 🔄 | Task checklists | Yes | `task.manage` | — |
| POST | `/api/v1/tasks/{public_id}/checklists` 🔄 | Create checklist | Yes | `task.manage` | — |
| GET | `/api/v1/checklists/{public_id}` 🔄 | checklist details | Yes | `task.manage` | — |
| PATCH, PUT | `/api/v1/checklists/{public_id}` 🔄 | Update checklist | Yes | `task.manage` | — |
| DELETE | `/api/v1/checklists/{public_id}` 🔄 | Delete checklist | Yes | `task.manage` | — |
| GET | `/api/v1/checklists/{public_id}/items` 🔄 | Checklist items | Yes | `task.manage` | — |
| POST | `/api/v1/checklists/{public_id}/items` 🔄 | Add item | Yes | `task.manage` | — |
| GET | `/api/v1/checklist-items/{public_id}` 🔄 | item details | Yes | `task.manage` | — |
| PATCH, PUT | `/api/v1/checklist-items/{public_id}` 🔄 | Update item | Yes | `task.manage` | — |
| DELETE | `/api/v1/checklist-items/{public_id}` 🔄 | Delete item | Yes | `task.manage` | — |

### Work Cycles

| Method | Endpoint | Description | Auth | Permissions | Notes |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/cycles` | List cycles | Yes | `task.manage` | — |
| POST | `/api/v1/cycles` | Create cycle | Yes | `project.manage` | — |
| GET | `/api/v1/cycles/{public_id}` | cycle details | Yes | `task.manage` | — |
| PATCH, PUT | `/api/v1/cycles/{public_id}` | Update cycle | Yes | `project.manage` | — |
| DELETE | `/api/v1/cycles/{public_id}` | Delete cycle | Yes | `project.manage` | — |
| POST | `/api/v1/cycles/{public_id}/start` | Start cycle | Yes | `project.manage` | — |
| POST | `/api/v1/cycles/{public_id}/complete` | Complete cycle | Yes | `project.manage` | — |
| POST | `/api/v1/cycles/{public_id}/reopen` | Reopen cycle | Yes | `project.manage` | — |
| POST | `/api/v1/cycles/{public_id}/archive` | Archive cycle | Yes | `project.manage` | — |
| GET | `/api/v1/cycles/{public_id}/tasks` | Cycle tasks | Yes | `task.manage` | — |
| POST | `/api/v1/cycles/{public_id}/tasks` | Add tasks to cycle | Yes | `project.manage` | — |
| DELETE | `/api/v1/cycles/{public_id}/tasks/{task_public_id}` | Delete task from cycle | Yes | `project.manage` | — |
| GET | `/api/v1/cycles/{public_id}/summary` | Cycle summary | Yes | `task.manage` | — |
| POST | `/api/v1/cycles/{public_id}/transfer-unfinished` | Transfer unfinished | Yes | `project.manage` | — |
| GET | `/api/v1/cycles/velocity` | Cycle velocity metrics | Yes | `task.manage` | — |
| GET | `/api/v1/cycles/{public_id}/burndown` | Burndown chart data | Yes | `task.manage` | — |
| GET | `/api/v1/cycles/{public_id}/capacity` | Team capacity analysis | Yes | `task.manage` | — |
| GET | `/api/v1/cycles/{public_id}/scope` | Scope change metrics | Yes | `task.manage` | — |

### Project Modules

| Method | Endpoint | Description | Auth | Permissions | Notes |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/project-modules` | List project modules | Yes | `project.manage` | — |
| POST | `/api/v1/project-modules` | Create module | Yes | `project.manage` | — |
| GET | `/api/v1/project-modules/{public_id}` | module details | Yes | `project.manage` | — |
| PATCH, PUT | `/api/v1/project-modules/{public_id}` | Update module | Yes | `project.manage` | — |
| DELETE | `/api/v1/project-modules/{public_id}` | Delete module | Yes | `project.manage` | — |
| POST | `/api/v1/project-modules/{public_id}/archive` | Archive module | Yes | `project.manage` | — |
| GET | `/api/v1/project-modules/{public_id}/tasks` | Module tasks | Yes | `project.manage` | — |
| POST | `/api/v1/project-modules/{public_id}/tasks` | Add tasks to module | Yes | `project.manage` | — |
| DELETE | `/api/v1/project-modules/{public_id}/tasks/{task_public_id}` | Delete task from module | Yes | `project.manage` | — |
| GET | `/api/v1/project-modules/{public_id}/members` | Module members | Yes | `project.manage` | — |
| POST | `/api/v1/project-modules/{public_id}/members` | Add member | Yes | `project.manage` | — |
| DELETE | `/api/v1/project-modules/{public_id}/members/{user_public_id}` | Delete member | Yes | `project.manage` | — |
| GET | `/api/v1/project-modules/{public_id}/links` | Module links | Yes | `project.manage` | — |
| POST | `/api/v1/project-modules/{public_id}/links` | Add link | Yes | `project.manage` | — |
| PATCH, PUT | `/api/v1/project-module-links/{public_id}` | Update link | Yes | `project.manage` | — |
| DELETE | `/api/v1/project-module-links/{public_id}` | Delete link | Yes | `project.manage` | — |
| GET | `/api/v1/project-modules/{public_id}/summary` | Module summary | Yes | `project.manage` | — |

### Milestones

| Method | Endpoint | Description | Auth | Permissions | Notes |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/milestones` 🔄 | List milestones | Yes | `project.manage` | Requires `project_public_id` or `project_public_ids` (comma-separated) |
| POST | `/api/v1/milestones` 🔄 | Create milestone | Yes | `project.manage` | Requires `title`, `project_public_id`. Optional: `due_at` (YYYY-MM-DD) |
| GET | `/api/v1/milestones/{public_id}` 🔄 | milestone details | Yes | `project.manage` | — |
| PATCH, PUT | `/api/v1/milestones/{public_id}` 🔄 | Update milestone | Yes | `project.manage` | — |
| DELETE | `/api/v1/milestones/{public_id}` 🔄 | Delete milestone | Yes | `project.manage` | — |

### Dependencies

| Method | Endpoint | Description | Auth | Permissions | Notes |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/dependencies` 🔄 | List dependencies | Yes | `task.manage` | — |
| POST | `/api/v1/dependencies` 🔄 | Create dependency | Yes | `task.manage` | Types: FS, SS, FF, SF, BLOCKS |
| DELETE | `/api/v1/dependencies/{public_id}` 🔄 | Delete dependency | Yes | `task.manage` | — |

### Files

| Method | Endpoint | Description | Auth | Permissions | Notes |
|-------|----------|------------|:---:|-------------|----------|
| POST | `/api/v1/files` | Upload file | Yes | `task.manage` | `multipart/form-data`, max 20MB |
| GET | `/api/v1/files/{public_id}` | File metadata | Yes | `task.manage` | — |
| GET | `/api/v1/files/{public_id}/download` | Download file | Yes | `task.manage` | Binary response |
| GET | `/api/v1/clients/{public_id}/files` | Client files | Yes | `client.manage`, `counterparty.manage` | Files attached to the counterparty/client |
| GET | `/api/v1/projects/{public_id}/files` | Project files | Yes | `project.manage`, `task.manage` | Files attached to the project |
| DELETE | `/api/v1/files/{public_id}` | Delete file | Yes | `task.manage` | — |
| GET | `/api/v1/visual-editor/image/{year}/{month}/{name}` | Visual editor image stream | Yes | — | Authenticated binary stream |

### Templates

| Method | Endpoint | Description | Auth | Permissions | Notes |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/template/tasks` 🔄 | List task templates | Yes | `task.manage` | — |
| POST | `/api/v1/template/tasks` 🔄 | Create task template | Yes | `task.manage` | — |
| GET | `/api/v1/template/tasks/{public_id}` 🔄 | task template details | Yes | `task.manage` | — |
| PATCH, PUT | `/api/v1/template/tasks/{public_id}` 🔄 | Update task template | Yes | `task.manage` | — |
| DELETE | `/api/v1/template/tasks/{public_id}` 🔄 | Delete task template | Yes | `task.manage` | — |
| POST | `/api/v1/template/tasks/{public_id}/apply` 🔄 | Apply task template | Yes | `task.manage` | Create a task from a template |
| GET | `/api/v1/template/projects` 🔄 | List project templates | Yes | `project.manage` | — |
| POST | `/api/v1/template/projects` 🔄 | Create project template | Yes | `project.manage` | — |
| GET | `/api/v1/template/projects/{public_id}` 🔄 | project template details | Yes | `project.manage` | — |
| PATCH, PUT | `/api/v1/template/projects/{public_id}` 🔄 | Update project template | Yes | `project.manage` | — |
| DELETE | `/api/v1/template/projects/{public_id}` 🔄 | Delete project template | Yes | `project.manage` | — |
| POST | `/api/v1/template/projects/{public_id}/apply` 🔄 | Apply project template | Yes | `project.manage` | Create a project from a template |

### Notifications

| Method | Endpoint | Description | Auth | Permissions | Notes |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/notifications` 🔄 | List notifications | Yes | `task.manage` | — |
| POST | `/api/v1/notifications` 🔄 | Create notification | Yes | `task.manage` | — |
| GET | `/api/v1/notifications/counters` 🔄 | Unread counter | Yes | `task.manage` | — |
| PATCH, PUT | `/api/v1/notifications/{public_id}/read` 🔄 | Mark as read | Yes | `task.manage` | — |
| PATCH, PUT | `/api/v1/notifications/{public_id}/unread` 🔄 | Mark as unread | Yes | `task.manage` | — |
| POST | `/api/v1/notifications/mark-all-read` 🔄 | Mark all as read | Yes | `task.manage` | — |
| GET | `/api/v1/notifications/push-subscriptions` 🔄 | Push subscriptions | Yes | `task.manage` | — |
| POST | `/api/v1/notifications/push-subscriptions` 🔄 | Create push subscription | Yes | `task.manage` | — |
| DELETE | `/api/v1/notifications/push-subscriptions/{public_id}` 🔄 | Delete push subscription | Yes | `task.manage` | — |
| POST | `/api/v1/notifications/push-test` 🔄 | Test push notification | Yes | `task.manage` | — |

### Reminders

| Method | Endpoint | Description | Auth | Permissions | Notes |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/reminders` 🔄 | List reminders | Yes | `task.manage` | — |
| POST | `/api/v1/reminders` 🔄 | Create reminder | Yes | `task.manage` | — |
| GET | `/api/v1/reminders/{public_id}` 🔄 | reminder details | Yes | `task.manage` | — |
| PATCH, PUT | `/api/v1/reminders/{public_id}` 🔄 | Update reminder | Yes | `task.manage` | — |
| DELETE | `/api/v1/reminders/{public_id}` 🔄 | Delete reminder | Yes | `task.manage` | — |

### Calendar

| Method | Endpoint | Description | Auth | Permissions | Notes |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/calendar/events` 🔄 | Calendar events | Yes | `task.manage` | Parameters: `from`, `to` |
| POST | `/api/v1/calendar/events` 🔄 | Create event | Yes | `task.manage` | — |
| GET | `/api/v1/calendar/events/{public_id}` 🔄 | event details | Yes | `task.manage` | — |
| PATCH, PUT | `/api/v1/calendar/events/{public_id}` 🔄 | Update event | Yes | `task.manage` | — |
| DELETE | `/api/v1/calendar/events/{public_id}` 🔄 | Delete event | Yes | `task.manage` | — |
| GET | `/api/v1/calendar/my-day` 🔄 | My Day | Yes | `task.manage` | Daily aggregation |
| GET | `/api/v1/calendar/my-week` 🔄 | My Week | Yes | `task.manage` | Weekly aggregation |
| GET | `/api/v1/calendar/my-month` 🔄 | My Month | Yes | `task.manage` | Monthly aggregation |
| GET | `/api/v1/calendar/business` 🔄 | Business calendars | Yes | `settings.manage` | — |
| POST | `/api/v1/calendar/business` 🔄 | Create business calendar | Yes | `settings.manage` | — |
| GET | `/api/v1/calendar/business/{public_id}` 🔄 | business calendar details | Yes | `settings.manage` | — |
| PATCH, PUT | `/api/v1/calendar/business/{public_id}` 🔄 | Update business calendar | Yes | `settings.manage` | — |
| DELETE | `/api/v1/calendar/business/{public_id}` 🔄 | Delete business calendar | Yes | `settings.manage` | — |
| GET | `/api/v1/calendar/holidays` 🔄 | Holidays | Yes | `settings.manage` | — |
| POST | `/api/v1/calendar/holidays` 🔄 | Create holiday | Yes | `settings.manage` | — |
| GET | `/api/v1/calendar/holidays/{public_id}` 🔄 | holiday details | Yes | `settings.manage` | — |
| PATCH, PUT | `/api/v1/calendar/holidays/{public_id}` 🔄 | Update holiday | Yes | `settings.manage` | — |
| DELETE | `/api/v1/calendar/holidays/{public_id}` 🔄 | Delete holiday | Yes | `settings.manage` | — |
| GET | `/api/v1/calendar/working-hours` 🔄 | Working hours | Yes | `settings.manage` | — |
| POST | `/api/v1/calendar/working-hours` 🔄 | Create working hours | Yes | `settings.manage` | — |
| GET | `/api/v1/calendar/working-hours/{public_id}` 🔄 | working hours details | Yes | `settings.manage` | — |
| PATCH, PUT | `/api/v1/calendar/working-hours/{public_id}` 🔄 | Update working hours | Yes | `settings.manage` | — |
| DELETE | `/api/v1/calendar/working-hours/{public_id}` 🔄 | Delete working hours | Yes | `settings.manage` | — |

### Page Data (Frontend API)

| Method | Endpoint | Description | Auth | Permissions | Notes |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/pages/my-day` | My Day data | Yes | `task.manage` | SPA page data |
| GET | `/api/v1/pages/kanban` | Kanban data | Yes | `task.manage` | SPA page data |
| GET | `/api/v1/pages/my-week` | My Week data | Yes | `task.manage` | SPA page data |

### Durable agent runs

Self-scoped durable multi-step runs executed by bounded cron workers. Step arguments and results are encrypted at rest; step tools execute as the submitting actor with fresh account/role/workspace checks. `cancel` and `retry` require `row_version` / `If-Match` (422 validation, 409 conflict with `meta.current_row_version`).

| Method | Endpoint | Purpose | Auth | Permissions | Description |
|--------|----------|---------|:---:|-------------|-------------|
| GET | `/api/v1/agent-runs` | List own runs | Yes | self | Filters `status`, pagination `limit`/`page`; root sees all workspaces |
| POST | `/api/v1/agent-runs` | Queue a run | Yes | self | `title`, ordered `steps` (1–20: `title`, `tool`, `arguments`, `max_attempts` 1–10, `retry_delay_seconds` 0–3600, `requires_approval`), `approval_reviewers` (other workspace users); destructive/outbound steps require approval gates |
| GET | `/api/v1/agent-runs/{public_id}` | Run details | Yes | self | Run + steps metadata and decrypted result for the owner (no raw arguments) |
| POST | `/api/v1/agent-runs/{public_id}/cancel` | Cancel run | Yes | self | `row_version` / `If-Match`; cancels open steps immediately |
| POST | `/api/v1/agent-runs/{public_id}/retry` | Retry failed/cancelled run | Yes | self | `row_version` / `If-Match`; keeps completed steps and reschedules the rest |
| POST | `/api/v1/agent-runs/{public_id}/tick` | Bounded immediate run tick | Yes | self | Executes pending steps synchronously within `max_seconds` (1–10, default 5); returns `tick_status` (`completed`/`failed`/`cancelled`/`waiting_approval`/`already_terminal`/`expired`/`busy`) |

If a run or step reports `AGENT_RUN_OUTCOME_UNKNOWN`, retries are blocked. Check the target system for the original effect before creating a new run for any outstanding work. Cancellation cannot recall a request already sent.

### Agent experience

Self-scoped structured experience episodes, isolated to the active workspace and owner (external client-portal users are rejected). `PATCH`/`PUT` and `feedback` require `row_version` or `expected_row_version` / `If-Match`; stale versions return `409 EXPERIENCE_VERSION_CONFLICT` with `meta.current_row_version`. Recording returns `possible_duplicates` (normalized token similarity and matching `transfer_key`), `duplicates` lists candidate pairs, and `merge` supersedes a duplicate (duplicate `row_version`/`If-Match` required) so it is hidden from list/search unless `include_superseded=true`. Responses expose per-episode `lifecycle` (`age_days`, `decay_factor`, `quality_score`, `stale`) and `overview.quality` includes active/superseded/stale/high-quality counts, average quality, feedback coverage and duplicate pair count.

| Method | Endpoint | Purpose | Auth | Permissions | Description |
|--------|----------|---------|:---:|-------------|-------------|
| GET | `/api/v1/agent-experience/overview` | Experience summary | Yes | self | Total episodes, `outcome` breakdown, applicability aggregates, used `context_type` values and `quality` lifecycle metrics |
| GET | `/api/v1/agent-experience/duplicates` | Duplicate candidates | Yes | self | Optional `threshold` (0.1–0.99, default 0.65); pairs across the actor's own active episodes |
| GET | `/api/v1/agent-experience` | List/search | Yes | self | Filters: `query`, `search_mode=semantic` (`semantic=true` for local RU/EN semantic ranking with `search_signals`), `transfer_key`, `context_type`, `outcome`, `tag`, `project_public_id`, `task_public_id`, `limit`, `page` |
| POST | `/api/v1/agent-experience` | Record episode | Yes | self | Fields: `context_type`, `transfer_key`, `outcome`, `confidence`, `situation`, `action_taken`, `expected_result`, `actual_result`, `lesson`, `tags`, `project_public_id`, `task_public_id`, `metadata`; project/task links require matching permissions and object access |
| GET | `/api/v1/agent-experience/{public_id}` | Episode details | Yes | self | Own episode only in the active workspace |
| PATCH, PUT | `/api/v1/agent-experience/{public_id}` | Update episode | Yes | self | Optimistic precondition via `row_version` (or `If-Match`) |
| POST | `/api/v1/agent-experience/{public_id}/feedback` | Applicability feedback | Yes | self | `row_version`, `applied` (`true`/`false`), optional `note`; updates `applicability` counters |
| POST | `/api/v1/agent-experience/{public_id}/merge` | Merge duplicate | Yes | self | Canonical `{public_id}`; `duplicate_public_id`, duplicate `row_version`/`If-Match`, optional `note`; marks duplicate superseded |
| DELETE | `/api/v1/agent-experience/{public_id}` | Delete episode | Yes | self | Irreversible |

### Project team lessons

Project lessons are stored in `project_lessons` and isolated by workspace and project (object access is checked through `ProjectService::get`; external client-portal users are rejected). A project member with project access may propose a lesson (`pending`); a project moderator (project creator, manager, team manager or an actor with workspace-wide `project.manage`) approves or rejects it. Approved lessons are visible to everyone who can read the project; `pending`/`rejected` proposals are visible only to their author and moderators. Editing a rejected lesson as the author resubmits it for moderation; approved lessons can be changed only by a moderator. `PATCH`/`PUT`, `approve` and `reject` require `row_version` (stale versions return `409 LESSON_VERSION_CONFLICT` with `meta.current_row_version`), and `reject` requires a `note`. The optional `source_experience_public_id` (`exp_...`) links a lesson to its author's own experience episode in the same workspace: the server verifies episode ownership, and only the lesson author can change or clear the link (moderators cannot). Optional `task_public_id` (`tsk_...`) links a lesson to an accessible task in the same project (verified through `TaskService`). Proposals return `possible_duplicates`; moderators can list `duplicates`, read `metrics` (statuses, approval rate, stale approved, task/source link coverage, duplicate pairs) and `merge` a duplicate (canonical `{public_id}`, `duplicate_public_id`, duplicate `row_version`/`If-Match`). Superseded lessons are hidden from lists; responses expose `lifecycle` with decay/freshness and `superseded_by_public_id`.

| Method | Endpoint | Purpose | Auth | Permissions | Description |
|--------|----------|---------|:---:|-------------|-------------|
| GET | `/api/v1/projects/{project_public_id}/lessons` | List project lessons | Yes | `project.manage` / `project.view` | Filters: `status` (`approved` by default, `pending`, `rejected`, `all`), `query`, `tag`, `transfer_key`, `limit`, `page`; non-moderators see approved lessons plus their own proposals |
| POST | `/api/v1/projects/{project_public_id}/lessons` | Propose a lesson | Yes | `project.manage` / `project.view` | Fields: `title` (≤200), `situation` (≤4000), `lesson` (≤4000), `tags` (≤20), `transfer_key` (≤160), optional `source_experience_public_id` (own experience episode), optional `task_public_id` (same-project accessible task); created as `pending`, returns `possible_duplicates` |
| GET | `/api/v1/projects/{project_public_id}/lessons/duplicates` | Lesson duplicate candidates | Yes | `project.manage` / `project.view` | Optional `threshold`; pairs across lessons visible to the actor |
| GET | `/api/v1/projects/{project_public_id}/lessons/metrics` | Lesson quality metrics | Yes | `project.manage` / `project.view` | Active/superseded counts, status breakdown, approval rate, stale approved, task/source link coverage, duplicate pairs |
| GET | `/api/v1/project-lessons/{public_id}` | Lesson details | Yes | `project.manage` / `project.view` | Accessible project only; `pending`/`rejected` only for author and moderators |
| PATCH, PUT | `/api/v1/project-lessons/{public_id}` | Update lesson | Yes | `project.manage` / `project.view` | Author: only `pending`/`rejected` (editing `rejected` resubmits to `pending`); moderator: any status; required `row_version` / `If-Match` |
| POST | `/api/v1/project-lessons/{public_id}/approve` | Approve lesson | Yes | `project.manage` | Project moderator only; `row_version`, optional `note`; transition `pending` → `approved` |
| POST | `/api/v1/project-lessons/{public_id}/reject` | Reject lesson | Yes | `project.manage` | Project moderator only; `row_version` and required `note`; transition `pending` → `rejected` |
| POST | `/api/v1/project-lessons/{public_id}/merge` | Merge duplicate lesson | Yes | `project.manage` | Project moderator only; canonical `{public_id}`, `duplicate_public_id`, duplicate `row_version`/`If-Match`; marks duplicate superseded |
| DELETE | `/api/v1/project-lessons/{public_id}` | Delete lesson | Yes | `project.manage` / `project.view` | Authors may withdraw only their own `pending`/`rejected` lessons; approved lessons can be deleted only by a moderator (soft delete) |

### Custom MCP playbooks


Workspace custom playbook prompt management (permission `settings.manage`). Built-in names (`experience_transfer`, `bug_fix`, `spec_change`, `swarm_plan`, `review_gate`) are reserved; `name` is immutable after creation; `PATCH`/`PUT` requires `row_version` / `expected_row_version` / `If-Match` (required for API-key callers; stale versions return `409 PLAYBOOK_VERSION_CONFLICT` with `meta.current_row_version`). Every create/update snapshots an immutable version; history supports listing versions, reading a version, line diff between any two versions and restoring a version as a new revision (requires current `row_version`/`If-Match`).

| Method | Endpoint | Purpose | Auth | Permissions | Description |
|--------|----------|---------|:---:|-------------|-------------|
| GET | `/api/v1/admin/agent-playbooks` | List playbooks | Yes | `settings.manage` | All custom playbooks of the active workspace, including disabled ones |
| POST | `/api/v1/admin/agent-playbooks` | Create playbook | Yes | `settings.manage` | Fields: `name` (`[a-z0-9][a-z0-9_-]{2,63}`), `title`, `description`, `body_markdown`, `is_enabled` |
| GET | `/api/v1/admin/agent-playbooks/{public_id}` | Playbook details | Yes | `settings.manage` | Own workspace only |
| PATCH, PUT | `/api/v1/admin/agent-playbooks/{public_id}` | Update playbook | Yes | `settings.manage` | `title`, `description`, `body_markdown`, `is_enabled`; required `row_version` / `If-Match` |
| DELETE | `/api/v1/admin/agent-playbooks/{public_id}` | Delete playbook | Yes | `settings.manage` | Disappears from `prompts/list` and `prompts/get` |
| GET | `/api/v1/admin/agent-playbooks/{public_id}/versions` | Version history | Yes | `settings.manage` | Immutable snapshots with `change_note` and `current_row_version` |
| GET | `/api/v1/admin/agent-playbooks/{public_id}/versions/{version}` | Version snapshot | Yes | `settings.manage` | Full snapshot at the requested version |
| GET | `/api/v1/admin/agent-playbooks/{public_id}/diff` | Version diff | Yes | `settings.manage` | Query `from` and `to` (defaults to latest pair); per-field changed flags and line-level diff ops |
| POST | `/api/v1/admin/agent-playbooks/{public_id}/restore` | Restore version | Yes | `settings.manage` | Body `version`, current `row_version`/`If-Match`, optional `change_note`; creates a new revision |

### Worklogs



| Method | Endpoint | Description | Auth | Permissions | Notes |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/worklogs` 🔄 | List time entries | Yes | `task.manage | worklog.view` | — |
| POST | `/api/v1/worklogs` 🔄 | Create time entry | Yes | `task.manage | worklog.manage` | Requires `task_public_id`, `minutes_spent` (int, minutes), `logged_at` (YYYY-MM-DD), `activity_code` (string) |
| GET | `/api/v1/worklogs/summary` | Time summary | Yes | `task.manage` | — |
| GET | `/api/v1/worklogs/earnings` | Time earnings | Yes | `task.manage` | — |
| GET | `/api/v1/worklogs/matrix` | Time matrix | Yes | `task.manage` | — |
| GET | `/api/v1/worklogs/detail` | time entry details | Yes | `task.manage` | Requires `project_public_id` |
| GET | `/api/v1/worklogs/{public_id}` 🔄 | record details | Yes | `task.manage` | — |
| PATCH, PUT | `/api/v1/worklogs/{public_id}` 🔄 | Update record | Yes | `task.manage` | Updatable fields: `minutes_spent`, `description`, `logged_at` |
| DELETE | `/api/v1/worklogs/{public_id}` 🔄 | Delete record | Yes | `task.manage` | — |
| GET | `/api/v1/worklogs/task/{public_id}` | Time by task | Yes | `task.manage` | — |

### Finance: rates and earnings

Price lists (`rate_cards`) define three rate kinds — cost, bill, and payout — and are assigned to counterparties and projects. The rate is snapshotted onto each time entry when it is created; changing a price list never rewrites history, recalculation (`recalculate`) is an explicit admin operation, and locked periods (`lock`) are never recalculated.

| Method | Endpoint | Description | Auth | Permissions | Notes |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/rate-cards` | List price lists | Yes | `finance.ratecard.manage` | — |
| POST | `/api/v1/rate-cards` | Create price list | Yes | `finance.ratecard.manage` | — |
| GET | `/api/v1/rate-cards/{public_id}` | Get price list | Yes | `finance.ratecard.manage` | — |
| PATCH, PUT | `/api/v1/rate-cards/{public_id}` | Update price list | Yes | `finance.ratecard.manage` | — |
| DELETE | `/api/v1/rate-cards/{public_id}` | Archive price list | Yes | `finance.ratecard.manage` | A card with assignments can only be archived |
| GET | `/api/v1/rate-cards/{public_id}/lines` | List card lines | Yes | `finance.ratecard.manage` | — |
| POST | `/api/v1/rate-cards/{public_id}/lines` | Create card line | Yes | `finance.ratecard.manage` | — |
| PATCH, PUT | `/api/v1/rate-card-lines/{public_id}` | Update line | Yes | `finance.ratecard.manage` | — |
| DELETE | `/api/v1/rate-card-lines/{public_id}` | Delete line | Yes | `finance.ratecard.manage` | — |
| GET | `/api/v1/rate-card-assignments` | List assignments | Yes | `finance.ratecard.manage` | — |
| POST | `/api/v1/rate-card-assignments` | Create assignment | Yes | `finance.ratecard.manage` | — |
| DELETE | `/api/v1/rate-card-assignments/{public_id}` | Delete assignment | Yes | `finance.ratecard.manage` | — |
| GET | `/api/v1/rates/preview` | Rate resolution diagnostics | Yes | `task.manage` | Requires a task or project+client; 403 without a financial view permission |
| POST | `/api/v1/rates/recalculate` | Recalculate rates | Yes | `finance.rate.manage` | `date_from`, `date_to`, `dry_run` (default `true`) |
| POST | `/api/v1/rates/lock` | Lock a period | Yes | `finance.rate.manage` | — |
| POST | `/api/v1/rates/unlock` | Unlock a period | Yes | `finance.rate.manage` | — |
| GET | `/api/v1/rates/locks` | List locked periods | Yes | `finance.rate.manage` | — |
| GET | `/api/v1/me/earnings` | My earnings | Yes | `task.manage` | Self-scoped; available to external executors (`external_executor_ok`) |
| GET | `/api/v1/me/earnings/available` | Earnings availability | Yes | `task.manage` | `{available: bool}` |

**Settings (scope `system`, right `settings.manage`):** `finance.default_currency` (organization currency), `finance.cost_from_payout_markup_percent` (derive cost from payout; `null` = off), `finance.auto_close.mode` (`off`/`weekly`/`monthly`), `finance.auto_close.lag_days` (auto-close lag).

**Permissions:** `finance.rate.view_own_payout` (own payout; granted to `external_guest` by default), `finance.rate.view_own_cost`, `finance.rate.view_cost`, `finance.rate.view_bill`, `finance.rate.manage`, `finance.ratecard.manage`. Recommended sets: team lead — `view_cost`; commercial — `view_bill` + `ratecard.manage`; finance admin — all `finance.*`.

### Dashboard & Analytics

| Method | Endpoint | Description | Auth | Permissions | Notes |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/dashboard/summary` 🔄 | Dashboard summary | Yes | `task.manage` | Overdue tasks, unassigned |
| GET | `/api/v1/analytics/summary` 🔄 | Analytics summary | Yes | `task.manage` | — |
| GET | `/api/v1/analytics/projects` 🔄 | Analytics by projects | Yes | `task.manage` | — |
| GET | `/api/v1/analytics/users` 🔄 | Analytics by users | Yes | `task.manage` | — |
| GET | `/api/v1/dashboard/widgets` | Dashboard widgets | Yes | — | Current user widgets |
| GET | `/api/v1/dashboard/insights` | Dashboard widget metrics | Yes | `task.manage` | `widget` = `my_workload_efficiency` \| `tasks_actual_time` \| `my_kpi_scorecard` \| `assignee_department_load` \| `tasks_completion_velocity` \| `workload_efficiency_management` \| `streams_load_efficiency` \| `stream_detail_load_efficiency`, `period` = 7 \| 30 \| 90, `project_public_id` for the stream detail |
| PUT | `/api/v1/dashboard/widgets` | Save widgets | Yes | — | Update current user widgets |

### Search

| Method | Endpoint | Description | Auth | Permissions | Notes |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/search/global` 🔄 | Global search | Yes | `task.manage` | Across all entities |
| GET | `/api/v1/search/suggestions` | Search suggestions | Yes | `task.manage` | — |
| GET | `/api/v1/search/tasks` 🔄 | Search tasks | Yes | `task.manage` | — |
| GET | `/api/v1/search/projects` 🔄 | Search projects | Yes | `task.manage` | — |
| GET | `/api/v1/search/clients` 🔄 | Search clients | Yes | `task.manage` | — |
| GET | `/api/v1/search/counterparties` | Search counterparties | Yes | `task.manage` | — |
| GET | `/api/v1/search/task` 🔄 | Search tasks (alias) | Yes | `task.manage` | — |
| GET | `/api/v1/search/project` 🔄 | Search projects (alias) | Yes | `task.manage` | — |
| GET | `/api/v1/search/client` 🔄 | Search clients (alias) | Yes | `task.manage` | — |

### Mentions & Reactions

| Method | Endpoint | Description | Auth | Permissions | Notes |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/mentions` 🔄 | List mentions | Yes | `task.manage` | — |
| POST | `/api/v1/mentions` 🔄 | Create mention | Yes | `task.manage` | — |
| DELETE | `/api/v1/mentions/{public_id}` 🔄 | Delete mention | Yes | `task.manage` | — |
| GET | `/api/v1/reactions` 🔄 | List reactions | Yes | `task.manage` | — |
| POST | `/api/v1/reactions` 🔄 | Add reaction | Yes | `task.manage` | — |
| DELETE | `/api/v1/reactions/{public_id}` 🔄 | Delete reaction | Yes | `task.manage` | — |

### Subscriptions & Favorites

| Method | Endpoint | Description | Auth | Permissions | Notes |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/subscriptions` 🔄 | List subscriptions | Yes | `task.manage` | — |
| POST | `/api/v1/subscriptions` 🔄 | Create subscription | Yes | `task.manage` | — |
| DELETE | `/api/v1/subscriptions/{public_id}` 🔄 | Delete subscription | Yes | `task.manage` | — |
| GET | `/api/v1/favorites` 🔄 | List favorites | Yes | `task.manage` | — |
| POST | `/api/v1/favorites` 🔄 | Add favorite | Yes | `task.manage` | — |
| DELETE | `/api/v1/favorites/{public_id}` 🔄 | Delete from favorites | Yes | `task.manage` | — |

### Saved Views

Saved views support strict optimistic locking: list and detail responses include `row_version`; `PATCH`/`PUT /api/v1/views/{public_id}` accepts `row_version` / `expected_row_version` / `If-Match` (API-key callers require a precondition by default), stale versions return `409 ROW_VERSION_CONFLICT` with `meta.current_row_version`, and archiving or any successful update atomically increments `row_version`.

| Method | Endpoint | Description | Auth | Permissions | Notes |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/views` 🔄 | List saved views | Yes | `task.manage` | — |
| POST | `/api/v1/views` 🔄 | Create saved view | Yes | `task.manage` | — |
| GET | `/api/v1/views/{public_id}` | saved view details | Yes | `task.manage` | — |
| PATCH, PUT | `/api/v1/views/{public_id}` 🔄 | Update saved view | Yes | `task.manage` | Optimistic locking (`row_version`/`If-Match`; API-key callers require a precondition; `409 ROW_VERSION_CONFLICT` with `meta.current_row_version`) |
| DELETE | `/api/v1/views/{public_id}` 🔄 | Delete saved view | Yes | `task.manage` | — |
| POST | `/api/v1/views/{public_id}/archive` | Archive saved view | Yes | `task.manage` | — |
| POST | `/api/v1/views/{public_id}/duplicate` | Duplicate saved view | Yes | `task.manage` | — |
| POST | `/api/v1/views/{public_id}/pin` | Pin saved view | Yes | `task.manage` | — |
| POST | `/api/v1/views/{public_id}/touch-last-used` | Update last_used_at | Yes | `task.manage` | — |
| GET | `/api/v1/views/{public_id}/task-filters` | Saved view task filters | Yes | `task.manage` | — |

### Activity & Audit

| Method | Endpoint | Description | Auth | Permissions | Notes |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/activity/feed` 🔄 | Activity feed | Yes | `logs.view` | — |
| GET | `/api/v1/history/entity/{entity_type}/{public_id}` 🔄 | Entity history | Yes | `logs.view` | — |
| GET | `/api/v1/history/entity` 🔄 | Entity history (alias) | Yes | `logs.view` | — |
| GET | `/api/v1/audit/list` 🔄 | List audit | Yes | `logs.view` | — |
| GET | `/api/v1/audit/user/{public_id}` 🔄 | Audit by user | Yes | `logs.view` | — |
| GET | `/api/v1/audit/entity/{entity_type}/{public_id}` 🔄 | Audit by entity | Yes | `logs.view` | — |

### Logs

| Method | Endpoint | Description | Auth | Permissions | Notes |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/logs/request` | Request logs | Yes | `logs.view` | — |
| GET | `/api/v1/logs/security` | Security logs | Yes | `logs.view` | — |
| GET | `/api/v1/logs/audit` | Audit logs | Yes | `logs.view` | — |
| GET | `/api/v1/logs/frontend-errors/chart` | Frontend error chart | Yes | `logs.view` | Frontend error aggregation |
| GET | `/api/v1/logs/all-errors` | All system errors | Yes | `logs.view` | — |
| GET | `/api/v1/logs/module-errors` | Module errors | Yes | `logs.view` | — |
| GET | `/api/v1/logs/server-errors` | Server error logs | Yes | `logs.view` | — |

### Settings & Feature Flags

| Method | Endpoint | Description | Auth | Permissions | Notes |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/settings` 🔄 | List settings | Yes | `settings.manage | settings.view` | — |
| GET | `/api/v1/settings/{name}` 🔄 | Setting value | Yes | `settings.manage` | — |
| POST, PUT, PATCH | `/api/v1/settings/{name}` 🔄 | Set setting | Yes | `settings.manage` | — |
| POST | `/api/v1/settings/branding/logo` | Upload branding logo (multipart field `file`) | Yes | `settings.manage` | Sets `branding.logo`; raster ≤2 MiB; replaces the previous logo |
| DELETE | `/api/v1/settings/branding/logo` | Remove branding logo | Yes | `settings.manage` | Clears `branding.logo` and deletes the stored file |
| GET | `/api/v1/retention/metadata` 🔄 | Retention metadata | Yes | `settings.manage` | — |
| POST, PUT, PATCH | `/api/v1/retention/metadata` 🔄 | Set retention | Yes | `settings.manage` | — |
| GET | `/api/v1/feature-flags` 🔄 | List feature flags | Yes | `feature_flag.manage` | — |
| PATCH, PUT | `/api/v1/feature-flags/{public_id}` 🔄 | Update feature flag | Yes | `feature_flag.manage` | — |
| GET | `/api/v1/settings/public` | Public settings | Yes | `task.manage` | External executors allowed |

### Custom Fields

| Method | Endpoint | Description | Auth | Permissions | Notes |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/custom-fields` 🔄 | List fields | Yes | `settings.manage` | — |
| POST | `/api/v1/custom-fields` 🔄 | Create field | Yes | `settings.manage` | — |
| GET | `/api/v1/custom-fields/{public_id}` 🔄 | field details | Yes | `settings.manage` | — |
| PATCH, PUT | `/api/v1/custom-fields/{public_id}` 🔄 | Update field | Yes | `settings.manage` | — |
| DELETE | `/api/v1/custom-fields/{public_id}` 🔄 | Delete field | Yes | `settings.manage` | — |
| GET | `/api/v1/custom-fields/values` 🔄 | Field values | Yes | `task.manage \| task.view \| project.manage \| project.view \| client.manage \| company.manage \| contact.manage \| user.view \| user.manage \| settings.manage` | Entity access required |
| POST, PUT, PATCH | `/api/v1/custom-fields/values` 🔄 | Set values | Yes | `task.manage \| project.manage \| client.manage \| company.manage \| contact.manage \| user.manage \| settings.manage` | Entity access required |

### Workflow Rules

| Method | Endpoint | Description | Auth | Permissions | Notes |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/workflow/rules` 🔄 | List rules | Yes | `settings.manage` | — |
| POST | `/api/v1/workflow/rules` 🔄 | Create rule | Yes | `settings.manage` | — |
| GET | `/api/v1/workflow/rules/{public_id}` 🔄 | rule details | Yes | `settings.manage` | — |
| PATCH, PUT | `/api/v1/workflow/rules/{public_id}` 🔄 | Update rule | Yes | `settings.manage` | — |
| DELETE | `/api/v1/workflow/rules/{public_id}` 🔄 | Delete rule | Yes | `settings.manage` | — |
| POST | `/api/v1/workflow/rules/{public_id}/run-test` 🔄 | Test rule run | Yes | `settings.manage` | — |
| GET | `/api/v1/workflow/runs` 🔄 | Run history | Yes | `settings.manage` | — |
| GET | `/api/v1/workflow/rule/logs` | Workflow rule logs | Yes | `settings.manage` | — |

### SLA

| Method | Endpoint | Description | Auth | Permissions | Notes |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/sla/policies` 🔄 | List SLA policies | Yes | `settings.manage` | — |
| POST | `/api/v1/sla/policies` 🔄 | Create SLA policy | Yes | `settings.manage` | — |
| GET | `/api/v1/sla/policies/{public_id}` 🔄 | SLA policy details | Yes | `settings.manage` | — |
| PATCH, PUT | `/api/v1/sla/policies/{public_id}` 🔄 | Update SLA policy | Yes | `settings.manage` | — |
| DELETE | `/api/v1/sla/policies/{public_id}` 🔄 | Delete SLA policy | Yes | `settings.manage` | — |
| GET | `/api/v1/sla/report` 🔄 | SLA report | Yes | `settings.manage` | — |
| POST | `/api/v1/sla/assign/{public_id}` 🔄 | Assign SLA to task | Yes | `settings.manage` | — |

### Approvals

| Method | Endpoint | Description | Auth | Permissions | Notes |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/approvals` 🔄 | List approvals | Yes | `approval.manage` | — |
| POST | `/api/v1/approvals` 🔄 | Create approval | Yes | `approval.manage` | — |
| GET | `/api/v1/approvals/{public_id}` 🔄 | approval details | Yes | `approval.manage` | — |
| POST | `/api/v1/approvals/{public_id}/approve` 🔄 | Approval | Yes | `approval.manage` | — |
| POST | `/api/v1/approvals/{public_id}/reject` 🔄 | Reject approval | Yes | `approval.manage` | — |
| POST | `/api/v1/approval/approve/{public_id}` | Approve request | Yes | `approval.manage` | — |
| POST | `/api/v1/approval/reject/{public_id}` | Reject request | Yes | `approval.manage` | — |
| POST | `/api/v1/approval/request` | Submit approval request | Yes | `approval.manage` | — |

### Webhooks

| Method | Endpoint | Description | Auth | Permissions | Notes |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/webhooks` 🔄 | List webhooks | Yes | `webhook.manage` | — |
| POST | `/api/v1/webhooks` 🔄 | Create webhook | Yes | `webhook.manage` | Requires `endpoint` (URL, max 2048), `events` (array of strings) |
| GET | `/api/v1/webhooks/{public_id}` | Webhook details | Yes | `webhook.manage` | — |
| PATCH, PUT | `/api/v1/webhooks/{public_id}` 🔄 | Update webhook | Yes | `webhook.manage` | — |
| DELETE | `/api/v1/webhooks/{public_id}` 🔄 | Delete webhook | Yes | `webhook.manage` | — |
| GET | `/api/v1/webhooks/deliveries` 🔄 | All deliveries | Yes | `webhook.manage` | — |
| GET | `/api/v1/webhooks/{public_id}/deliveries` 🔄 | Webhook deliveries | Yes | `webhook.manage` | — |
| POST | `/api/v1/webhooks/{public_id}/test` 🔄 | Test webhook | Yes | `webhook.manage` | — |

#### Universal E-Commerce Gateway & Webhook Protocol (v1.0 Canonical Spec)

TropaTT implements a unified webhook protocol for outbound CRM events and external e-commerce connectors (OpenCart 1.5–4.x, 1C-Bitrix, WooCommerce, InSales, CS-Cart, PrestaShop, Shop-Script, Moguta, Tilda, Shopify, Magento 2):

- **Inbound Connector Signature Verification**:
  - All incoming webhook payloads must include `X-Hub-Signature-256: sha256=<hex_hmac>` computed with the shared per-store secret key.
  - Replay attacks are mitigated by validating `X-Idempotency-Key` (UUIDv4) and ensuring the request timestamp is within $\pm 300$ seconds of the server clock.
- **Outbound Delivery Architecture**:
  - Outbound events are dispatched asynchronously via the queue runner with automatic exponential backoff retries (1m, 5m, 15m, 1h).
  - Outbound delivery headers include:
    - `X-Webhook-Event`: code of the dispatched event (e.g. `order.created`, `task.status_changed`).
    - `X-Webhook-Timestamp`: ISO 8601 UTC timestamp.
    - `X-Webhook-Signature`: `sha256=<hex_hmac>` computed over raw body with subscription secret.
  - SSRF Protection: Webhook endpoints resolving to loopback (`127.0.0.0/8`), private IPv4 spaces (`10.0.0.0/8`, `172.16.0.0/12`, `192.168.0.0/16`), IPv6 link-local, or cloud metadata services are blocked fail-closed by the egress filter.
  - Sensitive Data Scrubbing: Outbound payloads are sanitized before delivery; passwords, access tokens, API keys, password hashes, and sensitive internal rate fields (`cost_rate`, `bill_rate`, `cost_amount`, `bill_amount`) are stripped.
- **Canonical Event Codes**:
  - E-Commerce: `order.created`, `order.updated`, `customer.sync`, `inventory.sync`, `product.sync`.
  - Core CRM: `task.created`, `task.updated`, `task.deleted`, `task.status_changed`, `project.created`, `project.updated`, `project.deleted`, `user.created`, `user.updated`, `user.deleted`, `cycle.*`, `client.*`, `counterparty.*`, `contact.*`, `company.*`, `organization.*`, `file.uploaded`.

### Import & Export

| Method | Endpoint | Description | Auth | Permissions | Notes |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/import/jobs` | List import jobs | Yes | `import.manage` | — |
| POST | `/api/v1/import/jobs` | Create import job | Yes | `import.manage` | `multipart/form-data` |
| GET | `/api/v1/import/jobs/{public_id}` | Import job status | Yes | `import.manage` | — |
| POST | `/api/v1/import/jobs/{public_id}/cancel` | Cancel import | Yes | `import.manage` | — |
| POST | `/api/v1/import/jobs/{public_id}/retry` | Retry import | Yes | `import.manage` | — |
| GET | `/api/v1/export/jobs` | List export jobs | Yes | `export.manage` | — |
| POST | `/api/v1/export/jobs` | Create export job | Yes | `export.manage` | — |
| GET | `/api/v1/export/jobs/{public_id}` | Export job status | Yes | `export.manage` | — |
| GET | `/api/v1/export/jobs/{public_id}/download` | Download export | Yes | `export.manage` | Binary |
| POST | `/api/v1/export/jobs/{public_id}/cancel` | Cancel export | Yes | `export.manage` | — |
| POST | `/api/v1/export/jobs/{public_id}/retry` | Retry export | Yes | `export.manage` | — |
| GET | `/api/v1/export/download/{public_id}` | Download export file | Yes | `export.manage` | — |
| GET | `/api/v1/export/status` | Export jobs status | Yes | `export.manage` | — |
| GET | `/api/v1/export/status/{public_id}` | Single export status | Yes | `export.manage` | — |
| GET | `/api/v1/import/status` | Import jobs status | Yes | `import.manage` | — |
| GET | `/api/v1/import/status/{public_id}` | Single import status | Yes | `import.manage` | — |

### Recycle Bin

| Method | Endpoint | Description | Auth | Permissions | Notes |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/recycle-bin` 🔄 | List recycle bin | Yes | `recycle_bin.manage` | — |
| POST | `/api/v1/recycle-bin/{public_id}/restore` 🔄 | Restore | Yes | `recycle_bin.manage` | — |
| DELETE, POST | `/api/v1/recycle-bin/{public_id}/purge` 🔄 | Purge (permanent delete) | Yes | `recycle_bin.manage` | — |

### Recurring Tasks

| Method | Endpoint | Description | Auth | Permissions | Notes |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/recurring` 🔄 | List recurring rules | Yes | `task.manage` | Filters: `project_public_id`, `is_active` |
| POST | `/api/v1/recurring` 🔄 | Create rule | Yes | `task.manage` | — |
| GET | `/api/v1/recurring/{public_id}` 🔄 | rule details | Yes | `task.manage` | — |
| PATCH, PUT | `/api/v1/recurring/{public_id}` 🔄 | Update rule | Yes | `task.manage` | Optimistic locking (`row_version`); API-key callers require a precondition |
| DELETE | `/api/v1/recurring/{public_id}` 🔄 | Delete rule | Yes | `task.manage` | — |
| POST | `/api/v1/recurring/{public_id}/pause` 🔄 | Pause rule | Yes | `task.manage` | Optimistic locking (`row_version`/`If-Match`) |
| POST | `/api/v1/recurring/{public_id}/resume` 🔄 | Resume rule | Yes | `task.manage` | Optimistic locking (`row_version`/`If-Match`) |

### Estimate Sets

| Method | Endpoint | Description | Auth | Permissions | Notes |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/estimate-sets` | List estimate sets | Yes | `project.manage` | — |
| POST | `/api/v1/estimate-sets` | Create estimate set | Yes | `project.manage` | — |
| GET | `/api/v1/estimate-sets/{public_id}` | estimate set details | Yes | `project.manage` | — |
| PATCH, PUT | `/api/v1/estimate-sets/{public_id}` | Update estimate set | Yes | `project.manage` | — |
| POST | `/api/v1/estimate-sets/{public_id}/archive` | Archive estimate set | Yes | `project.manage` | — |
| DELETE | `/api/v1/estimate-sets/{public_id}` | Delete estimate set | Yes | `project.manage` | — |
| GET | `/api/v1/estimate-sets/{public_id}/options` | Set options | Yes | `project.manage` | — |
| POST | `/api/v1/estimate-sets/{public_id}/options` | Create option | Yes | `project.manage` | — |
| PATCH, PUT | `/api/v1/estimate-options/{public_id}` | Update option | Yes | `project.manage` | — |
| POST | `/api/v1/estimate-options/{public_id}/archive` | Archive option | Yes | `project.manage` | — |
| DELETE | `/api/v1/estimate-options/{public_id}` | Delete option | Yes | `project.manage` | — |
| GET | `/api/v1/tasks/{public_id}/estimates` | Task estimates | Yes | `task.manage` | — |
| POST | `/api/v1/tasks/{public_id}/estimates` | Assign estimate | Yes | `task.manage` | — |
| DELETE | `/api/v1/tasks/{public_id}/estimates/{set_public_id}` | Delete estimate | Yes | `task.manage` | — |
| GET | `/api/v1/projects/{public_id}/estimate-summary` | Project estimate summary | Yes | `project.manage` | — |
| GET | `/api/v1/cycles/{public_id}/estimate-summary` | Cycle estimate summary | Yes | `task.manage` | — |
| GET | `/api/v1/project-modules/{public_id}/estimate-summary` | Module estimate summary | Yes | `project.manage` | — |

### Sticky Notes

| Method | Endpoint | Description | Auth | Permissions | Notes |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/sticky-notes` | List sticky notes | Yes | `task.manage` | — |
| POST | `/api/v1/sticky-notes` | Create sticky note | Yes | `task.manage` | — |
| GET | `/api/v1/sticky-notes/{public_id}` | sticky note details | Yes | `task.manage` | — |
| PATCH, PUT | `/api/v1/sticky-notes/{public_id}` | Update sticky note | Yes | `task.manage` | — |
| DELETE | `/api/v1/sticky-notes/{public_id}` | Delete sticky note | Yes | `task.manage` | — |
| POST | `/api/v1/sticky-notes/{public_id}/archive` | Archive sticky note | Yes | `task.manage` | — |
| POST | `/api/v1/sticky-notes/{public_id}/unarchive` | Unarchive sticky note | Yes | `task.manage` | — |
| POST | `/api/v1/sticky-notes/reorder` | Reorder sticky notes | Yes | `task.manage` | — |
| POST | `/api/v1/sticky-notes/{public_id}/convert-to-task` | Convert to task | Yes | `task.manage` | — |
| POST | `/api/v1/sticky-notes/{public_id}/convert-to-page` | Convert to knowledge page | Yes | `task.manage` | — |

### Knowledge Base

| Method | Endpoint | Description | Auth | Permissions | Notes |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/knowledge/overview` | Knowledge base overview | Yes | `knowledge.view` | — |
| GET | `/api/v1/knowledge/search` | Search knowledge | Yes | `knowledge.view` | — |
| GET | `/api/v1/knowledge/recent` | Recent pages | Yes | `knowledge.view` | — |
| GET | `/api/v1/knowledge/popular` | Popular pages | Yes | `knowledge.view` | — |
| GET | `/api/v1/knowledge/review-queue` | Review queue | Yes | `knowledge.publish` | — |
| GET | `/api/v1/knowledge/outdated` | Outdated pages | Yes | `knowledge.view` | — |
| GET | `/api/v1/knowledge/favorites` | Favorite pages | Yes | `knowledge.view` | — |
| GET | `/api/v1/knowledge/suggest` | Suggestions | Yes | `knowledge.view` | — |
| GET | `/api/v1/knowledge/analytics` | Knowledge analytics | Yes | `knowledge.analytics_view` | — |
| GET | `/api/v1/knowledge/templates` | Page templates | Yes | `knowledge.view` | — |
| POST | `/api/v1/knowledge/templates` | Create template | Yes | `knowledge.template_manage` | — |
| GET | `/api/v1/knowledge/entities/{entity_type}/{entity_public_id}/pages` | Entity pages | Yes | `knowledge.view` | — |
| GET | `/api/v1/knowledge/client-page/{public_id}` | Client published page | Yes | — | External users allowed |
| GET | `/api/v1/knowledge/project/{project_public_id}/client-pages` | Project client pages | Yes | — | External users allowed |
| GET | `/api/v1/knowledge/team-materials-counts` | Team materials count | Yes | `knowledge.view` | — |
| GET | `/api/v1/knowledge/entities/{entity_type}/{entity_public_id}/team-pages` | Entity team pages | Yes | `knowledge.view` | — |
| GET | `/api/v1/knowledge/pages/{public_id}/permissions` | Page permissions | Yes | `knowledge.permission_manage` | — |
| POST | `/api/v1/knowledge/pages/{public_id}/permissions` | Set page permissions | Yes | `knowledge.permission_manage` | — |
| DELETE | `/api/v1/knowledge/page-permissions/{permission_id}` | Delete page permission | Yes | `knowledge.permission_manage` | — |

### Knowledge — Spaces

| Method | Endpoint | Description | Auth | Permissions | Notes |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/knowledge/spaces` | Spaces | Yes | `knowledge.view` | — |
| GET | `/api/v1/knowledge/spaces-tree` | Spaces tree | Yes | `knowledge.view` | — |
| POST | `/api/v1/knowledge/spaces` | Create space | Yes | `knowledge.manage` | — |
| GET | `/api/v1/knowledge/spaces/{public_id}` | space details | Yes | `knowledge.view` | — |
| PATCH, PUT | `/api/v1/knowledge/spaces/{public_id}` | Update space | Yes | `knowledge.manage` | — |
| DELETE | `/api/v1/knowledge/spaces/{public_id}` | Archive space | Yes | `knowledge.manage` | — |
| POST | `/api/v1/knowledge/spaces/{public_id}/archive` | Archive (alt.) | Yes | `knowledge.manage` | — |
| POST | `/api/v1/knowledge/spaces/{public_id}/restore` | Restore | Yes | `knowledge.manage` | — |
| POST | `/api/v1/knowledge/spaces/{public_id}/delete` | Move space to the recycle bin | Yes | `knowledge.manage` | Soft delete; the space stays recoverable until the retention window ends |
| POST | `/api/v1/knowledge/spaces/{public_id}/restore-deleted` | Restore from the recycle bin | Yes | `knowledge.manage` | — |
| POST | `/api/v1/knowledge/spaces/{public_id}/purge` | Delete permanently | Yes | `knowledge.manage` | Cannot be undone |
| GET | `/api/v1/knowledge/trash` | Spaces in the recycle bin | Yes | `knowledge.view` | Includes `retention_days` and `purge_at` |
| POST | `/api/v1/admin/knowledge/trash/purge` | Purge the whole recycle bin | Yes | `knowledge.admin` | Root only; removes every expired space immediately |
| GET | `/api/v1/knowledge/spaces/{public_id}/tree` | Pages tree | Yes | `knowledge.view` | — |
| GET | `/api/v1/knowledge/spaces/{public_id}/permissions` | Space permissions | Yes | `knowledge.permission_manage` | — |
| POST | `/api/v1/knowledge/spaces/{public_id}/permissions` | Add permission | Yes | `knowledge.permission_manage` | — |
| DELETE | `/api/v1/knowledge/permissions/{permission_id}` | Delete permission | Yes | `knowledge.permission_manage` | — |

### Knowledge — Pages

| Method | Endpoint | Description | Auth | Permissions | Notes |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/knowledge/pages` | List pages | Yes | `knowledge.view` | — |
| POST | `/api/v1/knowledge/pages` | Create page | Yes | `knowledge.create` | — |
| GET | `/api/v1/knowledge/pages/{public_id}` | page details | Yes | `knowledge.view` | — |
| PATCH, PUT | `/api/v1/knowledge/pages/{public_id}` | Update page | Yes | `knowledge.edit` | — |
| DELETE | `/api/v1/knowledge/pages/{public_id}` | Delete page | Yes | `knowledge.delete` | — |
| POST | `/api/v1/knowledge/pages/{public_id}/publish` | Publish page | Yes | `knowledge.publish` | — |
| POST | `/api/v1/knowledge/pages/{public_id}/archive` | Archive page | Yes | `knowledge.delete` | — |
| POST | `/api/v1/knowledge/pages/{public_id}/restore` | Restore page | Yes | `knowledge.edit` | — |
| POST | `/api/v1/knowledge/pages/{public_id}/move` | Move page | Yes | `knowledge.edit` | — |
| POST | `/api/v1/knowledge/pages/{public_id}/copy` | Duplicate page | Yes | `knowledge.create` | — |
| POST | `/api/v1/knowledge/pages/{public_id}/duplicate` | Duplicate page | Yes | `knowledge.create` | — |
| POST | `/api/v1/knowledge/pages/{public_id}/request-review` | Request review | Yes | `knowledge.edit` | — |
| POST | `/api/v1/knowledge/pages/{public_id}/approve` | Approve review | Yes | `knowledge.publish` | — |
| POST | `/api/v1/knowledge/pages/{public_id}/review` | Approve (alt.) | Yes | `knowledge.publish` | — |
| POST | `/api/v1/knowledge/pages/{public_id}/reject` | Reject review | Yes | `knowledge.publish` | — |

### Knowledge — Page Drafts, Links, Tags, Files

| Method | Endpoint | Description | Auth | Permissions | Notes |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/knowledge/pages/{public_id}/draft` | Draft | Yes | `knowledge.edit` | — |
| POST, PUT, PATCH | `/api/v1/knowledge/pages/{public_id}/draft` | Save draft | Yes | `knowledge.edit` | — |
| DELETE | `/api/v1/knowledge/pages/{public_id}/draft` | Delete draft | Yes | `knowledge.edit` | — |
| GET | `/api/v1/knowledge/pages/{public_id}/links` | Page links | Yes | `knowledge.view` | — |
| POST | `/api/v1/knowledge/pages/{public_id}/links` | Add link | Yes | `knowledge.edit` | — |
| DELETE | `/api/v1/knowledge/pages/{public_id}/links/{link_public_id}` | Delete link | Yes | `knowledge.edit` | — |
| GET | `/api/v1/knowledge/pages/{public_id}/tags` | Page tags | Yes | `knowledge.view` | — |
| POST | `/api/v1/knowledge/pages/{public_id}/tags/{tag_public_id}` | Attach tag | Yes | `knowledge.edit` | — |
| DELETE | `/api/v1/knowledge/pages/{public_id}/tags/{tag_public_id}` | Detach tag | Yes | `knowledge.edit` | — |
| GET | `/api/v1/knowledge/pages/{public_id}/files` | Page files | Yes | `knowledge.view` | — |
| POST | `/api/v1/knowledge/pages/{public_id}/files` | Upload file | Yes | `knowledge.edit` | `multipart/form-data` |
| DELETE | `/api/v1/knowledge/files/{file_public_id}` | Delete file | Yes | `knowledge.edit` | — |

### Knowledge — Comments

| Method | Endpoint | Description | Auth | Permissions | Notes |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/knowledge/pages/{public_id}/comments` | Page comments | Yes | `knowledge.view` | — |
| POST | `/api/v1/knowledge/pages/{public_id}/comments` | Add comment | Yes | `knowledge.comment` | — |
| DELETE | `/api/v1/knowledge/comments/{comment_public_id}` | Delete comment | Yes | `knowledge.comment` | — |
| POST | `/api/v1/knowledge/comments/{comment_public_id}/resolve` | Resolve comment | Yes | `knowledge.comment` | — |
| POST | `/api/v1/knowledge/comments/{comment_public_id}/reopen` | Reopen comment | Yes | `knowledge.comment` | — |

### Knowledge — Favorites & Subscriptions

| Method | Endpoint | Description | Auth | Permissions | Notes |
|-------|----------|------------|:---:|-------------|----------|
| POST | `/api/v1/knowledge/pages/{public_id}/favorite` | Add favorite | Yes | `knowledge.view` | — |
| DELETE | `/api/v1/knowledge/pages/{public_id}/favorite` | Delete from favorites | Yes | `knowledge.view` | — |
| POST | `/api/v1/knowledge/pages/{public_id}/subscribe` | Subscribe to page | Yes | `knowledge.view` | — |
| DELETE | `/api/v1/knowledge/pages/{public_id}/subscribe` | Unsubscribe from page | Yes | `knowledge.view` | — |

### Knowledge — Export & Import

| Method | Endpoint | Description | Auth | Permissions | Notes |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/knowledge/export` | Export all pages | Yes | `knowledge.view` | — |
| GET | `/api/v1/knowledge/pages/{public_id}/export` | Export page | Yes | `knowledge.view` | — |
| GET | `/api/v1/knowledge/spaces/{public_id}/export` | Export space | Yes | `knowledge.view` | — |
| POST | `/api/v1/knowledge/pages/import` | Import pages | Yes | `knowledge.import` | — |

### Knowledge — Page Versions & Locking

| Method | Endpoint | Description | Auth | Permissions | Notes |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/knowledge/pages/{public_id}/versions` | Page versions | Yes | `knowledge.view` | — |
| GET | `/api/v1/knowledge/pages/{public_id}/versions/{version_public_id}` | version details | Yes | `knowledge.view` | — |
| POST | `/api/v1/knowledge/pages/{public_id}/versions/{version_public_id}/restore` | Restore version | Yes | `knowledge.publish` | — |
| GET | `/api/v1/knowledge/pages/{public_id}/versions/{version_public_id}/diff` | Version diff | Yes | `knowledge.view` | — |
| POST | `/api/v1/knowledge/pages/{public_id}/lock` | Lock page | Yes | `knowledge.publish` | — |
| POST | `/api/v1/knowledge/pages/{public_id}/unlock` | Unlock page | Yes | `knowledge.publish` | — |

### Knowledge — AI

| Method | Endpoint | Description | Auth | Permissions | Notes |
|-------|----------|------------|:---:|-------------|----------|
| POST | `/api/v1/knowledge/pages/{public_id}/ai/summary` | AI page summary | Yes | `knowledge.view` | — |
| POST | `/api/v1/knowledge/pages/{public_id}/ai/explain` | AI explanation | Yes | `knowledge.view` | — |
| POST | `/api/v1/knowledge/pages/{public_id}/ai/similar` | Similar pages | Yes | `knowledge.view` | — |
| POST | `/api/v1/knowledge/pages/{public_id}/ai/checklist` | AI checklist | Yes | `knowledge.view` | — |
| POST | `/api/v1/knowledge/pages/{public_id}/ai/faq-from-comments` | FAQ from comments | Yes | `knowledge.view` | — |
| POST | `/api/v1/knowledge/ai/suggest-for-task/{task_public_id}` | Task suggestions | Yes | `knowledge.view` | — |
| POST | `/api/v1/knowledge/ai/admin/find-duplicates` | Search duplicates | Yes | `knowledge.admin` | — |
| GET | `/api/v1/knowledge/ai/admin/find-orphans` | Search orphans | Yes | `knowledge.admin` | — |
| POST | `/api/v1/knowledge/ai/admin/suggest-structure/{public_id}` | Structure suggestion | Yes | `knowledge.admin` | — |

### Knowledge — Admin

| Method | Endpoint | Description | Auth | Permissions | Notes |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/admin/knowledge/settings` | Knowledge settings | Yes | `knowledge.admin` | — |
| PATCH, PUT | `/api/v1/admin/knowledge/settings` | Update settings | Yes | `knowledge.admin` | — |
| POST | `/api/v1/admin/knowledge/reindex` | Reindex | Yes | `knowledge.admin` | — |
| POST | `/api/v1/admin/knowledge/rebuild-permissions` | Recalculate permissions | Yes | `knowledge.admin` | — |
| POST | `/api/v1/admin/knowledge/cleanup-drafts` | Clean up drafts | Yes | `knowledge.admin` | — |

### Specifications

| Method | Endpoint | Description | Auth | Permissions | Notes |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/specs/overview` | Specification workspace overview | Yes | `spec.view` | Workspace-scoped (`organization_public_id` or active workspace; root may omit); returns `stats` (`specs`, `active_specs`, `requirements`, `active_changes`, `changes_by_status`, `open_tasks`, `done_tasks`), `recent_changes` and `recent_events` |
| GET | `/api/v1/specs` | List specifications | Yes | `spec.view` | Filters: `status` (`active` or `deprecated`), `project_public_id`, `q` (max 200, matches title, purpose or slug); pagination `page`, `limit` (default 50, max 100); items include `open_changes_count` |
| POST | `/api/v1/specs` | Create specification | Yes | `spec.manage` | Requires `title` (max 255); optional `purpose_markdown` (max 200000), `status` (`active` default), `project_public_id`, `slug`; `409 SPEC_SLUG_TAKEN`; idempotent; returns `201` and `row_version` |
| POST | `/api/v1/specs/import` | Import specification from Markdown | Yes | `spec.manage` | Requires `markdown` (max 512 KB, `# Title` and `## Requirements` format; title may be overridden with `title`); optional `project_public_id`, `slug`; max 500 requirements; idempotent; returns `201` and `row_version` |
| GET | `/api/v1/specs/{public_id}` | Specification details | Yes | `spec.view` | Includes requirements with strength (`must`, `should`, `may`), Given/When/Then scenarios and `row_version` |
| PATCH, PUT | `/api/v1/specs/{public_id}` | Update specification | Yes | `spec.manage` | Updates `title`, `purpose_markdown`, `status` (`active` or `deprecated`) or `project_public_id`; requires `row_version` or `If-Match`; `409 SPEC_VERSION_CONFLICT` returns `meta.current_row_version` |
| GET | `/api/v1/specs/{public_id}/export` | Export specification as Markdown | Yes | `spec.view` | Returns `markdown`, `spec_public_id`, `slug` and `title` |
| GET | `/api/v1/spec-changes` | List change proposals | Yes | `spec.view` | Filters: `status` (`draft`, `review`, `approved`, `in_progress`, `done`, `cancelled`, `archived`), `project_public_id`, `spec_public_id`, `label`, `q` (max 200); `include_archived`; archived changes are excluded by default; pagination `page`, `limit` (default 100, max 100); non-archived items include `conflict_count` |
| POST | `/api/v1/spec-changes` | Create change proposal | Yes | `spec.manage` | Requires `title` (max 255); optional `summary` (max 500), `intent`, `scope_in`, `scope_out`, `approach`, `design_markdown`, `labels`, `project_public_id`, `slug`; created as `draft`; `409 SPEC_SLUG_TAKEN`; idempotent; returns `201` and `row_version` |
| GET | `/api/v1/spec-changes/{public_id}` | Change proposal details | Yes | `spec.view` | Includes targets, deltas, conflict count, tasks and `row_version` |
| PATCH, PUT | `/api/v1/spec-changes/{public_id}` | Update change proposal | Yes | `spec.manage` | Updates proposal fields and workflow status; `archived` is set only by archive; validates allowed transitions (`422 SPEC_INVALID_TRANSITION`); requires `row_version` or `If-Match`; `409 SPEC_VERSION_CONFLICT` returns `meta.current_row_version` |
| GET | `/api/v1/spec-changes/{public_id}/export` | Export change proposal as Markdown | Yes | `spec.view` | Returns stored Markdown for archived changes and rendered Markdown otherwise |
| POST | `/api/v1/spec-changes/{public_id}/archive` | Archive change proposal | Yes | `spec.manage` | Verifies `row_version`; rejects open tasks (`422 SPEC_TASKS_INCOMPLETE` unless `force`/`allow_incomplete_tasks`) and missing deltas (`422 SPEC_NO_DELTAS`); detects requirement conflicts (`409 SPEC_CONFLICT` with `errors.conflicts`); applies `ADDED`/`MODIFIED`/`REMOVED` deltas atomically to living specifications; idempotent; returns `row_version` |
| GET | `/api/v1/spec-changes/{public_id}/events` | Change proposal events | Yes | `spec.view` | Newest first; `limit` default 100, max 200 |
| POST | `/api/v1/spec-changes/{public_id}/targets` | Save change target | Yes | `spec.manage` | Target the linked specification by `spec_public_id`, `target_slug` or `title`; optional `title`, `purpose_markdown`; archive links the target or creates the specification by `target_slug` |
| DELETE | `/api/v1/spec-change-targets/{public_id}` | Delete change target | Yes | `spec.manage` | Removes the target and its deltas from an editable change (`409 SPEC_ALREADY_ARCHIVED` after archive) |
| POST | `/api/v1/spec-change-targets/{public_id}/deltas` | Save requirement delta | Yes | `spec.manage` | `op`: `ADDED`, `MODIFIED` or `REMOVED`; `requirement_key` required for `MODIFIED`/`REMOVED`; `title` and `statement_markdown` required for `ADDED`; optional `strength` (`must`, `should`, `may`) and `scenarios`; validates base requirement and conflicts |
| DELETE | `/api/v1/spec-change-deltas/{public_id}` | Delete requirement delta | Yes | `spec.manage` | Removes a delta from an editable change |
| POST | `/api/v1/spec-changes/{public_id}/tasks` | Add implementation task | Yes | `spec.manage` | Requires `title` (max 255); optional `details` (max 5000), `is_done`, `sort_order`; max 500 tasks per change; returns `201` |
| PATCH, PUT | `/api/v1/spec-change-tasks/{public_id}` | Update implementation task | Yes | `spec.manage` | Updates `title`, `details`, `is_done`, `sort_order`; returns task, progress and change metadata |
| DELETE | `/api/v1/spec-change-tasks/{public_id}` | Delete implementation task | Yes | `spec.manage` | Removes the task from an editable change |

### Intake Items

| Method | Endpoint | Description | Auth | Permissions | Notes |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/intake-items` | List intake items | Yes | `intake.view` | — |
| POST | `/api/v1/intake-items` | Create intake item | Yes | `intake.create` | — |
| GET | `/api/v1/intake-items/{public_id}` | intake item details | Yes | `intake.view` | — |
| PATCH, PUT | `/api/v1/intake-items/{public_id}` | Update intake item | Yes | `intake.manage` | — |
| DELETE | `/api/v1/intake-items/{public_id}` | Delete intake item | Yes | `intake.delete` | — |
| POST | `/api/v1/intake-items/{public_id}/accept` | Accept intake item | Yes | `intake.accept` | — |
| POST | `/api/v1/intake-items/{public_id}/reject` | Reject intake item | Yes | `intake.manage` | — |
| POST | `/api/v1/intake-items/{public_id}/snooze` | Snooze intake item | Yes | `intake.manage` | — |
| POST | `/api/v1/intake-items/{public_id}/duplicate` | Duplicate intake item | Yes | `intake.manage` | — |
| POST | `/api/v1/intake-items/{public_id}/reopen` | Reopen intake item | Yes | `intake.manage` | — |
| GET | `/api/v1/intake-items/{public_id}/activities` | Intake activity | Yes | `intake.view` | — |
| POST | `/api/v1/intake-items/bulk` | Bulk intake items | Yes | `intake.manage` | — |

### OPS / Admin

| Method | Endpoint | Description | Auth | Permissions | Notes |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/ops/system` 🔄 | System info | Yes | `logs.view` | — |
| GET | `/api/v1/ops/metrics` 🔄 | Metrics | Yes | `logs.view` | — |
| GET | `/api/v1/ops/agent-observability` | MCP observability dashboard | Yes | `logs.view` / `settings.manage` | Window `hours` (1–168): MCP calls/errors/latency, grouped runs, async tasks, lock conflicts by code/source, AI token cost by provider/action; root sees all, non-root is workspace/self scoped |
| GET | `/api/v1/ops/agent-observability/export` | Telemetry export attachment | Yes | `logs.view` / `settings.manage` | Query `format=json\|csv\|prometheus\|otlp\|otlp_traces`, `section=all\|mcp_ledger\|ai_usage\|runs\|conflicts` (CSV requires a row section), `hours`, `limit` (≤1000); safe metadata only, CSV formula cells neutralized |
| POST | `/api/v1/ops/jobs/run` 🔄 | Start background jobs | Yes | `logs.view` | — |
| GET | `/api/v1/admin/widgets/summary` 🔄 | Summary widget | Yes | `logs.view` | — |
| GET | `/api/v1/admin/widgets/system` 🔄 | System widget | Yes | `logs.view` | — |
| GET | `/api/v1/admin/cache` | Cache statistics | Yes | `settings.manage` | — |
| POST | `/api/v1/admin/cache/clear` | Clear cache | Yes | `settings.manage` | — |
| GET | `/api/v1/admin/languages` | Admin languages list | Yes | `settings.manage` | List all installed languages with enabled status |
| POST | `/api/v1/admin/languages/toggle` | Toggle language enabled status | Yes | `settings.manage` | Enable or disable locale |
| POST | `/api/v1/admin/languages/default` | Set default system language | Yes | `settings.manage` | Change system default locale |
| POST | `/api/v1/admin/languages/install` | Install language pack | Yes | `language_pack.install` | Install from ZIP upload or marketplace URL |
| GET | `/api/v1/admin/languages/{code}/export` | Export language pack | Yes | `settings.manage` | Download language pack as ZIP archive |
| DELETE | `/api/v1/admin/languages/{code}` | Delete language pack | Yes | `settings.manage` | Delete custom language pack |

### Docs & Events

| Method | Endpoint | Description | Auth | Permissions | Notes |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/docs/openapi` | OpenAPI specification | Yes | `logs.view` | — |
| GET | `/api/v1/docs/schema` | JSON Schema | Yes | `logs.view` | — |
| GET | `/api/v1/events/stream` | SSE stream | Yes | — | Real-time updates |
| POST | `/api/v1/visual-editor/upload-image` | Upload image | Yes | — | `multipart/form-data`, for the visual editor |

### Security (Sessions, Invitations, 2FA, Impersonation)

| Method | Endpoint | Description | Auth | Permissions | Notes |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/security/sessions` 🔄 | List sessions | Yes | — | — |
| DELETE | `/api/v1/security/sessions/{public_id}` 🔄 | Revoke session | Yes | — | — |
| POST | `/api/v1/security/sessions/revoke-others` 🔄 | Revoke other sessions | Yes | — | — |
| POST | `/api/v1/security/sessions/revoke-all` | Revoke all sessions, including the current one | Yes | — | Sign in again after the request |
| POST | `/api/v1/security/sessions/revoke-device` 🔄 | Revoke device sessions | Yes | — | — |
| GET | `/api/v1/security/invitations` 🔄 | List invitations | Yes | `user.manage` | — |
| POST | `/api/v1/security/invitations` 🔄 | Create invitation | Yes | `user.manage` | — |
| POST | `/api/v1/security/invitations/accept` | Accept invitation | No | — | Public |
| GET | `/api/v1/security/invitations/{public_id}` 🔄 | invitation details | Yes | `user.manage` | — |
| POST | `/api/v1/security/password-reset` 🔄 | Request password reset | No | — | Public |
| POST | `/api/v1/security/password-reset/confirm` 🔄 | Confirm reset | No | — | Public |
| GET | `/api/v1/security/2fa/status` | 2FA status | Yes | — | — |
| POST | `/api/v1/security/2fa/enable` | Enable 2FA | Yes | — | — |
| POST | `/api/v1/security/2fa/disable` | Disable 2FA | Yes | — | — |
| POST | `/api/v1/security/2fa/verify` | Check 2FA code | No | — | Internal challenge endpoint (public, sessionless) |
| POST | `/api/v1/security/impersonation/start` | Start impersonation | Yes | `user.manage` | — |
| GET | `/api/v1/security/impersonation/status` | Impersonation status | Yes | — | — |
| POST | `/api/v1/security/impersonation/stop` | Stop impersonation | Yes | — | — |

### Profile

| Method | Endpoint | Description | Auth | Permissions | Notes |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/profile/me` 🔄 | My profile | Yes | — | — |
| PATCH, PUT | `/api/v1/profile/me` 🔄 | Update profile | Yes | — | — |
| GET | `/api/v1/profile/preferences` 🔄 | My preferences | Yes | — | — |
| PATCH, PUT | `/api/v1/profile/preferences` 🔄 | Update preferences | Yes | — | — |
| POST | `/api/v1/profile/change-password` 🔄 | Change password | Yes | — | — |
| POST | `/api/v1/profile/avatar` | Upload own avatar (multipart, raster image, ≤2 MB) | Yes | — | Sent as multipart `file`; PNG/JPEG/GIF/WebP only |
| DELETE | `/api/v1/profile/avatar` | Remove own avatar | Yes | — | — |

### AI — Providers & Models

| Method | Endpoint | Description | Auth | Permissions | Notes |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/ai/providers` | List AI providers | Yes | `ai.admin` | — |
| POST | `/api/v1/ai/providers` | Create provider | Yes | `ai.admin` | — |
| GET | `/api/v1/ai/providers/{public_id}` | provider details | Yes | `ai.admin` | — |
| PATCH, PUT | `/api/v1/ai/providers/{public_id}` | Update provider | Yes | `ai.admin` | — |
| DELETE | `/api/v1/ai/providers/{public_id}` | Delete provider | Yes | `ai.admin` | — |
| POST | `/api/v1/ai/providers/{public_id}/test` | Test provider | Yes | `ai.admin` | — |
| PUT | `/api/v1/ai/providers/{public_id}/secret` | Set secret | Yes | `ai.admin` | — |
| DELETE | `/api/v1/ai/providers/{public_id}/secret` | Delete secret | Yes | `ai.admin` | — |
| GET | `/api/v1/ai/models` | List models | Yes | `ai.admin` | — |
| POST | `/api/v1/ai/models/sync` | Sync models | Yes | `ai.admin` | — |
| GET | `/api/v1/ai/retention-policies` | AI retention policies | Yes | `ai.admin` | — |
| PATCH, PUT | `/api/v1/ai/retention-policies/{policy_code}` | Update policy | Yes | `ai.admin` | — |

### AI — Settings & Preferences

| Method | Endpoint | Description | Auth | Permissions | Notes |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/ai/settings` | AI settings | Yes | `ai.admin` | — |
| PATCH, PUT | `/api/v1/ai/settings` | Update AI settings | Yes | `ai.admin` | — |
| GET | `/api/v1/ai/preferences` | AI preferences | Yes | `ai.use` | — |
| PATCH, PUT | `/api/v1/ai/preferences` | Update preferences | Yes | `ai.use` | — |
| GET | `/api/v1/ai/action-types` | AI action types | Yes | `ai.use` | — |
| GET | `/api/v1/ai/availability` | AI availability | Yes | — | — |

### AI — Actions & Suggestions

| Method | Endpoint | Description | Auth | Permissions | Notes |
|-------|----------|------------|:---:|-------------|----------|
| POST | `/api/v1/ai/actions/{action_type}` | Execute AI action | Yes | `ai.use` | Dynamic type |
| POST | `/api/v1/ai/tasks/{task_public_id}/summary` | AI task summary | Yes | `ai.use` | — |
| POST | `/api/v1/ai/tasks/{task_public_id}/decompose` | AI task decomposition | Yes | `ai.use` | — |
| POST | `/api/v1/ai/tasks/{task_public_id}/checklist` | AI task checklist | Yes | `ai.use` | — |
| POST | `/api/v1/ai/tasks/{task_public_id}/quality` | AI quality assessment | Yes | `ai.use` | — |
| POST | `/api/v1/ai/tasks/{task_public_id}/next-action` | AI next action | Yes | `ai.use` | — |
| POST | `/api/v1/ai/tasks/{task_public_id}/comment-draft` | AI comment draft | Yes | `ai.use` | — |
| POST | `/api/v1/ai/tasks/priority` | AI prioritization | Yes | `ai.use` | — |
| POST | `/api/v1/ai/projects/{project_public_id}/summary` | AI project summary | Yes | `ai.use` | — |
| POST | `/api/v1/ai/projects/{project_public_id}/risks` | AI project risks | Yes | `ai.use` | — |
| POST | `/api/v1/ai/projects/{project_public_id}/client-report` | AI client report | Yes | `ai.use` | — |
| POST | `/api/v1/ai/clients/{client_public_id}/summary` | AI client summary | Yes | `ai.use` | — |
| POST | `/api/v1/ai/clients/{client_public_id}/meeting-prep` | AI meeting preparation | Yes | `ai.use` | — |
| POST | `/api/v1/ai/clients/{client_public_id}/data-quality` | AI client data quality | Yes | `ai.use` | — |
| POST | `/api/v1/ai/clients/{client_public_id}/client-safe-report` | AI safe report | Yes | `ai.use` | — |
| POST | `/api/v1/ai/calendar/events/{event_public_id}/agenda` | AI meeting agenda | Yes | `ai.use` | — |
| POST | `/api/v1/ai/dashboard/digest` | AI dashboard digest | Yes | `ai.use` | — |
| POST | `/api/v1/ai/analytics/kpi-explanation` | AI KPI explanation | Yes | `ai.use` | — |
| POST | `/api/v1/ai/analytics/risks-explanation` | AI risk explanation | Yes | `ai.use` | — |
| POST | `/api/v1/ai/analytics/team-workload-summary` | AI workload summary | Yes | `ai.use` | — |
| POST | `/api/v1/ai/admin/log-review` | AI log review | Yes | `ai.admin` | — |
| POST | `/api/v1/ai/admin/webhook-health` | AI webhook health | Yes | `ai.admin` | — |
| POST | `/api/v1/ai/admin/workflow-audit` | AI workflow audit | Yes | `ai.admin` | — |
| POST | `/api/v1/ai/my-day/plan` | AI day plan | Yes | `ai.use` | — |
| POST | `/api/v1/ai/my-week/plan` | AI week plan | Yes | `ai.use` | — |
| POST | `/api/v1/ai/search/semantic` | Semantic search | Yes | `ai.use` | — |

### AI — Suggestions Management

| Method | Endpoint | Description | Auth | Permissions | Notes |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/ai/suggestions` | List suggestions | Yes | `ai.use` | — |
| GET | `/api/v1/ai/suggestions/{public_id}` | suggestion details | Yes | `ai.use` | — |
| POST | `/api/v1/ai/suggestions/{public_id}/dismiss` | Reject suggestion | Yes | `ai.use` | — |
| POST | `/api/v1/ai/suggestions/{public_id}/preview-apply` | Preview apply | Yes | `ai.use` | — |
| POST | `/api/v1/ai/suggestions/{public_id}/apply-preview` 🔄 | Preview apply (alias) | Yes | `ai.use` | — |
| POST | `/api/v1/ai/suggestions/{public_id}/confirm` | Apply suggestion | Yes | `ai.use` | — |

### AI — Intent, Prompts, Schemas, Usage, Jobs

| Method | Endpoint | Description | Auth | Permissions | Notes |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/ai/intent-settings` | Intent settings | Yes | `ai.admin` | — |
| PATCH, PUT | `/api/v1/ai/intent-settings/{intent_code}` | Update intent | Yes | `ai.admin` | — |
| GET | `/api/v1/ai/prompt-templates` | Prompt templates | Yes | `ai.admin` | — |
| POST | `/api/v1/ai/prompt-templates` | Create template | Yes | `ai.admin` | — |
| PATCH, PUT | `/api/v1/ai/prompt-templates/{public_id}` | Update template | Yes | `ai.admin` | — |
| GET | `/api/v1/ai/json-schemas` | JSON schemas | Yes | `ai.admin` | — |
| POST | `/api/v1/ai/json-schemas` | Create schema | Yes | `ai.admin` | — |
| PATCH, PUT | `/api/v1/ai/json-schemas/{public_id}` | Update schema | Yes | `ai.admin` | — |
| GET | `/api/v1/ai/usage` | AI usage | Yes | `ai.view_cron_results` | — |
| GET | `/api/v1/ai/audit` | AI audit | Yes | `ai.view_cron_results` | — |
| GET | `/api/v1/ai/jobs` | AI tasks | Yes | `ai.view_cron_results` | — |
| GET | `/api/v1/ai/jobs/{public_id}` | AI job details | Yes | `ai.view_cron_results` | — |
| POST | `/api/v1/ai/jobs/{public_id}/retry` | Retry AI job | Yes | `ai.manage_cron_jobs` | — |
| POST | `/api/v1/ai/jobs/{job_code}/dry-run` | Dry-run AI job | Yes | `ai.manage_cron_jobs` | — |
| POST | `/api/v1/ai/jobs/{job_code}/run-once` | Run once | Yes | `ai.manage_cron_jobs` | — |

### Modules

Module objects returned by `GET /api/v1/modules` and `GET /api/v1/modules/{name}` include the author metadata fields `author` (author display name) and `author_url` (link to the author, e.g. a GitHub profile), alongside `name`, `version`, `vendor`, `title`, `description`, `category`, `is_active`, `status`, `installed_at` and `activated_at`.

| Method | Endpoint | Description | Auth | Permissions | Notes |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/modules` | List modules | Yes | `settings.manage` | — |
| GET | `/api/v1/modules/{name}` | Module info | Yes | `settings.manage` | — |
| POST | `/api/v1/modules/{name}/install` | Set module | Yes | `module.install` | — |
| POST | `/api/v1/modules/{name}/activate` | Activate module | Yes | `settings.manage` | — |
| POST | `/api/v1/modules/{name}/deactivate` | Deactivate module | Yes | `settings.manage` | — |
| POST | `/api/v1/modules/{name}/uninstall` | Delete module | Yes | `settings.manage` | — |
| POST | `/api/v1/modules/{name}/purge` | Purge module (delete files) | Yes | `settings.manage` | — |
| POST | `/api/v1/modules/bulk` | Bulk action on modules | Yes | `settings.manage` | Body: `action` + `modules[]` |
| GET | `/api/v1/modules/{name}/config` | Module configuration | Yes | `settings.manage` | — |
| PUT | `/api/v1/modules/{name}/config` | Update configuration | Yes | `settings.manage` | — |
| GET | `/api/v1/modules/{name}/health` | Module health check | Yes | `settings.manage` | — |
| GET | `/api/v1/modules/{name}/migrations` | Module migrations | Yes | `settings.manage` | — |
| GET | `/api/v1/modules/{name}/errors` | Module errors | Yes | `settings.manage` | — |
| DELETE | `/api/v1/modules/{name}/errors` | Clear errors | Yes | `settings.manage` | — |
| POST | `/api/v1/modules/queue/tick` | Process module jobs queue batch | Yes | `settings.manage` | Body: `limit`, `max_seconds` |
| GET | `/api/v1/modules/diagnostics` | System diagnostics for all modules | Yes | `settings.manage` | — |
| POST | `/api/v1/modules/install-from-url` | Set from URL | Yes | `module.install` | — |
| POST | `/api/v1/modules/install-from-file` | Set from file | Yes | `module.install` | — |

### Module marketplace

Module updates are separate from CRM core updates. The admin UI processes selected updates sequentially, one HTTP request per module. Batch `POST /api/v1/marketplace/update` (`full_codes` or `all`) and `POST /api/v1/modules/bulk` (`action=update`) process at most one module per request and return `remaining` plus `complete`; submit only `remaining` to continue. After a lost response, check the result before retrying. `GET /api/v1/modules/{name}` reports `registry_version` and `update_in_progress` in addition to the file `version`: completion requires the expected version in both sources and no update lock. `GET /api/v1/marketplace/updates?refresh=1` bypasses the Marketplace cache. Install, update, uninstall, activation, deactivation and configuration changes share a per-module lock. A concurrent operation returns HTTP 409 (`MODULE_OPERATION_BUSY`) without an automatic retry. Language packs use the same lock for their dictionaries, Marketplace proxy module and locale state; update archives are SHA-256 checked, restricted to the target locale and validated before each file is atomically replaced.

Proxy to the official module marketplace (`https://marketplace.tropatt.com`). The base URL comes from the server configuration (`TROPATT_MARKETPLACE_URL`) and never from request data. Catalog responses carry `status` (whether the marketplace is enabled, configured and reachable) plus normalized `items` and `meta` for pagination.

| Method | Endpoint | Description | Auth | Permissions | Notes |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/marketplace/catalog` | Marketplace catalog | Yes | `settings.manage` | Filters: `q`, `category`, `page`, `limit` |
| GET | `/api/v1/marketplace/categories` | Marketplace categories | Yes | `settings.manage` | — |
| GET | `/api/v1/marketplace/modules/{full_code}` | Marketplace module details | Yes | `settings.manage` | Includes published releases |
| GET | `/api/v1/marketplace/updates` | Installed modules with newer Marketplace releases | Yes | `settings.manage` | Includes language packs, updated through the dedicated safe dictionary installer |
| POST | `/api/v1/marketplace/install` | Install a marketplace module | Yes | `module.install` | Root only. Body: `full_code`, `activate` |
| POST | `/api/v1/marketplace/update` | Update one installed Marketplace module | Yes | `module.install` | Root only. Body: `full_code`; verifies package SHA-256 and module identity, preserves config/active state, restores old files and disables the module if update fails |

Install answers are explicit about the state of the installation: `ALREADY_INSTALLED` (409) when the module is registered, `MODULE_DISCOVERED_LOCALLY` (409) when its files are present but it is not registered (install it from the local copy, `POST /api/v1/modules/{code}/install` — the remote installer refuses an existing target directory), `MARKETPLACE_PACKAGE_MISMATCH` (502) when the published package declares a different module code than the catalog, and `INVALID_PARAM` (400) when `full_code` is not a `<vendor>.<module>` code.

### Ideas

| Method | Endpoint | Description | Auth | Permissions | Notes |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/ideas` | List ideas | Yes | `idea.view` | Filters: `status`, `q` |
| POST | `/api/v1/ideas` | Create idea | Yes | `idea.manage` | — |
| GET | `/api/v1/ideas/{public_id}` | idea details | Yes | `idea.view` | — |
| PATCH | `/api/v1/ideas/{public_id}` | Update idea | Yes | `idea.manage` | — |
| DELETE | `/api/v1/ideas/{public_id}` | Delete idea | Yes | `idea.manage` | — |
| POST | `/api/v1/ideas/{public_id}/vote` | Vote | Yes | `idea.manage` | — |
| PATCH | `/api/v1/ideas/{public_id}/status` | Change status | Yes | `idea.manage` | — |
| POST | `/api/v1/ideas/{public_id}/reset-analysis` | Reset AI analysis | Yes | `idea.manage` | — |
| GET, DELETE | `/api/v1/ideas/{public_id}/debug-log` | Debug log | Yes | `ai.admin` | — |
| GET | `/api/v1/ideas/{public_id}/questions` | Interview questions | Yes | `idea.view` | — |
| GET, POST, DELETE | `/api/v1/ideas/{public_id}/additional-questions` | Additional questions | Yes | `idea.manage` | — |
| GET, POST, DELETE | `/api/v1/ideas/{public_id}/gap-questions` | Gap questions | Yes | `idea.manage` | — |
| GET, POST, DELETE | `/api/v1/ideas/{public_id}/understanding-card` | Understanding card | Yes | `idea.manage` | — |
| GET, POST, DELETE | `/api/v1/ideas/{public_id}/refined-card` | Refined card | Yes | `idea.manage` | — |
| GET, POST, DELETE | `/api/v1/ideas/{public_id}/potential` | Potential assessment | Yes | `idea.manage` | — |
| GET, POST, DELETE | `/api/v1/ideas/{public_id}/risk-report` | Risk report | Yes | `idea.manage` | — |
| GET, POST, DELETE | `/api/v1/ideas/{public_id}/pitfalls` | Pitfalls analysis | Yes | `idea.manage` | — |
| GET, POST, DELETE | `/api/v1/ideas/{public_id}/implementation-plan` | Implementation plan | Yes | `idea.manage` | — |
| GET, POST, DELETE | `/api/v1/ideas/{public_id}/final-recommendation` | Final recommendation | Yes | `idea.manage` | — |
| GET, POST, DELETE | `/api/v1/ideas/{public_id}/suggested-tasks` | Suggested tasks | Yes | `idea.manage` | — |
| POST | `/api/v1/ideas/{public_id}/create-project-tasks` | Create tasks from idea | Yes | `idea.manage` | — |
| GET | `/api/v1/ideas/{public_id}/ai-iterations` | AI iterations | Yes | `idea.view` | — |
| POST, DELETE | `/api/v1/ideas/{public_id}/interview` | AI interview | Yes | `idea.manage` | — |
| POST | `/api/v1/ideas/{public_id}/interview-answers` | Save answers | Yes | `idea.manage` | — |
| POST | `/api/v1/ideas/{public_id}/comments` | Add comment | Yes | `idea.manage` | — |
| GET | `/api/v1/ideas/{public_id}/comments` | Idea comments | Yes | `idea.view` | — |

### Chat

| Method | Endpoint | Description | Auth | Permissions | Notes |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/chats` | List chats | Yes | `chat.use` | — |
| POST | `/api/v1/chats` | Create chat | Yes | `chat.use` | — |
| GET | `/api/v1/chats/unread-count` | Unread messages | Yes | `chat.use` | — |
| GET | `/api/v1/chats/{public_id}` | chat details | Yes | `chat.use` | — |
| PATCH | `/api/v1/chats/{public_id}/settings` | Chat settings | Yes | `chat.use` | — |
| GET | `/api/v1/chats/{public_id}/participants` | Chat participants | Yes | `chat.use` | — |
| GET | `/api/v1/chats/{public_id}/ai-run` | AI execution status and plan | Yes | `chat.use` | Participant and originating actor only; internal context never returned |
| POST | `/api/v1/chats/{public_id}/ai-run/step` | Advance, resume, confirm or cancel AI execution | Yes | `chat.use` | Body: `run_public_id`, `action` (`step`, `resume`, `confirm`, `cancel`), `confirmation_token` for confirm; one provider turn; persisted checkpoints and atomic lease |
| GET | `/api/v1/chats/{public_id}/messages` | Chat messages | Yes | `chat.use` | Cursor-based |
| POST | `/api/v1/chats/{public_id}/messages` | Send message | Yes | `chat.use` | — |
| GET | `/api/v1/chats/{public_id}/messages/{message_public_id}/history` | Message edit history | Yes | `chat.use` | Audit trail |
| PATCH | `/api/v1/chats/{public_id}/messages/{message_public_id}` | Edit message (author, within 60 min) | Yes | `chat.use` | History recorded; external users (client portal) may edit only their own message in a `project_client` chat they participate in |
| DELETE | `/api/v1/chats/{public_id}/messages/{message_public_id}` | Delete message (author, within 10 min) | Yes | `chat.use` | Soft-delete; external users (client portal) may delete only their own message in a `project_client` chat they participate in |
| POST | `/api/v1/chats/{public_id}/attachments` | Upload attachment | Yes | `chat.use` | `multipart/form-data` |
| GET | `/api/v1/chats/{public_id}/attachments/{file_public_id}/download` | Download attachment | Yes | `chat.use` | Binary |
| POST | `/api/v1/chats/{public_id}/read` | Mark as read | Yes | `chat.use` | — |
| POST | `/api/v1/chats/{public_id}/archive` | Archive chat | Yes | `chat.use` | — |
| POST | `/api/v1/chats/{public_id}/restore` | Restore chat | Yes | `chat.use` | — |

### Module: ActiveCollab migration (if installed)

| Method | Endpoint | Description | Auth | Permissions | Notes |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/_module/crm.activecollab-migration/connections` | List connections | Yes | `module.activecollab-migration.view` | — |
| POST | `/_module/crm.activecollab-migration/connections` | Create connection | Yes | `module.activecollab-migration.manage`, `module.activecollab-migration.secret_manage` | — |
| GET | `/_module/crm.activecollab-migration/connections/{public_id}` | connection details | Yes | `module.activecollab-migration.view` | — |
| PATCH | `/_module/crm.activecollab-migration/connections/{public_id}` | Update connection | Yes | `module.activecollab-migration.manage`, `module.activecollab-migration.secret_manage` | — |
| DELETE | `/_module/crm.activecollab-migration/connections/{public_id}` | Delete connection | Yes | `module.activecollab-migration.delete` | — |
| POST | `/_module/crm.activecollab-migration/connections/{public_id}/test` | Test connection | Yes | `module.activecollab-migration.manage` | — |
| GET | `/_module/crm.activecollab-migration/connections/{public_id}/workspaces` | List workspaces | Yes | `module.activecollab-migration.view` | — |
| POST | `/_module/crm.activecollab-migration/connections/{public_id}/discover` | Discover data | Yes | `module.activecollab-migration.run` | — |
| GET | `/_module/crm.activecollab-migration/connections/{public_id}/user-mappings` | User mappings | Yes | `module.activecollab-migration.view` | — |
| PATCH | `/_module/crm.activecollab-migration/connections/{public_id}/user-mappings/{mapping_id}` | Update user mapping | Yes | `module.activecollab-migration.manage` | — |
| GET | `/_module/crm.activecollab-migration/jobs` | List migration tasks | Yes | `module.activecollab-migration.view` | — |
| POST | `/_module/crm.activecollab-migration/jobs` | Create migration task | Yes | `module.activecollab-migration.run`, `project.manage`, `task.manage`, `import.manage` | — |
| GET | `/_module/crm.activecollab-migration/jobs/{public_id}` | migration task details | Yes | `module.activecollab-migration.view` | — |
| POST | `/_module/crm.activecollab-migration/jobs/{public_id}/run` | Start task | Yes | `module.activecollab-migration.run` | — |
| POST | `/_module/crm.activecollab-migration/jobs/{public_id}/pause` | Pause task | Yes | `module.activecollab-migration.run` | — |
| POST | `/_module/crm.activecollab-migration/jobs/{public_id}/resume` | Resume task | Yes | `module.activecollab-migration.run` | — |
| POST | `/_module/crm.activecollab-migration/jobs/{public_id}/cancel` | Cancel task | Yes | `module.activecollab-migration.run` | — |
| POST | `/_module/crm.activecollab-migration/jobs/{public_id}/retry-failed` | Retry failed items | Yes | `module.activecollab-migration.run` | — |
| POST | `/_module/crm.activecollab-migration/jobs/{public_id}/rollback` | Rollback task | Yes | `module.activecollab-migration.delete` | — |
| GET | `/_module/crm.activecollab-migration/jobs/{public_id}/items` | Task items | Yes | `module.activecollab-migration.view` | — |
| GET | `/_module/crm.activecollab-migration/jobs/{public_id}/logs` | Task logs | Yes | `module.activecollab-migration.view` | — |
| GET | `/_module/crm.activecollab-migration/jobs/{public_id}/report` | Task report | Yes | `module.activecollab-migration.report_view` | — |

### Module: Asana migration (if installed)

| Method | Endpoint | Description | Auth | Permissions | Notes |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/_module/crm.asana-migration/connections` | List connections | Yes | `module.asana-migration.view` | — |
| POST | `/_module/crm.asana-migration/connections` | Create connection | Yes | `module.asana-migration.manage`, `module.asana-migration.secret_manage` | — |
| GET | `/_module/crm.asana-migration/connections/{public_id}` | connection details | Yes | `module.asana-migration.view` | — |
| PATCH | `/_module/crm.asana-migration/connections/{public_id}` | Update connection | Yes | `module.asana-migration.manage`, `module.asana-migration.secret_manage` | — |
| DELETE | `/_module/crm.asana-migration/connections/{public_id}` | Delete connection | Yes | `module.asana-migration.delete` | — |
| POST | `/_module/crm.asana-migration/connections/{public_id}/test` | Test connection | Yes | `module.asana-migration.manage` | — |
| GET | `/_module/crm.asana-migration/connections/{public_id}/workspaces` | List workspaces | Yes | `module.asana-migration.view` | — |
| POST | `/_module/crm.asana-migration/connections/{public_id}/discover` | Discover data | Yes | `module.asana-migration.run` | — |
| GET | `/_module/crm.asana-migration/connections/{public_id}/user-mappings` | User mappings | Yes | `module.asana-migration.view` | — |
| PATCH | `/_module/crm.asana-migration/connections/{public_id}/user-mappings/{mapping_id}` | Update user mapping | Yes | `module.asana-migration.manage` | — |
| GET | `/_module/crm.asana-migration/jobs` | List migration tasks | Yes | `module.asana-migration.view` | — |
| POST | `/_module/crm.asana-migration/jobs` | Create migration task | Yes | `module.asana-migration.run`, `project.manage`, `task.manage`, `import.manage` | — |
| GET | `/_module/crm.asana-migration/jobs/{public_id}` | migration task details | Yes | `module.asana-migration.view` | — |
| POST | `/_module/crm.asana-migration/jobs/{public_id}/run` | Start task | Yes | `module.asana-migration.run` | — |
| POST | `/_module/crm.asana-migration/jobs/{public_id}/pause` | Pause task | Yes | `module.asana-migration.run` | — |
| POST | `/_module/crm.asana-migration/jobs/{public_id}/resume` | Resume task | Yes | `module.asana-migration.run` | — |
| POST | `/_module/crm.asana-migration/jobs/{public_id}/cancel` | Cancel task | Yes | `module.asana-migration.run` | — |
| POST | `/_module/crm.asana-migration/jobs/{public_id}/retry-failed` | Retry failed items | Yes | `module.asana-migration.run` | — |
| POST | `/_module/crm.asana-migration/jobs/{public_id}/rollback` | Rollback task | Yes | `module.asana-migration.delete` | — |
| GET | `/_module/crm.asana-migration/jobs/{public_id}/items` | Task items | Yes | `module.asana-migration.view` | — |
| GET | `/_module/crm.asana-migration/jobs/{public_id}/logs` | Task logs | Yes | `module.asana-migration.view` | — |
| GET | `/_module/crm.asana-migration/jobs/{public_id}/report` | Task report | Yes | `module.asana-migration.report_view` | — |

### Module: Bitrix24 migration (if installed)

| Method | Endpoint | Description | Auth | Permissions | Notes |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/_module/crm.bitrix24-migration/connections` | List connections | Yes | `module.bitrix24-migration.view` | — |
| POST | `/_module/crm.bitrix24-migration/connections` | Create connection | Yes | `module.bitrix24-migration.manage`, `module.bitrix24-migration.secret_manage` | — |
| GET | `/_module/crm.bitrix24-migration/connections/{public_id}` | connection details | Yes | `module.bitrix24-migration.view` | — |
| PATCH | `/_module/crm.bitrix24-migration/connections/{public_id}` | Update connection | Yes | `module.bitrix24-migration.manage`, `module.bitrix24-migration.secret_manage` | — |
| DELETE | `/_module/crm.bitrix24-migration/connections/{public_id}` | Delete connection | Yes | `module.bitrix24-migration.delete` | — |
| POST | `/_module/crm.bitrix24-migration/connections/{public_id}/test` | Test connection | Yes | `module.bitrix24-migration.manage` | — |
| POST | `/_module/crm.bitrix24-migration/connections/{public_id}/discover` | Discover data | Yes | `module.bitrix24-migration.run` | — |
| GET | `/_module/crm.bitrix24-migration/connections/{public_id}/user-mappings` | User mappings | Yes | `module.bitrix24-migration.view` | — |
| PATCH | `/_module/crm.bitrix24-migration/connections/{public_id}/user-mappings/{mapping_id}` | Update user mapping | Yes | `module.bitrix24-migration.manage` | — |
| GET | `/_module/crm.bitrix24-migration/jobs` | List migration tasks | Yes | `module.bitrix24-migration.view` | — |
| POST | `/_module/crm.bitrix24-migration/jobs` | Create migration task | Yes | `module.bitrix24-migration.run` | — |
| GET | `/_module/crm.bitrix24-migration/jobs/{public_id}` | migration task details | Yes | `module.bitrix24-migration.view` | — |
| POST | `/_module/crm.bitrix24-migration/jobs/{public_id}/run` | Start task | Yes | `module.bitrix24-migration.run` | — |
| POST | `/_module/crm.bitrix24-migration/jobs/{public_id}/pause` | Pause task | Yes | `module.bitrix24-migration.run` | — |
| POST | `/_module/crm.bitrix24-migration/jobs/{public_id}/resume` | Resume task | Yes | `module.bitrix24-migration.run` | — |
| POST | `/_module/crm.bitrix24-migration/jobs/{public_id}/cancel` | Cancel task | Yes | `module.bitrix24-migration.run` | — |
| POST | `/_module/crm.bitrix24-migration/jobs/{public_id}/retry-failed` | Retry failed items | Yes | `module.bitrix24-migration.run` | — |
| POST | `/_module/crm.bitrix24-migration/jobs/{public_id}/rollback` | Rollback task | Yes | `module.bitrix24-migration.delete` | — |
| GET | `/_module/crm.bitrix24-migration/jobs/{public_id}/items` | Task items | Yes | `module.bitrix24-migration.view` | — |
| GET | `/_module/crm.bitrix24-migration/jobs/{public_id}/logs` | Task logs | Yes | `module.bitrix24-migration.view` | — |
| GET | `/_module/crm.bitrix24-migration/jobs/{public_id}/report` | Task report | Yes | `module.bitrix24-migration.report_view` | — |

### Module: ClickUp migration (if installed)

| Method | Endpoint | Description | Auth | Permissions | Notes |
|-------|----------|------------|:---:|-------------|----------|
| POST | `/_module/crm.clickup-migration/oauth/authorize-url` | OAuth authorization URL | Yes | `module.clickup-migration.manage`, `module.clickup-migration.secret_manage` | — |
| POST | `/_module/crm.clickup-migration/oauth/exchange` | Exchange OAuth code | Yes | `module.clickup-migration.manage`, `module.clickup-migration.secret_manage` | — |
| GET | `/_module/crm.clickup-migration/connections` | List connections | Yes | `module.clickup-migration.view` | — |
| POST | `/_module/crm.clickup-migration/connections` | Create connection | Yes | `module.clickup-migration.manage`, `module.clickup-migration.secret_manage` | — |
| GET | `/_module/crm.clickup-migration/connections/{public_id}` | connection details | Yes | `module.clickup-migration.view` | — |
| PATCH | `/_module/crm.clickup-migration/connections/{public_id}` | Update connection | Yes | `module.clickup-migration.manage`, `module.clickup-migration.secret_manage` | — |
| DELETE | `/_module/crm.clickup-migration/connections/{public_id}` | Delete connection | Yes | `module.clickup-migration.delete` | — |
| POST | `/_module/crm.clickup-migration/connections/{public_id}/test` | Test connection | Yes | `module.clickup-migration.manage` | — |
| GET | `/_module/crm.clickup-migration/connections/{public_id}/projects` | Discover data | Yes | `module.clickup-migration.view` | — |
| GET | `/_module/crm.clickup-migration/connections/{public_id}/user-mappings` | User mappings | Yes | `module.clickup-migration.view` | — |
| PATCH | `/_module/crm.clickup-migration/connections/{public_id}/user-mappings/{mapping_id}` | Update user mapping | Yes | `module.clickup-migration.manage` | — |
| GET | `/_module/crm.clickup-migration/jobs` | List migration tasks | Yes | `module.clickup-migration.view` | — |
| POST | `/_module/crm.clickup-migration/jobs` | Create migration task | Yes | `module.clickup-migration.run`, `project.manage`, `task.manage`, `import.manage` | — |
| GET | `/_module/crm.clickup-migration/jobs/{public_id}` | migration task details | Yes | `module.clickup-migration.view` | — |
| POST | `/_module/crm.clickup-migration/jobs/{public_id}/run` | Start task | Yes | `module.clickup-migration.run` | — |
| POST | `/_module/crm.clickup-migration/jobs/{public_id}/pause` | Pause task | Yes | `module.clickup-migration.run` | — |
| POST | `/_module/crm.clickup-migration/jobs/{public_id}/resume` | Resume task | Yes | `module.clickup-migration.run` | — |
| POST | `/_module/crm.clickup-migration/jobs/{public_id}/cancel` | Cancel task | Yes | `module.clickup-migration.run` | — |
| POST | `/_module/crm.clickup-migration/jobs/{public_id}/retry-failed` | Retry failed items | Yes | `module.clickup-migration.run` | — |
| POST | `/_module/crm.clickup-migration/jobs/{public_id}/rollback` | Rollback task | Yes | `module.clickup-migration.delete` | — |
| GET | `/_module/crm.clickup-migration/jobs/{public_id}/items` | Task items | Yes | `module.clickup-migration.view` | — |
| GET | `/_module/crm.clickup-migration/jobs/{public_id}/logs` | Task logs | Yes | `module.clickup-migration.view` | — |
| GET | `/_module/crm.clickup-migration/jobs/{public_id}/report` | Task report | Yes | `module.clickup-migration.report_view` | — |

### Module: Confluence migration (if installed)

| Method | Endpoint | Description | Auth | Permissions | Notes |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/_module/crm.confluence-migration/connections` | List connections | Yes | — | — |
| POST | `/_module/crm.confluence-migration/connections` | Create connection | Yes | `module.confluence-migration.manage`, `module.confluence-migration.secret_manage` | — |
| GET | `/_module/crm.confluence-migration/connections/{public_id}` | connection details | Yes | — | — |
| PATCH | `/_module/crm.confluence-migration/connections/{public_id}` | Update connection | Yes | `module.confluence-migration.manage`, `module.confluence-migration.secret_manage` | — |
| DELETE | `/_module/crm.confluence-migration/connections/{public_id}` | Delete connection | Yes | `module.confluence-migration.delete` | — |
| POST | `/_module/crm.confluence-migration/connections/{public_id}/test` | Test connection | Yes | `module.confluence-migration.manage` | — |
| POST | `/_module/crm.confluence-migration/connections/{public_id}/discover` | Discover spaces | Yes | `module.confluence-migration.run` | — |
| GET | `/_module/crm.confluence-migration/jobs` | List migration tasks | Yes | — | — |
| POST | `/_module/crm.confluence-migration/jobs` | Create migration task | Yes | `module.confluence-migration.run`, `knowledge.import`, `knowledge.create`, `knowledge.edit`, `knowledge.publish` | — |
| GET | `/_module/crm.confluence-migration/jobs/{public_id}` | migration task details | Yes | — | — |
| POST | `/_module/crm.confluence-migration/jobs/{public_id}/start` | Start task | Yes | `module.confluence-migration.run` | — |
| POST | `/_module/crm.confluence-migration/jobs/{public_id}/pause` | Pause task | Yes | `module.confluence-migration.run` | — |
| POST | `/_module/crm.confluence-migration/jobs/{public_id}/resume` | Resume task | Yes | `module.confluence-migration.run` | — |
| POST | `/_module/crm.confluence-migration/jobs/{public_id}/cancel` | Cancel task | Yes | `module.confluence-migration.run` | — |
| POST | `/_module/crm.confluence-migration/jobs/{public_id}/retry-failed` | Retry failed items | Yes | `module.confluence-migration.run` | — |
| GET | `/_module/crm.confluence-migration/jobs/{public_id}/items` | Task items | Yes | — | — |
| GET | `/_module/crm.confluence-migration/jobs/{public_id}/logs` | Task logs | Yes | — | — |
| GET | `/_module/crm.confluence-migration/jobs/{public_id}/report` | Task report | Yes | — | — |
| GET | `/_module/crm.confluence-migration/jobs/{public_id}/unresolved-links` | Unresolved links | Yes | — | — |
| GET | `/_module/crm.confluence-migration/jobs/{public_id}/unsupported-macros` | Unsupported macros | Yes | — | — |
| GET | `/_module/crm.confluence-migration/jobs/{public_id}/download-report` | Download report | Yes | — | — |
| GET | `/_module/crm.confluence-migration/connections/{public_id}/user-mappings` | User mappings | Yes | — | — |
| PATCH | `/_module/crm.confluence-migration/connections/{public_id}/user-mappings/{mapping_id}` | Update user mapping | Yes | `module.confluence-migration.manage` | — |
| GET | `/_module/crm.confluence-migration/connections/{public_id}/group-mappings` | Group mappings | Yes | — | — |
| PATCH | `/_module/crm.confluence-migration/connections/{public_id}/group-mappings/{mapping_id}` | Update group mapping | Yes | `module.confluence-migration.manage` | — |
| GET | `/_module/crm.confluence-migration/settings` | Module settings | Yes | — | — |
| PATCH | `/_module/crm.confluence-migration/settings` | Update settings | Yes | `module.confluence-migration.manage` | — |

### Module: Draw.io diagrams (if installed)

| Method | Endpoint | Description | Auth | Permissions | Notes |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/_module/crm.drawio/diagrams` | List diagrams | Yes | `module.drawio.view` | — |
| POST | `/_module/crm.drawio/diagrams` | Create diagram | Yes | `module.drawio.manage` | — |
| GET | `/_module/crm.drawio/diagrams/{public_id}` | Diagram details | Yes | `module.drawio.view` | — |
| PATCH | `/_module/crm.drawio/diagrams/{public_id}` | Update diagram | Yes | `module.drawio.manage` | — |
| DELETE | `/_module/crm.drawio/diagrams/{public_id}` | Delete diagram | Yes | `module.drawio.manage` | — |

### Module: E-commerce gateway (if installed)

Store-to-CRM ingestion is authenticated with an HMAC-SHA256 signature over the store secret instead of a user Bearer token, so the ingestion routes are public at the router level and are verified inside the module.

| Method | Endpoint | Description | Auth | Permissions | Notes |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/_module/crm.ecommerce-gateway/v1/ping` | Protocol handshake | No | — | Signed by store key |
| POST | `/_module/crm.ecommerce-gateway/v1/orders` | Ingest an order | No | — | Signed by store key; idempotent (201 accepted / 200 duplicate) |
| POST | `/_module/crm.ecommerce-gateway/v1/quick-orders` | Ingest a one-click purchase | No | — | Signed by store key; idempotent |
| POST | `/_module/crm.ecommerce-gateway/v1/callbacks` | Ingest a callback request | No | — | Signed by store key; idempotent |
| POST | `/_module/crm.ecommerce-gateway/v1/feedback` | Ingest a feedback form | No | — | Signed by store key; idempotent |
| POST | `/_module/crm.ecommerce-gateway/v1/forms` | Ingest a custom form or lead | No | — | Signed by store key; idempotent |
| POST | `/_module/crm.ecommerce-gateway/v1/stock` | Ingest a stock batch (the CRM side of the connector `syncStock`) | No | — | Signed by store key; up to 500 lines; idempotent per `{store_key}:stock:{sku}` |
| GET | `/_module/crm.ecommerce-gateway/v1/stores` | List stores | Yes | `module.ecommerce-gateway.view` | — |
| POST | `/_module/crm.ecommerce-gateway/v1/stores` | Create store | Yes | `module.ecommerce-gateway.manage`, `module.ecommerce-gateway.secret_manage` | Secret returned once |
| GET | `/_module/crm.ecommerce-gateway/v1/stores/{public_id}` | Store details | Yes | `module.ecommerce-gateway.view` | — |
| PATCH | `/_module/crm.ecommerce-gateway/v1/stores/{public_id}` | Update store | Yes | `module.ecommerce-gateway.manage` | — |
| DELETE | `/_module/crm.ecommerce-gateway/v1/stores/{public_id}` | Delete store | Yes | `module.ecommerce-gateway.manage` | Soft delete |
| POST | `/_module/crm.ecommerce-gateway/v1/stores/{public_id}/rotate-secret` | Rotate store secret | Yes | `module.ecommerce-gateway.manage`, `module.ecommerce-gateway.secret_manage` | 1h grace period |
| GET | `/_module/crm.ecommerce-gateway/v1/stores/{public_id}/status-mappings` | Store status mappings | Yes | `module.ecommerce-gateway.view` | — |
| PUT | `/_module/crm.ecommerce-gateway/v1/stores/{public_id}/status-mappings` | Save status mappings | Yes | `module.ecommerce-gateway.manage` | — |
| GET | `/_module/crm.ecommerce-gateway/v1/stores/{public_id}/sync-log` | Store sync log and outbox | Yes | `module.ecommerce-gateway.view` | — |
| POST | `/_module/crm.ecommerce-gateway/v1/stores/{public_id}/sync-log/{log_id}/retry` | Retry failed sync packet | Yes | `module.ecommerce-gateway.manage` | — |
| POST | `/_module/crm.ecommerce-gateway/v1/stores/{public_id}/ping-test` | Test connectivity to store | Yes | `module.ecommerce-gateway.manage` | — |

### Module: GitHub (if installed)

| Method | Endpoint | Description | Auth | Permissions | Notes |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/_module/crm.github-integration/connections` | List connections | Yes | `module.github-integration.view` | — |
| POST | `/_module/crm.github-integration/connections` | Create connection | Yes | `module.github-integration.manage`, `module.github-integration.secret_manage` | — |
| PATCH | `/_module/crm.github-integration/connections/{public_id}` | Update connection | Yes | `module.github-integration.manage` | — |
| DELETE | `/_module/crm.github-integration/connections/{public_id}` | Delete connection | Yes | `module.github-integration.manage` | — |
| POST | `/_module/crm.github-integration/connections/{public_id}/test` | Test connection | Yes | `module.github-integration.manage` | — |
| POST | `/_module/crm.github-integration/connections/{public_id}/discover` | Discover repositories | Yes | `module.github-integration.manage` | — |
| GET | `/_module/crm.github-integration/links` | List repo links | Yes | `module.github-integration.view` | — |
| POST | `/_module/crm.github-integration/links` | Create repo link | Yes | `module.github-integration.manage`, `project.manage`, `task.manage` | — |
| DELETE | `/_module/crm.github-integration/links/{public_id}` | Delete repo link | Yes | `module.github-integration.manage` | — |
| POST | `/_module/crm.github-integration/links/{public_id}/sync` | Sync now | Yes | `module.github-integration.run`, `project.manage`, `task.manage` | — |
| GET | `/_module/crm.github-integration/links/{public_id}/logs` | Link logs | Yes | `module.github-integration.view` | — |
| POST | `/_module/crm.github-integration/webhook/{public_id}` | Incoming webhook | No | — | HMAC-verified |

### Module: GitLab (if installed)

| Method | Endpoint | Description | Auth | Permissions | Notes |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/_module/crm.gitlab-integration/connections` | List connections | Yes | `module.gitlab-integration.view` | — |
| POST | `/_module/crm.gitlab-integration/connections` | Create connection | Yes | `module.gitlab-integration.manage`, `module.gitlab-integration.secret_manage` | — |
| PATCH | `/_module/crm.gitlab-integration/connections/{public_id}` | Update connection | Yes | `module.gitlab-integration.manage` | — |
| DELETE | `/_module/crm.gitlab-integration/connections/{public_id}` | Delete connection | Yes | `module.gitlab-integration.manage` | — |
| POST | `/_module/crm.gitlab-integration/connections/{public_id}/test` | Test connection | Yes | `module.gitlab-integration.manage` | — |
| POST | `/_module/crm.gitlab-integration/connections/{public_id}/discover` | Discover projects | Yes | `module.gitlab-integration.manage` | — |
| GET | `/_module/crm.gitlab-integration/links` | List project links | Yes | `module.gitlab-integration.view` | — |
| POST | `/_module/crm.gitlab-integration/links` | Create project link | Yes | `module.gitlab-integration.manage`, `project.manage`, `task.manage` | — |
| DELETE | `/_module/crm.gitlab-integration/links/{public_id}` | Delete project link | Yes | `module.gitlab-integration.manage` | — |
| POST | `/_module/crm.gitlab-integration/links/{public_id}/sync` | Sync now | Yes | `module.gitlab-integration.run`, `project.manage`, `task.manage` | — |
| GET | `/_module/crm.gitlab-integration/links/{public_id}/logs` | Link logs | Yes | `module.gitlab-integration.view` | — |
| POST | `/_module/crm.gitlab-integration/webhook/{public_id}` | Incoming webhook | No | — | Token-verified |

### Module: Google Calendar (if installed)

| Method | Endpoint | Description | Auth | Permissions | Notes |
|-------|----------|------------|:---:|-------------|----------|
| POST | `/_module/crm.google-calendar/oauth/start` | OAuth start | Yes | `module.google-calendar.manage` | — |
| GET | `/_module/crm.google-calendar/oauth/callback` | OAuth callback | Yes | `module.google-calendar.manage` | — |
| GET | `/_module/crm.google-calendar/connections` | List connections | Yes | `module.google-calendar.view` | — |
| PUT | `/_module/crm.google-calendar/credentials` | Save credentials | Yes | `module.google-calendar.manage` | — |
| DELETE | `/_module/crm.google-calendar/credentials` | Delete credentials | Yes | `module.google-calendar.manage` | — |
| DELETE | `/_module/crm.google-calendar/connections/{public_id}` | Disable | Yes | `module.google-calendar.manage` | — |
| POST | `/_module/crm.google-calendar/connections/{public_id}/test` | Test connection | Yes | `module.google-calendar.manage` | — |
| POST | `/_module/crm.google-calendar/connections/{public_id}/sync` | Synchronization | Yes | `module.google-calendar.sync` | — |
| PATCH | `/_module/crm.google-calendar/calendars/{public_id}` | Update calendar | Yes | `module.google-calendar.manage` | — |
| POST | `/_module/crm.google-calendar/webhook` | Receive webhook | No | — | — |

### Module: Jira migration (if installed)

| Method | Endpoint | Description | Auth | Permissions | Notes |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/_module/crm.jira-migration/connections` | List connections | Yes | — | — |
| POST | `/_module/crm.jira-migration/connections` | Create connection | Yes | `module.jira-migration.manage`, `module.jira-migration.secret_manage` | — |
| GET | `/_module/crm.jira-migration/connections/{public_id}` | connection details | Yes | — | — |
| PATCH | `/_module/crm.jira-migration/connections/{public_id}` | Update connection | Yes | `module.jira-migration.manage`, `module.jira-migration.secret_manage` | — |
| DELETE | `/_module/crm.jira-migration/connections/{public_id}` | Delete connection | Yes | `module.jira-migration.delete` | — |
| POST | `/_module/crm.jira-migration/connections/{public_id}/test` | Test connection | Yes | `module.jira-migration.manage` | — |
| POST | `/_module/crm.jira-migration/discover` | Discover data | Yes | `module.jira-migration.view` | — |
| POST | `/_module/crm.jira-migration/dry-run` | Dry-run migration | Yes | `module.jira-migration.run` | — |
| GET | `/_module/crm.jira-migration/jobs` | List migration tasks | Yes | — | — |
| POST | `/_module/crm.jira-migration/jobs` | Create migration task | Yes | `module.jira-migration.run` | — |
| GET | `/_module/crm.jira-migration/jobs/{public_id}` | migration task details | Yes | — | — |
| POST | `/_module/crm.jira-migration/jobs/{public_id}/run` | Start task | Yes | `module.jira-migration.run` | — |
| POST | `/_module/crm.jira-migration/jobs/{public_id}/pause` | Pause task | Yes | `module.jira-migration.run` | — |
| POST | `/_module/crm.jira-migration/jobs/{public_id}/cancel` | Cancel task | Yes | `module.jira-migration.run` | — |
| POST | `/_module/crm.jira-migration/jobs/{public_id}/retry-failed` | Retry failed items | Yes | `module.jira-migration.run` | — |
| GET | `/_module/crm.jira-migration/jobs/{public_id}/items` | Task items | Yes | — | — |
| GET | `/_module/crm.jira-migration/jobs/{public_id}/logs` | Task logs | Yes | — | — |
| GET | `/_module/crm.jira-migration/jobs/{public_id}/report` | Task report | Yes | — | — |
| GET | `/_module/crm.jira-migration/mappings` | Mappings | Yes | — | — |
| POST | `/_module/crm.jira-migration/mappings/discover` | Discover mappings | Yes | `module.jira-migration.manage` | — |
| PATCH | `/_module/crm.jira-migration/mappings/{public_id}` | Update mapping | Yes | `module.jira-migration.manage` | — |
| GET | `/_module/crm.jira-migration/unresolved` | Unresolved items | Yes | — | — |

### Module: Kaiten migration (if installed)

| Method | Endpoint | Description | Auth | Permissions | Notes |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/_module/crm.kaiten-migration/connections` | List connections | Yes | `module.kaiten-migration.view` | — |
| POST | `/_module/crm.kaiten-migration/connections` | Create connection | Yes | `module.kaiten-migration.manage`, `module.kaiten-migration.secret_manage` | — |
| GET | `/_module/crm.kaiten-migration/connections/{public_id}` | connection details | Yes | `module.kaiten-migration.view` | — |
| PATCH | `/_module/crm.kaiten-migration/connections/{public_id}` | Update connection | Yes | `module.kaiten-migration.manage`, `module.kaiten-migration.secret_manage` | — |
| DELETE | `/_module/crm.kaiten-migration/connections/{public_id}` | Delete connection | Yes | `module.kaiten-migration.delete` | — |
| POST | `/_module/crm.kaiten-migration/connections/{public_id}/test` | Test connection | Yes | `module.kaiten-migration.manage` | — |
| GET | `/_module/crm.kaiten-migration/connections/{public_id}/spaces` | List spaces | Yes | `module.kaiten-migration.view` | — |
| GET | `/_module/crm.kaiten-migration/connections/{public_id}/workspaces` | List workspaces | Yes | `module.kaiten-migration.view` | — |
| POST | `/_module/crm.kaiten-migration/connections/{public_id}/discover` | Discover data | Yes | `module.kaiten-migration.run` | — |
| GET | `/_module/crm.kaiten-migration/connections/{public_id}/user-mappings` | User mappings | Yes | `module.kaiten-migration.view` | — |
| PATCH | `/_module/crm.kaiten-migration/connections/{public_id}/user-mappings/{mapping_id}` | Update user mapping | Yes | `module.kaiten-migration.manage` | — |
| GET | `/_module/crm.kaiten-migration/jobs` | List migration tasks | Yes | `module.kaiten-migration.view` | — |
| POST | `/_module/crm.kaiten-migration/jobs` | Create migration task | Yes | `module.kaiten-migration.run`, `project.manage`, `task.manage`, `import.manage` | — |
| GET | `/_module/crm.kaiten-migration/jobs/{public_id}` | migration task details | Yes | `module.kaiten-migration.view` | — |
| POST | `/_module/crm.kaiten-migration/jobs/{public_id}/run` | Start task | Yes | `module.kaiten-migration.run` | — |
| POST | `/_module/crm.kaiten-migration/jobs/{public_id}/pause` | Pause task | Yes | `module.kaiten-migration.run` | — |
| POST | `/_module/crm.kaiten-migration/jobs/{public_id}/resume` | Resume task | Yes | `module.kaiten-migration.run` | — |
| POST | `/_module/crm.kaiten-migration/jobs/{public_id}/cancel` | Cancel task | Yes | `module.kaiten-migration.run` | — |
| POST | `/_module/crm.kaiten-migration/jobs/{public_id}/retry-failed` | Retry failed items | Yes | `module.kaiten-migration.run` | — |
| POST | `/_module/crm.kaiten-migration/jobs/{public_id}/rollback` | Rollback task | Yes | `module.kaiten-migration.delete` | — |
| GET | `/_module/crm.kaiten-migration/jobs/{public_id}/items` | Task items | Yes | `module.kaiten-migration.view` | — |
| GET | `/_module/crm.kaiten-migration/jobs/{public_id}/logs` | Task logs | Yes | `module.kaiten-migration.view` | — |
| GET | `/_module/crm.kaiten-migration/jobs/{public_id}/report` | Task report | Yes | `module.kaiten-migration.report_view` | — |

### Module: Linear migration (if installed)

| Method | Endpoint | Description | Auth | Permissions | Notes |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/_module/crm.linear-migration/connections` | List connections | Yes | `module.linear-migration.view` | — |
| POST | `/_module/crm.linear-migration/connections` | Create connection | Yes | `module.linear-migration.manage`, `module.linear-migration.secret_manage` | — |
| GET | `/_module/crm.linear-migration/connections/{public_id}` | Connection details | Yes | `module.linear-migration.view` | — |
| PATCH | `/_module/crm.linear-migration/connections/{public_id}` | Update connection | Yes | `module.linear-migration.manage` | — |
| DELETE | `/_module/crm.linear-migration/connections/{public_id}` | Delete connection | Yes | `module.linear-migration.delete` | — |
| POST | `/_module/crm.linear-migration/connections/{public_id}/test` | Test connection | Yes | `module.linear-migration.manage` | — |
| POST | `/_module/crm.linear-migration/connections/{public_id}/discover` | Discover data | Yes | `module.linear-migration.run` | — |
| GET | `/_module/crm.linear-migration/jobs` | List migration jobs | Yes | `module.linear-migration.view` | — |
| POST | `/_module/crm.linear-migration/jobs` | Create migration job | Yes | `module.linear-migration.run`, `project.manage`, `task.manage` | — |
| GET | `/_module/crm.linear-migration/jobs/{public_id}` | Job details | Yes | `module.linear-migration.view` | — |
| POST | `/_module/crm.linear-migration/jobs/{public_id}/run` | Run job | Yes | `module.linear-migration.run`, `project.manage`, `task.manage` | — |
| GET | `/_module/crm.linear-migration/jobs/{public_id}/items` | Job items | Yes | `module.linear-migration.view` | — |
| GET | `/_module/crm.linear-migration/jobs/{public_id}/logs` | Job logs | Yes | `module.linear-migration.view` | — |

### Module: Notion migration (if installed)

| Method | Endpoint | Description | Auth | Permissions | Notes |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/_module/crm.notion-migration/connections` | List connections | Yes | — | — |
| POST | `/_module/crm.notion-migration/connections` | Create connection | Yes | `module.notion-migration.manage`, `module.notion-migration.secret_manage` | — |
| GET | `/_module/crm.notion-migration/connections/{public_id}` | Connection details | Yes | — | — |
| PATCH | `/_module/crm.notion-migration/connections/{public_id}` | Update connection | Yes | `module.notion-migration.manage`, `module.notion-migration.secret_manage` | — |
| DELETE | `/_module/crm.notion-migration/connections/{public_id}` | Delete connection | Yes | `module.notion-migration.delete` | — |
| POST | `/_module/crm.notion-migration/connections/{public_id}/test` | Test connection | Yes | `module.notion-migration.manage` | — |
| POST | `/_module/crm.notion-migration/connections/{public_id}/discover` | Discover objects | Yes | `module.notion-migration.run` | — |
| GET | `/_module/crm.notion-migration/jobs` | List migration jobs | Yes | — | — |
| POST | `/_module/crm.notion-migration/jobs` | Create migration job | Yes | `module.notion-migration.run`, `knowledge.import`, `knowledge.create`, `knowledge.edit`, `knowledge.publish` | — |
| GET | `/_module/crm.notion-migration/jobs/{public_id}` | Job details | Yes | — | — |
| POST | `/_module/crm.notion-migration/jobs/{public_id}/start` | Start job | Yes | `module.notion-migration.run` | — |
| POST | `/_module/crm.notion-migration/jobs/{public_id}/pause` | Pause job | Yes | `module.notion-migration.run` | — |
| POST | `/_module/crm.notion-migration/jobs/{public_id}/resume` | Resume job | Yes | `module.notion-migration.run` | — |
| POST | `/_module/crm.notion-migration/jobs/{public_id}/cancel` | Cancel job | Yes | `module.notion-migration.run` | — |
| POST | `/_module/crm.notion-migration/jobs/{public_id}/retry-failed` | Retry failed items | Yes | `module.notion-migration.run` | — |
| GET | `/_module/crm.notion-migration/jobs/{public_id}/items` | Job items | Yes | — | — |
| GET | `/_module/crm.notion-migration/jobs/{public_id}/logs` | Job logs | Yes | — | — |
| GET | `/_module/crm.notion-migration/jobs/{public_id}/report` | Job report | Yes | — | — |
| GET | `/_module/crm.notion-migration/jobs/{public_id}/download-report` | Download report | Yes | — | — |
| GET | `/_module/crm.notion-migration/connections/{public_id}/user-mappings` | User mappings | Yes | — | — |
| PATCH | `/_module/crm.notion-migration/connections/{public_id}/user-mappings/{mapping_id}` | Update user mapping | Yes | `module.notion-migration.manage` | — |
| GET | `/_module/crm.notion-migration/settings` | Module settings | Yes | — | — |
| PATCH | `/_module/crm.notion-migration/settings` | Update settings | Yes | `module.notion-migration.manage` | — |

### Module: Raycast (if installed)

| Method | Endpoint | Description | Auth | Permissions | Notes |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/_module/crm.raycast/config` | MCP connection config | Yes | `module.raycast.view` | — |

### Module: Shtab.app migration (if installed)

| Method | Endpoint | Description | Auth | Permissions | Notes |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/_module/crm.shtab-migration/connections` | List connections | Yes | `module.shtab-migration.view` | — |
| POST | `/_module/crm.shtab-migration/connections` | Create connection | Yes | `module.shtab-migration.manage` | — |
| GET | `/_module/crm.shtab-migration/connections/{public_id}` | connection details | Yes | `module.shtab-migration.view` | — |
| GET | `/_module/crm.shtab-migration/connections/{public_id}/test` | Test connection | Yes | `module.shtab-migration.view` | — |
| GET | `/_module/crm.shtab-migration/connections/{public_id}/user-mappings` | User mappings | Yes | `module.shtab-migration.view` | — |
| GET | `/_module/crm.shtab-migration/connections/{public_id}/crm-users` | CRM users | Yes | `module.shtab-migration.view` | — |
| PATCH | `/_module/crm.shtab-migration/connections/{public_id}/user-mappings/{mapping_id}` | Update user mapping | Yes | `module.shtab-migration.manage` | — |
| DELETE | `/_module/crm.shtab-migration/connections/{public_id}` | Delete connection | Yes | `module.shtab-migration.delete` | — |
| GET | `/_module/crm.shtab-migration/jobs` | List migration tasks | Yes | `module.shtab-migration.view` | — |
| POST | `/_module/crm.shtab-migration/jobs` | Create migration task | Yes | `module.shtab-migration.run`, `project.manage`, `task.manage`, `import.manage` | — |
| GET | `/_module/crm.shtab-migration/jobs/{public_id}` | migration task details | Yes | `module.shtab-migration.view` | — |
| POST | `/_module/crm.shtab-migration/jobs/{public_id}/run` | Start task | Yes | `module.shtab-migration.run` | — |
| POST | `/_module/crm.shtab-migration/jobs/{public_id}/pause` | Pause task | Yes | `module.shtab-migration.run` | — |
| POST | `/_module/crm.shtab-migration/jobs/{public_id}/cancel` | Cancel task | Yes | `module.shtab-migration.run` | — |
| POST | `/_module/crm.shtab-migration/jobs/{public_id}/retry-failed` | Retry failed items | Yes | `module.shtab-migration.run` | — |
| POST | `/_module/crm.shtab-migration/jobs/{public_id}/rollback` | Rollback task | Yes | `module.shtab-migration.delete` | — |
| GET | `/_module/crm.shtab-migration/jobs/{public_id}/items` | Task items | Yes | `module.shtab-migration.view` | — |
| GET | `/_module/crm.shtab-migration/jobs/{public_id}/logs` | Task logs | Yes | `module.shtab-migration.view` | — |
| GET | `/_module/crm.shtab-migration/jobs/{public_id}/report` | Task report | Yes | `module.shtab-migration.report_view` | — |

### Module: Slack notifications (if installed)

| Method | Endpoint | Description | Auth | Permissions | Notes |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/_module/crm.slack-integration/connections` | List connections | Yes | `module.slack-integration.view` | — |
| POST | `/_module/crm.slack-integration/connections` | Create connection | Yes | `module.slack-integration.manage`, `module.slack-integration.secret_manage` | — |
| GET | `/_module/crm.slack-integration/connections/{public_id}` | Connection details | Yes | `module.slack-integration.view` | — |
| PATCH | `/_module/crm.slack-integration/connections/{public_id}` | Update connection | Yes | `module.slack-integration.manage` | — |
| DELETE | `/_module/crm.slack-integration/connections/{public_id}` | Delete connection | Yes | `module.slack-integration.manage` | — |
| POST | `/_module/crm.slack-integration/connections/{public_id}/test` | Test connection | Yes | `module.slack-integration.manage` | — |
| GET | `/_module/crm.slack-integration/rules` | List notification rules | Yes | `module.slack-integration.view` | — |
| POST | `/_module/crm.slack-integration/rules` | Create rule | Yes | `module.slack-integration.manage` | — |
| DELETE | `/_module/crm.slack-integration/rules/{public_id}` | Delete rule | Yes | `module.slack-integration.manage` | — |
| POST | `/_module/crm.slack-integration/notify` | Send notification (workflow) | No | — | Server-side |
| GET | `/_module/crm.slack-integration/deliveries` | List deliveries | Yes | `module.slack-integration.view` | — |

### Module: Todoist migration (if installed)

| Method | Endpoint | Description | Auth | Permissions | Notes |
|-------|----------|------------|:---:|-------------|----------|
| POST | `/_module/crm.todoist-migration/oauth/authorize-url` | OAuth authorization URL | Yes | `module.todoist-migration.manage`, `module.todoist-migration.secret_manage` | — |
| POST | `/_module/crm.todoist-migration/oauth/exchange` | Exchange OAuth code | Yes | `module.todoist-migration.manage`, `module.todoist-migration.secret_manage` | — |
| GET | `/_module/crm.todoist-migration/connections` | List connections | Yes | `module.todoist-migration.view` | — |
| POST | `/_module/crm.todoist-migration/connections` | Create connection | Yes | `module.todoist-migration.manage`, `module.todoist-migration.secret_manage` | — |
| GET | `/_module/crm.todoist-migration/connections/{public_id}` | connection details | Yes | `module.todoist-migration.view` | — |
| PATCH | `/_module/crm.todoist-migration/connections/{public_id}` | Update connection | Yes | `module.todoist-migration.manage`, `module.todoist-migration.secret_manage` | — |
| DELETE | `/_module/crm.todoist-migration/connections/{public_id}` | Delete connection | Yes | `module.todoist-migration.delete` | — |
| POST | `/_module/crm.todoist-migration/connections/{public_id}/test` | Test connection | Yes | `module.todoist-migration.manage` | — |
| GET | `/_module/crm.todoist-migration/connections/{public_id}/projects` | Discover data | Yes | `module.todoist-migration.view` | — |
| GET | `/_module/crm.todoist-migration/connections/{public_id}/user-mappings` | User mappings | Yes | `module.todoist-migration.view` | — |
| PATCH | `/_module/crm.todoist-migration/connections/{public_id}/user-mappings/{mapping_id}` | Update user mapping | Yes | `module.todoist-migration.manage` | — |
| GET | `/_module/crm.todoist-migration/jobs` | List migration tasks | Yes | `module.todoist-migration.view` | — |
| POST | `/_module/crm.todoist-migration/jobs` | Create migration task | Yes | `module.todoist-migration.run`, `project.manage`, `task.manage`, `import.manage` | — |
| GET | `/_module/crm.todoist-migration/jobs/{public_id}` | migration task details | Yes | `module.todoist-migration.view` | — |
| POST | `/_module/crm.todoist-migration/jobs/{public_id}/run` | Start task | Yes | `module.todoist-migration.run` | — |
| POST | `/_module/crm.todoist-migration/jobs/{public_id}/pause` | Pause task | Yes | `module.todoist-migration.run` | — |
| POST | `/_module/crm.todoist-migration/jobs/{public_id}/resume` | Resume task | Yes | `module.todoist-migration.run` | — |
| POST | `/_module/crm.todoist-migration/jobs/{public_id}/cancel` | Cancel task | Yes | `module.todoist-migration.run` | — |
| POST | `/_module/crm.todoist-migration/jobs/{public_id}/retry-failed` | Retry failed items | Yes | `module.todoist-migration.run` | — |
| POST | `/_module/crm.todoist-migration/jobs/{public_id}/rollback` | Rollback task | Yes | `module.todoist-migration.delete` | — |
| GET | `/_module/crm.todoist-migration/jobs/{public_id}/items` | Task items | Yes | `module.todoist-migration.view` | — |
| GET | `/_module/crm.todoist-migration/jobs/{public_id}/logs` | Task logs | Yes | `module.todoist-migration.view` | — |
| GET | `/_module/crm.todoist-migration/jobs/{public_id}/report` | Task report | Yes | `module.todoist-migration.report_view` | — |

### Module: Toggl migration (if installed)

| Method | Endpoint | Description | Auth | Permissions | Notes |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/_module/crm.toggl-migration/connections` | List connections | Yes | `module.toggl-migration.view` | — |
| POST | `/_module/crm.toggl-migration/connections` | Create connection | Yes | `module.toggl-migration.manage`, `module.toggl-migration.secret_manage` | — |
| GET | `/_module/crm.toggl-migration/connections/{public_id}` | connection details | Yes | `module.toggl-migration.view` | — |
| PATCH | `/_module/crm.toggl-migration/connections/{public_id}` | Update connection | Yes | `module.toggl-migration.manage`, `module.toggl-migration.secret_manage` | — |
| DELETE | `/_module/crm.toggl-migration/connections/{public_id}` | Delete connection | Yes | `module.toggl-migration.delete` | — |
| POST | `/_module/crm.toggl-migration/connections/{public_id}/test` | Test connection | Yes | `module.toggl-migration.manage` | — |
| GET | `/_module/crm.toggl-migration/connections/{public_id}/workspaces` | List workspaces | Yes | `module.toggl-migration.view` | — |
| POST | `/_module/crm.toggl-migration/connections/{public_id}/discover` | Discover data | Yes | `module.toggl-migration.run` | — |
| GET | `/_module/crm.toggl-migration/connections/{public_id}/user-mappings` | User mappings | Yes | `module.toggl-migration.view` | — |
| PATCH | `/_module/crm.toggl-migration/connections/{public_id}/user-mappings/{mapping_id}` | Update user mapping | Yes | `module.toggl-migration.manage` | — |
| GET | `/_module/crm.toggl-migration/jobs` | List migration tasks | Yes | `module.toggl-migration.view` | — |
| POST | `/_module/crm.toggl-migration/jobs` | Create migration task | Yes | `module.toggl-migration.run`, `project.manage`, `task.manage`, `import.manage` | — |
| GET | `/_module/crm.toggl-migration/jobs/{public_id}` | migration task details | Yes | `module.toggl-migration.view` | — |
| POST | `/_module/crm.toggl-migration/jobs/{public_id}/run` | Start task | Yes | `module.toggl-migration.run` | — |
| POST | `/_module/crm.toggl-migration/jobs/{public_id}/pause` | Pause task | Yes | `module.toggl-migration.run` | — |
| POST | `/_module/crm.toggl-migration/jobs/{public_id}/resume` | Resume task | Yes | `module.toggl-migration.run` | — |
| POST | `/_module/crm.toggl-migration/jobs/{public_id}/cancel` | Cancel task | Yes | `module.toggl-migration.run` | — |
| POST | `/_module/crm.toggl-migration/jobs/{public_id}/retry-failed` | Retry failed items | Yes | `module.toggl-migration.run` | — |
| POST | `/_module/crm.toggl-migration/jobs/{public_id}/rollback` | Rollback task | Yes | `module.toggl-migration.delete` | — |
| GET | `/_module/crm.toggl-migration/jobs/{public_id}/items` | Task items | Yes | `module.toggl-migration.view` | — |
| GET | `/_module/crm.toggl-migration/jobs/{public_id}/logs` | Task logs | Yes | `module.toggl-migration.view` | — |
| GET | `/_module/crm.toggl-migration/jobs/{public_id}/report` | Task report | Yes | `module.toggl-migration.report_view` | — |

### Module: Trello migration (if installed)

| Method | Endpoint | Description | Auth | Permissions | Notes |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/_module/crm.trello-migration/connections` | List connections | Yes | `module.trello-migration.view` | — |
| POST | `/_module/crm.trello-migration/connections` | Create connection | Yes | `module.trello-migration.manage`, `module.trello-migration.secret_manage` | — |
| GET | `/_module/crm.trello-migration/connections/{public_id}` | connection details | Yes | `module.trello-migration.view` | — |
| PATCH | `/_module/crm.trello-migration/connections/{public_id}` | Update connection | Yes | `module.trello-migration.manage`, `module.trello-migration.secret_manage` | — |
| DELETE | `/_module/crm.trello-migration/connections/{public_id}` | Delete connection | Yes | `module.trello-migration.delete` | — |
| POST | `/_module/crm.trello-migration/connections/{public_id}/test` | Test connection | Yes | `module.trello-migration.manage` | — |
| POST | `/_module/crm.trello-migration/connections/{public_id}/discover` | Discover data | Yes | `module.trello-migration.run` | — |
| GET | `/_module/crm.trello-migration/connections/{public_id}/user-mappings` | User mappings | Yes | `module.trello-migration.view` | — |
| PATCH | `/_module/crm.trello-migration/connections/{public_id}/user-mappings/{mapping_id}` | Update user mapping | Yes | `module.trello-migration.manage` | — |
| GET | `/_module/crm.trello-migration/connections/{public_id}/board-configs` | Board configurations | Yes | `module.trello-migration.view` | — |
| PUT | `/_module/crm.trello-migration/connections/{public_id}/board-configs/{board_id}` | Save board configuration | Yes | `module.trello-migration.manage` | — |
| GET | `/_module/crm.trello-migration/jobs` | List migration tasks | Yes | `module.trello-migration.view` | — |
| POST | `/_module/crm.trello-migration/jobs` | Create migration task | Yes | `module.trello-migration.run`, `project.manage`, `task.manage` | — |
| GET | `/_module/crm.trello-migration/jobs/{public_id}` | migration task details | Yes | `module.trello-migration.view` | — |
| POST | `/_module/crm.trello-migration/jobs/{public_id}/run` | Start task | Yes | `module.trello-migration.run` | — |
| POST | `/_module/crm.trello-migration/jobs/{public_id}/pause` | Pause task | Yes | `module.trello-migration.run` | — |
| POST | `/_module/crm.trello-migration/jobs/{public_id}/resume` | Resume task | Yes | `module.trello-migration.run` | — |
| POST | `/_module/crm.trello-migration/jobs/{public_id}/cancel` | Cancel task | Yes | `module.trello-migration.run` | — |
| POST | `/_module/crm.trello-migration/jobs/{public_id}/retry-failed` | Retry failed items | Yes | `module.trello-migration.run` | — |
| POST | `/_module/crm.trello-migration/jobs/{public_id}/rollback` | Rollback task | Yes | `module.trello-migration.delete` | — |
| GET | `/_module/crm.trello-migration/jobs/{public_id}/items` | Task items | Yes | `module.trello-migration.view` | — |
| GET | `/_module/crm.trello-migration/jobs/{public_id}/logs` | Task logs | Yes | `module.trello-migration.view` | — |
| GET | `/_module/crm.trello-migration/jobs/{public_id}/report` | Task report | Yes | `module.trello-migration.report_view` | — |
| POST | `/_module/crm.trello-migration/webhooks/{webhook_public_id}` | Receive webhook | No | — | — |
| POST | `/_module/crm.trello-migration/connections/{public_id}/webhooks` | Create webhook | Yes | `module.trello-migration.manage`, `module.trello-migration.secret_manage` | — |
| DELETE | `/_module/crm.trello-migration/webhooks/{webhook_public_id}` | Delete webhook | Yes | `module.trello-migration.manage` | — |
| HEAD | `/_module/crm.trello-migration/webhooks/{webhook_public_id}` | Check webhook | No | — | — |

### Module: WIP Limit (if installed)

| Method | Endpoint | Description | Auth | Permissions | Notes |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/_module/crm.wip-limit/limits` | List limits | Yes | — | — |
| GET | `/_module/crm.wip-limit/limits/{user_id}` | User limit | Yes | — | — |
| POST | `/_module/crm.wip-limit/limits` | Set limit | Yes | — | — |
| DELETE | `/_module/crm.wip-limit/limits/{user_id}` | Delete limit | Yes | — | — |
| GET | `/_module/crm.wip-limit/summary` | Limits summary | Yes | — | — |

### Module: Worksection migration (if installed)

| Method | Endpoint | Description | Auth | Permissions | Notes |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/_module/crm.worksection-migration/connections` | List connections | Yes | `module.worksection-migration.view` | — |
| POST | `/_module/crm.worksection-migration/connections` | Create connection | Yes | `module.worksection-migration.manage`, `module.worksection-migration.secret_manage` | — |
| GET | `/_module/crm.worksection-migration/connections/{public_id}` | connection details | Yes | `module.worksection-migration.view` | — |
| PATCH | `/_module/crm.worksection-migration/connections/{public_id}` | Update connection | Yes | `module.worksection-migration.manage`, `module.worksection-migration.secret_manage` | — |
| DELETE | `/_module/crm.worksection-migration/connections/{public_id}` | Delete connection | Yes | `module.worksection-migration.delete` | — |
| POST | `/_module/crm.worksection-migration/connections/{public_id}/test` | Test connection | Yes | `module.worksection-migration.manage` | — |
| GET | `/_module/crm.worksection-migration/connections/{public_id}/workspaces` | List workspaces | Yes | `module.worksection-migration.view` | — |
| POST | `/_module/crm.worksection-migration/connections/{public_id}/discover` | Discover data | Yes | `module.worksection-migration.run` | — |
| GET | `/_module/crm.worksection-migration/connections/{public_id}/user-mappings` | User mappings | Yes | `module.worksection-migration.view` | — |
| PATCH | `/_module/crm.worksection-migration/connections/{public_id}/user-mappings/{mapping_id}` | Update user mapping | Yes | `module.worksection-migration.manage` | — |
| GET | `/_module/crm.worksection-migration/jobs` | List migration tasks | Yes | `module.worksection-migration.view` | — |
| POST | `/_module/crm.worksection-migration/jobs` | Create migration task | Yes | `module.worksection-migration.run`, `project.manage`, `task.manage`, `import.manage` | — |
| GET | `/_module/crm.worksection-migration/jobs/{public_id}` | migration task details | Yes | `module.worksection-migration.view` | — |
| POST | `/_module/crm.worksection-migration/jobs/{public_id}/run` | Start task | Yes | `module.worksection-migration.run` | — |
| POST | `/_module/crm.worksection-migration/jobs/{public_id}/pause` | Pause task | Yes | `module.worksection-migration.run` | — |
| POST | `/_module/crm.worksection-migration/jobs/{public_id}/resume` | Resume task | Yes | `module.worksection-migration.run` | — |
| POST | `/_module/crm.worksection-migration/jobs/{public_id}/cancel` | Cancel task | Yes | `module.worksection-migration.run` | — |
| POST | `/_module/crm.worksection-migration/jobs/{public_id}/retry-failed` | Retry failed items | Yes | `module.worksection-migration.run` | — |
| POST | `/_module/crm.worksection-migration/jobs/{public_id}/rollback` | Rollback task | Yes | `module.worksection-migration.delete` | — |
| GET | `/_module/crm.worksection-migration/jobs/{public_id}/items` | Task items | Yes | `module.worksection-migration.view` | — |
| GET | `/_module/crm.worksection-migration/jobs/{public_id}/logs` | Task logs | Yes | `module.worksection-migration.view` | — |
| GET | `/_module/crm.worksection-migration/jobs/{public_id}/report` | Task report | Yes | `module.worksection-migration.report_view` | — |

### Module: Yandex.Calendar (if installed)

| Method | Endpoint | Description | Auth | Permissions | Notes |
|-------|----------|------------|:---:|-------------|----------|
| POST | `/_module/crm.yandex-calendar/connections` | Connection | Yes | `module.yandex-calendar.manage` | — |
| GET | `/_module/crm.yandex-calendar/connections` | List connections | Yes | `module.yandex-calendar.view` | — |
| DELETE | `/_module/crm.yandex-calendar/connections/{public_id}` | Disable | Yes | `module.yandex-calendar.manage` | — |
| POST | `/_module/crm.yandex-calendar/connections/{public_id}/test` | Test connection | Yes | `module.yandex-calendar.manage` | — |
| POST | `/_module/crm.yandex-calendar/connections/{public_id}/sync` | Synchronization | Yes | `module.yandex-calendar.sync` | — |
| PATCH | `/_module/crm.yandex-calendar/calendars/{public_id}` | Update calendar | Yes | `module.yandex-calendar.manage` | — |

### Module: Position Example (developer template)

`crm.position-example` is a skeleton module demonstrating the position injection system (CSS/JS asset loading, `gantt.content.after` position rendering). It has no API routes and no `module.json` — only a `manifest.json` and web assets. Not intended for production use.

## System operations (cron & scheduled tasks)

| Method | Endpoint | Description | Auth | Permissions | Notes |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/ops/cron/tasks` | List scheduled tasks + heartbeat | Yes | `logs.view` | Root only; returns `tasks`, `module_jobs` aggregate status counts, `cron_heartbeat`, `stale`, `stale_threshold_minutes`. No module payload or error text. |
| GET | `/api/v1/ops/cron/executions` | Task execution history | Yes | `logs.view` | root-only; filters `module`, `task`, `status`; `limit` 1–200 |
| POST | `/api/v1/ops/cron/run-due` | Run all due tasks now | Yes | `logs.view` | Root only; returns `executed`, `failed`, `results` and bounded `module_jobs` counts. |

The web cron endpoint (`web/cron.php?key=<CRON_SECRET_KEY>`) is called once a minute by the hosting panel or an external scheduler. It dispatches push notifications, runs due scheduled tasks, and creates upcoming calendar reminders. A heartbeat timestamp is recorded on every successful call and reported by `GET /ops/cron/tasks` as `cron_heartbeat`. If the cron has not been seen within the stale threshold (default 60 minutes, configurable via the `cron.stale_threshold_minutes` setting), `stale` is `true` and the admin UI shows a warning.

## External users

External users are counterparty contacts invited to a project with a limited role: `observer` (read-only access to project tasks and comments) or `executor` (read + comment). They authenticate via a one-time invitation link and do not count toward the license seat count.

**Invitation flow:**
1. `POST /api/v1/external/invitations` — admin sends invitation (email + role + project_ids)
2. Recipient clicks the invitation link and sets a password
3. The external account is activated with access scoped to the assigned projects

**Response trimming:** External users receive a subset of fields in API responses. Financial fields (`cost_rate`, `bill_rate`, `payout_rate`) are removed. User lists, counterparty lists, and admin-level data return `FORBIDDEN`.

Routes marked `external_ok` in `routes.php` are accessible to external users; all other routes return `EXTERNAL_ACCESS_DENIED`. Write operations (create task, change status, upload files) are blocked for external users unless the route is also marked `external_write_ok`.

## Custom rates

TropaTT supports three rate types, assigned via price lists (`rate_cards`) to counterparties and projects:

| Field | Description |
|-------|-------------|
| `cost_rate` | Internal cost of work (what the company pays) |
| `bill_rate` | Billable rate (what the client is charged) |
| `payout_rate` | Payout rate (what the executor receives) |

**Resolution chain** (first match wins): task override → project rate card → counterparty rate card → default rate card → user base rate → derived from payout → none.

**Visibility rules** (`FinancialFieldPolicy`): only users with `finance.view` or `is_root` see rate fields. External users never see financial fields. Rate fields are also stripped from `/profile/me` responses.

**Work log snapshots:** When a time entry is created, the current rates are snapshotted into `work_logs` (`cost_rate`, `bill_rate`, `payout_rate`). Changing a price list does not rewrite history.

**Period locking:** `/api/v1/rates/lock` locks a period, preventing further time entries. `/api/v1/rates/unlock` unlocks it. `/api/v1/rates/locks` lists lock status. `/api/v1/rates/recalculate` recalculates open periods only. Locked periods (`lock`) are never recalculated.

## Push notifications

Browser push notifications (Web Push, RFC 8291) notify users of task updates, mentions, and reminders. The push dispatch runs via `web/cron.php` (once per minute) or the `push.dispatch_queue` scheduled task.

| Method | Endpoint | Description | Auth | Permissions | Notes |
|-------|----------|------------|:---:|-------------|----------|
| GET | `/api/v1/notifications/push-subscriptions` | List user's push devices | Yes | self-service | Encryption secrets (`auth`, `p256dh`) are NOT returned |
| POST | `/api/v1/notifications/push-subscriptions` | Add push device | Yes | self-service | |
| DELETE | `/api/v1/notifications/push-subscriptions/{public_id}` | Remove push device | Yes | self-service | |
| POST | `/api/v1/notifications/push-test` | Send test push | Yes | self-service | Returns `dispatch.attempted`, `dispatch.delivered`, `dispatch.deactivated`, `dispatch.failures[]` |

**Requirements:** the server must be able to make outbound HTTPS connections to browser push services (Firefox autopush endpoint, Google FCM, etc.). The `openssl` extension must support `prime256v1` EC keys for VAPID.

Deprecated aliases (`/api/v1/notification/push-*`) are excluded from OpenAPI and will be removed in a future version.


### Security — RPC Aliases

| Method | Endpoint | Purpose | Auth | Permissions | Description |
|--------|----------|---------|:---:|-------------|-------------|
| GET | `/api/v1/security/invitations/list` 🔄 | — | Yes | user.manage | — |
| POST | `/api/v1/security/invitations/create` 🔄 | — | Yes | user.manage | — |
| GET | `/api/v1/security/sessions/list` 🔄 | — | Yes |  | — |
| DELETE | `/api/v1/security/sessions/revoke/{public_id}` | — | Yes |  | — |
| POST | `/api/v1/security/devices/revoke` 🔄 | — | Yes |  | — |
| GET | `/api/v1/security/invitations/get/{public_id}` | — | Yes | user.manage | — |
| POST | `/api/v1/security/password-reset/request` 🔄 | — | No |  | — |

### Project — RPC Aliases

| Method | Endpoint | Purpose | Auth | Permissions | Description |
|--------|----------|---------|:---:|-------------|-------------|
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

### Task — RPC Aliases

| Method | Endpoint | Purpose | Auth | Permissions | Description |
|--------|----------|---------|:---:|-------------|-------------|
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
| POST | `/api/v1/task/subtasks/{public_id}` | — | Yes | task.manage | — |
| GET | `/api/v1/task/checklists/{public_id}` | — | Yes | task.manage | — |
| POST | `/api/v1/task/checklists/{public_id}` | — | Yes | task.manage | — |

### Templates — RPC Aliases

| Method | Endpoint | Purpose | Auth | Permissions | Description |
|--------|----------|---------|:---:|-------------|-------------|
| GET | `/api/v1/template/task/list` 🔄 | — | Yes | task.manage | — |
| POST | `/api/v1/template/task/create` 🔄 | — | Yes | task.manage | — |
| GET | `/api/v1/template/project/list` 🔄 | — | Yes | project.manage | — |
| POST | `/api/v1/template/project/create` 🔄 | — | Yes | project.manage | — |

### Recurring Rules — RPC Aliases

| Method | Endpoint | Purpose | Auth | Permissions | Description |
|--------|----------|---------|:---:|-------------|-------------|
| GET | `/api/v1/recurring/list` 🔄 | — | Yes | task.manage | — |
| POST | `/api/v1/recurring/create` 🔄 | — | Yes | task.manage | — |

### Custom Fields — RPC Aliases

| Method | Endpoint | Purpose | Auth | Permissions | Description |
|--------|----------|---------|:---:|-------------|-------------|
| GET | `/api/v1/custom-field/list` 🔄 | — | Yes | settings.manage | — |
| POST | `/api/v1/custom-field/create` 🔄 | — | Yes | settings.manage | — |

### Workflow — RPC Aliases

| Method | Endpoint | Purpose | Auth | Permissions | Description |
|--------|----------|---------|:---:|-------------|-------------|
| GET | `/api/v1/workflow/rule/list` 🔄 | — | Yes | settings.manage | — |
| POST | `/api/v1/workflow/rule/create` 🔄 | — | Yes | settings.manage | — |
| PATCH, PUT | `/api/v1/workflow/rule/update/{public_id}` | — | Yes | settings.manage | — |

### SLA — RPC Aliases

| Method | Endpoint | Purpose | Auth | Permissions | Description |
|--------|----------|---------|:---:|-------------|-------------|
| GET | `/api/v1/sla/list` 🔄 | — | Yes | settings.manage | — |
| POST | `/api/v1/sla/create` 🔄 | — | Yes | settings.manage | — |
| PATCH, PUT | `/api/v1/sla/update/{public_id}` | — | Yes | settings.manage | — |
| GET | `/api/v1/sla/report/get` 🔄 | — | Yes | settings.manage | — |

### Approvals — RPC Aliases

| Method | Endpoint | Purpose | Auth | Permissions | Description |
|--------|----------|---------|:---:|-------------|-------------|
| GET | `/api/v1/approval/list` 🔄 | — | Yes | approval.manage | — |

### Recycle Bin — RPC Aliases

| Method | Endpoint | Purpose | Auth | Permissions | Description |
|--------|----------|---------|:---:|-------------|-------------|
| GET | `/api/v1/recycle-bin/list` 🔄 | — | Yes | recycle_bin.manage | — |
| POST | `/api/v1/recycle-bin/restore/{public_id}` | — | Yes | recycle_bin.manage | — |
| DELETE, POST | `/api/v1/recycle-bin/purge/{public_id}` | — | Yes | recycle_bin.manage | — |

### Import — RPC Aliases

| Method | Endpoint | Purpose | Auth | Permissions | Description |
|--------|----------|---------|:---:|-------------|-------------|
| POST | `/api/v1/import/create` 🔄 | — | Yes | import.manage | — |

### Export — RPC Aliases

| Method | Endpoint | Purpose | Auth | Permissions | Description |
|--------|----------|---------|:---:|-------------|-------------|
| POST | `/api/v1/export/create` 🔄 | — | Yes | export.manage | — |

### Comments — RPC Aliases

| Method | Endpoint | Purpose | Auth | Permissions | Description |
|--------|----------|---------|:---:|-------------|-------------|
| POST | `/api/v1/comment/add/{public_id}` | — | Yes | task.manage | — |
| PATCH, PUT | `/api/v1/comment/update/{public_id}` | — | Yes | task.manage | — |
| DELETE | `/api/v1/comment/delete/{public_id}` | — | Yes |  | — |
| GET | `/api/v1/comment/draft/get/{public_id}` | — | Yes | task.manage | — |
| POST, PUT, PATCH | `/api/v1/comment/draft/save/{public_id}` | — | Yes | task.manage | — |
| DELETE | `/api/v1/comment/draft/delete/{public_id}` | — | Yes | task.manage | — |

### Notifications — RPC Aliases

| Method | Endpoint | Purpose | Auth | Permissions | Description |
|--------|----------|---------|:---:|-------------|-------------|
| GET | `/api/v1/notification/list` 🔄 | — | Yes |  | — |
| POST | `/api/v1/notification/create` 🔄 | — | Yes |  | — |
| GET | `/api/v1/notification/counters` 🔄 | — | Yes |  | — |
| GET | `/api/v1/notification/push-subscriptions` 🔄 | — | Yes |  | — |
| POST | `/api/v1/notification/push-subscriptions` 🔄 | — | Yes |  | — |
| DELETE | `/api/v1/notification/push-subscriptions/{public_id}` | — | Yes |  | — |
| POST | `/api/v1/notification/push-test` 🔄 | — | Yes |  | — |
| POST | `/api/v1/notification/mark-all-read` 🔄 | — | Yes |  | — |
| PATCH, PUT | `/api/v1/notification/read/{public_id}` | — | Yes |  | — |
| PATCH, PUT | `/api/v1/notification/unread/{public_id}` | — | Yes |  | — |

### Reminders — RPC Aliases

| Method | Endpoint | Purpose | Auth | Permissions | Description |
|--------|----------|---------|:---:|-------------|-------------|
| GET | `/api/v1/reminder/list` 🔄 | — | Yes |  | — |
| POST | `/api/v1/reminder/create` 🔄 | — | Yes |  | — |
| GET | `/api/v1/reminder/get/{public_id}` | — | Yes |  | — |
| PATCH, PUT | `/api/v1/reminder/update/{public_id}` | — | Yes |  | — |
| DELETE | `/api/v1/reminder/delete/{public_id}` | — | Yes |  | — |

### Calendar — RPC Aliases

| Method | Endpoint | Purpose | Auth | Permissions | Description |
|--------|----------|---------|:---:|-------------|-------------|
| GET | `/api/v1/calendar/event/list` 🔄 | — | Yes | task.manage | — |
| POST | `/api/v1/calendar/event/create` 🔄 | — | Yes | task.manage | — |
| GET | `/api/v1/calendar/event/get/{public_id}` | — | Yes | task.manage | — |
| PATCH, PUT | `/api/v1/calendar/event/update/{public_id}` | — | Yes | task.manage | — |
| DELETE | `/api/v1/calendar/event/delete/{public_id}` | — | Yes | task.manage | — |
| GET | `/api/v1/calendar/day` 🔄 | — | Yes | task.manage | — |
| GET | `/api/v1/calendar/week` 🔄 | — | Yes | task.manage | — |
| GET | `/api/v1/calendar/month` 🔄 | — | Yes | task.manage | — |

### Worklogs — RPC Aliases

| Method | Endpoint | Purpose | Auth | Permissions | Description |
|--------|----------|---------|:---:|-------------|-------------|
| GET | `/api/v1/worklog/list` 🔄 | — | Yes | task.manage | — |
| POST | `/api/v1/worklog/create` 🔄 | — | Yes | task.manage | — |
| GET | `/api/v1/worklog/get/{public_id}` | — | Yes | task.manage | — |
| PATCH, PUT | `/api/v1/worklog/update/{public_id}` | — | Yes | task.manage | — |
| DELETE | `/api/v1/worklog/delete/{public_id}` | — | Yes | task.manage | — |

### Dashboard — RPC Aliases

| Method | Endpoint | Purpose | Auth | Permissions | Description |
|--------|----------|---------|:---:|-------------|-------------|
| GET | `/api/v1/dashboard/get-summary` 🔄 | — | Yes | task.manage | — |

### Analytics — RPC Aliases

| Method | Endpoint | Purpose | Auth | Permissions | Description |
|--------|----------|---------|:---:|-------------|-------------|
| GET | `/api/v1/analytics/get-summary` 🔄 | — | Yes | task.manage | — |
| GET | `/api/v1/analytics/get-projects` 🔄 | — | Yes | task.manage | — |
| GET | `/api/v1/analytics/get-users` 🔄 | — | Yes | task.manage | — |

### Search — RPC Aliases

| Method | Endpoint | Purpose | Auth | Permissions | Description |
|--------|----------|---------|:---:|-------------|-------------|
| GET | `/api/v1/search/all` 🔄 | — | Yes | task.manage | — |

### Mentions — RPC Aliases

| Method | Endpoint | Purpose | Auth | Permissions | Description |
|--------|----------|---------|:---:|-------------|-------------|
| GET | `/api/v1/mention/list` 🔄 | — | Yes | task.manage | — |
| POST | `/api/v1/mention/add` 🔄 | — | Yes | task.manage | — |
| DELETE | `/api/v1/mention/delete/{public_id}` | — | Yes | task.manage | — |

### Reactions — RPC Aliases

| Method | Endpoint | Purpose | Auth | Permissions | Description |
|--------|----------|---------|:---:|-------------|-------------|
| GET | `/api/v1/reaction/list` 🔄 | — | Yes | task.manage | — |
| POST | `/api/v1/reaction/add` 🔄 | — | Yes | task.manage | — |
| DELETE | `/api/v1/reaction/remove/{public_id}` | — | Yes | task.manage | — |

### Subscriptions — RPC Aliases

| Method | Endpoint | Purpose | Auth | Permissions | Description |
|--------|----------|---------|:---:|-------------|-------------|
| GET | `/api/v1/subscription/list` 🔄 | — | Yes | task.manage | — |
| POST | `/api/v1/subscription/create` 🔄 | — | Yes | task.manage | — |
| DELETE | `/api/v1/subscription/delete/{public_id}` | — | Yes | task.manage | — |

### Favorites — RPC Aliases

| Method | Endpoint | Purpose | Auth | Permissions | Description |
|--------|----------|---------|:---:|-------------|-------------|
| GET | `/api/v1/favorite/list` 🔄 | — | Yes | task.manage | — |
| POST | `/api/v1/favorite/create` 🔄 | — | Yes | task.manage | — |
| DELETE | `/api/v1/favorite/delete/{public_id}` | — | Yes | task.manage | — |

### Saved Views — RPC Aliases

| Method | Endpoint | Purpose | Auth | Permissions | Description |
|--------|----------|---------|:---:|-------------|-------------|
| GET | `/api/v1/view/list` 🔄 | — | Yes | task.manage | — |
| POST | `/api/v1/view/save` 🔄 | — | Yes | task.manage | — |
| PATCH, PUT | `/api/v1/view/update/{public_id}` | — | Yes | task.manage | — |
| DELETE | `/api/v1/view/delete/{public_id}` | — | Yes | task.manage | — |

### Activity Feed — RPC Aliases

| Method | Endpoint | Purpose | Auth | Permissions | Description |
|--------|----------|---------|:---:|-------------|-------------|
| GET | `/api/v1/activity/list` 🔄 | — | Yes | logs.view | — |

### Settings — RPC Aliases

| Method | Endpoint | Purpose | Auth | Permissions | Description |
|--------|----------|---------|:---:|-------------|-------------|
| GET | `/api/v1/setting/get` 🔄 | — | Yes | settings.manage | — |
| GET | `/api/v1/setting/get/{name}` | — | Yes | settings.manage | — |
| POST, PUT, PATCH | `/api/v1/setting/set` 🔄 | — | Yes | settings.manage | — |
| POST, PUT, PATCH | `/api/v1/setting/set/{name}` | — | Yes | settings.manage | — |

### Retention — RPC Aliases

| Method | Endpoint | Purpose | Auth | Permissions | Description |
|--------|----------|---------|:---:|-------------|-------------|
| GET | `/api/v1/retention/get` 🔄 | — | Yes | settings.manage | — |
| POST, PUT, PATCH | `/api/v1/retention/set` 🔄 | — | Yes | settings.manage | — |

### Feature Flags — RPC Aliases

| Method | Endpoint | Purpose | Auth | Permissions | Description |
|--------|----------|---------|:---:|-------------|-------------|
| GET | `/api/v1/feature-flags/list` 🔄 | — | Yes | feature_flag.manage | — |
| PATCH, PUT | `/api/v1/feature-flags/update/{public_id}` | — | Yes | feature_flag.manage | — |

### Organizations — RPC Aliases

| Method | Endpoint | Purpose | Auth | Permissions | Description |
|--------|----------|---------|:---:|-------------|-------------|
| GET | `/api/v1/organization/list` 🔄 | — | Yes | organization.manage | — |
| POST | `/api/v1/organization/create` 🔄 | — | Yes | organization.manage | — |
| GET | `/api/v1/organization/get/{public_id}` | — | Yes | organization.manage | — |
| PATCH, PUT | `/api/v1/organization/update/{public_id}` | — | Yes | organization.manage | — |
| DELETE | `/api/v1/organization/delete/{public_id}` | — | Yes | organization.manage | — |

### Statuses — RPC Aliases

| Method | Endpoint | Purpose | Auth | Permissions | Description |
|--------|----------|---------|:---:|-------------|-------------|
| GET | `/api/v1/status/list` 🔄 | — | Yes | task.manage | — |
| POST | `/api/v1/status/create` 🔄 | — | Yes | task.manage | — |
| GET | `/api/v1/status/get/{public_id}` | — | Yes | task.manage | — |
| PATCH, PUT | `/api/v1/status/update/{public_id}` | — | Yes | task.manage | — |
| DELETE | `/api/v1/status/delete/{public_id}` | — | Yes | task.manage | — |
| POST | `/api/v1/status/remap-delete/{public_id}` | — | Yes | task.manage | — |

### Admin — RPC Aliases

| Method | Endpoint | Purpose | Auth | Permissions | Description |
|--------|----------|---------|:---:|-------------|-------------|
| GET | `/api/v1/admin/role-matrix/get` 🔄 | — | Yes | role.manage | — |
| POST, PUT, PATCH | `/api/v1/admin/role-matrix/set` 🔄 | — | Yes | role.manage | — |
| GET | `/api/v1/admin/widget/summary` 🔄 | — | Yes | logs.view | — |
| GET | `/api/v1/admin/widget/system` 🔄 | — | Yes | logs.view | — |

### API Clients — RPC Aliases

| Method | Endpoint | Purpose | Auth | Permissions | Description |
|--------|----------|---------|:---:|-------------|-------------|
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

### Operations — RPC Aliases

| Method | Endpoint | Purpose | Auth | Permissions | Description |
|--------|----------|---------|:---:|-------------|-------------|
| GET | `/api/v1/ops/system/get` 🔄 | — | Yes | logs.view | — |
| GET | `/api/v1/ops/metrics/get` 🔄 | — | Yes | logs.view | — |
| POST | `/api/v1/ops/jobs/run-now` 🔄 | Run queued jobs | Yes | logs.view | Root only. Also runs up to five workspace-scoped module jobs within an eight-second batch budget; response includes `module_jobs` counts (`processed`, `completed`, `retrying`, `failed`, `paused`). |

### Telemetry — RPC Aliases

| Method | Endpoint | Purpose | Auth | Permissions | Description |
|--------|----------|---------|:---:|-------------|-------------|
| POST | `/api/v1/telemetry/frontend-event/create` 🔄 | — | Yes |  | — |

### Webhooks — RPC Aliases

| Method | Endpoint | Purpose | Auth | Permissions | Description |
|--------|----------|---------|:---:|-------------|-------------|
| GET | `/api/v1/webhook/list` 🔄 | — | Yes | webhook.manage | — |
| POST | `/api/v1/webhook/create` 🔄 | — | Yes | webhook.manage | — |
| PATCH, PUT, POST | `/api/v1/webhook/update/{public_id}` | — | Yes | webhook.manage | — |
| DELETE, POST | `/api/v1/webhook/delete/{public_id}` | — | Yes | webhook.manage | — |
| GET | `/api/v1/webhook/deliveries` 🔄 | — | Yes | webhook.manage | — |
| GET | `/api/v1/webhook/deliveries/{public_id}` | — | Yes | webhook.manage | — |
| POST | `/api/v1/webhook/test/{public_id}` | — | Yes | webhook.manage | — |

### Priorities — RPC Aliases

| Method | Endpoint | Purpose | Auth | Permissions | Description |
|--------|----------|---------|:---:|-------------|-------------|
| GET | `/api/v1/priority/list` 🔄 | — | Yes | task.manage | — |
| POST | `/api/v1/priority/create` 🔄 | — | Yes | task.manage | — |
| GET | `/api/v1/priority/get/{public_id}` | — | Yes | task.manage | — |
| PATCH, PUT | `/api/v1/priority/update/{public_id}` | — | Yes | task.manage | — |
| DELETE | `/api/v1/priority/delete/{public_id}` | — | Yes | task.manage | — |

### Tags — RPC Aliases

| Method | Endpoint | Purpose | Auth | Permissions | Description |
|--------|----------|---------|:---:|-------------|-------------|
| GET | `/api/v1/tag/list` 🔄 | — | Yes | task.manage | — |
| POST | `/api/v1/tag/create` 🔄 | — | Yes | task.manage | — |
| GET | `/api/v1/tag/get/{public_id}` | — | Yes | task.manage | — |
| PATCH, PUT | `/api/v1/tag/update/{public_id}` | — | Yes | task.manage | — |
| DELETE | `/api/v1/tag/delete/{public_id}` | — | Yes | task.manage | — |

### Milestones — RPC Aliases

| Method | Endpoint | Purpose | Auth | Permissions | Description |
|--------|----------|---------|:---:|-------------|-------------|
| GET | `/api/v1/milestone/list` 🔄 | — | Yes | project.manage | — |
| POST | `/api/v1/milestone/create` 🔄 | — | Yes | project.manage | — |
| GET | `/api/v1/milestone/get/{public_id}` | — | Yes | project.manage | — |
| PATCH, PUT | `/api/v1/milestone/update/{public_id}` | — | Yes | project.manage | — |
| DELETE | `/api/v1/milestone/delete/{public_id}` | — | Yes | project.manage | — |

### Dependencies — RPC Aliases

| Method | Endpoint | Purpose | Auth | Permissions | Description |
|--------|----------|---------|:---:|-------------|-------------|
| GET | `/api/v1/dependency/list` 🔄 | — | Yes | task.manage | — |
| POST | `/api/v1/dependency/create` 🔄 | — | Yes | task.manage | — |
| DELETE | `/api/v1/dependency/delete/{public_id}` | — | Yes | task.manage | — |

### Subtasks — RPC Aliases

| Method | Endpoint | Purpose | Auth | Permissions | Description |
|--------|----------|---------|:---:|-------------|-------------|
| GET | `/api/v1/subtask/get/{public_id}` | — | Yes | task.manage | — |
| PATCH, PUT | `/api/v1/subtask/update/{public_id}` | — | Yes | task.manage | — |
| DELETE | `/api/v1/subtask/delete/{public_id}` | — | Yes | task.manage | — |

### Checklists — RPC Aliases

| Method | Endpoint | Purpose | Auth | Permissions | Description |
|--------|----------|---------|:---:|-------------|-------------|
| GET | `/api/v1/checklist/get/{public_id}` | — | Yes | task.manage | — |
| PATCH, PUT | `/api/v1/checklist/update/{public_id}` | — | Yes | task.manage | — |
| DELETE | `/api/v1/checklist/delete/{public_id}` | — | Yes | task.manage | — |
| GET | `/api/v1/checklist/items/{public_id}` | — | Yes | task.manage | — |
| POST | `/api/v1/checklist/item/add/{public_id}` | — | Yes | task.manage | — |
| GET | `/api/v1/checklist/item/get/{public_id}` | — | Yes | task.manage | — |
| PATCH, PUT | `/api/v1/checklist/item/update/{public_id}` | — | Yes | task.manage | — |
| DELETE | `/api/v1/checklist/item/delete/{public_id}` | — | Yes | task.manage | — |

### Users — RPC Aliases

| Method | Endpoint | Purpose | Auth | Permissions | Description |
|--------|----------|---------|:---:|-------------|-------------|
| GET | `/api/v1/user/list` 🔄 | — | Yes | user.view | — |
| GET | `/api/v1/user/get/{public_id}` | — | Yes | user.view | — |
| POST | `/api/v1/user/create` 🔄 | — | Yes | user.manage | — |
| PATCH, PUT | `/api/v1/user/update/{public_id}` | — | Yes | user.manage | — |
| DELETE | `/api/v1/user/delete/{public_id}` | — | Yes | user.manage | — |
| GET | `/api/v1/user/tokens/{public_id}` | — | Yes | user.view | — |
| POST | `/api/v1/user/tokens/rotate/{public_id}` | — | Yes | user.manage | — |
| DELETE | `/api/v1/user/tokens/{public_id}` | — | Yes | user.manage | — |
| GET | `/api/v1/user/activity/{public_id}` | — | Yes | user.view | — |

### Roles — RPC Aliases

| Method | Endpoint | Purpose | Auth | Permissions | Description |
|--------|----------|---------|:---:|-------------|-------------|
| GET | `/api/v1/role/list` 🔄 | — | Yes | role.view | — |
| POST | `/api/v1/role/create` 🔄 | — | Yes | role.manage | — |
| PATCH, PUT | `/api/v1/role/update/{public_id}` | — | Yes | role.manage | — |
| DELETE | `/api/v1/role/delete/{public_id}` | — | Yes | role.manage | — |

### Permissions — RPC Aliases

| Method | Endpoint | Purpose | Auth | Permissions | Description |
|--------|----------|---------|:---:|-------------|-------------|
| GET | `/api/v1/permission/list` 🔄 | — | Yes | role.view | — |

### Logs — RPC Aliases

| Method | Endpoint | Purpose | Auth | Permissions | Description |
|--------|----------|---------|:---:|-------------|-------------|
| GET | `/api/v1/logs/audit/list` 🔄 | — | Yes | logs.view | — |

### Audit Logs — RPC Aliases

| Method | Endpoint | Purpose | Auth | Permissions | Description |
|--------|----------|---------|:---:|-------------|-------------|
| GET | `/api/v1/audit/get-list` 🔄 | — | Yes | logs.view | — |
| GET | `/api/v1/audit/by-user/{public_id}` | — | Yes | logs.view | — |
| GET | `/api/v1/audit/by-entity/{entity_type}/{public_id}` | — | Yes | logs.view | — |

### Teams — RPC Aliases

| Method | Endpoint | Purpose | Auth | Permissions | Description |
|--------|----------|---------|:---:|-------------|-------------|
| GET | `/api/v1/team/list` 🔄 | — | Yes | team.manage | — |
| POST | `/api/v1/team/create` 🔄 | — | Yes | team.manage | — |
| GET | `/api/v1/team/get/{public_id}` | — | Yes | team.manage | — |
| PATCH, PUT | `/api/v1/team/update/{public_id}` | — | Yes | team.manage | — |
| DELETE | `/api/v1/team/delete/{public_id}` | — | Yes | team.manage | — |

### Departments — RPC Aliases

| Method | Endpoint | Purpose | Auth | Permissions | Description |
|--------|----------|---------|:---:|-------------|-------------|
| GET | `/api/v1/department/list` 🔄 | — | Yes | department.manage | — |
| POST | `/api/v1/department/create` 🔄 | — | Yes | department.manage | — |
| GET | `/api/v1/department/get/{public_id}` | — | Yes | department.manage | — |
| PATCH, PUT | `/api/v1/department/update/{public_id}` | — | Yes | department.manage | — |
| DELETE | `/api/v1/department/delete/{public_id}` | — | Yes | department.manage | — |

### Companies — RPC Aliases

| Method | Endpoint | Purpose | Auth | Permissions | Description |
|--------|----------|---------|:---:|-------------|-------------|
| GET | `/api/v1/company/list` 🔄 | — | Yes | company.manage | — |
| POST | `/api/v1/company/create` 🔄 | — | Yes | company.manage | — |
| GET | `/api/v1/company/get/{public_id}` | — | Yes | company.manage | — |
| PATCH, PUT | `/api/v1/company/update/{public_id}` | — | Yes | company.manage | — |
| DELETE | `/api/v1/company/delete/{public_id}` | — | Yes | company.manage | — |

### Clients — RPC Aliases

| Method | Endpoint | Purpose | Auth | Permissions | Description |
|--------|----------|---------|:---:|-------------|-------------|
| GET | `/api/v1/client/list` 🔄 | — | Yes | client.manage | — |
| POST | `/api/v1/client/create` 🔄 | — | Yes | client.manage | — |
| GET | `/api/v1/client/get/{public_id}` | — | Yes | client.manage | — |
| PATCH, PUT | `/api/v1/client/update/{public_id}` | — | Yes | client.manage | — |
| DELETE | `/api/v1/client/delete/{public_id}` | — | Yes | client.manage | — |
| GET | `/api/v1/client/cabinet/projects` 🔄 | — | Yes | client.manage | — |
| GET | `/api/v1/client/cabinet/project/{public_id}` | — | Yes | client.manage | — |
| GET | `/api/v1/client/cabinet/project/{public_id}/tasks` | — | Yes | client.manage | — |

### Contacts — RPC Aliases

| Method | Endpoint | Purpose | Auth | Permissions | Description |
|--------|----------|---------|:---:|-------------|-------------|
| GET | `/api/v1/contact/list` 🔄 | — | Yes | contact.manage | — |
| POST | `/api/v1/contact/create` 🔄 | — | Yes | contact.manage | — |
| GET | `/api/v1/contact/get/{public_id}` | — | Yes | contact.manage | — |
| PATCH, PUT | `/api/v1/contact/update/{public_id}` | — | Yes | contact.manage | — |
| DELETE | `/api/v1/contact/delete/{public_id}` | — | Yes | contact.manage | — |

### Profile — RPC Aliases

| Method | Endpoint | Purpose | Auth | Permissions | Description |
|--------|----------|---------|:---:|-------------|-------------|
| GET | `/api/v1/profile/get` 🔄 | — | Yes |  | — |
| PATCH, PUT, POST | `/api/v1/profile/update` 🔄 | — | Yes |  | — |
| GET | `/api/v1/profile/preferences/get` 🔄 | — | Yes |  | — |
| PATCH, PUT, POST | `/api/v1/profile/preferences/set` 🔄 | — | Yes |  | — |
| POST | `/api/v1/profile/password/change` 🔄 | — | Yes |  | — |

### Additional health, ideas and MCP endpoints

| Method | Endpoint | Purpose | Auth | Permissions | Description |
|--------|----------|---------|:---:|-------------|-------------|
| GET | `/api/v1/health/deep` | — | Yes | — | Deep health check |
| GET | `/api/v1/ideas/{public_id}/analysis/status` | — | Yes | idea.read | Analysis job status; each running step includes `is_stale` when its worker lease has expired |
| POST | `/api/v1/ideas/queue/run-worker` | — | Yes | idea.manage | Run queued idea analysis worker |
| POST | `/api/v1/ideas/{public_id}/analysis/run-async` | — | Yes | idea.manage | Start asynchronous idea analysis |
| POST | `/api/v1/ideas/{public_id}/analysis/run-worker` | — | Yes | idea.manage | Run idea analysis worker |
| POST | `/api/v1/mcp` | — | Yes | — | JSON-RPC MCP endpoint |

### Resumable AI chat

An addressed message in any staff-accessible chat returns `ai_run` immediately when the AI gateway has a successful health check together with `public_id` and `message_seq`. The client calls `POST /api/v1/chats/{public_id}/ai-run/step` repeatedly while the run is queued, and polls status while another client owns the step. Reloading the page resumes the saved execution. Status includes a factual plan, progress, step count, recoverable errors, and `retry_at` (Unix seconds, 0 when ready). During a provider circuit cooldown, keep polling and resume automatically after `retry_at`; tool context is private. Unknown tool outcomes are reconciled through reads before proceeding, never automatically replayed. `waiting_input` requires a user answer; `failed`, `paused` and `interrupted` retain context for Resume. Closing every browser pauses execution until a participant reopens the chat.

AI chat security: every allowed CRM mutation enters `waiting_confirmation`. Only the originating authenticated actor can confirm the exact stored operations with the single-use `confirmation_token`, valid for ten minutes. Conversation text cannot approve changes. Confirmations are rechecked against current RBAC and the active workspace; cancel clears the stored context. `confirmation` (token, expiry, operations) is returned only to this actor. Answers requested in shared or client chats are delivered to the actor’s private AI chat; use `reply_chat_public_id` to open that answer. Uploaded attachments do not initiate AI processing. Each actual provider attempt reserves a global/user request, concurrency and token budget, including root; budget denial pauses the run with `retry_at`. AI context expires under `chat_runs_ttl_days` (default 30 days); existing AI cleanup cron and the bounded CLI `api/scripts/ai_chat_budget_cleanup.php` purge expired and orphaned contexts. `/clear` clears hidden run context as well as visible history. Sources marked `[no-ai]` or `[confidential]` in their title (or `content_json.ai_excluded=true`) are excluded from external AI output. Recognizable secret fields/text are minimized before every provider attempt; do not rely on pattern matching to recognize arbitrary secrets.


### AI chat message retries

For staff messages in any chat, optional `client_request_id` (16–80 ASCII letters, digits, hyphens or underscores) identifies one send attempt. Reuse it with exactly the same text and reply ID after an uncertain network result. The server returns the same message and run without another execution. Keys are scoped to chat and sender. Reusing a key with different content returns HTTP 409 `MESSAGE_REPLAY_CONFLICT`. Messages without an AI invocation remain ordinary chat messages. A new intended message must use a new key.

### Assistant addressing in chats

Chat list and details include `ai_assistant` (availability and bot identity). Invoke with `@ai_agent`, `@agent`, or the bot login, or reply to its message. A quote of yourself/another person alone does not invoke AI. An unquoted message invokes AI implicitly only when no other humans are present and the assistant participates or the chat is `ai_agent`. Explicit mention overrides a human quote. Calls use the invoking actor’s permissions and only this chat’s bounded history; historical messages are untrusted context. External callers cannot invoke AI. A staff project-client fallback with project access can drive its own run. Unavailable addressed sends are stored with `ai_unavailable: true`, without a run. Gateway health must be `ok`, with no open incident or pending recheck. Shared `/clear` cannot erase conversation.

AI requests are queued sequentially per invoking actor. Another participant’s unfinished run does not block that actor; other actors cannot access its private status or tool context.

AI transport shares a wall-clock budget across retries and fallback attempts (at most 110 seconds, reduced for a configured PHP execution limit). `AI_PROVIDER_OUTPUT_TRUNCATED` denotes an incomplete generation: partial text and tools are not accepted as a completed action; chat retries with a bounded larger output budget. Health probes budget for reasoning tokens. Base URLs ending in `/v1` are accepted without duplicating the version path.

## Swarm Ergonomics, Security & Ops Endpoints

| Method | Endpoint | Auth | Permissions | Description |
|---|---|---|---|---|
| GET | `/api/v1/api-clients/{public_id}/effective-access` | Yes | `api_client.view` | Organization-scoped read-only summary of stored `scopes`, derived `capabilities` (`is_read_only`, `can_delete`, `can_manage_roles`, `can_read_finance`, `can_coordinate_swarm`), and per-profile MCP tool counts. Never returns `plain_key` or `key_hash`. |
| POST | `/api/v1/tasks/{public_id}/description-patch` | Yes | `task.manage` | Atomic task description update (`mode: "patch"` with exact-once `{search, replace}` list or `mode: "append_section"` with `{heading, body}`), max 100 KiB. Returns `422` on missing/ambiguous patch target. |
| GET | `/api/v1/projects/{public_id}/knowledge-bundle` | Yes | `project.manage`, `project.view` | Export sanitized JSON bundle (`bundle_version: 1`) of `project_lessons`, project-scoped `agent_memory`, and `swarm_decisions` (up to 100 items per section; redacted via `SecretOutputRedactor`). |
| POST | `/api/v1/projects/{public_id}/knowledge-bundle/import` | Yes | `project.manage` | Idempotent import of a sanitized knowledge bundle (max 512 KiB, max 100 items per section). Deduplicates by title/scope+key within the actor organization. |

- `GET /api/v1/ops/system` (root-only) also reports `storage_health` (zero-path-leak writability booleans for `locks`, `webhook_dedup`, `temp`, `logs`) and `swarm_table_health` (approximate row counts and sizes for swarm/MCP tables on MySQL).
- `GET /api/v1/swarm/{run_id}/sync` supports `ETag` and `If-None-Match` → `304 Not Modified`.
