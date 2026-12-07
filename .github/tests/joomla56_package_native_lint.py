#!/usr/bin/env python3
"""Lint native PHP code inside installer archives, not just selected source files."""
import pathlib
import subprocess
import sys
import tempfile
import zipfile
import io


def lint_archive(archive, label, directory):
    """Check native MVC code, templates, providers and installer scripts recursively."""
    count = 0
    for member in archive.infolist():
        if member.is_dir():
            continue
        path = pathlib.PurePosixPath(member.filename)
        if path.suffix.lower() == ".zip":
            with zipfile.ZipFile(io.BytesIO(archive.read(member))) as nested:
                count += lint_archive(nested, label + "/" + member.filename, directory)
        elif path.suffix.lower() == ".php" and (
            set(path.parts[:-1]) & {"src", "tmpl", "services"}
            or path.name in {"script.php", "script.joomla56.php"}
        ):
            target = directory / "check.php"
            target.write_bytes(archive.read(member))
            result = subprocess.run(["php", "-l", str(target)], capture_output=True, text=True)
            if result.returncode:
                raise RuntimeError(f"{label}/{member.filename}: {result.stdout} {result.stderr}")
            count += 1
    return count


if __name__ == "__main__":
    if len(sys.argv) < 2:
        raise SystemExit("Supply at least one installer archive")
    with tempfile.TemporaryDirectory() as temp:
        for name in sys.argv[1:]:
            with zipfile.ZipFile(name) as archive:
                count = lint_archive(archive, name, pathlib.Path(temp))
            if not count:
                raise RuntimeError(f"No native PHP files found in {name}")
            print(f"{name}: {count} PHP files passed syntax validation")
