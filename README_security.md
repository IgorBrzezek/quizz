# Security & Server Hardening (`panel/auth.php`, `.htaccess`)

This guide documents the platform's built-in authentication, credential policy, brute-force defenses, CSRF protections, Apache `.htaccess` rules, Nginx configuration equivalents, and filesystem permissions.

---

## Authentication & Credential Storage

Admin modules (`panel/configurator.php`, `panel/edit.php`, `panel/stats.php`, `panel/convert.php`, `panel/save_config.php`, `qlist/qlist.php`) enforce session authentication through `panel/auth.php` (`quizz_require_admin_auth()`).

- **Credential store**: Credentials live in `panel/admin_credentials.json` (git-ignored and blocked over HTTP by `.htaccess`). Password hashes use `PASSWORD_ARGON2ID` when supported by PHP, or `PASSWORD_BCRYPT` (`cost = 12`).
- **Initial credentials & bootstrap behavior**: The current initial administrator credentials are `admin` / `ThisIsPassword@2026`. If `panel/admin_credentials.json` does not exist yet on first run, `panel/auth.php` initializes it cleanly. Open `panel/login.php` immediately after deployment, sign in, and replace the default password with a unique secret via the **User** modal (`panel/user_admin.php`). Do not commit `panel/admin_credentials.json` to Git.
- **NIST SP 800-63B password policy**: `panel/auth.php` enforces a minimum length of `12` characters (up to `200`), allows spaces and passphrases, and rejects passwords matching the username, known common weak passwords, or simple sequential/repeated character patterns.

![Admin login screen](images/login.png)

![Admin account and password update modal](images/admin_account_modal.png)

---

## Generating Password Hashes from the Command Line (Bash)

In `panel/auth.php`, `quiz_admin_credentials_path()` reads and writes the active credential store at `config_files/admin_credentials.json`. Passwords are verified using PHP's `password_verify()` (`quiz_admin_login()` in `panel/auth.php` and `panel/user_admin.php`), and `quiz_admin_password_hash()` generates hashes using `PASSWORD_ARGON2ID` (`memory_cost = 65536`, `time_cost = 4`, `threads = 2`) when supported by PHP, falling back to `PASSWORD_BCRYPT` (`cost = 12`).

Run the commands below from the repository root directory. Reading the password via `read -rs` and passing it over `STDIN` avoids exposing the plaintext secret in shell history or process arguments (`ps`).

### Option 1: PHP CLI (Recommended)

Use the application's own `quiz_admin_password_hash()` helper so the output matches what the admin panel generates:

```bash
IFS= read -rs -p "New password: " PASS && echo
printf '%s' "$PASS" | php -r 'require "panel/auth.php"; echo quiz_admin_password_hash(stream_get_contents(STDIN)) . PHP_EOL;'
unset PASS
```

If you want to select a specific algorithm explicitly:

- **Argon2id** (requires PHP compiled with Argon2 support, using the same parameters as `panel/auth.php`):

  ```bash
  IFS= read -rs -p "New password: " PASS && echo
  printf '%s' "$PASS" | php -r 'echo password_hash(stream_get_contents(STDIN), PASSWORD_ARGON2ID, ["memory_cost" => 65536, "time_cost" => 4, "threads" => 2]) . PHP_EOL;'
  unset PASS
  ```

- **Bcrypt (`cost = 12`)** (portable across all PHP builds supporting `password_verify()`):

  ```bash
  IFS= read -rs -p "New password: " PASS && echo
  printf '%s' "$PASS" | php -r 'echo password_hash(stream_get_contents(STDIN), PASSWORD_BCRYPT, ["cost" => 12]) . PHP_EOL;'
  unset PASS
  ```

### Option 2: `htpasswd` (Without PHP)

If PHP CLI is not available locally, `htpasswd` (from `apache2-utils`) can generate a `$2y$12$...` bcrypt hash compatible with PHP's `password_verify()`:

