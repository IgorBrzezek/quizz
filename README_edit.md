# Question Database Editor (`panel/edit.php`)

The Question Database Editor (`panel/edit.php`) provides a graphical editor and live JSON inspector for creating, modifying, validating, and organizing question files stored inside `questions/`. It supports JSON (`*.json`) and lightweight TXT (`*.txt`) question sets across `single`, `multi`, and `open` question types.

---

## Step-by-Step Workflow

### 1. Selecting or Creating a Question File

Use the file bar at the top of `panel/edit.php`:
- Filter files by format (**All**, **JSON**, **TXT**), source (**All (L + E)**, **L - LECTURES**, **E - EXERCISES**), or text query (for example `q_example*`).
- Choose an existing file from the dropdown (such as `q_example_multi_EN.json`), click **+ New file** to start from scratch, or click **Load from disk...** to import a `.json` or `.txt` file.

Below the toolbar, the file metadata strip lets you edit:
- **Short name** (`short_name`), **Full name** (`full_name`)
- **Version** (`version` - automatically increments by `+0.0.1` on save) and **Date** (`date`)
- **Level** (`3.0`, `4.0`, `5.0`, `0.0`), **Source** (`exercises` / `lectures`), and **Language** (`EN`, `PL`, etc.)

![Question Database Editor workspace](images/edit_main.png)

---

### 2. Editing Individual Questions

The left sidebar lists every question in the loaded file with type badges and quick search:
- Add new items with **+ Single**, **+ Multi**, or **+ Open**.
- Clone an item with **Duplicate**, reorder questions using **▲ Up** / **▼ Down**, or normalize numbering with **Renumber 1..N**.

In the **Question edit form** tab on the right:
1. Set **Task Number (`task_number`)**, **Question Number (`question_number`)**, and **Question Type (`single` / `multi` / `open`)**.
2. Edit **Question Text (`question`)**.
3. Configure answers by type:
   - **`single`**: Edit answer rows and select one correct option (`correct_answer`).
   - **`multi`**: Toggle multiple correct checkboxes (`correct_answers`) and optionally define per-option point weights (`points` array).
   - **`open`**: Write the reference **Model Answer (`answer`)** shown to instructors inside `panel/stats.php` during manual grading.

Switch to the **JSON preview & edit** tab at any time to inspect or directly edit raw JSON syntax.

---

### 3. Validating and Saving

- Click **Validate questions** (`#btnValidateAll`) to check schema integrity, non-empty options, valid answer indices, and multi-choice weight consistency before publishing.
- Click **Save in questions/** (`#btnSaveServer`) to overwrite the active bank via `save_summary.php?action=save_question_file`, or **Save as...** (`#btnSaveAs`) to save under a new filename.
- Click **Download file** (`#btnDownloadJson`) to export a local backup.

---

## Security Notes

- Access is restricted to authenticated administrators via `panel/auth.php`, with CSRF tokens and Same-Origin verification enforced on every write endpoint.
- Saved question files stay inside `questions/`, which is blocked from direct browser downloads by `questions/.htaccess`.
- Only load question files from trusted sources before distributing them into live tests.
