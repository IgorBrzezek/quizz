# Web Server Deployment & Security Guide (`README-WWW.md`)

This guide explains how to upload the Quizz platform to a web server, configure Apache or Nginx with PHP, set correct directory and file permissions, harden public and admin endpoints, and verify that every security boundary works before running live exams.

---

## 1. Server Requirements

Quizz stores configurations, question banks, attempt logs, and credentials as flat files (INI, JSON, CSV, and plain text). No MySQL, PostgreSQL, or external database server is required.

- **Web server**:
  - **Apache 2.4+** with `mod_rewrite`, `mod_headers`, and `AllowOverride All` (recommended; full rule set ships ready-to-use in `.htaccess` files), or
  - **Nginx** with **PHP-FPM** (requires explicit `location` rules in the server block because Nginx ignores `.htaccess`).
- **PHP**:
  - **PHP 7.4+** or **PHP 8.x** (tested cleanly on PHP 8.x; uses strict typing and typed properties).
  - Recommended extensions: `json` (built-in since PHP 8.0), `mbstring` (required by `form/form.php` UTF-8 checks), `zlib` (used for PDF stream compression in `panel/pdf_fallback.php`), `zip` (`ZipArchive` for batch exam archives in `panel/stats.php`), `iconv`, and `openssl`.
  - Password hashing: Uses `PASSWORD_ARGON2ID` when PHP is compiled with `libargon2`, and automatically falls back to `PASSWORD_BCRYPT` (`cost = 12`).
- **PDF export**:
  - `panel/save_config.php` uses headless Chromium / Chrome / `wkhtmltopdf` when installed and executable.
  - When shared hosting blocks shell execution (`exec` / `proc_open`) or lacks headless browsers, the platform falls back automatically to [panel/pdf_fallback.php](panel/pdf_fallback.php) using the TrueType fonts stored in `panel/fonts/`.

---

## 2. Uploading Files to the Web Server

### Option A: Upload via SFTP / FTP (Shared Hosting or Manual Deploy)

1. Package or upload the repository root (`index.php`, `quizz.php`, `save_summary.php`, `i18n.php`, `version.php`, `.htaccess`, and folders `config_files/`, `questions/`, `stat/`, `tests/`, `images/`, `panel/`, `qlist/`, `form/`) into your web root (for example `/var/www/quizz/` or `/home/<user>/public_html/` or `/home/<user>/public_html/quizz/`).
2. Make sure **hidden dotfiles** (`.htaccess` in the root and inside every subdirectory) are uploaded! Many FTP clients skip files starting with `.` unless "Show hidden files" is enabled. Missing `.htaccess` files expose raw configurations, questions, and credentials over HTTP.
3. Do **not** upload `.git/`, local `.env` files, or private server logs to a public web directory.
4. Keep the bundled `questions/q_example_*.json` files if you want ready-to-use English/Polish test banks, or replace them with your own `.json` / `.txt` banks via `panel/edit.php`.

### Option B: Deploy with Git (VPS / Dedicated Server)

```bash
sudo mkdir -p /var/www/quizz
cd /var/www/quizz
git clone <your-repository-url> .
```

Because `.htaccess` in the project root explicitly blocks direct HTTP requests to `.git*`, `README*`, `.env*`, `*.conf`, `*.stat`, `*.json`, and runtime directories, Apache denies browser access to repository metadata automatically once `AllowOverride` is active. On Nginx, you must block `.git` and internal files explicitly in your `server` block (see Section 4).

---

## 3. Apache Configuration

### 3.1 Enable Required Apache Modules (Debian / Ubuntu)

```bash
sudo a2enmod rewrite headers ssl
sudo systemctl reload apache2
```

### 3.2 Configure VirtualHost (`AllowOverride All`)

Point `DocumentRoot` to your uploaded directory and make sure `<Directory>` permits `.htaccess` overrides (`AllowOverride All`). Without `AllowOverride All` (or at least `AllowOverride AuthConfig FileInfo Limit Indexes`), Apache silently ignores every `.htaccess` file in the repository.

Example HTTP + HTTPS VirtualHost:

```apache
<VirtualHost *:80>
    ServerName quiz.example.com
    Redirect permanent / https://quiz.example.com/
</VirtualHost>

<VirtualHost *:443>
    ServerName quiz.example.com
    DocumentRoot /var/www/quizz

    SSLEngine on
    SSLCertificateFile      /etc/letsencrypt/live/quiz.example.com/fullchain.pem
    SSLCertificateKeyFile   /etc/letsencrypt/live/quiz.example.com/privkey.pem

    <Directory /var/www/quizz>
        Options -Indexes +FollowSymLinks
        AllowOverride All
        Require all granted
    </Directory>

    ErrorLog ${APACHE_LOG_DIR}/quizz_error.log
    CustomLog ${APACHE_LOG_DIR}/quizz_access.log combined
</VirtualHost>
```