```bash
htpasswd -nBC 12 "" | tr -d ':\n' && echo
```

Or in single-prompt `STDIN` mode (`-i`):

```bash
IFS= read -rs -p "New password: " PASS && echo
printf '%s\n' "$PASS" | htpasswd -niBC 12 "" | tr -d ':\n' && echo
unset PASS
```

### Option 3: Generate or Update `config_files/admin_credentials.json` Directly

Instead of pasting the hash manually, you can call `quiz_admin_credentials_write()` from `panel/auth.php`. It writes `config_files/admin_credentials.json` atomically with `schema` (`2`), `password_algo`, `updated_at`, a fresh random `version` (which invalidates existing admin sessions), and `0640` permissions:

```bash
IFS= read -rs -p "New password: " PASS && echo
printf '%s' "$PASS" | php -r '
  require "panel/auth.php";
  $username = "admin";
  $hash = quiz_admin_password_hash(stream_get_contents(STDIN));
  echo quiz_admin_credentials_write($username, $hash) ? "Saved.\n" : "Write failed.\n";
'
unset PASS
```

### Notes When Editing `config_files/admin_credentials.json` Manually

- **Required fields**: `quiz_admin_credentials()` requires `username`, `password_hash`, and `version` to all be non-empty; otherwise the store is treated as invalid and logins are rejected.
- **Session invalidation & metadata**: Change `version` (for example, to a new random hex string) to log out any active admin sessions. Update `password_algo` (`"argon2id"` or `"bcrypt"`) to stay consistent with the hash prefix, and optionally update `updated_at` (Unix timestamp).
- **Password policy**: `quiz_admin_login()` checks `password_verify()` directly, whereas changing passwords in the web UI (`panel/user_admin.php`) enforces `quiz_admin_validate_password()` (12–200 characters, not containing the username, and not a common/repeated pattern). Choose a password of at least 12 characters to stay compliant with the built-in policy.
- **File permissions**: Because `quiz_admin_credentials_write()` sets mode `0640`, ensure the file's owner/group allows the web server user (such as `www-data`) to read it, and that `config_files/` remains writable if you plan to rotate credentials from the web UI later.

---

## Session Security, Throttling & CSRF Protection

| Control | Implementation in `panel/auth.php` |
| :--- | :--- |
| **Session cookie** | Custom name `QUIZZADMSESS`, `HttpOnly = true`, `SameSite = Strict`, `Secure = true` when HTTPS is detected (`use_strict_mode = 1`, `use_only_cookies = 1`). |
| **Session timeouts** | 12-hour absolute lifetime (`43200s`), 8-hour idle timeout (`28800s`), and session ID regeneration on login (`session_regenerate_id(true)`). |
| **Credential rotation invalidation** | Every login records `credVersion` inside `$_SESSION`; changing username or password updates `credVersion`, invalidating other active admin sessions. |
| **Brute-force throttling** | Tracks failed attempts per IP + normalized username in `stat/login_throttle.json`. Exceeding 5 failed attempts locks login for 15 minutes (`900s`). |
| **CSRF & Same-Origin checks** | State-changing admin requests require a cryptographic CSRF token (`X-CSRF-Token` header or form field) verified with `hash_equals()`, plus strict `Origin` / `Referer` host matching when present. |

---

## Apache `.htaccess` Isolation

The repository ships pre-configured `.htaccess` files in every sensitive folder (requires Apache `AllowOverride All` or `AllowOverride AuthConfig FileInfo Limit Indexes` and `mod_rewrite` + `mod_headers`):

