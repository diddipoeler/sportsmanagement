#!/usr/bin/env python3
"""Check retired legacy runtime paths, native targets and bootstrap routing."""
import argparse
import importlib.util
from pathlib import Path
import subprocess

ROOT = Path(__file__).resolve().parents[2]
SPEC = importlib.util.spec_from_file_location("builder", ROOT / ".github/scripts/build-joomla56-package.py")
BUILDER = importlib.util.module_from_spec(SPEC)
SPEC.loader.exec_module(BUILDER)


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--lint", action="store_true")
    args = parser.parse_args()
    paths = BUILDER.reviewed_unreferenced_legacy_runtime(ROOT)
    assert len(paths) == 5, paths
    cleanup = BUILDER.source_retired_cleanup_inventory(ROOT)
    for path in paths:
        assert not (ROOT / path).exists() and not (ROOT / path).is_symlink(), path
        assert str(path) not in cleanup, path
    bootstrap = (ROOT / "site/src/Legacy/LegacyBootstrap.php").read_text()
    assert bootstrap.count("['models.player', JPATH_SITE]") >= 2
    aliases = (ROOT / "site/src/Legacy/LegacySiteModelAliases.php").read_text()
    assert "'player' => 'PlayerLegacyModel'" in aliases
    results = (ROOT / "site/src/Model/ResultsModel.php").read_text()
    assert "SportsManagementSiteApplicationResolver::resolve()" in results
    assert "->getRoundCode(" in results and "->getProjectPositionsOptions(" in results
    if args.lint:
        for path in [*BUILDER.UNREFERENCED_LEGACY_RUNTIME_DEPENDENCIES, "site/src/Legacy/LegacyBootstrap.php"]:
            if path.endswith(".php"):
                subprocess.run(["php", "-l", str(ROOT / path)], check=True)
    print("Verified five retired legacy runtime paths and native dependencies")


if __name__ == "__main__":
    main()
