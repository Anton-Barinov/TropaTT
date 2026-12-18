# Roadmap

This roadmap describes public preview priorities. It does not promise dates.

Status labels:

- **Planned** — intended direction.
- **In progress** — active work.
- **Needs feedback** — requires real user or contributor input.
- **Done** — already available in the public preview.

## Public Preview Hardening

- **In progress:** improve installation, first-run reliability, and public documentation.
- **Needs feedback:** collect reports from shared hosting, VPS, local host, and office/home server deployments.
- **Done:** release tags (`v0.2.0.x`) are published as GitHub Releases with upgrade notes, and the update server serves the latest `main` build to installed copies.

## Installer And Deployment

- **Done:** browser-based installer for PHP/MySQL deployments.
- **Done:** installation troubleshooting, shared-hosting, and upgrade references are published (`INSTALL_TROUBLESHOOTING.md`, `SHARED_HOSTING_GUIDE.md`, `UPDATES.md`).
- **Planned:** deployment checklist for shared hosting and VPS.

## Security And Permissions

- **Done:** RBAC, CSRF-aware web flows, Bearer API access, file quarantine concepts, and admin/security surfaces.
- **Done:** strict optimistic concurrency (`row_version` / `expected_row_version` / `If-Match`) across versioned REST and MCP mutations with structured `409 ROW_VERSION_CONFLICT` responses, plus API-key precondition enforcement.
- **Done:** workspace/owner isolation for agent memory and structured experience episodes, moderated project lessons, custom MCP playbooks, scope-restricted OAuth 2.1 for MCP, A2A Agent Card discovery, human approvals for destructive MCP actions, and secret-free MCP audit logs.
- **Done:** public security policy with reporting, response process and responsible-disclosure rules (`SECURITY.md`).
- **In progress:** more public security hardening notes and permission review checklists.

## API And OpenAPI Compatibility

- **Done:** [REST API](docs_api/api_en.md) and generated OpenAPI documentation. The reference separates route records, method/route pairs and documented operations.
- **Done:** [OpenAPI CI](.github/workflows/openapi-ci.yml) checks the generated specification against the route registry with explicit exclusions.
- **Done:** agent-native API surface — self-scoped experience episodes (`/api/v1/agent-experience`), durable asynchronous agent runs (`/api/v1/agent-runs`), moderated project lessons (`/api/v1/projects/{project_public_id}/lessons`, `/api/v1/project-lessons/{public_id}`), custom MCP playbooks with version history and restore (`/api/v1/admin/agent-playbooks`), OAuth 2.1 metadata and A2A Agent Card endpoints.
- [Compatibility and deprecation policy](docs_api/compatibility.md) covers REST v1 and MCP. CI compares generated operation inventories, permission metadata and schema signatures.

## Tests And CI

- **Done:** custom test runner and integration test workflow in maintainer environment.
- **Done:** [Public checks](CONTRIBUTING.md#public-ci-checks) cover PHP syntax, access control, financial fields, MCP mutation and concurrency contracts, RBAC route/tool registry, OAuth 2.1 PKCE/token/refresh/revocation, migration and installer snapshot contracts, MySQL 8 installation/migration/API fixture smoke test, MCP catalog load benchmark, OpenAPI consistency and web frontend unit tests. Frontend npm scripts report a skip when their test files are absent.
- **Needs feedback:** which checks contributors can realistically run on shared hosting and local setups.

## Documentation

- **Done:** trilingual README (English / Русский / 中文), support guide, contribution guide, security policy, changelog and roadmap are published; current metrics and agent-native capabilities are kept in sync with the codebase.
- **Done:** API reference (`docs_api/`) and MCP reference (`docs_mcp/`) are published in EN/RU/ZH, covering structured experience, project lessons, custom playbooks, OAuth 2.1, Agent Card and strict optimistic concurrency.
- **Done:** installation troubleshooting, shared-hosting guide and self-update reference are published; the browser installer covers first-run setup.
- **Needs feedback:** examples for freelancers, agencies, service companies, and B2B teams.

## Contributor Experience

- **Done:** issue templates and pull request template.
- **In progress:** clarify code ownership areas and security-sensitive review expectations.
- **Planned:** small first issues after public preview feedback.

## AI Workflows And Agent Native Primitives

- **Done:** AI-assisted workflows including idea analysis, plans, summaries, risk review, and semantic search.
- **Done:** structured transferable agent experience (`crm_agent_experience`), moderated project team lessons (`crm_project_lesson`), workspace custom MCP playbooks with version history, five built-in engineering prompts, modern `2026-07-28` + legacy MCP protocols, OAuth 2.1, and A2A Agent Card discovery.
- **Done:** durable asynchronous multi-step agent runs (`crm_agent_run`, `/api/v1/agent-runs`) with encrypted step arguments/results, bounded cron workers, retries/backoff, cancellation and human approval gates; MCP observability dashboard, bounded JSON/CSV telemetry export and catalog/database benchmarks.
- **Done:** knowledge lifecycle — immutable playbook versions with diffs and restore, duplicate detection and merge, and decay/freshness/quality metrics for experience episodes and project lessons.
- **In progress:** safer previews, clearer permissions, and better admin configuration guidance.
- **Needs feedback:** real-world prompts and workflow examples from non-developer users.

## UI And Accessibility

- **In progress:** visual consistency and practical usability across CRM pages.
- **Planned:** accessibility review, keyboard navigation improvements, and clearer empty states.
- **Needs feedback:** screenshots and reports from different browsers and screen sizes.
