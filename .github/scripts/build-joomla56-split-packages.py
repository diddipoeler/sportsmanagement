#!/usr/bin/env python3
"""Derive separate component and module installer ZIPs from a verified full JSM ZIP."""

import argparse
import hashlib
import json
from io import BytesIO
from pathlib import Path, PurePosixPath
import re
import xml.etree.ElementTree as ET
import zipfile


def require(condition, message):
    """Raise a precise packaging error before publishing invalid archives."""
    if not condition:
        raise ValueError(message)


def xml_bytes(manifest):
    """Serialize a generated Joomla manifest with an XML declaration."""
    ET.indent(manifest, space="    ")
    return ET.tostring(manifest, encoding="utf-8", xml_declaration=True)


def verify_zip(path):
    """Check integrity and uniqueness of archive entries."""
    with zipfile.ZipFile(path) as archive:
        names = archive.namelist()
        require(len(names) == len(set(names)), f"Duplicate entries in {path}")
        require(archive.testzip() is None, f"Corrupt archive: {path}")


def write_entry(archive, name, data, executable=False):
    """Write deterministic ZIP metadata and preserve only executable permissions."""
    info = zipfile.ZipInfo(name, (1980, 1, 1, 0, 0, 0))
    info.create_system = 3
    info.external_attr = (0o100755 if executable else 0o100644) << 16
    archive.writestr(info, data, compress_type=zipfile.ZIP_DEFLATED, compresslevel=6)


def module_zip(full, element, client):
    """Build a flat native module ZIP from its complete existing source tree."""
    require(re.fullmatch(r"mod_sportsmanagement_[a-z0-9_]+", element),
            f"Unexpected module element: {element}")
    require(client in ("site", "administrator"), f"Invalid module client: {client}")
    prefix = ("admin/modules/" if client == "administrator" else "modules/") + element + "/"
    entries = [info for info in full.infolist()
               if not info.is_dir() and info.filename.startswith(prefix)]
    manifest_name = element + ".xml"
    module_manifest = ET.fromstring(full.read(prefix + manifest_name))
    require(module_manifest.tag == "extension" and module_manifest.get("type") == "module",
            f"Invalid module manifest: {element}")
    require(module_manifest.get("client", "site") == client, f"Client mismatch: {element}")
    require(module_manifest.get("method") == "upgrade", f"Module is not upgradeable: {element}")
    require(any(node.get("module") == element for node in module_manifest.findall("files/*")),
            f"Module identity mismatch: {element}")

    names = {info.filename[len(prefix):] for info in entries}
    for section in module_manifest:
        if section.tag not in ("files", "languages", "media"):
            continue
        base = PurePosixPath(section.get("folder", "."))
        for child in section:
            if child.tag not in ("filename", "folder", "language"):
                continue
            path = base / (child.text or "").strip()
            require(not path.is_absolute() and ".." not in path.parts,
                    f"Unsafe module manifest path: {element}: {path}")
            name = path.as_posix()
            exists = (any(n.startswith(name + "/") for n in names)
                      if child.tag == "folder" else name in names)
            require(exists, f"Missing module source: {element}: {name}")

    data = BytesIO()
    with zipfile.ZipFile(data, "w", zipfile.ZIP_DEFLATED, compresslevel=6) as archive:
        for info in entries:
            write_entry(archive, info.filename[len(prefix):], full.read(info),
                        bool((info.external_attr >> 16) & 0o111))
    data.seek(0)
    with zipfile.ZipFile(data) as archive:
        require(manifest_name in archive.namelist() and archive.testzip() is None,
                f"Invalid nested archive: {element}")
    return data.getvalue()


