# TropaTT Updates

TropaTT updates itself from the admin panel — no SSH, no Composer, and no manual
file replacement. The system has two parts:

1. **Update server** (`update.tropatt.com`) — pre-builds ready, signed update
   packages from the GitHub repository on a cron schedule.
2. **Updater inside the CRM** (`updater/`) — downloads the package, verifies the
   signature, runs a safety preflight, creates a backup, applies files and
   database migrations, and can roll back from that backup.

The user-facing page is **Admin → System Updates**
(`web/index.php?route=admin-updates`).

---

## How it works (overview)

```text
GitHub (Anton-Barinov/TropaTT, main branch)
        │  every 10 minutes
        ▼
Update server update.tropatt.com
        │  cron.php run: scan-github → process-builds → publish-channels → cleanup
        │  full and delta archives + signed manifest
        ▼
Your CRM (updater/)
        │  "System Updates" page
        ▼
Check → preflight → download → install → backup → rollback on error
```

---

## Part 1. Update server: building packages

The update server is a separate PHP application deployed at
`update.tropatt.com`. It does not store builds by hand: it mirrors the GitHub
repository and rebuilds packages on cron when new commits appear.

### Cron script

Runs every 10 minutes:

```cron
*/10 * * * * /usr/bin/php /path/to/update-server/bin/cron.php run >> /path/to/update-server/storage/logs/update-center-cron.log 2>&1
```

`bin/cron.php run` runs four commands in sequence:

| Command | What it does |
|---|---|
| `scan-github` | Updates the git mirror (`storage/repos/TropaTT.git`) and finds new commits on `main` that are not in the database yet. |
| `process-builds` | For each new build: plans the changes, builds full and delta archives, and signs the package and manifest. |
| `publish-channels` | Publishes finished builds to the `nightly` and `stable` channels according to channel policy. |
| `cleanup` | Cleans up expired lock files. |

Individual commands can be run manually:

```bash
php bin/cron.php scan-github
php bin/cron.php process-builds
php bin/cron.php publish-channels
php bin/cron.php build-status                 # show all builds as JSON
php bin/cron.php reset-locks                  # reset expired locks
php bin/cron.php rebuild --sha=<sha>          # rebuild a specific build
php bin/cron.php rebuild-store [--force]      # recovery: rebuild the build registry from the packages on disk
php bin/cron.php bootstrap-build --sha=<sha> [--from=<sha>]   # first build from a base commit
```

### What is stored

- `storage/repos/TropaTT.git` — mirror of the GitHub repository
- `storage/worktrees` — working copies for building a specific commit
- `storage/packages` + `packages/` — built archives
- `storage/manifests` — signed manifests
- `storage/logs` — cron script logs
- MySQL database — tables: commits, builds, packages, channels

### Product configuration

`app/Config/products.php` describes the products served by the update
server. Every core product exists in two stream variants with the same
repository and the same channels:

- `tropatt-core` — built from `main` (production)
- `tropatt-core-dev` — built from `develop` (test stands only)

Per product:

- `repository_url` — the GitHub repository
- `branch` — the branch the stream is built from
- `base_version` — the base version number
- `version_file` — the version file inside the repository (`upload/VERSION`)
- `channels` — `nightly`, `stable`, `hotfix`
- `core_paths` — which paths go into the update package (`api/**`, `web/**`,
  `modules/**`, `updater/**`, `index.php`, `favicon.ico`, docs, ...): modules
  **and the updater itself** ship together with the core update, so every
  installation receives module files and updater fixes through normal updates
- `excluded_paths` / `forbidden_paths` — what is never included (`.env`,
  `storage/**`, `storage_api/**`, local configs, etc.)

**Stream selection.** The server picks the stream by the requesting
installation's domain (`installation_domain` query parameter, sent by the
CRM on every update-center request): any `*.tropatt.com` domain is served
from `tropatt-core-dev`, every other domain from `tropatt-core`. Requests
without an `installation_domain` (very old updaters, plain HTTP clients)
are treated as **unknown domain and served from `tropatt-core` (main)** —
the update server's own hostname must never be mistaken for a test stand,
and production installations must never receive unreviewed develop code.

### Channels and publishing policy

| Channel | Build policy | Max risk for auto-publish | Auto-publish |
|---|---|---|---|
| `nightly` | `each_commit` — a build for every commit | `high` | yes |
| `stable` | `head_batch` — a build for the current branch head | `medium` | yes |
| `hotfix` | `manual` — manual only | `high` | no |

