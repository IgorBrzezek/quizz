#!/usr/bin/env python3
"""Convert Moodle XML multichoice (multi) question banks into Quizz JSON multi format."""

from __future__ import annotations

import argparse
import datetime
import glob
import html
import json
import re
import sys
import xml.etree.ElementTree as ET
from html.parser import HTMLParser
from pathlib import Path
from typing import Any


class _HTMLTextExtractor(HTMLParser):
    """Strip HTML markup and preserve readable spacing."""

    _BLOCK_TAGS = {
        "br",
        "p",
        "div",
        "li",
        "tr",
        "td",
        "th",
        "h1",
        "h2",
        "h3",
        "h4",
        "h5",
        "h6",
        "blockquote",
        "pre",
    }

    def __init__(self) -> None:
        super().__init__(convert_charrefs=False)
        self._parts: list[str] = []

    def handle_starttag(self, tag: str, attrs: list[tuple[str, str | None]]) -> None:
        if tag.lower() in self._BLOCK_TAGS:
            self._parts.append(" ")

    def handle_endtag(self, tag: str) -> None:
        if tag.lower() in self._BLOCK_TAGS:
            self._parts.append(" ")

    def handle_data(self, data: str) -> None:
        self._parts.append(data)

    def handle_entityref(self, name: str) -> None:
        self._parts.append(html.unescape(f"&{name};"))

    def handle_charref(self, name: str) -> None:
        self._parts.append(html.unescape(f"&#{name};"))

    def get_text(self) -> str:
        return "".join(self._parts)


def clean_html(raw: str) -> str:
    """Convert Moodle HTML/CDATA text to clean single-line plain text."""
    if not raw:
        return ""
    extractor = _HTMLTextExtractor()
    try:
        extractor.feed(raw)
        extractor.close()
        text = extractor.get_text()
    except Exception:
        text = re.sub(r"<[^>]+>", " ", html.unescape(raw))
    text = text.replace("\xa0", " ")
    return re.sub(r"\s+", " ", text).strip()


def extract_text_node(parent: ET.Element | None, child_tag: str = "text") -> str:
    """Extract full text (including any nested inline markup) from a child <text> node."""
    if parent is None:
        return ""
    text_elem = parent.find(child_tag)
    if text_elem is None:
        return ""
    # If <text> contains unescaped inline XML/HTML tags instead of CDATA, serialize inner content.
    if len(text_elem) > 0:
        inner = (text_elem.text or "") + "".join(
            ET.tostring(sub, encoding="unicode") for sub in text_elem
        )
        return inner
    return text_elem.text or ""


def question_contains_images(q_elem: ET.Element) -> bool:
    """Detect embedded images or Moodle pluginfile attachments inside a <question>."""
    if q_elem.find(".//file") is not None:
        return True
    # ET.tostring escapes HTML stored inside CDATA (e.g. <img> becomes &lt;img&gt;),
    # so inspect both serialized XML and decoded text content.
    raw_xml = ET.tostring(q_elem, encoding="unicode")
    text_content = "\n".join(t for t in q_elem.itertext() if t)
    haystack = raw_xml + "\n" + text_content
    patterns = (
        r"<img\b[^>]*>",
        r"&lt;\s*img\b",
        r"data:image/",
        r"@@PLUGINFILE@@",
        r"<image\b[^>]*>",
        r"&lt;\s*image\b",
        r"<image_base64\b[^>]*>",
        r"&lt;\s*image_base64\b",
    )
    return any(re.search(pat, haystack, flags=re.IGNORECASE) for pat in patterns)


def compute_multi_points(option_count: int, correct_indices: list[int]) -> list[int | float]:
    """Compute per-option weights matching Quizz multi JSON convention."""
    corr_set = set(correct_indices)
    c_count = len(corr_set)
    w_count = option_count - c_count
    wrong_weight = round(-float(c_count) / float(w_count), 4) if w_count > 0 else 0.0

    points: list[int | float] = []
    for idx in range(option_count):
        if idx in corr_set:
            points.append(1)
        else:
            points.append(wrong_weight)
    return points


