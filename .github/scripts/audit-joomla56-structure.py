#!/usr/bin/env python3
"""Inventory native path coverage; fail only on structural regressions, not legacy gaps."""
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
                print(f"    retained implementation: {path.relative_to(root)}")
        libraries = sorted((base / "libraries/sportsmanagement").glob("*.php"))
        library_classes = [
            (p, re.findall(r"(?m)^[ \t]*(?:(?:abstract|final) )?class[ \t]+(\w+)", p.read_text(errors="replace")))
            for p in libraries
        ]
        print(f"  {client}/libraries/sportsmanagement: {sum(len(classes) for _, classes in library_classes)} direct class declarations in {len(libraries)} historical files")
        for path, classes in library_classes:
            if classes:
                print(f"    retained library: {path.relative_to(root)} ({', '.join(classes)})")
        # These former runtime bases now have PSR-4 paths; their historical
        # filenames must remain installable as alias-only compatibility bridges.
        migrated = {
            "admin": {"model.php": ("JSMModelAdmin", "JSMModelList", "JSMModelLegacy"),
                      "view.php": ("sportsmanagementView",)},
            "site": {"model.php": ("JSMJoomlaServices", "JSMModelSite", "JSMModelListSite", "JSMModelLegacySite"),
                     "view.php": ("sportsmanagementView",)},
        }[client]
        native_count = 0
        for bridge_name, names in migrated.items():
            bridge = base / "libraries/sportsmanagement" / bridge_name
            if not check_file(bridge):
                continue
            bridge_source = bridge.read_text()
            for name in names:
                native = base / "src/Legacy" / (name + ".php")
                if not check_file(native):
                    continue
                if not re.search(r"(?m)^(?:class|trait) " + re.escape(name) + r"\b", native.read_text()):
                    errors.append(f"Missing namespaced runtime base: {native.relative_to(root)}")
                elif f"/src/Legacy/{name}.php" not in bridge_source or f"'{name}'" not in bridge_source:
                    errors.append(f"Missing legacy runtime alias: {bridge.relative_to(root)} ({name})")
                else:
                    native_count += 1
        print(f"  {client}: {native_count}/{sum(map(len, migrated.values()))} migrated model/view bases and shared traits")
        layouts = sorted(p for p in (base / "views").glob("*/tmpl/**/*.php") if p.is_file())
        matched = 0
        for source in layouts:
            view, _, *parts = source.relative_to(base / "views").parts
            target = base / "tmpl" / view / Path(*parts)
            matched += check_file(target)
        print(f"{client}: {matched}/{len(layouts)} historical PHP layouts have a native path")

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
            if not native.is_file():
                missing_views.append(source.relative_to(root).as_posix())
            else:
                check_file(native)
        print(f"  same-format native view paths: {len(entries) - len(missing_views)}/{len(entries)}")
        for path in missing_views:
            print(f"    legacy format still required: {path}")
        legacy_impl = sorted((base / "src/View").glob("*/Legacy*View.php"))
        print(f"  retained legacy view implementations inside src: {len(legacy_impl)}")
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
