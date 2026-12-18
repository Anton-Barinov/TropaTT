# Contributing To TropaTT

Thank you for considering a contribution to TropaTT.

TropaTT is a self-hosted PHP/MySQL work platform that combines CRM, task management, project tracking, Kanban, Gantt, calendar, team chat, automation, REST API, installer flows, and AI-assisted workflows.

## Contributor and agent workflow

The owner's private agent pipeline and access materials are intentionally absent from GitHub. Public clones do not include or authorize that private workflow. Contributors should follow this guide and the public security policy.

Use only repository documentation that is available to contributors. Never include credentials, private customer data, or owner-only operational details in a contribution.

## Requirements

- PHP 8.1+
- MySQL
- Web server capable of running PHP
- Writable configuration and storage directories for local installation
- Browser for web UI checks

## Project Layout

- `upload/` — the application package copied to the web root:
  - `upload/api/` — API core, controllers, services, repositories, config, migrations, scripts.
  - `upload/web/` — web UI, installer, page controllers, templates, CSS, JavaScript modules.
  - `upload/modules/` — optional business modules (empty in the stock install apart from `.htaccess`).
- `docs_api/`, `docs_mcp/`, `docs_modules/` — public REST API, MCP and module references (EN/RU/ZH).
- `README.md`, `SECURITY.md`, `CHANGELOG.md`, `ROADMAP.md` and the other root guides — public project documentation.
- `.github/` — public issue and pull request templates and CI workflows.

The install package contains the application files needed to run TropaTT. Runtime data and local configuration are managed separately by each installation. Do not commit `.env`, `*.local.php`, cookies, keys, dumps, runtime storage or private maintainer instructions.

## Local Setup Overview

1. Clone the repository.
2. Create an empty MySQL database.
3. Set the document root to `upload/`. Keep configuration and runtime storage inaccessible to web clients. See the [hosting guide](SHARED_HOSTING_GUIDE.md).
4. Open `/web/install.php` in a browser.
5. Complete the browser installer.
6. Log in with the administrator account created during installation.

## Finding the code

| Change | Entry point | Follow through to |
|---|---|---|
| Page | [Web routes](upload/web/config/routes.php) | Controller render call, `upload/web/view/template/` and [browser client](upload/web/assets/js/api.js) |
| REST operation | [Method and route pattern](upload/api/config/routes.php) | [Application dispatch](upload/api/system/library/app.php), controller, service, repository and access checks |
| MCP operation | [Tool controller](upload/api/controller/mcp/McpController.php) | [Tool permissions](upload/api/config/mcp_permissions.php), [action permissions](upload/api/config/mcp_mega_action_permissions.php), [mutation contract](upload/api/config/mcp_mutation_contract.php) and service |
| Database change | [Migration list](upload/api/system/library/database/migration/MigrationManager.php) | New migration key, [installer snapshot](upload/web/install/mysql-schema.snapshot.sql) and an upgrade from an existing database |
| Extension | [Module guide](MODULE_DEVELOPMENT.md) | [Examples](docs_modules/examples/modules/) and [module runtime](upload/api/system/library/module/) |

For a task update, compare `TaskController::update` with `McpController::crmUpdateTask`. Test one permitted change, an inaccessible task and a stale version. Check both the response and the state after the request.

## Coding Style

- Prefer clear PHP 8.1-compatible code.
- Follow the existing controller, service, repository, and response patterns.
- Keep API responses compatible with the existing JSON envelope.
- Keep web UI behavior in existing vanilla JavaScript modules unless a change clearly requires otherwise.
- Avoid introducing external dependencies unless there is a strong reason and the maintainer agrees first.
- Keep changes focused. Do not mix unrelated refactors with feature or bug fixes.

## Security Expectations

Every contribution should consider:

- input validation;
- authentication and authorization;
- CSRF requirements for web flows;
- Bearer-token API access rules;
- RBAC and permission checks;
- file upload and download permissions;
- sensitive data in logs and error messages;
- AI provider keys and server-side AI request handling;
- webhooks and external HTTP calls;
- installer behavior and environment configuration;
- MCP tools, OAuth 2.1 scopes/redirect URIs, A2A Agent Card metadata, workspace/owner isolation for memory and experience, moderation of project lessons, custom MCP playbooks and untrusted CRM content;
- optimistic concurrency: versioned updates must keep `row_version` / `If-Match` enforcement and return structured conflicts instead of silently overwriting changes.

## Running Checks

Useful checks depend on the area changed. Public clones always contain these:

```bash
php -l path/to/file.php
php upload/api/scripts/generate_openapi.php
php upload/api/scripts/api_coverage_check.php
php upload/api/scripts/benchmark_mcp_catalog.php --iterations=5 --max-avg-ms=2000
php upload/api/scripts/rbac_contract_check.php
php upload/api/scripts/mcp_mutation_contract_check.php
php upload/api/scripts/migration_contract_check.php
```

Use a **disposable empty MySQL database** for `ci_mysql_smoke.php`. The script imports tables and writes fixtures. The [PHP workflow](.github/workflows/php-ci.yml) shows the required environment variables. Keep credentials outside shell history and Git.

The public CI workflows are the source of truth for automated checks available to contributors. If you run additional local checks, include their commands and results in your contribution notes.

## Documentation

Update public documentation when behavior changes — including the trilingual `README.md` when product capabilities, metrics or setup steps change, plus `docs_api/api_{en,ru,zh}.md` for REST changes and `docs_mcp/mcp_{en,ru,zh}.md` for MCP tools, prompts, resources or concurrency contracts. Keep `CHANGELOG.md` up to date. For API route changes, also check OpenAPI compatibility and generated documentation expectations.

