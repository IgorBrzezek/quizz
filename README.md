# Quizz Platform

Quizz is a self-hosted PHP and JavaScript web application for building, running, proctoring, and grading online tests and practice assessments. It combines a student quiz runner (`quizz.php`), an authenticated instructor administration suite (`panel/`), a question bank viewer (`qlist/qlist.php`), and an anonymous feedback survey (`form/form.php`), backed by flat JSON/INI/CSV files rather than an external SQL database server.

All answer keys stay on the server side (`panel/quiz_engine.php` and `save_summary.php`), while the browser receives only stripped question payloads and randomized option orders.

---

## Core Modules & Documentation

| Module | URL / Path | Purpose | Detailed Guide |
| :--- | :--- | :--- | :--- |
| **Student Quiz Runner** | `index.php`, `quizz.php` | Timed single-choice, multiple-choice, and open-ended exams with server scoring | [README_quizz.md](README_quizz.md) |
| **Quiz Configurator** | `panel/configurator.php` | Manage `.conf` profiles, question pools, grading scale, limits, and active quiz | [README_configurator.md](README_configurator.md) |
| **Statistics & Grading** | `panel/stats.php` | Live session monitor, charts, manual open-question grading, CSV/JSON/PDF export | [README_stats.md](README_stats.md) |
| **Question Editor** | `panel/edit.php` | Create, edit, renumber, and validate JSON and TXT question sets | [README_edit.md](README_edit.md) |
| **Format Converter** | `panel/convert.php` | 6-way conversion between Moodle XML, JSON, and TXT question banks | [README_convert.md](README_convert.md) |
| **CLI Converters** | `json2moodle.py`, `moodle2json.py` | Command-line conversion between Quizz JSON and Moodle XML question banks | [README_convert.md](README_convert.md) |
| **Question List Viewer** | `qlist/qlist.php` | Browse question sets with wildcards, examiner mode, random draw, and print view | [README_qlist.md](README_qlist.md) |
| **Anonymous Survey** | `form/form.php` | Anonymous student feedback form with IP cooldown and payload filtering | [README_form.md](README_form.md) |
| **Security & Hardening** | `panel/auth.php`, `.htaccess` | Authentication, password policy, throttling, CSRF, Apache/Nginx rules, permissions | [README_security.md](README_security.md) |
| **Web Server Deployment** | Apache / Nginx / PHP | Uploading to a live server, permissions, `.htaccess`, Nginx config, post-deploy checks | [README-WWW.md](README-WWW.md) |

---

## Quick Preview

![Quiz start screen](images/quizz_start.png)

![Quiz statistics overview](images/stats_overview.png)

---

## Directory Structure

