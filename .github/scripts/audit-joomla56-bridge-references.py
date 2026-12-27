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
BRIDGE_ALIAS = re.compile(r"""::load\w*\(\s*['"][^'"]+['"]\s*,\s*['"](sportsmanagement\w+)['"]""", re.IGNORECASE)
DECLARED_CLASS = re.compile(r"\bclass\s+(xml_parser\w+)\b", re.IGNORECASE)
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
    report = {path: "regular" if path in entries | standard else "reduced"
              for path in sorted(entries | extended) if (root / path).is_file()}

    for path in builder.reviewed_unused_module_helpers(root):
        report[path] = "reduced"

    # Every candidate below is already guarded by the standard installer
    # selector. This is a source review inventory, never a deletion list.
    for selector in (
            builder.retired_import_helper_trial, builder.retired_installer_helper_trial,
            builder.duplicate_legacy_menu_metadata, builder.legacy_agegroup_layout_bridges,
            builder.legacy_season_layout_bridges, builder.reviewed_admin_list_layout_bridges,
            builder.reviewed_administrator_view_bridges, builder.reviewed_administrator_mvc_bridges,
            builder.reviewed_table_bridges, builder.reviewed_site_layout_bridges,
            builder.reviewed_site_view_bridges, builder.reviewed_site_model_bridges,
            builder.reviewed_site_controller_bridges, builder.standard_admin_form_exclusions,
            builder.reviewed_admin_form_bridges, builder.reviewed_admin_form_duplicates,
            builder.reviewed_admin_migrated_forms, builder.reviewed_admin_form_revisions):
        for path in selector(root):
            report[path] = "regular"
    for path in (*builder.SOURCE_RETIRED_SITE_FORMS, *builder.SOURCE_RETIRED_MENU_METADATA,
                 *builder.SOURCE_RETIRED_ADMIN_FORMS, *builder.SOURCE_RETIRED_FORM_BRIDGE_HASHES,
                 *builder.SOURCE_RETIRED_ADMIN_LAYOUTS, *builder.SOURCE_RETIRED_SITE_LAYOUTS, *builder.SOURCE_RETIRED_VIEW_HASHES, *builder.SOURCE_RETIRED_MVC_HASHES,
                 *builder.SOURCE_RETIRED_MVC_LIBRARY_BRIDGES, *builder.SOURCE_RETIRED_OBSOLETE_HELPERS, *builder.SOURCE_RETIRED_PLATFORM_LIBRARIES,
                 *builder.SOURCE_RETIRED_ADDITIONAL_ADMIN_FORMS, *builder.SOURCE_RETIRED_ADDITIONAL_FORM_ALIASES,
                 *builder.SOURCE_RETIRED_ELEMENT_ALIASES, *builder.SOURCE_RETIRED_ADDITIONAL_SITE_FORMS,
                 *builder.SOURCE_RETIRED_MODULE_HELPERS, *builder.SOURCE_RETIRED_SPECIAL_MVC_BRIDGES, *builder.SOURCE_RETIRED_SITE_SPECIAL_RUNTIME, *builder.SOURCE_RETIRED_FINAL_FIELD_BRIDGES, *builder.SOURCE_RETIRED_UNINSTALLED_ADMIN_DUPLICATES, *builder.SOURCE_RETIRED_LEGACY_RUNTIME, *builder.SOURCE_RETIRED_FINAL_ADMIN_FORMS, *builder.SOURCE_RETIRED_FINAL_FIELD_ALIAS, *builder.SOURCE_RETIRED_FORM_SCRIPT,
                 *builder.SOURCE_RETIRED_FIELD_PLACEHOLDER, *builder.SOURCE_RETIRED_REMAINING_ADMIN_FORMS, "admin/helpers/xml_parser.php"):
        report[PurePosixPath(path)] = "source-retired"
    return dict(sorted(report.items()))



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
    mvc_paths = defaultdict(set)
    directories = defaultdict(set)
    symbols = defaultdict(set)
    local_helpers = {}
    report = {}
    for candidate, stage in candidates.items():
        file = root / candidate
        content = file.read_text(encoding="utf-8", errors="replace") if file.is_file() else ""
        qualified_path = (candidate.parts[0] in {"admin", "site"}
                          and (candidate.parts[1] in {"views", "models", "controllers", "tables"}
                               or candidate.parts[1:3] == ("libraries", "sportsmanagement")))
        if qualified_path:
            # Generic names like default.php, team.php and edit.xml are also
            # used by native MVC; only report qualified paths and legacy aliases.
            aliases = sorted(set(ALIAS.findall(content) + BRIDGE_ALIAS.findall(content)))
            if (not content and candidate.parts[1:3] in (("models", "fields"), ("models", "rules"))
                    and stage == "source-retired"):
                aliases = ["JForm" + candidate.parts[2][:-1] + candidate.stem]
        elif candidate.name == "xml_parser.php":
            aliases = sorted(set(DECLARED_CLASS.findall(content))) or [
                "xml_parser_class", "xml_parser_handler_class"]
        else:
            aliases = sorted(set(ALIAS.findall(content) + FUNCTION.findall(content)))
        report[candidate] = {"stage": stage, "symbols": aliases,
                             "source": [], "manifest": [], "ci": [],
                             "documentation": [], "bridge": [], "dynamic_source": [], "dynamic_ci": []}
        if qualified_path:
            mvc_paths[candidate.as_posix().lower()].add(candidate)
            mvc_paths[PurePosixPath(*candidate.parts[1:]).as_posix().lower()].add(candidate)
            for parent in candidate.parents:
                if len(parent.parts) >= 2:
                    directories[parent.as_posix().lower()].add(candidate)
        elif candidate.name == "helper.php":
            terms[str(PurePosixPath(candidate.parent.name) / candidate.name).lower()].add(candidate)
            local_helpers[candidate.parent] = candidate
        else:
            terms[candidate.name.lower()].add(candidate)
        for symbol in aliases:
            symbols[symbol.lower()].add(candidate)
    if not (terms or mvc_paths or symbols):
        return {}
    # Use token lookups for the large MVC inventory instead of a giant regular
    # expression of hundreds of legacy class names and paths.
    pattern = re.compile("|".join(re.escape(term) for term in
                                  sorted(terms, key=len, reverse=True)), re.IGNORECASE) if terms else None
    mvc_pattern = re.compile(
        r"(?:admin/|site/)?(?:views|models|controllers|tables|libraries/sportsmanagement)/[a-z0-9_./-]+\.(?:php|xml)\b",
        re.IGNORECASE)
    # Report directory literals followed by interpolation/globs or by a
    # closing quote (for example ["admin/forms", "admin/models/forms"]).
    # These are advisory because a directory use may target only one sibling.
    dynamic_pattern = re.compile(
        r"""(?:admin|site)/(?:views|models|controllers|tables)(?:/[a-z0-9_-]+)*(?=/[$*{]|['"])""",
        re.IGNORECASE)
    symbol_pattern = re.compile(r"\b[a-zA-Z_]\w*\b")
    for path in sorted(set(paths)):
        if path.suffix.lower() not in TEXT_SUFFIXES:
            continue
        file = root / path
        if not file.is_file() or file.is_symlink():
            continue
        content = file.read_text(encoding="utf-8", errors="replace")
        matches = set()
        if pattern:
            for item in pattern.finditer(content):
                matches.update(terms[item.group().lower()])
        if mvc_paths:
            for item in mvc_pattern.finditer(content):
                matches.update(mvc_paths.get(item.group().lower(), ()))
        if symbols:
            for item in symbol_pattern.finditer(content):
                matches.update(symbols.get(item.group().lower(), ()))
        if "helper.php" in content.lower():
            for parent in path.parents:
                if parent in local_helpers:
                    matches.add(local_helpers[parent])
        dynamic_matches = set()
        for item in dynamic_pattern.finditer(content):
            dynamic_matches.update(directories.get(item.group().lower(), ()))
        if path.parts[0] == ".github":
            dynamic_kind = "dynamic_ci"
        elif path.suffix.lower() not in {".md", ".txt"}:
            dynamic_kind = "dynamic_source"
        else:
            dynamic_kind = None
        if dynamic_kind:
            for candidate in dynamic_matches - {path} - matches:
                report[candidate][dynamic_kind].append(str(path))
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
             "Potential textual and dynamic-directory references (including native namesakes); no files deleted.",
             "| Bridge | Package | Source | CI | Manifest | Other bridges | Dynamic source | Dynamic CI |",
             "|---|---|---:|---:|---:|---:|---:|---:|"]
    for path, item in report.items():
        lines.append(f"| {path} | {item['stage']} | {len(item['source'])} | "
                     f"{len(item['ci'])} | {len(item['manifest'])} | {len(item['bridge'])} | "
                     f"{len(item['dynamic_source'])} | {len(item['dynamic_ci'])} |")
    text = "\n".join(lines) + "\n"
    print(text)
    if os.environ.get("GITHUB_STEP_SUMMARY"):
        with open(os.environ["GITHUB_STEP_SUMMARY"], "a", encoding="utf-8") as summary:
            summary.write(text)


if __name__ == "__main__":
    main()
