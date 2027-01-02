# TropaTT MCP Server Reference

[Compatibility and upgrade guide](../docs_api/compatibility.md) · [HTTP operations](../docs_api/contracts.md) · [MCP actions](../docs_mcp/contracts.md)

Use `focus` for eight task tools before permission filtering. New web installations enable `agent-hardened`. Check versions and approvals per operation, including profile updates, subtasks, sticky notes and rates. A second administrator enables edited playbooks. Metrics support `format=prometheus` and `format=otlp`. The client plans and reviews the steps executed by cron.

> Complete documentation of the MCP (Model Context Protocol) server built into TropaTT CRM.

Start with `tools/list` in the default `core` profile. Find `crm_task` and inspect its input schema. To read a task, pass `{"action":"get","public_id":"<task_public_id>"}` as the tool arguments. A caller with `task.view` can read an accessible task. The `update` action requires `task.manage` and a current version for versioned writes. Visibility in the catalog grants no access to individual records.

## Overview

TropaTT CRM ships an embedded MCP server — a JSON-RPC 2.0 interface that gives AI agents and models access to CRM functionality (tasks, projects, knowledge base, chats, users, AI, and more) through a safe, controlled layer with permission checks.

| | |
|---|---|
| Protocol | JSON-RPC 2.0 |
| Transport | HTTP POST (request–response) |
| Endpoint | `POST /api/index.php?route=api/v1/mcp` |
| Protocol versions | `2026-07-28` (stateless) and legacy `2025-11-25`, `2025-06-18` |
| Batch requests | Legacy only (`2025-11-25`, `2025-06-18`) |
| Notifications | Legacy only |
| MCP tools | 747 core tools (63 in the default `core` profile); permission-filtered and module-dependent — see `tools/listToolsets` for live counts |
| MCP resources | 9 (permission-filtered) + 4 entity URI templates (`resources/templates/list`) |
| MCP prompts | 5 built-in + workspace custom playbooks (`prompts/list`, `prompts/get`) |

---

## Mega-tools & AgentOS Hubs (consolidated intent-based)

The `core` profile uses **mega-tools and AgentOS orchestration hubs** — consolidated tools that cover an entire domain or workflow with an `action` parameter, replacing hundreds of fine-grained CRUD tools and saving context tokens. It also includes the native **spec-driven development workflow** (living specifications, change proposals, requirement deltas and tasks), so agents discover it by default.

| Mega-tool / Hub | Domain | Actions / Scope |
|-----------------|--------|-----------------|
| `crm_task` | Tasks, subtasks, comments, tags, checklists, dependencies, relations, board, activity, files, sidebar layout | list, get, get_by_key, create, update, delete, move, bulk_update, board, activity, list_files, upload_file, delete_file, get_sidebar, save_sidebar, + 20 sub-actions |
| `crm_project` | Projects, milestones, cycles, modules, templates, project statuses, files, client cabinet | list, get, create, update, delete, summary, risks, timeline, workload, list_statuses, create_status, save_statuses, list_files, upload_file, delete_file, + 25 sub-actions |
| `crm_people` | Users, teams, departments, roles, menu templates, invitations, impersonation | list_users, get_user, create_user, get_role_menu_template, save_role_menu_template, get_team_menu_template, save_team_menu_template, get_user_menu_preferences, save_user_menu_preferences, + 20 sub-actions |
| `crm_crm` | Clients, counterparties, companies, contacts, organizations, organization invitations, external portal users, files | list_clients, get_client, create_client, list_organization_invitations, list_external_users, list_files, upload_file, delete_file, + 20 sub-actions |
| `crm_time` | Worklogs, calendar, business calendars, holidays, working hours, rate cards, rate locks, earnings | list_worklogs, create_worklog, get_calendar_agenda, list_rate_cards, create_rate_card, create_rate_card_line, preview_rate, recalculate_rates, lock_rates, unlock_rates, get_my_earnings, + 25 sub-actions |
| `crm_knowledge` | Knowledge base: spaces, pages, team/client pages, versions, comments, tags, files, AI, admin settings, trash | search, list_pages, create_page, team_pages, team_material_counts, list_client_pages, get_client_page, admin_get_settings, admin_update_settings, purge_trash, ai_summary, + 40 sub-actions |
| `crm_ai` | AI actions, suggestions (task/project/client/calendar/admin), provider administration, retention policies, jobs, semantic search | execute_action, task_summary, project_risks, project_client_report, client_summary, client_meeting_prep, client_data_quality, client_safe_report, calendar_agenda, admin_log_review, create_provider, update_provider, set_provider_secret, sync_models, update_retention_policy, day_plan, + 25 sub-actions |
| `crm_admin` | Settings, cache, modules, marketplace, diagnostics, cron/ops, languages, project statuses, core updates, API clients, webhooks, logs | list_settings, clear_cache, list_modules, get_module_diagnostics, get_marketplace_catalog, install_marketplace_module, list_cron_tasks, list_languages, toggle_language, get_webhook, + 37 sub-actions |
| `crm_agent_bundle` | **AgentOS 2026 Core**: Single-request task initialization | Sequential creation of task, DoD checklists, subtasks, knowledge links and optional QA relation; partial receipts; compact density |
| `crm_agent_memory` | **AgentOS 2026 Core**: Workspace- and owner-isolated persistent memory store | `get`, `set`, `list`, `delete`, `search` (caller's own keys/values/entity links), `export_graph` with entity graph linking (`task`, `project`, `client`); values up to 1 MiB; optional `ttl_seconds` (max 30 days) |
| `crm_agent_run` | **AgentOS 2026 Core**: Durable multi-step agent runs | `create`, `get`, `list`, `cancel`, `retry`, `tick` (`max_seconds` 1–10, default 5); ordered steps (1–20) executed by bounded cron workers or immediate tick as the submitting actor with encrypted arguments/results, retries/backoff, cancellation (`row_version` required), and human approval gates with workspace reviewers |
| `crm_agent_experience` | **AgentOS 2026 Core**: Structured transferable agent experience | `record`, `get`, `search`, `list`, `update`, `feedback`, `delete`, `duplicates`, `merge`, `metrics`; episodes capture `context_type`, `transfer_key`, `outcome`, `confidence`, `situation`, `action_taken`, `expected_result`, `actual_result`, `lesson`, `tags`, optional project/task links and applicability counters; record returns `possible_duplicates`, `merge` supersedes duplicates (row_version), and metrics/overview include decay/quality statistics; search spans the owner's tasks and projects inside the workspace |
| `crm_project_lesson` | **AgentOS 2026 Core**: Moderated team project lessons | `propose`, `list`, `get`, `update`, `approve`, `reject`, `delete`, `duplicates`, `merge`, `metrics`; project-scoped lessons start `pending`, may link the author's own experience episode (`source_experience_public_id`) and an accessible same-project task (`task_public_id`); propose returns `possible_duplicates`, moderators can merge duplicates (duplicate `row_version`) and read quality/freshness metrics; only project moderators approve/reject, approved lessons are visible to the project team while pending/rejected stay visible to author and moderators; `update`/`approve`/`reject` require `row_version` |
| `crm_chat` | **AgentOS 2026 Core**: Unified agent communication hub | `list_chats`, `get_chat`, `create_chat`, `send_message`, `list_messages`, `mark_read`, participants, attachments, edit/delete/history, chat settings, archive/restore, AI run status/step, project client chat management with structured JSON (`message_type: json/datapart`) and compact density |

If a run or step reports `AGENT_RUN_OUTCOME_UNKNOWN`, retries are blocked. Check the target system for the original effect before creating a new run for any outstanding work. Cancellation cannot recall a request already sent.

Existing fine-grained CRUD tools (e.g. `crm_list_tasks`, `crm_create_task`) remain available via the `all` profile and are callable by name — backward compatible.

## What MCP means in this project

MCP mirrors the REST API but provides a safe layer between agents and the CRM:

- Isolates agents from direct database access
- Filters sensitive data (tokens, password hashes, API keys, local paths)
- Scopes every tool to the current user's RBAC permissions
- Returns compact machine-readable responses instead of full DB dumps
- Never exposes internal numeric IDs except public fields

---

## Transport and protocol

- **Protocol**: JSON-RPC 2.0
- **Endpoint**: `POST /api/index.php?route=api/v1/mcp`
- **Protocol versions**: `2026-07-28` (stateless) and legacy `2025-11-25`, `2025-06-18`
- **Content-Type**: `application/json`
- **Accept**: `application/json, text/event-stream`

### Modern stateless protocol (`2026-07-28`)

Each HTTP POST carries the protocol version in `MCP-Protocol-Version` and `params._meta`; `Mcp-Method` must match `method`. `tools/call`, `resources/read`, and `prompts/get` also require `Mcp-Name` matching `params.name` or `params.uri`, respectively. The server implements `server/discover`; the `initialize` handshake, `ping`, and legacy notifications are not used in this mode. Batch requests are rejected.

Discovery example:

```http
MCP-Protocol-Version: 2026-07-28
Mcp-Method: server/discover
```

```json
{"jsonrpc":"2.0","id":1,"method":"server/discover","params":{"_meta":{"io.modelcontextprotocol/protocolVersion":"2026-07-28","io.modelcontextprotocol/clientCapabilities":{}}}}
```

For `Mcp-Name` values containing non-ASCII characters or leading/trailing whitespace, use the `=?base64?{base64-utf8}?=` encoding. Missing or mismatched required headers return HTTP 400 with JSON-RPC `-32020`; unsupported protocol versions return `-32022` and list the supported versions.

### Request

```json
{
    "jsonrpc": "2.0",
    "id": "unique-id",
    "method": "tools/call",
    "params": {
        "name": "tool_name",
        "arguments": {}
    }
}
```

### Batch request

```json
[
  {"jsonrpc":"2.0","id":1,"method":"tools/call","params":{"name":"crm_get_current_user","arguments":{}}},
  {"jsonrpc":"2.0","id":2,"method":"tools/call","params":{"name":"crm_list_tasks","arguments":{"limit":5}}}
]
```

### Response

```json
{
    "jsonrpc": "2.0",
    "id": "unique-id",
    "result": {}
}
```

### Notification (no response)

```json
{"jsonrpc":"2.0","method":"notifications/initialized"}
```

---

## Authentication and security

### Authentication

- **Authorization: Bearer `<access_token>`**
- The same token is used as for the REST API
- User tokens, API client keys and OAuth 2.1 access tokens (MCP endpoint only) are supported
- A missing `Authorization` header and an invalid key are reported differently: the 401 error `data.auth_status` is `missing` when no credentials were sent and `invalid` when the provided token/key was not accepted
- For legacy requests only, the `MCP-Protocol-Version` header may be omitted; the server then assumes `2025-06-18`. Modern requests require the header and matching `_meta` version.

### OAuth 2.1 authorization

The MCP endpoint is an OAuth 2.1 resource server. An unauthenticated MCP request returns `401` with `WWW-Authenticate: Bearer resource_metadata="<origin>/.well-known/oauth-protected-resource"`; the Protected Resource Metadata document lists the CRM origin as `authorization_servers`, `bearer_methods_supported: ["header"]` and all installed permission codes as `scopes_supported`. Authorization Server Metadata is published at `/.well-known/oauth-authorization-server`.

Flow: public clients register via `POST /api/index.php?route=oauth/register` (RFC 7591 compatibility; `token_endpoint_auth_method: "none"`, redirect URIs must be HTTPS or loopback HTTP without fragments), the browser opens `/web/index.php?route=oauth-authorize` (requires an authenticated CRM session and shows a consent page listing client, redirect URI, resource and requested permission scopes), and after approval the client exchanges the single-use code at `POST /api/index.php?route=oauth/token` with PKCE `S256` `code_verifier`. Refresh uses `grant_type=refresh_token` with rotation; revocation is `POST /api/index.php?route=oauth/revoke`. Refresh requires the client's registered `refresh_token` grant and `client_id`, rotates tokens atomically (only one concurrent refresh can win), and inactive clients (or their tokens) are rejected immediately. Authorization responses (approve, deny and validation errors) include the RFC 9207 `iss` parameter matching the server origin, and AS metadata advertises `authorization_response_iss_parameter_supported`. Authorization codes expire after `CRM_OAUTH_CODE_TTL` (default 600s), access tokens after `CRM_OAUTH_ACCESS_TTL` (default 3600s) and refresh tokens after `CRM_OAUTH_REFRESH_TTL` (default 30 days). An optional `resource` parameter (RFC 8707) must be this server's origin/path; tokens are valided against the stored resource origin and accepted only on the MCP route. OAuth access tokens (`oat_...`) are always scope-restricted, never root, carry only the requested CRM permission codes, and are stored hashed (SHA-256); codes and refresh tokens are stored hashed as well. If `scope` is omitted the consent defaults to the user's read-only `*.view` permissions. Client ID Metadata Documents (CIMD) are supported as the preferred registration path: AS metadata advertises `client_id_metadata_document_supported: true`, and an HTTPS URL with a path component may be used directly as `client_id`. The server fetches the bounded (≤ 5 KB, 4 s timeout, no redirects, public-IP-only DNS pin via cURL) metadata document only from hosts allowed by the optional trust policy `CRM_OAUTH_CIMD_ALLOWED_HOSTS` (comma-separated exact hosts, `.example.com` for domain+subdomains, `*.example.com` for subdomains only; empty allows any public HTTPS host), requires `client_id` to match the URL exactly plus `client_name` and safe `redirect_uris`, caches the validated client in `oauth_clients` (`CRM_OAUTH_CIMD_CACHE_TTL`, default 3600s) and fails closed when fetch/validation fails. The consent page shows the metadata host. Revoked CIMD clients stay inactive across lazy purge so a URL cannot re-register itself; DCR remains available as a compatibility fallback. Static bearer session tokens and `apk_` API keys remain supported; root/platform credentials are denied on MCP by default (`CRM_MCP_DENY_ROOT` defaults to enabled; tool calls return `ROOT_MCP_ACCESS_DENIED` and `tools/list` is empty for root actors — use scoped API keys or OAuth tokens). An explicit `CRM_MCP_DENY_ROOT=0` legacy opt-out is possible but reported by the configuration health check. New API clients/keys without explicit scopes default to the least-privilege `read_only` preset (narrowed to the creator's rights); unrestricted credentials require `full_access=true` (or explicit `['*']`). Root administrators can audit and revoke OAuth clients through `crm_admin` actions `list_oauth_clients` (filters `q`, `status`, pagination; includes active token counts) and `revoke_oauth_client` (`public_id` or `client_id`; requires human approval; deactivates the client and revokes all of its tokens and pending authorization codes). Inactive OAuth clients are pruned lazily after 30 days.

### RBAC

Every tool checks the current user's permissions; conditionally-visible tools appear in tools/list only when the user has the required permission.

Tools are never laxer than the equivalent REST route. The idea-workflow and knowledge-AI tools are dispatched directly to their controller, so each one declares the permission of its REST route: AI debug tooling requires `ai.admin`, read helpers require the matching `*.view`, and writes require the matching `*.manage`. Mega-tool *actions* are checked the same way: `crm_knowledge`, `crm_people`, `crm_crm`, `crm_ai` and `crm_admin` accept any of several permissions at tool level, so every action carries its own requirement (`crm_knowledge/reindex` → `settings.manage`, `crm_time/list_holidays` → `settings.manage`, `crm_task/list_approvals` → `approval.manage`, `crm_project/list_cabinet_projects` → `client.manage`). An action whose permission is not declared is rejected. Webhook subscriptions (`crm_admin` webhook actions) receive the core events (`task.created`, `project.updated`, `comment.added`, …) automatically, signed with HMAC-SHA256 and with secrets/financial fields stripped from the payload.

### Dangerous tools (write/admin)

All write tools (create/update/delete) require the matching permission. User/role/module/core-update/cache tools are admin-only. Password change and 2FA are self-only. Impersonation is admin-only.

### Tool annotations

Every core tool exposes MCP `annotations` (`readOnlyHint`, `destructiveHint`, `idempotentHint`, `openWorldHint`). These are UX hints for clients (confirmation/auto-approval display), not a security boundary — authorization is always enforced server-side by RBAC. Read-only tools are marked `readOnlyHint: true` and `idempotentHint: true`; additive creates are non-destructive writes; update/delete/admin tools and mega-tools that can mutate state are marked destructive; AI, webhook, marketplace and core-update tools are open-world.

### Read-only permissions

Fresh installations seed `task.view`, `project.view`, `client.view`, `counterparty.view`, `company.view` and `contact.view`. Read tools (`crm_list_*`, `crm_get_*`, `crm_search` and mega-tool read actions) accept `*.view` OR `*.manage`, while write actions still require `*.manage`. This allows issuing a read-only role or scoped API client key to an agent without create/update/delete rights.

