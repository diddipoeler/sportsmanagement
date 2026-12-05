#!/usr/bin/env python3
"""Inventory identical files in a Joomla installation archive without modifying it."""

import argparse
from collections import defaultdict
import hashlib
from pathlib import Path, PurePosixPath
import zipfile


def audit(archive_path, output):
    """Group regular archive entries by size and SHA-256, then write a review report.

    Equal content is not proof that distinct runtime paths can be removed.
    Empty files are included because they also consume hosting file entries.
    """
    groups = defaultdict(list)
    with zipfile.ZipFile(archive_path) as archive:
        by_size = defaultdict(list)
        for info in archive.infolist():
            if not info.is_dir():
                by_size[info.file_size].append(info)
        for size, entries in by_size.items():
            if len(entries) < 2:
                continue
            for info in entries:
                digest = hashlib.sha256()
                with archive.open(info) as stream:
                    for chunk in iter(lambda: stream.read(1024 * 1024), b""):
                        digest.update(chunk)
                groups[(size, digest.hexdigest())].append(info.filename)

    duplicates = [(size, digest, sorted(names))
                  for (size, digest), names in groups.items() if len(names) > 1]
    duplicates.sort(key=lambda group: (-(len(group[2]) - 1) * group[0], -len(group[2]), group[2]))
    extra_files = sum(len(names) - 1 for _, _, names in duplicates)
    extra_bytes = sum(size * (len(names) - 1) for size, _, names in duplicates)
    lines = [
        "# Joomla package duplicate inventory",
        "",
        f"Archive: {archive_path.name}",
        f"Identical-content groups: {len(duplicates):,}",
        f"Additional identical entries: {extra_files:,}",
        f"Additional uncompressed bytes: {extra_bytes:,}",
        "",
        "These are theoretical upper bounds, not safe deletion estimates.",
        "Different paths may be required by Joomla, third-party libraries or user-facing media.",
        "No archive or source files were changed.",
        "",
    ]
    # Attribute each group once, even when it spans several roots or suffixes.
    # Mixed groups remain separate rather than assigning an arbitrary retained copy.
    categories = defaultdict(lambda: [0, 0, 0])
    locations = defaultdict(lambda: [0, 0, 0])
    for size, _, names in duplicates:
        suffixes = {PurePosixPath(name).suffix.lower() or "(none)" for name in names}
        roots = {"/".join(PurePosixPath(name).parts[:2])
                 if len(PurePosixPath(name).parts) > 2
                 else PurePosixPath(name).parts[0] for name in names}
        if all(PurePosixPath(name).name.lower() == "index.html" for name in names):
            category = "index.html (review separately; directory protection)"
        else:
            category = next(iter(suffixes)) if len(suffixes) == 1 else "(mixed extensions)"
        location = next(iter(roots)) if len(roots) == 1 else "(cross-directory)"
        for stats in (categories[category], locations[location]):
            stats[0] += 1
            stats[1] += len(names) - 1
            stats[2] += size * (len(names) - 1)

    for heading, breakdown in (("By file type", categories), ("By directory", locations)):
        lines.extend([
            f"## {heading}",
            "",
            "| Category | Groups | Additional entries | Additional bytes |",
            "|---|---:|---:|---:|",
        ])
        for label, (count, files, byte_count) in sorted(
                breakdown.items(), key=lambda item: (-item[1][1], -item[1][2], item[0])):
            lines.append(f"| {label.replace(chr(124), chr(92) + chr(124))} | {count:,} | {files:,} | {byte_count:,} |")
        lines.append("")
    lines.extend(["## Detailed groups", ""])
    for size, digest, names in duplicates:
        roots = sorted({PurePosixPath(name).parts[0] for name in names})
        lines.extend([
            f"## {len(names)} copies, {size:,} bytes each",
            f"SHA-256: {digest}",
            f"Package roots: {', '.join(roots)}",
            "",
            *[f"    {name}" for name in names],
            "",
        ])
    output.parent.mkdir(parents=True, exist_ok=True)
    output.write_text("\n".join(lines) + "\n", encoding="utf-8")
    print(f"Duplicate audit: {len(duplicates):,} groups; {extra_files:,} additional entries; "
          f"{extra_bytes:,} additional uncompressed bytes (theoretical only).")


def main():
    """Read command-line arguments and produce the read-only inventory."""
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("archive", type=Path)
    parser.add_argument("--output", type=Path, required=True)
    args = parser.parse_args()
    if args.archive.resolve() == args.output.resolve():
        parser.error("Report must not overwrite the archive")
    audit(args.archive, args.output)


if __name__ == "__main__":
    main()
