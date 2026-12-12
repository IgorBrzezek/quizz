# Question List Viewer (`qlist/qlist.php`)

The Question List Viewer (`qlist/qlist.php`) lets authenticated instructors browse every `.json` and `.txt` bank in `questions/`, filter files and questions with wildcards, toggle **Examiner mode** for live classroom review without revealing answer keys, draw a single random question, and print clean question sheets to PDF.

---

## Key Features & Walkthrough

### 1. Filtering Files & Selecting a Question Bank

At the top of `qlist/qlist.php`:
- Filter files by format tab (**All**, **JSON**, **TXT**).
- Search filenames or descriptions using wildcard syntax (`#fileFilterSearch`):
  - `*` matches any sequence of characters (for example `*multi*` or `q_example*`)
  - `?` matches any single character
- Select any file from `#fileSelector`. Files used by the currently active quiz configuration (for example `QUIZZ_TEST.conf`) are grouped first under **Active configuration**, showing how many questions are drawn from each file.

![Question List Viewer interface](images/qlist_main.png)

---

### 2. Inspecting Metadata & Tasks

Once a file loads, `#fileMetaCard` shows:
- **Short name**, **Question database version**, **Date**, **Level**, **Source**, **Question count**, and **Division into tasks**.
- Quick jump task tiles (**Task 1**, **Task 2**, ...) plus **Expand all** / **Fold all** controls.

---

### 3. Examiner Mode, Random Draw & Print View

Use the examiner toolbar directly below the metadata card:
- **Examiner mode** (`#btnToggleExamMode`): Hides green correct-answer highlights and answer badges so you can project or step through questions orally with students without spoiling the key.
- **Random question** (`#btnRandomQuestion`): Draws one random question card from the currently open bank for live oral questioning.
- **Print / PDF** (`#btnPrintSheet`): Formats the question list into a clean printable handout.
- Use the inline question filter box on the right to filter visible cards by keyword inside the selected file.

---

## Security Notes

- Unlike `quizz.php`, `qlist/qlist.php` renders answer keys (`correct_answer`, `correct_answers`, `answer`) for review, so it strictly enforces `quizz_require_admin_auth()` (`panel/auth.php`). Unauthenticated requests redirect to `panel/login.php`.
- `qlist/.htaccess` disables directory listings and prevents direct inspection of helper assets (`Options -Indexes`).
- Always verify **Examiner mode** is enabled before screen-sharing `qlist/qlist.php` in front of students during an active assessment.
