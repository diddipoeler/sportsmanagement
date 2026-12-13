#!/usr/bin/env python3
"""Regression checks for explicit installer payload exclusions."""
import importlib.util
from pathlib import Path, PurePosixPath
import unittest
from tempfile import TemporaryDirectory
import xml.etree.ElementTree as ET

ROOT = Path(__file__).resolve().parents[2]
SPEC = importlib.util.spec_from_file_location(
    "package_builder", ROOT / ".github/scripts/build-joomla56-package.py")
BUILDER = importlib.util.module_from_spec(SPEC)
SPEC.loader.exec_module(BUILDER)


class OptionalFilesTest(unittest.TestCase):
    def test_undeclared_media(self):
        manifest = ET.fromstring('<extension><media folder="media/com_sportsmanagement">'
                                 '<folder>flags</folder></media></extension>')
        self.assertEqual(BUILDER.optional_media_roots(manifest), {
            PurePosixPath("media/com_sportsmanagement/flag_maps_world"),
            PurePosixPath("media/com_sportsmanagement/description"),
        })

    def test_declared_media_is_retained(self):
        manifest = ET.fromstring('<extension><media folder="media/com_sportsmanagement">'
                                 '<folder>flag_maps_world</folder></media></extension>')
        self.assertNotIn(PurePosixPath("media/com_sportsmanagement/flag_maps_world"),
                         BUILDER.optional_media_roots(manifest))

    def test_declared_parent_is_retained(self):
        manifest = ET.fromstring('<extension><media folder="media">'
                                 '<folder>com_sportsmanagement</folder></media></extension>')
        self.assertFalse(BUILDER.optional_media_roots(manifest))

    def test_jcomments_duplicate_requires_identical_retained_copy(self):
        duplicate, retained = next(iter(BUILDER.JCOMMENTS_DUPLICATES.items()))
        with TemporaryDirectory() as directory:
            root = Path(directory)
            source, target = root / duplicate, root / retained
            source.parent.mkdir(parents=True)
            target.parent.mkdir(parents=True, exist_ok=True)
            source.write_bytes(b"archive")
            self.assertFalse(BUILDER.duplicate_jcomments_files(root))
            target.write_bytes(b"different")
            self.assertFalse(BUILDER.duplicate_jcomments_files(root))
            target.write_bytes(b"archive")
            self.assertEqual(BUILDER.duplicate_jcomments_files(root),
                             {PurePosixPath(duplicate)})

    def test_current_jcomments_duplicates(self):
        self.assertEqual(len(BUILDER.duplicate_jcomments_files(ROOT)),
                         len(BUILDER.JCOMMENTS_DUPLICATES))

    def test_legacy_menu_metadata_requires_identical_native_copy(self):
        with TemporaryDirectory() as directory:
            root = Path(directory)
            relative = PurePosixPath("site/views/matrix/tmpl/default.xml")
            source = root / relative
            target = root / "site/tmpl/matrix/default.xml"
            source.parent.mkdir(parents=True)
            target.parent.mkdir(parents=True)
            source.write_bytes(b"<metadata/>")
            self.assertFalse(BUILDER.duplicate_legacy_menu_metadata(root))
            target.write_bytes(b"<different/>")
            self.assertFalse(BUILDER.duplicate_legacy_menu_metadata(root))
            target.write_bytes(source.read_bytes())
            self.assertEqual(BUILDER.duplicate_legacy_menu_metadata(root), {relative})
            other = source.with_name("form.xml")
            other.write_bytes(source.read_bytes())
            target.with_name("form.xml").write_bytes(source.read_bytes())
            self.assertEqual(BUILDER.duplicate_legacy_menu_metadata(root), {relative})

    def test_development_exclusions_are_exact(self):
        self.assertEqual({p.name for p in BUILDER.DEVELOPMENT_FILES},
                         {"Outlines.psd", "phpunit.xml"})
        self.assertTrue(all((ROOT / p).is_file() for p in BUILDER.DEVELOPMENT_FILES))


if __name__ == "__main__":
    unittest.main()