def extract_category_name(raw_cat: str) -> str:
    """Extract a clean short name from a Moodle category path like $course$/top/NAME."""
    cleaned = clean_html(raw_cat)
    if not cleaned:
        return ""
    cleaned = re.sub(r"^\$course\$/top/?", "", cleaned, flags=re.IGNORECASE).strip("/")
    if "/" in cleaned:
        cleaned = cleaned.rsplit("/", 1)[-1].strip()
    return cleaned


def _lxml_to_etree(node: Any) -> ET.Element | None:
    """Convert an lxml element tree node into a standard ElementTree element."""
    tag = getattr(node, "tag", None)
    if not isinstance(tag, str):
        return None
    elem = ET.Element(tag, {str(k): str(v) for k, v in node.attrib.items()})
    elem.text = node.text
    elem.tail = node.tail
    for child in node:
        converted = _lxml_to_etree(child)
        if converted is not None:
            elem.append(converted)
        elif getattr(child, "tail", None):
            if len(elem):
                elem[-1].tail = (elem[-1].tail or "") + child.tail
            else:
                elem.text = (elem.text or "") + child.tail
    return elem


_TEXT_ELEMENT_RE = re.compile(r"(?is)(<text(?:\s[^>]*)?>)(.*?)(</text>)")
_BARE_AMP_RE = re.compile(r"&(?!(?:amp|lt|gt|quot|apos|#\d+|#x[0-9A-Fa-f]+);)")


def _repair_moodle_xml_text(raw_text: str) -> str:
    """Repair common malformed Moodle exports where raw HTML/entities appear inside <text>."""
    def wrap_text(match: re.Match[str]) -> str:
        open_tag, content, close_tag = match.groups()
        if not content.strip() or content.lstrip().startswith("<![CDATA["):
            return match.group(0)
        has_raw_html = "<" in content
        has_bare_entity = bool(_BARE_AMP_RE.search(content))
        if not (has_raw_html or has_bare_entity):
            return match.group(0)
        safe = content.replace("]]>", "]]]]><![CDATA[>")
        return f"{open_tag}<![CDATA[{safe}]]>{close_tag}"

    repaired = _TEXT_ELEMENT_RE.sub(wrap_text, raw_text)

    # Escape bare ampersands outside CDATA sections (e.g. &nbsp; in non-text nodes).
    parts = re.split(r"(<!\[CDATA\[.*?\]\]>)", repaired, flags=re.DOTALL)
    for idx in range(0, len(parts), 2):
        parts[idx] = _BARE_AMP_RE.sub("&amp;", parts[idx])
    return "".join(parts)


def _parse_moodle_xml_tree(path: Path) -> ET.Element:
    """Parse Moodle XML strictly, with tolerant recovery for malformed exports."""
    try:
        return ET.parse(path).getroot()
    except ET.ParseError as parse_error:
        first_error = parse_error

    raw_bytes = path.read_bytes()
    try:
        raw_text = raw_bytes.decode("utf-8-sig")
    except UnicodeDecodeError:
        raw_text = raw_bytes.decode("latin-1", errors="replace")

    repaired_text = _repair_moodle_xml_text(raw_text)
    try:
        root = ET.fromstring(repaired_text)
        print(
            f"[WARN] {path}: XML is not well-formed ({first_error}); repaired raw HTML/entities inside <text>.",
            file=sys.stderr,
        )
        return root
    except ET.ParseError:
        pass

    try:
        from lxml import etree as LET  # type: ignore[import-not-found]
    except Exception:
        raise ValueError(f"{path}: Invalid XML ({first_error})") from first_error

    recovered_root = None
    for candidate in (repaired_text.encode("utf-8"), raw_bytes):
        try:
            parser = LET.XMLParser(recover=True, huge_tree=True, resolve_entities=False, no_network=True)
            recovered_root = LET.fromstring(candidate, parser)
            if recovered_root is not None:
                break
        except Exception:
            recovered_root = None

    if recovered_root is None:
        raise ValueError(f"{path}: Invalid XML ({first_error})") from first_error

    if getattr(recovered_root, "tag", None) != "quiz":
        quiz_node = recovered_root.find(".//quiz")
        if quiz_node is not None:
            recovered_root = quiz_node

    root = _lxml_to_etree(recovered_root)
    if root is None:
        raise ValueError(f"{path}: Invalid XML ({first_error})") from first_error

    print(
        f"[WARN] {path}: XML is not well-formed ({first_error}); recovered using tolerant parser.",
        file=sys.stderr,
    )
    return root