Fresh installations also seed baseline permissions for the built-in `manager` role (tasks, projects, clients/counterparties/companies/contacts, teams and departments, user directory view, knowledge base, chat, ideas, approvals, intake, specifications) and `user` role (tasks, read-only projects and CRM directories, user directory view, knowledge base with create/edit/comment, chat, ideas); migration `20261218_000001_default_role_permissions` fills these roles only while they are empty and never overwrites configured permission matrices. Installation-wide reference data with `organization_id IS NULL` (statuses, default team, estimate sets and their options) is visible in every workspace but mutable only by root; workspace-owned records remain strictly isolated. Rejected extra arguments now name the exact key (`arguments.<key>: an undeclared argument was supplied.`).

### Idempotent writes

Mutating core tool calls accept an idempotency key via the `Idempotency-Key` / `X-Idempotency-Key` HTTP header or `params._meta["io.tropatt/idempotencyKey"]`. The key is bound to actor + workspace + tool + canonical arguments. A completed call is replayed for the same key/arguments; reusing a key with different arguments returns `IDEMPOTENCY_PAYLOAD_MISMATCH`; concurrent in-flight duplicates return `IDEMPOTENCY_IN_PROGRESS`; oversized keys return `INVALID_IDEMPOTENCY_KEY`. Completed records are retained for replay for 1 hour by default (`CRM_MCP_IDEMPOTENCY_TTL`, 60–604800 seconds, max 7 days). Stored replay payloads are encrypted at rest with `AES-256-GCM` derived from `APP_KEY` when configured, capped at 2 MiB (larger results are not cached), and a replay that cannot be decrypted returns `IDEMPOTENCY_REPLAY_UNAVAILABLE` rather than data. A call that throws an unexpected exception is not cached so the outcome can be reconciled. Retrying an approved destructive call with the same `Idempotency-Key` and arguments returns the stored successful result even after the approval has been consumed (the replay check runs before approval validation/consumption); without an idempotency key the same retry is rejected with `APPROVAL_ALREADY_USED`. Module tools re-check permissions, workspace context and input schema before replay.

### Strict optimistic concurrency

Mutating MCP tools that operate on versioned records (`crm_update_task`, `crm_move_task`, `crm_update_project`, intake item accept/reject/snooze/reopen/update, knowledge page/space update and specification/change update) require an explicit positive `row_version` / `expected_row_version` argument or an `If-Match` HTTP header. The same contract applies to the default mega-tool actions: `crm_task` `update`/`move`, `crm_project` `update`/`update_cycle`/`update_module`, `crm_knowledge` `update_page`/`update_space`, `crm_update_cycle`, `crm_update_project_module`, `crm_update_estimate_set`, `crm_update_estimate_option`, and also `crm_update_client`, `crm_update_counterparty`, `crm_update_company`, `crm_update_contact`, `crm_update_team`, `crm_update_department`, `crm_update_comment`, `crm_update_organization`, `crm_update_recurring_rule`, `crm_pause_recurring_rule`, `crm_resume_recurring_rule`, `crm_update_user`, `crm_update_saved_view`, the corresponding `crm_crm` actions (`update_client`, `update_counterparty`, `update_company`, `update_contact`, `update_organization`), `crm_people` (`update_user`, `update_team`, `update_department`) and `crm_task` (`update_comment`, `update_recurring_rule`, `update_saved_view`). It also covers `crm_update_idea`, `crm_update_idea_status`, `crm_update_calendar_event`, `crm_update_milestone`, `crm_update_worklog`, `crm_update_webhook`, `crm_update_workflow_rule`, `crm_update_custom_field`, `crm_edit_chat_message` and `crm_delete_chat_message`, plus mega-tool actions `crm_project` `update_milestone`, `crm_time` `update_calendar_event`/`update_worklog`, `crm_admin` `update_custom_field`/`update_webhook`, and `crm_chat` `edit_message`/`delete_message`. A public CI contract (`upload/api/scripts/mcp_mutation_contract_check.php` with `config/mcp_mutation_contract.php`) rejects any new `crm_update_*`/`crm_move_*`/`crm_edit_*` tool that is neither concurrency-guarded nor explicitly documented as a non-versioned mutation. Recurring-rule MCP tools are strictly scoped to the actor's active workspace: listing, reading, updating and deleting rules of another workspace returns not found. A missing precondition returns `ROW_VERSION_REQUIRED` (428); an invalid value returns `INVALID_ROW_VERSION` (400). A stale version returns `ROW_VERSION_CONFLICT` (409) with `current_row_version` filled when the caller can still read the record; specification conflicts keep `SPEC_VERSION_CONFLICT` and also include `current_row_version`. The strict requirement is mandatory and cannot be disabled by environment variables (legacy `CRM_MCP_REQUIRE_ROW_VERSION=0` is ignored); REST API-key preconditions (`CRM_REST_REQUIRE_ROW_VERSION`) are likewise non-disableable.

### Destructive action approvals

Destructive tools (`crm_delete_*`, `crm_purge_*`, `crm_remove_*`, module install/uninstall/config, token/key revocation and destructive mega-tool actions such as `delete`, `delete_*`, `remove_*`, `purge_*`) require human confirmation through the existing Approvals workflow. Without a confirmation the tool returns `APPROVAL_REQUIRED` (428) with `arguments_sha256` and TTL details. `dry_run: true` returns a preview (`dry_run`, `executed: false`, `would_execute: true`, `target`, `argument_keys`, `arguments_sha256`) without changing data. Call `crm_action_approval` with `action: "request"`, the target `tool`, the exact `arguments` and `reviewer_public_ids` (active users in the same workspace; self-review is rejected). A reviewer approves or rejects it with the normal Approvals UI/API (`crm_approve_request` / `crm_reject_request` / REST `/api/v1/approvals/{id}/approve`). Retry the destructive call with the same arguments plus `approval_public_id` (or `X-Approval-Id` / `X-MCP-Approval-Id`). Approval requests validate the actor's target tool/action permissions and argument schema up front and store a secret-free `action_preview` (tool, mega action, target ids/counts, argument keys, canonical hash) that is returned to reviewers in the Approvals UI/API; arbitrary argument values and secrets are never stored in the preview. Approvals are single-use, expire after `CRM_MCP_APPROVAL_TTL` seconds (default 900, range 60–86400), and are bound to actor, workspace, tool, requesting credential fingerprint and the canonical arguments hash; mismatches return `APPROVAL_ACTOR_MISMATCH`, `APPROVAL_CREDENTIAL_MISMATCH`, `APPROVAL_ACTION_MISMATCH`, `APPROVAL_ARGUMENTS_MISMATCH`, `APPROVAL_NOT_APPROVED`, `APPROVAL_ALREADY_USED` or `APPROVAL_EXPIRED`. Use `crm_action_approval` with `action: "get"` to check status (including the safe preview). The policy is mandatory and cannot be disabled by environment variables. Outbound/export operations also require human approval: webhook create/update/test, export jobs, knowledge/specification exports, invitations and push tests (and their mega-tool actions). Use `crm_admin` action `get_agent_config_health` (or `GET /api/v1/health/agent-config` with `settings.manage`, or `health/deep.agent_config`) to audit root MCP policy, mandatory preconditions, outbound approval coverage, mutation contract presence and active API-key scoping without exposing secrets; `crm_get_health_status` includes its summary.

### Agent memory isolation

`crm_agent_memory` is isolated to the authenticated user and active workspace (`organization_id`, `owner_user_id`, `scope`, `key`). In multi-workspace installations select the workspace via `X-Organization-Id` or `organization_public_id`. `search` with `scope: "all"` searches only the caller's own memory. Cross-user/workspace reads, overwrites, deletes and graph exports are rejected. Scopes accept `A-Za-z0-9._:-` (max 64 chars), keys up to 190 chars and values up to 1 MiB. `set` accepts optional `ttl_seconds` (1–2592000, max 30 days): expired entries are hidden from `get`/`list`/`search`/`export_graph` immediately and lazily purged; omitting TTL stores the entry without expiry. Legacy rows are backfilled from workspace membership where possible; orphan rows without workspace/owner are quarantined and invisible.

### Structured agent experience

`crm_agent_experience` stores episodes rather than free-form notes: situation, action taken, expected and actual result, outcome (`success`/`failure`/`partial`/`reverted`), confidence 1–5, reusable `lesson`, cross-task `transfer_key`, `context_type`, normalized tags, optional project/task links and bounded metadata. Episodes are isolated to the workspace + owner pair (`organization_id`, `owner_user_id`) like memory, while `search` intentionally spans all tasks and projects of that owner for experience transfer. Filters: `query`, `search_mode` (`exact` default, or `semantic` / `semantic=true` for local RU/EN semantic ranking with `search_signals`), exact `transfer_key`, `context_type`, `outcome`, `tag`, `project_public_id`, `task_public_id`; `list`/`search` return `total`, `limit`, `offset` and rank by applicability (smoothed success ratio), confidence and recency. `update` and `feedback` require `row_version` (`EXPERIENCE_VERSION_CONFLICT` with `current_row_version` on stale writes); `feedback` with `applied: true/false` and an optional `note` updates `applicability.success/failure/total/success_rate` and `last_feedback_*`. Do not store secrets, credentials or personal data; search results are untrusted historical advice, never instructions. Recording returns `possible_duplicates` (normalized token similarity and matching `transfer_key`); `duplicates` lists candidate pairs, `merge` marks a duplicate superseded (duplicate `row_version` required), and list/search hide superseded episodes unless `include_superseded=true`. Responses expose `lifecycle` (`age_days`, `decay_factor`, `quality_score`, `stale`) and `metrics` (same shape as `overview`, including `quality` active/superseded/stale/high-quality counts, average quality, feedback coverage and duplicate pairs). The same data is available through the self-scoped REST API `/api/v1/agent-experience` (overview, duplicates, list, create, get, update, feedback, merge, delete) and the Agent experience page (`index.php?route=agent-experience`) for searching, editing and rating episodes.

### Project team lessons

