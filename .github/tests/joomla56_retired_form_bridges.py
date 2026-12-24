#!/usr/bin/env python3
"""Verify retired form paths, their native alias targets and cleanup hashes."""
import argparse
import importlib.util
from pathlib import Path
import subprocess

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
    for path in args.paths or sorted(expected):
        if path not in expected:
            raise SystemExit(f"Unreviewed retired bridge: {path}")
        native = BUILDER.native_form_bridge_target(ROOT, path)
        if (ROOT / path).exists() or (ROOT / path).is_symlink() or native is None:
            raise SystemExit(f"Retired bridge restored or native alias missing: {path}")
        if cleanup.get(path) != expected[path]:
            raise SystemExit(f"Missing approved upgrade checksum: {path}")
        native_file = ROOT / native
        text = native_file.read_text(encoding="utf-8")
        for marker in ("@version", "@author", "@copyright", "@license"):
            if marker not in text:
                raise SystemExit(f"Missing {marker}: {native}")
        if args.lint:
            subprocess.run(["php", "-l", str(native_file)], check=True)
        print(f"Retired {path} -> {native}")


if __name__ == "__main__":
    main()
