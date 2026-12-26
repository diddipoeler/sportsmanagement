#!/usr/bin/env python3
"""Verify retired field/rule/element paths and their native compatibility contracts."""
import argparse
import importlib.util
from pathlib import Path
import subprocess
import re

ROOT = Path(__file__).resolve().parents[2]
SPEC = importlib.util.spec_from_file_location(
    "builder", ROOT / ".github/scripts/build-joomla56-package.py")
BUILDER = importlib.util.module_from_spec(SPEC)
SPEC.loader.exec_module(BUILDER)


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--lint", action="store_true", help="Run PHP syntax checks on native classes")
    parser.add_argument("paths", nargs="*")
    args = parser.parse_args()
    expected = BUILDER.SOURCE_RETIRED_FORM_BRIDGE_HASHES
    cleanup = BUILDER.source_retired_cleanup_inventory(ROOT)
    additional = BUILDER.SOURCE_RETIRED_ADDITIONAL_FORM_ALIASES | BUILDER.SOURCE_RETIRED_ELEMENT_ALIASES | BUILDER.SOURCE_RETIRED_FINAL_FIELD_ALIAS
    placeholders = BUILDER.SOURCE_RETIRED_FIELD_PLACEHOLDER
    for path in args.paths or sorted(set(expected) | set(additional) | set(placeholders)):
        if (ROOT / path).exists() or (ROOT / path).is_symlink():
            raise SystemExit(f"Retired bridge restored: {path}")
        if path in placeholders:
            if Path(path) not in BUILDER.reviewed_obsolete_field_placeholder(ROOT) or path in cleanup:
                raise SystemExit(f"Retired placeholder is referenced or scheduled for upgrade deletion: {path}")
            print(f"Retired unused placeholder: {path}")
            continue
        if path in additional:
            alias, target, _, _ = additional[path]
            native = Path("admin/src") / (target.replace("\\", "/") + ".php")
            if Path(path) not in BUILDER.reviewed_retired_form_aliases(ROOT, {path: additional[path]}):
                raise SystemExit(f"Native target or alias {alias} missing: {path}")
            if path in cleanup:
                raise SystemExit(f"Unexpected production upgrade deletion: {path}")
        elif path in expected:
            native = BUILDER.native_form_bridge_target(ROOT, path)
            if native is None or cleanup.get(path) != expected[path]:
                raise SystemExit(f"Missing approved native target or upgrade checksum: {path}")
        else:
            raise SystemExit(f"Unreviewed retired bridge: {path}")
        native_file = ROOT / native
        text = native_file.read_text(encoding="utf-8")
        for marker in ("@version", "@author", "@copyright", "@license"):
            if marker not in text:
                raise SystemExit(f"Missing {marker}: {native}")
        if path in additional:
            if not re.search(r"@version\s+5\.6\.0\b", text) or not re.search(r"defined\(['\"]_JEXEC['\"]\)", text):
                raise SystemExit(f"Native version or access guard missing: {native}")
        if args.lint:
            subprocess.run(["php", "-l", str(native_file)], check=True)
        print(f"Retired {path} -> {native}")


if __name__ == "__main__":
    main()
