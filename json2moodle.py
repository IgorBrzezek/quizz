#!/usr/bin/env python3
"""Convert Quizz JSON question banks (single and multi) into Moodle XML format."""

from __future__ import annotations

import argparse
import glob
import json
import sys
import xml.etree.ElementTree as ET
from pathlib import Path
from typing import Any


def sanitize_xml_text(value: str) -> str:
    """Remove characters that are not allowed in XML 1.0 documents."""
    return "".join(
        ch
        for ch in str(value)
        if ch in "\t\n\r"
        or 0x20 <= ord(ch) <= 0xD7FF
        or 0xE000 <= ord(ch) <= 0xFFFD
        or 0x10000 <= ord(ch) <= 0x10FFFF
    )


def escape_xml(value: str) -> str:
    """Escape XML special characters for text nodes."""
    value = sanitize_xml_text(value)
    return (
        value.replace("&", "&amp;")
        .replace("<", "&lt;")
        .replace(">", "&gt;")
        .replace("'", "&apos;")
        .replace('"', "&quot;")
    )


def escape_cdata(value: str) -> str:
    """Safely encode CDATA termination sequences inside CDATA blocks."""
    return sanitize_xml_text(value).replace("]]>", "]]]]><![CDATA[>")


MULTI_TYPE_ALIASES = {"multi", "multiple", "wielokrotny", "wielokrotnego"}
OPEN_TYPE_ALIASES = {"open", "otwarte", "otwarty"}


def _parse_int_indices(raw: Any) -> list[int] | None:
    """Convert an int/scalar/list of answer indices to a list of ints."""
    if raw is None:
        return None
    values = raw if isinstance(raw, list) else [raw]
    indices: list[int] = []
    for value in values:
        if isinstance(value, bool):
            continue
        if isinstance(value, str):
            value = value.strip()
            if not value:
                continue
        try:
            indices.append(int(value))
        except (TypeError, ValueError):
            continue
    return indices


def normalize_correct_indices(raw_item: dict[str, Any]) -> tuple[bool, list[int]]:
    """Detect question mode (multi vs single) and return zero-based correct indices."""
    raw_type = str(raw_item.get("type") or raw_item.get("typ") or "").strip().lower()
    is_multi_type = raw_type in MULTI_TYPE_ALIASES

    list_keys = (
        "correct_answers",
        "correctAnswers",
        "poprawne_odpowiedzi",
        "correct_answer",
        "correctAnswer",
        "poprawna_odpowiedz",
    )
    for key in list_keys:
        val = raw_item.get(key)
        if isinstance(val, list):
            indices = _parse_int_indices(val)
            if indices:
                return (is_multi_type or len(indices) > 1), indices

    for key in ("correct_answer", "correctAnswer", "poprawna_odpowiedz", "correct_answers", "correctAnswers"):
        val = raw_item.get(key)
        if val is not None and not isinstance(val, list):
            indices = _parse_int_indices(val)
            if indices:
                return is_multi_type, indices[:1]

    return is_multi_type, [0]


def load_json_questions(path: Path) -> tuple[dict[str, str], list[dict[str, Any]], int]:
    """Load questions and optional metadata from a Quizz JSON file.

    Returns (metadata, normalized_closed_questions, skipped_open_count).
    """
    try:
        raw_text = path.read_text(encoding="utf-8-sig")
    except OSError as exc:
        raise ValueError(f"{path}: Cannot read file ({exc}).") from exc

    if raw_text.lstrip().startswith("<"):
        raise ValueError(
            f"{path}: This looks like Moodle XML, not Quizz JSON. "
            "Use moodle2json.py to convert Moodle XML into JSON."
        )

    try:
        data = json.loads(raw_text)
    except json.JSONDecodeError as exc:
        raise ValueError(
            f"{path}: Invalid JSON ({exc.msg} at line {exc.lineno}, column {exc.colno})."
        ) from exc

    meta: dict[str, str] = {}

    if isinstance(data, list):
        raw_list = data
    elif isinstance(data, dict):
        raw_list = data.get("questions") if isinstance(data.get("questions"), list) else data.get("pytania")
        if not isinstance(raw_list, list):
            raise ValueError(f"{path}: JSON object must contain a 'questions' (or 'pytania') list.")
        meta = {
            "short_name": str(data.get("short_name") or data.get("shortName") or data.get("nazwa_skrocona") or ""),
            "full_name": str(data.get("full_name") or data.get("fullName") or data.get("nazwa_pelna") or ""),
        }
    else:
        raise ValueError(f"{path}: Root JSON value must be a list or an object.")

    normalized: list[dict[str, Any]] = []
    skipped_open = 0

    for idx, item in enumerate(raw_list, start=1):
        if not isinstance(item, dict):
            continue
        raw_type = str(item.get("type") or item.get("typ") or "").strip().lower()
        if raw_type in OPEN_TYPE_ALIASES:
            skipped_open += 1
            continue

        options = item.get("answers")
        if not isinstance(options, list):
            options = item.get("odpowiedzi")
        if not isinstance(options, list):
            options = item.get("options")
        if not isinstance(options, list) or not options:
            raise ValueError(f"{path}: Question #{idx} has no non-empty answers list.")

        is_multi, correct_indices = normalize_correct_indices(item)
        valid_indices = list(dict.fromkeys(i for i in correct_indices if 0 <= i < len(options)))
        if not valid_indices:
            raise ValueError(
                f"{path}: Question #{idx} correct index {correct_indices} out of range for {len(options)} answers."
            )

        q_text = str(item.get("question") or item.get("pytanie") or f"Question {idx}")
        normalized.append(
            {
                "question": q_text,
                "options": [str(opt) for opt in options],
                "is_multi": is_multi,
                "correct_indices": valid_indices,
            }
        )

    return meta, normalized, skipped_open


