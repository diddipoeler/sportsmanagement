#!/usr/bin/env python3
"""Check that a historical PHP entry point forwards to its native class."""
from pathlib import Path, PurePosixPath
import importlib.util
import re
import sys

ROOT = Path(__file__).resolve().parents[2]


def verify(relative, expected_target=None, expected_alias=None):
    source = ROOT / relative
    if source.parent.name == "tmpl" and not source.exists() and not source.is_symlink():
        return verify_retired_layout(relative)
    if not source.exists() and not source.is_symlink() and source.parent.name in ("models", "controllers", "tables"):
        return verify_retired_mvc(relative, expected_target, expected_alias)
    if source.name == 'view.html.php' and not source.exists() and not source.is_symlink():
        return verify_retired_view(relative, expected_target, expected_alias)
    if source.name == 'view.html.php' and source.parent.parent == ROOT / 'admin/views':
        return verify_view(source, expected_target, expected_alias)
    if source.parent.parent == ROOT / 'site/views' and source.name in ('view.html.php', 'view.raw.php', 'view.pdf.php'):
        return verify_site_view(source, expected_target, expected_alias)
    if source.parent == ROOT / 'site/models':
        return verify_site_model(source, expected_target, expected_alias)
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


def verify_retired_layout(relative):
    spec = importlib.util.spec_from_file_location("builder", ROOT / ".github/scripts/build-joomla56-package.py")
    builder = importlib.util.module_from_spec(spec)
    spec.loader.exec_module(builder)
    relative = PurePosixPath(relative)
    hashes = builder.SOURCE_RETIRED_ADMIN_LAYOUTS | builder.SOURCE_RETIRED_SITE_LAYOUTS
    assert str(relative) in hashes, relative
    assert builder.legacy_cleanup_inventory(ROOT, {relative}) == {str(relative): hashes[str(relative)]}, relative
    client, _, view, _, filename = relative.parts
    native = ROOT / client / "tmpl" / view / filename
    assert native.is_file() and "_JEXEC" in native.read_text(encoding="utf-8"), native
    print(f"{relative}: source retired; native {native.relative_to(ROOT)} and upgrade hash verified")


def verify_retired_mvc(relative, expected_target=None, expected_alias=None):
    spec = importlib.util.spec_from_file_location("builder", ROOT / ".github/scripts/build-joomla56-package.py")
    builder = importlib.util.module_from_spec(spec)
    spec.loader.exec_module(builder)
    relative = PurePosixPath(relative)
    if str(relative) in builder.SOURCE_RETIRED_SPECIAL_MVC_BRIDGES:
        assert relative in builder.reviewed_retired_special_mvc_bridges(ROOT), relative
        native = ROOT / builder.SPECIAL_MVC_NATIVE_TARGETS[str(relative)]
        kind = "Model" if relative.parts[0] == "site" else "Controller"
        alias = "sportsmanagement" + kind + relative.stem
        assert native.is_file(), native
        assert expected_target is None or expected_target == native.stem, relative
        assert expected_alias is None or expected_alias.lower() == alias.lower(), relative
        assert str(relative) not in builder.source_retired_cleanup_inventory(ROOT), relative
        print(f"{relative}: source retired; native {native.stem}, reviewed lazy alias dependencies")
        return
    if str(relative) in builder.SOURCE_RETIRED_SITE_SPECIAL_RUNTIME:
        assert relative in builder.reviewed_retired_site_special_runtime(ROOT), relative
        native = ROOT / builder.SITE_SPECIAL_RUNTIME_TARGETS[str(relative)]
        alias = (r"sportsmanagement\Site\Model\JSMSportsmanagementPagination"
                 if relative.stem == "pagination" else "sportsmanagementModel" + relative.stem)
        assert native.is_file(), native
        assert expected_target is None or expected_target == native.stem, relative
        assert expected_alias is None or expected_alias.lower() == alias.lower(), relative
        assert str(relative) not in builder.source_retired_cleanup_inventory(ROOT), relative
        print(f"{relative}: source retired; native {native.stem}, reviewed lazy alias dependencies")
        return
    assert str(relative) in builder.SOURCE_RETIRED_MVC_HASHES, relative
    client, directory, _ = relative.parts
    kind = {"models": "Model", "controllers": "Controller", "tables": "Table"}[directory]
    name = relative.stem
    if client == "site" and kind == "Controller" and name == "predictionuser":
        name = "predictionusers"
    target = ("RankingalltimeCalculatorModel" if str(relative) == "site/models/rankingalltime.php"
              else name.capitalize() + kind)
    alias = "sportsmanagement" + kind + name
    if client == "admin" and kind == "Table":
        target, alias = builder.reviewed_table_target(name)
    native_kind = kind
    if str(relative) == "admin/models/joomleagueimports.php":
        target, native_kind = "JoomLeagueConversionEngine", "Service"
    assert expected_target is None or expected_target == target, relative
    assert expected_alias is None or expected_alias.lower() == alias.lower(), relative
    assert builder.legacy_cleanup_inventory(ROOT, {relative}) == {
        str(relative): builder.SOURCE_RETIRED_MVC_HASHES[str(relative)]}, relative
    assert (ROOT / client / "src" / native_kind / (target + ".php")).is_file(), relative
    print(f"{relative}: source retired; native {target}, lazy alias and upgrade hash verified")