The CRM uses the **`stable`** channel by default (configurable via the
`TROPATT_UPDATE_CHANNEL` variable in `api/.env`).

Changes to the updater itself (`updater/**`) are rated **`high`** risk (like
security-sensitive code), so they are never auto-published to `stable`: they
reach `nightly` automatically and must be published to `stable` manually
after review (see "Building and shipping updates"). This keeps a human gate
on the component that applies updates, while the packages themselves still
carry updater fixes so installed CRMs self-update their updater.

### How a package is built

1. `BuildFactory` creates a build record (`queued`) and estimates the risk from
   the list of changed files (`BuildRiskAnalyzer`).
2. `BuildProcessor` processes each `queued` build:
   - verifies or creates the RSA signing key pair;
   - creates a worktree for the target commit;
   - builds a **full archive** (`tropatt-core-<build>.zip`, the complete file
     set) and a **delta archive** (`tropatt-core-<from>--<build>.zip`, only the
     files changed between builds);
   - computes the SHA-256 of each file and of the whole archive;
   - signs the archive SHA-256 and the manifest contents with the private key;
   - saves the manifest (add/modify/delete/rename + signature).
3. `BuildPublisher` publishes the build to a channel according to channel
   policy.

Important: **the manifest and the package are signed** with the update server's
private key. The client CRM verifies the signature with the public key
(`updater/keys/update_public.pem`) before changing any files.

### Update server API

`/api/v1/...`:

- `products/{product}` — product information
- `products/{product}/channels/{channel}` — a channel and its builds
- `products/{product}/update-plan?current_build=...` — the update plan (is
  there a newer build, which package is recommended)
- `products/{product}/changes` — the list of changes between versions
- `manifests/{product}/{from}/{to}` — delta manifest
- `manifests/{product}/full/{to}` — full manifest
- `products/{product}/public-key` — the public key for signature verification

---

## Part 2. The user update flow

### Where the page is

**Admin → System Updates** (`web/index.php?route=admin-updates`).

Access: root/admin with the settings-management permission only (otherwise 403).

### Step 1 — "Check for updates"

The CRM requests an update plan from the update server: `current_build` →
`target_build`, the recommended package, the risk level, and the change list.
The page shows KPIs:

- **Current version** — the installed build (for example `20260731.002`)
- **Available version** — the target build (for example `20260731.005`) or
  `latest`
- **What will be downloaded** — the package type (FULL / DELTA) and its size
- **Risk level** — low / medium / high / critical

Build numbers (`YYYYMMDD.NNN`) are counted **independently per stream**, so
`main` and `develop` can contain the same build number with different
commits. To avoid ambiguity the page labels every plan with its **stream**
(`main` / `develop`) and the target commit **SHA**, and shows the installed
product next to the current build. An installation whose stored product is
`tropatt-core-dev` on a production (non-`*.tropatt.com`) domain gets a clear
warning that it was bootstrapped from the develop stream and that the next
update moves it to the stable stream.

### Step 2 — "Check safety" (preflight)

A read-only safety check: **CRM files are not modified**. By default the local
API runs the updater directly inside the same PHP process, without an HTTP
request to its own public domain. This matters on shared hosting: a reverse
proxy, WAF, DNS hairpin, NAT loopback, or a single PHP worker can block an
internal request to `https://your-domain/updater/` even when the site opens
normally from outside.

A public HTTP(S) call is kept only as a fallback for old or non-standard
installations where `updater/src/` is unavailable. Never disable TLS
verification or hard-code `127.0.0.1`.

The check covers:

- the update server is reachable;
- the manifest signature and the package signature (cryptographically);
- the package URL is reachable and the size matches;
- the PHP `zip` and `openssl` extensions are present;
- write permissions for `api/`, `web/`, `storage_api/`;
- no forbidden paths in the package (zip-slip, `.env`, etc.);
- enough free disk space;
- no active update lock.

Only after **all** checks pass (14/14) can you proceed.

### Step 3 — "Prepare archive" (download)

The CRM downloads the recommended package into a temporary folder
(`storage_api/updates/packages/`) and unpacks it into staging
(`storage_api/updates/staging/`). **Working CRM files are still untouched** —
this is only preparation.

### Step 4 — "Install update" (apply)

Before installing, the CRM asks for confirmation (type `APPLY`). The process:

1. **Maintenance mode** is enabled — the site is temporarily unavailable.
2. A **backup** is created of all files that will be changed or deleted
   (`storage_api/updates/backups/`).
