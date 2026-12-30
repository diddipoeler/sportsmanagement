#!/usr/bin/env python3
"""Regression checks for explicit installer payload exclusions."""
import hashlib
import json
import importlib.util
from pathlib import Path, PurePosixPath
import unittest
import re
import shutil
from tempfile import TemporaryDirectory
import xml.etree.ElementTree as ET

ROOT = Path(__file__).resolve().parents[2]
SPEC = importlib.util.spec_from_file_location(
    "package_builder", ROOT / ".github/scripts/build-joomla56-package.py")
FORM_FIXTURES = ROOT / ".github/tests/fixtures/retired-admin-forms"
BUILDER = importlib.util.module_from_spec(SPEC)
SPEC.loader.exec_module(BUILDER)


def expected_projectteam_form():
    """Apply only the reviewed projectteam media changes to the retired fixture."""
    form = ET.parse(FORM_FIXTURES / "projectteam.xml").getroot()
    media = {field.get("name"): field for field in form.iter("field") if field.get("type") == "media"}
    for name in ("logo_big", "picture", "trikot_home", "trikot_away"):
        field = media[name]
        assert field.attrib.pop("showon") == "show_info:1[AND]show_image:1", name
    for name, old, new in (("trikot_home", "clubs_trikot_home", "clubkits_home"),
                           ("trikot_away", "clubs_trikot_away", "clubkits_away")):
        field = media[name]
        assert field.get("targetfolder") == old, name
        field.set("targetfolder", new)
    return form