def verify_retired_view(relative, expected_target=None, expected_alias=None):
    """Require the reviewed retirement, native view, registry and cleanup hash."""
    spec = importlib.util.spec_from_file_location("builder", ROOT / ".github/scripts/build-joomla56-package.py")
    builder = importlib.util.module_from_spec(spec)
    spec.loader.exec_module(builder)
    relative = PurePosixPath(relative)
    assert str(relative) in builder.SOURCE_RETIRED_VIEW_HASHES, relative
    client, _, name, _ = relative.parts
    selector = (builder.reviewed_administrator_view_bridges if client == "admin"
                else builder.reviewed_site_view_bridges)
    assert relative in selector(ROOT), relative
    assert builder.legacy_cleanup_inventory(ROOT, {relative}) == {
        str(relative): builder.SOURCE_RETIRED_VIEW_HASHES[str(relative)]}, relative
    assert expected_target is None or expected_target == name.capitalize(), relative
    assert expected_alias is None or expected_alias.lower() == ("sportsmanagementView" + name).lower(), relative
    print(f"{relative}: source retired; native {name.capitalize()}/HtmlView and upgrade hash verified")


def verify_site_model(source, expected_target=None, expected_alias=None):
    """Check a pure site model bridge and its explicit native loader target."""
    name = source.stem
    alias = 'sportsmanagementModel' + name
    code = source.read_text(encoding='utf-8')
    code = re.sub(r"\A<\?php\s*", "", code, count=1)
    code = re.sub(r"\A(?:\s*/\*\*(?:(?!\*/)[\s\S])*\*/\s*)+", "", code)
    expected = (
        r"\defined('_JEXEC') or die;" + "\n\n"
        "require_once __DIR__ . '/../src/Legacy/LegacySiteModelAliases.php';\n\n"
        r"\Diddipoeler\Component\SportsManagement\Site\Legacy\LegacySiteModelAliases::load('"
        + name + "');"
    )
    assert code.strip() in (expected, expected.removeprefix("\\")), f"{source}: not a pure site model bridge"
    loader = (ROOT / 'site/src/Legacy/LegacySiteModelAliases.php').read_text(encoding='utf-8')
    match = re.search(r"'" + re.escape(name) + r"' => '([A-Za-z0-9]+Model)'", loader)
    assert match, f"{source}: no native model target"
    target = match.group(1)
    assert expected_target is None or expected_target == target, (source, target)
    assert expected_alias is None or expected_alias.lower() == alias.lower(), (source, alias)
    assert (ROOT / 'site/src/Model' / (target + '.php')).is_file(), target
    assert 'class_alias(' in loader and 'function load(' in loader
    print(f'{source.relative_to(ROOT)}: {alias} -> {target}')