def build(full_path, output_dir):
    """Produce a component without bundled modules and a Joomla modules package."""
    package_source = Path(__file__).resolve().parents[2] / "package/modules"
    dependency_script = package_source / "script.php"
    module_version = (package_source / "version.txt").read_text(encoding="utf-8").strip()
    require(re.fullmatch(r"[0-9]+(?:\.[0-9]+){1,3}", module_version),
            "Invalid independent module package version")
    require(dependency_script.is_file(), "Missing modules package dependency script")
    output_dir.mkdir(parents=True, exist_ok=True)
    component = output_dir / "com_sportsmanagement-component-only-joomla5-6.zip"
    modules = output_dir / "pkg_sportsmanagement_modules-joomla5-6.zip"
    component_tmp = component.with_suffix(".tmp")
    modules_tmp = modules.with_suffix(".tmp")
    try:
        verify_zip(full_path)
        with zipfile.ZipFile(full_path) as full:
            manifest = ET.fromstring(full.read("sportsmanagement.xml"))
            require(manifest.get("type") == "component", "Expected a component archive")
            declarations = manifest.find("modules")
            require(declarations is not None, "Missing source module inventory")
            version = manifest.findtext("version")
            require(bool(version), "Missing release version")
            entries = [(tag.get("module", ""), tag.get("client", "site"))
                       for tag in declarations.findall("module")]
            require(entries and len(entries) == len(set(entries)), "Invalid module inventory")

            # Component installation and uninstallation must not manage separate modules.
            manifest.remove(declarations)
            admin_files = manifest.find("administration/files")
            require(admin_files is not None, "Missing administrator file declarations")
            for folder in list(admin_files.findall("folder")):
                if (folder.text or "").strip() == "modules":
                    admin_files.remove(folder)

            with zipfile.ZipFile(component_tmp, "w", zipfile.ZIP_DEFLATED, compresslevel=6) as out:
                for info in full.infolist():
                    name = info.filename
                    if (info.is_dir() or name in ("jsm-module-cleanup.json", "jsm-module-cleanup.php")
                            or name.startswith(("modules/", "admin/modules/", "plugins_cb/"))):
                        continue
                    write_entry(out, name, xml_bytes(manifest) if name == "sportsmanagement.xml" else full.read(info),
                                bool((info.external_attr >> 16) & 0o111))

            package = ET.Element("extension", {"type": "package", "method": "upgrade"})
            for tag, value in (
                ("name", "SportsManagement Modules"),
                ("packagename", "sportsmanagement_modules"),
                ("version", module_version),
                ("author", manifest.findtext("author", "SportsManagement Team")),
                ("license", manifest.findtext("license", "GNU GPL v2 or later")),
                ("description", "Optional SportsManagement modules. Install the component first."),
                ("blockChildUninstall", "false"),
            ):
                ET.SubElement(package, tag).text = value
            ET.SubElement(package, "scriptfile").text = "script.php"
            files = ET.SubElement(package, "files", {"folder": "packages"})
            with zipfile.ZipFile(modules_tmp, "w", zipfile.ZIP_DEFLATED, compresslevel=6) as out:
                for element, client in entries:
                    filename = element + ".zip"
                    ET.SubElement(files, "file", {"type": "module", "id": element, "client": client}).text = filename
                    write_entry(out, "packages/" + filename, module_zip(full, element, client))
                cleanup_assets = {"jsm-module-cleanup.php", "jsm-module-cleanup.json"}
                present = cleanup_assets & set(full.namelist())
                require(not present or present == cleanup_assets, "Incomplete module cleanup payload")
                for name in sorted(present):
                    write_entry(out, name, full.read(name))
                write_entry(out, "script.php", dependency_script.read_bytes())
                write_entry(out, "pkg_sportsmanagement_modules.xml", xml_bytes(package))

        verify_zip(component_tmp)
        verify_zip(modules_tmp)
        with zipfile.ZipFile(component_tmp) as out:
            names = out.namelist()
            require(not any(n.startswith(("modules/", "admin/modules/")) for n in names),
                    "Module payload leaked into component")
            require(not (cleanup_assets & set(names)), "Module cleanup leaked into component")
            require("script.joomla56.php" in names, "Missing component installer")
            require(ET.fromstring(out.read("sportsmanagement.xml")).find("modules") is None,
                    "Component still declares module installation")
        with zipfile.ZipFile(modules_tmp) as out:
            if present:
                inventory = json.loads(out.read("jsm-module-cleanup.json"))
                require(isinstance(inventory, dict)
                        and set(inventory) <= {element for element, client in entries if client == "site"},
                        "Module cleanup targets an undeclared module")
                for element, entry in inventory.items():
                    with zipfile.ZipFile(BytesIO(out.read(f"packages/{element}.zip"))) as module:
                        require(all(hashlib.sha256(module.read(name)).hexdigest() == digest
                                    for name, digest in entry["required"].items()),
                                f"Module cleanup target mismatch: {element}")
                        require(not set(entry["retired"]) & set(module.namelist()),
                                f"Module cleanup would remove a shipped file: {element}")
        component_tmp.replace(component)
        modules_tmp.replace(modules)
    finally:
        component_tmp.unlink(missing_ok=True)
        modules_tmp.unlink(missing_ok=True)

    print(f"Component without modules: {component} ({component.stat().st_size:,} bytes)")
    print(f"Modules package: {modules} ({modules.stat().st_size:,} bytes)")
    print(f"Component version: {version}; module package version: {module_version}")
    print(f"Declared modules: {sum(client == 'site' for _, client in entries)} site, "
          f"{sum(client == 'administrator' for _, client in entries)} administrator")


def main():
    """Read the verified full archive and destination directory."""
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--full", type=Path, required=True)
    parser.add_argument("--output-dir", type=Path, required=True)
    args = parser.parse_args()
    build(args.full.resolve(), args.output_dir.resolve())


if __name__ == "__main__":
    main()