3. The package files are applied (add / modify / delete).
4. Health check.
5. **Database migrations** are applied (if the package includes new migrations).
6. The local `installed-core.json` is updated — the new build becomes current.
7. Maintenance mode is disabled. The CRM is live again.

The page shows the install result: job ID, number of updated files, backup ID,
migration status, and the installed build.

### How interruptions are handled (resume + auto-continue)

An update runs as a **step machine**: each phase (file backup, file apply,
health check, DB backup, migrations, finalization) is split into many short
HTTP requests — by default **~20 seconds of work per request**
(`steps.max_seconds_per_request` in `api/config/update.php`). This fits the
limits of even the most modest shared hosting (nginx `proxy_read_timeout`,
Apache `Timeout`, PHP-FPM `request_terminate_timeout`).

- Progress is persisted to disk between steps (`storage_api/updates/jobs/`).
- If the browser is closed or the request is interrupted, the next run of the
  same update **continues from the saved point** instead of starting over.
- If the package is already downloaded and unpacked (job state
  `staging_ready`), the "Install update" button **jumps straight to apply**
  without re-running preflight/download from scratch. This is critical for
  hosting behind tricky proxies/WAFs: a re-run preflight could hang and leave
  the update stuck in `staging_ready` forever.
- Every updater request has an explicit client timeout (90 s per step, 300 s
  for archive download). If a proxy/WAF drops the connection or the request
  hangs, the page **automatically retries the same step** (up to 3 attempts
  with a pause) — the job is resumable, so a retry continues the saved progress
  instead of breaking the update.
- A one-time updater token (10-minute TTL) is **automatically renewed on every
  step** (sliding window); if it expires, the page obtains a new one via the
  `session` endpoint and continues the same job — up to 3 attempts. The
  "Updater token is invalid or expired" error after an interruption no longer
  needs manual action: just press "Install update" again and it continues.

### Step 5 — "Restore from backup" (rollback)

If something goes wrong after install (errors, instability), the **"Restore
from backup"** button is available (confirmation: type `ROLLBACK`). Process:

1. Maintenance mode is enabled.
2. Files are restored from the latest backup.
3. Health check.
4. `installed-core.json` is returned to the previous build.
5. Maintenance mode is disabled.

Rollback works only if a backup exists (`can_rollback: true`). After a rollback
you can try the update again.

### Process security

- The package and manifest are **signed** — the CRM verifies the signature
  before applying.
- **Protected paths** (`storage/**`, `storage_api/**`, `uploads/**`,
  `backups/**`, `logs/**`, `cache/**`, `.env`, `api/config/*.local.php`, ...)
  are never modified by the package.
- **Modules** (`modules/**`) ship together with the update: module files are
  added and updated from the package but are not deleted while the module still
  exists in the product (deletion goes only by the file list from the manifest;
  local modules that are not in the product are not touched). After install,
  new modules appear on **Admin → Modules** with the «Обнаружен» (Discovered)
  status — you just need to activate them.
- **Apply / rollback** require a one-time updater token, which the CRM obtains
  via a separate request (the `session` API endpoint).
- **Preflight / download** are **rate-limited** per client IP (default: 20
  requests per 5 minutes, then a 15-minute block with a 429 response and a
  `Retry-After` header). A normal update flow makes 2–3 requests, so the limit
  never gets in the way.
- Limit settings live in `api/config/update.php` (`rate_limits`).

### Deployment and verification exclusion

The updater uses a nonblocking PHP `flock` on
`storage_api/release-coordinator/installation-release.lock` while executing
`apply`, `resume`, `rollback`, or `force-unlock`. Authenticated rescue actions
that remove maintenance mode or the updater job lock use the same guard.
Installed API and web front-controller requests hold a shared lock on this
same inode until request shutdown. An updater or release supervisor takes the
exclusive lock; it waits for existing PHP requests and guarded workers to
finish, then rejects new requests before application code runs. A busy API
request receives HTTP 503 with `DEPLOYMENT_BUSY` and `Retry-After`; web requests
receive a short retry page. If lock storage or permissions are unavailable,
requests fail closed with `DEPLOYMENT_GUARD_UNAVAILABLE`; they do not continue
without the fence. An unconfigured fresh install does not require the release
lock. Recovery actions preserve their files when ownership is busy, while
read-only updater status remains available outside an exclusive transition.

