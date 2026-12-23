#!/usr/bin/env python3
"""Reject reviewed Bootstrap 3 class tokens in frontend configuration values."""
from pathlib import Path
import re
import sys

ROOT = Path(__file__).resolve().parents[2]
LEGACY = {"img-rounded", "img-circle", "table-condensed", "btn-default",
          "pull-right", "pull-left"}
ATTRIBUTE = re.compile(r"""\b(?:default|value)\s*=\s*(["'])(.*?)\1""", re.DOTALL)


def main():
    files = sorted((ROOT / "site/settings/default").glob("*.xml"))
    if not files:
        print("No frontend settings found", file=sys.stderr)
        return 1
    errors = []
    for path in files:
        source = path.read_text(encoding="utf-8-sig")
        # Preserve line numbers while ignoring XML comments.
        source = re.sub(r"<!--.*?-->", lambda m: "\n" * m.group().count("\n"),
                        source, flags=re.DOTALL)
        for match in ATTRIBUTE.finditer(source):
            tokens = LEGACY.intersection(match.group(2).split())
            if tokens:
                line = source.count("\n", 0, match.start()) + 1
                errors.append(f"{path.relative_to(ROOT)}:{line}: {', '.join(sorted(tokens))}")
    for error in errors:
        print(error, file=sys.stderr)
    print(f"Checked {len(files)} frontend settings files; {len(errors)} legacy class values")
    return int(bool(errors))


if __name__ == "__main__":
    sys.exit(main())