```text
quizz_GitHub/
|-- index.php                # Public entry point (loads quizz.php)
|-- quizz.php                # Student quiz interface and client workflow
|-- save_summary.php         # Quiz API (start, ping, submit, grading, export, files)
|-- i18n.php                 # Multi-language loader and translation helper
|-- version.php              # Application version constant (QUIZZ_APP_VERSION = '0.0.13')
|-- json2moodle.py           # CLI converter: Quizz JSON -> Moodle XML
|-- moodle2json.py           # CLI converter: Moodle XML -> Quizz JSON
|-- .htaccess                # Root Apache security headers, rewrites, sensitive file blocks
|-- config_files/            # INI-style *.conf quiz definitions & active_config.json
|-- questions/               # JSON and TXT question banks (denied over direct HTTP)
|-- stat/                    # Attempt JSON files, *.stat summaries, active sessions, throttle
|-- tests/                   # Exported student exam PDFs and archives (denied over HTTP)
|-- images/                  # Screenshots and raster assets (script execution disabled)
|-- panel/                   # Admin suite (login, auth, configurator, edit, stats, convert)
|-- qlist/                   # Admin-protected question bank viewer & examiner sheet
`-- form/                    # Anonymous student survey & local IP registry
```

---

## Question Bank JSON Formats

Question files live in `questions/`. Notice how the repository includes three complete English example banks:

- [questions/q_example_single_EN.json](questions/q_example_single_EN.json) - single-choice questions (`type: "single"`)
- [questions/q_example_multi_EN.json](questions/q_example_multi_EN.json) - multiple-choice questions (`type: "multi"`)
- [questions/q_example_open_EN.json](questions/q_example_open_EN.json) - open-ended questions (`type: "open"`)

Each JSON file uses a top-level metadata object paired with a `questions` array.

### 1. Single-Choice (`single`)

In `single` format, `correct_answer` is a zero-based integer index pointing into `answers`:

```json
{
  "short_name": "LAN_SINGLE_EN",
  "full_name": "LAN fundamentals - single-choice questions (example)",
  "version": "1.0.0",
  "date": "2026-12-11",
  "level": "3.0",
  "source": "examples",
  "category": "single",
  "type": "single",
  "language": "EN",
  "questions": [
    {
      "task_number": 1,
      "question_number": 1,
      "type": "single",
      "question": "On which address does an Ethernet switch base its decision about the outgoing port for a frame?",
      "answers": [
        "The destination MAC address.",
        "The destination IP address.",
        "The source TCP port number.",
        "The TTL field value."
      ],
      "correct_answer": 0
    }
  ]
}
```

### 2. Multiple-Choice (`multi`)

In `multi` format, `correct_answers` holds zero-based indices of all correct choices. An optional `points` array can specify custom per-option weights (where every correct option has a positive value, every incorrect option has a negative value, and the array passes server consistency validation); otherwise the server (`panel/quiz_engine.php`) divides `points_per_question` equally among correct answers and deducts equally for wrong selections, clamped at a minimum of `0`:

```json
{
  "short_name": "LAN_MULTI_EN",
  "full_name": "LAN fundamentals - multiple-choice questions (example)",
  "version": "1.0.0",
  "date": "2026-12-11",
  "level": "3.0",
  "source": "examples",
  "category": "multi",
  "type": "multi",
  "language": "EN",
  "questions": [
    {
      "task_number": 1,
      "question_number": 1,
      "type": "multi",
      "question": "Which network devices decide how to forward a frame based on the MAC address?",
      "answers": [
        "An Ethernet switch operating at the data link layer.",
        "A network bridge connecting two LAN segments.",
        "An IP router selecting a path based on a logical address.",
        "A multiport hub repeating the electrical signal."
      ],
      "correct_answers": [0, 1],
      "correct_answer": [0, 1],
      "points": [1, 1, -1.0, -1.0]
    }
  ]
}
```

### 3. Open-Ended (`open`)

In `open` format, each item provides a reference `answer` string displayed only to instructors inside the grading view (`panel/stats.php`):

```json
{
  "short_name": "LAN_OPEN_EN",
  "full_name": "LAN fundamentals - open-ended questions (example)",
  "version": "1.0.0",
  "date": "2026-12-11",
  "level": "3.0",
  "source": "examples",
  "category": "open",
  "type": "open",
  "language": "EN",
  "questions": [
    {
      "task_number": 1,
      "question_number": 1,
      "type": "open",
      "question": "Explain the difference between a hub and a switch in a local area network (LAN) in terms of collision domains and frame forwarding.",
      "answer": "A hub broadcasts incoming electrical signals to all ports, keeping all devices in one shared collision domain. A switch inspects the destination MAC address and forwards frames only to the target port, creating a separate collision domain per switch port."
    }
  ]
}
```

---

## Quick Guide: Configuring and Running a Quiz

1. **Log into the admin panel** at `/panel/login.php`. The current initial administrator credentials are username `admin` and password `ThisIsPassword@2026`. On first deployment, sign in and immediately replace this default password with a strong custom password (`>= 12` characters per the built-in policy) in the User Account modal (`panel/user_admin.php`). Never commit `panel/admin_credentials.json` to Git.
2. **Create and activate a quiz configuration** in `panel/configurator.php`:
   - Set test title (`QUIZZ - Test`), duration (`20` minutes), points per question (`2`), shuffling, student ID repeat limit, and `[grades]` thresholds (`2.0 = 0`, `3.0 = 51%`, `3.5 = 61%`, `4.0 = 71%`, `4.5 = 81%`, `5.0 = 91%`).
   - Under `[files]`, select `q_example_multi_EN.json = 5` and `q_example_single_EN.json = 5`.
   - Under `[open_files]`, select `q_example_open_EN.json = 5`.
   - Save as `config_files/QUIZZ_TEST.conf` with **Make this configuration active** checked (this updates `config_files/active_config.json`).
3. **Students take the quiz** at `/` (`index.php` / `quizz.php`):
   - Each student enters First Name, Last Name, Student ID / Index Number, and Group, clicks **Start Quiz**, completes the 15 drawn questions, and submits.
   - Completed attempts are stored under `stat/` (`stat/attempt_<quiz>_<num>_<studentId>_<timestamp>.json` and `<CONFIG>.stat`).
4. **Grade open questions & review analytics** in `panel/stats.php`:
   - Open `panel/stats.php` and select `QUIZZ_TEST.conf`.
   - Click the red **Grade** button beside any attempt with awaiting open questions.
   - Compare each student answer against the model answer, enter points (or click `0 pts`, `50%`, `100%`), and click **Submit grade & Close**. Total points, percentage, final grade, and charts recalculate immediately.

---

## Security Overview

The platform enforces layered defense across authentication, HTTP access control, and filesystem boundaries:

- **Admin authentication (`panel/auth.php`, `panel/login.php`, `panel/user_admin.php`)**: Password hashes use `PASSWORD_ARGON2ID` (with bcrypt cost `12` fallback). Password updates enforce NIST SP 800-63B rules (`12` to `200` characters, rejecting username matches, common weak strings, and repetitive patterns).
- **Brute-force protection & sessions**: Login attempts are throttled per IP and username (maximum 5 failed attempts in 15 minutes, stored in `stat/login_throttle.json`). Sessions use `QUIZZADMSESS` cookies (`HttpOnly`, `SameSite=Strict`, `Secure` on HTTPS), 12-hour absolute lifetime, 8-hour idle timeout, and `credVersion` invalidation after credential changes. Write actions validate CSRF tokens and `Origin` / `Referer` same-origin checks.
- **Apache `.htaccess` isolation**: Root and per-directory `.htaccess` files disable directory indexing (`Options -Indexes`), add security headers (`X-Content-Type-Options: nosniff`, `X-Frame-Options: SAMEORIGIN`, `Referrer-Policy`, `X-Robots-Tag`), block direct HTTP access to `config_files/`, `questions/`, `stat/`, `tests/`, `panel/modules/`, `panel/fonts/`, `panel/admin_credentials.json`, and disable PHP execution inside `images/` (`RemoveHandler` / `RemoveType` on raster extensions only).
- **Filesystem permissions**: The web server user (for example `www-data` on Debian/Ubuntu) needs read access to the app code and read/write permissions on `config_files/`, `questions/`, `stat/`, `tests/`, `images/`, `form/form.txt`, `form/form_ip_registry.json`, and `panel/admin_credentials.json`. Keep `.htaccess`, `.php`, and `.js` source files read-only to the web server user where practical.

For complete deployment checklists, Nginx equivalents, and permission commands, see [README_security.md](README_security.md).
