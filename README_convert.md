# Format Converter (`panel/convert.php`)

The Format Converter (`panel/convert.php`, composed with `panel/modules/convert_panels.php` and `panel/js/convert_engine.js`) performs bidirectional 6-way conversions among **Moodle XML**, **Quizz JSON**, and **Quiz TXT** question formats, with instant syntax validation, live card previews, and one-click saving into `questions/`.

---

## Supported Conversion Directions

Choose a direction using the mode bar at the top of `panel/convert.php`:

| Tab | Input Format | Output Format | Typical Use Case |
| :--- | :--- | :--- | :--- |
| **XML -> JSON** | Moodle XML (`<quiz>`) | Quizz JSON | Import Moodle multichoice exports into standard JSON banks |
| **XML -> TXT** | Moodle XML (`<quiz>`) | Quiz TXT | Export Moodle quizzes into readable line-based text format |
| **JSON -> XML** | Quizz JSON | Moodle XML (`<quiz>`) | Migrate JSON question banks back into Moodle LMS |
| **JSON -> TXT** | Quizz JSON | Quiz TXT | Generate plain-text backups or bulk text edits |
| **TXT -> JSON** | Quiz TXT | Quizz JSON | Convert fast-authored text banks into structured JSON |
| **TXT -> XML** | Quiz TXT | Moodle XML (`<quiz>`) | Convert plain-text banks directly for Moodle import |

![Format Converter showing Moodle XML to JSON conversion and live card preview](images/convert_main.png)

---

## Step-by-Step Usage

1. **Choose a mode** (for example **XML -> JSON**).
2. **Load input data**:
   - Paste XML, JSON, or TXT directly into the left editor (`#inputTextarea`),
   - Drag and drop a `.xml`, `.json`, or `.txt` file into the dropzone (`#dropzoneBox`),
   - Click **Sample data** (`#btnLoadSample`) or **Load file** from `questions/` in the top bar.
3. **Validate & convert**:
   - Click **Check input** (`#btnCheckSyntax`) to inspect parsed question counts, single/multi splits, and any syntax errors or warnings.
   - Click **Convert now** (`#btnConvert`) to generate the converted output on the right (`#outputTextarea`).
4. **Configure output options** (when targeting JSON or TXT):
   - Toggle **Format as object (`{ short_name, ..., questions: [...] }`)** and set **Short name**, **Full name**, **Level**, and **Source** (`exercises` or `lectures`).
   - For TXT output, toggle optional `[task]` / `(question)` headers.
5. **Review cards & save**:
   - Inspect **Preview converted questions** at the bottom to verify every option and answer badge (`SINGLE` / `MULTI`).
   - Enter a filename (`serverSaveFileName`) and click **Save in questions/**, **Save as...**, or **Open in Editor** to continue editing in `panel/edit.php`.

---

## CLI Converters

Two standalone Python 3 scripts provide JSON and Moodle XML conversion from the command line:

- `json2moodle.py` — converts Quizz JSON question banks (single and multi) into Moodle XML format.
- `moodle2json.py` — converts Moodle XML `multichoice` question banks into Quizz JSON `multi` format.

### `json2moodle.py` (Quizz JSON -> Moodle XML)

```bash
# Convert a single JSON file to Moodle XML
python3 json2moodle.py questions/q_example_multi_EN.json -o out/q_example_multi_EN.xml

# Convert all matching JSON files into separate XML files
python3 json2moodle.py "questions/q_example_*.json" --out-dir out/

# Merge multiple JSON banks into one Moodle XML document
python3 json2moodle.py questions/q_example_multi_EN.json questions/q_example_single_EN.json --merge -o out/merged.xml
```

Supported options include `-o` / `--output`, `-d` / `--out-dir`, `--merge`, `--category`, and `--no-shuffle`. Open questions are skipped with a warning because they are not supported by the Moodle multichoice XML output.

### `moodle2json.py` (Moodle XML -> Quizz JSON)

```bash
# Convert a single Moodle XML file to Quizz JSON
python3 moodle2json.py LAB_1-1.xml -o out/LAB_1-1.json

# Convert all matching XML files into a directory
python3 moodle2json.py "exports/*.xml" --out-dir out/

# Merge multiple Moodle XML banks into one JSON document
python3 moodle2json.py exports/*.xml --merge -o out/merged.json
```

Supported options include `-o` / `--output`, `-d` / `--out-dir`, `--merge`, `--include-single`, `--skip-images`, `--no-points`, `--compact`, and metadata flags `--short-name`, `--full-name`, `--version`, `--date`, `--level`, `--source`, and `--language`. The converter can also recover common malformed Moodle exports where raw HTML tags or entities appear inside `<text>` elements.

---

## Lightweight TXT Format Reference

TXT files use optional `#` metadata comments, `[task]` headers, `(number)` question markers, and `*` prefixes on every correct answer:

```text
# Short name: LAN_SAMPLE
# Full name: LAN Sample Set
# Version: 1.0.0
# Date: 2026-12-12

[1]
(1)Which MAC address is the Ethernet broadcast address?
*FF:FF:FF:FF:FF:FF.
00:00:00:00:00:00.
01:00:5E:00:00:01.

[1]
(2)Which devices inspect Layer 2 MAC addresses when forwarding?
*Ethernet switch
*Network bridge
Multiport repeater hub
```

A question with one `*` line imports as `single`; two or more `*` lines import as `multi`.

---

## Image Handling Notice & Security

- Standard JSON/TXT question text here is text-only; `panel/js/convert_engine.js` automatically detects `<img ...>`, `@@PLUGINFILE@@`, and `data:image/` tags in Moodle XML (`questionContainsImages`) and reports skipped image-containing questions cleanly in `#chipSkippedImg` rather than producing broken markup.
- `panel/convert.php` requires admin authentication (`panel/auth.php`). All client-side HTML cleanup strips tags via `DOMParser` before saving server-side JSON/TXT into `questions/`.