Enable the site, test syntax, and reload Apache:

```bash
sudo a2ensite quizz.conf
sudo apache2ctl configtest
sudo systemctl reload apache2
```

### 3.3 What the Bundled `.htaccess` Files Enforce

Every protected folder already contains its own `.htaccess` rule set:

- **Root `.htaccess`**: Disables directory listings (`Options -Indexes`), sets `X-Robots-Tag`, `X-Content-Type-Options: nosniff`, `X-Frame-Options: SAMEORIGIN`, and `Referrer-Policy`, blocks `README*`, `.git*`, `.env*`, `composer.*`, `version.php`, `i18n.php`, `save_summary.php`, `*.conf`, `*.stat`, `*.json`, `*.log`, `*.txt`, `*.bak`, and denies URI access to `questions/`, `stat/`, `config_files/`, and `tests/`.
- **`config_files/.htaccess`, `questions/.htaccess`, `stat/.htaccess`, `tests/.htaccess`, `panel/modules/.htaccess`, `panel/fonts/.htaccess`**: Deny all direct browser requests (`Require all denied` / `Deny from all`).
- **`panel/.htaccess`**: Denies direct access to backend scripts and credentials (`auth.php`, `quiz_engine.php`, `additional_questions_lib.php`, `admin_credentials.json`, etc.) while allowing interactive entry pages (`login.php`, `configurator.php`, `edit.php`, `stats.php`, `convert.php`, `save_config.php`, `user_admin.php`, `logout.php`).
- **`panel/css/.htaccess` & `panel/js/.htaccess`**: Serve `.css` and `.js` assets only.
- **`images/.htaccess`**: Permits raster images only (`.png`, `.jpg`, `.jpeg`, `.gif`, `.webp`) and disables script handlers (`RemoveHandler`, `RemoveType`, `SetHandler default-handler`).
- **`form/.htaccess` & `qlist/.htaccess`**: Disable directory indexing and deny access to data files (`form/form.txt`, `form/form_ip_registry.json`).

---

## 4. Nginx + PHP-FPM Configuration

Nginx does not read `.htaccess` files. If you host Quizz on Nginx, you **must** place all security blocks directly inside your `server { ... }` configuration before starting the service:

```nginx
server {
    listen 80;
    server_name quiz.example.com;
    return 301 https://$host$request_uri;
}

server {
    listen 443 ssl http2;
    server_name quiz.example.com;
    root /var/www/quizz;
    index index.php quizz.php;

    ssl_certificate     /etc/letsencrypt/live/quiz.example.com/fullchain.pem;
    ssl_certificate_key /etc/letsencrypt/live/quiz.example.com/privkey.pem;

    autoindex off;
    client_max_body_size 16M;

    add_header X-Content-Type-Options "nosniff" always;
    add_header X-Frame-Options "SAMEORIGIN" always;
    add_header Referrer-Policy "strict-origin-when-cross-origin" always;
    add_header X-Robots-Tag "noindex, nofollow, noarchive" always;

    # 1. Block internal directories completely
    location ~* ^/(config_files|questions|stat|tests|panel/modules|panel/fonts|lang)(/|$) {
        deny all;
        return 403;
    }

    # 2. Block hidden dotfiles (.htaccess, .git, .env) and documentation
    location ~* (^|/)\.(?!well-known) {
        deny all;
        return 403;
    }
    location ~* ^/(README.*\.md|LICENSE|quizz_server\.py|old_new\.py|tests/.*)$ {
        deny all;
        return 403;
    }

    # 3. Block direct access to internal PHP libraries, credentials, and raw data files
    location ~* /(auth\.php|quiz_engine\.php|additional_questions_lib\.php|pdf_fallback\.php|i18n\.php|version\.php|admin_credentials\.json|form\.txt|form_ip_registry\.json)$ {
        deny all;
        return 403;
    }
    location ~* \.(conf|ini|stat|log|bak|old|orig|tmp|swp|lang)$ {
        deny all;
        return 403;
    }

    # 4. Serve panel CSS/JS only, and images strictly without PHP execution
    location ~* ^/panel/css/.*\.css$ {
        try_files $uri =404;
    }
    location ~* ^/panel/js/.*\.js$ {
        try_files $uri =404;
    }
    location ~* ^/images/.*\.(png|jpe?g|gif|webp)$ {
        try_files $uri =404;
    }
    location ~* ^/images/ {
        deny all;
        return 403;
    }

    # 5. PHP-FPM execution for public and authenticated endpoints
    location ~ \.php$ {
        try_files $uri =404;
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
        fastcgi_pass unix:/run/php/php8.2-fpm.sock;
    }

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }
}
```