- **Root `.htaccess`**:
  - Disables directory browsing (`Options -Indexes`).
  - Sets security headers: `X-Robots-Tag: noindex, nofollow, noarchive`, `X-Content-Type-Options: nosniff`, `X-Frame-Options: SAMEORIGIN`, `Referrer-Policy: strict-origin-when-cross-origin`.
  - Denies direct HTTP access to `README*`, `.git*`, `.env*`, `composer.*`, `version.php`, `i18n.php`, `save_summary.php`, `.htaccess`, `*.conf`, `*.stat`, `*.json`, `*.log`, `*.txt`, `*.bak`.
  - Blocks `questions/`, `stat/`, `config_files/`, and `tests/` from direct URI access (`RewriteRule ^(questions|stat|config_files|tests)/ - [F,L]`).
- **`config_files/.htaccess`, `questions/.htaccess`, `stat/.htaccess`, `tests/.htaccess`**: Denies all direct HTTP requests inside each data folder (`Order allow,deny` / `Deny from all` and `Require all denied`).
- **`panel/.htaccess` & `panel/modules/.htaccess` & `panel/fonts/.htaccess`**: Protects `auth.php`, `quiz_engine.php`, `additional_questions_lib.php`, `admin_credentials.json`, all `panel/modules/*.php` partials, and blocks indexing across `panel/`, `qlist/`, and `form/`.
- **`images/.htaccess`**: Permits serving raster images only (`.png`, `.jpg`, `.jpeg`, `.gif`, `.webp`) while stripping script handlers (`RemoveHandler`, `RemoveType`, `SetHandler default-handler`) so uploaded files cannot execute as PHP.

---

## Nginx Equivalent Rules

Because Nginx ignores `.htaccess` files, you **must** translate those protections into your `server { ... }` block before exposing the application on Nginx:

```nginx
# Disable directory listing and add security headers
autoindex off;
add_header X-Content-Type-Options "nosniff" always;
add_header X-Frame-Options "SAMEORIGIN" always;
add_header Referrer-Policy "strict-origin-when-cross-origin" always;
add_header X-Robots-Tag "noindex, nofollow, noarchive" always;

# Block internal data, config, log, and module directories
location ~* ^/(config_files|questions|stat|tests|panel/modules|panel/fonts|lang)/ {
    deny all;
    return 403;
}

# Block sensitive root/admin files and credentials
location ~* /(admin_credentials\.json|auth\.php|quiz_engine\.php|additional_questions_lib\.php|version\.php|i18n\.php|\.htaccess|\.gitignore|form\.txt|form_ip_registry\.json)$ {
    deny all;
    return 403;
}

# Block script execution inside images/
location ~* ^/images/.*\.(php|phtml|php[0-9]|cgi|pl|py|sh)$ {
    deny all;
    return 403;
}
```

---

## Recommended Filesystem Permissions (Linux / Apache / PHP-FPM)

Assume code files belong to your deployment user (`deploy` or `root`) and the web server group is `www-data`:

```bash
# 1. Read-only code for web server (dirs 755, files 644)
find /var/www/quizz -type d -exec chmod 755 {} +
find /var/www/quizz -type f -exec chmod 644 {} +

# 2. Writable runtime data directories owned/grouped for www-data
chgrp -R www-data config_files questions stat tests images form panel
chmod 775 config_files questions stat tests images
touch form/form.txt form/form_ip_registry.json panel/admin_credentials.json
chown www-data:www-data form/form.txt form/form_ip_registry.json
chmod 660 form/form.txt form/form_ip_registry.json panel/admin_credentials.json
```

---

## Repository Hygiene (`.gitignore`)

Before pushing to Git or deploying across environments, `.gitignore` automatically keeps runtime secrets and local test artifacts out of version control:
- `config_files/*.conf` and `config_files/active_config.json` (while preserving `config_files/.htaccess` and sample config if added intentionally)
- `panel/admin_credentials.json`
- `stat/*` (preserving `stat/.htaccess`)
- `form/form.txt` and `form/form_ip_registry.json`
- `questions/*` (preserving `.htaccess` and the three `q_example_*_EN.json` sample files)
- `tests/*` (preserving `tests/.htaccess`)
