# Student Quiz Runner (`quizz.php` / `index.php`)

The Student Quiz Runner (`index.php`, which loads `quizz.php`) delivers timed or untimed assessments drawn from the active `.conf` profile configured in `panel/configurator.php`. Every question draw, timer deadline check, and closed-question calculation executes on the server (`panel/quiz_engine.php` and `save_summary.php`), so answer keys are never exposed to student developer tools.

---

## Step-by-Step Student Walkthrough

### 1. Registration and Rules Screen

When a student visits the root URL (`/` or `/quizz.php`), the landing screen checks access eligibility (`save_summary.php?action=check_ip`), displays the active test configuration, and presents the registration form:

- **First Name** and **Last Name** (required; optionally auto-uppercased when `uppercase_student_name = yes`).
- **Student ID / Index Number** (used for repeat-attempt enforcement when `block_repeat_student_id = yes`).
- **Group / Class** (pre-filled from `student_group` and read-only if `lock_student_group = yes`).
- **Quiz Password** (shown only if `password` is set in the `.conf` file).
- **Language Switcher & Anonymous Survey** (if `allow_change_language = yes`, students can switch UI language via `?lang=EN` / `?lang=PL`, or open `form/form.php` in a new tab).

![Quiz start and rules screen](images/quizz_start.png)

Click **Start Quiz** (`#startBtn`). The browser calls `save_summary.php?action=quiz_start`, which:
1. Validates required fields, password, maintenance mode status, per-quiz lock (`quiz_locked`), availability window (`available_from` / `available_to`), IP attempt limits (`max_attempts_per_ip` / `block_repeat_ip`), and student ID duplicates (`check_student_id`).
2. Draws the exact question counts configured in `[files]` and `[open_files]` (for example 5 `multi`, 5 `single`, and 5 `open` in `QUIZZ_TEST.conf`), optionally shuffles questions and answer options, and removes all answer keys (`correct_answer`, `correct_answers`, `answer`, `points`).
3. Issues a unique `attemptToken`, persists the active attempt skeleton under `stat/quiz_attempts/attempt_<token>.json`, and starts a server-side deadline (`startedAt + time_minutes * 60`).

---

### 2. Answering Single-Choice Questions (`single`)

For single-choice questions, students pick exactly one radio-style option (`A`, `B`, `C`, ...). Answers auto-save to `localStorage` and send periodic heartbeats (`save_summary.php?action=session_ping`) so the instructor can see live progress inside `panel/stats.php`.

![Single-choice question view](images/quizz_single.png)

---

### 3. Answering Multiple-Choice Questions (`multi`)

Multiple-choice questions display checkbox indicators (`A`, `B`, `C`, ...), allowing zero, one, or multiple selections. Students can move freely with **Previous** (`#prevBtn`), **Next** (`#nextBtn`), or the question palette, and jump back to review earlier answers before finishing.

![Multiple-choice question view](images/quizz_multi.png)

---

### 4. Answering Open-Ended Questions (`open`)

Open-ended questions render a free-text `#studentOpenAnswer` textarea (`save_summary.php` stores the trimmed text without exposing the instructor's model answer). Open questions remain marked as awaiting manual review until graded in `panel/stats.php`, at which point points (`0` up to `points_per_question`) are added and the grade recalculates.

![Open-ended question view](images/quizz_open.png)

---

### 5. Submitting & Reviewing the Summary Screen

When the student clicks **Finish Quiz** (`#finishBtn`) and confirms in the modal (or when the countdown timer expires automatically), the browser posts the attempt token and option mappings to `save_summary.php?action=quiz_submit`:

- The server grades `single` and `multi` questions against its private attempt key and computes percentage and grade from `[grades]`.
- For `multi` questions with a validated zero-sum `points` array, each selected choice adds/subtracts its exact weight (total per question clamped at `>= 0`). Without custom weights, each correct choice awards `+points_per_question / num_correct` and each wrong choice deducts `-points_per_question / num_wrong` (minimum `0`).
- If `show_answers_in_summary = yes`, the summary card displays module statistics, total points, grade, and a **Show detailed question review** toggle (`#toggleReviewBtn`).

![Quiz completion summary and answer review](images/quizz_summary.png)

---

## Anti-Cheat & Security Notes

- **Server-enforced timing & grading**: Closing or refreshing the browser preserves session state locally while the server timer keeps ticking against `startedAt`. Submitting past `time_minutes` + grace window is flagged on the server.
- **Hidden keys**: Student requests never receive `.conf` passwords, `stat/` logs, or raw files in `questions/` (`questions/.htaccess` returns `403 Forbidden`).
- **Same-IP & Index Number guards**: Repeat submissions can be restricted either globally (`block_repeat_ip = yes`), by cap (`max_attempts_per_ip`), or per student ID (`block_repeat_student_id = yes`). All IP checks record attempts in `stat/quizz_registry_<slug>.json`.
- **Per-quiz lock (`quiz_locked = on`)**: When a quiz configuration is locked in the configurator, both the start screen and `save_summary.php?action=quiz_start` refuse to start that quiz even if the student enters the valid quiz password, while leaving other quizzes and the rest of the service unaffected.
- **Availability window (`available_from` / `available_to` in `DD-MM-YYYY HH:MM`)**: Both the start screen and `save_summary.php?action=quiz_start` enforce the configured start-time window against server time. The window governs only when a student can start the quiz: an attempt started before `available_to` (e.g., at `19:58` before a `20:00` deadline with `time_minutes = 30`) continues uninterrupted for the full 30-minute limit (ending at `20:28`) and is accepted by `quiz_submit`.