class OptionalFilesTest(unittest.TestCase):
    def test_retired_obsolete_helpers_require_dependencies_and_no_runtime_references(self):
        expected = {PurePosixPath(p) for p in BUILDER.SOURCE_RETIRED_OBSOLETE_HELPERS}
        self.assertEqual(len(expected), 5)
        self.assertTrue(all(not (ROOT / p).exists() for p in expected))
        self.assertEqual(BUILDER.obsolete_helper_runtime_references(ROOT), set())
        self.assertEqual(BUILDER.reviewed_obsolete_helpers(ROOT), expected)
        self.assertEqual(BUILDER.legacy_cleanup_inventory(ROOT, expected), {})
        with TemporaryDirectory() as directory:
            root = Path(directory)
            for relative in BUILDER.OBSOLETE_HELPER_DEPENDENCIES:
                target = root / relative
                target.parent.mkdir(parents=True, exist_ok=True)
                target.write_bytes((ROOT / relative).read_bytes())
            self.assertEqual(BUILDER.reviewed_obsolete_helpers(root), expected)
            consumer = root / "site/src/old_consumer.php"
            consumer.write_text("<?php require 'iCalcreator.php';")
            self.assertEqual(BUILDER.obsolete_helper_runtime_references(root), {"site/src/old_consumer.php"})
            self.assertEqual(BUILDER.reviewed_obsolete_helpers(root), set())
            consumer.unlink()
            wrapper = PurePosixPath("site/libraries/sportsmanagement/arrayhelper.php")
            (root / wrapper).parent.mkdir(parents=True, exist_ok=True)
            (root / wrapper).write_bytes(b"<?php // customised")
            self.assertEqual(BUILDER.reviewed_obsolete_helpers(root), expected - {wrapper})
            (root / "site/src/Legacy/ArrayHelperCompatibility.php").write_bytes(b"<?php // changed")
            self.assertEqual(BUILDER.reviewed_obsolete_helpers(root), set())

    def test_retired_platform_libraries_require_dependencies_and_no_consumers(self):
        expected = {PurePosixPath(p) for p in BUILDER.SOURCE_RETIRED_PLATFORM_LIBRARIES}
        self.assertEqual(len(expected), 75)
        self.assertTrue(all(not (ROOT / p).exists() for p in expected))
        self.assertEqual(BUILDER.obsolete_platform_library_references(ROOT), set())
        self.assertEqual(BUILDER.reviewed_obsolete_platform_libraries(ROOT), expected)
        self.assertEqual(BUILDER.legacy_cleanup_inventory(ROOT, expected), {})
        with TemporaryDirectory() as directory:
            root = Path(directory)
            for relative in BUILDER.OBSOLETE_PLATFORM_LIBRARY_DEPENDENCIES:
                target = root / relative
                target.parent.mkdir(parents=True, exist_ok=True)
                target.write_bytes((ROOT / relative).read_bytes())
            self.assertEqual(BUILDER.reviewed_obsolete_platform_libraries(root), expected)
            consumer = root / "site/src/old_consumer.php"
            consumer.write_text("<?php new JGithub();")
            self.assertEqual(BUILDER.obsolete_platform_library_references(root), {"site/src/old_consumer.php"})
            self.assertEqual(BUILDER.reviewed_obsolete_platform_libraries(root), set())
            consumer.write_text("<?php require '/libraries/google-php/vendor/autoload.php';")
            self.assertEqual(BUILDER.reviewed_obsolete_platform_libraries(root), expected)
            consumer.write_text("<?php require '/libraries/google/data/calendar.php';")
            self.assertEqual(BUILDER.reviewed_obsolete_platform_libraries(root), set())
            consumer.write_text("<?php $paths = ['github.github', 'google.data.calendar'];")
            self.assertEqual(BUILDER.obsolete_platform_library_references(root), {"site/src/old_consumer.php"})
            self.assertEqual(BUILDER.reviewed_obsolete_platform_libraries(root), set())
            consumer.unlink()
            target = root / "admin/libraries/github/github.php"
            target.parent.mkdir(parents=True, exist_ok=True)
            target.write_bytes(b"<?php // customised")
            self.assertEqual(BUILDER.reviewed_obsolete_platform_libraries(root), set())
            target.unlink()
            (root / "admin/src/Model/GithubModel.php").write_bytes(b"<?php // changed native consumer")
            self.assertEqual(BUILDER.reviewed_obsolete_platform_libraries(root), set())

    def test_all_declared_modules_and_plugins_use_native_entrypoints(self):
        manifest = ET.parse(ROOT / "sportsmanagement.xml").getroot()
        modules = manifest.findall("modules/module")
        plugins = manifest.findall("plugins/plugin")
        self.assertEqual(len(modules), 30)
        self.assertEqual(len(plugins), 8)
        for node in modules + plugins:
            is_module = node.tag == "module"
            name = node.get(node.tag)
            base = ("admin/modules" if node.get("client") == "administrator" else "modules") if is_module else "plugins"
            directory = ROOT / base / name
            element = name if is_module else node.get("element")
            with self.subTest(extension=name):
                xml = ET.parse(directory / (element + ".xml")).getroot()
                self.assertTrue(xml.findtext("namespace", "").strip())
                self.assertTrue({"services", "src"} <= {n.text.strip() for n in xml.findall("files/folder")})
                self.assertTrue((directory / "services/provider.php").is_file())
                if is_module:
                    self.assertTrue((directory / "src/Dispatcher/Dispatcher.php").is_file())
                else:
                    self.assertTrue(list((directory / "src/Extension").glob("*.php")))
                expected = {"script.php"} if name == "jsm_search" else set()
                self.assertEqual({p.name for p in directory.glob("*.php")}, expected)
                self.assertEqual({n.text.strip() for n in xml.findall("files/filename")
                                  if n.text.strip().endswith(".php")}, expected)
                if expected:
                    self.assertEqual(xml.findtext("scriptfile"), "script.php")

    def test_module_and_plugin_configuration_native_fields(self):
        manifest = ET.parse(ROOT / "sportsmanagement.xml").getroot()
        prefix = r"Diddipoeler\Component\SportsManagement\Administrator\Field"
        core_types = {"text", "textarea", "list", "radio", "spacer", "number", "hidden",
                      "category", "filelist", "folderlist", "modulelayout", "accessiblemedia",
                      "color", "timezone", "url", "calendar"}
        forms = []
        for node in manifest.findall("modules/module") + manifest.findall("plugins/plugin"):
            name = node.get(node.tag)
            base = ("admin/modules" if node.get("client") == "administrator" else "modules") if node.tag == "module" else "plugins"
            element = node.get("element", name)
            tree = ET.parse(ROOT / base / name / (element + ".xml")).getroot()
            forms.extend(tree.findall("config"))
        forms.append(ET.parse(ROOT / "plugins/jsm_userprofile/profiles/profile.xml").getroot())
        checked = set()
        for form in forms:
            def check(node, inherited=""):
                namespace = node.get("addfieldprefix", inherited)
                self.assertNotIn("addfieldpath", node.attrib)
                if node.tag == "field":
                    kind = node.get("type", "").lower()
                    if kind and kind not in core_types:
                        self.assertEqual(namespace, prefix, kind)
                        native = ROOT / "admin/src/Field" / (kind.capitalize() + "Field.php")
                        self.assertTrue(native.is_file(), native)
                        checked.add(kind)
                for child in node:
                    check(child, namespace)
            check(form)
        self.assertTrue({"matchestemplatelist", "matchesflagsfolder", "serialnumber",
                         "extensionmessage", "extensionsubtitle"} <= checked)

    def test_retired_remaining_admin_forms(self):
        forms = BUILDER.reviewed_remaining_admin_form_revisions(ROOT)
        self.assertEqual(len(forms), 26, forms)
        self.assertFalse({str(p) for p in forms} & BUILDER.source_retired_cleanup_inventory(ROOT).keys())
        self.assertNotIn(PurePosixPath("admin/models/forms/clubname.xml"), forms)
        self.assertNotIn(PurePosixPath("admin/models/forms/filter_templates.xml"), forms)
        for path in forms:
            self.assertFalse((ROOT / path).exists())
        for name in ("club", "league", "playground"):
            native = ROOT / "admin/forms" / (name + "logohistory.xml")
            form = ET.parse(native).getroot()
            self.assertTrue({"picture", "seasons"} <= {e.get("name") for e in form.iter("fieldset")})
            view = (ROOT / "admin/tmpl/fieldsets" / ("default_" + name + "logos.php")).read_text()
            self.assertIn("/forms/" + name + "logohistory.xml", view)
            self.assertNotIn("/models/forms", view)
        season = ET.parse(ROOT / "admin/forms/filter_seasons.xml").getroot()
        self.assertIn("search_nation", {e.get("name") for e in season.iter("field")})
        with TemporaryDirectory() as directory:
            root = Path(directory)
            old = PurePosixPath("admin/models/forms/filter_seasons.xml")
            native = PurePosixPath("admin/forms/filter_seasons.xml")
            target = root / native
            target.parent.mkdir(parents=True, exist_ok=True)
            target.write_bytes((ROOT / native).read_bytes())
            self.assertEqual(BUILDER.reviewed_remaining_admin_form_revisions(root), {old})
            (root / old).parent.mkdir(parents=True)
            (root / old).write_text("<form/>")
            self.assertEqual(BUILDER.reviewed_remaining_admin_form_revisions(root), set())
            (root / old).unlink()
            target.unlink()
            self.assertEqual(BUILDER.reviewed_remaining_admin_form_revisions(root), set())

    def test_retired_unreferenced_legacy_runtime(self):
        paths = BUILDER.reviewed_unreferenced_legacy_runtime(ROOT)
        self.assertEqual(len(paths), 5, paths)
        self.assertTrue(all(not (ROOT / p).exists() for p in paths))
        self.assertFalse({str(p) for p in paths} & BUILDER.source_retired_cleanup_inventory(ROOT).keys())
        with TemporaryDirectory() as directory:
            root = Path(directory)
            for name in set(BUILDER.UNREFERENCED_LEGACY_RUNTIME_DEPENDENCIES) | {"sportsmanagement.xml"}:
                target = root / name
                target.parent.mkdir(parents=True, exist_ok=True)
                target.write_bytes((ROOT / name).read_bytes())
            self.assertEqual(BUILDER.reviewed_unreferenced_legacy_runtime(root), paths)
            restored = root / "site/legacy/resultsmatch.php"
            restored.parent.mkdir(parents=True, exist_ok=True)
            restored.write_text("<?php // custom compatibility code")
            self.assertEqual(BUILDER.reviewed_unreferenced_legacy_runtime(root), set())
            restored.unlink()
            consumer = root / "site/consumer.php"
            consumer.write_text("<?php require 'legacy/resultsmatch.php';")
            self.assertEqual(BUILDER.reviewed_unreferenced_legacy_runtime(root), set())
            consumer.write_text("<?php /* legacy.resultsround */")
            self.assertEqual(BUILDER.reviewed_unreferenced_legacy_runtime(root), set())
            consumer.unlink()
            dependency = root / "site/src/Model/ResultsDataModel.php"
            dependency.write_bytes(dependency.read_bytes() + b" ")
            self.assertEqual(BUILDER.reviewed_unreferenced_legacy_runtime(root), set())

    def test_retired_uninstalled_admin_duplicates(self):
        paths = BUILDER.reviewed_uninstalled_admin_duplicates(ROOT)
        self.assertEqual(len(paths), 2, paths)
        self.assertFalse({str(p) for p in paths} & BUILDER.source_retired_cleanup_inventory(ROOT).keys())
        self.assertTrue(all(not (ROOT / path).exists() for path in paths))
        with TemporaryDirectory() as directory:
            root = Path(directory)
            for name in {BUILDER.BASEBALL_STRUCTURE, "sportsmanagement.xml"}:
                target = root / name
                target.parent.mkdir(parents=True, exist_ok=True)
                target.write_bytes((ROOT / name).read_bytes())
            self.assertEqual(BUILDER.reviewed_uninstalled_admin_duplicates(root), paths)
            extra = root / "admin/extensions/custom.php"
            extra.parent.mkdir(parents=True)
            extra.write_text("<?php")
            self.assertEqual(BUILDER.reviewed_uninstalled_admin_duplicates(root), set())
            extra.unlink()
            consumer = root / "admin/consumer.php"
            consumer.write_text("<?php /* com_sportsmanagement/baseball.xml */")
            self.assertEqual(BUILDER.reviewed_uninstalled_admin_duplicates(root), set())
            consumer.unlink()
            canonical = root / BUILDER.BASEBALL_STRUCTURE
            canonical.write_bytes(canonical.read_bytes() + b" ")
            self.assertEqual(BUILDER.reviewed_uninstalled_admin_duplicates(root), set())

    def test_retired_final_field_bridges(self):
        paths = BUILDER.reviewed_retired_final_field_bridges(ROOT)
        self.assertEqual(len(paths), 4, paths)
        self.assertTrue(all(not (ROOT / p).exists() for p in paths))
        self.assertFalse({str(p) for p in paths} & BUILDER.source_retired_cleanup_inventory(ROOT).keys())
        with TemporaryDirectory() as directory:
            root = Path(directory)
            for name in set(BUILDER.FINAL_FIELD_BRIDGE_DEPENDENCIES):
                target = root / name
                target.parent.mkdir(parents=True, exist_ok=True)
                target.write_bytes((ROOT / name).read_bytes())
            self.assertEqual(BUILDER.reviewed_retired_final_field_bridges(root), paths)
            restored = root / "admin/models/fields/imageselect.php"
            restored.parent.mkdir(parents=True)
            restored.write_text("<?php // custom field")
            self.assertEqual(BUILDER.reviewed_retired_final_field_bridges(root), set())
            restored.unlink()
            consumer = root / "admin/custom.php"
            consumer.write_text("<?php new JFormFieldImageSelect();")
            self.assertEqual(BUILDER.reviewed_retired_final_field_bridges(root), set())
            consumer.unlink()
            form = root / "admin/custom.xml"
            form.write_text('<form><field type="imageselect"/></form>')
            self.assertEqual(BUILDER.reviewed_retired_final_field_bridges(root), set())
            form.write_text('<form addfieldprefix="' + BUILDER.FINAL_FIELD_PREFIX + '"><field type="imageselect"/></form>')
            self.assertEqual(BUILDER.reviewed_retired_final_field_bridges(root), paths)
            target = root / "admin/src/Field/ImageSelectField.php"
            target.write_bytes(target.read_bytes() + b" ")
            self.assertEqual(BUILDER.reviewed_retired_final_field_bridges(root), set())

    def test_retired_special_mvc_bridges(self):
        paths = BUILDER.reviewed_retired_special_mvc_bridges(ROOT)
        self.assertEqual(len(paths), 9, paths)
        self.assertTrue(all(not (ROOT / p).exists() for p in paths))
        self.assertFalse({str(p) for p in paths} & BUILDER.source_retired_cleanup_inventory(ROOT).keys())
        self.assertEqual(set(BUILDER.SPECIAL_MVC_NATIVE_TARGETS), {str(p) for p in paths})
        with TemporaryDirectory() as directory:
            root = Path(directory)
            for name in set(BUILDER.SPECIAL_MVC_BRIDGE_DEPENDENCIES):
                target = root / name
                target.parent.mkdir(parents=True, exist_ok=True)
                target.write_bytes((ROOT / name).read_bytes())
            self.assertEqual(BUILDER.reviewed_retired_special_mvc_bridges(root), paths)
            restored = root / "site/models/editclub.php"
            restored.parent.mkdir(parents=True)
            restored.write_text("<?php // custom model")
            self.assertEqual(BUILDER.reviewed_retired_special_mvc_bridges(root), set())
            restored.unlink()
            consumer = root / "site/custom.php"
            consumer.write_text("<?php require 'models/editclub.php';")
            self.assertEqual(BUILDER.reviewed_retired_special_mvc_bridges(root), set())
            consumer.write_text("<?php /* controllers.match */")
            self.assertEqual(BUILDER.reviewed_retired_special_mvc_bridges(root), set())
            consumer.unlink()
            target = root / "site/src/Legacy/LegacySiteModelAliases.php"
            target.write_bytes(target.read_bytes() + b" ")
            self.assertEqual(BUILDER.reviewed_retired_special_mvc_bridges(root), set())

    def test_retired_site_special_runtime(self):
        paths = BUILDER.reviewed_retired_site_special_runtime(ROOT)
        self.assertEqual(len(paths), 3, paths)
        self.assertTrue(all(not (ROOT / p).exists() for p in paths))
        self.assertFalse({str(p) for p in paths} & BUILDER.source_retired_cleanup_inventory(ROOT).keys())
        self.assertEqual(set(BUILDER.SITE_SPECIAL_RUNTIME_TARGETS), {str(p) for p in paths})
        with TemporaryDirectory() as directory:
            root = Path(directory)
            for name in set(BUILDER.SITE_SPECIAL_RUNTIME_DEPENDENCIES):
                target = root / name
                target.parent.mkdir(parents=True, exist_ok=True)
                target.write_bytes((ROOT / name).read_bytes())
            self.assertEqual(BUILDER.reviewed_retired_site_special_runtime(root), paths)
            restored = root / "site/models/pagination.php"
            restored.parent.mkdir(parents=True)
            restored.write_text("<?php // custom pagination")
            self.assertEqual(BUILDER.reviewed_retired_site_special_runtime(root), set())
            restored.unlink()
            consumer = root / "site/custom.php"
            consumer.write_text("<?php require 'models/results.php';")
            self.assertEqual(BUILDER.reviewed_retired_site_special_runtime(root), set())
            consumer.write_text("<?php /* models.pagination */")
            self.assertEqual(BUILDER.reviewed_retired_site_special_runtime(root), set())
            consumer.unlink()
            target = root / "site/src/Legacy/LegacySiteModelAliases.php"
            target.write_bytes(target.read_bytes() + b" ")
            self.assertEqual(BUILDER.reviewed_retired_site_special_runtime(root), set())

    def test_unused_module_helpers_trial(self):
        paths = BUILDER.reviewed_unused_module_helpers(ROOT)
        self.assertEqual(len(paths), 23, paths)
        self.assertEqual(len(BUILDER.NATIVE_MODULE_HELPER_TARGETS), 22)
        self.assertEqual(len(BUILDER.SOURCE_RETIRED_MODULE_HELPERS), 23)
        self.assertTrue(all(not (ROOT / p).exists() for p in BUILDER.SOURCE_RETIRED_MODULE_HELPERS))
        self.assertTrue(all((ROOT / p).is_file() for p in BUILDER.UNUSED_MODULE_HELPER_TRIAL))
        self.assertFalse({str(p) for p in paths} & BUILDER.source_retired_cleanup_inventory(ROOT).keys())
        with TemporaryDirectory() as directory:
            root = Path(directory)
            for name in set(BUILDER.UNUSED_MODULE_HELPER_TRIAL) | set(BUILDER.UNUSED_MODULE_HELPER_DEPENDENCIES):
                target = root / name
                target.parent.mkdir(parents=True, exist_ok=True)
                target.write_bytes((ROOT / name).read_bytes())
            self.assertEqual(BUILDER.reviewed_unused_module_helpers(root), paths)
            restored = root / next(iter(BUILDER.SOURCE_RETIRED_MODULE_HELPERS))
            restored.parent.mkdir(parents=True, exist_ok=True)
            restored.write_text("<?php // custom helper")
            self.assertEqual(BUILDER.reviewed_unused_module_helpers(root), set())
            restored.unlink()
            consumer = root / "modules/custom.php"
            consumer.write_text("<?php ClubiconsCompatibilityHelper::getData();")
            self.assertEqual(BUILDER.reviewed_unused_module_helpers(root), set())
            consumer.unlink()
            target = root / "modules/mod_sportsmanagement_birthday/src/Helper/BirthdayHelper.php"
            target.write_bytes(target.read_bytes() + b" ")
            self.assertEqual(BUILDER.reviewed_unused_module_helpers(root), set())

    def test_module_cleanup_inventory_is_separate_and_reviewed(self):
        manifest = ET.parse(ROOT / "sportsmanagement.xml").getroot()
        reviewed = BUILDER.reviewed_unused_module_helpers(ROOT)
        inventory = BUILDER.reviewed_module_cleanup_inventory(ROOT, reviewed, manifest)
        self.assertEqual(len(inventory), 22)
        self.assertEqual(sum(len(x["retired"]) for x in inventory.values()), 23)
        for module, entry in inventory.items():
            self.assertEqual(len(entry["required"]), 4)
            for path, digest in entry["retired"].items():
                self.assertEqual(digest, BUILDER.SOURCE_RETIRED_MODULE_HELPERS[f"modules/{module}/{path}"])
        self.assertEqual(BUILDER.reviewed_module_cleanup_inventory(ROOT, set(), manifest), {})
        manifest.remove(manifest.find("modules"))
        self.assertEqual(BUILDER.reviewed_module_cleanup_inventory(ROOT, reviewed, manifest), {})

    def test_candidate_update_sites_and_cleanup_use_archived_manifest(self):
        manifest = ET.parse(ROOT / "sportsmanagement.xml").getroot()
        replacements = BUILDER.candidate_update_manifests(ROOT, manifest, {})
        self.assertIn(PurePosixPath("sportsmanagement.xml"), replacements)
        self.assertEqual(len(replacements), 38)
        urls = set()
        for path, data in replacements.items():
            source = (ROOT / path).read_bytes()
            original = ET.fromstring(source)
            rewritten = ET.fromstring(data)
            for before, after in zip(original.findall("updateservers/server"),
                                     rewritten.findall("updateservers/server")):
                self.assertEqual(after.text, BUILDER.candidate_update_url(path))
                urls.add(after.text)
                self.assertEqual(before.attrib, after.attrib)
                after.text = before.text
            self.assertEqual(ET.tostring(original), ET.tostring(rewritten))
        self.assertEqual(len(urls), 38)
        self.assertEqual(BUILDER.candidate_update_manifests(ROOT, manifest, replacements), replacements)
        reviewed = BUILDER.reviewed_unused_module_helpers(ROOT)
        inventory = BUILDER.reviewed_module_cleanup_inventory(ROOT, reviewed, manifest, replacements)
        self.assertEqual(len(inventory), 22)
        for module, entry in inventory.items():
            path = PurePosixPath("modules") / module / (module + ".xml")
            data = replacements.get(path, (ROOT / path).read_bytes())
            self.assertEqual(entry["required"][module + ".xml"], hashlib.sha256(data).hexdigest())
        with TemporaryDirectory() as directory:
            root = Path(directory)
            path = root / "sportsmanagement.xml"
            path.write_text("<extension><updateservers><server type='extension'>"
                            "https://unrelated.example/update.xml</server></updateservers></extension>")
            with self.assertRaisesRegex(ValueError, "Unexpected candidate update site"):
                BUILDER.candidate_update_manifests(root, ET.parse(path).getroot(), {})

    def test_retired_final_admin_form_asset_and_field_paths(self):
        forms = BUILDER.reviewed_final_admin_form_trial(ROOT)
        field = BUILDER.reviewed_final_field_alias_trial(ROOT)
        js = BUILDER.reviewed_legacy_form_script_trial(ROOT)
        self.assertEqual(len(forms), 2)
        self.assertEqual(field, {PurePosixPath("admin/models/fields/userlist.php")})
        self.assertEqual(js, {PurePosixPath("admin/models/forms/sportsmanagement.js")})
        self.assertFalse({str(p) for p in forms | field | js} & BUILDER.source_retired_cleanup_inventory(ROOT).keys())
        self.assertTrue(all(not (ROOT / p).exists() for p in forms | field | js))
        native = ET.parse(ROOT / "admin/forms/clubname.xml").getroot()
        for name in ("modified", "modified_by"):
            value = next(e for e in native.iter("field") if e.get("name") == name)
            self.assertEqual(value.get("filter"), "unset")
            self.assertEqual(value.get("disabled"), "true")
        for p in js:
            target = PurePosixPath(BUILDER.SOURCE_RETIRED_FORM_SCRIPT[str(p)][0])
            self.assertFalse((ROOT / p).exists())
            with TemporaryDirectory() as directory:
                root = Path(directory)
                for name in (target,):
                    dest = root / name
                    dest.parent.mkdir(parents=True, exist_ok=True)
                    dest.write_bytes((ROOT / name).read_bytes())
                self.assertEqual(BUILDER.reviewed_legacy_form_script_trial(root), {p})
                (root / "admin/consumer.php").write_text("<?php /* models/forms/sportsmanagement.js */")
                self.assertEqual(BUILDER.reviewed_legacy_form_script_trial(root), set())

    def test_retired_additional_native_forms_and_field_aliases(self):
        forms = BUILDER.reviewed_additional_native_forms(ROOT)
        aliases = BUILDER.reviewed_additional_form_aliases(ROOT)
        self.assertEqual(len(forms), 21, forms)
        self.assertEqual(len(aliases), 58, aliases)
        self.assertTrue(all(not (ROOT / p).exists() for p in forms | aliases))
        self.assertFalse({str(p) for p in forms | aliases} & BUILDER.source_retired_cleanup_inventory(ROOT).keys())
        with TemporaryDirectory() as directory:
            root = Path(directory)
            form = PurePosixPath("admin/models/forms/filter_clubs.xml")
            replacement = PurePosixPath("admin/forms/filter_clubs.xml")
            field = PurePosixPath("admin/models/fields/agegrouplist.php")
            target = PurePosixPath("admin/src/Field/AgegrouplistField.php")
            registry = PurePosixPath("admin/src/Legacy/LegacyFormAliases.php")
            for relative in (replacement, target, registry):
                path = root / relative
                path.parent.mkdir(parents=True, exist_ok=True)
                path.write_bytes((ROOT / relative).read_bytes())
            self.assertEqual(BUILDER.reviewed_additional_native_forms(root), {form})
            self.assertEqual(BUILDER.reviewed_additional_form_aliases(root), {field})
            # Custom restored files must never be silently omitted.
            (root / form).parent.mkdir(parents=True)
            (root / form).write_text("<form/>")
            self.assertEqual(BUILDER.reviewed_additional_native_forms(root), set())
            (root / form).unlink()
            (root / field).parent.mkdir(parents=True)
            (root / field).write_text("<?php // customised")
            self.assertEqual(BUILDER.reviewed_additional_form_aliases(root), set())
            (root / field).unlink()
            (root / replacement).unlink()
            self.assertEqual(BUILDER.reviewed_additional_native_forms(root), set())
            (root / registry).write_text("<?php // alias removed")
            self.assertEqual(BUILDER.reviewed_additional_form_aliases(root), set())

    def test_remaining_site_forms_elements_and_statistics_native(self):
        forms = BUILDER.reviewed_additional_site_forms(ROOT)
        elements = BUILDER.reviewed_additional_element_aliases(ROOT)
        placeholder = BUILDER.reviewed_obsolete_field_placeholder(ROOT)
        self.assertEqual(len(forms), 2)
        self.assertEqual(len(elements), 26)
        self.assertTrue(all(not (ROOT / p).exists() for p in forms | elements | placeholder))
        self.assertEqual(placeholder, {PurePosixPath("admin/models/fields/playgroundnotiz.php")})
        self.assertFalse({str(p) for p in forms | elements | placeholder}
                         & BUILDER.source_retired_cleanup_inventory(ROOT).keys())
        self.assertIn("/components/com_sportsmanagement/forms", (ROOT / "site/src/Model/EditclubModel.php").read_text())
        self.assertIn("KunenaCategoryList", (ROOT / "site/forms/editclub.xml").read_text())
        for path in sorted((ROOT / "admin/statistics").glob("*.xml")):
            xml = ET.parse(path).getroot()
            self.assertEqual(xml.tag, "config", path)
            self.assertEqual(xml.get("addfieldprefix"), r"Diddipoeler\Component\SportsManagement\Administrator\Field")
            for node in xml.iter():
                self.assertNotIn("addfieldpath", node.attrib, path)
                self.assertNotIn("addrulepath", node.attrib, path)
        self.assertEqual(len(list((ROOT / "admin/statistics").glob("*.xml"))), 11)
        with TemporaryDirectory() as directory:
            root = Path(directory)
            path = PurePosixPath("admin/models/fields/playgroundnotiz.php")
            target = root / path
            target.parent.mkdir(parents=True)
            self.assertEqual(BUILDER.reviewed_obsolete_field_placeholder(root), {path})
            target.write_text("<?php // customised")
            self.assertEqual(BUILDER.reviewed_obsolete_field_placeholder(root), set())
            target.unlink()
            consumer = root / "admin/test.xml"
            consumer.write_text('<field type="playgroundnotiz" />')
            self.assertEqual(BUILDER.reviewed_obsolete_field_placeholder(root), set())

    def test_retired_mvc_library_bridges_require_reviewed_dependency_bytes(self):
        expected = {PurePosixPath(p) for p in BUILDER.SOURCE_RETIRED_MVC_LIBRARY_BRIDGES}
        self.assertEqual(len(expected), 8)
        self.assertEqual(BUILDER.reviewed_mvc_library_bridges(ROOT), expected)
        self.assertEqual(BUILDER.legacy_cleanup_inventory(ROOT, expected), {})
        self.assertTrue(all(not (ROOT / p).exists() for p in expected))
        with TemporaryDirectory() as directory:
            root = Path(directory)
            for relative in BUILDER.MVC_LIBRARY_DEPENDENCIES:
                target = root / relative
                target.parent.mkdir(parents=True, exist_ok=True)
                target.write_bytes((ROOT / relative).read_bytes())
            self.assertEqual(BUILDER.reviewed_mvc_library_bridges(root), expected)
            wrapper = next(iter(expected))
            (root / wrapper).parent.mkdir(parents=True, exist_ok=True)
            (root / wrapper).write_bytes(b"<?php // customised wrapper")
            self.assertEqual(BUILDER.reviewed_mvc_library_bridges(root), expected - {wrapper})
            loader = root / "site/src/Legacy/LegacySiteLibraryAliases.php"
            loader.write_bytes(b"<?php // unreviewed loader")
            self.assertEqual(BUILDER.reviewed_mvc_library_bridges(root), set())

    def test_retired_calendar_bridges_and_lazy_browser(self):
        module = ROOT / "modules/mod_sportsmanagement_calendar"
        manifest = ET.parse(module / "mod_sportsmanagement_calendar.xml").getroot()
        declared = {(node.text or "").strip() for node in manifest.findall("files/*")}
        for path in ['calendarClass.php', 'calendarFunctions.php', 'connectors/calendarRuntime_j5.php', 'connectors/sportsmanagement_j5.php', 'connectors/jevents_j5.php', 'connectors/livescore_j5.php', 'connectors/index.html']:
            self.assertFalse((module / path).exists(), path)
            self.assertNotIn(path, declared)
        self.assertNotIn("connectors", declared)
        self.assertTrue({"services", "src", "tmpl"} <= declared)
        for file in ("Runtime/CalendarBootstrap.php", "Runtime/CalendarRenderer.php",
                     "Runtime/CalendarRuntime.php", "Runtime/CalendarFunctions.php",
                     "Legacy/CalendarFunctions.php", "Connector/CalendarConnectorLoader.php",
                     "Connector/SportsmanagementConnector.php", "Connector/JEventsConnector.php",
                     "Connector/LivescoreConnector.php"):
            self.assertTrue((module / "src" / file).is_file(), file)
        self.assertFalse((ROOT / "admin/helpers/browser.php").exists())
        self.assertEqual(hashlib.sha256((ROOT / "admin/src/Legacy/Browser/Browser.php").read_bytes()).hexdigest(),
                         "8ee0648ab1f41a743a13f470c4f4781640a97c55f715f0c29be3e69878c674c7")
        admin = (ROOT / "admin/src/Legacy/LegacyBootstrap.php").read_text()
        self.assertNotIn("helpers/browser.php", admin)
        self.assertIn("LegacyBrowserLoader::register();", admin)
        site = (ROOT / "site/src/Legacy/LegacyBootstrap.php").read_text()
        self.assertNotIn("helpers.iCalcreator", site)
        self.assertIn("FixtureCalendarHelper::render(", (ROOT / "site/src/View/Ical/HtmlView.php").read_text())

    def test_bootstraps_use_native_library_alias_loaders(self):
        for client, loader in (("admin", "LegacyAdministratorLibraryAliases"),
                               ("site", "LegacySiteLibraryAliases")):
            directory = ROOT / client / "src/Legacy"
            bootstrap = (directory / "LegacyBootstrap.php").read_text()
            aliases = (directory / (loader + ".php")).read_text()
            for method in ("registerModels", "registerControllers", "registerView"):
                self.assertIn(loader + "::" + method + "();", bootstrap)
                self.assertIn("function " + method + "(", aliases)
            for name in ("model", "controller", "view", "table", "formbehavior2"):
                self.assertNotIn("'libraries.sportsmanagement." + name + "'", bootstrap)
            self.assertIn("class_alias(", aliases)
            self.assertIn("LegacyAdministratorLibraryAliases::registerTable();", bootstrap)
            self.assertIn("LegacyAdministratorLibraryAliases::registerFormBehavior();", bootstrap)

    def test_retired_scoresheet_entry_and_relocated_json_codec(self):
        old = ROOT / "site/helpers/JSON.php"
        moved = ROOT / "site/src/Legacy/Json/ServicesJson.php"
        self.assertFalse(old.exists())
        self.assertFalse((ROOT / "site/helpers/scoresheet.php").exists())
        self.assertEqual(hashlib.sha256(moved.read_bytes()).hexdigest(),
                         "4616d27c9a58c6ecf93ac0d346ed6ff2e80e97c98a01c8067f2ee41123d5e88c")
        for client in ("admin", "site"):
            boot = (ROOT / client / "src/Legacy/LegacyBootstrap.php").read_text()
            self.assertNotIn("'helpers.JSON'", boot)
            self.assertIn("'src.Legacy.Json.ServicesJson'", boot)
        boot = (ROOT / "site/src/Legacy/LegacyBootstrap.php").read_text()
        self.assertNotIn("'helpers.scoresheet'", boot)
        self.assertIn("ScoresheetDependencyService::load();", boot)
        # PDF library files are still needed by the native dependency service.
        for file in ("FilterASCIIHex.php", "FilterASCII85.php", "FilterFlate.php",
                     "FilterLZW.php", "FilterStandard.php", "fpdm.php"):
            self.assertTrue((ROOT / "site/helpers/scoresheet" / file).is_file())

    def test_retired_installer_is_hash_guarded(self):
        path = PurePosixPath("admin/helpers/jinstallationhelper.php")
        self.assertFalse((ROOT / path).exists())
        self.assertEqual(BUILDER.retired_installer_helper_trial(ROOT), set())
        self.assertNotIn(str(path), BUILDER.legacy_cleanup_inventory(ROOT, {path}))
        with TemporaryDirectory() as directory:
            root = Path(directory)
            target = root / path
            target.parent.mkdir(parents=True)
            target.write_bytes(b"<?php // local customisation")
            self.assertEqual(BUILDER.retired_installer_helper_trial(root), set())

    def test_retired_import_helpers_are_hash_guarded(self):
        paths = {PurePosixPath("admin/helpers/sepa_helper.php"),
                 PurePosixPath("admin/helpers/xml_parser.php")}
        for path in paths:
            self.assertFalse((ROOT / path).exists())
        self.assertEqual(BUILDER.retired_import_helper_trial(ROOT), set())
        self.assertEqual(BUILDER.legacy_cleanup_inventory(ROOT, paths), {})
        with TemporaryDirectory() as directory:
            root = Path(directory)
            for path in paths:
                target = root / path
                target.parent.mkdir(parents=True, exist_ok=True)
                target.write_bytes(b"<?php // local customisation")
            self.assertEqual(BUILDER.retired_import_helper_trial(root), set())

    def test_source_retired_native_bridges_have_no_stale_manifest_entries(self):
        manifest = ET.parse(ROOT / "sportsmanagement.xml").getroot()
        entries, replacements = BUILDER.reviewed_native_entrypoint_trial(ROOT, manifest)
        helpers, replacements = BUILDER.experimental_native_helper_bridges(ROOT, manifest, replacements)
        retired = {PurePosixPath(path) for path in BUILDER.SOURCE_RETIRED_NATIVE_BRIDGES}
        self.assertEqual(len(retired), 86)
        self.assertTrue(retired <= entries | helpers)
        for path in retired:
            self.assertFalse((ROOT / path).exists())
            if path.parts[:2] in (("admin", "helpers"), ("site", "helpers")):
                if str(path) in BUILDER.NEXT_COMPONENT_HELPER_BRIDGES:
                    natives = BUILDER.NEXT_COMPONENT_HELPER_BRIDGES[str(path)][1]
                elif str(path) in BUILDER.EXPERIMENTAL_COMPONENT_HELPERS:
                    natives = (BUILDER.EXPERIMENTAL_COMPONENT_HELPERS[str(path)][1],)
                elif str(path) in BUILDER.PROMOTED_PRESENTATION_HELPERS:
                    natives = BUILDER.PROMOTED_PRESENTATION_HELPERS[str(path)][1]
                else:
                    natives = next(targets for group, targets in (BUILDER.REVIEWED_COMPONENT_HELPER_GROUPS + BUILDER.REVIEWED_PRESENTATION_HELPER_GROUPS)
                                   if str(path) in group)
                self.assertTrue(all((ROOT / native).is_file() for native in natives))
            else:
                xml = path.parent / (path.parent.name + ".xml")
                tree = ET.parse(ROOT / xml).getroot()
                self.assertNotIn(path.name, [(node.text or "").strip() for node in tree.findall("files/filename")])
                self.assertTrue((ROOT / path.parent / "services/provider.php").is_file())
            self.assertNotIn(str(path), BUILDER.legacy_cleanup_inventory(ROOT, retired))

    def test_orphan_world_navigation_module_is_not_packaged(self):
        manifest = ET.parse(ROOT / "sportsmanagement.xml").getroot()
        name = "mod_sportsmanagement_world_navigation_menu"
        self.assertNotIn(name, {node.get("module") for node in manifest.findall("modules/module")})
        self.assertFalse((ROOT / "modules" / name).exists())

    def test_native_entrypoint_trial_preserves_all_other_manifest_data(self):
        manifest = ET.parse(ROOT / "sportsmanagement.xml").getroot()
        omitted, replacements = BUILDER.reviewed_native_entrypoint_trial(ROOT, manifest)
        self.assertEqual(len(omitted), 31)
        self.assertEqual(len(replacements), 31)
        self.assertEqual(len(BUILDER.NATIVE_MODULE_ENTRYPOINTS), 29)
        self.assertEqual({str(path) for path in omitted if path.parts[0] != "plugins"},
                         set(BUILDER.NATIVE_MODULE_ENTRYPOINTS))
        quickicon = PurePosixPath("admin/modules/mod_sportsmanagement_quickicon")
        self.assertIn(quickicon / "mod_sportsmanagement_quickicon.php", omitted)
        self.assertEqual(ET.fromstring(replacements[quickicon /
            "mod_sportsmanagement_quickicon.xml"]).get("client"), "administrator")
        self.assertNotIn(PurePosixPath(
            "modules/mod_sportsmanagement_eventsranking/mod_sportsmanagement_eventsranking.php"), omitted)
        self.assertIn(PurePosixPath("plugins/jsm_search/search_sportsmanagement.php"), omitted)
        self.assertIn(PurePosixPath("plugins/jsm_sportbootstrap/jsm_sportbootstrap.php"), omitted)
        for path, data in replacements.items():
            present = ET.fromstring(data)
            self.assertTrue(present.findtext("namespace"))
            self.assertTrue(any((n.text or "").strip() == "services"
                                for n in present.findall("./files/folder")))
            removed = [item.name for item in omitted if item.parent == path.parent]
            self.assertEqual(len(removed), 1)
            self.assertNotIn(removed[0], [(node.text or "").strip()
                                         for node in present.findall("./files/filename")])
        self.assertEqual(ET.fromstring(replacements[PurePosixPath(
            "plugins/jsm_search/jsm_search.xml")]).findtext("scriptfile"), "script.php")
        # A local executable module customization is never silently removed.
        with TemporaryDirectory() as directory:
            root = Path(directory)
            base = Path("modules/mod_sportsmanagement_ranking")
            for name in ("mod_sportsmanagement_ranking.xml",
                         "src/Dispatcher/Dispatcher.php", "services/provider.php"):
                source = root / base / name
                source.parent.mkdir(parents=True, exist_ok=True)
                source.write_bytes((ROOT / base / name).read_bytes())
            source = root / base / "mod_sportsmanagement_ranking.php"
            # Recreate the reviewed historical guard only inside this fixture.
            original = b"<?php\n/**\n * SportsManagement Joomla 5/6 module entry compatibility file.\n *\n * The active module is booted by services/provider.php and the namespaced dispatcher.\n *\n * @version    5.6.0\n * @author     diddipoeler\n * @copyright  Copyright (C) diddipoeler\n * @license    GNU General Public License version 2 or later; see LICENSE.txt\n */\n\\defined('_JEXEC') or die;\n"
            xml = root / base / 'mod_sportsmanagement_ranking.xml'
            tree = ET.parse(xml)
            ET.SubElement(tree.getroot().find('files'), 'filename').text = source.name
            tree.write(xml, encoding='utf-8')
            # Even a modified guard literal or a comment-only change is not
            # one of the reviewed source files.
            for changed in (original + b"\n echo 'custom';",
                            original.replace(b"'_JEXEC'", b"'_J EXEC'"),
                            original + b"\n// custom metadata"):
                source.write_bytes(changed)
                self.assertEqual(BUILDER.reviewed_native_entrypoint_trial(root, manifest), (set(), {}))
            source.write_bytes(original)
            self.assertEqual(BUILDER.reviewed_native_entrypoint_trial(root, manifest)[0],
                             {PurePosixPath(base / source.name)})

    def test_native_entrypoint_trial_rejects_wrong_module_client(self):
        manifest = ET.parse(ROOT / "sportsmanagement.xml").getroot()
        base = Path("admin/modules/mod_sportsmanagement_quickicon")
        with TemporaryDirectory() as directory:
            root = Path(directory)
            for name in ("mod_sportsmanagement_quickicon.xml",
                         "src/Dispatcher/Dispatcher.php", "services/provider.php"):
                source = root / base / name
                source.parent.mkdir(parents=True, exist_ok=True)
                source.write_bytes((ROOT / base / name).read_bytes())
            xml = root / base / "mod_sportsmanagement_quickicon.xml"
            xml.write_bytes(xml.read_bytes().replace(b'client="administrator"', b'client="site"'))
            self.assertEqual(BUILDER.reviewed_native_entrypoint_trial(root, manifest), (set(), {}))

    def test_standard_and_compact_builds_omit_reviewed_native_entries(self):
        import json
        from zipfile import ZipFile
        manifest = ET.fromstring("""<extension type="component" method="upgrade">
            <element>com_sportsmanagement</element><version>5.6.0</version>
            <scriptfile>script.joomla56.php</scriptfile>
            <modules>
                <module module="mod_sportsmanagement_ranking" client="site"/>
                <module module="mod_sportsmanagement_quickicon" client="administrator"/>
            </modules>
            <plugins><plugin plugin="jsm_search" element="jsm_search" group="finder"/></plugins>
            </extension>""")
        entries, replacements = BUILDER.reviewed_native_entrypoint_trial(ROOT, manifest)
        self.assertEqual(len(entries), 3)
        with TemporaryDirectory() as directory:
            root = Path(directory)
            for name in ("admin", "site", "media", "modules", "plugins", "plugins_cb"):
                (root / name).mkdir()
            for name in ("script.joomla56.php", "LICENSE.txt", "changelog.xml", "index.html"):
                (root / name).write_bytes(b"fixture")
            ET.ElementTree(manifest).write(root / "sportsmanagement.xml", encoding="utf-8")
            for path in entries:
                xml = next(p for p in replacements if p.parent == path.parent)
                native = ("src/Extension/Sportsmanagement.php" if path.parts[0] == "plugins"
                          else "src/Dispatcher/Dispatcher.php")
                for source in (path, xml, path.parent / native, path.parent / "services/provider.php"):
                    target = root / source
                    target.parent.mkdir(parents=True, exist_ok=True)
                    if (ROOT / source).is_file():
                        target.write_bytes((ROOT / source).read_bytes())
                    else:
                        self.assertIn(str(source), BUILDER.SOURCE_RETIRED_NATIVE_BRIDGES)
            feed = root / "package/updates/inactive.xml"
            feed.parent.mkdir(parents=True)
            feed.write_bytes((ROOT / "package/updates/inactive.xml").read_bytes())
            candidate_replacements = BUILDER.candidate_update_manifests(root, manifest, replacements)
            for name, options in (("standard", {}), ("compact", {"declared_only": True}),
                                  ("compat", {"prune_native_entrypoints": True})):
                output = root / (name + ".zip")
                BUILDER.build(root, output, **options)
                with ZipFile(output) as archive:
                    cleanup = json.loads(archive.read("jsm-legacy-cleanup.json"))
                    for path in entries:
                        self.assertNotIn(str(path), archive.namelist())
                        self.assertNotIn(str(path), cleanup)
                        self.assertEqual((root / path).is_file(), (ROOT / path).is_file())
                    for path, data in candidate_replacements.items():
                        self.assertEqual(archive.read(str(path)), data)
                        self.assertEqual((root / path).read_bytes(), (ROOT / path).read_bytes())
            self.assertEqual((root / "standard.zip").read_bytes(),
                             (root / "compat.zip").read_bytes())
            custom = PurePosixPath("modules/mod_sportsmanagement_ranking/mod_sportsmanagement_ranking.php")
            (root / custom).write_bytes(b"<?php echo 'custom';")
            BUILDER.build(root, root / "custom.zip")
            with ZipFile(root / "custom.zip") as archive:
                self.assertEqual(archive.read(str(custom)), b"<?php echo 'custom';")
                xml = custom.with_suffix(".xml")
                custom_replacements = BUILDER.candidate_update_manifests(root, manifest, {})
                self.assertEqual(archive.read(str(xml)), custom_replacements[xml])
                self.assertEqual((root / xml).read_bytes(), (ROOT / xml).read_bytes())
            # A user-restored, changed formerly retired entry must not be silently pruned.
            restored = PurePosixPath('plugins/jsm_search/search_sportsmanagement.php')
            (root / restored).write_bytes(b"<?php // custom entry")
            BUILDER.build(root, root / 'restored.zip')
            with ZipFile(root / 'restored.zip') as archive:
                self.assertEqual(archive.read(str(restored)), b"<?php // custom entry")

    def test_cleanup_inventory_only_hashes_reviewed_php_forwarders(self):
        import hashlib
        with TemporaryDirectory() as directory:
            root = Path(directory)
            paths = [PurePosixPath("admin/views/agegroups/view.html.php"),
                     PurePosixPath("site/models/about.php"),
                     PurePosixPath("admin/views/agegroups/default.xml"),
                     PurePosixPath("site/libraries/vendor/example.php")]
            for path in paths:
                file = root / path
                file.parent.mkdir(parents=True, exist_ok=True)
                file.write_bytes(b"fixture")
            self.assertEqual(BUILDER.legacy_cleanup_inventory(root, set(paths)), {
                path.as_posix(): hashlib.sha256(b"fixture").hexdigest()
                for path in paths[:2]
            })

    def test_reviewed_admin_form_duplicates_are_byte_identical(self):
        for name in ("jsmgcalendar", "team", "playground"):
            self.assertFalse((ROOT / "admin/models/forms" / (name + ".xml")).exists())
            self.assertTrue((ROOT / "admin/forms" / (name + ".xml")).is_file())
        with TemporaryDirectory() as directory:
            root = Path(directory)
            old = root / "admin/models/forms/jsmgcalendar.xml"
            new = root / "admin/forms/jsmgcalendar.xml"
            old.parent.mkdir(parents=True)
            new.parent.mkdir(parents=True)
            old.write_text("<form/>")
            new.write_text("<form/>")
            self.assertEqual(BUILDER.reviewed_admin_form_duplicates(root),
                             {PurePosixPath("admin/models/forms/jsmgcalendar.xml")})
            new.write_text("<form><field name='changed'/></form>")
            self.assertEqual(BUILDER.reviewed_admin_form_duplicates(root), set())

    def test_source_retirement_audit_distinguishes_native_and_legacy_paths(self):
        spec = importlib.util.spec_from_file_location(
            "audit", ROOT / ".github/scripts/audit-joomla56-bridge-references.py")
        audit = importlib.util.module_from_spec(spec)
        spec.loader.exec_module(audit)
        with TemporaryDirectory() as directory:
            root = Path(directory)
            form = PurePosixPath("site/models/forms/editmatch.xml")
            bridge = PurePosixPath("admin/controllers/team.php")
            parser = PurePosixPath("admin/helpers/xml_parser.php")
            paths = {
                bridge: "<?php LegacyControllerAliases::loadFormBridge('TeamController', 'sportsmanagementControllerteam');",
                parser: "<?php class xml_parser_class {} class xml_parser_handler_class {}",
                PurePosixPath("site/src/Model/Native.php"): "<?php // site/forms/editmatch.xml TeamController team.php",
                PurePosixPath("site/src/Model/Legacy.php"): "<?php // models/forms/editmatch.xml sportsmanagementControllerteam xml_parser_class",
                PurePosixPath(".github/tests/parser.php"): "<?php // admin/helpers/xml_parser.php",
                PurePosixPath(".github/tests/dynamic.php"): "<?php foreach (['site/models/forms'] as $folder) {}",
            }
            for path, content in paths.items():
                target = root / path
                target.parent.mkdir(parents=True, exist_ok=True)
                target.write_text(content)
            report = audit.scan(root, {form: "source-retired", bridge: "regular", parser: "regular"}, paths)
            legacy = "site/src/Model/Legacy.php"
            self.assertEqual(report[str(form)]["source"], [legacy])
            self.assertEqual(report[str(bridge)]["source"], [legacy])
            self.assertEqual(report[str(parser)]["source"], [legacy])
            self.assertEqual(report[str(parser)]["ci"], [".github/tests/parser.php"])
            self.assertEqual(report[str(form)]["dynamic_ci"], [".github/tests/dynamic.php"])

    def test_reviewed_site_form_duplicates_only_when_native_and_identical(self):
        names = ("editperson", "editteam", "editprojectteam", "editmatch", "updsportsmanagement")
        paths = {PurePosixPath("site/models/forms") / (name + ".xml") for name in names}
        self.assertEqual(set(BUILDER.SOURCE_RETIRED_SITE_FORMS), {str(path) for path in paths})
        self.assertEqual(BUILDER.reviewed_site_form_duplicates(ROOT), set())
        for path in paths:
            self.assertFalse((ROOT / path).exists())
            self.assertTrue(BUILDER.native_site_form_is_valid(ROOT, path), str(path))
        self.assertEqual(BUILDER.legacy_cleanup_inventory(ROOT, paths), {})
        manifest = ET.parse(ROOT / "sportsmanagement.xml").getroot()
        self.assertIn("forms", [node.text for node in manifest.findall("./files/folder")])
        with TemporaryDirectory() as directory:
            root = Path(directory)
            old = root / "site/models/forms/editperson.xml"
            new = root / "site/forms/editperson.xml"
            old.parent.mkdir(parents=True)
            new.parent.mkdir(parents=True)
            form = (ROOT / "site/forms/editperson.xml").read_bytes()
            old.write_bytes(form)
            new.write_bytes(form)
            # Missing native custom fields are not safe to prune.
            self.assertEqual(BUILDER.reviewed_site_form_duplicates(root), set())
            for field in ET.fromstring(form).iter("field"):
                target = Path("admin/src/Field") / (field.get("type", "").capitalize() + "Field.php")
                if (ROOT / target).is_file():
                    file = root / target
                    file.parent.mkdir(parents=True, exist_ok=True)
                    file.write_bytes((ROOT / target).read_bytes())
            self.assertEqual(BUILDER.reviewed_site_form_duplicates(root),
                             {PurePosixPath("site/models/forms/editperson.xml")})
            old.write_bytes(form + b"\n<!-- local customisation -->")
            self.assertEqual(BUILDER.reviewed_site_form_duplicates(root), set())

    def test_reviewed_migrated_forms_preserve_xml_semantics(self):
        path = PurePosixPath("admin/models/forms/projectteam.xml")
        self.assertFalse((ROOT / path).exists())
        legacy = expected_projectteam_form()
        native = ET.parse(ROOT / "admin/forms" / path.name).getroot()
        self.assertEqual(BUILDER.form_signature(legacy, root=True),
                         BUILDER.form_signature(native, root=True))
        with TemporaryDirectory() as directory:
            root = Path(directory)
            old = root / "admin/models/forms/predictionround.xml"
            new = root / "admin/forms/predictionround.xml"
            old.parent.mkdir(parents=True)
            new.parent.mkdir(parents=True)
            old.write_text('<form><field name="rank" type="number" default="1"/></form>')
            new.write_text('<form>\n  <field type="number" default="1" name="rank"/>\n</form>')
            self.assertEqual(BUILDER.reviewed_admin_migrated_forms(root),
                             {PurePosixPath("admin/models/forms/predictionround.xml")})
            new.write_text('<form><field name="rank" type="number" default="2"/></form>')
            self.assertEqual(BUILDER.reviewed_admin_migrated_forms(root), set())

    def test_additional_native_form_candidates(self):
        # Normalized legacy field metadata captured before removing the copies.
        expected = {
            'predictiongroup': '054af8d33d67d7558121bc91def9a20909ff557e04f5d2be8f8fcaa98ccc6fd7',
            'projectposition': 'f6b2653eb9c6ec295669126db86dfd9aea3e215ab0ca4e29cd71ae01b7ad89ab',
            'projectreferee': '4d45e56a31ce35c70943509258811576494cf7033cd59d1a53e7a63686d06daf',
        }
        for name, signature in expected.items():
            new = ET.parse(ROOT / "admin/forms" / (name + ".xml")).getroot()
            fields = {field.get("name"): dict(field.attrib) for field in new.iter("field")}
            self.assertEqual(hashlib.sha256(json.dumps(fields, sort_keys=True).encode()).hexdigest(),
                             signature, name)
        self.assertFalse((ROOT / "admin/models/forms/predictionmember.xml").exists())

    def test_standard_form_exclusions_are_in_cleanup_inventory(self):
        forms = BUILDER.SOURCE_RETIRED_ADMIN_FORMS
        self.assertEqual(len(forms), 25)
        self.assertEqual(BUILDER.standard_admin_form_exclusions(ROOT), set())
        for path in forms:
            self.assertFalse((ROOT / path).exists(), path)
            self.assertTrue((ROOT / "admin/forms" / PurePosixPath(path).name).is_file())
        self.assertEqual(BUILDER.source_retired_cleanup_inventory(ROOT),
                         forms | BUILDER.SOURCE_RETIRED_FORM_BRIDGE_HASHES)
        for name in ("eventtype", "projectteam"):
            self.assertEqual(hashlib.sha256((FORM_FIXTURES / (name + ".xml")).read_bytes()).hexdigest(),
                             forms["admin/models/forms/" + name + ".xml"])
        with TemporaryDirectory() as directory:
            root = Path(directory)
            path = "admin/models/forms/projectteam.xml"
            native = root / "admin/forms/projectteam.xml"
            native.parent.mkdir(parents=True)
            self.assertEqual(BUILDER.source_retired_cleanup_inventory(root), {})
            native.write_text("<form/>")
            self.assertEqual(BUILDER.source_retired_cleanup_inventory(root), {path: forms[path]})
            old = root / path
            old.parent.mkdir(parents=True)
            old.write_text("<form><!-- local change --></form>")
            self.assertEqual(BUILDER.source_retired_cleanup_inventory(root), {})
            old.unlink()
            native.write_text("<form addfieldpath='legacy'/>")
            self.assertEqual(BUILDER.source_retired_cleanup_inventory(root), {})
        bridges = BUILDER.SOURCE_RETIRED_FORM_BRIDGE_HASHES
        self.assertEqual(len(bridges), 22)
        self.assertEqual(BUILDER.reviewed_admin_form_bridges(ROOT), set())
        for path, digest in bridges.items():
            self.assertFalse((ROOT / path).exists(), path)
            self.assertIsNotNone(BUILDER.native_form_bridge_target(ROOT, path), path)
            self.assertEqual(BUILDER.source_retired_cleanup_inventory(ROOT)[path], digest)

    def test_migrated_form_requires_native_field_and_namespace(self):
        with TemporaryDirectory() as directory:
            root = Path(directory)
            old = root / "admin/models/forms/division.xml"
            new = root / "admin/forms/division.xml"
            field = root / "admin/src/Field/ParentdivisionField.php"
            for path in (old, new, field):
                path.parent.mkdir(parents=True, exist_ok=True)
            body = '<field name="parent_id" type="parentdivision"/>'
            old.write_text('<form>' + body + '</form>')
            prefix = r"Diddipoeler\Component\SportsManagement\Administrator\Field"
            new.write_text('<form addfieldprefix="' + prefix + '">' + body + '</form>')
            self.assertEqual(BUILDER.reviewed_admin_migrated_forms(root), set())
            field.write_text('<?php // fixture')
            self.assertEqual(BUILDER.reviewed_admin_migrated_forms(root),
                             {PurePosixPath("admin/models/forms/division.xml")})
            new.write_text('<form addfieldprefix="WrongNamespace">' + body + '</form>')
            self.assertEqual(BUILDER.reviewed_admin_migrated_forms(root), set())

    def test_native_extrafield_form_has_no_stray_path_text(self):
        form = ET.parse(ROOT / "admin/forms/extrafield.xml").getroot()
        self.assertEqual((form.text or "").strip(), "")
        self.assertEqual(form.get("addfieldprefix"),
                         r"Diddipoeler\Component\SportsManagement\Administrator\Field")
        self.assertFalse(any("addfieldpath" in node.attrib or "addrulepath" in node.attrib
                             for node in form.iter()))
        self.assertTrue((ROOT / "admin/src/Field/ExtensionradiobuttonField.php").is_file())

    def test_native_eventtype_form_uses_namespaced_fields(self):
        native = ET.parse(ROOT / "admin/forms/eventtype.xml").getroot()
        legacy = ET.parse(FORM_FIXTURES / "eventtype.xml").getroot()
        self.assertEqual(native.get("addfieldprefix"),
                         r"Diddipoeler\Component\SportsManagement\Administrator\Field")
        for form in (native, legacy):
            for node in form.iter():
                node.attrib.pop("addfieldpath", None)
                node.attrib.pop("addrulepath", None)
        self.assertEqual(BUILDER.form_signature(legacy, root=True),
                         BUILDER.form_signature(native, root=True))
        self.assertTrue((ROOT / "admin/src/Field/SportstypesField.php").is_file())
        self.assertTrue((ROOT / "admin/src/Field/ExtensionradiobuttonField.php").is_file())

    def test_reviewed_form_revisions_require_exact_pairs(self):
        expected = {PurePosixPath("admin/models/forms") / (name + ".xml")
                    for name in BUILDER.REVIEWED_NATIVE_FORM_REVISIONS}
        self.assertFalse(any((ROOT / path).exists() for path in expected))
        with TemporaryDirectory() as directory:
            root = Path(directory)
            path = PurePosixPath("admin/models/forms/eventtype.xml")
            old, new = root / path, root / "admin/forms/eventtype.xml"
            old.parent.mkdir(parents=True)
            new.parent.mkdir(parents=True)
            old.write_bytes((FORM_FIXTURES / path.name).read_bytes())
            new.write_bytes((ROOT / "admin/forms/eventtype.xml").read_bytes())
            self.assertEqual(BUILDER.reviewed_admin_form_revisions(root), {path})
            new.write_bytes(new.read_bytes() + b"\n")
            self.assertEqual(BUILDER.reviewed_admin_form_revisions(root), set())

    def test_native_project_form_preserves_fields_and_rules(self):
        new = ET.parse(ROOT / "admin/forms/project.xml").getroot()
        self.assertEqual(new.get("addfieldprefix"),
                         r"Diddipoeler\Component\SportsManagement\Administrator\Field")
        self.assertEqual(new.attrib.pop("addruleprefix"),
                         r"Diddipoeler\Component\SportsManagement\Administrator\Rule")
        signature = hashlib.sha256(json.dumps(BUILDER.form_signature(new, root=True),
                                               sort_keys=True).encode()).hexdigest()
        self.assertEqual(signature, "2a23a5463c921a94535417424e88d1537c3934eeadfa1c658cdfb01a4c51e15d")
        for rule in ("SuperiorzeroRule", "TimeRule"):
            self.assertTrue((ROOT / "admin/src/Rule" / (rule + ".php")).is_file())
        for field in ("Leaguelist", "Seasonlist", "Templatelist", "KunenaCategoryList",
                      "Extensionlist", "Gcalendar", "Currentround", "Favteam",
                      "Jlgcolor", "Dependsql", "Sportstypelist", "Extensionradiobutton"):
            self.assertTrue((ROOT / "admin/src/Field" / (field + "Field.php")).is_file())

    def test_reviewed_form_bridges_require_exact_source_and_alias(self):
        self.assertEqual(BUILDER.reviewed_admin_form_bridges(ROOT), set())
        with TemporaryDirectory() as directory:
            root = Path(directory)
            path = PurePosixPath("admin/models/rules/time.php")
            registry = Path("admin/src/Legacy/LegacyFormAliases.php")
            native = Path("admin/src/Rule/TimeRule.php")
            for relative in (path, registry, native):
                (root / relative).parent.mkdir(parents=True, exist_ok=True)
                source = (ROOT / ".github/tests/fixtures/retired-form-bridges/time.php"
                          if relative == path else ROOT / relative)
                (root / relative).write_bytes(source.read_bytes())
            self.assertEqual(BUILDER.reviewed_admin_form_bridges(root), {path})
            digest = BUILDER.SOURCE_RETIRED_FORM_BRIDGE_HASHES[str(path)]
            self.assertEqual(BUILDER.legacy_cleanup_inventory(root, {path}), {str(path): digest})
            self.assertEqual(BUILDER.source_retired_cleanup_inventory(root), {})
            (root / path).write_bytes((root / path).read_bytes() + b"\n")
            self.assertEqual(BUILDER.reviewed_admin_form_bridges(root), set())
            self.assertEqual(BUILDER.source_retired_cleanup_inventory(root), {})
            (root / path).unlink()
            self.assertEqual(BUILDER.source_retired_cleanup_inventory(root), {str(path): digest})
            (root / registry).write_text("<?php // alias removed")
            self.assertEqual(BUILDER.source_retired_cleanup_inventory(root), {})

    def test_native_round_and_statistic_media_targets(self):
        for name, field, folder in (("round", "picture", "rounds"),
                                    ("statistic", "icon", "statistics")):
            form = ET.parse(ROOT / "admin/forms" / (name + ".xml")).getroot()
            self.assertEqual(form.find(".//field[@name='" + field + "']").get("targetfolder"),
                             folder)
        self.assertFalse((ROOT / "admin/models/forms/round.xml").exists())

    def test_native_projectteam_form_preserves_legacy_fields(self):
        legacy = expected_projectteam_form()
        native = ET.parse(ROOT / "admin/forms/projectteam.xml").getroot()
        self.assertEqual(native.get("addfieldprefix"),
                         r"Diddipoeler\Component\SportsManagement\Administrator\Field")
        self.assertNotIn("addfieldpath", native.attrib)
        self.assertNotIn("addrulepath", native.attrib)
        self.assertEqual([ET.tostring(child) for child in legacy],
                         [ET.tostring(child) for child in native])
        for name in ("Playgroundlist2Field", "FinaltablerankField", "ExtensionradiobuttonField"):
            self.assertTrue((ROOT / "admin/src/Field" / (name + ".php")).is_file())

    def test_bundled_country_catalogue_fits_database_schema(self):
        pattern = re.compile(
            r"\(NULL, '([^']*)', '([^']*)', '([A-Z]{3})', 0, 0, '[^']*', "
            r"'([^']*)', '([^']*)', '([^']*)', '([^']*)', '([^']*)', '([^']*)', '([^']*)'\)[,;]"
        )
        widths = (75, 2, 3, 3, 2, 3, 255, 3, 3, 3)
        seen = set()
        for line in (ROOT / "admin/sql/countries.sql").read_text(encoding="utf-8").splitlines():
            line = line.strip()
            if not line or line.startswith(("--", "INSERT INTO ")):
                continue
            match = pattern.fullmatch(line)
            self.assertIsNotNone(match, line)
            fields = match.groups()
            self.assertNotIn(fields[2], seen)
            seen.add(fields[2])
            for value, width in zip(fields, widths):
                self.assertLessEqual(len(value), width, f"{fields[2]}: {value}")
        self.assertEqual(len(seen), 259)
        self.assertTrue({"DEU", "AUT", "CHE", "DDR", "MNE"} <= seen)

    def test_source_retired_mvc_preserve_native_aliases_and_upgrade_hashes(self):
        retired = BUILDER.SOURCE_RETIRED_MVC_HASHES
        self.assertEqual(len(retired), 347)
        paths = {PurePosixPath(path) for path in retired}
        selected = (BUILDER.reviewed_administrator_mvc_bridges(ROOT) |
                    BUILDER.reviewed_table_bridges(ROOT) | BUILDER.reviewed_site_model_bridges(ROOT) |
                    BUILDER.reviewed_site_controller_bridges(ROOT))
        self.assertTrue(paths <= selected)
        self.assertEqual(BUILDER.legacy_cleanup_inventory(ROOT, paths), retired)
        for path in paths:
            self.assertFalse((ROOT / path).exists(), path)
            client, directory, _ = path.parts
            kind = {"models": "Model", "tables": "Table", "controllers": "Controller"}[directory]
            name = path.stem
            if client == "site" and kind == "Controller" and name == "predictionuser":
                name = "predictionusers"
            target = ("RankingalltimeCalculatorModel" if str(path) == "site/models/rankingalltime.php"
                      else name.capitalize() + kind)
            if client == "admin" and kind == "Table":
                target, _ = BUILDER.reviewed_table_target(name)
            if str(path) == "admin/models/joomleagueimports.php":
                kind, target = "Service", "JoomLeagueConversionEngine"
            self.assertTrue((ROOT / client / "src" / kind / (target + ".php")).is_file())

    def test_retired_projectteam_controllers_require_exact_native_alias(self):
        registry = PurePosixPath("admin/src/Legacy/LegacyAdministratorMvcAliases.php")
        original = (ROOT / registry).read_text()
        with TemporaryDirectory() as directory:
            root = Path(directory)
            loader = root / registry
            loader.parent.mkdir(parents=True)
            for name in ("projectteam", "projectteams"):
                relative = PurePosixPath("admin/controllers") / (name + ".php")
                target = name.capitalize() + "Controller"
                entry = f"$aliases['sportsmanagementcontroller{name}'] = 'Controller" + r"\\" + target + "';"
                self.assertIn(entry, original)
                loader.write_text(original)
                self.assertTrue(BUILDER.retired_mvc_alias_registered(root, relative, target))
                loader.write_text(original.replace(entry, ""))
                self.assertFalse(BUILDER.retired_mvc_alias_registered(root, relative, target))
                loader.write_text(original.replace("class_alias($native, $class);", ""))
                self.assertFalse(BUILDER.retired_mvc_alias_registered(root, relative, target))

    def test_retired_site_model_requires_native_mapping_and_alias_loader(self):
        path = PurePosixPath("site/models/rankingalltime.php")
        with TemporaryDirectory() as directory:
            root = Path(directory)
            native = root / "site/src/Model/RankingalltimeCalculatorModel.php"
            registry = root / "site/src/Legacy/LegacySiteModelAliases.php"
            for file in (native, registry):
                file.parent.mkdir(parents=True, exist_ok=True)
            original = (ROOT / registry.relative_to(root)).read_text()
            registry.write_text(original)
            self.assertEqual(BUILDER.legacy_cleanup_inventory(root, {path}), {})
            native.touch()
            self.assertEqual(BUILDER.legacy_cleanup_inventory(root, {path}),
                             {str(path): BUILDER.SOURCE_RETIRED_MVC_HASHES[str(path)]})
            for fragment in ("'rankingalltime' => 'RankingalltimeCalculatorModel',",
                             "class_alias($native, $legacy);", "self::load($name);"):
                registry.write_text(original.replace(fragment, ""))
                self.assertEqual(BUILDER.legacy_cleanup_inventory(root, {path}), {})
            registry.write_text(original)
            native.unlink()
            native.symlink_to(registry)
            self.assertEqual(BUILDER.legacy_cleanup_inventory(root, {path}), {})

    def test_retired_mvc_requires_registration_and_native_class(self):
        path = PurePosixPath("admin/tables/confidential.php")
        with TemporaryDirectory() as directory:
            root = Path(directory)
            native = root / "admin/src/Table/ConfidentialTable.php"
            registry = root / "admin/src/Legacy/LegacyTableAliases.php"
            source = root / path
            for file in (native, registry, source):
                file.parent.mkdir(parents=True, exist_ok=True)
            registry.write_bytes((ROOT / registry.relative_to(root)).read_bytes())
            self.assertEqual(BUILDER.legacy_cleanup_inventory(root, {path}), {})
            native.touch()
            self.assertEqual(BUILDER.legacy_cleanup_inventory(root, {path}),
                             {str(path): BUILDER.SOURCE_RETIRED_MVC_HASHES[str(path)]})
            original = registry.read_text()
            registry.write_text(original.replace("'Confidential',", ""))
            self.assertEqual(BUILDER.legacy_cleanup_inventory(root, {path}), {})
            registry.write_text(original)
            source.write_text("<?php echo 'custom';")
            self.assertFalse(BUILDER.reviewed_table_bridges(root))
            source.unlink()
            source.symlink_to(native)
            self.assertFalse(BUILDER.reviewed_table_bridges(root))
            self.assertEqual(BUILDER.legacy_cleanup_inventory(root, {path}), {})

    def test_retired_special_model_requires_complete_native_dependency_chain(self):
        path = PurePosixPath("admin/models/projectteams.php")
        with TemporaryDirectory() as directory:
            root = Path(directory)
            registry = root / "admin/src/Legacy/LegacyAdministratorMvcAliases.php"
            loader = root / "admin/src/Legacy/LegacyModelAliases.php"
            native = root / "admin/src/Model/ProjectteamsModel.php"
            base = root / "admin/src/Model/SportsManagementListModel.php"
            dependency = root / "admin/src/Service/ProjectRelationService.php"
            for file in (registry, loader, native, base, dependency):
                file.parent.mkdir(parents=True, exist_ok=True)
            registry.write_bytes((ROOT / registry.relative_to(root)).read_bytes())
            loader.write_bytes((ROOT / loader.relative_to(root)).read_bytes())
            native.touch()
            base.touch()
            self.assertEqual(BUILDER.legacy_cleanup_inventory(root, {path}), {})
            dependency.touch()
            self.assertEqual(BUILDER.legacy_cleanup_inventory(root, {path}),
                             {str(path): BUILDER.SOURCE_RETIRED_MVC_HASHES[str(path)]})
            original = registry.read_text()
            registry.write_text(original.replace("'sportsmanagementmodelprojectteams' => 'ProjectteamsModel',", ""))
            self.assertEqual(BUILDER.legacy_cleanup_inventory(root, {path}), {})
            registry.write_text(original)
            original_loader = loader.read_text()
            loader.write_text(original_loader.replace("'Service/ProjectRelationService.php',", ""))
            self.assertEqual(BUILDER.legacy_cleanup_inventory(root, {path}), {})
            loader.write_text(original_loader)
            dependency.unlink()
            dependency.symlink_to(native)
            self.assertEqual(BUILDER.legacy_cleanup_inventory(root, {path}), {})

    def test_reviewed_table_bridges_require_exact_forwarder_and_target(self):
        relative = PurePosixPath("admin/tables/player.php")
        with TemporaryDirectory() as directory:
            root = Path(directory)
            bridge = root / relative
            target = root / "admin/src/Table/PersonTable.php"
            registry = root / "admin/src/Legacy/LegacyTableAliases.php"
            for path in (bridge, target, registry):
                path.parent.mkdir(parents=True, exist_ok=True)
            code = (
                "<?php\n/** Bridge */\n"
                r"\defined('_JEXEC') or die;" + "\n\n"
                "require_once JPATH_ADMINISTRATOR . '/components/com_sportsmanagement/src/Legacy/LegacyTableAliases.php';\n\n"
                r"\Diddipoeler\Component\SportsManagement\Administrator\Legacy\LegacyTableAliases::loadBridge('PersonTable', 'sportsmanagementTableplayer');"
            )
            bridge.write_text(code, encoding="utf-8")
            self.assertFalse(BUILDER.reviewed_table_bridges(root))
            target.touch()
            registry.touch()
            self.assertEqual(BUILDER.reviewed_table_bridges(root), {relative})
            bridge.write_text(code + "\necho 'extra';", encoding="utf-8")
            self.assertFalse(BUILDER.reviewed_table_bridges(root))

    def test_retired_special_tables_require_actual_alias_mapping(self):
        registry = PurePosixPath("admin/src/Legacy/LegacyTableAliases.php")
        original = (ROOT / registry).read_text()
        with TemporaryDirectory() as directory:
            root = Path(directory)
            loader = root / registry
            loader.parent.mkdir(parents=True)
            for name, (target, alias) in BUILDER.SPECIAL_TABLE_BRIDGES.items():
                relative = PurePosixPath("admin/tables") / (name + ".php")
                loader.write_text(original)
                self.assertTrue(BUILDER.retired_mvc_alias_registered(root, relative, target), name)
                self.assertFalse(BUILDER.retired_mvc_alias_registered(root, relative, target + "Other"), name)
                marker = (f"$aliases['{alias.lower()}'] = '{target}';"
                          if name in ("player", "sportsmanagement", "jsmgcalendarimport")
                          else f"'{target[:-5]}'")
                self.assertIn(marker, original)
                loader.write_text(original.replace(marker, ""))
                self.assertFalse(BUILDER.retired_mvc_alias_registered(root, relative, target), name)
                loader.write_text(original.replace("class_alias($native, $class);", ""))
                self.assertFalse(BUILDER.retired_mvc_alias_registered(root, relative, target), name)

    def test_current_reviewed_table_bridges(self):
        self.assertEqual(len(BUILDER.reviewed_table_bridges(ROOT)), 63)
        self.assertEqual(len(BUILDER.reviewed_table_bridges(ROOT, extended=True)), 63)

    def test_retired_site_controller_requires_native_map_and_exact_upgrade_hash(self):
        path = PurePosixPath("site/controllers/predictionuser.php")
        with TemporaryDirectory() as directory:
            root = Path(directory)
            registry = root / "site/src/Legacy/LegacySiteControllerAliases.php"
            native = root / "site/src/Controller/PredictionusersController.php"
            source = root / path
            for file in (registry, native, source):
                file.parent.mkdir(parents=True, exist_ok=True)
            original = (ROOT / registry.relative_to(root)).read_bytes()
            registry.write_bytes(original)
            self.assertFalse(BUILDER.reviewed_site_controller_bridges(root))
            native.touch()
            self.assertEqual(BUILDER.legacy_cleanup_inventory(root, {path}),
                             {str(path): BUILDER.SOURCE_RETIRED_MVC_HASHES[str(path)]})
            registry.write_bytes(original.replace(b"'predictionuser' => 'PredictionusersController',", b""))
            self.assertEqual(BUILDER.legacy_cleanup_inventory(root, {path}), {})
            registry.write_bytes(original)
            source.write_text("<?php echo 'custom';")
            self.assertNotIn(path, BUILDER.reviewed_site_controller_bridges(root))
            source.unlink()
            source.symlink_to(native)
            self.assertEqual(BUILDER.legacy_cleanup_inventory(root, {path}), {})

    def test_current_reviewed_site_controller_bridges(self):
        excluded = BUILDER.reviewed_site_controller_bridges(ROOT)
        self.assertEqual(len(excluded), 16)
        # All verified site controller forwarders are now retired in source,
        # while AJAX entry points and the native class map remain available.
        self.assertTrue(all(not (ROOT / path).exists() for path in excluded))
        self.assertIn(PurePosixPath("site/controllers/predictionranking.php"), excluded)
        extended = BUILDER.reviewed_site_controller_bridges(ROOT, extended=True)
        self.assertEqual(extended, excluded)
        for name in ("editmatch", "results", "updsportsmanagement"):
            self.assertIn(PurePosixPath(f"site/controllers/{name}.php"), excluded)
        for name in ("ajax", "ajax.json"):
            self.assertNotIn(PurePosixPath(f"site/controllers/{name}.php"), extended)
        self.assertIn(PurePosixPath("site/controllers/predictionuser.php"), excluded)

    def test_current_reviewed_administrator_view_bridges(self):
        excluded = BUILDER.reviewed_administrator_view_bridges(ROOT)
        extended = BUILDER.reviewed_administrator_view_bridges(ROOT, extended=True)
        all_native_bridges = {PurePosixPath(path.relative_to(ROOT).as_posix())
                              for path in (ROOT / "admin/views").glob("*/view.html.php")
                              if path.parent.name != "match"}
        all_native_bridges.update(PurePosixPath(path) for path in BUILDER.SOURCE_RETIRED_VIEW_HASHES
                                  if path.startswith("admin/"))
        self.assertEqual(len(all_native_bridges), 110)
        self.assertEqual(excluded, all_native_bridges)
        self.assertEqual(extended, all_native_bridges)
        self.assertNotIn(PurePosixPath("admin/views/match/view.html.php"), extended)
        self.assertNotIn(PurePosixPath("site/views/matrix/view.html.php"), extended)

    def test_source_retired_views_preserve_alias_and_cleanup_hash(self):
        retired = BUILDER.SOURCE_RETIRED_VIEW_HASHES
        self.assertEqual(len(retired), 132)
        paths = {PurePosixPath(path) for path in retired}
        selected = BUILDER.reviewed_administrator_view_bridges(ROOT) | BUILDER.reviewed_site_view_bridges(ROOT)
        self.assertTrue(paths <= selected)
        self.assertEqual(BUILDER.legacy_cleanup_inventory(ROOT, paths), retired)
        for path in paths:
            self.assertFalse((ROOT / path).exists(), path)
            client, _, view, _ = path.parts
            self.assertTrue((ROOT / client / "src/View" / view.capitalize() / "HtmlView.php").is_file(), path)

    def test_retired_view_rejects_missing_native_or_registry_and_restored_custom_code(self):
        path = PurePosixPath("admin/views/projectteam/view.html.php")
        with TemporaryDirectory() as directory:
            root = Path(directory)
            target = root / "admin/src/View/Projectteam/HtmlView.php"
            loader = root / "admin/src/Legacy/LegacyAdministratorViewAliases.php"
            registry = root / "admin/src/Legacy/LegacyAdministratorMvcAliases.php"
            source = root / path
            for file in (target, loader, registry, source):
                file.parent.mkdir(parents=True, exist_ok=True)
            self.assertEqual(BUILDER.legacy_cleanup_inventory(root, {path}), {})
            target.touch()
            loader.touch()
            registry.write_text("foreach (['Projectteam'] as $name) {}")
            self.assertFalse(BUILDER.reviewed_administrator_view_bridges(root))
            registry.write_text("// Native HTML views replace\nforeach (['Projectteam'] as $name) {}")
            self.assertEqual(BUILDER.reviewed_administrator_view_bridges(root), {path})
            self.assertEqual(BUILDER.legacy_cleanup_inventory(root, {path}), {str(path): BUILDER.SOURCE_RETIRED_VIEW_HASHES[str(path)]})
            target.unlink()
            self.assertEqual(BUILDER.legacy_cleanup_inventory(root, {path}), {})
            target.touch()
            source.write_text("<?php echo 'custom';")
            self.assertFalse(BUILDER.reviewed_administrator_view_bridges(root))
            source.unlink()
            source.symlink_to(target)
            self.assertFalse(BUILDER.reviewed_administrator_view_bridges(root))
            self.assertEqual(BUILDER.legacy_cleanup_inventory(root, {path}), {})

    def test_admin_view_omission_requires_registry_target_and_pure_bridge(self):
        relative = PurePosixPath("admin/views/agegroups/view.html.php")
        with TemporaryDirectory() as directory:
            root = Path(directory)
            target = root / "admin/src/View/Agegroups/HtmlView.php"
            bridge = root / relative
            registry = root / "admin/src/Legacy/LegacyAdministratorMvcAliases.php"
            loader = root / "admin/src/Legacy/LegacyAdministratorViewAliases.php"
            for path in (target, bridge, registry, loader):
                path.parent.mkdir(parents=True, exist_ok=True)
            code = (ROOT / ".github/tests/fixtures/retired-views" / relative).read_text(encoding="utf-8")
            self.assertEqual(hashlib.sha256(code.encode()).hexdigest(), BUILDER.SOURCE_RETIRED_VIEW_HASHES[str(relative)])
            target.touch()
            loader.touch()
            bridge.write_text(code, encoding="utf-8")
            registry.write_text("foreach (['Agegroups'] as $name) {}")
            self.assertFalse(BUILDER.reviewed_administrator_view_bridges(root))
            registry.write_text("// Native HTML views replace\nforeach (['Agegroups'] as $name) {}")
            self.assertEqual(BUILDER.reviewed_administrator_view_bridges(root), {relative})
            bridge.write_text(code + "\necho 'custom';", encoding="utf-8")
            self.assertFalse(BUILDER.reviewed_administrator_view_bridges(root))
            bridge.write_text(code, encoding="utf-8")
            target.unlink()
            self.assertFalse(BUILDER.reviewed_administrator_view_bridges(root))

    def test_current_reviewed_site_model_bridges(self):
        excluded = BUILDER.reviewed_site_model_bridges(ROOT)
        self.assertEqual(len(excluded), 51)
        extended = BUILDER.reviewed_site_model_bridges(ROOT, extended=True)
        self.assertEqual(extended, excluded)
        for name in ("clubs", "teams", "referees", "playground", "treetonode"):
            self.assertIn(PurePosixPath(f"site/models/{name}.php"), excluded)
        for name in ("predictionresults", "predictionrules", "predictionusers", "predictionuser",
                     "scoresheet", "uefawertung", "updsportsmanagement"):
            self.assertIn(PurePosixPath(f"site/models/{name}.php"), excluded)
        self.assertIn(PurePosixPath("site/models/treetonode.php"), excluded)
        self.assertIn(PurePosixPath("site/models/leaguechampionoverview.php"), excluded)
        self.assertIn(PurePosixPath("site/models/predictionranking.php"), excluded)
        self.assertIn(PurePosixPath("site/models/rankingalltime.php"), excluded)
        self.assertIn(PurePosixPath("site/models/tournamentbracket.php"), excluded)
        self.assertNotIn(PurePosixPath("site/models/ranking.php"), extended)
        self.assertIn(PurePosixPath("site/models/allprojects.php"), excluded)
        self.assertIn(PurePosixPath("site/models/matrix.php"), excluded)
        self.assertNotIn(PurePosixPath("site/models/player.php"), extended)

    def test_current_reviewed_administrator_mvc_bridges(self):
        excluded = BUILDER.reviewed_administrator_mvc_bridges(ROOT)
        self.assertEqual(len(excluded), 217)
        extended = BUILDER.reviewed_administrator_mvc_bridges(ROOT, extended=True)
        trial = {PurePosixPath(path) for path in """
            admin/controllers/cpanel.php
            admin/controllers/currentseason.php
            admin/controllers/databasetool.php
            admin/controllers/databasetools.php
            admin/controllers/github.php
            admin/controllers/githubinstall.php
            admin/controllers/imagehandler.php
            admin/controllers/installhelper.php
            admin/controllers/jlextdbbimport.php
            admin/controllers/jlextdfbkeyimport.php
            admin/controllers/jlextdfbnetplayerimport.php
            admin/controllers/jlexthandballnet.php
            admin/controllers/jlextindividualsport.php
            admin/controllers/jlextindividualsportes.php
            admin/controllers/jlextlmoimports.php
            admin/controllers/jlextprofleagimport.php
            admin/controllers/jlextsisimport.php
            admin/controllers/jlxmlexports.php
            admin/controllers/jlxmlimport.php
            admin/controllers/joomleagueimport.php
            admin/controllers/joomleagueimports.php
            admin/controllers/jsmgcalendar.php
            admin/controllers/jsmgcalendarimport.php
            admin/controllers/predictionproject.php
            admin/controllers/predictionround.php
            admin/controllers/predictiontemplate.php
            admin/controllers/smextxmleditor.php
            admin/controllers/smextxmleditors.php
            admin/controllers/smquotetxt.php
            admin/controllers/teamtrainingsdata.php
            admin/controllers/teamtrainingsdatas.php
            admin/controllers/transifex.php
            admin/controllers/treetomatch.php
            admin/controllers/update.php
            admin/models/cpanel.php
            admin/models/currentseasons.php
            admin/models/databasetools.php
            admin/models/github.php
            admin/models/githubinstall.php
            admin/models/imagehandler.php
            admin/models/imagelist.php
            admin/models/installhelper.php
            admin/models/jlextdbbimport.php
            admin/models/jlextdfbkeyimport.php
            admin/models/jlextdfbnetplayerimport.php
            admin/models/jlexthandballnet.php
            admin/models/jlextindividualsportes.php
            admin/models/jlextlmoimports.php
            admin/models/jlextprofleagimport.php
            admin/models/jlextsisimport.php
            admin/models/jlxmlimports.php
            admin/models/jsmgcalendarimport.php
            admin/models/matchevent.php
            admin/models/matchplayer.php
            admin/models/matchreferee.php
            admin/models/matchstaff.php
            admin/models/matchstaffstatistic.php
            admin/models/matchstatistic.php
            admin/models/positioneventtype.php
            admin/models/positionstatistic.php
            admin/models/quickadd.php
            admin/models/seasonperson.php
            admin/models/seasonteam.php
            admin/models/seasonteamperson.php
            admin/models/smextxmleditor.php
            admin/models/smextxmleditors.php
            admin/models/smquotestxt.php
            admin/models/smquotetxt.php
            admin/models/specialextensions.php
            admin/models/teamstaff.php
            admin/models/teamstaffs.php
            admin/models/trainingdata.php
            admin/models/trainingsdata.php
            admin/models/treetomatch.php
            admin/models/treetomatchs.php
            admin/models/treetonodes.php
            admin/models/updates.php
        """.split()}
        self.assertEqual(len(trial), 77)
        self.assertEqual(extended, excluded)
        self.assertEqual(BUILDER.reviewed_specialist_administrator_mvc_bridges(ROOT), trial)
        self.assertTrue(set(map(str, trial)) <= set(BUILDER.legacy_cleanup_inventory(ROOT, excluded)))
        self.assertTrue({
            PurePosixPath(f"admin/models/{name}.php")
            for name in ("predictionround", "predictiontemplate", "predictionproject", "jsmgcalendar",
                         "jlxmlexports", "jlxmlimport", "joomleagueimport", "joomleagueimports")
        } <= excluded)
        self.assertTrue({
            PurePosixPath("admin/controllers/projectteam.php"),
            PurePosixPath("admin/controllers/projectteams.php"),
            PurePosixPath("admin/models/projectteam.php"),
        } <= excluded)
        self.assertIn(PurePosixPath("admin/models/projectteams.php"), excluded)
        self.assertIn(PurePosixPath('admin/models/teamplayers.php'), excluded)
        self.assertIn(PurePosixPath('admin/controllers/predictiontemplates.php'), excluded)
        self.assertIn(PurePosixPath('admin/models/treetonode.php'), excluded)
        self.assertIn(PurePosixPath('admin/controllers/smimageimports.php'), excluded)
        self.assertIn(PurePosixPath('admin/models/treetomatch.php'), excluded)
        self.assertIn(PurePosixPath('admin/models/treetomatch.php'), extended)
        self.assertNotIn(PurePosixPath('admin/models/databasetool.php'), extended)
        self.assertNotIn(PurePosixPath('admin/models/jlextindividualsport.php'), extended)
        self.assertIn(PurePosixPath('admin/models/predictiontemplate.php'), excluded)
        self.assertIn(PurePosixPath('admin/models/predictionround.php'), excluded)
        self.assertIn(PurePosixPath('admin/models/projectreferees.php'), excluded)
        self.assertIn(PurePosixPath('admin/controllers/jlextcountries.php'), excluded)
        self.assertIn(PurePosixPath('admin/models/statistics.php'), excluded)
        self.assertIn(PurePosixPath('admin/controllers/season.php'), excluded)
        self.assertIn(PurePosixPath("admin/models/agegroups.php"), excluded)
        self.assertIn(PurePosixPath("admin/controllers/clubs.php"), excluded)
        self.assertNotIn(PurePosixPath("admin/models/match.php"), excluded)

    def test_specialist_mvc_requires_exact_bridge_and_alias(self):
        relative = PurePosixPath("admin/controllers/githubinstall.php")
        files = (relative, PurePosixPath("admin/src/Controller/GithubinstallController.php"),
                 PurePosixPath("admin/src/Legacy/LegacyControllerAliases.php"),
                 PurePosixPath("admin/src/Legacy/LegacyAdministratorMvcAliases.php"))
        with TemporaryDirectory() as directory:
            root = Path(directory)
            for path in files:
                target = root / path
                target.parent.mkdir(parents=True, exist_ok=True)
                if path == relative:
                    historical = ROOT / ".github/tests/fixtures/retired-controllers" / path
                    self.assertFalse((ROOT / path).exists())
                    self.assertEqual(hashlib.sha256(historical.read_bytes()).hexdigest(),
                                     BUILDER.SOURCE_RETIRED_MVC_HASHES[str(path)])
                    target.write_bytes(historical.read_bytes())
                else:
                    target.write_bytes((ROOT / path).read_bytes())
            source = root / relative
            code = source.read_text(encoding="utf-8")
            self.assertIn(relative, BUILDER.reviewed_administrator_mvc_bridges(root))
            self.assertIn(relative, BUILDER.reviewed_administrator_mvc_bridges(root, extended=True))
            for modified in (code + "\necho 'custom';",
                             code.replace("src/Legacy/LegacyControllerAliases.php", "src/legacy/LegacyControllerAliases.php")):
                source.write_text(modified, encoding="utf-8")
                self.assertNotIn(relative, BUILDER.reviewed_administrator_mvc_bridges(root, extended=True))
            source.write_text(code, encoding="utf-8")
            registry = root / files[3]
            original = registry.read_text(encoding="utf-8")
            registry.write_text(original.replace("'Github', 'Githubinstall'", "'Github'"), encoding="utf-8")
            self.assertNotIn(relative, BUILDER.reviewed_administrator_mvc_bridges(root, extended=True))
            registry.write_text(original, encoding="utf-8")
            (root / files[1]).unlink()
            self.assertNotIn(relative, BUILDER.reviewed_administrator_mvc_bridges(root, extended=True))

    def test_pruning_preserves_explicit_manifest_files(self):
        manifest = ET.fromstring(
            '<extension><files folder="site"><filename>entry.php</filename>'
            '<folder>tmpl</folder></files><languages folder="site/language">'
            '<language tag="de-DE">de-DE/messages.ini</language>'
            '</languages></extension>')
        names = {"site/entry.php", "site/language/de-DE/messages.ini", "site/tmpl/default.php"}
        BUILDER.validate_archived_manifest_files(manifest, names)
        for missing in names - {'site/tmpl/default.php'}:
            with self.subTest(missing=missing):
                with self.assertRaisesRegex(ValueError, "Declared manifest file missing"):
                    BUILDER.validate_archived_manifest_files(manifest, names - {missing})

    def test_archive_preserves_sql_and_companion_packages(self):
        manifest = ET.fromstring(
            '<extension><files folder="site"><folder>tmpl</folder></files>'
            '<install><sql><file>sql/install.sql</file></sql></install>'
            '<update><schemas><schemapath>sql/updates</schemapath></schemas></update>'
            '<modules><module module="mod_test" client="administrator"/></modules>'
            '<plugins><plugin plugin="jsm_search" element="jsm_search"/></plugins>'
            '</extension>')
        names = {"site/tmpl/default.php", "admin/sql/install.sql",
                 "admin/sql/updates/1.sql", "admin/modules/mod_test/mod_test.xml",
                 "plugins/jsm_search/jsm_search.xml"}
        BUILDER.validate_archived_manifest_files(manifest, names)
        for missing in names:
            with self.subTest(missing=missing):
                with self.assertRaisesRegex(ValueError, "missing from ZIP"):
                    BUILDER.validate_archived_manifest_files(manifest, names - {missing})

    def test_omitted_companion_footprint(self):
        manifest = ET.fromstring(
            '<extension><modules><module module="mod_keep" client="site"/>'
            '</modules><plugins><plugin plugin="jsm_search"/></plugins></extension>')
        with TemporaryDirectory() as directory:
            root = Path(directory)
            for name, payload in {
                "modules/mod_keep/tmpl/default.php": b"keep",
                "modules/mod_keep_extra/default.php": b"omit",
                "plugins/jsm_search/jsm_search.xml": b"keep",
                "plugins/old/old.xml": b"old",
                "plugins_cb/example.xml": b"optional",
                "admin/modules/mod_admin/default.php": b"keep",
            }.items():
                file = root / name
                file.parent.mkdir(parents=True, exist_ok=True)
                file.write_bytes(payload)
            compact = BUILDER.package_sources(manifest, declared_only=True)
            self.assertEqual(BUILDER.omitted_companion_footprint(root, compact), {
                "modules": (1, 4), "plugins": (1, 3), "plugins_cb": (1, 8),
            })
            full = BUILDER.package_sources(manifest)
            self.assertEqual(BUILDER.omitted_companion_footprint(root, full), {
                "modules": (0, 0), "plugins": (0, 0), "plugins_cb": (1, 8),
            })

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

    def test_retired_jcomments_duplicate_requires_retained_copy(self):
        paths = BUILDER.SOURCE_RETIRED_JCOMMENTS_DUPLICATES
        with TemporaryDirectory() as directory:
            root = Path(directory)
            for retained in paths.values():
                target = root / retained
                target.parent.mkdir(parents=True, exist_ok=True)
                target.write_bytes(b"archive")
            BUILDER.validate_retired_jcomments_sources(root)
            duplicate, retained = next(iter(paths.items()))
            source, target = root / duplicate, root / retained
            source.parent.mkdir(parents=True, exist_ok=True)
            source.write_bytes(b"archive")
            with self.assertRaisesRegex(ValueError, "Retired JComments duplicate returned"):
                BUILDER.validate_retired_jcomments_sources(root)
            source.unlink()
            target.unlink()
            with self.assertRaisesRegex(ValueError, "Missing retained JComments archive"):
                BUILDER.validate_retired_jcomments_sources(root)

    def test_current_jcomments_duplicates(self):
        self.assertEqual(len(BUILDER.SOURCE_RETIRED_JCOMMENTS_DUPLICATES), 7)
        BUILDER.validate_retired_jcomments_sources(ROOT)

    def test_native_menu_metadata_uses_namespaced_custom_fields(self):
        prefix = r"Diddipoeler\Component\SportsManagement\Administrator\Field"
        native_fields = {
            file.stem[:-5].lower(): file
            for file in (ROOT / "admin/src/Field").glob("*Field.php")
        }
        core = {"radio", "list", "sql", "text", "textarea", "spacer",
                "calendar", "hidden", "number", "user", "media", "editor",
                "checkbox", "checkboxes", "url", "email", "color", "integer",
                "accesslevel", "menuitem", "modulelayout", "note", "groupedlist",
                "category", "tag", "language", "componentlayout", "ordering", "helpsite"}
        paths = sorted((ROOT / "site/tmpl").glob("*/*.xml"))
        self.assertGreaterEqual(len(paths), 57)
        for path in paths:
            with self.subTest(path=path):
                xml = ET.parse(path).getroot()
                self.assertEqual(xml.tag, "metadata")
                for node in xml.iter():
                    self.assertNotIn("addfieldpath", node.attrib)
                    self.assertNotIn("addrulepath", node.attrib)
                for group in xml.iter("fields"):
                    custom_types = {field.get("type", "").lower() for field in group.iter("field")
                                    if field.get("type")} - core
                    if custom_types:
                        self.assertEqual(group.get("addfieldprefix"), prefix)
                        self.assertTrue(custom_types <= native_fields.keys(), custom_types)
                        for field_type in custom_types:
                            self.assertTrue(native_fields[field_type].is_file())

    def test_reviewed_menu_metadata_now_has_single_native_definition(self):
        self.assertEqual(len(BUILDER.SOURCE_RETIRED_MENU_METADATA), 60)
        omitted = BUILDER.duplicate_legacy_menu_metadata(ROOT)
        for old, new in BUILDER.SOURCE_RETIRED_MENU_METADATA.items():
            relative = PurePosixPath(old)
            self.assertFalse((ROOT / relative).exists(), old)
            self.assertNotIn(relative, omitted)
            self.assertEqual(ET.parse(ROOT / new).getroot().tag, "metadata", new)
        self.assertEqual(BUILDER.legacy_cleanup_inventory(
            ROOT, {PurePosixPath(path) for path in BUILDER.SOURCE_RETIRED_MENU_METADATA}), {})
        for name in ("allclubs", "allleagues", "allpersons", "allplaygrounds",
                     "allprojectrounds", "allprojects", "allteams"):
            xml = ET.parse(ROOT / "site/tmpl" / name / "default.xml")
            options = {option.get("value") for option in xml.iter("option")}
            self.assertIn("table table-sm", options)
            self.assertNotIn("table table-condensed", options)
        ranking = ET.parse(ROOT / "site/tmpl/rankingalltime/default.xml")
        self.assertIsNotNone(ranking.find(".//field[@name='show_ranking_maps'][@default='0']"))

    def test_component_default_settings_and_module_fields_use_native_paths(self):
        prefix = r"Diddipoeler\Component\SportsManagement\Administrator\Field"
        contact_prefix = r"Joomla\Component\Contact\Administrator\Field"
        defaults = sorted((ROOT / "site/settings/default").glob("*.xml"))
        self.assertGreaterEqual(len(defaults), 58)
        native = {file.stem[:-5].lower() for file in (ROOT / "admin/src/Field").glob("*Field.php")}
        for path in [*defaults, ROOT / "admin/config.xml"]:
            with self.subTest(path=path):
                xml = ET.parse(path).getroot()
                for node in xml.iter():
                    self.assertNotIn("addfieldpath", node.attrib)
                    self.assertNotIn("addrulepath", node.attrib)
                active = {field.get("type", "").lower() for field in xml.iter("field")}
                if active & native:
                    self.assertEqual(xml.get("addfieldprefix"), prefix)
                self.assertFalse(any("table-condensed" in (option.get("value") or "")
                                     for option in xml.iter("option")))
        staff = ET.parse(ROOT / "site/settings/default/staff.xml")
        contact = staff.find(".//field[@name='contact_cat_id']")
        self.assertIsNotNone(contact)
        self.assertEqual(contact.get("type"), "modal_contact")
        self.assertEqual(contact.get("addfieldprefix"), contact_prefix)
        for field in ("select", "clear"):
            self.assertEqual(contact.get(field), "true")
        modules = sorted((ROOT / "modules").glob("mod_*/*.xml"))
        modules += sorted((ROOT / "admin/modules").glob("mod_*/*.xml"))
        manifests = [path for path in modules if path.stem == path.parent.name]
        self.assertGreaterEqual(len(manifests), 30)
        for path in manifests:
            with self.subTest(path=path):
                xml = ET.parse(path).getroot()
                for node in xml.iter():
                    self.assertNotIn("addfieldpath", node.attrib)
                    self.assertNotIn("addrulepath", node.attrib)
                self.assertFalse(any("table-condensed" in (option.get("value") or "")
                                     for option in xml.iter("option")))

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

    def test_configuration_only_template_metadata(self):
        names = ("flash", "map", "overall", "predictionflash", "predictionoverall", "tree")
        for name in names:
            old = PurePosixPath("site/views") / name / "tmpl/default.xml"
            native = PurePosixPath("site/src/Metadata/Template") / (name + ".xml")
            self.assertFalse((ROOT / old).exists())
            self.assertFalse((ROOT / "site/tmpl" / name / "default.xml").exists())
            self.assertEqual(BUILDER.SOURCE_RETIRED_MENU_METADATA[str(old)], str(native))
            self.assertEqual(ET.parse(ROOT / native).getroot().tag, "metadata")
            with TemporaryDirectory() as directory:
                root = Path(directory)
                for path in (old, native):
                    file = root / path
                    file.parent.mkdir(parents=True, exist_ok=True)
                    file.write_bytes((ROOT / native).read_bytes())
                self.assertEqual(BUILDER.native_legacy_menu_metadata_path(root, old), native)

    def test_source_retired_admin_layouts_keep_upgrade_hashes(self):
        retired = BUILDER.SOURCE_RETIRED_ADMIN_LAYOUTS
        self.assertEqual(len(retired), 187)
        selected = (BUILDER.legacy_agegroup_layout_bridges(ROOT)
                    | BUILDER.legacy_season_layout_bridges(ROOT)
                    | BUILDER.reviewed_admin_list_layout_bridges(ROOT))
        self.assertTrue({PurePosixPath(path) for path in retired} <= selected)
        cleanup = BUILDER.legacy_cleanup_inventory(ROOT, selected)
        for path, digest in retired.items():
            self.assertFalse((ROOT / path).exists(), path)
            self.assertEqual(cleanup[path], digest)
            _, _, view, _, filename = PurePosixPath(path).parts
            self.assertTrue((ROOT / "admin/tmpl" / view / filename).is_file())

    def test_source_retired_site_layouts_keep_upgrade_hashes(self):
        retired = BUILDER.SOURCE_RETIRED_SITE_LAYOUTS
        self.assertEqual(len(retired), 142)
        selected = BUILDER.reviewed_site_layout_bridges(ROOT)
        paths = {PurePosixPath(path) for path in retired}
        self.assertTrue(paths <= selected)
        self.assertEqual(BUILDER.legacy_cleanup_inventory(ROOT, paths), retired)
        for path in paths:
            self.assertFalse((ROOT / path).exists(), path)
            _, _, view, _, filename = path.parts
            self.assertTrue((ROOT / "site/tmpl" / view / filename).is_file())

    def test_source_retired_site_layout_requires_native_view_and_target(self):
        path = PurePosixPath("site/views/about/tmpl/default.php")
        with TemporaryDirectory() as directory:
            root = Path(directory)
            target = root / "site/tmpl/about/default.php"
            view = root / "site/src/View/About/HtmlView.php"
            source = root / path
            for file in (target, view, source):
                file.parent.mkdir(parents=True, exist_ok=True)
            self.assertEqual(BUILDER.legacy_cleanup_inventory(root, {path}), {})
            target.touch()
            self.assertFalse(BUILDER.reviewed_site_layout_bridges(root))
            view.touch()
            self.assertEqual(BUILDER.reviewed_site_layout_bridges(root), {path})
            self.assertEqual(BUILDER.legacy_cleanup_inventory(root, {path}),
                             {str(path): BUILDER.SOURCE_RETIRED_SITE_LAYOUTS[str(path)]})
            target.unlink()
            self.assertEqual(BUILDER.legacy_cleanup_inventory(root, {path}), {})
            target.touch()
            source.write_text("<?php echo 'custom layout';")
            self.assertFalse(BUILDER.reviewed_site_layout_bridges(root))
            source.unlink()
            source.symlink_to(target)
            self.assertFalse(BUILDER.reviewed_site_layout_bridges(root))
            self.assertEqual(BUILDER.legacy_cleanup_inventory(root, {path}), {})

    def test_source_retired_admin_layout_requires_native_view_and_target(self):
        path = PurePosixPath("admin/views/agegroups/tmpl/default_data.php")
        with TemporaryDirectory() as directory:
            root = Path(directory)
            target = root / "admin/tmpl/agegroups/default_data.php"
            view = root / "admin/src/View/Agegroups/HtmlView.php"
            source = root / path
            for file in (target, view, source):
                file.parent.mkdir(parents=True, exist_ok=True)
            self.assertEqual(BUILDER.legacy_cleanup_inventory(root, {path}), {})
            target.touch()
            self.assertFalse(BUILDER.legacy_agegroup_layout_bridges(root))
            view.touch()
            self.assertEqual(BUILDER.legacy_agegroup_layout_bridges(root), {path})
            self.assertEqual(BUILDER.legacy_cleanup_inventory(root, {path}),
                             {str(path): BUILDER.SOURCE_RETIRED_ADMIN_LAYOUTS[str(path)]})
            target.unlink()
            self.assertEqual(BUILDER.legacy_cleanup_inventory(root, {path}), {})
            target.touch()
            source.write_text("<?php echo 'local custom layout';", encoding="utf-8")
            self.assertFalse(BUILDER.legacy_agegroup_layout_bridges(root))
            source.unlink()
            source.symlink_to(target)
            self.assertFalse(BUILDER.legacy_agegroup_layout_bridges(root))
            self.assertEqual(BUILDER.legacy_cleanup_inventory(root, {path}), {})

    def test_agegroup_layout_bridge_requires_native_files_and_exact_code(self):
        with TemporaryDirectory() as directory:
            root = Path(directory)
            relative = PurePosixPath("admin/views/agegroups/tmpl/default.php")
            source = root / relative
            target = root / "admin/tmpl/agegroups/default.php"
            view = root / "admin/src/View/Agegroups/HtmlView.php"
            for file in (source, target, view):
                file.parent.mkdir(parents=True, exist_ok=True)
            source.write_text("<?php\n\\defined('_JEXEC') or die;\n"
                              "require JPATH_ADMINISTRATOR . '/components/com_sportsmanagement/tmpl/agegroups/default.php';\n", encoding="utf-8")
            self.assertFalse(BUILDER.legacy_agegroup_layout_bridges(root))
            target.touch()
            view.touch()
            self.assertEqual(BUILDER.legacy_agegroup_layout_bridges(root), {relative})
            original = source.read_text(encoding="utf-8")
            for prefix in ("<?php echo 'extra';\n", "<?php\n/** note */ echo 'extra';\n"):
                source.write_text(prefix + original.split("\n", 1)[1], encoding="utf-8")
                self.assertFalse(BUILDER.legacy_agegroup_layout_bridges(root))
            source.write_text(original.split("\n", 1)[1], encoding="utf-8")
            self.assertFalse(BUILDER.legacy_agegroup_layout_bridges(root))
            source.write_text(original, encoding="utf-8")
            with source.open("a", encoding="utf-8") as stream:
                stream.write("echo 'extra logic';\n")
            self.assertFalse(BUILDER.legacy_agegroup_layout_bridges(root))

    def test_structure_audit_rejects_missing_native_layout_and_provider(self):
        import contextlib
        import io
        spec = importlib.util.spec_from_file_location(
            "structure_audit", ROOT / ".github/scripts/audit-joomla56-structure.py")
        audit = importlib.util.module_from_spec(spec)
        spec.loader.exec_module(audit)
        with TemporaryDirectory() as directory:
            root = Path(directory)

            def write(relative, content):
                target = root / relative
                target.parent.mkdir(parents=True, exist_ok=True)
                target.write_text(content, encoding="utf-8")

            write("sportsmanagement.xml", """
                <extension type="component"><namespace path="src">Test</namespace>
                <files><folder>src</folder><folder>tmpl</folder></files>
                <administration><files><folder>src</folder><folder>tmpl</folder>
                <folder>services</folder></files></administration></extension>
            """)
            write("admin/services/provider.php", "<?php")
            migrated = {
                "admin": {"model.php": ("JSMModelAdmin", "JSMModelList", "JSMModelLegacy"),
                          "view.php": ("sportsmanagementView",)},
                "site": {"model.php": ("JSMJoomlaServices", "JSMModelSite", "JSMModelListSite", "JSMModelLegacySite"),
                         "view.php": ("sportsmanagementView",)},
            }
            for client, libraries in migrated.items():
                for library, names in libraries.items():
                    bridge = []
                    for name in names:
                        bridge.append(f"require_once '/src/Legacy/{name}.php'; class_alias(Native::{name}, '{name}');")
                        declaration = "trait" if name == "JSMJoomlaServices" else "class"
                        write(f"{client}/src/Legacy/{name}.php", f"<?php\n{declaration} {name} {{}}\n")
                    write(f"{client}/libraries/sportsmanagement/{library}", "<?php\n" + "\n".join(bridge))
            bridge = ("<?php\n\\defined('_JEXEC') or die;\n"
                      "require JPATH_SITE . '/components/com_sportsmanagement/tmpl/test/default.php';\n")
            write("site/views/test/tmpl/default.php", bridge)
            write("site/src/View/Test/tmpl/default.php", bridge)
            write("site/tmpl/test/default.php", "<?php")
            write("site/views/test/view.html.php", "<?php // historical bridge")
            native_view = "site/src/View/Test/HtmlView.php"
            declaration = ("<?php\nnamespace Diddipoeler\\Component\\SportsManagement\\Site\\View\\Test;\n"
                           "class HtmlView {}\n")
            write(native_view, declaration)
            write("site/models/test.php", "<?php // historical bridge")
            native_model = "site/src/Model/TestModel.php"
            model_declaration = ("<?php\nnamespace Diddipoeler\\Component\\SportsManagement\\Site\\Model;\n"
                                 "class TestModel {}\n")
            write(native_model, model_declaration)
            # Historical pagination is intentionally not a Joomla MVC model.
            write("site/models/pagination.php", "<?php // historical pagination bridge")
            pagination_target = "site/src/Pagination/JSMSportsmanagementPagination.php"
            write(pagination_target,
                  "<?php\nnamespace Diddipoeler\\Component\\SportsManagement\\Site\\Pagination;\n"
                  "class JSMSportsmanagementPagination {}\n")
            for base, kind in (("modules", "module"), ("admin/modules", "module"), ("plugins", "plugin")):
                write(base + "/test/test.xml", f"""<extension type="{kind}">
                    <namespace path="src">Test</namespace><files>
                    <folder>src</folder><folder>services</folder></files></extension>""")
                write(base + "/test/services/provider.php", "<?php")
                write(base + "/test/src/Example.php", "<?php")
            projectmap = "modules/mod_sportsmanagement_projectmap"
            for filename in ("dist/index.html", "htmlworldmap/projectmap-init.js",
                             "htmlworldmap/worldmap.js", "tmpl/default.php",
                             "tmpl/vectormap.php"):
                write(projectmap + "/" + filename, "fixture")
            names = {p.relative_to(root).as_posix() for p in root.rglob("*") if p.is_file()}
            with contextlib.redirect_stdout(io.StringIO()):
                audit.audit(root, names)
                cb_example = "plugins_cb/plug_helloworld/helloworld.php"
                cb_addon = "plugins_cb/plug_jsmuserreferee/jsmuserreferee.php"
                with self.assertRaisesRegex(SystemExit, "Community Builder source in Joomla installer"):
                    audit.audit(root, names | {cb_addon})
                write(cb_addon, "optional separate integration")
                audit.audit(root, names)
                write(cb_example, "obsolete example")
                with self.assertRaisesRegex(SystemExit, "Retired Community Builder example returned"):
                    audit.audit(root, names)
                shutil.rmtree(root / "plugins_cb/plug_helloworld")
                retired_map = projectmap + "/dist/jquery.vmap.js"
                with self.assertRaisesRegex(SystemExit, "Retired Project Map vector assets in installer"):
                    audit.audit(root, names | {retired_map})
                write(retired_map, "legacy vector map")
                with self.assertRaisesRegex(SystemExit, "Retired Project Map vector asset returned"):
                    audit.audit(root, names)
                (root / retired_map).unlink()
                retired_color = "admin/assets/js/jscolor/jscolor.js"
                with self.assertRaisesRegex(SystemExit, "Retired jscolor distribution in installer"):
                    audit.audit(root, names | {retired_color})
                write(retired_color, "legacy color picker")
                with self.assertRaisesRegex(SystemExit, "Retired jscolor distribution returned"):
                    audit.audit(root, names)
                shutil.rmtree(root / "admin/assets/js/jscolor")
                for directory in ("site/tmpl/globalviews", "site/views/globalviews/tmpl"):
                    for filename in ("simplemaps.js", "simplemaps1.js", "simplemaps2.js"):
                        old_map = directory + "/" + filename
                        with self.assertRaisesRegex(SystemExit, "Retired global map asset in installer"):
                            audit.audit(root, names | {old_map})
                        write(old_map, "unused historical map")
                        with self.assertRaisesRegex(SystemExit, "Retired global map asset returned"):
                            audit.audit(root, names)
                        (root / old_map).unlink()
                tui = "modules/mod_sportsmanagement_calendar/tuicalendar"
                tui_asset = tui + "/fonts/icon.woff"
                with self.assertRaisesRegex(SystemExit, "Retired TOAST UI Calendar assets in installer"):
                    audit.audit(root, names | {tui_asset})
                write(tui_asset, "legacy font")
                with self.assertRaisesRegex(SystemExit, "Retired TOAST UI Calendar assets returned"):
                    audit.audit(root, names)
                shutil.rmtree(root / tui)
                for filename in ("countrymap.js", "de.js", "mapdata.js", "mapdatasoccer.js"):
                    static_asset = projectmap + "/htmlworldmap/" + filename
                    with self.assertRaisesRegex(SystemExit, "Retired Project Map static asset in installer"):
                        audit.audit(root, names | {static_asset})
                    write(static_asset, "legacy map data")
                    with self.assertRaisesRegex(SystemExit, "Retired Project Map static asset returned"):
                        audit.audit(root, names)
                    (root / static_asset).unlink()
                for retired_asset in (
                        "site/libraries/fullcalendar/fullcalendar.js",
                        "plugins/jsm_ishupdate/css/customk2.css"):
                    with self.assertRaisesRegex(SystemExit, "Retired calendar or plugin asset in installer"):
                        audit.audit(root, names | {retired_asset})
                    write(retired_asset, "legacy asset")
                    with self.assertRaisesRegex(SystemExit, "Retired calendar or plugin asset returned"):
                        audit.audit(root, names)
                    (root / retired_asset).unlink()
                with self.assertRaisesRegex(SystemExit, "Missing installer entry: .*/htmlworldmap/worldmap.js"):
                    audit.audit(root, names - {projectmap + "/htmlworldmap/worldmap.js"})
                write("site/src/View/Test/tmpl/default.php", "<?php echo 'duplicate';")
                with self.assertRaisesRegex(SystemExit, "Nested view layout duplicates native implementation"):
                    audit.audit(root, names)
                write("site/src/View/Test/tmpl/default.php", bridge)
                write("site/views/test/tmpl/default.php", "<?php echo 'duplicate';")
                with self.assertRaisesRegex(SystemExit, "Historical layout is not a native bridge"):
                    audit.audit(root, names)
                write("site/views/test/tmpl/default.php", bridge)
                with self.assertRaisesRegex(SystemExit, "Missing installer entry: site/src/View/Test/HtmlView.php"):
                    audit.audit(root, names - {native_view})
                (root / native_view).unlink()
                with self.assertRaisesRegex(SystemExit, "Missing regular file: site/src/View/Test/HtmlView.php"):
                    audit.audit(root)
                write(native_view, "<?php // incorrectly migrated placeholder")
                with self.assertRaisesRegex(SystemExit, "Incorrect native class namespace"):
                    audit.audit(root, names)
                write(native_view, declaration.replace("class HtmlView", "class IncorrectView"))
                with self.assertRaisesRegex(SystemExit, "Missing native class declaration"):
                    audit.audit(root, names)
                write(native_view, declaration)
                with self.assertRaisesRegex(SystemExit, "Missing installer entry: site/src/Model/TestModel.php"):
                    audit.audit(root, names - {native_model})
                with self.assertRaisesRegex(SystemExit, "Missing installer entry: site/src/Pagination/JSMSportsmanagementPagination.php"):
                    audit.audit(root, names - {pagination_target})
                (root / native_model).unlink()
                with self.assertRaisesRegex(SystemExit, "Missing regular file: site/src/Model/TestModel.php"):
                    audit.audit(root)
                write(native_model, model_declaration)
                write("site/models/test.php", "<?php\nclass sportsmanagementModelTest {}")
                with self.assertRaisesRegex(SystemExit, "Historical MVC implementation returned: site/models/test.php"):
                    audit.audit(root, names)
                write("site/models/test.php", "<?php // historical bridge")
                legacy_view = "site/src/View/Test/LegacyView.php"
                write(legacy_view, "<?php")
                with self.assertRaisesRegex(SystemExit, "Legacy view implementation returned"):
                    audit.audit(root)
                (root / legacy_view).unlink()
                with self.assertRaisesRegex(SystemExit, "Missing installer entry: site/tmpl/test/default.php"):
                    audit.audit(root, names - {"site/tmpl/test/default.php"})
                with self.assertRaisesRegex(SystemExit, "Missing installer entry: admin/src/Legacy/JSMModelAdmin.php"):
                    audit.audit(root, names - {"admin/src/Legacy/JSMModelAdmin.php"})
                with self.assertRaisesRegex(SystemExit, "Missing installer entry: site/libraries/sportsmanagement/view.php"):
                    audit.audit(root, names - {"site/libraries/sportsmanagement/view.php"})
                with self.assertRaisesRegex(SystemExit, "Missing installer entry: plugins/test/services/provider.php"):
                    audit.audit(root, names - {"plugins/test/services/provider.php"})
                (root / "site/tmpl/test/default.php").unlink()
                with self.assertRaisesRegex(SystemExit, "Missing regular file: site/tmpl/test/default.php"):
                    audit.audit(root)

    def test_non_utf8_historical_layout_is_not_omitted(self):
        with TemporaryDirectory() as directory:
            root = Path(directory)
            source = root / "admin/views/agegroup/tmpl/edit.php"
            source.parent.mkdir(parents=True)
            source.write_bytes(b"<?php // historical Latin-1 \xfc")
            target = root / "admin/tmpl/agegroup/edit.php"
            target.parent.mkdir(parents=True)
            target.write_text("<?php", encoding="utf-8")
            native = root / "admin/src/View/Agegroup/HtmlView.php"
            native.parent.mkdir(parents=True)
            native.write_text("<?php", encoding="utf-8")
            self.assertFalse(BUILDER.legacy_layout_bridges(root, "agegroup", "Agegroup", ("edit.php",)))

    def test_reviewed_admin_list_layout_bridges(self):
        expected = {
            PurePosixPath("admin/views") / view / "tmpl/default.php"
            for view in ("leagues", "teams", "players", "playgrounds", "clubs",
                         "sportstypes", "projects", "positions",
                         "matches", "rounds", "eventtypes", "divisions", "extrafields",
                         "jlextcountries", "projectteams", "predictiongames",
                         "clubnames", "currentseasons", "databasetools", "jlextassociations",
                         "jlextfederations", "projectreferees", "rosterpositions", "statistics")
        }
        expected.update(PurePosixPath('admin/views') / view / 'tmpl/default_data.php'
                        for view in ('players', 'projects', 'databasetools', 'jlextassociations',
                                     'jlextfederations', 'projectreferees', 'statistics'))
        expected.add(PurePosixPath('admin/views/currentseasons/tmpl/default_3.php'))
        expected.update(PurePosixPath('admin/views/projectteams/tmpl') / name
                        for name in ('editlist.php', 'changeteams.php', 'copy.php'))
        promoted = {PurePosixPath("admin/views") / view / "tmpl" / filename
                 for view in ("predictiongroups", "predictionmembers", "predictionrounds", "predictiontemplates",
                              "jsmgcalendars", "templates", "smimageimports", "treetonodes", "treetos")
                 for filename in ("default.php", "default_data.php")}
        promoted.update(PurePosixPath("admin/views") / view / "tmpl/default.php"
                     for view in ("smquotes", "sportsmanagements", "teamplayers", "smextxmleditors", "predictions"))
        self.assertEqual(len(promoted), 23)
        expected.update(promoted)
        trial = {PurePosixPath(path) for path in """
            admin/views/club/tmpl/edit.php
            admin/views/divisions/tmpl/massadd.php
            admin/views/jlextcountries/tmpl/default_data.php
            admin/views/league/tmpl/edit.php
            admin/views/player/tmpl/edit.php
            admin/views/playground/tmpl/edit.php
            admin/views/position/tmpl/edit.php
            admin/views/predictiongame/tmpl/edit.php
            admin/views/predictiongames/tmpl/default_data.php
            admin/views/predictionmembers/tmpl/editlist.php
            admin/views/predictiontemplate/tmpl/edit.php
            admin/views/predictiontemplates/tmpl/default_import.php
            admin/views/projectpositions/tmpl/default.php
            admin/views/projectpositions/tmpl/editlist.php
            admin/views/projectteam/tmpl/edit.php
            admin/views/projectteams/tmpl/default_persons.php
            admin/views/projectteams/tmpl/default_teams.php
            admin/views/rosterposition/tmpl/edit.php
            admin/views/rounds/tmpl/default_data.php
            admin/views/rounds/tmpl/massadd.php
            admin/views/rounds/tmpl/populate.php
            admin/views/sportsmanagement/tmpl/edit.php
            admin/views/sportsmanagements/tmpl/default_body.php
            admin/views/sportsmanagements/tmpl/default_head.php
            admin/views/team/tmpl/edit.php
            admin/views/template/tmpl/edit.php
            admin/views/treeto/tmpl/edit.php
            admin/views/treetomatchs/tmpl/default.php
            admin/views/treetomatchs/tmpl/default_data.php
            admin/views/treetonode/tmpl/edit.php
            admin/views/updates/tmpl/default.php
            admin/views/updates/tmpl/default_data.php
        """.split()}
        self.assertEqual(len(trial), 32)
        expected.update(trial)
        additional = {PurePosixPath(path) for path in """
            admin/views/close/tmpl/default.php
            admin/views/databasetool/tmpl/default.php
            admin/views/extensions/tmpl/default.php
            admin/views/extensions/tmpl/default_3.php
            admin/views/extensions/tmpl/default_4.php
            admin/views/github/tmpl/add_issue.php
            admin/views/github/tmpl/default.php
            admin/views/github/tmpl/github_result.php
            admin/views/githubinstall/tmpl/default.php
            admin/views/imagehandler/tmpl/default.php
            admin/views/imagehandler/tmpl/default_image.php
            admin/views/imagehandler/tmpl/upload.php
            admin/views/imagehandler/tmpl/uploaddraganddrop.php
            admin/views/imagelist/tmpl/default.php
            admin/views/imagelist/tmpl/default_image.php
            admin/views/installhelper/tmpl/install_step_1.php
            admin/views/installhelper/tmpl/install_step_2.php
            admin/views/jlextdbbimport/tmpl/default.php
            admin/views/jlextdfbkeyimport/tmpl/default.php
            admin/views/jlextdfbkeyimport/tmpl/default_getdivision.php
            admin/views/jlextdfbnetplayerimport/tmpl/default.php
            admin/views/jlextdfbnetplayerimport/tmpl/default_update.php
            admin/views/jlexthandballnet/tmpl/default.php
            admin/views/jlextindividualsportes/tmpl/default.php
            admin/views/jlextindividualsportes/tmpl/default_generate.php
            admin/views/jlextindividualsportes/tmpl/default_massadd.php
            admin/views/jlextindividualsportes/tmpl/default_matches.php
            admin/views/jlextindividualsportes/tmpl/default_matches_small_bore_rifle.php
            admin/views/jlextindividualsportes/tmpl/default_matrix.php
            admin/views/jlextlmoimports/tmpl/default.php
            admin/views/jlextprofleagimport/tmpl/default.php
            admin/views/jlextsisimport/tmpl/default.php
            admin/views/jlextsisimport/tmpl/default_update.php
            admin/views/jlxmlexports/tmpl/default.php
            admin/views/jlxmlimport/tmpl/default.php
            admin/views/jlxmlimports/tmpl/default.php
            admin/views/jlxmlimports/tmpl/form.php
            admin/views/jlxmlimports/tmpl/info.php
            admin/views/jlxmlimports/tmpl/selectpage.php
            admin/views/jlxmlimports/tmpl/update.php
            admin/views/joomleagueimport/tmpl/default.php
            admin/views/joomleagueimport/tmpl/positions.php
            admin/views/joomleagueimports/tmpl/default.php
            admin/views/joomleagueimports/tmpl/import.php
            admin/views/joomleagueimports/tmpl/infofield.php
            admin/views/jsmgooglecalendar/tmpl/default.php
            admin/views/jsmgooglecalendar/tmpl/default_3.php
            admin/views/smextxmleditor/tmpl/default.php
            admin/views/smquotestxt/tmpl/default.php
            admin/views/smquotetxt/tmpl/default.php
            admin/views/specialextensions/tmpl/default.php
            admin/views/transifex/tmpl/default.php
            admin/views/transifex/tmpl/default_data.php
            admin/views/treeto/tmpl/gennode.php
            admin/views/treeto/tmpl/gennode_data.php
            admin/views/treetomatchs/tmpl/editlist.php
            admin/views/treetomatchs/tmpl/editlist_data.php
            admin/views/update/tmpl/default.php
        """.split()}
        self.assertEqual(len(additional), 58)
        expected.update(additional)
        self.assertTrue(set(map(str, additional)) <= set(BUILDER.legacy_cleanup_inventory(ROOT, expected)))
        additional = {PurePosixPath(path) for path in """
            admin/views/cpanel/tmpl/default.php
            admin/views/cpanel/tmpl/default_3.php
            admin/views/cpanel/tmpl/default_4.php
            admin/views/cpanel/tmpl/default_4_start_menu.php
            admin/views/cpanel/tmpl/default_start_menu.php
            admin/views/jsmgcalendarimport/tmpl/default.php
            admin/views/jsmgcalendarimport/tmpl/default_25.php
            admin/views/jsmgcalendarimport/tmpl/login.php
            admin/views/jsmgcalendarimport/tmpl/login_25.php
            admin/views/jsmgcalendarimport/tmpl/login_3.php
            admin/views/player/tmpl/assignperson.php
            admin/views/player/tmpl/edit_assign.php
            admin/views/player/tmpl/player_upload.php
            admin/views/players/tmpl/assignconfirm.php
            admin/views/players/tmpl/players_upload.php
            admin/views/project/tmpl/panel.php
            admin/views/projectteam/tmpl/edit_3.php
        """.split()}
        self.assertEqual(len(additional), 17)
        expected.update(additional)
        match_promoted = {PurePosixPath("admin/views/match/tmpl") / name for name in (
            "edit.php",
            "edit_matchextended.php",
            "edit_matchpicture.php",
            "editevents.php",
            "editeventsbb.php",
            "editeventsbb_away.php",
            "editeventsbb_home.php",
            "editlineup.php",
            "editlineup_players.php",
            "editlineup_players_trikot_numbers.php",
            "editlineup_staff.php",
            "editlineup_substitutions.php",
            "editreferees.php",
            "editstats.php",
            "editstats_away.php",
            "editstats_home.php",
            "pressebericht.php",
            "readpressebericht.php",
            "savepressebericht.php",
        )}
        self.assertEqual(len(match_promoted), 19)
        expected.update(match_promoted)
        self.assertEqual(BUILDER.reviewed_admin_list_layout_bridges(ROOT), expected)
        self.assertEqual(BUILDER.reviewed_admin_list_layout_bridges(ROOT, extended=True), expected)
        self.assertTrue(set(map(str, match_promoted)) <= set(BUILDER.legacy_cleanup_inventory(ROOT, expected)))
        self.assertTrue(set(map(str, additional)) <= set(BUILDER.legacy_cleanup_inventory(ROOT, expected)))
        self.assertTrue(set(map(str, trial | promoted)) <= set(BUILDER.legacy_cleanup_inventory(ROOT, expected)))

    def test_reviewed_site_layout_bridges(self):
        expected = {
            PurePosixPath("site/views") / view / "tmpl/default.php"
            for view in ("about", "allclubs", "allleagues", "allpersons",
                         "allplaygrounds", "allprojectrounds", "allprojects", "allteams",
                         "clubs", "curve", "event", "eventsranking", "hitlist",
                         "playground", "teams", "referees", "clubinfo", "clubplan",
                         "nextmatch", "player", "ranking", "results", "teaminfo",
                         "teamplan", "roster")
        }
        trial = {PurePosixPath(path) for path in """
            site/views/allclubs/tmpl/default_items.php
            site/views/allleagues/tmpl/default_items.php
            site/views/allpersons/tmpl/default_items.php
            site/views/allplaygrounds/tmpl/default_items.php
            site/views/allprojectrounds/tmpl/default_results_all.php
            site/views/allprojects/tmpl/default_items.php
            site/views/allteams/tmpl/default_items.php
            site/views/clubinfo/tmpl/default_clubinfo.php
            site/views/clubinfo/tmpl/default_fusion.php
            site/views/clubinfo/tmpl/default_googlemap.php
            site/views/clubinfo/tmpl/default_rssfeed-table.php
            site/views/clubinfo/tmpl/default_rssfeed.php
            site/views/clubinfo/tmpl/default_rssfeed_4.php
            site/views/clubinfo/tmpl/default_teams.php
            site/views/clubplan/tmpl/default_datenav.php
            site/views/clubplan/tmpl/default_matches.php
            site/views/clubplan/tmpl/default_matches_sorted_by_date.php
            site/views/clubs/tmpl/default_clubs.php
            site/views/hitlist/tmpl/default_items.php
            site/views/nextmatch/tmpl/default_alloverevents.php
            site/views/nextmatch/tmpl/default_allovereventsranking.php
            site/views/nextmatch/tmpl/default_commentary.php
            site/views/nextmatch/tmpl/default_comments.php
            site/views/nextmatch/tmpl/default_details.php
            site/views/nextmatch/tmpl/default_history.php
            site/views/nextmatch/tmpl/default_nextmatch.php
            site/views/nextmatch/tmpl/default_preview.php
            site/views/nextmatch/tmpl/default_previousx.php
            site/views/nextmatch/tmpl/default_stats.php
            site/views/player/tmpl/default_description.php
            site/views/player/tmpl/default_gameshistory.php
            site/views/player/tmpl/default_info.php
            site/views/player/tmpl/default_playercareer.php
            site/views/player/tmpl/default_playerstaffcareer.php
            site/views/player/tmpl/default_playerstats.php
            site/views/player/tmpl/default_playfield.php
            site/views/player/tmpl/default_status.php
            site/views/playground/tmpl/default_description.php
            site/views/playground/tmpl/default_googlemap.php
            site/views/playground/tmpl/default_googlemap_route.php
            site/views/playground/tmpl/default_matches.php
            site/views/playground/tmpl/default_picture.php
            site/views/playground/tmpl/default_played_matches.php
            site/views/playground/tmpl/default_playground.php
            site/views/playground/tmpl/default_teams.php
            site/views/referees/tmpl/default_referees.php
            site/views/roster/tmpl/default_description.php
            site/views/roster/tmpl/default_person_player.php
            site/views/roster/tmpl/default_person_staff.php
            site/views/roster/tmpl/default_picture.php
            site/views/roster/tmpl/default_players.php
            site/views/roster/tmpl/default_players_card.php
            site/views/roster/tmpl/default_players_johncage.php
            site/views/roster/tmpl/default_players_small_bore_rifle.php
            site/views/roster/tmpl/default_players_tabletennis.php
            site/views/roster/tmpl/default_staff.php
            site/views/roster/tmpl/default_staff_card.php
            site/views/roster/tmpl/default_staff_johncage.php
            site/views/teaminfo/tmpl/default_description.php
            site/views/teaminfo/tmpl/default_divisions_league.php
            site/views/teaminfo/tmpl/default_friendly_matches.php
            site/views/teaminfo/tmpl/default_history.php
            site/views/teaminfo/tmpl/default_history_leagues.php
            site/views/teaminfo/tmpl/default_simple_league.php
            site/views/teaminfo/tmpl/default_teaminfo.php
            site/views/teaminfo/tmpl/default_teamseasons.php
            site/views/teaminfo/tmpl/default_tournament.php
            site/views/teaminfo/tmpl/default_training.php
            site/views/teams/tmpl/default_teams.php
        """.split()}
        self.assertEqual(len(trial), 69)
        expected.update(trial)
        additional = {PurePosixPath(path) for path in """
            site/views/curve/tmpl/default_colorlegend.php
            site/views/curve/tmpl/default_curvejs.php
            site/views/leaguechampionoverview/tmpl/default.php
            site/views/predictionentry/tmpl/default.php
            site/views/predictionranking/tmpl/default.php
            site/views/predictionresults/tmpl/default.php
            site/views/predictionrules/tmpl/default.php
            site/views/predictionusers/tmpl/default.php
            site/views/referee/tmpl/default.php
            site/views/referee/tmpl/default_career.php
            site/views/referee/tmpl/default_description.php
            site/views/referee/tmpl/default_gameshistory.php
            site/views/referee/tmpl/default_info.php
            site/views/rivals/tmpl/default.php
            site/views/rivals/tmpl/default_rivals.php
            site/views/rosteralltime/tmpl/default.php
            site/views/rosteralltime/tmpl/default_players.php
            site/views/rosteralltime/tmpl/default_players_tab.php
            site/views/staff/tmpl/default.php
            site/views/staff/tmpl/default_career.php
            site/views/staff/tmpl/default_careerstats.php
            site/views/staff/tmpl/default_description.php
            site/views/staff/tmpl/default_info.php
            site/views/staff/tmpl/default_status.php
            site/views/stats/tmpl/default.php
            site/views/stats/tmpl/default_attendance_stats.php
            site/views/stats/tmpl/default_flashchart.php
            site/views/stats/tmpl/default_goals_stats.php
            site/views/stats/tmpl/default_ranking.php
            site/views/stats/tmpl/default_stats.php
            site/views/statsranking/tmpl/default.php
            site/views/statsrankingteams/tmpl/default.php
            site/views/teamstats/tmpl/default.php
            site/views/teamstats/tmpl/default_attendance_stats.php
            site/views/teamstats/tmpl/default_flashchart.php
            site/views/teamstats/tmpl/default_homeaway_goals.php
            site/views/teamstats/tmpl/default_stats.php
            site/views/teamstree/tmpl/default.php
            site/views/treetonode/tmpl/default.php
        """.split()}
        self.assertEqual(len(additional), 39)
        expected.update(additional)
        self.assertTrue(set(map(str, additional)) <= set(BUILDER.legacy_cleanup_inventory(ROOT, expected)))
        additional = {PurePosixPath(path) for path in """
            site/views/billardlivegames/tmpl/default.php
            site/views/editclub/tmpl/default.php
            site/views/editclub/tmpl/default_details.php
            site/views/editclub/tmpl/default_extended.php
            site/views/editclub/tmpl/default_picture.php
            site/views/editperson/tmpl/default.php
            site/views/editprojectteam/tmpl/default.php
            site/views/editteam/tmpl/default.php
            site/views/rankingplayerbillard/tmpl/default.php
        """.split()}
        self.assertEqual(len(additional), 9)
        expected.update(additional)
        self.assertEqual(BUILDER.reviewed_site_layout_bridges(ROOT), expected)
        self.assertEqual(BUILDER.reviewed_site_layout_bridges(ROOT, extended=True), expected)
        self.assertTrue(set(map(str, additional)) <= set(BUILDER.legacy_cleanup_inventory(ROOT, expected)))
        self.assertTrue(set(map(str, trial)) <= set(BUILDER.legacy_cleanup_inventory(ROOT, expected)))

    def test_current_reviewed_site_view_bridges(self):
        names = ("jlxmlexports", "json", "nextmatch", "player", "rankingalltime", "rivals",
                 "sishandball", "sportsmanagement", "teaminfo", "teamplan", "teamstats",
                 "tournamentbracket", "treetonode", "uefawertung")
        trial = {PurePosixPath("site/views") / name / "view.html.php" for name in names}
        extra = {PurePosixPath("site/views") / name / "view.html.php" for name in
                 ("billardlivegames", "rankingplayerbillard", "jltournamenttree", "matchreport",
                  "predictionuser", "rankingmatrix", "resultsmatrix", "resultsranking")}
        reviewed = trial | extra
        self.assertEqual(BUILDER.reviewed_site_view_bridges(ROOT), reviewed)
        self.assertEqual(BUILDER.reviewed_site_view_bridges(ROOT, extended=True), reviewed)
        self.assertTrue(set(map(str, reviewed)) <= set(BUILDER.legacy_cleanup_inventory(ROOT, reviewed)))
        for view in ("ranking", "jsonfeed", "curve", "ical", "scoresheet", "matrix", "results"):
            self.assertNotIn(PurePosixPath("site/views") / view / "view.html.php", trial)

    def test_site_view_requires_exact_bridge_and_unambiguous_registration(self):
        relative = PurePosixPath("site/views/teaminfo/view.html.php")
        files = (relative, PurePosixPath("site/src/View/Teaminfo/HtmlView.php"),
                 PurePosixPath("site/src/Legacy/LegacySiteViewAliases.php"),
                 PurePosixPath("admin/services/provider.php"), PurePosixPath("site/sportsmanagement.php"))
        with TemporaryDirectory() as directory:
            root = Path(directory)
            for path in files:
                target = root / path
                target.parent.mkdir(parents=True, exist_ok=True)
                source_path = ROOT / ".github/tests/fixtures/retired-views" / path if path == relative else ROOT / path
                target.write_bytes(source_path.read_bytes())
            source = root / relative
            code = source.read_text(encoding="utf-8")
            self.assertEqual(BUILDER.reviewed_site_view_bridges(root, extended=True), {relative})
            source.write_text(code + "\necho 'custom';", encoding="utf-8")
            self.assertFalse(BUILDER.reviewed_site_view_bridges(root, extended=True))
            source.write_text(code, encoding="utf-8")
            other = source.parent / "view.pdf.php"
            other.touch()
            self.assertFalse(BUILDER.reviewed_site_view_bridges(root, extended=True))
            other.unlink()
            native_other = root / "site/src/View/Teaminfo/RawView.php"
            native_other.touch()
            self.assertFalse(BUILDER.reviewed_site_view_bridges(root, extended=True))
            native_other.unlink()
            loader = root / files[2]
            loader.write_text(loader.read_text(encoding="utf-8").replace("'Teaminfo',", ""), encoding="utf-8")
            self.assertFalse(BUILDER.reviewed_site_view_bridges(root, extended=True))

    def test_site_view_implementation_forwarders(self):
        # Historical source entry points remain available; only verified
        # unambiguous aliases may be omitted from packages. Never alias PDF to HTML.
        migrated = ("Globalviews", "Billardlivegames", "Rankingplayerbillard", "Ical", "Jltournamenttree",
                    "Matchreport", "Predictionuser", "Rankingmatrix", "Resultsmatrix", "Resultsranking")
        for view in migrated:
            src = ROOT / "site/src/View" / view
            self.assertTrue((src / "HtmlView.php").is_file(), view)
            self.assertFalse((src / "LegacyView.php").exists(), view)
            relative = PurePosixPath("site/views") / view.lower() / "view.html.php"
            bridge = ROOT / relative
            if str(relative) in BUILDER.SOURCE_RETIRED_VIEW_HASHES:
                self.assertFalse(bridge.exists())
                self.assertEqual(BUILDER.legacy_cleanup_inventory(ROOT, {relative}),
                                 {str(relative): BUILDER.SOURCE_RETIRED_VIEW_HASHES[str(relative)]})
            else:
                self.assertIn("LegacySiteViewAliases::load('" + view + "', 'Html',", bridge.read_text())
            if view not in ('Ical', 'Globalviews'):
                self.assertIn(relative, BUILDER.reviewed_site_view_bridges(ROOT))
                self.assertIn(relative, BUILDER.reviewed_site_view_bridges(ROOT, extended=True))
            else:
                self.assertNotIn(relative, BUILDER.reviewed_site_view_bridges(ROOT))

    def test_current_season_layout_bridges(self):
        self.assertEqual(BUILDER.legacy_season_layout_bridges(ROOT), {
            PurePosixPath("admin/views/seasons/tmpl/default.php"),
        })

    def test_current_agegroup_layout_bridges(self):
        self.assertEqual(len(BUILDER.legacy_agegroup_layout_bridges(ROOT)), 2)

    def test_pdf_readme_exclusions_are_exact(self):
        packages = ("dompdf/dompdf", "dompdf/php-font-lib", "dompdf/php-svg-lib",
                    "masterminds/html5", "sabberworm/php-css-parser")
        expected = {
            PurePosixPath("site/libraries/dompdf/vendor") / package / "README.md"
            for package in packages
        }
        self.assertEqual(BUILDER.PDF_README_FILES, expected)
        self.assertTrue(all((ROOT / path).is_file() for path in expected))
        self.assertFalse(BUILDER.PDF_README_FILES & BUILDER.DEVELOPMENT_FILES)

    def test_development_exclusions_are_exact(self):
        self.assertEqual({p.name for p in BUILDER.DEVELOPMENT_FILES},
                         {"Outlines.psd", "phpunit.xml", "phpcs.txt", "default.txt"})
        retired = {
            PurePosixPath("site/assets/css/highslide/graphics/outlines/Outlines.psd"),
            PurePosixPath("site/views/editmatch/tmpl/phpcs.txt"),
            PurePosixPath("site/views/jltournamenttree/tmpl/default.txt"),
        }
        self.assertTrue(all(not (ROOT / p).exists() for p in retired))
        self.assertTrue(all((ROOT / p).is_file() for p in BUILDER.DEVELOPMENT_FILES - retired))


if __name__ == "__main__":
    unittest.main()
