#!/usr/bin/env python3
"""Exercise independent package versions without installing or modifying Joomla."""

import hashlib
import importlib.util
from pathlib import Path
import tempfile
import unittest
import xml.etree.ElementTree as ET
from zipfile import ZipFile


ROOT = Path(__file__).resolve().parents[2]


def load_builder(filename):
    """Import the production packaging script for an isolated test."""
    spec = importlib.util.spec_from_file_location(filename, ROOT / ".github/scripts" / filename)
    module = importlib.util.module_from_spec(spec)
    spec.loader.exec_module(module)
    return module


SPLIT = load_builder("build-joomla56-split-packages.py")
FEEDS = load_builder("build-joomla56-update-feeds.py")


class IndependentVersionsTest(unittest.TestCase):
    """Verify version isolation and exact release feed metadata."""

    def test_independent_versions(self):
        """Use a component version distinct from the tracked module release."""
        module_version = (ROOT / "package/modules/version.txt").read_text().strip()
        component_version = "99.99.99" if module_version != "99.99.99" else "99.99.98"
        with tempfile.TemporaryDirectory() as temporary:
            directory = Path(temporary)
            full = directory / "full.zip"
            with ZipFile(full, "w") as archive:
                archive.writestr("sportsmanagement.xml", f"""<extension type="component">
                    <element>com_sportsmanagement</element><version>{component_version}</version>
                    <administration><files/></administration>
                    <modules><module module="mod_sportsmanagement_fixture" client="site"/></modules>
                    </extension>""")
                archive.writestr("script.joomla56.php", "<?php")
                archive.writestr("jsm-module-cleanup.php", "<?php // fixture")
                archive.writestr("jsm-module-cleanup.json", "{}")
                archive.writestr("modules/mod_sportsmanagement_fixture/mod_sportsmanagement_fixture.xml",
                                 '<extension type="module" client="site" method="upgrade">'
                                 '<version>5.6.0</version><files><filename module="mod_sportsmanagement_fixture">'
                                 'mod_sportsmanagement_fixture.php</filename></files></extension>')
                archive.writestr("modules/mod_sportsmanagement_fixture/mod_sportsmanagement_fixture.php", "<?php")
            SPLIT.build(full, directory)
            with ZipFile(directory / "com_sportsmanagement-component-only-joomla5-6.zip") as component:
                self.assertNotIn("jsm-module-cleanup.php", component.namelist())
                self.assertNotIn("jsm-module-cleanup.json", component.namelist())
            with ZipFile(directory / "pkg_sportsmanagement_modules-joomla5-6.zip") as modules:
                self.assertEqual(modules.read("jsm-module-cleanup.php"), b"<?php // fixture")
                self.assertEqual(modules.read("jsm-module-cleanup.json"), b"{}")
            with ZipFile(directory / FEEDS.COMPONENT) as archive:
                self.assertEqual(ET.fromstring(archive.read("sportsmanagement.xml")).findtext("version"),
                                 component_version)
            with ZipFile(directory / FEEDS.MODULES) as archive:
                self.assertEqual(ET.fromstring(archive.read("pkg_sportsmanagement_modules.xml")).findtext("version"),
                                 module_version)
            tag = f"joomla5-6-c{component_version}-m{module_version}"
            FEEDS.build(directory, tag, "8.3.0")
            for name, asset, version in (("component", FEEDS.COMPONENT, component_version),
                                         ("modules", FEEDS.MODULES, module_version)):
                feed = ET.parse(directory / "update-feed-candidates" / (name + ".xml")).getroot()
                self.assertEqual(feed.findtext("update/version"), version)
                self.assertEqual(feed.findtext("update/sha256"),
                                 hashlib.sha256((directory / asset).read_bytes()).hexdigest())
                self.assertTrue(feed.findtext("update/downloads/downloadurl").endswith(f"/{tag}/{asset}"))
            for invalid in ("latest", f"joomla5-6-v{component_version}",
                            f"joomla5-6-c{module_version}-m{component_version}"):
                with self.assertRaises(ValueError):
                    FEEDS.build(directory, invalid, "8.3.0")
            FEEDS.build(directory, "joomla5-6-split-dev-" + "a" * 40, "8.3.0")


if __name__ == "__main__":
    unittest.main()