### Public CI checks

- `php upload/api/scripts/generate_openapi.php` writes a generated copy for the coverage check at `upload/api/docs/openapi/openapi.v1.json`.
- `php upload/api/scripts/api_coverage_check.php` compares every normal route/method with the generated OpenAPI paths. The check excludes installation and internal routes and any explicit `openapi=false` entries.
- `php upload/api/scripts/external_users_security_check.php` and `php upload/api/scripts/finance_fields_security_check.php` guard the client-portal allowlist and financial-field disclosure contracts.
- `php upload/api/scripts/mcp_mutation_contract_check.php` enforces the public MCP mutation contract: every update/move/edit tool must be concurrency-guarded with `row_version`/`If-Match` or explicitly documented as a non-versioned mutation; outbound/export approvals, root MCP deny default, mandatory preconditions and mega-tool action registries are verified as well.
- `php upload/api/scripts/rbac_contract_check.php` verifies every REST route maps to an existing controller action and declares permissions or an explicit `authz_note`, and that MCP permissions, toolsets and mega-action registries are fail-closed and in sync.
- `php upload/api/scripts/oauth_contract_check.php` exercises OAuth 2.1 discovery, public PKCE S256 registration, redirect/resource/scope validation, hashed single-use codes/tokens, never-root scope-restricted tokens, rotation and revocation on SQLite in memory.
- `php upload/api/scripts/migration_contract_check.php` verifies migration-key uniqueness, installer-snapshot seed parity and `row_version` columns without a database.
- `php upload/api/scripts/benchmark_mcp_catalog.php` measures the dependency-free MCP catalog build/toolset filtering/`tools/list` paging; `php upload/api/scripts/benchmark_db.php` runs read-only representative indexed queries against the configured database (missing tables are skipped) without writing data.
- `php upload/api/scripts/ci_mysql_smoke.php` imports the installer MySQL snapshot, verifies zero pending migrations, replays an idempotent migration, checks core tables and extended `row_version` columns and exercises synthetic authenticated API/knowledge fixtures against MySQL. Set `DB_CONNECTION`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, and `DB_PASSWORD` in the environment; never commit credentials.

The corresponding workflows are `.github/workflows/php-ci.yml` and `.github/workflows/openapi-ci.yml`. Keep the generated JSON out of commits. Both REST and MCP build the specification via [OpenApiSpec::build](upload/api/system/library/support/OpenApiSpec.php). The [web workflow](.github/workflows/web-tests-ci.yml) invokes npm scripts that print `SKIP` when test files are absent. A skipped script provides no frontend test coverage.

## Pull Request Checklist

- [ ] Author copyright notices and attribution kept intact (nothing removed from `LICENSE`, `README.md`, source headers, manifests or release notes).
- [ ] No secrets committed.
- [ ] Input validation checked.
- [ ] Authorization checked.
- [ ] CSRF/auth requirements checked.
- [ ] Migration impact reviewed.
- [ ] API compatibility reviewed.
- [ ] OpenAPI/docs updated if needed.
- [ ] Tests added or updated when practical.
- [ ] Installer impact checked if relevant.
- [ ] No raw sensitive data in logs/errors.
- [ ] AI provider keys are never exposed to the browser.
- [ ] Screenshots added for meaningful UI changes.

## Copyright And Attribution

**Copyright © 2026 Anton Barinov.**

TropaTT is licensed under the [GNU AGPL-3.0](LICENSE).

Removing, hiding, altering or renaming the author's copyright notices and attribution is **prohibited**, in this repository and in every fork, package or deployment derived from it:

- the `LICENSE` text and any copyright line attached to it;
- the author credit in `README.md` («Who built this» / «Кто сделал» / «谁做的») and the `Copyright © Anton Barinov` notice in documentation, release notes and package manifests;
- copyright and author headers inside source files, module manifests and installer output;
- the author's name, project name and attribution strings rendered by the UI or printed by the CLI.

Adding your own copyright line to files you authored is welcome; removing or rewriting someone else's attribution is not. Derivative works must not imply that the original author endorses or supports them. Pull requests that strip these notices are rejected.

Questions about attribution in a specific context: open an issue before publishing.

## Changes That Require Extra Care

- database schema and migrations;
- installer lock files and `.env` generation;
- authentication, sessions, CSRF, Bearer tokens;
- roles, permissions, and admin impersonation;
- file uploads, storage, quarantine, and downloads;
- webhooks and outbound HTTP;
- AI provider configuration and prompt context;
- generated OpenAPI documentation;
- chat message delivery and attachment access;
- notification delivery and push subscriptions.

## Proposing Features

Open a feature request with:

- problem being solved;
- target users;
- affected pages or API routes;
- security or permission implications;
- migration or installer impact;
- suggested UI/API behavior.

## Reporting Bugs

Use the bug report template and include:

- version or commit;
- deployment type;
- PHP/MySQL/web server versions;
- browser;
- steps to reproduce;
- expected and actual behavior;
- sanitized logs and screenshots if relevant.

## Reviewing integration changes

Follow the [compatibility policy](docs_api/compatibility.md). Review changes to both generated registries, including aliases and action permissions. Run `php upload/api/scripts/scoped_write_check.php` and `php upload/api/scripts/interface_contract_check.php` on a clean checkout with PDO SQLite.
