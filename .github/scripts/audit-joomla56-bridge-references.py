#!/usr/bin/env python3
"""Inventory source references before retiring reviewed Joomla 5/6 bridges.

Conservative textual audit, not a proof of runtime reachability. Native
namesakes and dynamically assembled paths require manual review.
"""
import argparse
from collections import defaultdict
import importlib.util
import json
import os
from pathlib import Path, PurePosixPath
import re
import subprocess
import xml.etree.ElementTree as ET

ROOT = Path(__file__).resolve().parents[2]
ALIAS = re.compile(r"""\bclass_alias\s*\(\s*[^,\n]+,\s*['"]([a-zA-Z_]\w*)['"]""")
FUNCTION = re.compile(r"\bfunction\s+([a-zA-Z_]\w*)\s*\(")
TEXT_SUFFIXES = {".php", ".inc", ".phtml", ".xml", ".py", ".yml", ".yaml", ".sh",
                 ".json", ".js", ".cjs", ".md", ".txt", ".ini", ".sql", ".html"}


def inventory(root):
    spec = importlib.util.spec_from_file_location(
        "builder", root / ".github/scripts/build-joomla56-package.py")
    builder = importlib.util.module_from_spec(spec)
    spec.loader.exec_module(builder)
    manifest = ET.parse(root / "sportsmanagement.xml").getroot()
    entries, manifests = builder.reviewed_native_entrypoint_trial(root, manifest)
    standard, _ = builder.experimental_native_helper_bridges(root, manifest, manifests)
    extended, _ = builder.experimental_native_helper_bridges(root, manifest, manifests, extended=True)
    return {path: "regular" if path in entries | standard else "reduced"
            for path in sorted(entries | extended) if (root / path).is_file()}


def category(path, candidate):
    if path.parts[0] == ".github":
        return "ci"
    if path.suffix.lower() in {".md", ".txt"}:
        return "documentation"
    if (path.parent == candidate.parent and path.suffix.lower() == ".xml"
            and path.stem == candidate.parent.name):
        return "manifest"
    return "source"


def scan(root, candidates, paths):
    """Report each matching tracked path once per candidate and category."""
    terms = defaultdict(set)
    local_helpers = {}
    report = {}
    for candidate, stage in candidates.items():
        content = (root / candidate).read_text(encoding="utf-8", errors="replace")
        aliases = sorted(set(ALIAS.findall(content) + FUNCTION.findall(content)))
        report[candidate] = {"stage": stage, "symbols": aliases,
                             "source": [], "manifest": [], "ci": [],
                             "documentation": [], "bridge": []}
        if candidate.name == "helper.php":
            terms[str(PurePosixPath(candidate.parent.name) / candidate.name).lower()].add(candidate)
            local_helpers[candidate.parent] = candidate
        else:
            terms[candidate.name.lower()].add(candidate)
        for symbol in aliases:
            terms[symbol.lower()].add(candidate)
    if not terms:
        return {}
    # Do not count ordinary words such as historical or technical as a
    # reference to the short legacy iCal class name.
    pattern = re.compile("|".join(
        r"(?<!\w)" + re.escape(term) + r"(?!\w)" if term.isidentifier() else re.escape(term)
        for term in sorted(terms, key=len, reverse=True)), re.IGNORECASE)
    for path in sorted(set(paths)):
        if path.suffix.lower() not in TEXT_SUFFIXES:
            continue
        file = root / path
        if not file.is_file() or file.is_symlink():
            continue
        content = file.read_text(encoding="utf-8", errors="replace")
        matches = set()
        for item in pattern.finditer(content):
            matches.update(terms[item.group().lower()])
        if "helper.php" in content.lower():
            for parent in path.parents:
                if parent in local_helpers:
                    matches.add(local_helpers[parent])
        for candidate in matches - {path}:
            kind = "bridge" if path in candidates else category(path, candidate)
            report[candidate][kind].append(str(path))
    return {str(path): item for path, item in report.items()}


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--root", type=Path, default=ROOT)
    parser.add_argument("--output", type=Path, required=True)
    args = parser.parse_args()
    root = args.root.resolve()
    paths = [PurePosixPath(os.fsdecode(path)) for path in
             subprocess.check_output(["git", "ls-files", "-z"], cwd=root).split(b"\0") if path]
    report = scan(root, inventory(root), paths)
    args.output.parent.mkdir(parents=True, exist_ok=True)
    args.output.write_text(json.dumps(report, indent=2, ensure_ascii=False) + "\n", encoding="utf-8")
    lines = ["### Legacy source retirement inventory",
             "Potential textual references (including native namesakes); no files deleted.",
             "| Bridge | Package | Source | CI | Manifest | Other bridges |",
             "|---|---|---:|---:|---:|---:|"]
    for path, item in report.items():
        lines.append(f"| {path} | {item['stage']} | {len(item['source'])} | "
                     f"{len(item['ci'])} | {len(item['manifest'])} | {len(item['bridge'])} |")
    text = "\n".join(lines) + "\n"
    print(text)
    if os.environ.get("GITHUB_STEP_SUMMARY"):
        with open(os.environ["GITHUB_STEP_SUMMARY"], "a", encoding="utf-8") as summary:
            summary.write(text)


if __name__ == "__main__":
    main()