def generate_moodle_xml(
    questions: list[dict[str, Any]],
    category: str = "",
    shuffle_answers: bool = True,
    penalty: str = "0.3333333",
) -> str:
    """Serialize normalized single/multi questions into Moodle XML multichoice format."""
    lines: list[str] = ['<?xml version="1.0" encoding="UTF-8"?>', "<quiz>"]

    if category.strip():
        cat_text = escape_xml(f"$course$/top/{category.strip()}")
        lines.extend(
            [
                '  <question type="category">',
                "    <category>",
                f"      <text>{cat_text}</text>",
                "    </category>",
                "  </question>",
                "",
            ]
        )

    shuffle_str = "true" if shuffle_answers else "false"

    for q_num, q in enumerate(questions, start=1):
        is_multi: bool = bool(q["is_multi"])
        options: list[str] = q["options"]
        correct_indices: list[int] = q["correct_indices"]
        q_text: str = q["question"]

        mode_label = "Multi" if is_multi else "Single"
        lines.extend(
            [
                f"  <!-- Question {q_num} ({mode_label}) -->",
                '  <question type="multichoice">',
                "    <name>",
                f"      <text>{escape_xml(f'Question {q_num}')}</text>",
                "    </name>",
                '    <questiontext format="html">',
                f"      <text><![CDATA[<p>{escape_cdata(q_text)}</p>]]></text>",
                "    </questiontext>",
                '    <generalfeedback format="html">',
                "      <text></text>",
                "    </generalfeedback>",
                "    <defaultgrade>1.0000000</defaultgrade>",
                f"    <penalty>{escape_xml(penalty)}</penalty>",
                "    <hidden>0</hidden>",
                f"    <single>{'false' if is_multi else 'true'}</single>",
                f"    <shuffleanswers>{shuffle_str}</shuffleanswers>",
                "    <answernumbering>abc</answernumbering>",
            ]
        )

        if not is_multi:
            correct_idx = correct_indices[0]
            for o_idx, opt in enumerate(options):
                frac = "100" if o_idx == correct_idx else "0"
                lines.extend(
                    [
                        f'    <answer fraction="{frac}" format="html">',
                        f"      <text><![CDATA[<p>{escape_cdata(opt)}</p>]]></text>",
                        '      <feedback format="html"><text></text></feedback>',
                        "    </answer>",
                    ]
                )
        else:
            c_count = max(1, len(set(correct_indices)))
            w_count = max(1, len(options) - c_count)
            pos_frac = f"{100.0 / c_count:.5f}"
            neg_frac = f"{-100.0 / w_count:.5f}"
            corr_set = set(correct_indices)

            for o_idx, opt in enumerate(options):
                frac = pos_frac if o_idx in corr_set else neg_frac
                lines.extend(
                    [
                        f'    <answer fraction="{frac}" format="html">',
                        f"      <text><![CDATA[<p>{escape_cdata(opt)}</p>]]></text>",
                        '      <feedback format="html"><text></text></feedback>',
                        "    </answer>",
                    ]
                )

        lines.extend(["  </question>", ""])

    lines.append("</quiz>")
    return "\n".join(lines) + "\n"


def resolve_input_files(patterns: list[str]) -> list[Path]:
    """Expand file paths, directories, or glob patterns into sorted unique JSON files."""
    resolved: list[Path] = []
    seen: set[Path] = set()

    for raw in patterns:
        p = Path(raw)
        candidates: list[Path]
        if p.is_dir():
            candidates = sorted(p.glob("*.json"))
        elif any(ch in raw for ch in "*?[]"):
            candidates = sorted(Path(m) for m in glob.glob(raw))
        else:
            candidates = [p]

        for c in candidates:
            rc = c.resolve()
            if rc not in seen:
                seen.add(rc)
                resolved.append(c)

    return resolved


