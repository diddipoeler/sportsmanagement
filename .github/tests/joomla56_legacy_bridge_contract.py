#!/usr/bin/env python3
"""Check that a historical PHP entry point forwards to its native class."""
from pathlib import Path
import re
import sys

ROOT = Path(__file__).resolve().parents[2]


def verify(relative, expected_target=None, expected_alias=None):
    source = ROOT / relative
    kind = {"tables": "Table", "models": "Model", "controllers": "Controller"}[source.parent.name]
    loader_name = "Legacy" + kind + "Aliases"
    loader = ROOT / "admin/src/Legacy" / (loader_name + ".php")
    code = source.read_text(encoding="utf-8")
    match = re.search(
        rf"{loader_name}::(load(?:Admin|List|Form|Native|Special)?Bridge)\('([A-Za-z0-9]+)', '([A-Za-z0-9]+)'\);",
        code,
    )
    assert match, f"{relative}: missing centralized bridge"
    method, target, alias = match.groups()
    assert expected_target is None or target == expected_target, (relative, target)
    assert expected_alias is None or alias.lower() == expected_alias.lower(), (relative, alias)
    assert alias.lower() == ("sportsmanagement" + kind + source.stem).lower() or (
        source.stem == "jsmgcalendarimport" and alias == "GCalendarTableImport"
    ), (relative, alias)
    assert (ROOT / "admin/src" / kind / (target + ".php")).is_file() or (
        method == "loadSpecialBridge" and (ROOT / "admin/src/Service" / (target + ".php")).is_file()
    ), (relative, target)
    loader_code = loader.read_text(encoding="utf-8")
    assert re.search(r"function " + method + r"\(", loader_code), (relative, method)
    assert "class_alias(" in loader_code and "throw new \\RuntimeException" in loader_code
    if method == "loadSpecialBridge":
        assert "'" + target + "' => [" in loader_code and "'" + alias + "'" in loader_code
    print(f"{relative}: {alias} -> {target} ({method})")


if __name__ == "__main__":
    verify(*sys.argv[1:])
