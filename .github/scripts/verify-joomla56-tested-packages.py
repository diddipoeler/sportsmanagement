#!/usr/bin/env python3
"""Verify the exact three installer ZIPs against all eight successful CI reports."""
import argparse
import hashlib
from pathlib import Path
import re

ASSETS = (
    "com_sportsmanagement-joomla5-6.zip",
    "com_sportsmanagement-component-only-joomla5-6.zip",
    "pkg_sportsmanagement_modules-joomla5-6.zip",
)
REPORTS = tuple(
    f"tested-packages-{joomla}-{mode}{suffix}"
    for joomla in (5, 6)
    for mode in ("full", "split")
    for suffix in ("", "-upgrade")
)
REPORT_FILE = "tested-packages.sha256"


def checksum(path):
    with path.open("rb") as stream:
        return hashlib.file_digest(stream, "sha256").hexdigest()


def read_report(path):
    """Reject missing, repeated, unexpected, or malformed archive names."""
    result = {}
    for line in path.read_text(encoding="ascii").splitlines():
        match = re.fullmatch(r"([0-9a-f]{64}) [ *]([a-z0-9_.-]+)", line)
        if not match:
            raise ValueError(f"{path}: malformed checksum line")
        digest, name = match.groups()
        if name not in ASSETS or name in result:
            raise ValueError(f"{path}: unexpected or duplicate archive {name}")
        result[name] = digest
    if set(result) != set(ASSETS):
        raise ValueError(f"{path}: incomplete archive inventory")
    return result


def verify(dist, reports):
    expected = {name: checksum(dist / name) for name in ASSETS}
    found = {path.name for path in reports.iterdir()}
    if found != set(REPORTS):
        raise ValueError(f"Incorrect installation matrix: missing={sorted(set(REPORTS) - found)}, "
                         f"unexpected={sorted(found - set(REPORTS))}")
    for name in REPORTS:
        actual = read_report(reports / name / REPORT_FILE)
        if actual != expected:
            mismatches = [asset for asset in ASSETS if actual[asset] != expected[asset]]
            raise ValueError(f"{name}: release ZIP mismatch: {mismatches}")
        print(f"Verified all three archives: {name}")
    (dist / REPORT_FILE).write_text(
        "".join(f"{expected[name]}  {name}\n" for name in ASSETS),
        encoding="ascii",
    )


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--dist", type=Path, required=True)
    parser.add_argument("--reports", type=Path, required=True)
    args = parser.parse_args()
    verify(args.dist, args.reports)
