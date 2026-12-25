#!/usr/bin/env python3
"""Verify promoted native helper omissions in regular and reduced archives."""
import importlib.util
import json
from pathlib import Path, PurePosixPath
from tempfile import TemporaryDirectory
import unittest
from zipfile import ZipFile
import xml.etree.ElementTree as ET

ROOT = Path(__file__).resolve().parents[2]
SPEC = importlib.util.spec_from_file_location(
    "package_builder", ROOT / ".github/scripts/build-joomla56-package.py")
BUILDER = importlib.util.module_from_spec(SPEC)
SPEC.loader.exec_module(BUILDER)


class NativeHelperTrialTest(unittest.TestCase):
    def test_remaining_modules_and_historical_helpers_are_standard(self):
        manifest = ET.fromstring("""<extension type="component" method="upgrade">
            <element>com_sportsmanagement</element><version>5.6.0</version>
            <scriptfile>script.joomla56.php</scriptfile><modules/></extension>""")
        sources = set()
        expected = set()
        for element, (client, native, _) in BUILDER.NEXT_MODULE_HELPER_BRIDGES.items():
            ET.SubElement(manifest.find("modules"), "module", module=element, client=client)
            base = PurePosixPath("admin/modules" if client == "administrator" else "modules") / element
            expected.add(base / "helper.php")
            for name in ("helper.php", element + ".php", element + ".xml", "services/provider.php",
                         "src/Dispatcher/Dispatcher.php", "src/Helper/" + native):
                sources.add(base / name)
        for name, (_, natives) in BUILDER.NEXT_COMPONENT_HELPER_BRIDGES.items():
            expected.add(PurePosixPath(name))
            sources.add(PurePosixPath(name))
            sources.update(map(PurePosixPath, natives))
        self.assertEqual(len(expected), 32)

        with TemporaryDirectory() as directory:
            root = Path(directory)
            for name in ("admin", "site", "media", "modules", "plugins", "plugins_cb"):
                (root / name).mkdir()
            for name in ("script.joomla56.php", "LICENSE.txt", "changelog.xml", "index.html"):
                (root / name).write_bytes(b"fixture")
            ET.ElementTree(manifest).write(root / "sportsmanagement.xml", encoding="utf-8")
            for path in sources:
                target = root / path
                target.parent.mkdir(parents=True, exist_ok=True)
                if (ROOT / path).is_file():
                    target.write_bytes((ROOT / path).read_bytes())
                else:
                    self.assertIn(str(path), BUILDER.SOURCE_RETIRED_NATIVE_BRIDGES)
            _, regular_xml = BUILDER.reviewed_native_entrypoint_trial(root, manifest)
            standard, _ = BUILDER.experimental_native_helper_bridges(root, manifest, regular_xml)
            self.assertEqual(standard, expected)
            omitted, reduced_xml = BUILDER.experimental_native_helper_bridges(
                root, manifest, regular_xml, extended=True)
            self.assertEqual(omitted, expected)
            self.assertEqual(len(reduced_xml), 26)
            BUILDER.build(root, root / "regular.zip")
            BUILDER.build(root, root / "reduced.zip", prune_remaining_helper_bridges=True)
            with ZipFile(root / "regular.zip") as full, ZipFile(root / "reduced.zip") as reduced:
                self.assertEqual(set(full.namelist()), set(reduced.namelist()))
                self.assertFalse(set(map(str, expected)) & set(full.namelist()))
                for path, data in reduced_xml.items():
                    self.assertEqual(reduced.read(str(path)), data)
                    self.assertEqual(full.read(str(path)), data)
                    self.assertNotIn(b">helper.php</filename>", data)
                self.assertEqual(full.read("jsm-legacy-cleanup.json"), reduced.read("jsm-legacy-cleanup.json"))
            for path in sources:
                if (ROOT / path).is_file():
                    self.assertEqual((root / path).read_bytes(), (ROOT / path).read_bytes())
                else:
                    self.assertFalse((root / path).exists())

            custom = PurePosixPath("modules/mod_sportsmanagement_clubicons/helper.php")
            (root / custom).write_bytes(b"<?php // local override")
            xml = PurePosixPath("admin/helpers/parser_php5.php")
            (root / "admin/src/Legacy/Xml/XMLTag.php").unlink()
            changed, _ = BUILDER.experimental_native_helper_bridges(
                root, manifest, regular_xml, extended=True)
            self.assertEqual(changed, expected - {custom, xml})
            self.assertEqual((root / custom).read_bytes(), b"<?php // local override")
            manifest_path = root / custom.parent / (custom.parent.name + ".xml")
            module_manifest = ET.parse(manifest_path)
            ET.SubElement(module_manifest.getroot().find("files"), "filename").text = "helper.php"
            module_manifest.write(manifest_path, encoding="utf-8")
            BUILDER.build(root, root / "custom.zip")
            with ZipFile(root / "custom.zip") as archive:
                self.assertEqual(archive.read(str(custom)), b"<?php // local override")
                self.assertIn(b">helper.php</filename>", archive.read(str(manifest_path.relative_to(root))))


    def test_trial_changes_only_reviewed_files_and_manifests(self):
        manifest = ET.fromstring("""<extension type="component" method="upgrade">
            <element>com_sportsmanagement</element><version>5.6.0</version>
            <scriptfile>script.joomla56.php</scriptfile>
            <modules>
            </modules></extension>""")
        for element in BUILDER.EXPERIMENTAL_MODULE_BRIDGES:
            ET.SubElement(manifest.find("modules"), "module", module=element, client="site")
        with TemporaryDirectory() as directory:
            root = Path(directory)
            for name in ("admin", "site", "media", "modules", "plugins", "plugins_cb"):
                (root / name).mkdir()
            for name in ("script.joomla56.php", "LICENSE.txt", "changelog.xml", "index.html"):
                (root / name).write_bytes(b"fixture")
            ET.ElementTree(manifest).write(root / "sportsmanagement.xml", encoding="utf-8")
            sources = set()
            for element, candidates in BUILDER.EXPERIMENTAL_MODULE_BRIDGES.items():
                base = PurePosixPath("modules") / element
                for name in (*candidates, element + ".php", element + ".xml", "services/provider.php",
                             "src/Dispatcher/Dispatcher.php",
                             "src/Helper/" + BUILDER.EXPERIMENTAL_MODULE_NATIVE_HELPERS[element]):
                    sources.add(base / name)
            for name, (_, native) in BUILDER.EXPERIMENTAL_COMPONENT_HELPERS.items():
                sources.update((PurePosixPath(name), PurePosixPath(native)))
            for path in sources:
                target = root / path
                target.parent.mkdir(parents=True, exist_ok=True)
                if (ROOT / path).is_file():
                    target.write_bytes((ROOT / path).read_bytes())
                else:
                    self.assertIn(str(path), BUILDER.SOURCE_RETIRED_NATIVE_BRIDGES)
            standard_entries, standard_xml = BUILDER.reviewed_native_entrypoint_trial(root, manifest)
            self.assertEqual(len(standard_entries), 3)
            extra, trial_xml = BUILDER.experimental_native_helper_bridges(root, manifest, standard_xml)
            self.assertEqual(len(extra), 8)
            self.assertEqual(len(trial_xml), 4)
            self.assertEqual(len(standard_xml), 3)
            BUILDER.build(root, root / "regular.zip")
            BUILDER.build(root, root / "reduced.zip", prune_native_helper_bridges=True)
            with ZipFile(root / "regular.zip") as regular, ZipFile(root / "reduced.zip") as reduced:
                self.assertEqual(set(regular.namelist()), set(reduced.namelist()))
                self.assertFalse(set(map(str, extra)) & set(regular.namelist()))
                self.assertEqual(regular.read("jsm-legacy-cleanup.json"), reduced.read("jsm-legacy-cleanup.json"))
                self.assertFalse(set(map(str, extra)) & set(json.loads(reduced.read("jsm-legacy-cleanup.json"))))
                for path, data in trial_xml.items():
                    self.assertEqual(regular.read(str(path)), data)
                    self.assertEqual(reduced.read(str(path)), data)
                    element = path.parent.name
                    names = {node.text.strip() for node in ET.fromstring(data).findall("files/filename")}
                    self.assertNotIn("helper.php", names)
                    self.assertNotIn(element + ".php", names)
                for path in extra:
                    self.assertEqual((root / path).is_file(), (ROOT / path).is_file())
                for path in sources:
                    if (ROOT / path).is_file():
                        self.assertEqual((root / path).read_bytes(), (ROOT / path).read_bytes())
                    else:
                        self.assertFalse((root / path).exists())

            # A locally restored bridge or missing native replacement prevents its exclusion.
            candidate = PurePosixPath("modules/mod_sportsmanagement_ranking/helper.php")
            (root / candidate).write_bytes(b"<?php // custom")
            component = PurePosixPath("admin/helpers/TVarDumper.php")
            (root / BUILDER.EXPERIMENTAL_COMPONENT_HELPERS[str(component)][1]).unlink()
            changed, _ = BUILDER.experimental_native_helper_bridges(root, manifest, standard_xml)
            self.assertEqual(changed, extra - {candidate, component})
            self.assertEqual((root / candidate).read_bytes(), b"<?php // custom")


    def test_promoted_presentation_helper_groups_are_atomic(self):
        manifest = ET.fromstring('<extension type="component" method="upgrade"/>')
        groups = BUILDER.REVIEWED_PRESENTATION_HELPER_GROUPS
        with TemporaryDirectory() as directory:
            root = Path(directory)
            expected = set()
            for group, natives in groups:
                for name in (*group, *natives):
                    path = root / name
                    path.parent.mkdir(parents=True, exist_ok=True)
                    if name in group:
                        self.assertFalse((ROOT / name).exists(), name)
                        self.assertIn(name, BUILDER.SOURCE_RETIRED_NATIVE_BRIDGES)
                    else:
                        path.write_bytes((ROOT / name).read_bytes())
                expected.update(map(PurePosixPath, group))
            self.assertEqual(len(expected), 4)
            self.assertEqual(BUILDER.experimental_native_helper_bridges(root, manifest, {})[0], expected)
            self.assertEqual(BUILDER.experimental_native_helper_bridges(root, manifest, {}, extended=True)[0], expected)
            for group, natives in groups:
                name = next(iter(group))
                path = root / name
                path.write_bytes(b'<?php // local modification')
                self.assertEqual(BUILDER.experimental_native_helper_bridges(root, manifest, {}, extended=True)[0],
                                 expected - set(map(PurePosixPath, group)))
                path.unlink()
                native = root / natives[0]
                original = native.read_bytes()
                native.unlink()
                self.assertEqual(BUILDER.experimental_native_helper_bridges(root, manifest, {}, extended=True)[0],
                                 expected - set(map(PurePosixPath, group)))
                native.write_bytes(original)
            loader = root / BUILDER.PRESENTATION_HELPER_TRIAL_LOADER
            loader.write_bytes(b'<?php // different alias loader')
            self.assertEqual(BUILDER.experimental_native_helper_bridges(root, manifest, {})[0], set())


    def test_promoted_component_helper_groups_are_atomic(self):
        manifest = ET.fromstring('<extension type="component" method="upgrade"/>')
        groups = BUILDER.REVIEWED_COMPONENT_HELPER_GROUPS
        with TemporaryDirectory() as directory:
            root = Path(directory)
            expected = set()
            for group, natives in groups:
                for name in (*group, *natives):
                    path = root / name
                    path.parent.mkdir(parents=True, exist_ok=True)
                    if name in group:
                        self.assertFalse((ROOT / name).exists(), name)
                        self.assertIn(name, BUILDER.SOURCE_RETIRED_NATIVE_BRIDGES)
                    else:
                        path.write_bytes((ROOT / name).read_bytes())
                expected.update(map(PurePosixPath, group))
            self.assertEqual(len(expected), 7)
            self.assertEqual(BUILDER.experimental_native_helper_bridges(root, manifest, {})[0], expected)
            self.assertEqual(BUILDER.experimental_native_helper_bridges(root, manifest, {}, extended=True)[0], expected)
            for group, natives in groups:
                old = root / next(iter(group))
                old.write_bytes(b'<?php // overridden helper')
                self.assertEqual(BUILDER.experimental_native_helper_bridges(root, manifest, {})[0],
                                 expected - set(map(PurePosixPath, group)))
                old.unlink()
                native = root / natives[0]
                original = native.read_bytes()
                native.unlink()
                self.assertEqual(BUILDER.experimental_native_helper_bridges(root, manifest, {})[0],
                                 expected - set(map(PurePosixPath, group)))
                native.write_bytes(original)



    def test_retired_image_select_requires_verified_absence_and_native_loader(self):
        manifest = ET.fromstring('<extension type="component" method="upgrade"/>')
        old = PurePosixPath("site/helpers/imageselect.php")
        native = PurePosixPath("site/src/Helper/ImageSelectHelper.php")
        loader = PurePosixPath(BUILDER.PRESENTATION_HELPER_TRIAL_LOADER)
        bootstraps = (PurePosixPath("site/src/Legacy/LegacyBootstrap.php"),
                      PurePosixPath("admin/src/Legacy/LegacyBootstrap.php"))
        with TemporaryDirectory() as directory:
            root = Path(directory)
            self.assertFalse((ROOT / old).exists())
            for name in (native, loader, *bootstraps):
                path = root / name
                path.parent.mkdir(parents=True, exist_ok=True)
                path.write_bytes((ROOT / name).read_bytes())
            self.assertEqual(BUILDER.experimental_native_helper_bridges(root, manifest, {})[0], {old})
            self.assertEqual(BUILDER.experimental_native_helper_bridges(root, manifest, {}, extended=True)[0], {old})
            (root / old).parent.mkdir(parents=True, exist_ok=True)
            (root / old).write_bytes(b"<?php // local modification")
            self.assertEqual(BUILDER.experimental_native_helper_bridges(root, manifest, {})[0], set())
            (root / old).unlink()
            for name in (loader, native, *bootstraps):
                path = root / name
                original = path.read_bytes()
                if name in (old, loader):
                    path.write_bytes(b"<?php // local modification")
                else:
                    path.unlink()
                self.assertEqual(BUILDER.experimental_native_helper_bridges(root, manifest, {}, extended=True)[0], set())
                path.write_bytes(original)

    def test_retired_html_and_comments_omissions_require_native_dependencies(self):
        manifest = ET.fromstring('<extension type="component" method="upgrade"/>')
        for old, (_, dependencies) in BUILDER.PROMOTED_PRESENTATION_HELPERS.items():
            with self.subTest(old=old), TemporaryDirectory() as directory:
                root = Path(directory)
                self.assertFalse((ROOT / old).exists())
                for name in dependencies:
                    path = root / name
                    path.parent.mkdir(parents=True, exist_ok=True)
                    path.write_bytes((ROOT / name).read_bytes())
                path = PurePosixPath(old)
                self.assertIn(path, BUILDER.experimental_native_helper_bridges(root, manifest, {})[0])
                self.assertIn(path, BUILDER.experimental_native_helper_bridges(root, manifest, {}, extended=True)[0])
                for name in dependencies:
                    source = root / name
                    original = source.read_bytes()
                    source.write_bytes(original + b"\n// locally changed")
                    self.assertNotIn(path, BUILDER.experimental_native_helper_bridges(root, manifest, {}, extended=True)[0])
                    source.write_bytes(original)
                (root / old).parent.mkdir(parents=True, exist_ok=True)
                (root / old).write_bytes(b"<?php // locally customised wrapper")
                self.assertNotIn(path, BUILDER.experimental_native_helper_bridges(root, manifest, {})[0])

    def test_remaining_native_presentation_aliases_are_reduced_only(self):
        manifest = ET.fromstring('<extension type="component" method="upgrade"/>')
        for old, (_, dependencies) in BUILDER.NEXT_PRESENTATION_HELPER_TRIALS.items():
            with self.subTest(old=old), TemporaryDirectory() as directory:
                root = Path(directory)
                for name in (old, *dependencies):
                    path = root / name
                    path.parent.mkdir(parents=True, exist_ok=True)
                    path.write_bytes((ROOT / name).read_bytes())
                path = PurePosixPath(old)
                self.assertNotIn(path, BUILDER.experimental_native_helper_bridges(root, manifest, {})[0])
                self.assertIn(path, BUILDER.experimental_native_helper_bridges(root, manifest, {}, extended=True)[0])
                for name in (old, *dependencies):
                    source = root / name
                    original = source.read_bytes()
                    source.write_bytes(original + b"\n// locally changed")
                    self.assertNotIn(path, BUILDER.experimental_native_helper_bridges(root, manifest, {}, extended=True)[0])
                    source.write_bytes(original)
                (root / old).unlink()
                self.assertNotIn(path, BUILDER.experimental_native_helper_bridges(root, manifest, {}, extended=True)[0])


if __name__ == "__main__":
    unittest.main()
