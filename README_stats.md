# Statistics, Analytics & Grading (`panel/stats.php`)

The Statistics Dashboard (`panel/stats.php`) aggregates every attempt saved under `stat/`, monitors live test takers in real time, lets instructors manually grade open-ended responses, prints individual or batch exam papers to PDF (`tests/`), and exports CSV/JSON reports.

---

## Analytics Overview & Live Monitoring

At the top of `panel/stats.php`, select the target quiz (the active configuration is marked `[ACTIVE]`, such as `QUIZZ TEST (QUIZZ_TEST.conf)`) and filter by group, pass/fail status, grade pill (`2.0` through `5.0`), or student name/ID/IP search.

The dashboard displays:
- **Summary KPI cards**: Total attempts, pass rate, mean %, median %, max %, and min %.
- **Live active quiz sessions**: Real-time table backed by `stat/active_sessions.json` and `session_ping` heartbeats, refreshed automatically every 10 seconds.
- **Grade distribution & percentage interval charts**: Visual breakdown across all grading tiers (`2.0` to `5.0`).
- **Group comparison & time efficiency analysis**: Compares cohorts and completion duration buckets.
- **IP address registry**: Highlights multiple submissions originating from the same workstation IP.

![Statistics dashboard showing 10 graded student attempts](images/stats_overview.png)

---

## Manual Grading of Open Questions

When a test includes `[open_files]`, submitted attempts show a red **Grade (N)** button (`.btn-grade-open`) indicating how many open questions await evaluation.

1. Click **Grade** on a student row to open the **Open Questions Grading** modal (`#gradingModal`).
2. Each card shows the question text, the **Student answer**, and the **Model answer / evaluation criteria** side by side.
3. Enter points manually (`0` up to `max`, step `0.5`) or click quick presets (`0 pts`, `50%`, `100%`).
4. Click **Submit grade** on individual cards or **Submit grade & Close** (`#btnGradingSubmitClose`) at the bottom to save every open question via `grade_open_question` (`save_summary.php` / `panel/save_config.php`).

The server immediately updates the attempt JSON file (`stat/attempt_*.json`), recalculates total score, percentage, grade (`[grades]`), and pass/fail flag, and refreshes the dashboard table.

![Open-question manual grading modal](images/stats_grading_modal.png)

---

## Student Answer Sheet & Export (`tests/`)

Click **Paper / PDF** (`.btn-view-attempt`) on any row to inspect a student's complete answer sheet with color-coded correct, partial, and incorrect selections plus graded open answers:

- **Print to PDF / Save as PDF**: Opens browser print layout or generates server-side PDFs (`tests/`).
- **Batch export**: Select multiple rows (or click **Generate separate PDFs on server** / **Download all as ZIP**) to archive all papers in `tests/` (`create_tests_zip`, `generate_pdf`).
- **CSV / JSON export**: Export individual attempts (`export_attempt_csv`) or the full quiz table (`export_quiz_csv`) for spreadsheet import.
- **Additional questions session (Grade `2.0`)**: When enabled in the `.conf` file, rows with grade `2.0` can launch a supplementary draw (`draw_additional_questions`, `save_additional_questions`) to record follow-up oral/retake checks.

![Student answer sheet modal](images/stats_attempt_paper.png)

---

## Security Notes

- `panel/stats.php` requires authentication via `panel/auth.php`.
- Direct HTTP access to `stat/*.json`, `stat/*.stat`, and exported `tests/*.pdf` / `tests/*.zip` files is blocked by `stat/.htaccess` and `tests/.htaccess`; downloads route strictly through authenticated endpoints (`download_test_file` in `save_summary.php` / `panel/save_config.php`) with sanitized filenames to prevent path traversal.
- **Reset statistics** and **Reset all quizzes** buttons permanently clear server attempt records; use CSV/ZIP export beforehand if you need an archive.
