# REST v1 and MCP compatibility

[HTTP operations](contracts.md) · [MCP tools and actions](../docs_mcp/contracts.md) · [Public checks](../CONTRIBUTING.md#public-ci-checks)

## Changes and deprecation

Within REST `/api/v1` and an existing MCP tool or action name, preserve required inputs, field meanings, response types and error codes. Clients should tolerate new optional fields, tools and response properties. Treat a new required input, a removed action, a narrowed input enum or a changed unit as breaking. Introduce a parallel versioned route or new tool/action name first. The MCP transport version does not version business operations.

Announce the replacement, migration example, affected permissions, first deprecated release and earliest removal date in the changelog and language references. Keep both versions through at least two subsequent stable releases and 90 days, whichever ends later. Mark deprecated OpenAPI operations with `deprecated: true` and name the replacement in MCP descriptions. Security and data integrity fixes may tighten access, preconditions or approval immediately. Document the exception in the release notes. The new version and approval requirements are such a change.

## Upgrading clients

1. Reconnect and refresh `tools/list`. Use `focus` for short task sessions. Use `core` or a domain profile to discover other operations. Profiles filter discovery only. Permissions and object checks control execution.
2. Read the record in the active workspace. On guarded writes send its positive `row_version`, `expected_row_version` or `If-Match: "3"` for version 3. Use the specific field shown by locally checked actions. A missing required precondition returns 428. Resolve conflicting inputs before retrying. On 409 read again, compare intended edits and request a new approval for a changed version. Never replace a stale version automatically.
3. For MCP actions marked for approval, preview with `dry_run=true`, obtain independent approval through the existing approval workflow, and call with `approval_public_id`. A confirmed call is bound to the reviewed arguments. The ordinary MCP Tasks shortcut stays synchronous for policy-guarded calls. Use a durable run for a sequence that must wait for a reviewer.
4. An unmarked delete or archive has no common version requirement. Verify identity, workspace and latest state before acting. Reorders and bulk commands may affect multiple rows. Do not infer a single-row lock from an approval, idempotency key or version in a read response.

## Deployment and limits

The web installer writes `CRM_AGENT_PROFILE=agent-hardened`. Existing sites can opt in after checking `GET /api/v1/health/agent-config` with administrative access. Issue scoped keys first. The profile rejects unrestricted API credentials, disallows root MCP even with the legacy override, disables module MCP tools and offers `read_only`, `intake_writer` and `knowledge_author` presets. Review explicit scopes separately. A manage permission can still cover many records. Modules run inside PHP. Install only trusted code. MCP approvals do not control unrelated REST endpoints or the client’s own network access.

In this profile a new or edited custom playbook is disabled. A second administrator reviews the diff and enables the unchanged draft using its current version. Restoring different content also produces a draft. Disable outdated material. The scanner rejects common credential patterns in playbook fields and change notes. It cannot certify instructions as safe. Treat imported text, past episodes and external prompts as untrusted. Existing enabled playbooks should be reviewed when switching profiles.

The client supplies at most 20 ordered steps to `crm_agent_run`. Cron advances the run. A worker time budget is checked between operations and cannot interrupt a slow provider call. Start with one worker, watch queue age and conflicts, and measure latency on the actual host before increasing concurrency. For API credentials keep the original credential and scopes to read run details. Role loss, client deactivation or token expiry can prevent deferred execution.

Download rolling gauges from `GET /api/v1/ops/agent-observability/export?format=prometheus&hours=24` or select `format=otlp` for an OTLP JSON metrics payload. Use `section=all` and 1–168 hours. Authentication and dashboard permissions apply. With the query router use `/api/index.php?route=api/v1/ops/agent-observability/export&format=prometheus`. These are aggregate snapshots with availability indicators. There is no push collector, trace exporter or per-person metric label. Cost is an estimate.

## Reproducing the contract

Run `php upload/api/scripts/interface_contract_check.php`. To update the references after an intentional change use `--write` and inspect the resulting diff. The generator checks handler presence, common version guards, permissions, action sets, approval controls and built-in prompt cases. It fingerprints schema metadata. A matching signature cannot prove SQL isolation or the quality of a model decision. Add behavioral cases to `scoped_write_check.php` and run the MySQL smoke check on a disposable database.