def load_moodle_xml_questions(
    path: Path,
    include_single: bool = False,
    skip_images: bool = False,
    include_points: bool = True,
) -> tuple[dict[str, str], list[dict[str, Any]], dict[str, int]]:
    """Parse Moodle XML and return (metadata, multi_questions, stats)."""
    root = _parse_moodle_xml_tree(path)
    if root.tag != "quiz":
        raise ValueError(f"{path}: Root XML element must be <quiz>, got <{root.tag}>.")

    meta: dict[str, str] = {"category": ""}
    stats = {
        "skipped_single": 0,
        "skipped_other": 0,
        "skipped_images": 0,
    }
    questions: list[dict[str, Any]] = []

    for q_elem in root.findall("question"):
        q_type = (q_elem.get("type") or "").strip().lower()

        if q_type == "category":
            cat_raw = extract_text_node(q_elem.find("category"), "text")
            cat_name = extract_category_name(cat_raw)
            if cat_name and not meta["category"]:
                meta["category"] = cat_name
            continue

        if q_type != "multichoice":
            stats["skipped_other"] += 1
            continue

        ans_elems = q_elem.findall("answer")
        if not ans_elems:
            stats["skipped_other"] += 1
            continue

        single_raw = (q_elem.findtext("single") or "").strip().lower()
        positive_count = 0
        for a_elem in ans_elems:
            try:
                frac = float((a_elem.get("fraction") or "0").strip())
            except ValueError:
                frac = 0.0
            if frac > 0:
                positive_count += 1

        # In Moodle XML, <single>false</single> marks multiple-answer questions.
        # If <single> is omitted, treat >1 positive fractions as multi-choice.
        if single_raw in ("false", "0", "no"):
            is_multi = True
        elif single_raw in ("true", "1", "yes"):
            is_multi = False
        else:
            is_multi = positive_count > 1

        if not is_multi and not include_single:
            stats["skipped_single"] += 1
            continue

        if skip_images and question_contains_images(q_elem):
            stats["skipped_images"] += 1
            continue

        q_num = len(questions) + 1
        raw_qtext = extract_text_node(q_elem.find("questiontext"), "text")
        if not raw_qtext.strip():
            raw_qtext = extract_text_node(q_elem.find("name"), "text")
        q_text = clean_html(raw_qtext) or f"Question {q_num}"

        answers: list[str] = []
        correct_indices: list[int] = []
        best_idx = 0
        max_fraction = float("-inf")

        for a_idx, a_elem in enumerate(ans_elems):
            ans_text = clean_html(extract_text_node(a_elem, "text")) or f"Option {a_idx + 1}"
            answers.append(ans_text)

            try:
                frac = float((a_elem.get("fraction") or "0").strip())
            except ValueError:
                frac = 0.0

            if frac > 0:
                correct_indices.append(a_idx)
            if frac > max_fraction:
                max_fraction = frac
                best_idx = a_idx

        if not correct_indices:
            print(
                f"[WARN] {path}: Question #{q_num} has no answer with fraction > 0; defaulting to index {best_idx}.",
                file=sys.stderr,
            )
            correct_indices = [best_idx]

        item: dict[str, Any] = {
            "task_number": 1,
            "question_number": q_num,
            "type": "multi",
            "question": q_text,
            "answers": answers,
            "correct_answers": correct_indices,
            "correct_answer": correct_indices,
        }
        if include_points:
            item["points"] = compute_multi_points(len(answers), correct_indices)

        questions.append(item)

    return meta, questions, stats