def verify_view(source, expected_target=None, expected_alias=None):
    """Check a forwarding-only administrator view and its native alias registration."""
    name = source.parent.name
    target = name.capitalize()
    alias = "sportsmanagementView" + name
    code = source.read_text(encoding="utf-8")
    code = re.sub(r"\A<\?php\s*", "", code, count=1)
    code = re.sub(r"\A(?:\s*/\*\*(?:(?!\*/)[\s\S])*\*/\s*)+", "", code)
    expected = (
        r"\defined('_JEXEC') or die;" + "\n\n"
        "require_once __DIR__ . '/../../src/Legacy/LegacyAdministratorViewAliases.php';\n\n"
        r"\Diddipoeler\Component\SportsManagement\Administrator\Legacy\LegacyAdministratorViewAliases::load('"
        + target + "', '" + alias + "');"
    )
    assert code.strip().lower() == expected.lower(), f"{source}: not a pure view bridge"
    assert expected_target is None or expected_target == target, (source, target)
    assert expected_alias is None or expected_alias.lower() == alias.lower(), (source, alias)
    assert (ROOT / "admin/src/View" / target / "HtmlView.php").is_file(), target
    loader = (ROOT / "admin/src/Legacy/LegacyAdministratorViewAliases.php").read_text(encoding="utf-8")
    assert "function load(" in loader and "class_alias(" in loader
    registry = (ROOT / "admin/src/Legacy/LegacyAdministratorMvcAliases.php").read_text(encoding="utf-8")
    view_section = registry.split("// Native HTML views replace", 1)[1]
    if target == 'Match':
        assert "'Match'" not in view_section, 'Special match view must retain its explicit entry'
    else:
        assert "'" + target + "'" in view_section, f"{target}: missing lazy view alias"
    print(f"{source.relative_to(ROOT)}: {alias} -> {target}/HtmlView")



def verify_site_view(source, expected_target=None, expected_alias=None):
    """Check a format-specific forwarding-only site view against its loader."""
    name = source.parent.name
    target = name.capitalize()
    format_name = source.name.split('.')[1].capitalize()
    alias = 'sportsmanagementView' + name
    code = source.read_text(encoding='utf-8')
    code = re.sub(r"\A<\?php\s*", "", code, count=1)
    code = re.sub(r"\A(?:\s*/\*\*(?:(?!\*/)[\s\S])*\*/\s*)+", "", code)
    expected = (
        r"\defined('_JEXEC') or die;" + "\n\n"
        "require_once __DIR__ . '/../../src/Legacy/LegacySiteViewAliases.php';\n\n"
        r"\Diddipoeler\Component\SportsManagement\Site\Legacy\LegacySiteViewAliases::load('"
        + target + "', '" + format_name + "', '" + alias + "');"
    )
    assert code.strip().lower() == expected.lower(), f"{source}: not a pure format-specific bridge"
    assert expected_target is None or expected_target == target, (source, target)
    assert expected_alias is None or expected_alias.lower() == alias.lower(), (source, alias)
    assert (ROOT / 'site/src/View' / target / (format_name + 'View.php')).is_file(), target
    loader = (ROOT / 'site/src/Legacy/LegacySiteViewAliases.php').read_text(encoding='utf-8')
    eligible = re.search(r'private const ' + format_name.upper() + r'_VIEWS = \[(.*?)\];', loader, re.S)
    assert eligible and "'" + target + "'" in eligible.group(1), (target, format_name)
    assert 'class_alias(' in loader and 'function load(' in loader
    print(f'{source.relative_to(ROOT)}: {alias} -> {target}/{format_name}View')


def table_native_path(relative):
    """Resolve the native lint target only for a verified retired table bridge."""
    spec = importlib.util.spec_from_file_location("builder", ROOT / ".github/scripts/build-joomla56-package.py")
    builder = importlib.util.module_from_spec(spec)
    spec.loader.exec_module(builder)
    relative = PurePosixPath(relative)
    assert relative.parent == PurePosixPath("admin/tables")
    assert str(relative) in builder.SOURCE_RETIRED_MVC_HASHES
    assert relative in builder.reviewed_table_bridges(ROOT)
    assert not (ROOT / relative).exists()
    target, _ = builder.reviewed_table_target(relative.stem)
    print("admin/src/Table/" + target + ".php")


if __name__ == "__main__":
    if len(sys.argv) == 3 and sys.argv[1] == "--table-native-path":
        table_native_path(sys.argv[2])
    else:
        verify(*sys.argv[1:])
