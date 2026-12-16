# Quiz Configurator (`panel/configurator.php`)

The Quiz Configurator (`panel/configurator.php`, backed by `panel/save_config.php`) lets instructors create, load, activate, and tune `.conf` exam profiles stored in `config_files/`. Only one configuration is marked active in `config_files/active_config.json`, which controls what students see at `/`.

---

## Top Bar & Quick Metrics

At the top of `panel/configurator.php`, summary cards display live calculations for the currently loaded profile: **Selected files**, **Questions in test**, **Maximum points**, **Passing threshold (3.0)**, and **Estimated time**.

Header buttons allow you to:
- **Save active configuration** (`#btnSaveServerConfTop`) or **Save configuration parameters only**.
- Toggle **Maintenance mode** (`save_summary.php` `toggle_maintenance`), which temporarily blocks new student attempts while configuring a test.
- Open **User** (`#btnUserAccountTop`) to manage admin credentials ([README_security.md](README_security.md)).
- Navigate directly to **Question Editor**, **Statistics**, **Converter**, **Question List**, or **Launch Quiz**.

![Quiz Configurator top bar and basic parameters](images/configurator_main.png)

---

## Managing `.conf` Files

Under **Configuration Management (Save / Load)**:
- **Load configuration from server**: Pick an existing `.conf` file (such as `QUIZZ_TEST.conf`) and click **Load**.
- **Load .conf file from disk**: Import a local `.conf` file into the form.
- **Save as new file / template on server**: Type a filename (for example `QUIZZ_TEST.conf`), keep **Make this configuration active** checked if students should take it right away, and click **Save as new file**.

---

## Selecting Question Pools & Grading Scale

Scroll down to configure which files feed the quiz, module limits, and `[grades]` cutoffs:

![Configurator question file pools and grade thresholds](images/configurator_files_grades.png)

1. **Closed-question files (`[files]`)**: Filter by format (`json` / `txt`), source (`lectures` / `exercises`), or level, then set how many questions to draw from each file (e.g., `q_example_multi_EN.json = 5`, `q_example_single_EN.json = 5`).
2. **Open-question files (`[open_files]`)**: Select open-ended banks (e.g., `q_example_open_EN.json = 5`). Students will answer them in a textarea for later manual grading in `panel/stats.php`.
3. **Grading scale (`[grades]`)**: Define percentage thresholds (or absolute points without `%`) for `2.0`, `3.0`, `3.5`, `4.0`, `4.5`, and `5.0`.
4. **Access rules & logging (`[test]`, `[stats_logging]`)**: Configure time limit (`time_minutes`), `points_per_question`, question/answer shuffling, `password` protection, availability window (`available_from` / `available_to` in `DD-MM-YYYY HH:MM` format), per-quiz lock (`quiz_locked = on / off`), `student_group` lock, repeat IP (`block_repeat_ip`, `max_attempts_per_ip`) and student ID (`block_repeat_student_id`) controls, `additional_questions_*` recovery options, and detailed JSON/CSV logging toggles.

---

## Example `.conf` File (`config_files/QUIZZ_TEST.conf`)

Below is the exact sample configuration generated for `QUIZZ - Test`:

```ini
# QUIZZ_TEST.conf - Sample Quiz Configuration
[test]
title = QUIZZ - Test
subject = QUIZZ - Test
version = 0.0.10
time_minutes = 20
points_per_question = 2
shuffle_questions = yes
shuffle_answers = yes
show_answers_in_summary = yes
question_version = json
block_repeat_ip = no
block_repeat_student_id = yes
max_attempts_per_ip = 20
allow_student_select_config = no
show_description = yes
show_rule_question_randomization = on
show_rule_shuffle_answers = on
show_rule_ip_limit = off
show_rule_index_limit = on
show_rule_grade_scale = on
allow_change_language = yes
password =
student_group = CS-101
lock_student_group = no
uppercase_student_name = yes
additional_questions_enabled = yes
additional_questions_multi = 0
additional_questions_single = 0
additional_questions_open = 0
description = Sample LAN Fundamentals test containing 5 multiple-choice, 5 single-choice, and 5 open-ended questions.

[files]
q_example_multi_EN.json = 5
q_example_single_EN.json = 5

[open_files]
q_example_open_EN.json = 5

[modules]
Q = 10

[grades]
2.0 = 0
3.0 = 51%
3.5 = 61%
4.0 = 71%
4.5 = 81%
5.0 = 91%

[stats_logging]
save_student_name = yes
save_student_id = yes
save_student_group = yes
save_ip = yes
save_timestamps = yes
save_duration = yes
save_points = yes
save_grade = yes
save_answers_breakdown = yes
save_modules_stats = yes
save_detailed_questions = yes
save_student_answers = yes
save_correct_answers_key = yes
generate_attempt_json = yes
```

---

## Security Notes

- Access to `panel/configurator.php` and `panel/save_config.php` requires a valid `QUIZZADMSESS` admin session plus CSRF token and Same-Origin validation on every write action.
- `config_files/.htaccess` denies direct HTTP retrieval of `.conf` files and `active_config.json`, preventing students from inspecting optional quiz `password` values or `[files]` selections directly.
- Set strong passwords rather than leaving `password =` blank when proctoring live exams across open networks.
- Use **Lock this quiz (ON / OFF)** (`quiz_locked = on` in `[test]`) to lock an individual quiz `.conf` profile without placing the whole platform in Maintenance Mode. Even if a student knows the quiz password, the server rejects attempts to start a locked quiz.
- Use **Quiz availability window** (`available_from` and `available_to` in `DD-MM-YYYY HH:MM` server time under `[test]`, plus optional `show_rule_availability = on / off`) to restrict when a quiz can be started. Availability is checked at start time: if a student begins before `available_to` (for example at `19:58` when `available_to = 20:00` and `time_minutes = 30`), their active attempt continues for the full 30 minutes (until `20:28`).