The directory is private (0700), and each lock file is private (0600). The
deployment supervisor must run as the installation's PHP/hosting user and hold
the installation mutex only for bounded mutation windows. It separately holds
a host-wide release lock for the complete deploy and live-QA transaction using
the persistent CLI helper `upload/updater/bin/release_host_guard.php` and
`storage_api/release-coordinator/host-release.lock`. The helper has a bounded
JSON-lines protocol (`ping`/`release`), is not an HTTP endpoint, and requires
the supervisor to verify the handshake, monitor process liveness, and treat
EOF or a lost pipe as lease loss. This needs no daemon or external lock service
on shared hosting. An unsupported or unsafe filesystem/permission setup fails
closed; correct ownership rather than widening access. Neither lock inode may
be removed, replaced, or cleared based on its age: the operating system
releases ownership when the holding process terminates.

This guard only excludes writers that use it. A standalone file copy, manual
FTP upload, or older deployment script can bypass it. Operational release
instructions must bring every deployment path under the same supervisor and
verify the deployed commit and file checksums before and after QA. This is
separate from the updater's persistent job lock and does not replace job
ownership or resumable update checks.

CLI background writers (`scheduler.php`, `idea_analysis_worker.php`,
`ai_cron.php`, `cron_push.php`, and `jobs_worker_run.php`) hold a shared lock
on that inode for their complete pass. Shared requests and workers can run
concurrently; an exclusive deployment/update waits for them to drain and
cannot overlap them. New workers skip before authentication, database access,
or provider calls when maintenance is active or the exclusive lock is held.
Invalid lock permissions cause a failure rather than an unguarded run. Run
cron and the deployment supervisor as the installation's hosting/PHP user.
The guard must be deployed before relying on it to drain old workers: an
already-running older process does not retroactively acquire it.

The release supervisor marks its owned maintenance flag with reason
`deployment_pipeline`. While that reason is active, the API permits only
read-only authentication/version/update-status routes needed for status and
recovery pages; it blocks login, telemetry, notifications and every other
application route, including writes between bounded backup or migration
steps. The web front controller permits only GET requests for the login and
admin-updates pages. If the supervisor stops mid-release, leave maintenance
enabled and resume/reconcile from its durable run state; never clear this flag
or restore the snapshot merely because a process or lease expired. Emergency
recovery uses the existing protected updater rescue flow and its installation
recovery key.

The jobs CLI is standalone and uses the normal authenticated REST dispatcher
in-process, without a loopback HTTP request or a private test bootstrap. Set
`CRM_JOBS_CRON_BEARER_TOKEN` in the hosting user's private environment, then
run `php api/scripts/jobs_worker_run.php --limit=20`. Optionally set
`CRM_JOBS_CRON_ORGANIZATION_PUBLIC_ID` to select a workspace the token can
access. The CLI preserves the API's authentication, RBAC and workspace checks;
it does not automatically apply migrations or provision an administrator.
Do not put tokens in command-line arguments or logs.

Updater maintenance is owned by its `job_id` and `core_update_apply` reason.
Apply/rollback retries preserve the same flag; a different updater job cannot
overwrite or remove it. A malformed or externally owned flag stops the operation
and stays in place for authenticated recovery. Normal finalization and clean
failure cleanup remove only the current job's flag under the installation mutex.
The rescue path remains an explicit authenticated override, not normal cleanup.

Background exclusion is one part of a consistent rollback checkpoint. The
release supervisor must also account for browser/API requests already running
before maintenance and use a verified database snapshot. Do not automatically
restore that snapshot after reopening the installation to new user writes.

### Disaster recovery (recovery key + rescue.php)

If an update is interrupted and the CRM is left in **maintenance mode**, the
normal login is usually unavailable — but the updates page and a rescue script
remain reachable:

- **`/updater/rescue.php`** — the emergency recovery page. It requires a
  **recovery key** to enter.
- The key is generated **at install time** and shown **once** on the final
  installer screen (save it!). Only its hash is stored
  (`storage_api/updates/recovery_key.hash`).
- You can generate a new key on **Admin → System Updates → Disaster recovery →
  "Show recovery key"** — the key is shown once and copied to the clipboard; on
  repeat, a new key is generated.
- The rescue page allows restoring from backup while maintenance mode is held.
  After recovery, maintenance mode is turned off and the CRM works again.

### Hosting requirements

The update system is designed for the **most basic shared hosting**:

- normal local preflight does not require the server to call its own public
  HTTPS address;
- `TROPATT_LOCAL_UPDATER_URL` remains compatible only for the fallback scenario
  and must point to a trusted address of this same installation;
- behind a reverse proxy the scheme is detected via `HTTPS`, `REQUEST_SCHEME`,
  port 443, and only then `X-Forwarded-Proto`, to work correctly in typical
  Docker/Apache/openresty configurations;
