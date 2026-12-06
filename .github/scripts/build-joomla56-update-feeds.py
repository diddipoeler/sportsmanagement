#!/usr/bin/env python3
"""Generate candidate Joomla update feeds for an immutable split release.

These files are release candidates only. Deploy them to the live update server
only after publication and installation tests of the exact referenced ZIPs.
"""

import argparse
import hashlib
from pathlib import Path
import re
import xml.etree.ElementTree as ET
from zipfile import ZipFile


REPOSITORY = "https://github.com/diddipoeler/sportsmanagement"
COMPONENT = "com_sportsmanagement-component-only-joomla5-6.zip"
MODULES = "pkg_sportsmanagement_modules-joomla5-6.zip"


def require(condition, message):
    """Stop generation if the supplied release data is inconsistent."""
    if not condition:
        raise ValueError(message)


def read_manifest(path, filename, kind):
    """Read the actual archived manifest after checking ZIP integrity."""
    with ZipFile(path) as archive:
        require(archive.testzip() is None, f"Corrupt installer ZIP: {path}")
        manifest = ET.fromstring(archive.read(filename))
    require(manifest.tag == "extension" and manifest.get("type") == kind,
            f"Wrong installer type: {path}")
    version = manifest.findtext("version", "").strip()
    require(re.fullmatch(r"[0-9]+(?:\.[0-9]+){1,3}", version),
            f"Invalid release version: {version}")
    return manifest, version


def checksum(path):
    """Compute SHA-256 over the exact installer file to be published."""
    digest = hashlib.sha256()
    with path.open("rb") as stream:
        for chunk in iter(lambda: stream.read(1024 * 1024), b""):
            digest.update(chunk)
    return digest.hexdigest()


def write_feed(path, title, element, kind, version, tag, asset, php_minimum):
    """Write one Joomla feed for one extension and its exact release asset."""
    root = ET.Element("updates")
    update = ET.SubElement(root, "update")
    for key, value in (
        ("name", title),
        ("description", title + " for Joomla 5 and 6"),
        ("element", element),
        ("type", kind),
        ("version", version),
    ):
        ET.SubElement(update, key).text = value
    ET.SubElement(update, "infourl", {"title": "SportsManagement release"}).text = (
        REPOSITORY + "/releases/tag/" + tag
    )
    downloads = ET.SubElement(update, "downloads")
    ET.SubElement(downloads, "downloadurl", {"type": "full", "format": "zip"}).text = (
        REPOSITORY + "/releases/download/" + tag + "/" + asset.name
    )
    ET.SubElement(update, "sha256").text = checksum(asset)
    ET.SubElement(update, "maintainer").text = "SportsManagement Team"
    ET.SubElement(update, "maintainerurl").text = "https://www.fussballineuropa.de"
    ET.SubElement(update, "targetplatform", {"name": "joomla", "version": r"^(5|6)\."})
    ET.SubElement(update, "php_minimum").text = php_minimum
    ET.indent(root, space="    ")
    ET.ElementTree(root).write(path, encoding="utf-8", xml_declaration=True)


def build(directory, tag, php_minimum):
    """Verify installer identities and independent versions, then create update feeds."""
    version_pattern = r"[0-9]+(?:\.[0-9]+){1,3}"
    paired = re.fullmatch(rf"joomla5-6-c({version_pattern})-m({version_pattern})", tag)
    require(re.fullmatch(r"joomla5-6-split-dev-[0-9a-f]{40}", tag)
            or re.fullmatch(rf"joomla5-6-v{version_pattern}", tag)
            or paired,
            "Use an explicit Joomla 5/6 split release tag, never latest or a branch")
    require(re.fullmatch(r"8\.[0-9]+(?:\.[0-9]+)?", php_minimum), "Invalid PHP minimum")
    component_path = directory / COMPONENT
    modules_path = directory / MODULES
    component, component_version = read_manifest(component_path, "sportsmanagement.xml", "component")
    modules, modules_version = read_manifest(modules_path, "pkg_sportsmanagement_modules.xml", "package")
    require(component.findtext("element") == "com_sportsmanagement"
            and component.find("modules") is None, "Not a component-only installer")
    require(modules.findtext("packagename") == "sportsmanagement_modules",
            "Wrong module package identity")
    if tag.startswith("joomla5-6-v"):
        require(tag.removeprefix("joomla5-6-v") == component_version == modules_version,
                "Shared version tag requires matching component and module versions")
    elif paired:
        require(paired.groups() == (component_version, modules_version),
                "Paired release tag does not match the two installer versions")
    output = directory / "update-feed-candidates"
    output.mkdir(exist_ok=True)
    write_feed(output / "component.xml", "SportsManagement", "com_sportsmanagement",
               "component", component_version, tag, component_path, php_minimum)
    write_feed(output / "modules.xml", "SportsManagement Modules", "pkg_sportsmanagement_modules",
               "package", modules_version, tag, modules_path, php_minimum)
    print(f"Generated candidate feeds for {tag}: {output}")
    print("Not live: publish and verify both ZIP assets before activating any update feed.")


def main():
    """Read the release tag and build directory from the command line."""
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--dist", type=Path, required=True)
    parser.add_argument("--tag", required=True)
    parser.add_argument("--php-minimum", default="8.3.0",
                        help="Minimum PHP for this candidate release (default: tested PHP 8.3)")
    args = parser.parse_args()
    build(args.dist.resolve(), args.tag, args.php_minimum)


if __name__ == "__main__":
    main()