Adjust `fastcgi_pass` to match your installed PHP-FPM socket or TCP port, then reload Nginx (`sudo nginx -t && sudo systemctl reload nginx`).

---

## 5. Directory & File Permissions

Set least-privilege permissions so the web server process (usually `www-data` on Debian/Ubuntu, or `apache` / `nginx` on RHEL-based distributions) can write only to runtime data locations while application source code and `.htaccess` files stay protected.

### 5.1 Permission Matrix

| Path | Web Server Access | Recommended Mode (Linux VPS) | Purpose |
| :--- | :--- | :--- | :--- |
| Root code (`*.php`, `*.lang`, `.htaccess`) | Read only | `644` files / `755` dirs | Prevents web processes from modifying code or `.htaccess` |
| `panel/*.php`, `qlist/*.php`, `form/form.php` | Read only | `644` | Application logic and templates |
| `config_files/` | Read + Write | `775` dir / `664` `.conf` & `active_config.json` | Saving quiz configs and active quiz pointer |
| `questions/` | Read + Write | `775` dir / `664` `*.json`, `*.txt` | Creating/saving question banks via Editor & Converter |
| `stat/` & `stat/quiz_attempts/` | Read + Write | `775` dirs / `664` logs & `.json` | Attempt records, `.stat` files, sessions, login throttle |
| `tests/` | Read + Write | `775` dir / `660` PDFs & ZIPs | Server-generated student papers, ZIP exports, PDF temp dirs |
| `images/` | Read + Write | `775` dir / `644` images | Uploaded or captured question/documentation images |
| `panel/admin_credentials.json` | Read + Write | `660` (owner/group `www-data`) | Admin username and password hash store |
| `form/form.txt`, `form/form_ip_registry.json` | Read + Write | `660` (owner/group `www-data`) | Anonymous survey entries and IP cooldown timestamps |
| `config_files/.htaccess`, `stat/.htaccess`, `questions/.htaccess`, `tests/.htaccess`, `panel/.htaccess`, `images/.htaccess`, `form/.htaccess` | Read only | `644` | Security boundaries must not be web-writable |

### 5.2 Applying Permissions on a Linux VPS

Run these commands from inside `/var/www/quizz` (replace `deploy` with your deployment user and `www-data` with your web server group):

```bash
# 1. Baseline: deployment user owns code, web server has read-only access
sudo chown -R deploy:www-data /var/www/quizz
sudo find /var/www/quizz -type d -exec chmod 755 {} +
sudo find /var/www/quizz -type f -exec chmod 644 {} +

# 2. Writable runtime directories (keep .htaccess at 644 owned by deploy!)
sudo chgrp -R www-data config_files questions stat tests images
sudo chmod 775 config_files questions stat tests images
sudo mkdir -p stat/quiz_attempts
sudo chgrp www-data stat/quiz_attempts
sudo chmod 775 stat/quiz_attempts

# 3. Ensure existing runtime data files are writable by www-data
sudo find config_files -maxdepth 1 \( -name '*.conf' -o -name 'active_config.json' \) -exec chmod 664 {} +
sudo find questions -maxdepth 1 \( -name '*.json' -o -name '*.txt' \) -exec chmod 664 {} +
sudo find stat -maxdepth 2 \( -name '*.json' -o -name '*.stat' -o -name '*.csv' \) -exec chmod 664 {} +

# 4. Pre-create credential and survey runtime files cleanly with strict 660 permissions
sudo touch panel/admin_credentials.json form/form.txt form/form_ip_registry.json
sudo chown deploy:www-data panel/admin_credentials.json form/form.txt form/form_ip_registry.json
sudo chmod 660 panel/admin_credentials.json form/form.txt form/form_ip_registry.json
sudo chmod 775 panel form
```

**Notes for Shared Hosting (cPanel / DirectAdmin)**:
- Shared hosts typically execute PHP as your own account user (via suPHP, lsphp, or per-user PHP-FPM pools). In that environment, `755` for directories and `644` for files gives PHP write access without needing `775` / `664`.
- Never use `chmod 777` on a production or public internet server.
- If PHP uses `open_basedir`, make sure `tests/` is writable (`775` or `755` under per-user PHP), because `panel/save_config.php` falls back to temporary `.quizz_pdf_*` directories inside `tests/` when system `/tmp` is restricted.