def build_json_document(
    questions: list[dict[str, Any]],
    short_name: str,
    full_name: str,
    version: str,
    date_str: str,
    level: str,
    source: str,
    language: str,
) -> dict[str, Any]:
    """Build the top-level Quizz JSON multi structure."""
    # Ensure sequential question_number after any merging
    renumbered: list[dict[str, Any]] = []
    for idx, q in enumerate(questions, start=1):
        entry = dict(q)
        entry["question_number"] = idx
        renumbered.append(entry)

    return {
        "short_name": short_name,
        "full_name": full_name,
        "version": version,
        "date": date_str,
        "level": level,
        "source": source,
        "category": "multi",
        "type": "multi",
        "language": language,
        "questions": renumbered,
    }


def resolve_input_files(patterns: list[str]) -> list[Path]:
    """Expand file paths, directories, or glob patterns into sorted unique XML files."""
    resolved: list[Path] = []
    seen: set[Path] = set()

    for raw in patterns:
        p = Path(raw)
        candidates: list[Path]
        if p.is_dir():
            candidates = sorted(p.glob("*.xml"))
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
    today = datetime.date.today().isoformat()
    parser = argparse.ArgumentParser(
        description="Convert Moodle XML multichoice (multi) question files into Quizz JSON multi format."
    )
    parser.add_argument(
        "inputs",
        nargs="+",
        help="Input Moodle XML file(s), directory, or glob pattern (e.g. exports/*.xml).",
    )
    parser.add_argument(
        "-o",
        "--output",
        help="Output JSON path (only valid for a single input file or together with --merge).",
    )
    parser.add_argument(
        "-d",
        "--out-dir",
        help="Output directory for per-file *.json conversions (defaults to each input file's directory).",
    )
    parser.add_argument(
        "--merge",
        action="store_true",
        help="Merge all input files into one Quizz JSON multi document (requires -o / --output).",
    )
    parser.add_argument(
        "--short-name",
        default="",
        help="Set metadata short_name (defaults to Moodle category or uppercase input filename).",
    )
    parser.add_argument(
        "--full-name",
        default="",
        help="Set metadata full_name (defaults to short_name or input filename).",
    )
    parser.add_argument(
        "--version",
        default="1.0.0",
        help="Set question bank version metadata (default: 1.0.0).",
    )
    parser.add_argument(
        "--date",
        default=today,
        help=f"Set metadata date YYYY-MM-DD (default: {today}).",
    )
    parser.add_argument(
        "--level",
        default="3.0",
        help="Set difficulty level metadata (default: 3.0).",
    )
    parser.add_argument(
        "--source",
        default="exercises",
        choices=["exercises", "lectures", "examples"],
        help="Set metadata source (default: exercises).",
    )
    parser.add_argument(
        "--language",
        default="EN",
        help="Set question bank language code, e.g. EN or PL (default: EN).",
    )
    parser.add_argument(
        "--include-single",
        action="store_true",
        help="Also convert Moodle <single>true</single> multichoice questions into JSON multi entries.",
    )
    parser.add_argument(
        "--skip-images",
        action="store_true",
        help="Skip questions that contain embedded images or @@PLUGINFILE@@ attachments.",
    )
    parser.add_argument(
        "--no-points",
        action="store_true",
        help="Omit per-answer 'points' arrays from the output JSON.",
    )
    parser.add_argument(
        "--compact",
        action="store_true",
        help="Write compact JSON instead of pretty-printed indentation.",
    )
    return parser.parse_args(argv)


