#!/usr/bin/env python3
"""Exercise real module upgrades with the exact source-retired helper bytes.

Only the disposable Joomla CI container is modified. Neither the old PHP
classes nor copies of them are shipped in the new source or installer.
"""
import argparse
import hashlib
import json
from pathlib import Path, PurePosixPath
import re
import subprocess
from tempfile import TemporaryDirectory
from zipfile import ZipFile

HISTORY = "a104977274910e9e131f824b689e4332803546e7"
ARCHIVE = Path("dist/com_sportsmanagement-joomla5-6.zip")
STATE = Path("legacy-module-upgrade-fixtures.json")
ROOT = "/var/www/html/"
CONTAINER = "jsm-joomla"
CUSTOM = "modules/mod_sportsmanagement_birthday/src/Helper/BirthdayDataCompatibilityHelper.php"
UNKNOWN = "modules/mod_sportsmanagement_birthday/src/Helper/JsmCiUnknownCompatibilityHelper.php"


def digest(data):
    return hashlib.sha256(data).hexdigest()


def docker(*args):
    return subprocess.check_output(["docker", "exec", CONTAINER, *args])


def require_absent(path):
    docker("test", "!", "-e", ROOT + path)
    docker("test", "!", "-L", ROOT + path)


def verify_hash(path, expected):
    actual = docker("sha256sum", ROOT + path).decode().split()[0]
    assert actual == expected, (path, actual, expected)


def inventory():
    with ZipFile(ARCHIVE) as archive:
        data = json.loads(archive.read("jsm-module-cleanup.json"))
        paths = {}
        for module, entry in sorted(data.items()):
            assert re.fullmatch(r"mod_sportsmanagement_[a-z0-9_]+", module), module
            for relative, expected in entry["retired"].items():
                assert re.fullmatch(r"src/Helper/[A-Za-z0-9]+CompatibilityHelper[.]php", relative), relative
                path = f"modules/{module}/{relative}"
                assert path not in archive.namelist(), path
                paths[path] = expected
        assert len(data) == 22 and len(paths) == 23 and CUSTOM in paths, paths
        return paths


def seed():
    paths = inventory()
    files = {}
    # Fetch only the immutable, reviewed pre-retirement revision. The bytes
    # are checked against the new package inventory before they reach Joomla.
    subprocess.run(["git", "fetch", "--depth=1", "origin", HISTORY], check=True)
    for path, expected in paths.items():
        data = subprocess.check_output(["git", "show", f"{HISTORY}:{path}"])
        assert digest(data) == expected, path
        if path == CUSTOM:
            data += b"\n// JSM CI locally customized retired module helper\n"
        files[path] = data
    files[UNKNOWN] = b"<?php // JSM CI unlisted file; intentionally not part of cleanup.\n"
    with TemporaryDirectory() as temp:
        for index, (path, data) in enumerate(files.items()):
            fixture = Path(temp) / str(index)
            fixture.write_bytes(data)
            subprocess.run(["docker", "exec", "--user", "www-data", CONTAINER,
                            "mkdir", "-p", ROOT + str(PurePosixPath(path).parent)], check=True)
            subprocess.run(["docker", "cp", str(fixture), f"{CONTAINER}:{ROOT}{path}"], check=True)
            docker("chown", "www-data:www-data", ROOT + path)
            verify_hash(path, digest(data))
    STATE.write_text(json.dumps({path: digest(data) for path, data in files.items()}, sort_keys=True))
    print("Seeded 23 reviewed retired helpers (one customized), plus one unlisted file.")


def verify(cleaned):
    paths = inventory()
    state = json.loads(STATE.read_text())
    assert set(state) == set(paths) | {UNKNOWN}
    for path in state:
        if cleaned and path in paths and path != CUSTOM:
            require_absent(path)
        else:
            verify_hash(path, state[path])
    print("22 unchanged retired files absent, custom and unlisted files preserved."
          if cleaned else "All 24 module fixture files preserved by component-only update.")


def finish():
    # Keep preservation checks independent of any later alias/provider
    # probes. Remove only the two intentionally preserved CI fixtures.
    verify(True)
    for path in (CUSTOM, UNKNOWN):
        docker("rm", "--", ROOT + path)
        require_absent(path)


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("phase", choices=("seed", "unchanged", "cleaned", "finish"))
    phase = parser.parse_args().phase
    if phase == "seed":
        seed()
    elif phase == "finish":
        finish()
    else:
        verify(phase == "cleaned")
