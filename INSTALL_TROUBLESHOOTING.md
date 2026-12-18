# Installation Troubleshooting

This page helps you resolve the most common installation failures when setting up TropaTT on your own server.

> **Before you start:** Make sure your environment meets the [requirements](README.md#getting-started): PHP 8.1+, MySQL 8.0+ or MariaDB 10.4+, writable `api/` configuration and `storage_api/` directories.

> **Version checks:** The browser installer checks PHP `>= 8.1`, required extensions and writable paths, but it does **not** check the MySQL/MariaDB server version. Verify the database version in your hosting panel before installing.

---

## Database connection errors

### "Could not connect to database" or "Access denied for user"

**Symptoms:** The installer stops at the database step with a connection error. Your hosting panel shows the database exists.

**Likely causes and fixes:**

1. **Wrong credentials** — Double-check the MySQL host, port, database name, username, and password. Some hosting panels create databases with a prefix (e.g., `u12345_mydb`).

2. **Remote host blocked** — If MySQL is on a separate server, ensure your web server's IP is allowed. For shared hosting, the database is almost always on `localhost` or `127.0.0.1`.

3. **Port not 3306** — Some hosts use a non-standard MySQL port. Check your hosting panel for the correct port.

4. **User not granted access to the database** — After creating the database, the MySQL user must be granted privileges:
   ```sql
   GRANT ALL PRIVILEGES ON your_database.* TO 'your_user'@'localhost';
   FLUSH PRIVILEGES;
   ```

5. **Database already has tables** — TropaTT needs an empty database for a fresh install. Point it to a new or cleaned database.

### "Table already exists" during installation

**Symptoms:** The installer fails mid-way through schema creation with duplicate table errors.

**Likely cause:** The database is not empty. It may contain tables from a previous installation attempt.

**Fix:** Use a fresh empty database, or clean the existing one:
```sql
DROP DATABASE your_database;
CREATE DATABASE your_database;
```

---

## PHP extension errors

### "PDO extension not found" or "PDO MySQL driver missing"

**Symptoms:** The installer or the login page shows errors about missing PDO or MySQL drivers.

**Required extensions:** TropaTT needs these PHP extensions:
- `pdo` — PDO support
- `pdo_mysql` — MySQL driver for PDO
- `json` — JSON encode/decode
- `mbstring` — Multibyte string functions
- `openssl` — Encryption and secure connections
- `fileinfo` — MIME type detection for file uploads
- `ctype` — Character type checking

**How to enable them:**

- **Shared hosting:** Log into your hosting panel and look for "PHP Extensions", "PHP Settings", or "Select PHP Version". Enable the required extensions.
- **Linux (apt):** `sudo apt install php-mysql php-mbstring php-curl php-xml php-gd`
- **macOS (Homebrew):** `brew install php` (most extensions are bundled)
- **Windows (XAMPP/WAMP):** Uncomment the extensions in `php.ini`:
  ```
  extension=pdo_mysql
  extension=mbstring
  extension=openssl
  extension=fileinfo
  extension=ctype
  ```

### "OpenSSL extension required" error

**Symptoms:** The installer or login shows an error about OpenSSL being missing.

**Fix:** Enable the `openssl` extension in `php.ini` or install it through your hosting panel.

---

## File permission problems

### "Storage directory is not writable" or "Config directory is not writable"

**Symptoms:** The installer reports that `storage_api/` or `api/` directories are not writable.

**Required permissions:** The web server user (e.g., `www-data`, `nobody`, `apache`) needs write access to:
- `storage_api/` — runtime data, sessions, cache, logs, uploads and updates
- `api/` — configuration files and `.install.lock`

`storage/` is covered by the bundled package for the `web/cron.php` lock (`storage/cron_web.lock`), CLI logs and fallback language cache (`storage/cache/`); make it writable if those fallbacks are used.

**Fixes:**

1. Identify the PHP worker account in your hosting panel. The HTTP server and PHP can run as different users.
2. Allow that account to create the configuration and lock files and to write runtime data. On a per-site PHP account, keep private runtime directories accessible only to the owner (0700) and private files at 0600. Keep existing access restrictions in place.
3. If PHP runs under another account, ask the provider for a site-specific group or ACL. Avoid recursive permission changes to application code.

### "Cannot write .env file"

**Symptoms:** The installer completes but logs show "cannot write api/.env".

**Fix:** Check that the `api/` directory is writable and that no security script (like `disable_functions`) blocks `file_put_contents` or similar file operations.

### Update page fails the safety check: "Write permissions" (api_writable / web_writable)

**Symptoms:** Admin → Updates → the safety check reports an error for "Access to API files"
(`api_writable`) and/or "Access to web files" (`web_writable`), so the update never starts.

**Cause:** The web server user cannot write into the `api/` and `web/` directories. This usually
happens after uploading the files manually over FTP: the files are owned by the FTP user, but
PHP runs as a different user (e.g., `www-data`).

**Fixes:**

1. Check the exact paths reported by the updater and confirm you have a current backup.
2. Grant the updater temporary write access only to the required paths. Avoid granting other tenants access to configuration or runtime data.
3. Re-run the safety check, apply the update and restore the usual permissions.

---

## "Internal server error" after login

### 500 error right after successful login

**Symptoms:** You log in successfully, but the dashboard shows a blank page or 500 error.

**Likely causes:**

1. **Not enough PHP memory** — Increase PHP memory limit:
   - Create or edit `php.ini`: `memory_limit = 256M`
   - Or add to `.htaccess` (Apache): `php_value memory_limit 256M`
   - Or create `user.ini` (PHP-FPM): `memory_limit = 256M`

2. **Missing JSON extension** — The dashboard loads data via API calls. Without the `json` extension, API responses fail. Enable `php-json` through your hosting panel.

3. **ModSecurity blocking API requests** — Some shared hosting providers enable ModSecurity rules that block API requests. Ask the provider to review the matched rule and the specific blocked request before making a narrow exception.

### "Unknown column 'is_external'" (or another missing column) — database not migrated

**Symptoms:** Login fails right after you replaced the application files (e.g. you
copied newer files from GitHub over an existing installation) and the error log
shows `SQLSTATE[42S22]: Unknown column 'is_external' in 'field list'`. The same
symptom can appear on any page, not just login.

**Cause:** The code is newer than the database schema. Database migrations run only
when you install the CRM or update it through **Administration → System Updates** —
manually replacing files never applies them, so columns the new code selects (such
as `users.is_external`) are missing.

**Fix — apply pending migrations:**

1. **Via SSH / hosting terminal** (best). From the installation root (the directory
   containing `api/` and `web/`), run:
   ```bash
   php api/scripts/run_migrations.php
   ```
   Migrations are idempotent, so re-running is safe. Useful options:
   `--status` (show applied/pending), `--dry-run` (show what would run), and
   `--limit N` (apply at most N migrations per run if your host cuts long
   requests — repeat until it prints “Database schema is up to date”).

2. **Via cron (no SSH).** Create a one-off cron job in your hosting panel:
   ```cron
   php /full/path/to/api/scripts/run_migrations.php
   ```

3. **Via phpMyAdmin** as a minimal unblock:
   ```sql
   ALTER TABLE users ADD COLUMN is_external TINYINT(1) NOT NULL DEFAULT 0;
   ```
   Full migration through the CLI or **Administration → System Updates** is
   strongly recommended afterwards — the migration list is much larger than one
   column.

After migrations are applied, login works again. Going forward, update the CRM only
through **Administration → System Updates**, which applies both files and database
migrations automatically (and can roll back on failure).

### "Session directory is not writable"

**Symptoms:** Login succeeds but pages reload as if you are not logged in.

**Fix:** Ensure the `storage_api/sessions/` directory exists and is writable:
```bash
mkdir -p storage_api/sessions/
chmod 700 storage_api/sessions/
```

---

## URL rewriting / document root issues

### Only the homepage works; all other URLs show 404

**Symptoms:** `https://yoursite.com/` loads the installer or login page, but all other links give 404 errors.

**Likely cause:** The web server or TropaTT is not configured for clean URLs. For Apache, `mod_rewrite` may be disabled.

**Fixes:**

- **Apache:** Ensure `mod_rewrite` is enabled and `.htaccess` files are allowed:
  ```apache
  # In httpd.conf or virtual host config
  AllowOverride All
  ```

- **Nginx:** Add this to your server block:
  ```nginx
  location / {
      try_files $uri $uri/ /index.php?$query_string;
  }
  ```

- **Built-in PHP server:** TropaTT handles routing automatically:
  ```bash
  php -S localhost:8000 -t .
  ```

### HTTPS redirect loop

**Symptoms:** The browser keeps redirecting between `http://` and `https://`.

**Fix:** Set the correct site URL during installation. If you already installed with the wrong URL, edit `api/.env` and set:
```
SITE_URL=https://yoursite.com
```
Then clear any cache in `storage_api/cache/` (and the fallback language cache in `storage/cache/`, if present).

---

## MCP / API client errors over HTTPS

### `SSL: UNEXPECTED_EOF_WHILE_READING` or "EOF occurred in violation of protocol"

**Symptoms:** An MCP or REST client (agent, integration, test script) intermittently fails with
`URLError(SSLEOFError(8, '[SSL: UNEXPECTED_EOF_WHILE_READING] EOF occurred in violation of protocol'))`,
usually in bursts of a few calls in a row, while other calls in the same minute succeed.

**What it means:** the TLS connection was closed before the server answered. It is a *transport
path* symptom, not a CRM error. There is no HTTP status for it, because no HTTP response was ever
produced.

**How to tell whether the server or the path is at fault** (run these on the machine that sees the error):

1. Check the server's own access log for the failing window. Requests that reached the web server are
   logged there. If the failing calls are **absent** from the access log, they never arrived — the
   connection died in the network path, not in CRM.
2. Compare timings from the client and from the server:
   ```
   curl -s -o /dev/null -w "http=%{http_code} tls=%{time_appconnect}s total=%{time_total}s\n" \
     https://your-crm.example.com/api/index.php?route=api/v1/mcp
   ```
   A client that is several times slower than the server points at a proxy/VPN in between.
3. Check the web server error log for real server-side causes (`upstream prematurely closed connection`,
   `504`, PHP fatals). Those are different problems and must be fixed on the server.

**Most common causes and fixes:**

- **Client-side VPN/proxy/tunnel** (Clash, WireGuard, corporate proxy, anti-virus TLS scanning):
  the tunnel stalls for a few seconds and drops in-flight TLS handshakes. Fix: route the CRM domain
  directly (bypass the proxy) — e.g. add a `DOMAIN-SUFFIX,your-crm.example.com,DIRECT` rule — or add
  retries with backoff to the client.
- **Idle keep-alive connection reuse:** the web server closes idle connections after `keepalive_timeout`
  (often 30–75 s) while the client keeps reusing the pooled socket. Fix: enable connection retry in the
  client (most HTTP clients do this automatically; some agent runtimes need it configured), or lower the
  client's idle-pool lifetime.
- **Client retry policy too weak:** a single retry after one second does not survive a 10-second stall.
  This project's own test client (`tests/lib/http_client.py`) now retries transient transport failures
  with exponential backoff and a fresh TLS context per attempt; agent clients should do the same.
- **Server-side certificate/privacy proxies** that terminate TLS in front of the CRM can also close
  connections; check their logs too.

**Not a cause:** CRM permissions, rate limits or database state. A rate-limited request still gets a
complete HTTP `429` answer (with `Retry-After`), not a TLS EOF.

---

## Browser installer not starting

### White page or no installer when opening the domain

**Symptoms:** Opening your domain shows a blank page or just lists files instead of the installer.

**Likely causes and fixes:**

1. **PHP not processing `.php` files** — Check with your hosting provider that `.php` files are configured to execute.

2. **Installer is locked** — If you previously ran the installer, the lock files `api/.install.lock` and `storage_api/install.lock` block re-installation. A working `api/.env` can cause the installer to recreate the lock. Use Updates for an existing installation. For a fresh install, use a separate empty directory and database.

3. **Wrong document root** — Ensure the web server's document root points to the TropaTT root (where `index.php` lives), not to a subdirectory.

---

## Common hosting-panel examples

### cPanel

1. Create a MySQL database and user in "MySQL Databases".
2. Upload files to `public_html/` using File Manager or FTP.
3. Open your domain and follow the installer.

### Plesk

1. Create a database in "Databases".
2. Upload files to `httpdocs/`.
3. Ensure PHP version is set to 8.1+ in "PHP Settings".

### ISPmanager

1. Create a MySQL database in "Databases" → "Create".
2. Upload files to `www/` or `httpdocs/`.
3. Check PHP version in "Webserver" → "PHP Settings".

### Timeweb / Beget / Similar Russian hosts

1. Create a MySQL database in the hosting panel.
2. Open the "File Manager" and upload the archive, then extract it.
3. Verify that the site PHP account can write to `storage_api/` and `api/`.

---

## Still stuck?

If you have tried the steps above and the problem persists, open a GitHub issue with:

- Hosting type (shared hosting name, VPS, local, etc.)
- PHP version (`php -v` or check hosting panel)
- MySQL version
- The exact error message (sanitize any passwords or secrets)
- What you have tried so far
- Screenshots of the installer or error page

Open an issue at: [github.com/Anton-Barinov/TropaTT/issues](https://github.com/Anton-Barinov/TropaTT/issues)

**Do not** include passwords, API keys, session tokens, or other secrets in your issue.