def _print_warnings(path: Path, stats: dict[str, int]) -> None:
    if stats["skipped_single"]:
        print(
            f"[WARN] {path}: skipped {stats['skipped_single']} single-choice question(s) (pass --include-single to convert them).",
            file=sys.stderr,
        )
    if stats["skipped_other"]:
        print(
            f"[WARN] {path}: skipped {stats['skipped_other']} non-multichoice question(s).",
            file=sys.stderr,
        )
    if stats["skipped_images"]:
        print(
            f"[WARN] {path}: skipped {stats['skipped_images']} question(s) containing images.",
            file=sys.stderr,
        )


def _dump_json(doc: dict[str, Any], compact: bool) -> str:
    if compact:
        return json.dumps(doc, ensure_ascii=False) + "\n"
    return json.dumps(doc, indent=2, ensure_ascii=False) + "\n"


def main(argv: list[str] | None = None) -> int:
    """CLI entry point."""
    args = parse_args(argv if argv is not None else sys.argv[1:])
    files = resolve_input_files(args.inputs)

    if not files:
        print("Error: No input XML files found.", file=sys.stderr)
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

    lang = args.language.strip().upper() or "EN"

    if args.merge:
        merged_questions: list[dict[str, Any]] = []
        first_category = ""
        for f in files:
            try:
                meta, qs, stats = load_moodle_xml_questions(
                    f,
                    include_single=args.include_single,
                    skip_images=args.skip_images,
                    include_points=not args.no_points,
                )
            except (OSError, ValueError) as exc:
                print(f"Error: {exc}", file=sys.stderr)
                return 1
            _print_warnings(f, stats)
            if not first_category and meta.get("category"):
                first_category = meta["category"]
            merged_questions.extend(qs)

        if not merged_questions:
            print("Error: No multi questions found to convert.", file=sys.stderr)
            return 1

        out_path = Path(args.output)
        short_name = args.short_name.strip() or first_category or out_path.stem.upper()
        full_name = args.full_name.strip() or short_name
        doc = build_json_document(
            merged_questions,
            short_name=short_name,
            full_name=full_name,
            version=args.version,
            date_str=args.date,
            level=args.level,
            source=args.source,
            language=lang,
        )
        json_text = _dump_json(doc, compact=args.compact)
        json.loads(json_text)  # Self-check valid JSON before writing
        out_path.parent.mkdir(parents=True, exist_ok=True)
        out_path.write_text(json_text, encoding="utf-8")
        print(f"OK: wrote {len(merged_questions)} multi questions -> {out_path}")
        return 0

    out_dir = Path(args.out_dir) if args.out_dir else None
    if out_dir is not None:
        out_dir.mkdir(parents=True, exist_ok=True)

    converted_files = 0
    for f in files:
        try:
            meta, qs, stats = load_moodle_xml_questions(
                f,
                include_single=args.include_single,
                skip_images=args.skip_images,
                include_points=not args.no_points,
            )
        except (OSError, ValueError) as exc:
            print(f"Error: {exc}", file=sys.stderr)
            continue
        _print_warnings(f, stats)
        if not qs:
            print(f"[WARN] {f}: no multi questions to convert, skipping output.", file=sys.stderr)
            continue

        short_name = args.short_name.strip() or meta.get("category") or f.stem.upper()
        full_name = args.full_name.strip() or short_name
        doc = build_json_document(
            qs,
            short_name=short_name,
            full_name=full_name,
            version=args.version,
            date_str=args.date,
            level=args.level,
            source=args.source,
            language=lang,
        )
        json_text = _dump_json(doc, compact=args.compact)
        json.loads(json_text)  # Self-check valid JSON before writing

        if args.output:
            target = Path(args.output)
            target.parent.mkdir(parents=True, exist_ok=True)
        elif out_dir is not None:
            target = out_dir / f"{f.stem}.json"
        else:
            target = f.with_suffix(".json")

        target.write_text(json_text, encoding="utf-8")
        converted_files += 1
        print(f"OK: {f.name} -> {target} ({len(qs)} multi questions)")

    if converted_files == 0:
        print("Error: No multi questions found to convert.", file=sys.stderr)
        return 1

    return 0


if __name__ == "__main__":
    raise SystemExit(main())
