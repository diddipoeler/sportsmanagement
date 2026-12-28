#!/usr/bin/env python3
"""Inventory and enforce the migrated Joomla structure, not feature parity."""
import argparse
import re
from pathlib import Path
import xml.etree.ElementTree as ET
import zipfile


def audit(root, archive_names=None):
    errors = []

    def check_file(path):
        relative = path.relative_to(root).as_posix()
        if not path.is_file() or path.is_symlink():
            errors.append(f"Missing regular file: {relative}")
            return False
        if archive_names is not None and relative not in archive_names:
            errors.append(f"Missing installer entry: {relative}")
        return True

    def check_native_class(path, client, group):
        if not check_file(path):
            return False
        client_name = "Administrator" if client == "admin" else "Site"
        namespace = rf"Diddipoeler\Component\SportsManagement\{client_name}\{group}"
        text = path.read_text(errors="replace")
        valid = True
        if not re.search(r"(?m)^[ \t]*namespace\s+" + re.escape(namespace) + r"\s*;", text):
            errors.append(f"Incorrect native class namespace: {path.relative_to(root)}")
            valid = False
        if not re.search(r"(?m)^[ \t]*(?:(?:abstract|final)\s+)?class\s+" + re.escape(path.stem) + r"\b", text):
            errors.append(f"Missing native class declaration: {path.relative_to(root)}")
            valid = False
        return valid

    # These historical class names deliberately share or rename a native
    # implementation rather than introducing another controller/table.
    target_overrides = {
        ("admin", "controllers", "ajax.json.php"): "Controller/AjaxController.php",
        ("admin", "controllers", "ajaxcalls.php"): "Controller/MatchesController.php",
        ("admin", "tables", "jsmgcalendarimport.php"): "Table/JsmgcalendarTable.php",
        ("admin", "tables", "player.php"): "Table/PersonTable.php",
        ("admin", "tables", "smextxmleditor.php"): "Table/SmextxmleditorCompatibilityTable.php",
        ("admin", "tables", "smquotestxt.php"): "Table/SmquotestxtCompatibilityTable.php",
        ("site", "controllers", "ajax.json.php"): "Controller/AjaxController.php",
        ("site", "models", "pagination.php"): "Pagination/JSMSportsmanagementPagination.php",
    }

    manifest = ET.parse(root / "sportsmanagement.xml").getroot()
    namespace = manifest.find("namespace")
    if namespace is None or namespace.get("path") != "src" or not (namespace.text or "").strip():
        errors.append("Missing component namespace declaration")
    for section, required in (("files", {"src", "tmpl"}),
                              ("administration/files", {"src", "tmpl", "services"})):
        folders = {node.text.strip() for node in manifest.findall(section + "/folder") if node.text}
        if not required <= folders:
            errors.append(f"Missing component manifest folders in {section}: {sorted(required - folders)}")
    check_file(root / "admin/services/provider.php")

    for client in ("admin", "site"):
        base = root / client
        for kind in ("controllers", "models", "tables"):
            entries = sorted((base / kind).glob("*.php"))
            if not entries:
                continue
            implementations = [
                p for p in entries
                if re.search(r"(?m)^[ \t]*(?:(?:abstract|final) )?class[ \t]+\w+", p.read_text(errors="replace"))
            ]
            print(f"  {client}/{kind}: {len(implementations)} direct class declarations in {len(entries)} historical files")
            for path in implementations:
                errors.append(f"Historical MVC implementation returned: {path.relative_to(root)}")
            group = {"controllers": "Controller", "models": "Model", "tables": "Table"}[kind]
            native_dir = base / "src" / group
            candidates = {p.name.lower(): p for p in native_dir.glob("*.php")}
            matched = 0
            for source in entries:
                override = target_overrides.get((client, kind, source.name))
                if override is not None:
                    target = base / "src" / override
                    native_group = target.parent.name
                else:
                    filename = source.stem.capitalize() + group + ".php"
                    target = candidates.get(filename.lower(), native_dir / filename)
                    native_group = group
                matched += check_native_class(target, client, native_group)
            print(f"  {client}/{kind}: {matched}/{len(entries)} native class targets")
        libraries = sorted((base / "libraries/sportsmanagement").glob("*.php"))
        library_classes = [
            (p, re.findall(r"(?m)^[ \t]*(?:(?:abstract|final) )?class[ \t]+(\w+)", p.read_text(errors="replace")))
            for p in libraries
        ]
        print(f"  {client}/libraries/sportsmanagement: {sum(len(classes) for _, classes in library_classes)} direct class declarations in {len(libraries)} historical files")
        for path, classes in library_classes:
            if classes:
                errors.append(f"Historical runtime library implementation returned: {path.relative_to(root)} ({', '.join(classes)})")
        # These former runtime bases have PSR-4 paths and central native loaders.
        # Older source trees may still contain alias-only forwarding files.
        migrated = {
            "admin": {"model.php": ("JSMModelAdmin", "JSMModelList", "JSMModelLegacy"),
                      "view.php": ("sportsmanagementView",)},
            "site": {"model.php": ("JSMJoomlaServices", "JSMModelSite", "JSMModelListSite", "JSMModelLegacySite"),
                     "view.php": ("sportsmanagementView",)},
        }[client]
        native_count = 0
        for bridge_name, names in migrated.items():
            bridge = base / "libraries/sportsmanagement" / bridge_name
            retired = not bridge.exists() and not bridge.is_symlink()
            if retired:
                loader_name = "LegacyAdministratorLibraryAliases" if client == "admin" else "LegacySiteLibraryAliases"
                loader = base / "src/Legacy" / (loader_name + ".php")
                bootstrap = base / "src/Legacy/LegacyBootstrap.php"
                if not check_file(loader) or not check_file(bootstrap):
                    continue
                bridge_source = loader.read_text()
                method = "registerModels" if bridge_name == "model.php" else "registerView"
                if (f"function {method}(" not in bridge_source
                        or f"{loader_name}::{method}();" not in bootstrap.read_text()
                        or "class_alias(" not in bridge_source):
                    errors.append(f"Missing native library registration: {loader.relative_to(root)} ({method})")
            else:
                if not check_file(bridge):
                    continue
                bridge_source = bridge.read_text()
            for name in names:
                native = base / "src/Legacy" / (name + ".php")
                if not check_file(native):
                    continue
                if not re.search(r"(?m)^(?:class|trait) " + re.escape(name) + r"\b", native.read_text()):
                    errors.append(f"Missing namespaced runtime base: {native.relative_to(root)}")
                elif ((f"{name}.php" if retired else f"/src/Legacy/{name}.php") not in bridge_source
                      or f"'{name}'" not in bridge_source):
                    errors.append(f"Missing legacy runtime alias: {bridge.relative_to(root)} ({name})")
                else:
                    native_count += 1
        print(f"  {client}: {native_count}/{sum(map(len, migrated.values()))} migrated model/view bases and shared traits")
        layouts = sorted(p for p in (base / "views").glob("*/tmpl/**/*.php") if p.is_file())
        matched = delegated = 0
        # The historical match-details subform has a deliberately distinct
        # native implementation from the complete native editor fieldset.
        layout_aliases = {
            ("admin", "match/edit_matchdetails.php"): "match/edit_matchdetails_legacy.php",
        }
        jpath = "JPATH_ADMINISTRATOR" if client == "admin" else "JPATH_SITE"
        for source in layouts:
            view, _, *parts = source.relative_to(base / "views").parts
            relative = (Path(view) / Path(*parts)).as_posix()
            target = base / "tmpl" / relative
            matched += check_file(target)
            delegated_relative = layout_aliases.get((client, relative), relative)
            if delegated_relative != relative:
                check_file(base / "tmpl" / delegated_relative)

            # The PHP-token tests additionally validate the literal syntax.
            # Here the package inventory rejects implementation code and
            # requires the exact canonical target for every historical entry.
            code = source.read_text(encoding="utf-8")
            code = re.sub(r"/\*.*?\*/", "", code, flags=re.S)
            code = re.sub(r"(?m)^\s*//[^\n]*$", "", code)
            code = re.sub(r"\s+", "", code)
            expected = (r"<?php\defined('_JEXEC')ordie;require" + jpath
                        + ".'/components/com_sportsmanagement/tmpl/" + delegated_relative + "';")
            if code != expected:
                errors.append(f"Historical layout is not a native bridge: {source.relative_to(root)}")
            else:
                delegated += 1
        print(f"{client}: {matched}/{len(layouts)} historical PHP layouts have a native path")
        print(f"  {delegated}/{len(layouts)} historical PHP layouts are pure native bridges")

        nested_layouts = sorted((base / "src/View").glob("*/tmpl/**/*.php"))
        nested_delegated = 0
        for source in nested_layouts:
            view, _, *parts = source.relative_to(base / "src/View").parts
            relative = (Path(view.lower()) / Path(*parts)).as_posix()
            check_file(base / "tmpl" / relative)
            code = source.read_text(encoding="utf-8")
            code = re.sub(r"/\*.*?\*/", "", code, flags=re.S)
            code = re.sub(r"(?m)^\s*//[^\n]*$", "", code)
            code = re.sub(r"\s+", "", code)
            expected = (r"<?php\defined('_JEXEC')ordie;require" + jpath
                        + ".'/components/com_sportsmanagement/tmpl/" + relative + "';")
            if code != expected:
                errors.append(f"Nested view layout duplicates native implementation: {source.relative_to(root)}")
            else:
                nested_delegated += 1
        print(f"  {nested_delegated}/{len(nested_layouts)} nested view PHP layouts are pure native bridges")

        other_missing = []
        configuration_metadata = []
        repository_only = []
        placeholders = []
        for source in sorted((base / "views").glob("*/tmpl/**/*")):
            if source.is_file() and source.suffix != ".php":
                view, _, *parts = source.relative_to(base / "views").parts
                if (base / "tmpl" / view / Path(*parts)).is_file():
                    continue
                relative = source.relative_to(root).as_posix()
                metadata = base / "src/Metadata/Template" / (view + ".xml")
                if (client == "site" and parts == ["default.xml"] and metadata.is_file()
                        and metadata.read_bytes() == source.read_bytes()):
                    configuration_metadata.append(relative)
                    check_file(metadata)
                elif relative in ("site/views/editmatch/tmpl/phpcs.txt",
                                  "site/views/jltournamenttree/tmpl/default.txt"):
                    repository_only.append(relative)
                elif source.name == "index.html":
                    placeholders.append(relative)
                else:
                    other_missing.append(relative)
        print(f"  configuration-only XML metadata with native paths: {len(configuration_metadata)}")
        print(f"  repository-only historical development files: {len(repository_only)}")
        print(f"  directory placeholders: {len(placeholders)}")
        print(f"  unclassified non-PHP files without a native path: {len(other_missing)}")
        for path in other_missing:
            print(f"    {path}")

        entries = sorted((base / "views").glob("*/view.*.php"))
        missing_views = []
        for source in entries:
            view = source.parent.name
            kind = source.name.split(".")[1].capitalize()
            native = base / "src/View" / view.capitalize() / (kind + "View.php")
            # A same-named placeholder is not a migrated Joomla view. Require
            # the PSR-4 client namespace and expected format class declaration.
            if not check_native_class(native, client, rf"View\{native.parent.name}"):
                missing_views.append(source.relative_to(root).as_posix())
        print(f"  same-format native view paths: {len(entries) - len(missing_views)}/{len(entries)}")
        for path in missing_views:
            print(f"    missing or invalid native view format: {path}")
        legacy_impl = sorted((base / "src/View").glob("*/Legacy*View.php"))
        print(f"  retained legacy view implementations inside src: {len(legacy_impl)}")
        for path in legacy_impl:
            errors.append(f"Legacy view implementation returned: {path.relative_to(root)}")
        if archive_names is not None:
            present = sum(p.relative_to(root).as_posix() in archive_names for p in layouts)
            print(f"  historical PHP layouts present in installer: {present}/{len(layouts)}")

    for directory, kind in (("modules", "module"), ("admin/modules", "module"), ("plugins", "plugin")):
        total = native = 0
        for file in sorted((root / directory).glob("*/*.xml")):
            manifest = ET.parse(file).getroot()
            if manifest.tag != "extension" or manifest.get("type") != kind:
                continue
            total += 1
            namespace = manifest.find("namespace")
            folders = {node.text.strip() for node in manifest.findall("files/folder") if node.text}
            if (namespace is None or namespace.get("path") != "src"
                    or not (namespace.text or "").strip() or not {"src", "services"} <= folders):
                errors.append(f"Missing native manifest declarations: {file.relative_to(root)}")
                continue
            check_file(file)
            if check_file(file.parent / "services/provider.php"):
                native += 1
            sources = sorted((file.parent / "src").rglob("*.php"))
            if not sources:
                errors.append(f"Missing native PHP sources: {file.parent.relative_to(root)}")
            for source in sources:
                check_file(source)
        if not total:
            errors.append(f"No {kind} manifests found in {directory}")
        print(f"{directory}: {native}/{total} manifests declare src and services and have a provider")

    # Community Builder is a separate extension with its own plugin loader.
    # Its historical source integrations must not enter Joomla installers.
    cb_example = root / "plugins_cb/plug_helloworld"
    if cb_example.exists() or cb_example.is_symlink():
        errors.append("Retired Community Builder example returned")
    if archive_names is not None and any(
            name == "plugins_cb" or name.startswith("plugins_cb/")
            for name in archive_names):
        errors.append("Community Builder source in Joomla installer")

    # The native Google Calendar module renders server-side event data. The
    # obsolete FullCalendar distribution was not declared by its manifest.
    retired_calendar = "modules/mod_sportsmanagement_google_calendar/media/fullcalendar"
    if (root / retired_calendar).exists() or (root / retired_calendar).is_symlink():
        errors.append("Retired Google Calendar FullCalendar distribution returned")
    if archive_names is not None and any(
            name == retired_calendar or name.startswith(retired_calendar + "/")
            for name in archive_names):
        errors.append("Retired Google Calendar FullCalendar distribution in installer")

    # The historic TOAST UI layout is a native fallback alias. Its former
    # asset directory was not declared by the calendar module manifest.
    retired_tui = "modules/mod_sportsmanagement_calendar/tuicalendar"
    if (root / retired_tui).exists() or (root / retired_tui).is_symlink():
        errors.append("Retired TOAST UI Calendar assets returned")
    if archive_names is not None and any(
            name == retired_tui or name.startswith(retired_tui + "/")
            for name in archive_names):
        errors.append("Retired TOAST UI Calendar assets in installer")

    # These component calendar assets and redundant hockey plugin stylesheet
    # have no bundled consumers. Existing installed copies are not purged.
    for retired_asset in (
            "site/libraries/fullcalendar/fullcalendar.css",
            "site/libraries/fullcalendar/fullcalendar.js",
            "site/libraries/fullcalendar/fullcalendar.min.js",
            "site/libraries/fullcalendar/fullcalendar.print.css",
            "site/libraries/gcalendar/gcalendar.css",
            "site/libraries/gcalendar/gcalendar.js",
            "plugins/jsm_ishupdate/css/customk2.css",
    ):
        if (root / retired_asset).exists() or (root / retired_asset).is_symlink():
            errors.append(f"Retired calendar or plugin asset returned: {retired_asset}")
        if archive_names is not None and retired_asset in archive_names:
            errors.append(f"Retired calendar or plugin asset in installer: {retired_asset}")

    # Both historical color field names now delegate to Joomla's native ColorField.
    retired_color = "admin/assets/js/jscolor"
    if (root / retired_color).exists() or (root / retired_color).is_symlink():
        errors.append("Retired jscolor distribution returned")
    if archive_names is not None and any(
            name == retired_color or name.startswith(retired_color + "/")
            for name in archive_names):
        errors.append("Retired jscolor distribution in installer")

    # The shared native component map layout uses Leaflet or Google Maps.
    # Old standalone SimpleMaps trial scripts have no bundled consumers.
    for directory in ("site/tmpl/globalviews", "site/views/globalviews/tmpl"):
        for filename in ("simplemaps.js", "simplemaps1.js", "simplemaps2.js"):
            relative = directory + "/" + filename
            asset = root / relative
            if asset.exists() or asset.is_symlink():
                errors.append(f"Retired global map asset returned: {relative}")
            if archive_names is not None and relative in archive_names:
                errors.append(f"Retired global map asset in installer: {relative}")

    # Project Map uses only the native htmlworldmap initializer and runtime.
    # Keep the declared dist directory placeholder to preserve existing files
    # on Joomla updates, but do not ship the obsolete vector-map distribution.
    projectmap = root / "modules/mod_sportsmanagement_projectmap"
    projectmap_dist = projectmap / "dist"
    placeholder = projectmap_dist / "index.html"
    check_file(placeholder)
    for path in projectmap_dist.rglob("*"):
        if (path.is_file() or path.is_symlink()) and path != placeholder:
            errors.append(f"Retired Project Map vector asset returned: {path.relative_to(root)}")
    dist_prefix = projectmap_dist.relative_to(root).as_posix() + "/"
    if archive_names is not None and any(
            name.startswith(dist_prefix) and name != dist_prefix + "index.html"
            for name in archive_names):
        errors.append("Retired Project Map vector assets in installer")
    # Static map configurations and the old country-map renderer are no longer
    # loaded: the dispatcher supplies current map data to the world-map runtime.
    for filename in ("countrymap.js", "de.js", "mapdata.js", "mapdatasoccer.js"):
        asset = projectmap / "htmlworldmap" / filename
        relative = asset.relative_to(root).as_posix()
        if asset.exists() or asset.is_symlink():
            errors.append(f"Retired Project Map static asset returned: {relative}")
        if archive_names is not None and relative in archive_names:
            errors.append(f"Retired Project Map static asset in installer: {relative}")
    for filename in ("htmlworldmap/projectmap-init.js", "htmlworldmap/worldmap.js",
                     "tmpl/default.php", "tmpl/vectormap.php"):
        check_file(projectmap / filename)
    for historical_note in ("site/views/editmatch/tmpl/phpcs.txt",
                            "site/views/jltournamenttree/tmpl/default.txt",
                            "site/assets/css/highslide/graphics/outlines/Outlines.psd"):
        if (root / historical_note).exists() or (root / historical_note).is_symlink():
            errors.append(f"Retired development file returned: {historical_note}")
        if archive_names is not None and historical_note in archive_names:
            errors.append(f"Retired development file in installer: {historical_note}")

    print("Path coverage is not proof of feature parity or runtime compatibility.")
    if errors:
        raise SystemExit("\n".join(errors))


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--archive", type=Path, help="optionally check the full installer ZIP as well")
    args = parser.parse_args()
    root = Path(__file__).resolve().parents[2]
    if args.archive:
        with zipfile.ZipFile(args.archive) as archive:
            audit(root, set(archive.namelist()))
    else:
        audit(root)


if __name__ == "__main__":
    main()