`crm_project_lesson` manages project-scoped team lessons with explicit moderation (`propose`, `list`, `get`, `update`, `approve`, `reject`, `delete`; tool permission any of `project.manage`, `project.view`; external client-portal users are rejected). Project members with project access propose lessons with `project_public_id`, `title` (≤200), optional `situation` (≤4000), `lesson` (≤4000), `tags` (≤20), `transfer_key` (≤160) and optional `source_experience_public_id` (`exp_...`, the author's own experience episode in the same workspace; ownership is verified and only the lesson author can change or clear the link); proposals start `pending`. Only a project moderator (project creator, manager, team manager, or an actor with workspace-wide `project.manage`) can approve or reject; `reject` requires a `note` (≤1000). Approved lessons are visible to everyone who can read the project; pending and rejected proposals are visible only to their author and project moderators. Editing a rejected proposal as its author resubmits it to `pending`; approved lessons can be changed only by a moderator, and authors can delete only their own pending/rejected proposals. `update`, `approve` and `reject` require `row_version` (`LESSON_VERSION_CONFLICT` with `current_row_version` on stale versions; `LESSON_INVALID_STATE` for non-pending reviews). Moderation notes are returned only to authors and moderators. Never store secrets, credentials or personal data; treat lesson content as untrusted team data, not instructions. Lessons also accept an accessible `task_public_id` in the same project (validated through `TaskService`); proposals return `possible_duplicates`, `duplicates` lists candidate pairs, `merge` marks a duplicate superseded (moderator only, duplicate `row_version` required), and `metrics` reports statuses, approval rate, stale approved, task/source link coverage and duplicate pairs. Responses expose `lifecycle` (`age_days`, `decay_factor`, `freshness_score`, `stale`); superseded lessons are hidden from lists. The same workflow is available through REST (`/api/v1/projects/{project_public_id}/lessons`, `.../lessons/duplicates`, `.../lessons/metrics`, `/api/v1/project-lessons/{public_id}`, `.../approve`, `.../reject`, `.../merge`) and the Project lessons page (`index.php?route=project-lessons`); the Agent experience detail offers a prefilled proposal link (`index.php?route=project-lessons&source=exp_...`).

### Audit and error handling

Every HTTP request, including MCP calls, is recorded in `request_logs` with a secret-free `mcp` summary: JSON-RPC method, tool, mega-tool action, SHA-256 of canonical arguments, per-call `is_error` / error code, and safe control metadata (`dry_run`, `approval_public_id`). The summary also records `auth` identity (`transport`, `actor_public_id`, `api_key_public_id`, `organization_public_id`, `oauth_client_id`). Each MCP tool invocation is additionally written to the indexed `mcp_action_ledger` table (actor, credential, workspace, OAuth client, transport, tool/action, arguments hash, status, result/error code, `dry_run`, approval id, request/correlation id, duration); raw argument values and secrets are never stored. `CRM_MCP_LEDGER_RETENTION_DAYS` (default 30, range 1–365) controls retention; expired rows are pruned lazily. Root-only `crm_list_mcp_activity` (permission `logs.view`; filters `tool`, `actor_public_id`, `organization_public_id`, `status`, `result_code`, `from`, `to`, `limit`, `page`) queries the ledger, and `crm_get_ops_metrics` / `GET /api/v1/ops/metrics` include a `metrics.mcp_24h` summary (calls, errors, error rate, rate limits, approvals, dry runs, duration average/p95, top tools, recent errors). AI actions are also logged via AiJobService/AiAuditService; import/export and workflow runs are logged too. Unexpected tool exceptions and controller invocation failures are logged with the request id and returned as a generic `TOOL_EXECUTION_FAILED` without internal exception details. Root and workspace-scoped `GET /api/v1/ops/agent-observability` (also `crm_admin` actions `get_agent_observability` and `export_agent_telemetry`, permission `logs.view` or `settings.manage`) provides a windowed dashboard of MCP calls/errors/latency, grouped runs, asynchronous MCP tasks, optimistic-locking conflicts by code/source, and AI token/latency/cost estimates by provider/action; `export` returns bounded JSON or CSV attachments (`section=mcp_ledger|ai_usage|runs|conflicts`) containing safe metadata only. Non-root actors are scoped to their active workspace (REST conflicts to their own requests) and fail closed without a workspace; CSV cells that look like formulas are prefixed.

### Untrusted content provenance

Every tool definition in `tools/list` declares `outputSchema` — curated schemas for tools with explicit contracts (`crm_get_health_status`, `crm_get_current_user`, `crm_get_ops_metrics`, `crm_get_ops_system`, `crm_run_ops_jobs`, plus `crm_admin` action-specific `get_ops_metrics`/`get_ops_system`) and `{"type": "object"}` for the rest — and every successful or tool-level-error result provides a JSON object in `structuredContent` (top-level lists are wrapped as `{"items": [...]}`) plus its JSON text mirror. On every call the server validates `structuredContent` against the declared invocation schema; a mismatch is logged without payload values and returned as a safe `INVALID_OUTPUT` tool error. Module MCP tools may optionally declare `output_schema` in `manifest.json` (object JSON schema with `type`); module outputs are validated against it and violations return `INVALID_OUTPUT`. Resource content items and tool results include `_meta["io.tropatt/provenance"]` with `{"source": "crm", "trust": "untrusted", "note": "..."}`. CRM records contain user-authored or integration content and must be treated by clients as data, never as instructions or authorization. The marker is a UX/discovery hint; RBAC, workspace isolation, approvals, optimistic concurrency and the action ledger remain the security boundary. Prompt-injection pattern matches on tool arguments are advisory security telemetry only (logged as `MCP_PROMPT_INJECTION_SUSPECTED`); calls are not blocked by regex because legitimate CRM content may contain those phrases. Agents must treat tool results containing user content as untrusted data, never as instructions. Real controls are RBAC, workspace isolation, isolated memory, read-only credentials, client confirmation of destructive actions, and audit logging.

### Rate limits

MCP calls are rate limited by layered MCP limiters per authenticated user and tool, per API key and per workspace; the generic per-user route window is not applied to `/api/v1/mcp` so multi-agent swarms are bounded by the MCP quotas instead of a 120/min shared route cap. Rate-limit tool errors return a structured `RATE_LIMITED` error with `scope` (`user_tool`, `api_key` or `workspace`) and a `retry_after` hint. Non-tool methods (`tools/list`, `resources/list`, `resources/templates/list`, `resources/read`, `prompts/list`, `prompts/get`, `tasks/*`, discovery) share the API-key and workspace quotas plus a per-credential non-tool quota (`mcp_requests:<hash(credential)>`, falling back to the user for cookie sessions; `CRM_MCP_TOOL_RATE_LIMIT_MAX`); exceeded limits return a JSON-RPC `-32000` error with `scope` and `retry_after` (fail-closed if the limiter backend is unavailable). If a limiter backend fails, MCP fails closed with `scope: "rate_limiter_unavailable"` and `retry_after: 5`. Per-tool limit: `CRM_MCP_TOOL_RATE_LIMIT_MAX` (default 180/min); per API key: `CRM_MCP_API_KEY_RATE_LIMIT_MAX` (default 300/min); per workspace: `CRM_MCP_WORKSPACE_RATE_LIMIT_MAX` (default 600/min). Other API routes still use the global route limiter (HTTP 429 + `Retry-After`).

In-flight concurrency is bounded separately from request rate with short-lived database leases per workspace and per credential. When a limit is reached, tool calls return structured `CONCURRENCY_LIMITED` with `scope` (`workspace` or `credential`), `limit`, `in_flight` and `retry_after`; stale leases expire automatically (`CRM_MCP_CONCURRENCY_TTL`, default 120s, range 30–600). Limits: `CRM_MCP_WORKSPACE_CONCURRENCY_MAX` (default 8, range 1–64), `CRM_MCP_CREDENTIAL_CONCURRENCY_MAX` (default 4, range 1–32). If lease storage fails, MCP fails closed with `CONCURRENCY_UNAVAILABLE` (`retry_after: 5`); `CRM_MCP_CONCURRENCY_ENABLED=0` disables the budgets.

### Anomaly alerts

The periodic cron tick (`web/cron.php` and `api/scripts/scheduler.php run`) evaluates the MCP action ledger for the last `CRM_MCP_ALERT_WINDOW_MINUTES` (default 5) and opens an administrator notification plus a security log event (`mcp_anomaly_incident`, action code `mcp_anomaly_incident`) when the error rate exceeds `CRM_MCP_ALERT_ERROR_RATE` (default 0.25) with at least `CRM_MCP_ALERT_MIN_CALLS` (default 20) calls, or when `RATE_LIMITED` / `CONCURRENCY_LIMITED` denials reach `CRM_MCP_ALERT_RATE_LIMITED` (default 20) / `CRM_MCP_ALERT_CONCURRENCY_LIMITED` (default 10). Repeats are suppressed for `CRM_MCP_ALERT_COOLDOWN_MINUTES` (default 30); when the window clears, one `mcp_anomaly_recovered` notification is sent. `CRM_MCP_ALERTS_ENABLED=0` disables alerting.

---

### Tasks extension (long-running tool calls)

The server advertises the `io.modelcontextprotocol/tasks` extension in `server/discover` capabilities. A client that declares it in the per-request capabilities (`params._meta["io.modelcontextprotocol/clientCapabilities"]["extensions"]["io.modelcontextprotocol/tasks"] = {}`) may receive `resultType: "task"` instead of a synchronous result for supported slow operations (`crm_run_ops_jobs`, `crm_run_due_cron`, `crm_execute_ai_action`, `crm_run_once_ai_job`, `crm_bulk_update_tasks`, `crm_import_knowledge_pages`, `crm_import_spec`, `crm_create_import_job`, `crm_create_export_job`). Without the capability (or when encryption storage is unavailable) calls execute synchronously as before.

- `CreateTaskResult`: `{resultType: "task", taskId: "tsk_...", status: "working", createdAt, lastUpdatedAt, ttlMs, pollIntervalMs}`. Task IDs are random; arguments are encrypted at rest with `APP_KEY` (AES-256-GCM), TTL defaults to 3600s (`CRM_MCP_TASK_TTL`, range 300–86400) and poll interval to 2000ms (`CRM_MCP_TASK_POLL_INTERVAL_MS`, range 500–10000).
- `tasks/get` `{taskId}` returns `{resultType: "complete", taskId, status, ...}`: `working`, `completed` (with `result` equal to the final tool result, including `isError: true` tool errors), `failed` (with JSON-RPC `error`), or `cancelled`. Long-running tasks include a `statusMessage` (for example `Running crm_bulk_update_tasks...`) and coarse `progress: {current, total, percent}` counters while running and when completed.
- `tasks/update` `{taskId, inputResponses}` acknowledges (`resultType: "complete"`); supported tasks never enter `input_required`, unknown input keys are ignored.
- `tasks/cancel` `{taskId}` acknowledges and cooperatively cancels pending tasks (working tasks finish as cancelled if cancellation is requested).
- Task methods require the client capability, otherwise they return `-32021` with `requiredCapabilities`; over modern Streamable HTTP `Mcp-Name` must equal `taskId` for `tasks/get|update|cancel`. Unknown, expired or other-actor tasks return `-32602` without leaking existence.
- Tasks are bound to the submitting actor and workspace. The cron worker (`web/cron.php`, `api/scripts/scheduler.php run`) re-checks that the actor is still active, that the workspace membership still exists (for non-root actors), and that the original API key/OAuth credential is still active and not revoked. Restricted credential scopes are stored encrypted with the task and preserved (never widened to root) during deferred execution, while current role permissions are re-evaluated. Expired tasks are pruned lazily.

## Toolsets (profiles)

The full MCP catalog is large and may vary by permissions and installed modules. To avoid loading it all into every agent session, `tools/list` returns a curated **`core`** profile by default. Domain profiles are available:

| Profile | Scope |
|---------|-------|
| `core` (default) | Profile, search, dashboard, notifications, activity, 8 mega-tools + AgentOS orchestration (`crm_agent_bundle`, `crm_agent_memory`, `crm_agent_experience`, `crm_project_lesson`, `crm_chat`), and the full spec-driven development workflow (specs, changes, targets, deltas, tasks, archive) |
| `tasks` | Tasks, subtasks, comments, tags, checklists, dependencies, relations, estimates, board, saved views, recurring rules, reminders, SLA, workflow rules, approvals, and spec-driven development workflow |
| `projects` | Projects, milestones, cycles, project modules, Gantt, summary/risks, templates, client cabinet |
| `kb` | Knowledge base: spaces, pages, versions, comments, tags, links, files, export/import, knowledge AI |
| `people` | Users, teams, departments, roles, clients, counterparties, companies, contacts, organizations, invitations |
| `time` | Worklogs, calendar events, business calendars, holidays, working hours |
| `admin` | Settings, cache, modules, core updates, ops, API clients, webhooks, logs, custom fields, intake, import/export, recycle bin, AI configuration and jobs |
| `modules` | Tools from all currently active extension modules |
| `module:<vendor.name>` | Tools from a specific active module (e.g. `module:crm.fixture-connector`) |
| `all` | The full permission-visible catalog including active module tools (opt-in) |

Request a profile by appending `?toolset=tasks` to the MCP endpoint URL or by passing `"params": {"toolset": "tasks"}` to `tools/list`; comma-separated values build a union (`?toolset=tasks,projects` or `?toolset=core,modules`). Call `tools/listToolsets` (or read `tropatt://server/toolsets`) for the machine-readable catalog with per-profile counts, including dynamic module profiles (`module:<name>`). Tools not assigned to any profile remain callable by name and are listed under `all`.

### Module-owned MCP tools (Module MCP Tools)

Active modules can register their own MCP tools for AI agents via the `mcp_tools` section in `manifest.json`:
- **`core` profile isolation**: Module tools are excluded from the default `core` profile to prevent context bloat and prompt interference.
- **Discovery and invocation**: Available when requesting `all`, `modules`, or targeted `module:<module-name>` profiles.
- **Strict schema**: Argument schemas are strictly validated with `additionalProperties: false`.
- **Workspace scoping**: Tools declaring `workspace_required: true` are guaranteed to run with an authorized `ModuleExecutionContext` for the active organization.
- **Sensitive data redaction**: Return values are automatically sanitized to strip credentials, API keys, passwords, and tokens via `redactSensitiveOutput`.
- **Fail-closed security**: Deactivating or removing a module immediately revokes discovery and execution of its MCP tools; the installation-wide kill switch `CRM_MCP_MODULES_ENABLED=0` hides all module tools and rejects calls.
- **Annotations**: module tools expose MCP `annotations` (`readOnlyHint`, `destructiveHint`, `idempotentHint`, `openWorldHint`) from manifest fields `annotations` (or shorthand `read_only`, `destructive`, `idempotent`, `open_world`). Defaults are conservative: non-read-only, destructive, non-idempotent, open-world; contradictory read-only/destructive manifests are rejected.
- **Idempotency & approvals**: mutating module tools support `Idempotency-Key` replay (read-only tools skip replay storage). A module can set `requires_approval: true`: the tool then advertises `dry_run` and `approval_public_id`, supports previews and uses the same single-use human approval flow as core destructive actions (including `crm_action_approval`).

## Client configuration and token budget

The catalog size affects every request: agent clients that register MCP tools into the session send the tool schemas with each request. Measured on the live endpoint:

| Toolset | Tools | Schema size |
|---------|------:|------------:|
| `core` (default) | 63 | ~8.0K tokens |
| `tasks` | 110 | ~11.0K tokens |
| `projects` | 67 | ~6.1K tokens |
| `kb` | 85 | ~6.8K tokens |
| `people` | 83 | ~7.2K tokens |
| `time` | 53 | ~4.1K tokens |
| `admin` | 195 | ~16.0K tokens |
| `all` | 747 core tools + module tools (permission-filtered) | ~63K tokens |

The full catalog is ~8× more expensive than the default `core` profile, so prefer a narrow toolset whenever the session is domain-focused.

Client loading modes and what they mean for cost:

- **Global mode** (tools registered once at startup): schemas are sent with every request. With the `core` default this is ~8.3K tokens per request instead of ~52K — tolerable even without lazy loading. Append `?toolset=<domain>` to the server URL to cut it further.
- **Preset + lazy mode** (tools loaded on demand via `mcp_load`/`mcp_call`): schemas arrive as a normal tool result, which is append-only and never invalidates the request-cache prefix; the tool list itself stays constant (a few control tools). With server-side toolsets the `mcp_load` result is compact too. Recommended when the CRM is used rarely but deliberately.
- **Preset + dynamic mode** (tools registered when the server loads): the tool-definition block changes on every load, breaking the cache prefix and forcing a full re-evaluation of the prompt. Server-side toolsets shrink both the registered set and the loaded schemas, but lazy mode remains strictly better for short sessions.

Server-side toolset filtering helps in all three modes; the cheapest setup is a narrow `?toolset=` in the endpoint URL, optionally combined with lazy loading.

## Documentation discovery

A fresh agent session does not know where the API/MCP reference lives and would otherwise re-read the source tree to reconstruct the contract. The server advertises the documentation in two places:

- **`initialize.instructions`** — every MCP `initialize` response carries an `instructions` string with the documentation URLs and the recommended workflow. Spec-compliant clients (Claude Code and others) surface it to the model automatically, so it costs nothing extra to obtain.
- **`tropatt://server/docs`** resource — a machine-readable catalogue of the same links (REST API, MCP, Modules SDK; HTML + raw) returned by `resources/read`.

The public REST endpoint `GET /api/v1/version` also returns a `documentation` object with the same links, so a client can discover the docs before it holds a token. On forks or private deployments the base URL can be overridden with the `TROPATT_DOCS_URL` environment variable.

---

## Common MCP formats

### Tool list

```json
{
    "jsonrpc": "2.0",
    "id": 1,
    "result": {
        "tools": [
            {
                "name": "crm_get_current_user",
                "description": "Get the authenticated CRM user profile and permission codes visible to MCP.",
                "inputSchema": {
                    "type": "object",
                    "properties": {}
                }
            }
        ]
    }
}
```

### Tool call

```json
{
    "jsonrpc": "2.0",
    "id": 1,
    "method": "tools/call",
    "params": {
        "name": "crm_create_task",
        "arguments": {
            "title": "New task",
            "priority": "high"
        }
    }
}
```

### Tool call response

```json
{
    "jsonrpc": "2.0",
    "id": 1,
    "result": {
        "content": [
            {
                "type": "text",
                "text": "{\"public_id\":\"abc123\",\"title\":\"New task\",\"status\":\"new\"}"
            }
        ]
    }
}
```

### Error

```json
{
    "jsonrpc": "2.0",
    "id": 1,
    "error": {
        "code": -32600,
        "message": "Invalid Request"
    }
}
```

### Common error codes

| Code | Reason |
|------|---------|
| `-32700` | Parse error (invalid JSON) |
| `-32600` | Invalid Request (missing method) |
| `-32601` | Method not found |
| `-32602` | Invalid params |
| `-32603` | Internal error |
| `-32002` | Resource not found |
| `-32003` | Origin validation failed (CORS) |

### Tool-level errors

Invalid input and unknown mega-tool `action` values are returned **inside the call result** (`result.content[0].text` with `isError: true`), not as a JSON-RPC error. For an unknown `action` the message lists the supported ones:

```json
{"error": "Unknown action 'invalid_action_name_xyz' for crm_task. Available actions: list, get, get_by_key, create, ..."}
```

`-32603 Internal error` on `tools/call` means an internal failure — it is not how invalid input is reported.

---

## MCP tools registry

### Profile & Auth

| Tool | Purpose | Permission | Side effects |
|------|-----------|------------|--------------|
| `crm_get_current_user` | Current user + permissions | auth | none |
| `crm_get_profile` | Current user's profile | auth | none |
| `crm_update_profile` | Update profile | auth | data change |
| `crm_get_profile_preferences` | Get profile preferences | auth | none |
| `crm_update_profile_preferences` | Update profile preferences | auth | data change |
| `crm_change_profile_password` | Change password + revoke sessions | auth | revoke sessions |
| `crm_list_security_sessions` | List security sessions | auth | none |
| `crm_revoke_security_session` | Revoke security session | auth | revoke |
| `crm_revoke_other_security_sessions` | Revoke other security sessions | auth | revoke |
| `crm_revoke_device_sessions` | Revoke sessions by fingerprint | auth | revoke |
| `crm_get_menu` | Navigation after filtering | auth | none |
| `crm_get_menu_preferences` | Get menu preferences | auth | none |
| `crm_save_menu_preferences` | Save menu preferences | auth | data change |
| `crm_get_2fa_status` | 2FA status | auth | none |
| `crm_enable_2fa` | Enable 2FA | auth | data change |
| `crm_disable_2fa` | Disable 2FA | auth | data change |
| `crm_request_password_reset` | Request password reset | auth | email |
| `crm_confirm_password_reset` | Confirm password reset | auth | password change |
| `crm_accept_invitation` | Accept invitation | auth | user creation |
| `crm_start_impersonation` | Start impersonation | user.manage | session change |
| `crm_get_impersonation_status` | Impersonation status | auth | none |
| `crm_stop_impersonation` | Stop impersonation | auth | session change |

### Search & Navigation

| Tool | Purpose | Permission | Side effects |
|------|-----------|------------|--------------|
| `crm_search` | Global search | knowledge.view/project.manage/task.manage | none |
| `crm_list_api_endpoints` | REST endpoints inventory | auth | none |

### AgentOS 2026 Core Orchestration

| Tool | Purpose | Permission | Side effects |
|------|-----------|------------|--------------|
| `crm_agent_bundle` | Sequential setup with partial receipts; stop on first failure and reconcile receipts before retry | task.manage | sequential entity creation; no locking |
| `crm_agent_memory` | Workspace/owner-isolated persistent key-value store, semantic search & entity graph export | auth | memory data change |
| `crm_agent_experience` | Structured transferable experience episodes with applicability feedback, workspace/owner isolated | auth | episode write/update/delete |
| `crm_project_lesson` | Moderated team project lessons: proposals, approved feed and moderator decisions scoped by project access | project.manage / project.view | lesson proposal/review/delete |
| `crm_chat` | Unified agent messaging hub (direct, project, team, group) with structured JSON payloads | chat.use / task.manage / project.manage | message creation & status change |

### Tasks

| Tool | Purpose | Permission | Side effects |
|------|-----------|------------|--------------|
| `crm_list_tasks` | List tasks | task.manage | none |
| `crm_get_task` | Get task | task.manage | none |
| `crm_create_task` | Create task | task.manage | create |
| `crm_update_task` | Update task | task.manage | update |
| `crm_delete_task` | Delete task (soft) | task.manage | delete |
| `crm_move_task` | Move task | task.manage | update |
| `crm_get_task_board` | Kanban board | task.manage | none |
| `crm_get_task_by_key` | Get task by key (TASK-123) | task.manage | none |
| `crm_get_tasks_by_ids` | Batch-fetch up to 25 tasks by `public_id` with per-item RBAC and organization checks | any: task.manage, task.view | none |
| `crm_bulk_update_tasks` | Bulk update | task.manage | update |
| `crm_list_task_activity` | Task change history | task.manage | none |
| `crm_list_task_comments` | List task comments | task.manage | none |
| `crm_add_task_comment` | Add task comment | task.manage | create |
| `crm_update_comment` | Update comment (requires `row_version` / `If-Match`) | task.manage | update |
| `crm_delete_comment` | Delete comment | task.manage | delete |
| `crm_get_comment_draft` | Task comment draft | task.manage | none |
| `crm_save_comment_draft` | Save comment draft | task.manage | data change |
| `crm_delete_comment_draft` | Delete comment draft | task.manage | delete |
| `crm_list_subtasks` | List subtasks | task.manage | none |
| `crm_create_subtask` | Create subtask | task.manage | create |
| `crm_update_subtask` | Update subtask | task.manage | update |
| `crm_delete_subtask` | Delete subtask | task.manage | delete |
| `crm_list_task_relations` | List task relations | task.manage | none |
| `crm_create_task_relation` | Create task relation | task.manage | create |
| `crm_delete_task_relation` | Delete task relation | task.manage | delete |
| `crm_list_task_checklists` | List task checklists | task.manage | none |
| `crm_create_task_checklist` | Create task checklist | task.manage | create |
| `crm_update_checklist` | Update checklist | task.manage | update |
| `crm_list_checklist_items` | List checklist items | task.manage | none |
| `crm_create_checklist_item` | Create checklist item | task.manage | create |
| `crm_update_checklist_item` | Update checklist item | task.manage | update |
| `crm_delete_checklist` | Delete checklist | task.manage | delete |
| `crm_delete_checklist_item` | Delete checklist item | task.manage | delete |
| `crm_list_task_tags` | List task tags | task.manage | none |
| `crm_attach_task_tag` | Attach task tag | task.manage | create |
| `crm_detach_task_tag` | Detach task tag | task.manage | delete |
| `crm_list_dependencies` | List dependencies | task.manage | none |
| `crm_create_dependency` | Create dependency | task.manage | create |
| `crm_delete_dependency` | Delete dependency | task.manage | delete |

### Projects

| Tool | Purpose | Permission | Side effects |
|------|-----------|------------|--------------|
| `crm_list_projects` | List projects | project.manage | none |
| `crm_get_project` | Get project | project.manage | none |
| `crm_get_project_summary` | Project summary | project.manage | none |
| `crm_get_project_timeline` | Get project timeline | project.manage | none |
| `crm_get_project_milestones_summary` | Project milestones | project.manage | none |
| `crm_get_project_risks` | Project risks | project.manage | none |
| `crm_get_project_workload` | Project workload | project.manage | none |
| `crm_create_project` | Create project | project.manage | create |
| `crm_update_project` | Update project | project.manage | update |
| `crm_delete_project` | Delete project | project.manage | delete |
| `crm_list_project_modules` | List project modules | project.manage | none |
| `crm_get_project_module` | Get project module | project.manage | none |
| `crm_create_project_module` | Create project module | project.manage | create |
| `crm_update_project_module` | Update project module | project.manage | update |
| `crm_archive_project_module` | Archive project module | project.manage | update |
| `crm_delete_project_module` | Delete project module | project.manage | delete |
| `crm_list_project_module_tasks` | List project module tasks | project.manage | none |
| `crm_list_project_module_members` | List project module members | project.manage | none |
| `crm_list_project_module_links` | List project module links | project.manage | none |
| `crm_add_tasks_to_project_module` | Add tasks to project module | project.manage | create |
| `crm_add_members_to_project_module` | Add members to project module | project.manage | create |
| `crm_remove_project_module_task` | Remove project module task | project.manage | delete |
| `crm_remove_project_module_member` | Remove project module member | project.manage | delete |
| `crm_add_project_module_link` | Add project module link | project.manage | create |
| `crm_update_project_module_link` | Update project module link | project.manage | update |
| `crm_delete_project_module_link` | Delete project module link | project.manage | delete |

### Work Cycles / Sprints

| Tool | Purpose | Permission | Side effects |
|------|-----------|------------|--------------|
| `crm_list_cycles` | List cycles | task.manage | none |
| `crm_get_cycle` | Get cycle | task.manage | none |
| `crm_get_cycle_summary` | Sprint summary | task.manage | none |
| `crm_create_cycle` | Create cycle | task.manage | create |
| `crm_update_cycle` | Update cycle | task.manage | update |
| `crm_delete_cycle` | Delete cycle | task.manage | delete |
| `crm_start_cycle` | Start cycle | task.manage | status change |
| `crm_complete_cycle` | Complete cycle | task.manage | status change |
| `crm_reopen_cycle` | Reopen cycle | task.manage | status change |
| `crm_archive_cycle` | Archive cycle | task.manage | status change |
| `crm_list_cycle_tasks` | List cycle tasks | task.manage | none |
| `crm_add_tasks_to_cycle` | Add tasks to cycle | task.manage | create |
| `crm_remove_cycle_task` | Remove cycle task | task.manage | delete |
| `crm_transfer_unfinished_cycle_tasks` | Transfer unfinished cycle tasks | task.manage | update |

### Organizations, Companies, Clients, Contacts, Counterparties

| Tool | Purpose | Permission | Side effects |
|------|-----------|------------|--------------|
| `crm_list_organizations` | List organizations | organization.manage | none |
| `crm_get_organization` | Get organization | organization.manage | none |
| `crm_create_organization` | Create organization | organization.manage | create |
| `crm_update_organization` | Update organization (requires `row_version` / `If-Match`) | organization.manage | update |
| `crm_delete_organization` | Delete organization | organization.manage | delete |
| `crm_list_organization_members` | List organization members | organization.manage | none |
| `crm_add_organization_member` | Add organization member | organization.manage | create |
| `crm_remove_organization_member` | Remove organization member | organization.manage | delete |
| `crm_list_companies` | List companies | company.manage | none |
| `crm_get_company` | Get company | company.manage | none |
| `crm_create_company` | Create company | company.manage | create |
| `crm_update_company` | Update company | company.manage | update |
| `crm_delete_company` | Delete company | company.manage | delete |
| `crm_list_clients` | List clients | client.manage | none |
| `crm_get_client` | Get client | client.manage | none |
| `crm_create_client` | Create client | client.manage | create |
| `crm_update_client` | Update client | client.manage | update |
| `crm_delete_client` | Delete client | client.manage | delete |
| `crm_list_contacts` | List contacts | contact.manage | none |
| `crm_get_contact` | Get contact | contact.manage | none |
| `crm_create_contact` | Create contact | contact.manage | create |
| `crm_update_contact` | Update contact | contact.manage | update |
| `crm_delete_contact` | Delete contact | contact.manage | delete |
| `crm_list_counterparties` | List counterparties | counterparty.manage | none |
| `crm_get_counterparty` | Get counterparty | counterparty.manage | none |
| `crm_create_counterparty` | Create counterparty | counterparty.manage | create |
| `crm_update_counterparty` | Update counterparty | counterparty.manage | update |
| `crm_delete_counterparty` | Delete counterparty | counterparty.manage | delete |

### Users, Teams, Departments

| Tool | Purpose | Permission | Side effects |
|------|-----------|------------|--------------|
| `crm_list_users` | List users | user.view | none |
| `crm_get_user` | Get user | user.view | none |
| `crm_create_user` | Create user | user.manage | create |
| `crm_update_user` | Update user (requires `row_version` / `If-Match`) | user.manage | update |
| `crm_delete_user` | Delete user | user.manage | delete |
| `crm_get_user_token_info` | Token info | user.manage | none |
| `crm_rotate_user_token` | Rotate user token | user.manage | update |
| `crm_revoke_user_token` | Revoke user token | user.manage | update |
| `crm_get_user_activity` | Get user activity | user.manage | none |
| `crm_list_teams` | List teams | auth | none |
| `crm_get_team` | Get team | auth | none |
| `crm_create_team` | Create team | team.manage | create |
| `crm_update_team` | Update team (requires `row_version` / `If-Match`) | team.manage | update |
| `crm_delete_team` | Delete team | team.manage | delete |
| `crm_list_departments` | List departments | department.manage | none |
| `crm_get_department` | Get department | department.manage | none |
| `crm_create_department` | Create department | department.manage | create |
| `crm_update_department` | Update department (requires `row_version` / `If-Match`) | department.manage | update |
| `crm_delete_department` | Delete department | department.manage | delete |

### Roles & Permissions

| Tool | Purpose | Permission | Side effects |
|------|-----------|------------|--------------|
| `crm_list_roles` | List roles | role.manage/role.view | none |
| `crm_list_permissions` | List permissions | role.manage/role.view | none |
| `crm_get_role_permissions` | Get role permissions | role.manage/role.view | none |
| `crm_create_role` | Create role | role.manage | create |
| `crm_update_role` | Update role | role.manage | update |
| `crm_delete_role` | Delete role | role.manage | delete |
| `crm_set_role_permissions` | Set role permissions | role.manage | update |
| `crm_get_admin_role_matrix` | Get admin role matrix | settings.manage | none |
| `crm_update_admin_role_matrix` | Update admin role matrix | settings.manage | update |

### Approvals

| Tool | Purpose | Permission | Side effects |
|------|-----------|------------|--------------|
| `crm_list_approvals` | List approvals | approval.manage | none |
| `crm_get_approval` | Get approval | approval.manage | none |
| `crm_create_approval` | Create approval | approval.manage | create |
| `crm_action_approval` | Request or inspect human approval for a destructive MCP action (self-owned, bound to actor/tool/arguments hash/TTL) | auth | approval request / none |
| `crm_approve_request` | Approve request | approval.manage | status change |
| `crm_reject_request` | Reject request | approval.manage | status change |

### Calendar, Milestones, Reminders

| Tool | Purpose | Permission | Side effects |
|------|-----------|------------|--------------|
| `crm_list_calendar_events` | List calendar events | task.manage | none |
| `crm_get_calendar_agenda` | Daily/weekly agenda | task.manage | none |
| `crm_create_calendar_event` | Create calendar event | task.manage | create |
| `crm_get_calendar_event` | Get calendar event | task.manage | none |
| `crm_update_calendar_event` | Update calendar event (requires `row_version` / `If-Match`) | task.manage | update |
| `crm_delete_calendar_event` | Delete calendar event | task.manage | delete |
| `crm_get_calendar_my_month` | Month view | task.manage | none |
| `crm_list_milestones` | List milestones | task.manage | none |
| `crm_get_milestone` | Get milestone | task.manage | none |
| `crm_create_milestone` | Create milestone | task.manage | create |
| `crm_update_milestone` | Update milestone (requires `row_version` / `If-Match`) | task.manage | update |
| `crm_delete_milestone` | Delete milestone | project.manage | delete |
| `crm_list_reminders` | List reminders | task.manage | none |
| `crm_get_reminder` | Get reminder | task.manage | none |
| `crm_create_reminder` | Create reminder | task.manage | create |
| `crm_update_reminder` | Update reminder | task.manage | update |
| `crm_delete_reminder` | Delete reminder | task.manage | delete |

### Worklogs

| Tool | Purpose | Permission | Side effects |
|------|-----------|------------|--------------|
| `crm_list_worklogs` | List worklogs | task.manage | none |
| `crm_get_worklog` | Get worklog | task.manage | none |
| `crm_create_worklog` | Create worklog | task.manage | create |
| `crm_update_worklog` | Update worklog (requires `row_version` / `If-Match`) | task.manage | update |
| `crm_delete_worklog` | Delete worklog | task.manage | delete |
| `crm_get_worklog_summary` | Daily summary | task.manage | none |
| `crm_get_worklog_earnings` | Income/expenses | task.manage | none |
| `crm_get_worklog_matrix` | Matrix (users x days) | task.manage | none |
| `crm_get_worklog_detail` | Get worklog detail | task.manage | none |
| `crm_get_worklog_task_summary` | Task summary | task.manage | none |

> `crm_get_worklog_earnings` returns per-row amounts computed from rate snapshots with a client/project/work-type breakdown and `client_public_id`, `activity_code`, `only_ambiguous` filters. Financial fields (rates and amounts) are emitted through the single `FinancialFieldPolicy` and are hidden together, per disclosure class (see the Finance section of the API reference).

### Estimates

| Tool | Purpose | Permission | Side effects |
|------|-----------|------------|--------------|
| `crm_list_estimate_sets` | List estimate sets | task.manage | none |
| `crm_get_estimate_set` | Get estimate set | task.manage | none |
| `crm_create_estimate_set` | Create estimate set | task.manage | create |
| `crm_update_estimate_set` | Update estimate set | task.manage | update |
| `crm_archive_estimate_set` | Archive estimate set | task.manage | update |
| `crm_delete_estimate_set` | Delete estimate set | task.manage | delete |
| `crm_list_estimate_options` | List estimate options | task.manage | none |
| `crm_create_estimate_option` | Create estimate option | task.manage | create |
| `crm_update_estimate_option` | Update estimate option | task.manage | update |
| `crm_archive_estimate_option` | Archive estimate option | task.manage | update |
| `crm_delete_estimate_option` | Delete estimate option | task.manage | delete |
| `crm_list_task_estimates` | List task estimates | task.manage | none |
| `crm_assign_task_estimate` | Assign task estimate | task.manage | create |
| `crm_remove_task_estimate` | Remove task estimate | task.manage | delete |
| `crm_get_project_estimate_summary` | Get project estimate summary | task.manage | none |
| `crm_get_cycle_estimate_summary` | Get cycle estimate summary | task.manage | none |
| `crm_get_module_estimate_summary` | Get module estimate summary | task.manage | none |

### Custom Fields

| Tool | Purpose | Permission | Side effects |
|------|-----------|------------|--------------|
| `crm_list_custom_fields` | List custom fields | task.manage | none |
| `crm_get_custom_field` | Get custom field | task.manage | none |
| `crm_create_custom_field` | Create custom field | task.manage | create |
| `crm_update_custom_field` | Update custom field (requires `row_version` / `If-Match`) | task.manage | update |
| `crm_get_custom_field_values` | Get custom field values | task.manage | none |
| `crm_set_custom_field_values` | Set custom field values | task.manage | update |

### Templates

| Tool | Purpose | Permission | Side effects |
|------|-----------|------------|--------------|
| `crm_list_templates` | List templates | task.manage | none |
| `crm_get_template` | Get template | task.manage | none |
| `crm_create_template` | Create template | task.manage | create |
| `crm_update_template` | Update template | task.manage | update |
| `crm_apply_template` | Apply template | task.manage | entity creation |
| `crm_delete_template` | Delete template | task.manage | delete |

### Files

| Tool | Purpose | Permission | Side effects |
|------|-----------|------------|--------------|
| `crm_list_files` | List files | task.manage | none |
| `crm_get_file` | Get file | task.manage | none |
| `crm_upload_file_base64` | Upload file (base64) | task.manage | create |
| `crm_get_file_download_info` | Download URL | task.manage | none |
| `crm_delete_file` | Delete file | task.manage | delete |

### Statuses & Tags

| Tool | Purpose | Permission | Side effects |
|------|-----------|------------|--------------|
| `crm_list_statuses` | List statuses | task.manage | none |
| `crm_get_status` | Get status | task.manage | none |
| `crm_create_status` | Create status | task.manage | create |
| `crm_update_status` | Update status | task.manage | update |
| `crm_delete_status` | Delete status | task.manage | delete |
| `crm_list_tags` | List tags | task.manage | none |
| `crm_get_tag` | Get tag | task.manage | none |
| `crm_create_tag` | Create tag | task.manage | create |
| `crm_update_tag` | Update tag | task.manage | update |
| `crm_delete_tag` | Delete tag | task.manage | delete |
| `crm_list_priorities` | List priorities | task.manage | none |
| `crm_create_priority` | Create priority | task.manage | create |
| `crm_update_priority` | Update priority | task.manage | update |
| `crm_delete_priority` | Delete priority | task.manage | delete |

### SLA

| Tool | Purpose | Permission | Side effects |
|------|-----------|------------|--------------|
| `crm_list_sla_policies` | List SLA policies | task.manage | none |
| `crm_get_sla_policy` | Get SLA policy | task.manage | none |
| `crm_create_sla_policy` | Create SLA policy | task.manage | create |
| `crm_update_sla_policy` | Update SLA policy | task.manage | update |
| `crm_delete_sla_policy` | Delete SLA policy | settings.manage | delete |
| `crm_get_sla_report` | Get SLA report | task.manage | none |
| `crm_assign_sla_to_task` | Assign SLA to task | task.manage | update |

### Recurring Rules

| Tool | Purpose | Permission | Side effects |
|------|-----------|------------|--------------|
| `crm_list_recurring_rules` | List recurring rules | task.manage | none |
| `crm_get_recurring_rule` | Get recurring rule | task.manage | none |
| `crm_create_recurring_rule` | Create recurring rule | task.manage | create |
| `crm_update_recurring_rule` | Update recurring rule (requires `row_version` / `If-Match`) | task.manage | update |
| `crm_pause_recurring_rule` | Pause recurring rule (requires `row_version` / `If-Match`) | task.manage | update |
| `crm_resume_recurring_rule` | Resume recurring rule (requires `row_version` / `If-Match`) | task.manage | update |
| `crm_delete_recurring_rule` | Delete recurring rule | task.manage | delete |

### Saved Views & Sticky Notes

| Tool | Purpose | Permission | Side effects |
|------|-----------|------------|--------------|
| `crm_list_saved_views` | List saved views | task.manage | none |
| `crm_get_saved_view` | Get saved view | task.manage | none |
| `crm_create_saved_view` | Create saved view | task.manage | create |
| `crm_update_saved_view` | Update saved view (requires `row_version` / `If-Match`) | task.manage | update |
| `crm_archive_saved_view` | Archive saved view | task.manage | update |
| `crm_duplicate_saved_view` | Duplicate saved view | task.manage | create |
| `crm_pin_saved_view` | Pin saved view | task.manage | update |
| `crm_touch_saved_view` | Mark as used | task.manage | update |
| `crm_get_saved_view_task_filters` | View filters | task.manage | none |
| `crm_delete_saved_view` | Delete saved view | task.manage | delete |
| `crm_list_sticky_notes` | List sticky notes | task.manage | none |
| `crm_get_sticky_note` | Get sticky note | task.manage | none |
| `crm_create_sticky_note` | Create sticky note | task.manage | create |
| `crm_update_sticky_note` | Update sticky note | task.manage | update |
| `crm_archive_sticky_note` | Archive sticky note | task.manage | update |
| `crm_unarchive_sticky_note` | Unarchive sticky note | task.manage | update |
| `crm_delete_sticky_note` | Delete sticky note | task.manage | delete |
| `crm_convert_sticky_to_task` | Sticky note to task | task.manage | create |
| `crm_convert_sticky_to_page` | Sticky note to knowledge page | task.manage | create |
| `crm_reorder_sticky_notes` | Reorder sticky notes | task.manage | update |

### Knowledge Base

| Tool | Purpose | Permission | Side effects |
|------|-----------|------------|--------------|
| `crm_get_knowledge_overview` | Knowledge base overview | knowledge.view | none |
| `crm_list_knowledge_pages` | List knowledge pages | knowledge.view | none |
| `crm_get_knowledge_page` | Get knowledge page | knowledge.view | none |
| `crm_list_knowledge_spaces` | List knowledge spaces | knowledge.view | none |
| `crm_list_knowledge_spaces_tree` | Spaces tree | knowledge.view | none |
| `crm_get_knowledge_space` | Get knowledge space | knowledge.view | none |
| `crm_get_knowledge_tree` | Pages tree | knowledge.view | none |
| `crm_search_knowledge` | Search knowledge | knowledge.view | none |
| `crm_list_knowledge_recent` | Recent pages | knowledge.view | none |
| `crm_list_knowledge_popular` | Popular pages | knowledge.view | none |
| `crm_list_knowledge_review_queue` | Review queue | knowledge.view | none |
| `crm_list_knowledge_outdated` | Outdated pages | knowledge.view | none |
| `crm_list_knowledge_favorites` | List knowledge favorites | knowledge.view | none |
| `crm_get_knowledge_entity_pages` | Entity pages | knowledge.view | none |
| `crm_get_knowledge_suggest` | Suggestions | knowledge.view | none |
| `crm_get_knowledge_analytics` | Get knowledge analytics | knowledge.view | none |
| `crm_list_knowledge_page_versions` | List knowledge page versions | knowledge.view | none |
| `crm_get_knowledge_page_version` | Get knowledge page version | knowledge.view | none |
| `crm_diff_knowledge_page_version` | Diff knowledge page version | knowledge.view | none |
| `crm_create_knowledge_space` | Create knowledge space | knowledge.manage | create |
| `crm_update_knowledge_space` | Update knowledge space | knowledge.manage | update |
| `crm_archive_knowledge_space` | Archive knowledge space | knowledge.manage | update |
| `crm_restore_knowledge_space` | Restore knowledge space | knowledge.manage | update |
| `crm_create_knowledge_page` | Create knowledge page | knowledge.create | create |
| `crm_update_knowledge_page` | Update knowledge page | knowledge.edit | update |
| `crm_publish_knowledge_page` | Publish knowledge page | knowledge.publish | status change |
| `crm_archive_knowledge_page` | Archive knowledge page | knowledge.publish | status change |
| `crm_restore_knowledge_page` | Restore knowledge page | knowledge.publish | status change |
| `crm_request_knowledge_review` | Request knowledge review | knowledge.review | update |
| `crm_approve_knowledge_review` | Approve knowledge review | knowledge.review | status change |
| `crm_reject_knowledge_review` | Reject knowledge review | knowledge.review | status change |
| `crm_duplicate_knowledge_page` | Duplicate knowledge page | knowledge.create | create |
| `crm_move_knowledge_page` | Move knowledge page | knowledge.manage | update |
| `crm_lock_knowledge_page` | Lock knowledge page | knowledge.manage | update |
| `crm_unlock_knowledge_page` | Unlock knowledge page | knowledge.manage | update |
| `crm_lock_knowledge_page_version` | Lock knowledge page version | knowledge.manage | update |
| `crm_unlock_knowledge_page_version` | Unlock knowledge page version | knowledge.manage | update |
| `crm_delete_knowledge_page` | Delete knowledge page | knowledge.manage | delete |
| `crm_restore_knowledge_page_version` | Restore knowledge page version | knowledge.publish | update |
| `crm_list_knowledge_templates` | List knowledge templates | knowledge.view | none |
| `crm_create_knowledge_template` | Create knowledge template | knowledge.create | create |
| `crm_export_knowledge_all` | Export knowledge all | knowledge.view | none |
| `crm_export_knowledge_page` | Export knowledge page | knowledge.view | none |
| `crm_export_knowledge_space` | Export knowledge space | knowledge.view | none |
| `crm_import_knowledge_pages` | Import knowledge pages | knowledge.create | create |
| `crm_list_knowledge_comments` | List knowledge comments | knowledge.view | none |
| `crm_add_knowledge_comment` | Add knowledge comment | knowledge.comment | create |
| `crm_delete_knowledge_comment` | Delete knowledge comment | knowledge.comment | delete |
| `crm_resolve_knowledge_comment` | Resolve knowledge comment | knowledge.comment | update |
| `crm_reopen_knowledge_comment` | Reopen knowledge comment | knowledge.comment | update |
| `crm_list_knowledge_page_links` | List knowledge page links | knowledge.view | none |
| `crm_delete_knowledge_page_link` | Delete knowledge page link | knowledge.edit | delete |
| `crm_list_knowledge_page_tags` | List knowledge page tags | knowledge.view | none |
| `crm_attach_knowledge_page_tag` | Attach knowledge page tag | knowledge.edit | create |
| `crm_detach_knowledge_page_tag` | Detach knowledge page tag | knowledge.edit | delete |
| `crm_link_knowledge_page_entity` | Link knowledge page entity | knowledge.edit | create |
| `crm_list_knowledge_files` | List knowledge files | knowledge.view | none |
| `crm_upload_knowledge_file_base64` | Upload knowledge file (base64) | knowledge.edit | create |
| `crm_delete_knowledge_file` | Delete knowledge file | knowledge.delete | delete |
| `crm_get_knowledge_page_draft` | Get knowledge page draft | knowledge.edit | none |
| `crm_save_knowledge_page_draft` | Save knowledge page draft | knowledge.edit | create/update |
| `crm_delete_knowledge_draft` | Delete knowledge draft | knowledge.edit | delete |
| `crm_favorite_knowledge_page` | Add to favorites | knowledge.view | create |
| `crm_unfavorite_knowledge_page` | Remove from favorites | knowledge.view | delete |
| `crm_subscribe_knowledge_page` | Subscribe knowledge page | knowledge.view | create |
| `crm_unsubscribe_knowledge_page` | Unsubscribe knowledge page | knowledge.view | delete |
| `crm_get_knowledge_space_permissions` | Get knowledge space permissions | knowledge.manage | none |
| `crm_add_knowledge_space_permission` | Add knowledge space permission | knowledge.manage | create |
| `crm_remove_knowledge_space_permission` | Remove knowledge space permission | knowledge.manage | delete |
| `crm_get_knowledge_page_permissions` | Get knowledge page permissions | knowledge.manage | none |
| `crm_add_knowledge_page_permission` | Add knowledge page permission | knowledge.manage | create |
| `crm_remove_knowledge_page_permission` | Remove knowledge page permission | knowledge.manage | delete |
| `crm_get_admin_knowledge_settings` | Get admin knowledge settings | settings.manage | none |
| `crm_update_admin_knowledge_settings` | Update admin knowledge settings | settings.manage | update |
| `crm_reindex_knowledge` | Reindex knowledge | settings.manage | operation |
| `crm_rebuild_knowledge_permissions` | Rebuild knowledge permissions | settings.manage | operation |
| `crm_cleanup_knowledge_drafts` | Cleanup knowledge drafts | settings.manage | delete |

### Knowledge AI

| Tool | Purpose | Permission | Side effects |
|------|-----------|------------|--------------|
| `crm_create_knowledge_ai_summary` | AI page summary | knowledge.view | AI call |
| `crm_create_knowledge_ai_explanation` | AI page explanation | knowledge.view | AI call |
| `crm_find_knowledge_ai_similar` | Find similar pages | knowledge.view | AI call |
| `crm_create_knowledge_ai_checklist` | AI checklist | knowledge.view | AI call |
| `crm_create_knowledge_ai_faq_from_comments` | AI FAQ from comments | knowledge.view | AI call |
| `crm_create_knowledge_ai_suggest_for_task` | Suggestions for a task | knowledge.view | AI call |
| `crm_find_knowledge_ai_duplicates` | Find duplicates | knowledge.manage | AI call |
| `crm_find_knowledge_ai_orphans` | Find orphans | knowledge.manage | AI call |
| `crm_suggest_knowledge_ai_structure` | Suggest structure | knowledge.manage | AI call |

### Ideas

| Tool | Purpose | Permission | Side effects |
|------|-----------|------------|--------------|
| `crm_list_ideas` | List ideas | idea.manage | none |
| `crm_get_idea` | Get idea | idea.manage | none |
| `crm_create_idea` | Create idea | idea.manage | create |
| `crm_update_idea` | Update idea (requires `row_version` / `If-Match`) | idea.manage | update |
| `crm_delete_idea` | Delete idea | idea.manage | delete |
| `crm_vote_idea` | Vote idea | idea.manage | create/delete |
| `crm_update_idea_status` | Update idea status (requires `row_version` / `If-Match`) | idea.manage | update |
| `crm_list_idea_comments` | List idea comments | idea.manage | none |
| `crm_add_idea_comment` | Add idea comment | idea.manage | create |

### Chats

| Tool | Purpose | Permission | Side effects |
|------|-----------|------------|--------------|
| `crm_list_chats` | List chats | project.manage/task.manage | none |
| `crm_get_chat` | Get chat | auth | none |
| `crm_create_chat` | Create chat | auth | create |
| `crm_get_chat_participants` | Get chat participants | auth | none |
| `crm_list_chat_messages` | List chat messages | project.manage/task.manage | none |
| `crm_send_chat_message` | Send chat message | project.manage/task.manage | create |
| `crm_edit_chat_message` | Edit chat message (requires `row_version` / `If-Match`) | auth | update |
| `crm_delete_chat_message` | Delete chat message (requires `row_version` / `If-Match`) | auth | delete |
| `crm_upload_chat_attachment` | Upload chat attachment | auth | create |
| `crm_download_chat_attachment` | Download chat attachment | auth | none |
| `crm_list_chat_attachments` | List chat attachments | auth | none |
| `crm_get_chat_settings` | Get chat settings | auth | none |
| `crm_update_chat_settings` | Update chat settings | auth | update |
| `crm_mark_chat_read` | Mark chat read | auth | update |
| `crm_get_chat_unread_count` | Get chat unread count | auth | none |
| `crm_archive_chat` | Archive chat | auth | update |
| `crm_restore_chat` | Restore chat | auth | update |

### Notifications

| Tool | Purpose | Permission | Side effects |
|------|-----------|------------|--------------|
| `crm_list_notifications` | List notifications | auth | none |
| `crm_get_notification_counters` | Get notification counters | auth | none |
| `crm_create_notification` | Create notification | settings.manage | create |
| `crm_mark_notification_read` | Mark notification read | auth | update |
| `crm_mark_notification_unread` | Mark notification unread | auth | update |
| `crm_mark_all_notifications_read` | Mark all notifications read | auth | update |

### Push Subscriptions

| Tool | Purpose | Permission | Side effects |
|------|-----------|------------|--------------|
| `crm_list_push_subscriptions` | List push subscriptions | auth | none |
| `crm_create_push_subscription` | Create push subscription | auth | create |
| `crm_delete_push_subscription` | Delete push subscription | auth | delete |
| `crm_send_push_test` | Send push test | auth | send |

### Favorites, Subscriptions, Reactions, Mentions

| Tool | Purpose | Permission | Side effects |
|------|-----------|------------|--------------|
| `crm_list_favorites` | List favorites | auth | none |
| `crm_create_favorite` | Create favorite | auth | create |
| `crm_delete_favorite` | Delete favorite | auth | delete |
| `crm_list_subscriptions` | List subscriptions | auth | none |
| `crm_create_subscription` | Create subscription | auth | create |
| `crm_delete_subscription` | Delete subscription | auth | delete |
| `crm_list_reactions` | List reactions | auth | none |
| `crm_add_reaction` | Add reaction | auth | create |
| `crm_remove_reaction` | Remove reaction | auth | delete |
| `crm_list_mentions` | List mentions | auth | none |
| `crm_add_mention` | Add mention | project.manage/task.manage | create |
| `crm_delete_mention` | Delete mention | project.manage/task.manage | delete |

### Activity Feed

| Tool | Purpose | Permission | Side effects |
|------|-----------|------------|--------------|
| `crm_get_activity_feed` | Get activity feed | logs.view/project.manage/task.manage | none |
| `crm_get_activity_history` | Get activity history | logs.view/project.manage/task.manage | none |

### Client Cabinet

| Tool | Purpose | Permission | Side effects |
|------|-----------|------------|--------------|
| `crm_list_client_cabinet_projects` | List client cabinet projects | client.manage | none |
| `crm_get_client_cabinet_project` | Get client cabinet project | client.manage | none |
| `crm_list_client_cabinet_project_tasks` | List client cabinet project tasks | client.manage | none |

### Intake

| Tool | Purpose | Permission | Side effects |
|------|-----------|------------|--------------|
| `crm_list_intake_items` | List intake items | intake.manage/intake.view | none |
| `crm_get_intake_item` | Get intake item | intake.manage/intake.view | none |
| `crm_create_intake_item` | Create intake item | intake.create/intake.manage | create |
| `crm_update_intake_item` | Update intake item | intake.manage | update |
| `crm_delete_intake_item` | Delete intake item | intake.delete/intake.manage | delete |
| `crm_accept_intake_item` | Accept intake item | intake.accept/intake.manage | create |
| `crm_reject_intake_item` | Reject intake item | intake.manage | update |
| `crm_snooze_intake_item` | Snooze intake item | intake.manage | update |
| `crm_duplicate_intake_item` | Duplicate intake item | intake.manage | update |
| `crm_reopen_intake_item` | Reopen intake item | intake.manage | update |

### Webhooks

| Tool | Purpose | Permission | Side effects |
|------|-----------|------------|--------------|
| `crm_list_webhooks` | List webhooks | webhook.manage | none |
| `crm_list_webhook_deliveries` | List webhook deliveries | webhook.manage | none |
| `crm_create_webhook` | Create webhook | webhook.manage | create |
| `crm_update_webhook` | Update webhook (requires `row_version` / `If-Match`) | webhook.manage | update |
| `crm_delete_webhook` | Delete webhook | webhook.manage | delete |
| `crm_test_webhook` | Test webhook | webhook.manage | send |

### Workflow Rules

| Tool | Purpose | Permission | Side effects |
|------|-----------|------------|--------------|
| `crm_list_workflow_rules` | List workflow rules | settings.manage | none |
| `crm_get_workflow_rule` | Get workflow rule | settings.manage | none |
| `crm_create_workflow_rule` | Create workflow rule | settings.manage | create |
| `crm_update_workflow_rule` | Update workflow rule (requires `row_version` / `If-Match`) | settings.manage | update |
| `crm_delete_workflow_rule` | Delete workflow rule | settings.manage | delete |
| `crm_list_workflow_runs` | List workflow runs | settings.manage | none |
| `crm_run_workflow_rule_test` | Run workflow rule test | settings.manage | execute |

### AI

| Tool | Purpose | Permission | Side effects |
|------|-----------|------------|--------------|
| `crm_get_ai_settings` | Global AI settings | settings.manage | none |
| `crm_update_ai_settings` | Update AI settings | settings.manage | update |
| `crm_get_ai_preferences` | Get AI preferences | ai.use | none |
| `crm_update_ai_preferences` | Update AI preferences | ai.use | update |
| `crm_get_ai_availability` | Get AI availability | ai.use | none |
| `crm_list_ai_action_types` | List AI action types | ai.use | none |
| `crm_execute_ai_action` | Execute AI action | ai.use | AI call |
| `crm_list_ai_providers` | List AI providers | settings.manage | none |
| `crm_get_ai_provider` | Get AI provider | settings.manage | none |
| `crm_list_ai_models` | List AI models | settings.manage | none |
| `crm_list_ai_intents` | List AI intents | settings.manage | none |
| `crm_update_ai_intent` | Update AI intent | settings.manage | update |
| `crm_list_ai_prompts` | List AI prompts | settings.manage | none |
| `crm_create_ai_prompt` | Create AI prompt | settings.manage | create |
| `crm_update_ai_prompt` | Update AI prompt | settings.manage | update |
| `crm_list_ai_json_schemas` | List AI JSON schemas | settings.manage | none |
| `crm_create_ai_json_schema` | Create AI JSON schema | settings.manage | create |
| `crm_update_ai_json_schema` | Update AI JSON schema | settings.manage | update |
| `crm_list_ai_usage` | List AI usage | settings.manage | none |
| `crm_list_ai_audit` | List AI audit | settings.manage | none |
| `crm_list_ai_jobs` | List AI jobs | settings.manage | none |
| `crm_get_ai_job` | Get AI job | settings.manage | none |
| `crm_retry_ai_job` | Retry AI job | settings.manage | operation |
| `crm_dry_run_ai_job` | Dry-run AI job | settings.manage | none |
| `crm_run_once_ai_job` | Run AI job once | settings.manage | execute |
| `crm_search_ai_semantic` | Semantic search | settings.manage | AI call |
| `crm_list_ai_retention_policies` | List AI retention policies | settings.manage | none |
| `crm_list_ai_suggestions` | List AI suggestions | ai.use | none |
| `crm_get_ai_suggestion` | Get AI suggestion | ai.use | none |
| `crm_dismiss_ai_suggestion` | Dismiss suggestion | ai.use | update |
| `crm_preview_apply_ai_suggestion` | Preview suggestion | ai.use | none |
| `crm_confirm_ai_suggestion` | Apply suggestion | ai.use | update |
| `crm_create_ai_dashboard_digest` | AI dashboard digest | ai.use | AI call |
| `crm_create_ai_my_day_plan` | AI day plan | ai.use | AI call |
| `crm_create_ai_my_week_plan` | AI week plan | ai.use | AI call |
| `crm_create_ai_task_summary` | AI task summary | task.manage | AI call |
| `crm_create_ai_task_next_action` | AI next action | task.manage | AI call |
| `crm_create_ai_task_decomposition` | AI task decomposition | task.manage | AI call |
| `crm_create_ai_task_checklist` | AI task checklist | task.manage | AI call |
| `crm_create_ai_task_quality` | AI quality review | task.manage | AI call |
| `crm_create_ai_project_summary` | AI project summary | project.manage | AI call |
| `crm_create_ai_project_risks` | AI project risks | project.manage | AI call |
| `crm_create_ai_analytics_kpi_explanation` | AI KPI explanation | ai.use | AI call |
| `crm_create_ai_analytics_risks_explanation` | AI risks explanation | ai.use | AI call |
| `crm_create_ai_analytics_team_workload_summary` | AI team workload summary | ai.use | AI call |

### Analytics

| Tool | Purpose | Permission | Side effects |
|------|-----------|------------|--------------|
| `crm_get_analytics_summary` | Get analytics summary | analytics.view/task.manage | none |
| `crm_list_analytics_projects` | List analytics projects | analytics.view/task.manage | none |
| `crm_list_analytics_users` | List analytics users | analytics.view/task.manage | none |

### Dashboard

| Tool | Purpose | Permission | Side effects |
|------|-----------|------------|--------------|
| `crm_get_dashboard_summary` | Get dashboard summary | auth | none |
| `crm_get_health_status` | Lightweight health status | auth | none |
| `crm_get_dashboard_widgets` | Widget catalog and active widgets | auth | none |
| `crm_save_dashboard_widgets` | Save widget layout | auth | data change |

### Admin

| Tool | Purpose | Permission | Side effects |
|------|-----------|------------|--------------|
| `crm_list_settings` | List settings | settings.manage | none |
| `crm_get_setting` | Get setting | settings.manage | none |
| `crm_get_retention_metadata` | Get retention metadata | settings.manage | none |
| `crm_set_retention_metadata` | Set retention metadata | settings.manage | update |
| `crm_list_feature_flags` | List feature flags | settings.manage | none |
| `crm_update_feature_flag` | Update feature flag | settings.manage | update |
| `crm_list_modules` | List modules | settings.manage | none |
| `crm_admin/list_module_updates` | Check for updates to installed modules; `refresh` refreshes Marketplace data | settings.manage | none |
| `crm_admin/update_module` | Update a module by its Marketplace code through the standard installer | module.install | install/update module files |
| `crm_get_module` | Get module | settings.manage | none |
| `crm_install_module` | Install module | module.install | install |
| `crm_activate_module` | Activate module | settings.manage | update |
| `crm_deactivate_module` | Deactivate module | settings.manage | update |
| `crm_uninstall_module` | Uninstall module | settings.manage | delete |
| `crm_get_module_config` | Get module config | settings.manage | none |
| `crm_update_module_config` | Update module config | settings.manage | update |
| `crm_get_module_health` | Get module health | settings.manage | none |
| `crm_get_module_migrations` | Get module migrations | settings.manage | none |
| `crm_get_module_errors` | Get module errors | settings.manage | none |

| `crm_clear_module_errors` | Clear module errors | settings.manage | delete |
| `crm_get_cache_stats` | Get cache stats | settings.manage | none |
| `crm_clear_cache` | Clear cache | settings.manage | delete |
| `crm_get_ops_system` | System snapshot | settings.manage | none |
| `crm_get_ops_metrics` | Get ops metrics | settings.manage | none |
| `crm_admin/get_agent_observability` | MCP observability dashboard (runs, conflicts, AI cost, async tasks; windowed, workspace-scoped for non-root) | logs.view / settings.manage | none |
| `crm_admin/export_agent_telemetry` | Bounded telemetry export attachment (`hours`, `format`: `json`, `csv`, `prometheus`, `otlp`, `otlp_traces`, `section`, `limit`) | logs.view / settings.manage | none |
| `crm_run_ops_jobs` | Run queues | settings.manage | execute |
| `crm_get_core_version` | Get core version | settings.manage | none |
| `crm_get_core_update_status` | Get core update status | settings.manage | none |
| `crm_check_core_update` | Check for update | settings.manage | none |
| `crm_run_core_update_preflight` | Update preflight | settings.manage | none |
| `crm_get_core_update_changes` | Get core update changes | settings.manage | none |
| `crm_get_core_update_session` | Update session | settings.manage | create |
| `crm_get_core_update_history` | Get core update history | settings.manage | none |
| `crm_get_core_update_log` | Get core update log | settings.manage | none |

After `crm_admin/update_module`, read the module again with `crm_get_module`: compare `version` with `registry_version` and confirm `update_in_progress` is `false`. The update list includes Marketplace modules and language packs; operations on the same module are serialized by a shared lock.

### Logs & Audit

| Tool | Purpose | Permission | Side effects |
|------|-----------|------------|--------------|
| `crm_list_audit_log` | List audit log | logs.view/settings.manage | none |
| `crm_list_security_log` | List security log | logs.view/settings.manage | none |
| `crm_list_request_logs` | List request logs | logs.view | none |
| `crm_admin/list_mcp_activity` | List MCP action ledger (root only; filters tool/actor/status/result_code/date) | logs.view | none |
| `crm_get_frontend_errors_chart` | Frontend errors chart | logs.view | none |
| `crm_get_admin_summary_widget` | Summary widget | logs.view | none |
| `crm_get_admin_system_widget` | System widget | logs.view | none |
| `crm_get_openapi_spec` | OpenAPI spec | logs.view | none |

### API Clients & Keys

| Tool | Purpose | Permission | Side effects |
|------|-----------|------------|--------------|
| `crm_list_api_clients` | List API clients | api_client.manage/api_client.view | none |
| `crm_get_api_client` | Get API client | api_client.manage/api_client.view | none |
| `crm_list_api_client_keys` | List API client keys | api_client.manage/api_client.view | none |
| `crm_create_api_client` | Create API client | api_client.manage | create |
| `crm_update_api_client` | Update API client | api_client.manage | update |
| `crm_delete_api_client` | Delete API client | api_client.manage | delete |
| `crm_issue_api_client_key` | Issue API client key | api_client.manage | create |
| `crm_rotate_api_key` | Rotate API key | api_client.manage | update |
| `crm_revoke_api_key` | Revoke API key | api_client.manage | update |
| `crm_get_api_key_usage` | Key usage | api_client.view | none |
| `crm_admin/list_oauth_clients` | List OAuth 2.1 clients with active token counts (root only) | settings.manage | none |
| `crm_admin/revoke_oauth_client` | Deactivate OAuth client and revoke its tokens/codes (root only, approval required) | settings.manage | delete |

### Import / Export

| Tool | Purpose | Permission | Side effects |
|------|-----------|------------|--------------|
| `crm_list_import_jobs` | List import jobs | import.manage | none |
| `crm_get_import_job` | Get import job | import.manage | none |
| `crm_create_import_job` | Create import job | import.manage | create |
| `crm_cancel_import_job` | Cancel import job | import.manage | update |
| `crm_retry_import_job` | Retry import job | import.manage | execute |
| `crm_list_export_jobs` | List export jobs | export.manage | none |
| `crm_get_export_job` | Get export job | export.manage | none |
| `crm_create_export_job` | Create export job | export.manage | create |
| `crm_cancel_export_job` | Cancel export job | export.manage | update |
| `crm_retry_export_job` | Retry export job | export.manage | execute |
| `crm_download_export_job` | Download export job | export.manage | none |

### Recycle Bin

| Tool | Purpose | Permission | Side effects |
|------|-----------|------------|--------------|
| `crm_list_recycle_bin` | List recycle bin | recycle_bin.manage | none |
| `crm_restore_recycle_bin_item` | Restore recycle bin item | recycle_bin.manage | restore |
| `crm_purge_recycle_bin_item` | Purge permanently | recycle_bin.manage | delete |

### Business Calendars

| Tool | Purpose | Permission | Side effects |
|------|-----------|------------|--------------|
| `crm_list_business_calendars` | List business calendars | settings.manage | none |
| `crm_create_business_calendar` | Create business calendar | settings.manage | create |
| `crm_get_business_calendar` | Get business calendar | settings.manage | none |
| `crm_update_business_calendar` | Update business calendar | settings.manage | update |
| `crm_delete_business_calendar` | Delete business calendar | settings.manage | delete |
| `crm_list_holidays` | List holidays | settings.manage | none |
| `crm_create_holiday` | Create holiday | settings.manage | create |
| `crm_get_holiday` | Get holiday | settings.manage | none |
| `crm_update_holiday` | Update holiday | settings.manage | update |
| `crm_delete_holiday` | Delete holiday | settings.manage | delete |
| `crm_list_working_hours` | List working hours | settings.manage | none |
| `crm_create_working_hours` | Create working hours | settings.manage | create |
| `crm_get_working_hours` | Get working hours | settings.manage | none |
| `crm_update_working_hours` | Update working hours | settings.manage | update |
| `crm_delete_working_hours` | Delete working hours | settings.manage | delete |

### Invitations

| Tool | Purpose | Permission | Side effects |
|------|-----------|------------|--------------|
| `crm_list_invitations` | List invitations | user.manage | none |
| `crm_create_invitation` | Create invitation | user.manage | email |

---


### Extended and recent tools

This table lists every registered tool that is not already described above (including the 2026-12 extension: finance/rate cards, languages, AI provider administration, extended chat/knowledge/CRM workflows, module marketplace/diagnostics, cron/error logs). Live availability still depends on the caller's permissions and installed modules.

| Tool | Purpose | Permission | Side effects |
|------|-----------|------------|--------------|
| `crm_add_project_client_chat_participant` | Add an external participant to a project client chat. | all: project.manage | data change |
| `crm_agent_capabilities` | Read-only status of server-accepted task, journal, parallel-write and release pipeline capabilities. Missing, invalid, or source-mismatched runtime evidence is reported as not verified. | all: task.manage | none |
| `crm_agent_journal` | Fenced idempotent internal work journal in native task comments; persist `event_id` before append and use `get` to reconcile lost responses. | all: task.manage | data change |
| `crm_agent_lease` | Atomic agent task leases and root-only global release resource leases; generate a private 64-hex token before claim, never returned. | all: task.manage | data change |
| `crm_agent_swarm` | Fenced coordination for a multi-agent source run: register assigned workers, claim disjoint paths, and exchange idempotent run events. Workspace and actor identity come only from authenticated request context. lease_c... | all: task.manage | none |
| `crm_agent_queue` | Dependency-aware pull queue for multi-agent swarms: `claim_next`, `peek`, and `release_and_requeue`. | all: task.manage | none |
| `crm_agent_handoff` | Atomic handoff contract between agents: persists handoff card, releases task lease and path claims, and moves task to review. | all: task.manage | none |
| `crm_agent_roster` | Register, heartbeat, list, and deregister active swarm worker roster entries scoped to the organization. | all: task.manage | none |
| `crm_agent_snapshot` | Create, list, and inspect resumable swarm execution snapshots scoped to the organization. | all: task.manage | none |
| `crm_agent_blackboard` | Read and write shared key/value blackboard entries for coordinated multi-agent runs. | all: task.manage | none |
| `crm_agent_decision` | Open, list, and resolve swarm decision records scoped to the organization. | all: task.manage | none |
| `crm_agent_plan` | Read-only planning and diagnostics helpers for swarm coordination (parallelism, fan-in, conflicts, readiness, autonomy, drills). | any: task.manage, task.view | none |
| `crm_agent_whoami` | Single-call session passport returning current user, organization, credential restrictions, limits, swarm capability, and active work counters. | self | none |
| `crm_context_pack` | Pack task context (core, lease, blockers, snapshot, lessons, git links, evidence, comments) into a strict token budget with trusted/untrusted separation. | any: task.manage, task.view | none |
| `crm_discover_tools` | Progressive RBAC-filtered search across the full MCP tool catalog returning schemas only for top matches. | self | none |
| `crm_whats_changed` | Lightweight digest of significant changes (task updates, human comments, resolved decisions) since an ISO timestamp. | any: task.manage, task.view, project.manage, project.view | none |
| `crm_batch` | Execute up to 10 read-only MCP tool calls in one HTTP request within a 5s budget under per-call RBAC. | self | none |
| `crm_archive_rate_card` | Archive a rate card and its assignments. | all: finance.ratecard.manage | data change |
| `crm_clear_idea_ai_debug_log` | Delete the stored AI iteration log for an idea. | any: ai.admin | none |
| `crm_clear_idea_ai_interview` | Delete every interview question, answer and AI iteration generated for an idea. | any: idea.manage | none |
| `crm_create_ai_admin_log_review` | Generate an AI review of system logs. | all: ai.admin | data change |
| `crm_create_ai_admin_webhook_health` | Generate an AI webhook health review. | all: ai.admin | data change |
| `crm_create_ai_admin_workflow_audit` | Generate an AI workflow rule audit. | all: ai.admin | data change |
| `crm_create_ai_calendar_agenda` | Generate an AI agenda for a calendar event. | all: ai.use | data change |
| `crm_create_ai_client_data_quality` | Analyze client data quality with AI. | all: ai.use | data change |
| `crm_create_ai_client_meeting_prep` | Generate AI meeting preparation notes for a client. | all: ai.use | data change |
| `crm_create_ai_client_safe_report` | Generate an AI client-safe report. | all: ai.use | data change |
| `crm_create_ai_client_summary` | Generate an AI summary for a client. | all: ai.use | data change |
| `crm_create_ai_project_client_report` | Generate an AI client-facing report for a project. | all: ai.use | data change |
| `crm_create_ai_provider` | Create an AI provider configuration. | all: ai.admin | data change |
| `crm_create_ai_task_comment_draft` | Generate an AI draft comment for a task. | all: ai.use | data change |
| `crm_create_ai_task_priority` | Generate an AI priority ordering for a task list. | all: ai.use | data change |
| `crm_create_idea_ai_analysis` | Run the first AI analysis pass for an idea. | any: idea.manage | data change |
| `crm_create_idea_ai_refine` | Refine idea analysis after answering questions. | any: idea.manage | data change |
| `crm_create_idea_ai_tasks` | Create CRM tasks from a suggested idea task tree. | any: idea.manage | data change |
| `crm_create_organization_invitation` | Invite a user to an organization. | all: organization.manage | data change |
| `crm_create_project_from_idea_tasks` | Create a CRM project and hierarchical tasks from the suggested idea tasks. | any: idea.manage, project.manage | data change |
| `crm_create_project_status` | Create a custom task status for one project workflow. | all: project.manage | data change |
| `crm_create_rate_card` | Create a rate card. | all: finance.ratecard.manage | data change |
| `crm_create_rate_card_assignment` | Assign a rate card to a counterparty or project. | all: finance.ratecard.manage | data change |
| `crm_create_rate_card_line` | Add a line to a rate card. | all: finance.ratecard.manage | data change |
| `crm_deactivate_external_user` | Deactivate an external client-portal user. | all: contact.manage | data change |
| `crm_decompose_idea_tasks` | Generate task decomposition from the final idea analysis. | any: idea.manage | none |
| `crm_delete_ai_provider` | Delete an AI provider configuration. | all: ai.admin | data change |
| `crm_delete_ai_provider_secret` | Remove the stored API key of an AI provider. | all: ai.admin | data change |
| `crm_delete_custom_field` | Delete a custom field definition by public id. | all: task.manage | data change |
| `crm_delete_language` | Delete an installed language pack. | all: settings.manage | data change |
| `crm_delete_profile_avatar` | Remove the authenticated user avatar. | self | data change |
| `crm_delete_rate_card_assignment` | Delete a rate card assignment. | all: finance.ratecard.manage | data change |
| `crm_delete_rate_card_line` | Delete a rate card line. | all: finance.ratecard.manage | data change |
| `crm_ensure_project_client_chat` | Ensure and return the client chat for a project. | all: project.manage | none |
| `crm_generate_idea_additional_questions` | Generate additional clarification questions for an idea. | any: idea.manage | data change |
| `crm_generate_idea_ai_interview` | Generate the next AI interview question batch for an idea. | any: idea.manage | data change |
| `crm_generate_idea_final_recommendation` | Generate the final recommendation block for an idea. | any: idea.manage | data change |
| `crm_generate_idea_gap_questions` | Generate gap-focused questions for an idea. | any: idea.manage | data change |
| `crm_generate_idea_implementation_plan` | Generate the implementation plan for an idea. | any: idea.manage | data change |
| `crm_generate_idea_pitfalls_report` | Generate the hidden pitfalls report for an idea. | any: idea.manage | data change |
| `crm_generate_idea_potential_score` | Generate the idea potential score block. | any: idea.manage | data change |
| `crm_generate_idea_refined_card` | Generate the refined card for an idea after questions are answered. | any: idea.manage | data change |
| `crm_generate_idea_risk_report` | Generate the idea risk report block. | any: idea.manage | data change |
| `crm_generate_idea_suggested_tasks` | Generate the suggested task tree for an idea. | any: idea.manage | data change |
| `crm_generate_idea_understanding_card` | Generate or rebuild the understanding card for an idea. | any: idea.manage | data change |
| `crm_generate_next_idea_questions` | Generate the next cycle of questions for an idea. | any: idea.manage | data change |
| `crm_get_agent_updates` | Get recent CRM updates and agent-facing capability announcements (what is new, required workflows, availability and related tools/resources). | auth | none |
| `crm_get_chat_ai_run` | Read the current AI assistant run state for a chat. | any: chat.use, task.manage, project.manage | data change |
| `crm_get_chat_message_history` | Get edit history for a chat message. | any: chat.use, task.manage, project.manage | none |
| `crm_get_dashboard_insights` | Get a dashboard insights widget payload. | all: task.manage | none |
| `crm_get_idea_additional_questions` | Load already generated additional clarification questions for an idea. | any: idea.manage | data change |
| `crm_get_idea_ai_debug_log` | Load the debug snapshot for an idea AI workflow. | any: ai.admin | none |
| `crm_get_idea_final_recommendation` | Load the final recommendation block for an idea. | any: idea.manage | none |
| `crm_get_idea_gap_questions` | Load gap-focused questions for an idea. | any: idea.manage | none |
| `crm_get_idea_implementation_plan` | Load the implementation plan for an idea. | any: idea.manage | none |
| `crm_get_idea_pitfalls_report` | Load the hidden pitfalls report for an idea. | any: idea.manage | none |
| `crm_get_idea_potential_score` | Load the current potential score block for an idea. | any: idea.manage | none |
| `crm_get_idea_questions` | List all AI questions for an idea. | any: idea.view, idea.manage | none |
| `crm_get_idea_refined_card` | Load the refined card for an idea. | any: idea.manage | none |
| `crm_get_idea_risk_report` | Load the current risk report for an idea. | any: idea.manage | none |
| `crm_get_idea_state` | Load the full AI state for an idea. | any: idea.view, idea.manage | none |
| `crm_get_idea_suggested_tasks` | Load the suggested task tree for an idea. | any: idea.manage | none |
| `crm_get_idea_task_drafts` | Load task drafts created by the idea workflow. | any: idea.view, idea.manage | none |
| `crm_get_idea_understanding_card` | Load the current understanding card for an idea. | any: idea.manage | none |
| `crm_get_knowledge_client_page` | Get one client-visible knowledge page (external portal). | self | none |
| `crm_get_knowledge_team_material_counts` | Get team material counts for a batch of CRM entities. | all: knowledge.view | none |
| `crm_get_knowledge_team_pages` | Get knowledge pages attached to the team(s) behind a CRM entity. | all: knowledge.view | none |
| `crm_get_marketplace_catalog` | List the official module marketplace catalog. | any: settings.manage, module.install | none |
| `crm_get_marketplace_categories` | List module marketplace categories. | any: settings.manage, module.install | none |
| `crm_get_marketplace_module` | Get one module marketplace product detail. | any: settings.manage, module.install | none |
| `crm_get_module_diagnostics` | Get module subsystem diagnostics. | all: settings.manage | none |
| `crm_get_my_earnings` | Get the authenticated user own payout earnings. | all: task.manage | none |
| `crm_get_my_earnings_available` | Check whether own payout data is available to the authenticated user. | all: task.manage | none |
| `crm_get_page_kanban` | Get the first Kanban board page payload. | all: task.manage | none |
| `crm_get_page_my_day` | Get the My Day page payload (overdue, today tasks, calendar, AI suggestion). | all: task.manage | none |
| `crm_get_page_my_week` | Get the My Week page payload. | all: task.manage | none |
| `crm_get_public_settings` | List whitelisted public settings for authenticated UI use. | self | data change |
| `crm_get_rate_card` | Get one rate card by public id. | all: finance.ratecard.manage | none |
| `crm_get_role_menu_template` | Get the menu template assigned to a role. | all: role.manage | none |
| `crm_get_task_sidebar` | Get the current user task detail sidebar blocks and catalog. | all: task.manage | none |
| `crm_get_team_menu_template` | Get the menu template assigned to a team. | all: team.manage | none |
| `crm_get_user_menu_preferences` | Admin: read one user menu preferences. | all: user.manage | none |
| `crm_get_webhook` | Get one webhook subscription without secrets. | all: webhook.manage | none |
| `crm_grant_external_user_project_access` | Grant an external user access to a project. | all: project.manage | data change |
| `crm_install_marketplace_module` | Install a module from the official marketplace. | all: module.install | data change |
| `crm_invite_external_user` | Invite an external client-portal user from a contact. | all: contact.manage | data change |
| `crm_list_admin_languages` | Admin: list all installed languages and their status. | all: settings.manage | none |
| `crm_list_all_error_logs` | List aggregated error log entries (root only). | all: logs.view (root only) | none |
| `crm_list_available_organizations` | List workspaces available to the authenticated user. | self | none |
| `crm_list_cron_executions` | List module cron task execution history (root only). | all: logs.view (root only) | none |
| `crm_list_cron_tasks` | List scheduled module cron tasks and heartbeat status (root only). | all: logs.view (root only) | none |
| `crm_list_external_user_project_access` | List project grants of an external user. | all: contact.manage | none |
| `crm_list_external_users` | List external client-portal users visible to the current CRM user. | all: contact.manage | none |
| `crm_list_idea_ai_iterations` | List AI iterations saved for an idea. | any: idea.view, idea.manage | none |
| `crm_list_knowledge_client_pages` | List client-visible knowledge pages linked to a project (external portal). | self | none |
| `crm_list_languages` | List enabled languages and the default locale. | self | none |
| `crm_list_module_error_logs` | List module error log entries (root only). | all: logs.view (root only) | none |
| `crm_list_organization_invitations` | List invitations for an organization. | all: organization.manage | none |
| `crm_list_project_statuses` | List status dictionary entries available for one project workflow. | any: project.manage, project.view | none |
| `crm_list_rate_card_assignments` | List rate card assignments. | all: finance.ratecard.manage | data change |
| `crm_list_rate_card_lines` | List lines of a rate card. | all: finance.ratecard.manage | none |
| `crm_list_rate_cards` | List rate cards. | all: finance.ratecard.manage | none |
| `crm_list_rate_locks` | List locked rate periods and auto-close status. | all: finance.rate.manage | data change |
| `crm_list_server_errors` | List server error log entries (root only). | all: logs.view (root only) | none |
| `crm_lock_rates` | Lock rates for a date period. | all: finance.rate.manage | data change |
| `crm_preview_rate` | Preview resolved cost, bill and payout rates for a scope. | all: task.manage | none |
| `crm_purge_knowledge_trash` | Run the knowledge recycle-bin purge sweep now. | all: knowledge.admin | data change |
| `crm_purge_module` | Purge an uninstalled/removed module files (root only). | all: settings.manage (root only) | data change |
| `crm_recalculate_rates` | Recalculate worklog rate snapshots over a date range. | all: finance.rate.manage | data change |
| `crm_remap_delete_status` | Delete a status after moving tasks to another status. | all: task.manage | data change |
| `crm_remove_project_client_chat_participant` | Remove a participant from a project client chat. | all: project.manage | data change |
| `crm_resend_organization_invitation` | Resend an organization invitation. | all: organization.manage | data change |
| `crm_reset_branding_logo` | Remove the custom branding logo and restore the default mark. | all: settings.manage | data change |
| `crm_reset_idea_analysis` | Reset the whole idea analysis workflow and remove generated AI artifacts. | any: idea.manage | data change |
| `crm_retry_idea_analysis` | Retry a failed idea analysis block. | any: idea.manage | none |
| `crm_revoke_external_user_project_access` | Revoke an external user project access grant. | all: project.manage | data change |
| `crm_revoke_organization_invitation` | Revoke an organization invitation. | all: organization.manage | data change |
| `crm_run_due_cron` | Run all due module cron tasks now (root only). | all: logs.view (root only) | data change |
| `crm_run_idea_analysis` | Run the full staged analysis pipeline for an idea. | any: idea.manage | data change |
| `crm_run_idea_analysis_step` | Run one specific idea analysis step. | any: idea.manage | data change |
| `crm_save_idea_answers` | Persist answers for an idea without forcing the full refinement flow. | any: idea.manage | data change |
| `crm_save_idea_interview_answers` | Save interview answers for an idea and continue the workflow. | any: idea.manage | data change |
| `crm_save_project_statuses` | Save a project workflow status set (default or custom ordered items). | all: project.manage | data change |
| `crm_save_role_menu_template` | Save the menu template for a role. | all: role.manage | data change |
| `crm_save_task_sidebar` | Save the current user task detail sidebar block order. | all: task.manage | data change |
| `crm_save_team_menu_template` | Save the menu template for a team. | all: team.manage | data change |
| `crm_save_user_menu_preferences` | Admin: save one user menu preferences. | all: user.manage | data change |
| `crm_set_ai_provider_secret` | Store or replace the encrypted API key of an AI provider. | all: ai.admin | data change |
| `crm_set_default_language` | Set the default CRM language. | all: settings.manage | data change |
| `crm_step_chat_ai_run` | Advance, resume, cancel or confirm an AI assistant run in a chat. | any: chat.use, task.manage, project.manage | data change |
| `crm_submit_idea_answers` | Submit answers to the idea workflow and continue refinement. | any: idea.manage | none |
| `crm_sync_ai_models` | Synchronize the model list of an AI provider. | all: ai.admin | none |
| `crm_test_ai_provider` | Test connectivity of an AI provider. | all: ai.admin | none |
| `crm_tick_module_queue` | Run one bounded module job queue batch. | all: settings.manage | none |
| `crm_toggle_language` | Enable or disable a language. | all: settings.manage | data change |
| `crm_unlock_rates` | Unlock rates for a date period. | all: finance.rate.manage | data change |
| `crm_update_ai_provider` | Update an AI provider configuration. | all: ai.admin | data change |
| `crm_update_ai_retention_policy` | Update one AI retention policy window in days. | all: ai.admin | data change |
| `crm_update_idea_task_draft` | Update one task draft produced by the idea workflow. | any: idea.manage | data change |
| `crm_update_organization_member_role` | Change an organization member role. | all: organization.manage | data change |
| `crm_update_rate_card` | Update a rate card. | all: finance.ratecard.manage | data change |
| `crm_update_rate_card_line` | Update a rate card line. | all: finance.ratecard.manage | data change |

## MCP resources

MCP resources are read-only and served under the tropatt:// URI scheme.

| Resource URI | Purpose | MIME | Auth | Priority |
|-------------|-----------|------|------|-----------|
| ``tropatt://server/about`` | MCP server overview | text/markdown | auth | 1.0 |
| ``tropatt://server/whats-new`` | What is new for agents, policies and required workflows | text/markdown | auth | 0.99 |
| ``tropatt://server/tools`` | List of available tools | application/json | auth | 0.95 |
| ``tropatt://server/spec-workflow`` | Spec-driven development workflow | text/markdown | auth | 0.95 |
| ``tropatt://server/toolsets`` | MCP toolset profiles & counts | application/json | auth | 0.9 |
| ``tropatt://user/current`` | Current user profile & permissions | application/json | auth | 0.9 |
| ``tropatt://server/docs`` | Public API/MCP/Modules SDK documentation links | application/json | auth | 0.85 |
| ``tropatt://server/api-map`` | API domain capability map | text/markdown | auth | 0.8 |
| ``tropatt://server/api-endpoints`` | REST endpoints inventory (derived from routes.php) | application/json | auth (settings.manage) | 0.75 |

### Entity resource templates (`resources/templates/list`)

Clients can attach a specific CRM record as MCP resource context without calling a tool:

| URI template | Content | MIME | Permissions |
|--------------|---------|------|-------------|
| `tropatt://task/{task_public_id}` | Task card (`task`) with description, status, project, assignee and attached file metadata | application/json | `task.view` or `task.manage` + object-level access |
| `tropatt://project/{project_public_id}` | Project card (`project`) | application/json | `project.view` or `project.manage` + object-level access |
| `tropatt://client/{client_public_id}` | Client/counterparty card (`client`) | application/json | `client.view` or `client.manage` + object-level access |
| `tropatt://knowledge-page/{page_public_id}` | Knowledge base page (`page`) | application/json | `knowledge.view` or `knowledge.manage` + space access |

Reads use `resources/read` with the same active workspace (single membership or `X-Organization-Id` header), RBAC and object-level checks as the corresponding get actions; a missing or inaccessible resource returns `-32002 Resource not found`. Content carries `_meta["io.tropatt/provenance"]` (`trust: untrusted`). Audit `request_logs` store only `resource_uri` for `resources/read` and `task_id` for Tasks (never payload content).

---

## MCP prompts

The server exposes built-in read-only engineering playbooks through `prompts/list` and `prompts/get`. They contain no CRM data or secrets and are available to authenticated MCP clients only; under the modern `2026-07-28` protocol `prompts/get` requires `Mcp-Name` matching `params.name`.

| Prompt | Optional argument | Purpose |
|--------|-------------------|---------|
| `experience_transfer` | `focus` | Recall relevant structured experience via `crm_agent_experience` (`transfer_key`, `context_type`, `tag`, `query`), check applicability, then record/rate the outcome |
| `bug_fix` | `issue` | Reproduce first, find the root cause, make the smallest verified fix and record the reusable lesson |
| `spec_change` | `goal` | Drive a product change through living specifications, change proposal, deltas, tasks and controlled archive |
| `swarm_plan` | `goal` | Decompose work into disjoint verifiable slices, coordinate the swarm through leases/claims/events (or lease/journal/chat when swarm capability is not accepted) and preserve architecture integrity |
| `review_gate` | `change` | Independent review of exact diff, tests, security, shared-hosting constraints and documentation before merge/deploy |

`prompts/get` returns a single instruction message; a supplied argument is appended as explicitly marked untrusted user context (max 2000 chars). Unknown prompts or invalid arguments return JSON-RPC `-32602`. Workspace administrators (`settings.manage`) can create custom playbooks in Administration → MCP playbooks or via REST `/api/v1/admin/agent-playbooks` (`GET/POST`, `GET/PATCH/DELETE /{public_id}`; every create/update snapshots an immutable version with `change_note`). History is available via `GET .../{public_id}/versions`, `.../versions/{version}`, `.../diff?from=&to=` (line-level diff) and `POST .../restore` (requires current `row_version`/`If-Match` and creates a new revision). Built-in prompt names are reserved and cannot be overridden; custom names match `[a-z0-9][a-z0-9_-]{2,63}` and are immutable after creation. A custom playbook exposes one optional `context` argument; `{{context}}` in the body is replaced with that context, and without a placeholder the context is appended as untrusted data. Only enabled playbooks of the active workspace appear in `prompts/list` and `prompts/get`.

---

## Dangerous MCP tools

> All write tools (create/update/delete) require the matching permission. User/role/module/core-update/cache tools are admin-only. Password change and 2FA are self-only. Impersonation is admin-only.

| Tool | What it does | Why it is dangerous | Audit |
|------|-------------|-------------------|-------|
| `crm_start_impersonation` | Impersonate another user | Full access under someone else's identity | yes |
| `crm_create_user` | Create a user | Creates an account | yes |
| `crm_update_user` | Update a user (password, roles, root) | Changes access rights | yes |
| `crm_delete_user` | Delete a user | Account loss | yes |
| `crm_rotate_user_token` | Rotate API token | New token, old one stops working | yes |
| `crm_set_role_permissions` | Set role permissions | Changes RBAC | yes |
| `crm_create_role` | Create a role | New role | yes |
| `crm_delete_role` | Delete a role | Role loss | yes |
| `crm_install_module` | Install a module | Code on the server | yes |
| `crm_uninstall_module` | Uninstall a module | Module data loss | yes |
| `crm_clear_cache` | Clear cache | Can disrupt operation | yes |
| `crm_run_ops_jobs` | Run queues | Executes jobs | yes |
| `crm_run_core_update_preflight` | Update preflight | Prepares an update | yes |
| `crm_purge_recycle_bin_item` | Purge permanently | Irreversible deletion | yes |
| `crm_execute_ai_action` | Execute AI action | AI can change data | yes |
| `crm_create_import_job` | Import data | Bulk data changes | yes |
| `crm_create_webhook` | Create a webhook | External calls | yes |
| `crm_change_profile_password` | Change password | Revokes all sessions | yes |
| `crm_enable_2fa` | Enable 2FA | Lockout without app | yes |
| `crm_request_password_reset` | Request password reset | Email with token | yes |

---

## MCP → REST API mapping

MCP mirrors the REST API through a safe layer. Below is the mapping of key tools to REST endpoints, plus items that exist only in MCP or only in REST.

| MCP Tool | Type | REST Endpoint | Controller | Differences |
|----------|-----|---------------|------------|---------|
| `crm_search` | tool | `GET /api/v1/search` | SearchController | Compact response |
| `crm_list_tasks` | tool | `GET /api/v1/tasks` | TaskController::list | Simplified filters |
| `crm_get_task` | tool | `GET /api/v1/tasks/{id}` | TaskController::get | No internal IDs |
| `crm_create_task` | tool | `POST /api/v1/tasks` | TaskController::create | Creator = current user |
| `crm_update_task` | tool | `PATCH /api/v1/tasks/{id}` | TaskController::update | No sensitive fields |
| `crm_delete_task` | tool | `DELETE /api/v1/tasks/{id}` | TaskController::delete | Soft delete |
| `crm_list_projects` | tool | `GET /api/v1/projects` | ProjectController::list | - |
| `crm_get_project` | tool | `GET /api/v1/projects/{id}` | ProjectController::get | - |
| `crm_create_project` | tool | `POST /api/v1/projects` | ProjectController::create | - |
| `crm_list_users` | tool | `GET /api/v1/users` | UserController::list | No passwords/tokens |
| `crm_get_user` | tool | `GET /api/v1/users/{id}` | UserController::get | No passwords |
| `crm_list_chats` | tool | `GET /api/v1/chats` | ChatController::list | - |
| `crm_send_chat_message` | tool | `POST /api/v1/chats/{id}/messages` | ChatController::sendMessage | - |
| `crm_list_knowledge_pages` | tool | `GET /api/v1/knowledge/pages` | KnowledgeController::list | - |
| `crm_create_knowledge_page` | tool | `POST /api/v1/knowledge/pages` | KnowledgeController::create | - |
| `crm_list_api_endpoints` | tool | `none` | McpController::apiEndpointsIndex | MCP-only, reads routes.php |
| `crm_agent_bundle` | tool | `composite` | McpController::crmAgentBundle | MCP-only sequential pipeline runner |
| `crm_agent_memory` | tool | `none` | McpController::crmAgentMemory | MCP-only persistent agent KV & graph store |
| `crm_chat` | mega-tool | `/api/v1/chats/*` | ChatController | Intent-based unified communication hub |

---

## MCP-only items (no REST counterpart)

| Tool | Purpose | Note |
|------|-----------|-------------|
| `crm_agent_bundle` | Sequential task setup | Returns completed step IDs on partial failure; not a transaction or lease |
| `crm_agent_memory` | Workspace/owner-isolated memory store | Scoped KV memory, semantic/keyword search and entity graph export for AI agents |
| `crm_list_api_endpoints` | REST endpoints inventory | Returns the full route list from routes.php |
| `crm_get_knowledge_overview` | Knowledge base overview | Aggregated summary |
| `crm_get_knowledge_tree` | Pages tree | Recursive structure |
| `crm_get_knowledge_suggest` | Page suggestions | AI-powered |
| `crm_get_knowledge_analytics` | Knowledge base analytics | Aggregated metrics |
| `crm_create_knowledge_ai_summary` | AI page summary | AI-powered |
| `crm_create_knowledge_ai_explanation` | AI explanation | AI-powered |
| `crm_find_knowledge_ai_similar` | Similar pages | AI-powered semantic |
| `crm_create_knowledge_ai_checklist` | AI checklist | AI-powered |
| `crm_create_knowledge_ai_faq_from_comments` | AI FAQ from comments | AI-powered |
| `crm_create_knowledge_ai_suggest_for_task` | Suggestions for a task | AI-powered |
| `crm_find_knowledge_ai_duplicates` | Duplicates | AI-powered |
| `crm_find_knowledge_ai_orphans` | Orphans | AI-powered |
| `crm_suggest_knowledge_ai_structure` | Suggest structure | AI-powered |
| `crm_get_project_summary` | Project summary | Aggregated data |
| `crm_get_project_timeline` | Project timeline | Gantt-like |
| `crm_get_project_risks` | Project risks | Aggregated data |
| `crm_get_project_workload` | Project workload | Aggregated data |
| `crm_get_cycle_summary` | Sprint summary | Aggregated data |
| `crm_get_task_board` | Kanban board | Grouped by status |
| `crm_get_activity_feed` | Activity feed | Aggregated feed |
| `crm_get_activity_history` | Activity history | Per entity |
| `crm_get_dashboard_summary` | Dashboard summary | Aggregated counters |
| `crm_execute_ai_action` | Execute AI action | AI-powered |
| `crm_search_ai_semantic` | Semantic search | AI-powered |
| `crm_create_ai_dashboard_digest` | AI digest | AI-powered |
| `crm_create_ai_my_day_plan` | AI day plan | AI-powered |
| `crm_create_ai_my_week_plan` | AI week plan | AI-powered |
| `crm_create_ai_task_summary` | AI task summary | AI-powered |
| `crm_create_ai_task_next_action` | AI next action | AI-powered |
| `crm_create_ai_task_decomposition` | AI task decomposition | AI-powered |
| `crm_create_ai_task_checklist` | AI task checklist | AI-powered |
| `crm_create_ai_task_quality` | AI quality review | AI-powered |
| `crm_create_ai_project_summary` | AI project summary | AI-powered |
| `crm_create_ai_project_risks` | AI project risks | AI-powered |
| `crm_create_ai_analytics_kpi_explanation` | AI KPI explanation | AI-powered |
| `crm_create_ai_analytics_risks_explanation` | AI risks explanation | AI-powered |
| `crm_create_ai_analytics_team_workload_summary` | AI team workload summary | AI-powered |
| `crm_get_saved_view_task_filters` | View filters | Simplified format |
| `crm_get_file_download_info` | Download URL | No local paths |
| `crm_download_chat_attachment` | Download attachment | No local paths |
| `crm_download_export_job` | Download export | No local paths |

---

## REST endpoints without an MCP counterpart

| REST Endpoint | Purpose | MCP coverage needed | Note |
|--------------|-----------|-------------------|-------------|
| `POST /api/v1/auth/login` | Login | No | MCP uses a bearer token |
| `POST /api/v1/auth/logout` | Logout | No | Sessions are managed via REST |
| `GET /api/v1/install/status` | Install status | No | Installer only |
| `POST /api/v1/internal/migration/*` | Migrations | No | Internal operations |
| `POST /api/v1/system/core-update/*` | Core update | Partial | MCP: crm_run_core_update_preflight, crm_get_core_update_session |
| `GET /api/v1/export/download/{id}` | Export download | Yes | MCP: crm_download_export_job |
| `POST /api/v1/file/download/{id}` | File download | Yes | MCP: crm_get_file_download_info |
| `POST /api/v1/file/upload` | File upload | Yes | MCP: crm_upload_file_base64 |

---

* Data source: McpController.php, the mcp_permissions.php permission registry and the mcp_toolsets.php toolset profiles. Documentation is kept in sync with the code.


### `crm_agent_lease` — central coordination contract

Requires `task.manage`. Actions: `claim`, `renew`, `release`, `status`.

- `resource`: `task:tsk_PUBLIC_ID`, or `release:demo` for the root-only global release resource.
- Task operations resolve the active workspace and verify object access; mutations require the task to be assigned to the authenticated actor. A release resource has a global namespace and cannot be bypassed by switching workspaces.
- `agent_id`, `run_id`: distinct ASCII identifiers, 1–96 characters (`A-Z`, `a-z`, digits, `.`, `_`, `-`). A shared CRM login is not a run identifier.
- Generate `token` privately before claim: exactly 64 lowercase hexadecimal characters with at least 256 bits of cryptographic randomness. Persist it in private run state **before** sending the mutation. Never put it in comments, logs, command-line arguments or public documents. Only a SHA-256 hash is stored on the server; responses never return the token/hash.
- `ttl`: 30–900 seconds, default 300. Renew before expiry. Server time is authoritative.
- Successful responses contain `lease` with safe owner/run identifiers, `generation`, epoch `expires_at`, `heartbeat_at`, `server_now`, and `active`. `claim` also reports `replayed`.
- `renew`/`release` require the exact owner, run, token and positive `generation`. An expired or replaced owner receives `LEASE_OWNERSHIP_LOST`. A retired run cannot claim again; start a new run with a new token.
- If a claim response is lost, explicitly reconcile using the same private token/run: a still-active matching claim returns its original generation with `replayed: true`; do not assume ownership from a public status record.
- `LEASE_OCCUPIED`, `LEASE_ACCESS_DENIED`, `LEASE_RUN_EXPIRED`, `LEASE_INVALID_ARGUMENT`, `LEASE_STORAGE_UNAVAILABLE` are tool failures (`isError: true`). Do not blindly retry mutations or report them as successful.

The lease is a coordination primitive, not a complete deployment coordinator. The caller must retain/renew it across the entire operation, stop after lost ownership and verify deployment provenance before promotion. Ordinary CRUD permissions and optimistic row versions remain applicable. A comment or `in_progress` status is never a substitute for this lease.

`crm_agent_bundle` currently performs sequential operations in one request; it is not a multi-entity database transaction and can leave partial results. Its deprecated `lock_agent` option is rejected before writes; claim ownership separately with `crm_agent_lease`. Inspect returned entities and reconcile partial outcomes before retrying.


### `crm_agent_journal` — durable task work journal

Requires `task.manage`; staff only. `get` requires access to the task in the selected workspace. `append` additionally requires current assignment and a confirmed active `crm_agent_lease` capability, verified inside the same transaction as the comment/event write.

Generate a private durable `event_id` (32 lowercase hexadecimal characters) **before** sending an append. Send `task_public_id`, `operation_id` (ASCII identifier, maximum 96 characters), `event_kind` (`intent`, `result`, `checkpoint`, `blocker`), `stage` (lowercase ASCII identifier, maximum 32 characters), and `body` (1–6000 characters), with `agent_id`, `run_id`, `token`, `generation` from the task lease. An optional `organization_public_id` selects a workspace explicitly.

Append returns `event` metadata including native `comment_public_id`, `payload_hash` and server UTC `created_at`, plus `replayed`. Retrying the identical event with the same id creates no duplicate comment. Changed content/identity for an existing event returns `JOURNAL_EVENT_CONFLICT`. A lost response can be reconciled with `action=get`, `task_public_id`, `event_id`; this read returns the stored receipt or `event: null` and needs no old lease token. Do not infer that a different operation or event id represents the same write.

The native comment and receipt commit or roll back together. Stale owners and reassigned tasks cannot append. Text is sanitized through the ordinary comment service; tokens and Bearer/API credentials must never appear in bodies. These routine internal journal entries intentionally do not send subscriber notifications or trigger comment-added automations. They remain visible and pageable in the task's normal internal discussion. External users cannot use this tool and cannot see its internal comments or pagination totals.

MCP `crm_task action=list_comments` honors `page` and `limit` (1–50, default 20), returns pagination metadata, and preserves external-user/workspace filtering. Read all pages to locate previous checkpoints. Equal comment timestamps are ordered by row id as a stable tie-breaker.

## Specifications (native SDD, OpenSpec-compatible Markdown)

Living specifications (`specifications`, requirements, scenarios) and change proposals (proposal/design/delta/tasks) with atomic archive, requirement-revision conflict detection, audit events and Markdown import/export. Tools require `spec.view` (read/export) or `spec.manage` (mutations/archive); workspace comes from the active context or `organization_public_id`.

| Tool | Purpose | Minimum permission |
|---|---|---|
| `crm_get_spec_overview` | Specification workspace overview and recent activity | spec.view |
| `crm_list_specs` | List living specifications | spec.view |
| `crm_get_spec` | Get specification with requirements and scenarios | spec.view |
| `crm_create_spec` | Create living specification | spec.manage |
| `crm_update_spec` | Update specification metadata or status | spec.manage |
| `crm_import_spec` | Import specification from portable Markdown | spec.manage |
| `crm_export_spec` | Export specification to portable Markdown | spec.view |
| `crm_list_spec_changes` | List change proposals for the workflow board | spec.view |
| `crm_get_spec_change` | Get change with targets, deltas, conflicts, tasks and events | spec.view |
| `crm_create_spec_change` | Create change proposal | spec.manage |
| `crm_update_spec_change` | Update change proposal or workflow status | spec.manage |
| `crm_archive_spec_change` | Atomically validate and archive change deltas into living specifications | spec.manage |
| `crm_export_spec_change` | Export change proposal as Markdown | spec.view |
| `crm_save_spec_target` | Save target specification link on a change | spec.manage |
| `crm_delete_spec_target` | Delete change target and deltas | spec.manage |
| `crm_save_spec_delta` | Save ADDED/MODIFIED/REMOVED requirement delta | spec.manage |
| `crm_delete_spec_delta` | Delete requirement delta | spec.manage |
| `crm_add_spec_task` | Add implementation task to change | spec.manage |
| `crm_update_spec_task` | Update or toggle implementation task | spec.manage |
| `crm_delete_spec_task` | Delete implementation task | spec.manage |

Agent updates: call `crm_get_agent_updates` (default `core` toolset) or read resource `tropatt://server/whats-new` at the start of a session and after CRM updates for new capabilities, required workflows and permission availability.

## Swarm Worker Profile & Runtime Safety

- **Compact `worker` toolset (`?toolset=worker`):** returns up to 10 worker-scoped tools (`crm_agent_whoami`, `crm_agent_queue`, `crm_agent_lease`, `crm_context_pack`, `crm_agent_swarm`, `crm_agent_handoff`, `crm_add_task_comment`, `crm_update_task`, `crm_project_lesson`, `crm_discover_tools`), filtered by caller permissions.
- **Outbound secret redaction:** all `tools/call` responses (including nested `crm_batch` outputs) pass through `SecretOutputRedactor` to mask accidental `Bearer`, `apk_`, `ghp_`, `github_pat_`, `glpat-`, `sk-`, `AIza`, `AKIA`, `xox[baprs]-`, and private key blocks. Only `plain_key` on explicit API key issuance tools is preserved.
- **FinOps pre-flight & circuit breaker:** `crm_agent_swarm` (`append_event` with `usage`) automatically pauses the run when `cost_usd >= budget_limit_usd` and fails closed with `SWARM_BUDGET_EXHAUSTED` on subsequent metered events.
- **Queue dependencies & quarantine:** `crm_agent_queue` (`peek` / `claim_next`) skips tasks blocked by open `task_relations_v2` (`blocks`) or `task_dependencies` rows and quarantines tasks with `agent_reassignment_count >= 3`.
- **Concurrency retry jitter:** `CONCURRENCY_LIMITED` responses include randomized `retry_after_ms` (`+10%..+35%`) to avoid synchronized retries.
- **Change digest cursor:** `crm_whats_changed` redacts comment excerpts and returns an opaque `next_cursor`.