- only PHP (8.1+) + MySQL, no shell utilities for the user;
- the whole update is managed from the browser;
- backup and staging live inside the `storage_api/` directory (which must be
  writable);
- **each request is short** (~20 seconds of work by default) — big operations
  are split into steps, so even hosting with hard timeouts (60–300 seconds per
  request) completes updates without interruption;
- no Composer/npm/SSH — the update runs through the browser.

---

## Troubleshooting

| Symptom | Cause / fix |
|---|---|
| **Every** installation reports "no updates" (the page shows "no published build in channel …") | The update server has nothing published in that channel. Most often its build registry was lost — `storage/cache/core_builds.json` truncated to 0 bytes by a failed write (disk full) or a rejected JSON payload; the cron then keeps reporting success because `scan-github` only looks for commits newer than `sources.last_seen_sha` and `publish-channels` has no build to publish. On the update server: `php bin/cron.php rebuild-store --force` (rebuilds the registry from the signed packages on disk), then `php bin/cron.php publish-channels`; verify `products/<product>/channels/<channel>` returns a `latest_build`. Store writes are now atomic, so a failed write can no longer destroy the previous state. |
| "Update server unreachable" | `update.tropatt.com` is down or `TROPATT_UPDATE_CENTER_URL` is misconfigured. Check outbound HTTPS access to the update server. Access to your own public domain is no longer required for normal preflight. |
| "Signature verification failed" | The public key `updater/keys/update_public.pem` does not match the update server's key. |
| 429 RATE_LIMITED | Too many preflight/download requests from one IP. Wait for `Retry-After` (usually up to 15 minutes). |
| Install interrupted mid-way | Do nothing: press "Install update" again — the job and prepared staging are preserved, and the install **continues from the saved state** (auto-resume); the updater token renews automatically if needed. Even if only the archive preparation was interrupted (`staging_ready`), the install button continues apply without re-downloading. |
| "Updater token is invalid or expired" | Heals automatically: the page gets a new token via `session` and continues the same job (up to 3 attempts). If it persists, press the install button again. |
| CRM stuck in maintenance mode | Open `/updater/rescue.php` with the recovery key (see "Disaster recovery") and restore from backup. |
| Recovery key lost | On "System Updates → Disaster recovery" press "Show recovery key" — a new key is generated. |
| Errors after install | Press "Restore from backup" and report the job ID. |
| DB migrations not applied | Migrations sometimes need a manual re-run. The install report shows a "DB migrations" section (applied / not applied + reason). |

---

## Building and shipping updates (for maintainers)

1. Push changes to the GitHub repository. The build number (`20260805.00X`) is
   assigned **automatically** by the update server — you do not need to bump
   `upload/VERSION` on every commit (VERSION stays `1.0.0`; version comparison
   is done by builds).
2. The update server picks up new commits on cron (within ~10 minutes) and
   builds/signs packages.
3. Check the status on the update server: `php bin/cron.php build-status`.
4. Rebuild if needed: `php bin/cron.php rebuild --sha=<sha>`.
5. Ready packages appear in the `stable` channel automatically if the build risk
   is ≤ `medium`.
6. If a build is rated **high-risk** (for example, `web/install.php` or
   sensitive components were touched), it is **not** auto-published to
   `stable` — it goes to `nightly`. To release it to `stable` after review, run
   on the update server:

   ```bash
   php bin/cron.php publish --build=<build> --channel=stable
   ```

   For example: `php bin/cron.php publish --build=20260805.010 --channel=stable`.

> **Updater changes travel with the core update.** `updater/**` is part of
> `core_paths`, so any commit that changes the updater (for example the rate
> limiter, `RequestRateLimiter` in `UpdaterKernel.php`) is packaged into the
> next build of the stream. A build that touches `updater/**` is rated `high`
> and therefore reaches `stable` only after manual publish (see above).

### Client-side stream guard

The CRM never applies a package resolved to a stream other than the one it is
configured for. The updater compares the plan's `stream`/`product` with its
configured product: on a production (non-`*.tropatt.com`) domain, or when the
domain is unknown, a develop-stream (`tropatt-core-dev`) plan is rejected
with a `STREAM_MISMATCH` error before anything is downloaded or applied.
`*.tropatt.com` test stands are the only place where the develop stream is
legitimate. This is the client-side counterpart of the server's stream
selection: even a misrouted request (an old updater without
`installation_domain`, a stale stored product, or a misconfigured center)
cannot install unreviewed develop code on a production installation.