---

## 6. First-Run Setup & Admin Account Hardening

1. Open `https://quiz.example.com/panel/login.php` in your browser.
2. Sign in with the current initial administrator credentials:
   - Username: `admin`
   - Password: `ThisIsPassword@2026`
   On first login (if `panel/admin_credentials.json` was empty or absent), `panel/auth.php` initializes the credential store cleanly.
3. Click **User** (`#btnUserAccountTop`) in `panel/configurator.php` immediately after signing in and replace the default password with a unique administrator username and password:
   - Password length must be `12` to `200` characters (`panel/auth.php`).
   - Simple, common, repeated, or username-matching passwords are rejected automatically.
   - Updating credentials increments `credVersion`, invalidating all older admin sessions.
4. Keep HTTPS active in production so `panel/auth.php` marks the `QUIZZADMSESS` session cookie as `Secure` in addition to `HttpOnly` and `SameSite=Strict`.
5. Configure your active test profile in `panel/configurator.php`:
   - Set a quiz `password` under `[test]` whenever running supervised exams.
   - Enable `block_repeat_student_id = yes` and configure `block_repeat_ip` / `max_attempts_per_ip` appropriately (if students sit behind shared NAT on campus Wi-Fi, keep `block_repeat_ip = no` and raise `max_attempts_per_ip` while relying on `block_repeat_student_id = yes`).
   - Use **Maintenance mode** (`save_summary.php` toggle) whenever uploading new banks or changing active configs between sessions.

---

## 7. Security & Functionality Verification Checklist

Run these checks from another machine (or the terminal via `curl`) immediately after deployment. Replace `https://quiz.example.com` with your live URL:

```bash
BASE="https://quiz.example.com"

# Public pages must return 200 OK
curl -s -o /dev/null -w "root (expect 200): %{http_code}\n" "$BASE/"
curl -s -o /dev/null -w "login (expect 200): %{http_code}\n" "$BASE/panel/login.php"
curl -s -o /dev/null -w "survey (expect 200): %{http_code}\n" "$BASE/form/form.php"

# Unauthenticated admin modules must redirect (302) to login.php
curl -s -o /dev/null -w "configurator unauth (expect 302): %{http_code}\n" "$BASE/panel/configurator.php"
curl -s -o /dev/null -w "qlist unauth (expect 302): %{http_code}\n" "$BASE/qlist/qlist.php"

# Protected data & internal files MUST return 403 Forbidden (never 200!)
for p in \
  "/config_files/active_config.json" \
  "/questions/q_example_single_EN.json" \
  "/stat/" \
  "/tests/" \
  "/panel/admin_credentials.json" \
  "/panel/auth.php" \
  "/panel/quiz_engine.php" \
  "/panel/fonts/LiberationSans-Regular.ttf" \
  "/form/form.txt" \
  "/form/form_ip_registry.json" \
  "/README.md" \
  "/.htaccess"
do
  code=$(curl -s -o /dev/null -w "%{http_code}" "$BASE$p")
  echo "$p -> HTTP $code (must be 403)"
done
```

Expected results:
- Public landing page (`/`), login page (`/panel/login.php`), and survey (`/form/form.php`) return `200`.
- Protected admin UI pages redirect (`302`) when unauthenticated.
- Every sensitive file and data folder returns `403` (never `200`). If any returns `200` on Apache, check `AllowOverride All` and verify hidden `.htaccess` files were uploaded; on Nginx, review your `location` rules.

---

## 8. Ongoing Maintenance & Backups

- **Back up state regularly**: Archive `config_files/*.conf`, `config_files/active_config.json`, `questions/`, `stat/`, `tests/`, `form/form.txt`, and `panel/admin_credentials.json` off-server on a regular schedule.
- **Keep brute-force telemetry writable**: `stat/login_throttle.json` stores IP/account lockout state (`5` failed attempts lock login for `15` minutes). Ensure `stat/` remains writable by PHP so lockouts work properly.
- **Review `php.ini` limits for large exports**: For big cohorts (`100+` attempts exported together into a combined PDF/ZIP), confirm `max_execution_time >= 60` and `memory_limit >= 256M`.
- **Clean up old test artifacts**: Periodically download CSV/ZIP archives from `panel/stats.php` and archive old records rather than leaving unlimited historical exam PDFs inside `tests/`.