def parse_args(argv: list[str]) -> argparse.Namespace:
    """Parse command-line options."""
    parser = argparse.ArgumentParser(
        description="Convert Quizz JSON question files (single and multi) to Moodle XML format."
    )
    parser.add_argument(
        "inputs",
        nargs="+",
        help="Input JSON file(s), directory, or glob pattern (e.g. questions/q_example_*.json).",
    )
    parser.add_argument(
        "-o",
        "--output",
        help="Output XML path (only valid for a single input file or together with --merge).",
    )
    parser.add_argument(
        "-d",
        "--out-dir",
        help="Output directory for per-file *.xml conversions (defaults to each input file's directory).",
    )
    parser.add_argument(
        "--merge",
        action="store_true",
        help="Merge all input files into one Moodle XML document (requires -o / --output).",
    )
    parser.add_argument(
        "--category",
        default="",
        help="Optional Moodle category name (<question type=\"category\">).",
    )
    parser.add_argument(
        "--no-shuffle",
        action="store_true",
        help="Set <shuffleanswers>false</shuffleanswers> instead of true.",
    )
    return parser.parse_args(argv)


def main(argv: list[str] | None = None) -> int:
    """CLI entry point."""
    args = parse_args(argv if argv is not None else sys.argv[1:])
    files = resolve_input_files(args.inputs)

    if not files:
        print("Error: No input JSON files found.", file=sys.stderr)
        return 1

    missing = [f for f in files if not f.is_file()]
    if missing:
        print(f"Error: Input file not found: {missing[0]}", file=sys.stderr)
        return 1

    if args.merge and not args.output:
        print("Error: --merge requires -o / --output.", file=sys.stderr)
        return 1

    if args.output and len(files) > 1 and not args.merge:
        print("Error: -o / --output with multiple input files requires --merge (or use --out-dir).", file=sys.stderr)
        return 1

    if args.merge:
        merged_questions: list[dict[str, Any]] = []
        for f in files:
            try:
                _, qs, skipped_open = load_json_questions(f)
            except ValueError as exc:
                print(f"Error: {exc}", file=sys.stderr)
                return 1
            if skipped_open:
                print(f"[WARN] {f}: skipped {skipped_open} open question(s) (unsupported in Moodle multichoice XML).", file=sys.stderr)
            merged_questions.extend(qs)

        if not merged_questions:
            print("Error: No single/multi questions found to convert.", file=sys.stderr)
            return 1

        xml_text = generate_moodle_xml(
            merged_questions,
            category=args.category,
            shuffle_answers=not args.no_shuffle,
        )
        ET.fromstring(xml_text)  # Self-check XML well-formedness before writing
        out_path = Path(args.output)
        out_path.parent.mkdir(parents=True, exist_ok=True)
        out_path.write_text(xml_text, encoding="utf-8")
        print(f"OK: wrote {len(merged_questions)} questions -> {out_path}")
        return 0

    out_dir = Path(args.out_dir) if args.out_dir else None
    if out_dir is not None:
        out_dir.mkdir(parents=True, exist_ok=True)

    converted_files = 0
    for f in files:
        try:
            meta, qs, skipped_open = load_json_questions(f)
        except ValueError as exc:
            print(f"Error: {exc}", file=sys.stderr)
            continue
        if skipped_open:
            print(f"[WARN] {f}: skipped {skipped_open} open question(s) (unsupported in Moodle multichoice XML).", file=sys.stderr)
        if not qs:
            print(f"[WARN] {f}: no single/multi questions to convert, skipping output.", file=sys.stderr)
            continue

        cat = args.category or meta.get("short_name", "")
        xml_text = generate_moodle_xml(
            qs,
            category=cat,
            shuffle_answers=not args.no_shuffle,
        )
        ET.fromstring(xml_text)  # Self-check XML well-formedness before writing

        if args.output:
            target = Path(args.output)
            target.parent.mkdir(parents=True, exist_ok=True)
        elif out_dir is not None:
            target = out_dir / f"{f.stem}.xml"
        else:
            target = f.with_suffix(".xml")

        if target.resolve() == f.resolve():
            print(f"Error: Refusing to overwrite input file {f} (choose a different -o / --out-dir).", file=sys.stderr)
            continue

        target.write_text(xml_text, encoding="utf-8")
        converted_files += 1
        print(f"OK: {f.name} -> {target} ({len(qs)} questions)")

    if converted_files == 0:
        print("Error: No JSON questions were converted.", file=sys.stderr)
        return 1

    return 0


if __name__ == "__main__":
    raise SystemExit(main())
