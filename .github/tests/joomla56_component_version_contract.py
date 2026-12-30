#!/usr/bin/env python3
"""Check that the component's independent release metadata is synchronized."""

from pathlib import Path
import re
import xml.etree.ElementTree as ET

ROOT = Path(__file__).resolve().parents[2]
VERSION = re.compile(r"[0-9]+(?:\.[0-9]+){1,3}")


def main():
    """Verify the manifest, installer fallback, changelog and latest SQL marker."""
    component = ET.parse(ROOT / "sportsmanagement.xml").findtext("version")
    assert component and VERSION.fullmatch(component), component
    installer = (ROOT / "script.joomla56.php").read_text(encoding="utf-8")
    fallback = re.search(r"private string \$release\s*=\s*'([^']+)';", installer)
    assert fallback and fallback.group(1) == component, "Installer release differs from manifest"
    changelog = ET.parse(ROOT / "changelog.xml")
    entry = changelog.find("changelog")
    assert entry is not None and entry.findtext("element") == "com_sportsmanagement"
    assert entry.findtext("version") == component, "Latest changelog differs from manifest"
    markers = [
        path.stem
        for path in (ROOT / "admin/sql/updates/mysql").glob("*.sql")
        if VERSION.fullmatch(path.stem)
    ]
    assert component in markers, "Missing component SQL version marker"
    newest = max(markers, key=lambda version: tuple(map(int, version.split("."))))
    assert newest == component, (newest, component)
    module = (ROOT / "package/modules/version.txt").read_text().strip()
    assert VERSION.fullmatch(module), module
    print(f"Component {component}; independent module package {module}: version metadata OK")


if __name__ == "__main__":
    main()
