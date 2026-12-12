# Anonymous Student Survey (`form/form.php`)

The Anonymous Student Survey (`form/form.php`) is a standalone public feedback form linked from the top bar of `quizz.php`. Students can submit open feedback (up to `20,000` characters) without logging in and without storing student names, student IDs, or IP addresses alongside their written response.

---

## How Submissions Work

1. A student opens `form/form.php` directly or clicks **Anonymous survey** from the `quizz.php` header.
2. The page reads header/subject context from the active `.conf` configuration and checks IP submission eligibility before rendering the form.
3. The student writes feedback in the text box and submits (`POST`).
4. On valid submission, `form/form.php`:
   - Appends the timestamp, subject name, and feedback body cleanly to `form/form.txt` using `FILE_APPEND | LOCK_EX`.
   - Records only the IP submission timestamp separately in `form/form_ip_registry.json` to enforce anti-spam limits (never linking IP addresses inside `form/form.txt`).

![Anonymous Student Survey form](images/form_main.png)

---

## Repeat-Submission Protection

`form/form.php` supports two optional IP throttling controls (`$optBlockRepeatIp` and `$optCooldownMinutes`, read from the active `.conf` / defaults):
- **One-time IP lock**: When enabled, blocks duplicate submissions from the same client IP (`check_ip_block`).
- **Cooldown timer**: When `block_repeat_ip` is off or cooldown is enabled, limits repeat posts from one IP until the configured cooldown window elapses.

---

## Built-In Security & Input Filtering

Because `form/form.php` accepts unauthenticated public `POST` submissions and writes to disk (`form/form.txt`), `validate_text_security()` enforces strict input rules before saving:
- Rejects empty messages or inputs exceeding `20,000` UTF-8 characters.
- Blocks null bytes (`\0`) and disallowed ASCII control characters.
- Blocks PHP opening tags (`<?php`, `<?=`, `<%`), `<script language="php">`, and `php://` stream wrappers.
- Blocks dangerous PHP/shell calls (`eval(`, `exec(`, `system(`, `shell_exec(`, `passthru(`, `popen(`, `proc_open(`, `assert(`).
- Blocks Server-Side Includes (`<!--#exec`, `<!--#include`, etc.) and Apache directives (`SetHandler`, `AddHandler`, `php_value`, `php_flag`, `Options`).
- Blocks XSS HTML tags (`<script>`, `<iframe>`, `<object>`, `<embed>`, `<svg>`, `<style>`, etc.), inline JS `on*= ` event handlers, and `javascript:` / `vbscript:` / `data:text/html` pseudo-protocols.
- Escapes all echoed output with `htmlspecialchars()` (`ENT_QUOTES | ENT_SUBSTITUTE`, `UTF-8`).
- `form/.htaccess` blocks direct HTTP access to `form.txt`, `form_ip_registry.json`, `.htaccess`, and directory listings (`Options -Indexes`).
