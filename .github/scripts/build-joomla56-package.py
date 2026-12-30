#!/usr/bin/env python3
"""Build a flat Joomla component ZIP and validate its declared package contents."""

import argparse
import hashlib
import json
import re
from collections import defaultdict
from pathlib import Path, PurePosixPath
import xml.etree.ElementTree as ET
import zipfile


def require(condition, message):
    """Stop packaging with a precise diagnostic when an invariant fails."""
    if not condition:
        raise ValueError(message)


def relative_path(value):
    """Accept only portable relative manifest paths without traversal."""
    path = PurePosixPath(value.strip())
    require(value.strip() and not path.is_absolute() and ".." not in path.parts
            and "\\" not in value and ":" not in value, f"Unsafe path: {value}")
    return path


def validate_manifest(root, manifest):
    """Validate extension identity and every declared source file or folder."""
    require(manifest.tag == "extension" and manifest.get("type") == "component",
            "sportsmanagement.xml is not a Joomla component manifest")
    require(manifest.findtext("element") == "com_sportsmanagement", "Incorrect component element")
    require(bool(manifest.findtext("version")), "Missing component version")
    script = relative_path(manifest.findtext("scriptfile", ""))
    require((root / script).is_file(), f"Missing installer script: {script}")
    for section in manifest.iter():
        if section.tag not in ("files", "media", "languages"):
            continue
        base = relative_path(section.get("folder", "."))
        for child in section:
            if child.tag not in ("filename", "folder", "language"):
                continue
            path = root / base / relative_path(child.text or "")
            require(path.is_dir() if child.tag == "folder" else path.is_file(),
                    f"Missing manifest source: {path.relative_to(root)}")
    for section in ("install/sql/file", "uninstall/sql/file", "update/schemas/schemapath"):
        for child in manifest.findall(section):
            path = root / "admin" / relative_path(child.text or "")
            require(path.is_dir() if child.tag == "schemapath" else path.is_file(),
                    f"Missing SQL source: {path.relative_to(root)}")
    for tag in manifest.findall("modules/module") + manifest.findall("plugins/plugin"):
        if tag.tag == "module":
            name = tag.get("module", "")
            base = "admin/modules" if tag.get("client") == "administrator" else "modules"
            element = name
        else:
            name = tag.get("plugin", "")
            base = "plugins"
            element = tag.get("element", name)
        folder = root / base / relative_path(name)
        file = folder / (str(relative_path(element)) + ".xml")
        require(file.is_file(), f"Missing bundled manifest: {file.relative_to(root)}")
        extension = ET.parse(file).getroot()
        require(extension.tag == "extension" and extension.get("type") == tag.tag,
                f"Incorrect bundled manifest type: {file.relative_to(root)}")


def validate_archived_manifest_files(manifest, names):
    """Ensure pruning preserves declared files, folders and companion manifests."""
    names = set(names)
    directories = {parent.as_posix() for name in names
                   for parent in PurePosixPath(name).parents}
    for section in manifest.iter():
        if section.tag not in ("files", "media", "languages"):
            continue
        base = relative_path(section.get("folder", "."))
        for child in section:
            if child.tag not in ("filename", "language", "folder"):
                continue
            path = base / relative_path(child.text or "")
            if child.tag == "folder":
                require(path.as_posix() in directories,
                        f"Declared manifest folder missing from ZIP: {path}")
            else:
                require(path.as_posix() in names,
                        f"Declared manifest file missing from ZIP: {path}")
    for section in ("install/sql/file", "uninstall/sql/file", "update/schemas/schemapath"):
        for child in manifest.findall(section):
            path = PurePosixPath("admin") / relative_path(child.text or "")
            expected = directories if child.tag == "schemapath" else names
            require(path.as_posix() in expected, f"Declared SQL source missing from ZIP: {path}")
    for tag in manifest.findall("modules/module") + manifest.findall("plugins/plugin"):
        if tag.tag == "module":
            name = tag.get("module", "")
            base = "admin/modules" if tag.get("client") == "administrator" else "modules"
            element = name
        else:
            name = tag.get("plugin", "")
            base = "plugins"
            element = tag.get("element", name)
        path = PurePosixPath(base) / relative_path(name) / (str(relative_path(element)) + ".xml")
        require(path.as_posix() in names, f"Bundled manifest missing from ZIP: {path}")


# Development candidates must not advertise source archives as updater ZIPs.
# The historical public feeds stay untouched; the explicit empty feed can
# be superseded by independently approved component/package update feeds.
CANDIDATE_UPDATE_FEED = (
    "https://raw.githubusercontent.com/diddipoeler/sportsmanagement/"
    "joomla5-6/package/updates/inactive.xml"
)


def candidate_update_url(path):
    """Use a separate Joomla update-site location for each extension.

    Joomla reuses an existing extension update-site row only if the new
    location is not already registered. A shared location would leave old
    links on upgrades of subsequent extensions. The query selects the same
    empty static document without merging their Joomla update-site identities.
    """
    element = "com_sportsmanagement" if path == PurePosixPath("sportsmanagement.xml") else path.stem
    require(re.fullmatch(r"[a-z0-9_]+", element), f"Invalid update-site element: {element}")
    return CANDIDATE_UPDATE_FEED + "?extension=" + element


def candidate_update_manifests(root, manifest, native_manifests):
    """Retarget only JSM-owned bundled manifest update sites in installer bytes."""
    replacements = dict(native_manifests)
    paths = [PurePosixPath("sportsmanagement.xml")]
    for tag in manifest.findall("modules/module") + manifest.findall("plugins/plugin"):
        if tag.tag == "module":
            name = tag.get("module", "")
            base = "admin/modules" if tag.get("client") == "administrator" else "modules"
            element = name
        else:
            name = tag.get("plugin", "")
            base = "plugins"
            element = tag.get("element", name)
        paths.append(PurePosixPath(base) / relative_path(name) / (str(relative_path(element)) + ".xml"))
    for path in paths:
        data = replacements.get(path, (root / path).read_bytes())
        extension = ET.fromstring(data)
        servers = extension.findall("updateservers/server")
        target = candidate_update_url(path)
        originals = set()
        for server in servers:
            url = (server.text or "").strip()
            require(server.get("type") == "extension"
                    and (url in (CANDIDATE_UPDATE_FEED, target) or re.fullmatch(
                        r"https://raw[.]githubusercontent[.]com/diddipoeler/sportsmanagement/"
                        r"(?:master|joomla5-6)/(?:[A-Za-z0-9_/-]+/)?update-server[.]xml", url)),
                    f"Unexpected candidate update site in {path}: {url}")
            originals.add(url)
        if not originals:
            continue
        for url in sorted(originals):
            if url != target:
                data = data.replace(url.encode("ascii"), target.encode("ascii"))
        rewritten = ET.fromstring(data)
        require(len(rewritten.findall("updateservers/server")) == len(servers)
                and all((server.text or "").strip() == target
                        for server in rewritten.findall("updateservers/server")),
                f"Candidate update site rewrite failed: {path}")
        replacements[path] = data
    if any(ET.fromstring(data).find("updateservers/server") is not None
           for path, data in replacements.items() if path in paths):
        inactive = ET.parse(root / "package/updates/inactive.xml").getroot()
        require(inactive.tag == "updates" and len(inactive) == 0,
                "Candidate update feed must be empty")
    return replacements


def package_sources(manifest, declared_only=False):
    """Select package roots; optional compact mode omits only undeclared companion packages.

    Keep the complete component trees because legacy runtime dependencies may
    not be represented by the manifest. The default retains Joomla module
    and plugin companions. Community Builder add-ons are separate source-only
    integrations, not Joomla manifest extensions or tested release assets.
    """
    sources = ["sportsmanagement.xml", "script.joomla56.php", "LICENSE.txt",
               "changelog.xml", "index.html", "admin", "site", "media"]
    if not declared_only:
        return sources + ["modules", "plugins"]
    for tag in manifest.findall("modules/module"):
        if tag.get("client") != "administrator":
            sources.append("modules/" + str(relative_path(tag.get("module", ""))))
    for tag in manifest.findall("plugins/plugin"):
        sources.append("plugins/" + str(relative_path(tag.get("plugin", ""))))
    return list(dict.fromkeys(sources))


def omitted_companion_footprint(root, sources):
    """Measure files outside selected standalone extension roots."""
    selected = {PurePosixPath(name) for name in sources}
    counts = {}
    for group in ("modules", "plugins", "plugins_cb"):
        count = size = 0
        for file in (root / group).rglob("*"):
            if file.is_symlink() or not file.is_file():
                continue
            relative = PurePosixPath(file.relative_to(root).as_posix())
            if relative in selected or any(parent in selected for parent in relative.parents):
                continue
            count += 1
            size += file.stat().st_size
        counts[group] = (count, size)
    return counts


# Repository-only media collections are not installed by the current manifest.
# Keep them in Git for optional downloads, but not in routine installer ZIPs.
OPTIONAL_MEDIA = ("flag_maps_world", "description")

# Exact development-only files; retain library licenses, fonts and runtime assets.
DEVELOPMENT_FILES = frozenset({
    PurePosixPath("site/assets/css/highslide/graphics/outlines/Outlines.psd"),
    PurePosixPath("site/libraries/dompdf/vendor/dompdf/dompdf/phpunit.xml"),
    PurePosixPath("site/views/editmatch/tmpl/phpcs.txt"),
    PurePosixPath("site/views/jltournamenttree/tmpl/default.txt"),
})


# Optional documentation-only files from the bundled PDF dependency tree.
# Retain licenses, notices, authorship, Composer metadata and all runtime assets.
PDF_README_FILES = frozenset(
    PurePosixPath("site/libraries/dompdf/vendor") / package / "README.md"
    for package in ("dompdf/dompdf", "dompdf/php-font-lib", "dompdf/php-svg-lib",
                    "masterminds/html5", "sabberworm/php-css-parser")
)


# These exact duplicate archives were retired from source after byte-for-byte
# verification. Keep the complete package, its manifest and the retained copies.
SOURCE_RETIRED_JCOMMENTS_DUPLICATES = {
    "admin/pkg/jcomments/components/modules/mod_jcomments_latest_4.0.2.zip":
        "admin/pkg/jcomments/components/packages/mod_jcomments_latest.zip",
    "admin/pkg/jcomments/components/modules/mod_jcomments_latest_backend_4.0.3.zip":
        "admin/pkg/jcomments/components/packages/mod_jcomments_latest_backend.zip",
    "admin/pkg/jcomments/components/modules/mod_jcomments_latest_commented_4.0.3.zip":
        "admin/pkg/jcomments/components/packages/mod_jcomments_latest_commented.zip",
    "admin/pkg/jcomments/components/modules/mod_jcomments_most_commented_4.0.2.zip":
        "admin/pkg/jcomments/mod_jcomments_most_commented_4.0.2.zip",
    "admin/pkg/jcomments/components/modules/mod_jcomments_top_posters_4.0.4.zip":
        "admin/pkg/jcomments/components/packages/mod_jcomments_top_posters.zip",
    "admin/pkg/jcomments/components/plugins/plg_jcomments_avatar_4.2.4.zip":
        "admin/pkg/jcomments/components/packages/plg_jcomments_avatar.zip",
    "admin/pkg/jcomments/components/plugins/plug_cbjcomments_v2.7.zip":
        "admin/pkg/jcomments/components/packages/plug_cbjcomments.zip",
}


def validate_retired_jcomments_sources(root):
    """Fail if source retirement loses the retained archive or a duplicate returns."""
    base = root / "admin/pkg/jcomments"
    if not base.exists() and not base.is_symlink():
        return  # Synthetic or minimal component fixtures do not bundle JComments.
    require(base.is_dir() and not base.is_symlink(), "Invalid JComments archive directory")
    for duplicate, retained in SOURCE_RETIRED_JCOMMENTS_DUPLICATES.items():
        source, target = root / duplicate, root / retained
        require(not source.exists() and not source.is_symlink(),
                f"Retired JComments duplicate returned: {duplicate}")
        require(target.is_file() and not target.is_symlink(),
                f"Missing retained JComments archive: {retained}")


def optional_media_roots(manifest):
    """Exclude only known optional collections not declared for installation."""
    base = PurePosixPath("media/com_sportsmanagement")
    excluded = {base / name for name in OPTIONAL_MEDIA}
    for section in manifest.iter():
        if section.tag not in ("files", "media", "languages"):
            continue
        folder = relative_path(section.get("folder", "."))
        for child in section:
            if child.tag not in ("filename", "folder", "language"):
                continue
            declared = folder / relative_path(child.text or "")
            excluded = {path for path in excluded
                        if path != declared and path not in declared.parents
                        and declared not in path.parents}
    return excluded


# Byte-identical menu metadata omitted by the standard installer and reviewed
# against the full source inventory (51607260344). Preserve installed custom
# copies; these XML files never enter the automatic upgrade deletion inventory.
SOURCE_RETIRED_MENU_METADATA = {
    **{f"site/views/{name}/tmpl/default.xml": f"site/tmpl/{name}/default.xml"
       for name in (
           'about', 'allclubs', 'allleagues', 'allpersons', 'allplaygrounds',
           'allprojectrounds', 'allprojects', 'allteams', 'billardlivegames', 'clubinfo',
           'clubplan', 'clubs', 'curve', 'eventsranking', 'hitlist',
           'jltournamenttree', 'jlxmlexports', 'matchreport', 'matrix', 'nextmatch',
           'player', 'playground', 'predictionentry', 'predictionranking', 'predictionresults',
           'predictionrules', 'predictionuser', 'predictionusers', 'ranking', 'rankingalltime',
           'rankingmatrix', 'rankingplayerbillard', 'referee', 'referees', 'results',
           'resultsmatrix', 'resultsranking', 'rivals', 'roster', 'rosteralltime',
           'sishandball', 'sportsmanagement', 'staff', 'stats', 'statsranking',
           'statsrankingteams', 'teaminfo', 'teamplan', 'teams', 'teamstats',
           'teamstree', 'tournamentbracket', 'treetonode', 'uefawertung',
       )},
    **{f"site/views/{name}/tmpl/default.xml": f"site/src/Metadata/Template/{name}.xml"
       for name in ('flash', 'map', 'overall', 'predictionflash', 'predictionoverall', 'tree')},
}

def native_legacy_menu_metadata_path(root, relative):
    """Return the reviewed byte-identical native replacement for legacy XML."""
    relative = PurePosixPath(relative)
    if len(relative.parts) != 5 or relative.parts[:2] != ("site", "views") or relative.parts[3:] != ("tmpl", "default.xml"):
        return None
    source = root / relative
    if not source.is_file() or source.is_symlink():
        return None
    name = relative.parts[2]
    targets = [PurePosixPath("site/tmpl") / name / "default.xml"]
    if name in {"flash", "map", "overall", "predictionflash", "predictionoverall", "tree"}:
        targets.append(PurePosixPath("site/src/Metadata/Template") / (name + ".xml"))
    for target in targets:
        file = root / target
        if file.is_file() and not file.is_symlink() and source.read_bytes() == file.read_bytes():
            return target
    return None


def duplicate_legacy_menu_metadata(root):
    """Find identical old frontend menu definitions with native counterparts."""
    return {
        PurePosixPath(source.relative_to(root).as_posix())
        for source in (root / "site/views").glob("*/tmpl/default.xml")
        if native_legacy_menu_metadata_path(root, source.relative_to(root)) is not None
    }


# Previously reviewed exact administrator layout forwarders physically retired
# from source. Keep their installer upgrade hashes while native targets exist.
SOURCE_RETIRED_ADMIN_LAYOUTS = {
    "admin/views/jlxmlimports/tmpl/form.php": "bf488e04c91ffa753b24258cbed6591254259c82626138663c789c5671aef3c7",
    "admin/views/cpanel/tmpl/default_4.php": "b0eea481c12ca43f25c9d0e8e81721f4fe9d3ec1ba52583d35e4bfbe4dacc314",
    "admin/views/cpanel/tmpl/default_4_start_menu.php": "449cf61d69148a055b2b4ef56fc6c95e4adbcc45d82a22d2bb0016bc80307ab6",
    "admin/views/cpanel/tmpl/default_start_menu.php": "3d5e19feb24a97b15fbce0311d90f0597b7edb7ab73966ef14bbedebae6fb907",
    "admin/views/leagues/tmpl/default.php": "bf286aca7819f8c0f80431a7ea65565537c357846611e421b9ef4d9bbdad1ab3",
    "admin/views/match/tmpl/editevents.php": "196f4f5ff9880655345a7e8aad93f3426a420cf540ecf029cc02754c3a067620",
    "admin/views/match/tmpl/editlineup.php": "600cc5c2b512e3c0430e2edf469fc47d654146227526ea1fc5f35d9ac0b2f382",
    "admin/views/agegroups/tmpl/default.php": "b1db1932c02e45fe5c801b9d2b5a60d82378fdb89ab2f540856dfbef31a74a2c",
    "admin/views/divisions/tmpl/default.php": "c04950c8ce81edc245b8f7ccea41d34703a472d9ce2aa007539396128132e1b5",
    "admin/views/divisions/tmpl/massadd.php": "2538ab9f349c3a71bad2e961db91b42ee31bd7cee7271fc9bf99f5a48643e5e1",
    "admin/views/predictiongame/tmpl/edit.php": "66296bf6a9a040f13e8b801a9103c549322b76ab1483882787c325e8681a7f95",
    "admin/views/clubnames/tmpl/default.php": "869c89f7997069bc23e79c1dc0a0f242005d0c169bb58cbc65fc7e609a289dff",
    "admin/views/clubs/tmpl/default.php": "c9a10f1cb34994e5d67df4b7fb38e2037e15d755b0b281dfaa29aabe7a99910a",
    "admin/views/eventtypes/tmpl/default.php": "179c3c047abcce2c220b1a9609b78a04f6937a5527e17811147347e8ce77a156",
    "admin/views/extensions/tmpl/default.php": "86563ef4d46447e1d646a24fd4f502256ef409bd6f878c135af42c65dfbc0398",
    "admin/views/match/tmpl/edit_matchpicture.php": "f148d8de8d46c89b23a5c7e06328f9a1c9de856128f0493215d89304d8d639f0",
    "admin/views/match/tmpl/editstats.php": "6ae783c9a1d8acbb19e2672d177c0a19282f081e760c8b1c90e70f331b4b20d2",
    "admin/views/projects/tmpl/default.php": "c035ce2e880fc288d0955da9c397b1bea587e631b5b6c8906daa9d0c06da0026",
    "admin/views/projectteam/tmpl/edit.php": "36856af75a4ac9879166606ab6953cdf296bf7163425f4b928f97b3964457aa2",
    "admin/views/seasons/tmpl/default.php": "13754cb00f8077e4f6b699c18a0da695176890e859cc6fd35f4fef03e5387112",
    "admin/views/teams/tmpl/default.php": "81df50bcf513706a9477d71100620a308ca06cb137ffeac18436e82aa6cf7620",
    "admin/views/transifex/tmpl/default.php": "417ed26b0aedf7b8d2ad711bb2aa8df43d792ac4301a8acb092bb8b52fb792cb",
    "admin/views/transifex/tmpl/default_data.php": "cafe4e69660091241313c2cc854d54c427c3a0b9b9073813c34398bc4a262f88",
    "admin/views/project/tmpl/panel.php": "49c76425e0f01b7abccd6d641dc5c6aa472b8d218c7e2ee5409d37155016425d",
    'admin/views/agegroups/tmpl/default_data.php': 'de8c97901fa842dca26df7944ca5d2345a0219abad2ad38f5fec880ef0e314b7',
    'admin/views/databasetools/tmpl/default_data.php': '96f0b9f5fbed74825e389ee84415113669333db6c60e93169f3e49fce12f3a32',
    'admin/views/extrafields/tmpl/default.php': '4f0de5587eb696b76f58d87126b1f484dcadb68a84b36fb26c206e761ac6934f',
    'admin/views/jlextassociations/tmpl/default_data.php': '5412545176625f1e80607ea33773be406bdcbeb0a804ef8032c8a03f4cad974c',
    'admin/views/jlextfederations/tmpl/default_data.php': 'dd29a3215cc8e6137ef5c95a011b69e5e779a6ebbc22958da4783eff6dd930cb',
    'admin/views/match/tmpl/edit_matchextended.php': 'f37db3242623037fc14996218009becbf82c138a22fdbe81a768689d0510ae40',
    'admin/views/match/tmpl/editeventsbb.php': 'a844a138aba56e1c352ac8ad49f93199772624089cfd3120871da4b55093e9b2',
    'admin/views/match/tmpl/editeventsbb_away.php': '73a8d91ef98c2c7ffc34e1c275b037e2c85c5c92fbbca418040b7f43603fd228',
    'admin/views/match/tmpl/editeventsbb_home.php': '9c2e62451edee11ad978b1c0a9035b2b36388933e27b8cb9126b7321bd7e4bbf',
    'admin/views/match/tmpl/editlineup_players_trikot_numbers.php': '23a67cb999124b8ba33beb7f80672f1dc59ba9325fcf49a159700919a5b6c815',
    'admin/views/match/tmpl/editlineup_substitutions.php': '69a0775341bea3649dcd105c7f49d60e8f29cf66e46e48571a4d90f51a15438a',
    'admin/views/match/tmpl/editstats_away.php': '59938238a616f03d1f820b05760d3483e0950e5b1ad6bab1ee1d092f0df8237c',
    'admin/views/match/tmpl/editstats_home.php': '00a63bba1478720fd93c3380e4287e1ebc27d39748b869b77afd688bce1a3653',
    'admin/views/match/tmpl/pressebericht.php': '75cb3cdddad96bed5a94ec0bf7407d015efddfbc28b565db3d40b77069364655',
    'admin/views/match/tmpl/readpressebericht.php': 'e0daaed0e13a571c46927d9651668e73f782f8fd82509b77e890a1c034b0a63c',
    'admin/views/match/tmpl/savepressebericht.php': 'f64970097dddc2f61f87e579283fd3e900d8ab2bddc5a1b8ba67c8890907da39',
    'admin/views/playgrounds/tmpl/default.php': '24915423e2407b67c9229e92d0373b4f90f5a4bcd66d5d18e7b6c88b805b5060',
    'admin/views/projectreferees/tmpl/default_data.php': '43bd1d19d0f4351cc5cee495fba61cfb9750e7bde7eba9610e802c7984c70714',
    'admin/views/projects/tmpl/default_data.php': '5821a6fc0fb38f62ad288136b6c714b11d100f419cf990c2b42c686df505b854',
    'admin/views/rosterpositions/tmpl/default.php': 'db2a5eaeb9cae4f2e770ece618d1af266476dd5b8686de1395d842a1a623e72a',
    'admin/views/smimageimports/tmpl/default_data.php': '495952c6d703891fcf42f25d5e40c2451f831fd198cd1aa8612e9adae5a44661',
    'admin/views/sportsmanagements/tmpl/default.php': '356c15c08277cdb9a8e219aa55817db2179b49218eac4f7178efce05a740429c',
    'admin/views/close/tmpl/default.php': 'f14c2bc694f5756deb00d946b9d3c566fb107cdefe072efed765c765e26be8ec',
    'admin/views/cpanel/tmpl/default.php': 'e8032e454842c0e3102535508da37c987a669c0ec9363e0cf9f7be8f8471bfa8',
    'admin/views/cpanel/tmpl/default_3.php': 'cea7127aef13c440032314c46073f22cb2d2b4c64a21e299a4bbe51e9dc21a92',
    'admin/views/currentseasons/tmpl/default_3.php': '7709f3ea75c2236048bbed9bc28a809d1dadf29cfa337187ca8afd3f2ac28dac',
    'admin/views/databasetool/tmpl/default.php': '63ece74ee38a93542726ad74f1795795fd8577ad9638053684cf53e2b3142799',
    'admin/views/databasetools/tmpl/default.php': '6b7975ff060b94446dcc40268222190878b6605ddf38ef9195cf633e12a66aa7',
    'admin/views/extensions/tmpl/default_3.php': '69cf5705d10579dd15ea82deb7728cb22ff66269e958a1af92bfe2b3d1ec86e9',
    'admin/views/extensions/tmpl/default_4.php': 'fb6ebc312c25ab5299885f59596ae545d20568a0b7e758cbd008258f1ef73961',
    'admin/views/github/tmpl/add_issue.php': '493b50e31b662e5afe8b051e25701e4aea15e28c3fefb49ce18ef6ce6248bb74',
    'admin/views/github/tmpl/github_result.php': '075656a88a57227df356a9398cf08c7ca6162215471384dc3667bc53143f71e9',
    'admin/views/imagehandler/tmpl/default_image.php': '09dac77511cf729f78c43735dc52a227382f5c3ba6c89909f60407374ff1831b',
    'admin/views/imagehandler/tmpl/upload.php': 'be7bc9393fda44a7618629babff4c64b3ee1514268cf6311aa18abcb9bd5fcd7',
    'admin/views/imagehandler/tmpl/uploaddraganddrop.php': '2aa504cd818c2bd3b28376b8cd9cd50cf445bbf6fc933b68377f0214680a9711',
    'admin/views/imagelist/tmpl/default_image.php': '1ff0000a7bef6eddb268bd674dee4732b40274423d4a07332d772dde4b7642fb',
    'admin/views/jlextdfbkeyimport/tmpl/default_getdivision.php': '9cb25a2e1df79e987396878f182decc45eb41fa9c77c7855e2970814e3d4731a',
    'admin/views/jlextdfbnetplayerimport/tmpl/default_update.php': '7627d7e1098dcc83d1d487d3bdc45e07d792dfe2b5c56e16f024c55f55503ddc',
    'admin/views/jlextindividualsportes/tmpl/default_generate.php': '0887cbbc5cc0f23ac9239d7492253370d163202d57cbc65ce7a92dfeef86601a',
    'admin/views/jlextindividualsportes/tmpl/default_massadd.php': '0291a5ae1440ede23778583c447883d5b5429c9affb61a730d2f6d665f795d57',
    'admin/views/jlextindividualsportes/tmpl/default_matches.php': 'e660cd2dbcdca7a3d0d4119054bcb2f09c6a7e80ffd9628145f19711bb069a26',
    'admin/views/jlextindividualsportes/tmpl/default_matches_small_bore_rifle.php': '01da13565db0dd939633c6c84d12629b8e11c42053b7a914abb686bfe81b5ce8',
    'admin/views/jlextindividualsportes/tmpl/default_matrix.php': '35a5d43f66a590d26e7c23845d74b4c61d83af5728da39ec09d3e2d82c1208fb',
    'admin/views/jlextsisimport/tmpl/default_update.php': '966c934e13437318f684bd33a4716e2a1f307702c77f308996fd88386602be32',
    'admin/views/jlxmlimport/tmpl/default.php': '8cc7b6957856332e6eab3b7be6087eac2409b4a4eba1e3db64d30c8e27694489',
    'admin/views/jlxmlimports/tmpl/info.php': '3f4986c6da136000e8b4ea434d9604d8a537e4d4709e5b33b1a65102b636b2a2',
    'admin/views/jlxmlimports/tmpl/selectpage.php': '3d4ab4206d8f3ff5cc82586322934c77391de324e39602d00f149c0b386af368',
    'admin/views/jlxmlimports/tmpl/update.php': '00a4264f523cdf24c7d3e3a03f89d7ceb14492beec10d6d4e939d44530597548',
    'admin/views/joomleagueimport/tmpl/positions.php': '8b37f56fe645050558acd0822dc2610c0afe63afb50a51f538549919884b3135',
    'admin/views/joomleagueimports/tmpl/default.php': '1ade2e5c5d09857922a7c09b05a91890285c5fb641eb92c6fba06d56b6b435b3',
    'admin/views/joomleagueimports/tmpl/import.php': '7fd1ee63db1178bd8ff58b057428eaa198bd910cdfa75bc7bd10724223f6c86d',
    'admin/views/joomleagueimports/tmpl/infofield.php': '5780df05d3ee449150ecf8de72e15f0cb914cb89da753409936057da1fd0e958',
    'admin/views/jsmgcalendarimport/tmpl/default_25.php': '1715322b206356e49fd52b6b160dcd2079e6b68330ffefca1a7e67a98a4a28c4',
    'admin/views/jsmgcalendarimport/tmpl/login.php': 'fb5bbf37284523a68cd24735e4ea7a054bb2651b22f85e0e83fa10518065615f',
    'admin/views/jsmgcalendarimport/tmpl/login_25.php': 'd30fa3636220ac04c0637092fbe5aca58484e22f12c3a20eb3d02e4e25fd2698',
    'admin/views/jsmgcalendarimport/tmpl/login_3.php': '6a7c5e5458fa53591d28af6c54f3b82d0751f79612a7d20fc2a627c1edc128fa',
    'admin/views/jsmgooglecalendar/tmpl/default_3.php': '6efddc52ec44532029d4f9e80e7a7f74b337cd199c0d5532eca7211e4076dfd3',
    'admin/views/player/tmpl/assignperson.php': '6211b4ba2805ebb19f9eb12a3662bbf99c5734a3903eb4b24098bbcae55a23b5',
    'admin/views/player/tmpl/edit_assign.php': 'd3728cac3a741cf162635f07d0d7b43226509521bd66ea84b881910ae5b81a68',
    'admin/views/player/tmpl/player_upload.php': 'f53c588ceac8da9fa32372c84c0b07daf8a1cc8ddf67240604e7094eeba9814e',
    'admin/views/predictiontemplates/tmpl/default_import.php': '535cb7aa3941d8c3280b55db13b9ae2145d0093855bafec07be04c7683f858f8',
    'admin/views/projectpositions/tmpl/editlist.php': '55915f33cc33d85162e0dc5ee5f214c9991af467cc0178114a3976765b0df1fd',
    'admin/views/projectteam/tmpl/edit_3.php': '04d957dc543dcff4cba105f83be036cff435e79158df0fbc8e5a84536cc21c3f',
    'admin/views/sportsmanagement/tmpl/edit.php': 'd46d78808f04c7a1a8333ad3ca8bd03482f327d426b35096364b3fbab61fb8af',
    'admin/views/sportsmanagements/tmpl/default_body.php': 'd09425a7a2c75b03e5e857b57da5953834eb59858cd8f319d837aad4c6a702a4',
    'admin/views/sportsmanagements/tmpl/default_head.php': 'b8b7995400ae0571fb310695fe84c058b2408f862cea8a347239c9117c586414',
    'admin/views/treeto/tmpl/edit.php': '6fae1fc564a394ba392d1463db8cfbd5e701301ed34c952f6f52138b3c91fc2f',
    'admin/views/treeto/tmpl/gennode.php': '2b8403b696d72fc0f03000d914288ba3548eef503707ae5d8cb104c09aa9c7bf',
    'admin/views/treeto/tmpl/gennode_data.php': 'df55b045c493006ec24f79c7cb8a969f06a99948f7c196481d7180dd3e49b2b9',
    'admin/views/treetomatchs/tmpl/default.php': '9463b6f921febe2fd07d1609193133416688ff980523687e1f33c6e53fa22807',
    'admin/views/treetomatchs/tmpl/default_data.php': 'cc8a84f976c1cd69bee87abaca49730ba0b9488ff5cc1a0f11bc7526de2f5f0e',
    'admin/views/treetomatchs/tmpl/editlist.php': '5277fe4e4f31395c34cadd07386e96d336843f0850a6652ebb846a75574e7a7c',
    'admin/views/treetomatchs/tmpl/editlist_data.php': 'a62d3821a9ca92011012389c304f592bb05917cd8e0d5a0d2b1263d39f9c34c4',
    'admin/views/club/tmpl/edit.php': 'ce212c2d5e5d531e747342049527a677a208f8f511d5bff83b06a73a1232b1c2',
    'admin/views/github/tmpl/default.php': 'cc9f6c8825f24f4007e224d864c8f3ebb64b2ae5e64a60abdbb76a88a2149740',
    'admin/views/githubinstall/tmpl/default.php': 'a18ceee5029ba0ae70c1be6ed22e4c81d4d2392b045bd035d8ad531d38de69dd',
    'admin/views/imagehandler/tmpl/default.php': '0711536b18128a320986727263b168c9b6ca8d674b3b447d379f42c6d373f796',
    'admin/views/imagelist/tmpl/default.php': '851a776e7eeae3beea771646053eb1a3a625018decd8c8d930278b4d93f93c34',
    'admin/views/installhelper/tmpl/install_step_1.php': '666829eb102bb481e8ab2bb4b44c0a2dad9da09a78e572bfeeefb6b3b3b25d89',
    'admin/views/installhelper/tmpl/install_step_2.php': 'bc767b488b5c56f3e2c5ebad2a3d76a53a6c4934edfd0a4cf364bf736fc686e4',
    'admin/views/jlextassociations/tmpl/default.php': '2b8a34323d34c4fcd1cf23bd73db0e561b3c92ffe79dd09e3ba0ff52eebac93f',
    'admin/views/jlextdbbimport/tmpl/default.php': '6cf160ccbbd0cf40271c32c92b6e4c363c6cd272077b0a2986434949577b342f',
    'admin/views/jlextdfbkeyimport/tmpl/default.php': '127fec788f2e26a3363d9e4a5506739a7309b1e9f38b405fc827ec605f4ed6ad',
    'admin/views/jlextdfbnetplayerimport/tmpl/default.php': '03fb0ed488047cf6399561e4689f9855d08ba01335fb3ddea43ec97073989a7d',
    'admin/views/jlextfederations/tmpl/default.php': '901e7773965ad7ecfc2a54c6221c01037bf6cb84e603b640a39cf8d6ed6a8b9f',
    'admin/views/jlexthandballnet/tmpl/default.php': '453e67ae66641881b3b3b1d82953afe2f15e1bad624f195bb2264fe1cf14b2e9',
    'admin/views/jlextindividualsportes/tmpl/default.php': '0d4ff4ee854124b1f08de80a85ef8c7d4ae786b198e4207fd6f629712495e3d6',
    'admin/views/jlextlmoimports/tmpl/default.php': '89dc33244902e3c2eb13b9ef5006478d7fc98f67ea138f94db8ffd16a1cc1c35',
    'admin/views/jlextprofleagimport/tmpl/default.php': '922b4ca5b86f9aa4de4e9f4c9b88873c1f7584bb52327b1c9b13fee989bc3c4a',
    'admin/views/jlextsisimport/tmpl/default.php': '239c8ba09ed08d6faf6c0dcc8402cf825ccf0cb92d7f24fbac990f0e303fec4c',
    'admin/views/jlxmlexports/tmpl/default.php': '373441569a7b687b3e16458cf92934cb68424a604162093d513f2ac13e8aa925',
    'admin/views/jlxmlimports/tmpl/default.php': '588e091ce1c5eafe218f72a2cfa748c735831a1d82066fead21f0745af5d6c04',
    'admin/views/joomleagueimport/tmpl/default.php': 'd7fe09f82bbb6fd74a088fd84e15d1de0fb453ce37e30757a1e9843349327fbf',
    'admin/views/jsmgcalendarimport/tmpl/default.php': 'fabf71cf898da73b1f34359df1b58717f05c46e6c7672b4ea2eeb7f74218373a',
    'admin/views/jsmgcalendars/tmpl/default.php': '8adedc6c44286e22e36b739c1a82f66ba152cc1e79540b305cb89d096aefc498',
    'admin/views/jsmgcalendars/tmpl/default_data.php': 'f2c9efbb8ce052487d4e4f918841d2d7bff64152cb99d5e859a4406bd7d6ec1d',
    'admin/views/jsmgooglecalendar/tmpl/default.php': '5d077dcec089d7b37e5f3c20eb51014dfbda91126bfdc3a73fbd6e53d6409a64',
    'admin/views/league/tmpl/edit.php': '6ba2c621b3dd98a35ba108d33e93199b299e9700d609f8d885712c223fcb33bb',
    'admin/views/match/tmpl/edit.php': '79cf37f75bd6e58aa3b09e170bc2b55af76174200cdeb27278a6d04a02c78226',
    'admin/views/match/tmpl/editreferees.php': '871f4137503c1d0111f1de6bc6b84354eb79fc4dbfa00bb92454071c3dff6689',
    'admin/views/matches/tmpl/default.php': '101fa4f085e0f8cb46f454f91ba5a2c5123b2508e16a8b6afc2fd4184d387a6f',
    'admin/views/player/tmpl/edit.php': '61ad33a294a71b0540df2fec0385748743120d68d925e79c7a688d2956c405cd',
    'admin/views/playground/tmpl/edit.php': 'bc5fced0640612a7f2f40a8511c319ea2fbdae251acc6b43321ad56d9e5476ca',
    'admin/views/position/tmpl/edit.php': 'f2b3ec4c7b418e9cbee84311ffe0ef5e5d072757edfeddc717c5fce5d298caf8',
    'admin/views/positions/tmpl/default.php': '0d57f3880f434bea961ef0b62a10e87d72676dde876d0d9a6b817941261e3d2c',
    'admin/views/predictiongames/tmpl/default.php': 'd6f8e852f023a211bc700ec294837d17878be5362c21ccddd27f82cddcbfc7b8',
    'admin/views/predictiongames/tmpl/default_data.php': 'a3cbeb5e6772aa74506afe98c97ef62c26556a996a34d18ef76f915dfe7fb005',
    'admin/views/predictiongroups/tmpl/default.php': 'ea7c985be13adcd38732a08244f43e940c33d86b5998a28fc077d4b3d10f029b',
    'admin/views/predictiongroups/tmpl/default_data.php': '4f50e9572710d2123d93cc0f5157a971afc3fce85682025152c521ae25752008',
    'admin/views/predictionmembers/tmpl/default.php': '05608c23def51166aafc49b5e01eb9c535731935929cfaaa5f9f83e2096676e7',
    'admin/views/predictionmembers/tmpl/default_data.php': '4826b6555bba3667777250929887ac0f7b8f509cd15d2094b9447907971b1f71',
    'admin/views/predictionmembers/tmpl/editlist.php': '75a706d5abf891970e54b12e687463c7237e62a0ae54327b4d19818ee4b7f4d0',
    'admin/views/predictionrounds/tmpl/default.php': '1c050c5d8df9ebece231b2f1408a453b5bb44fbd58d09001858f891bb5aebc7e',
    'admin/views/predictionrounds/tmpl/default_data.php': 'dcd469817f18e310f38d26534573b9a1344241ef9c7b3a6861f1fe2687f5ed9e',
    'admin/views/predictions/tmpl/default.php': 'ac7837a2365146f6b7038f5c79dd6127c356b7a87152dde604151b3d5f8ed546',
    'admin/views/predictiontemplate/tmpl/edit.php': '74d7a0f99dafe4299a0002cf3b529455328048c2d5a84ee1605bb335aaa85624',
    'admin/views/predictiontemplates/tmpl/default.php': 'db6623497621adec8ed1d8048380a5e97648160508052a8d86b43783d14ea7aa',
    'admin/views/predictiontemplates/tmpl/default_data.php': '56faab49db5ba34d0663070737be2c8566674811a29f51673ccd178285cb0a0b',
    'admin/views/projectpositions/tmpl/default.php': '008af19f051584388496eb3531477700ca93fee45a64f3fd49fb4e8f2f20c307',
    'admin/views/projectreferees/tmpl/default.php': '4e1abe6ca59b005b6888ede5ebe17b539c2ca794475c841e83c6830889d5dd5e',
    'admin/views/rosterposition/tmpl/edit.php': 'cd7a57a4d5d465064b4c07e2655be09b51bae953a92cbd00b246e5e394299191',
    'admin/views/rounds/tmpl/default_data.php': '1f7968241f9f390dfba2678c57ee6794ccef5847dcda39a07274a1d9ebdb1fee',
    'admin/views/smextxmleditor/tmpl/default.php': '5799658990b3eb2ba92ee23e3dd23a8cbf8a8a56d0981c72b83fc4a0a9b77592',
    'admin/views/smextxmleditors/tmpl/default.php': 'acbf767a2c42998590d1e2ad7a7680dcea603b5833208e0dda87f02299f3f999',
    'admin/views/smimageimports/tmpl/default.php': 'c3aa3c8eaf14949889d6de24c9ed6f57af78da78def5e920c6db9765543ed124',
    'admin/views/smquotes/tmpl/default.php': 'c973107cfafd80f896d595a26e149d31bc202568a4806c43738c4bee42659ebc',
    'admin/views/smquotestxt/tmpl/default.php': 'eaf48abe36b5c8211e9f42f3cad4451f51091d651d91c004bd7a5f2b476a1778',
    'admin/views/smquotetxt/tmpl/default.php': 'b8c7da8974e7ab09dbfd7f0aa0cc008e575ba2db796c185a08810d8d61b85824',
    'admin/views/specialextensions/tmpl/default.php': 'f889280e0c82d70a2465d526353a39731bcc72754726acf7a6ed30a644349d72',
    'admin/views/sportstypes/tmpl/default.php': '2eff3f9b151573882a389c5e8d39689adf8c2071f2d03fda7084cb657a1ac4e2',
    'admin/views/statistics/tmpl/default.php': 'ef47c24996dcff127807e8b3878b84b90088a3f6c22685cb6d1961e97f6a1b71',
    'admin/views/statistics/tmpl/default_data.php': '5d003dd6b7211cf463de5a8a2df4dd2215fb508836223d850399ce0691f58673',
    'admin/views/team/tmpl/edit.php': '6a5a7dfca767ec744a3d3674dfba1a2f94a89cd12a17613e5b20b0dcb35dc3db',
    'admin/views/teamplayers/tmpl/default.php': '5b97dc2ea53a5b5ae5eeb019ed7c86249743136ece3556d27bf23d287fc48cbb',
    'admin/views/template/tmpl/edit.php': 'e8cc9a6571df81ed9d5efefb1c9922f691bd55a1cec27230a2ba57afa230e8d6',
    'admin/views/templates/tmpl/default.php': 'ad40ed710acfc17dfbf0d5ec23db882b590f01cc36b3289870e0206fb03d52c9',
    'admin/views/templates/tmpl/default_data.php': '61d8f0275b992f119a6ac17caf83a00d1ac7dc47ad95c96b9116850b0e802ac0',
    'admin/views/treetonode/tmpl/edit.php': 'dd9c6c7062684c86e8ce1e314fce26ce2910ce13f8956a03ee40e74592079598',
    'admin/views/treetonodes/tmpl/default.php': '55cc245b59bac7ebf07bcd32b9a062ea6ef060876fd8d00ef66b93423cc99b7a',
    'admin/views/treetonodes/tmpl/default_data.php': 'ad8158688d63eb67f0584fd575a59a4356ba033057af8d0218d91488275ff29f',
    'admin/views/treetos/tmpl/default.php': '2b6ed468b5680379e0729420c29c135f649d4635e41cb3c0e6a6c6d8262f86b4',
    'admin/views/treetos/tmpl/default_data.php': '02cfa0e857a650645bdd5204428b1349aa5a33f8245e10d6c009bc8dbdb84ab6',
    'admin/views/update/tmpl/default.php': 'a96f98cd6197122f1e5e6ffb9b6c0ee8d62af09440a0016a381519c187046897',
    'admin/views/updates/tmpl/default.php': '30838129a78df20142e1e1c2c37cd94b1f9b5fa882ed704548ba41e8fae21e4b',
    'admin/views/updates/tmpl/default_data.php': '63024798da865a452f5aa34673bf060544438b883cd9d132a6a9b215a28c3d62',
    'admin/views/currentseasons/tmpl/default.php': 'fe192703a29011ecf8f19b3b490fb10f2265b9eb71b0954685457b4bf8203a2f',
    'admin/views/jlextcountries/tmpl/default.php': '0a41948b876ae3e144057963794d1e03bca6fa63171c94a3646bef0b32f135b3',
    'admin/views/jlextcountries/tmpl/default_data.php': '744b5a72d262a2c2f013298b50435982fb3cc36b9e82754a6fbc3023fe8442d1',
    'admin/views/match/tmpl/editlineup_players.php': 'e9d470d3700c2c1e9d77a0ba9462f19e2e9ec9527a6b3ead561e89701f5e72d4',
    'admin/views/match/tmpl/editlineup_staff.php': '02a836c1be9e3c5a89dc40971a0449e7f1dac8f7950f4b1c6cdc83655e24f3bb',
    'admin/views/players/tmpl/assignconfirm.php': '43ecd4982e9ef7d9fa565c1268201232b7ac13ba35c0e861314cafbde810e81b',
    'admin/views/players/tmpl/default.php': '7722d18824cdc43a9948ac680297405ab9f6a941554d5cfdf80f5cf91532fb30',
    'admin/views/players/tmpl/default_data.php': '1c789368903997b98152415658f003ea408cda95436f192be94ebea10e52103c',
    'admin/views/players/tmpl/players_upload.php': '4bfcf882cb7c7f5eb5a4aace61d9f03102d3841ab86305956eb19478ee49c1ea',
    'admin/views/projectteams/tmpl/changeteams.php': '82f522543d028a8c84b3f3aec0b5357a348e35d5772adb7198bdb45ca8a6369e',
    'admin/views/projectteams/tmpl/copy.php': '1402a31693cae5d1a4db2746d40f8aa33db014ce63e94ee6ad5d2e9e063c669b',
    'admin/views/projectteams/tmpl/default.php': '74a34e0207284234f6fd1f343bc74ed4510b67398f6e062bb7d15a2552ed1c39',
    'admin/views/projectteams/tmpl/default_persons.php': '27538b1870e2e1cae0c54bf903f206494a68f59adfd011c8db4110e6c36ec46f',
    'admin/views/projectteams/tmpl/default_teams.php': '2193eb15819e6789170310e76a574d898199a2d504e5b77b05b7a323f41434fb',
    'admin/views/projectteams/tmpl/editlist.php': '53cf257df9fe54290d923b5a86ff8f82b19e086a77193cb76bca17941da51158',
    'admin/views/rounds/tmpl/default.php': '9347abbd51b379541221045f046bd7da8aabc4e785648b98c2ea373569c10751',
    'admin/views/rounds/tmpl/massadd.php': '03faede911ad2fa9cc6a5e28bbd54884568daebbc34eb96f24e374ebb029c608',
    'admin/views/rounds/tmpl/populate.php': 'feabd6b70fc399b9eafbf5d6ef02f3f9e5aebe1ca4db7e16ab58b147d0d985c3',
}


# Previously packaged frontend forwarding layouts, now deleted from source.
SOURCE_RETIRED_SITE_LAYOUTS = {
    "site/views/allpersons/tmpl/default.php": "efed69bae8526e15d580f55a18168d2117162d6420afe34ddfb24f1beaf303c0",
    "site/views/allpersons/tmpl/default_items.php": "2a39f484f12e94d37899b0c4df2eefd59d65ca2344a6ddc8c86ab9db472b3eaf",
    "site/views/clubinfo/tmpl/default.php": "93dbf0d5f77be18b0a2ec71a9a1f251cd69f9b9bae54e3dea956e31ca5f650db",
    "site/views/playground/tmpl/default_teams.php": "7b7634a199cdb5b112e6c2bed482a25f6bf640aa1d005cc93bfe31858d8c513b",
    "site/views/ranking/tmpl/default.php": "02878f7127ee3ae38ae5a95ff7e729ccaf548bc24862768231c2134cad96ce67",
    "site/views/referee/tmpl/default_info.php": "1128c8d8cd89cb32e7e2848fe21b2cbc0b68edffb637001ee169fd5d144265c1",
    "site/views/rivals/tmpl/default_rivals.php": "0abe5407013d57b4424e8bbb11976c7988223cdf84b57c6ebbbcfadeb0d50d2c",
    "site/views/staff/tmpl/default_career.php": "574496c1f8cf7b6f04c3c0bc9eb57ddf5b9841baa877ae1148e8a22243e4e81c",
    "site/views/staff/tmpl/default_info.php": "66bff96b77e029df95e081d9ac8ff114c912e7ac4abfc7fe691ab51d71cd856f",
    "site/views/teaminfo/tmpl/default.php": "f8277de7a736aab7837d1fe2cff46c0ee3e1147a5534c1dca440bdedd2deaf83",
    "site/views/clubplan/tmpl/default.php": "fb6414f79f78609ed8145102c19a1a33a6f543fb23e0155e0db5a151638c9131",
    "site/views/clubplan/tmpl/default_datenav.php": "4c9d9da32351ee2924eb4bfb997351571c0476f46cc386b3996f0e2660df864d",
    "site/views/clubplan/tmpl/default_matches.php": "1bc79d3984a2b25966656971df79adb7f02805389ad9285f862491d179c7d7b1",
    "site/views/clubplan/tmpl/default_matches_sorted_by_date.php": "a435f719ea7338471b63029694917c348eba6951fc17e95da453f532bc0ef0ac",
    "site/views/player/tmpl/default.php": "657bd3797073876a77547be656fc3f5cf2bada17318ab50883c8c882ce7602f8",
    "site/views/player/tmpl/default_description.php": "594a8eda4260948bec42db6574cf21bf8e195cfcd58050f7ff1728172b512fd9",
    "site/views/player/tmpl/default_gameshistory.php": "f9df84b67c046f3b211e853945c1db3294dc488187c71ba42679326ec1c7c788",
    "site/views/player/tmpl/default_info.php": "eaf178a96f4de253c675131928bc80e30ebbdc338e0ebed97da5072a3ca9b00f",
    "site/views/player/tmpl/default_playercareer.php": "fb5ad86bb334778fa97aa2ffbd427f3cdf042fc9aaae37007ba2022357a2a1e8",
    "site/views/player/tmpl/default_playerstaffcareer.php": "cf90222e65c5d2b07a871d92f2cbf8c97763a5c1bf4423118c6e6302f19ef1ae",
    "site/views/player/tmpl/default_playerstats.php": "7ccd5bba85cb353acc35166e4504c3b865b70cd3e8bc28d843559ca73cb5d9a7",
    "site/views/player/tmpl/default_playfield.php": "c794c6673ec0cc56cf56b140322dfc81c463c0f2b1b366e4666d2b3aee85e8d5",
    "site/views/player/tmpl/default_status.php": "42603d1f52df52ad1bba8b76ffdb78c2a5065edc20c039f8bce105dc69f5b42b",
    "site/views/allprojects/tmpl/default.php": "97743c56be1ef21db7f51358280dc3497943df18a1dd7d4d412cc02d93cdd77c",
    "site/views/allprojects/tmpl/default_items.php": "c0541ab293880a679a9cc3a6085097efafb4c9a2da76c5b90e1bc7314d0c711f",
    "site/views/event/tmpl/default.php": "b88fbe0e94de7ee451a054a42ccaab770300e179e139cfed5f882def9bd3fc65",
    "site/views/rankingplayerbillard/tmpl/default.php": "f8b7bd3440531a5d11908b9c6d82cf1ff09e7c26556450f4f147ceb147b7d0d9",
    "site/views/teaminfo/tmpl/default_history.php": "89fa43e55b8e0a7360f4f5a054d78672b1556b164d79fb45f4c3af22ddddae53",
    "site/views/teamplan/tmpl/default.php": "d6111c29016ff18fb80aa0d9edc1e297d5c4174109d5ff647070da054edc9345",
    'site/views/about/tmpl/default.php': '595065de9ad4dbb76a977a13625275223d4c0397d210ea4cfd37fb6a5033c443',
    'site/views/allclubs/tmpl/default_items.php': 'cfa4ec9278139681ce9b553b4f63c22666bacd497211eec9ae96bf079e1afa0b',
    'site/views/allleagues/tmpl/default_items.php': 'ac9837f20e387ba75a21ac7e36af112d91a9d9aa1504f98fd643a9a06a9ae117',
    'site/views/allplaygrounds/tmpl/default_items.php': 'c0bc04a30e04a0519b6f60a1bc047f4413787ab276173730fb9a7d6b5d460316',
    'site/views/allteams/tmpl/default_items.php': 'a895e85a2396e2103d42f18146556cc7e6730c12ae076324f92c763a88604fac',
    'site/views/billardlivegames/tmpl/default.php': '72b8f12fbfa5245a2829454b62e6e1e857a8e1ba88daa991bd13f53e9f6e7a45',
    'site/views/clubinfo/tmpl/default_clubinfo.php': 'fb5e216d0414a28af4af02242c968ea016b22e21cc24940a6a0ee091fd5200de',
    'site/views/clubinfo/tmpl/default_fusion.php': '8d5888f2f2dac8982bf23bedc5863f5affc2a7217d936013253bdf6c0446579d',
    'site/views/clubinfo/tmpl/default_googlemap.php': 'cd78246253bf6d87453ba2860cebefb7a867f2a2b0222d7ec16d06e938474d3b',
    'site/views/clubinfo/tmpl/default_rssfeed-table.php': '0ce1f34f4581a043f35004fe138eb7df912dc980603c7e03292ea7f2565f7928',
    'site/views/clubinfo/tmpl/default_rssfeed.php': '674cba132264aea65620048f27f86c07c0411d82defe4dfdc9a7b0e2b513f673',
    'site/views/clubinfo/tmpl/default_rssfeed_4.php': 'f69d660d49f8d7d8298572511288daf0a3a3999aaed2e75b59ba42020d6e83ec',
    'site/views/clubinfo/tmpl/default_teams.php': '9e8087e830cf36066bb42739e8e5870c0f744836984034133c4b3fcc65036a93',
    'site/views/clubs/tmpl/default_clubs.php': 'b1bb75f0e5d6b6b9aef735d5f9e5171033d7d51dae611b4bf23d5476376e3b6f',
    'site/views/curve/tmpl/default_colorlegend.php': '8476b6046dc911f1a9245efcf03f5024406b77afa5c2aeeeb6c12d9b78323759',
    'site/views/curve/tmpl/default_curvejs.php': '2f821d1b0e4c2fe997a13d9a6e8ac9f32e6711e8a0681f46e5ee94245c9a58f4',
    'site/views/nextmatch/tmpl/default.php': '786d4d846cfb4442da951deff4d5689ba34a6f681b4b225c49df5b5d5a4bb097',
    'site/views/nextmatch/tmpl/default_alloverevents.php': 'c68d7a986e5c6b5f9b116e0dea667ec360cfc5429f037754cafc1bd2343a5100',
    'site/views/nextmatch/tmpl/default_allovereventsranking.php': 'ff4e26662bc9f32b37c48e3d58de61c43ceb2542929569f81c29f39dfd317b27',
    'site/views/nextmatch/tmpl/default_commentary.php': '1c867cff4b23945711b75d0fac060b4385d8563ff800d419cd1a9d1144222673',
    'site/views/nextmatch/tmpl/default_comments.php': 'e042b2bef331c3b9ee043eb7dc6ea387f50a3ffc9b820287a13a147dc51ee1ba',
    'site/views/nextmatch/tmpl/default_details.php': 'b99bedf5a0abc3f4fc0411cb1db1b42621ed0c85a1d2da2e9b3dd3c46dc6044e',
    'site/views/nextmatch/tmpl/default_history.php': '94fb757a37a18ff41ac26267fefee4cc6db58900c2c38e51f6cdcbccc480fb25',
    'site/views/nextmatch/tmpl/default_nextmatch.php': '43d9c7514661d0c63e99ded1329f12cd3a4e69388f39f3400e4f60aba99b0e96',
    'site/views/nextmatch/tmpl/default_preview.php': '682c3f16a54d6fdc8344c4d8e2db6e1f6af768bcdf9f51ff94ac9dfef3e931ff',
    'site/views/nextmatch/tmpl/default_previousx.php': '62f46bb8d509a11f461e30082598df16d922039aec7e60ad5ba54428dad8ae39',
    'site/views/nextmatch/tmpl/default_stats.php': '107077bc961f3a72a3c3b9ae9d7e086363124bafa45908f40b6023adb870b9f2',
    'site/views/playground/tmpl/default_picture.php': 'c2c02499213078f485f5b7529abaec08422ad553a4a27635dff2a6743848ebae',
    'site/views/playground/tmpl/default_played_matches.php': '9892ff02225dbdc18fcff24177dc48e014f42bc7e25964b97be7fbb0844eeb22',
    'site/views/playground/tmpl/default_playground.php': 'e4da4d000743b28870bf27a7879bae873c157fd6b48ccce3effd49d88df6d4cd',
    'site/views/referee/tmpl/default_career.php': '8ca62cd95d2c4c3878325efe0b77cdb0f2fc133b86081c92348f6264377d03ad',
    'site/views/referee/tmpl/default_description.php': '4bb10ede32285cb901090b6b6a4f89970e059e62c96e86d5a1b3588eda393638',
    'site/views/referee/tmpl/default_gameshistory.php': '13872e8ce9a423b88c8ebebe949d383edafda1a58656c910a79ed1a5a5ecf72f',
    'site/views/referees/tmpl/default_referees.php': 'c5a97d364a85d981efa1abd691521963c6235b24dc23c238a11ac9a966364091',
    'site/views/roster/tmpl/default_description.php': '819155902b758288964f0bd55f8a8a31dc37bb457e85ac499ad42a2b2fd695a4',
    'site/views/roster/tmpl/default_person_player.php': '0b4e471e7e31544d94785db4ed024114b71bc4cff2cfb50951d0111fb9322c83',
    'site/views/roster/tmpl/default_person_staff.php': '7ddfbb07abc9e2c1a471aba3e9ef1d6d2b6f1276250206c785ace453572de801',
    'site/views/roster/tmpl/default_picture.php': '9972413894564fa03f645743757d519d5b6a22f4169a2a0549b90de78f527f4e',
    'site/views/roster/tmpl/default_players_card.php': '2000d0a58d534338a24d1bf0a29fbe02918f0a9ad940dc6d7084e2407b379d4e',
    'site/views/roster/tmpl/default_players_johncage.php': '6e12b7700655ba309c4b9f4246f66a07d4c32bbc43cb95468bcbecfef5562082',
    'site/views/roster/tmpl/default_players_small_bore_rifle.php': '1747ef58958daef5274f8b038093fb5c2b0f3a553e51963606503b6233131488',
    'site/views/roster/tmpl/default_players_tabletennis.php': '57d9e8aa9d0cbcd58cbba67567fd4c23d134f39d145f632fe16217fa5d76a728',
    'site/views/roster/tmpl/default_staff.php': 'f1243a3fed371280408e9a673d9a9fe9845ec517068dd9dbf22b83b58b6ce0df',
    'site/views/roster/tmpl/default_staff_card.php': '31f06368a02cdb77060b44382d22ca0be5482fc7258189ab2eb708d2efa58ffe',
    'site/views/roster/tmpl/default_staff_johncage.php': '8f2b37a6e33bbd8377b67df5524f7d88813812fd56396775cd04d28bb584e5fe',
    'site/views/rosteralltime/tmpl/default.php': 'a4fb8748d05e5ab7c1975d8f8e9f6e93375d9b7214cd23def93fb28d4d7ea1b0',
    'site/views/rosteralltime/tmpl/default_players.php': 'ccec06cb12aef00690201606cbf269d54c380f2b77211cdbf36b39b4d13d6f31',
    'site/views/rosteralltime/tmpl/default_players_tab.php': '08f0a1344a507dfab9c355493716dfa5480e59eabcb95f240ac85cb756684d94',
    'site/views/staff/tmpl/default_careerstats.php': 'c521432e1f9c91fd29d0493f67f68eb0d70a6c055200626d5bba06700d497afb',
    'site/views/staff/tmpl/default_description.php': '63af380122875f8c06da85b52a98ac2be54c915626969b2aa68508da6701130f',
    'site/views/staff/tmpl/default_status.php': '782be6c406b592da1e564892e27660d2dad21e3626498e0700f714fe0d17e4e2',
    'site/views/stats/tmpl/default_attendance_stats.php': 'eae73498517ed7e0ed2bbe19d07c42b680400257e1c1d3ac8ea5ad8afb620d23',
    'site/views/stats/tmpl/default_flashchart.php': '6744e0ea15106b63f94fd0fbaed4da7f3f85861b2de6d355016cca1a144335a1',
    'site/views/stats/tmpl/default_goals_stats.php': '4ffe0cc51d7b2201e46823e39db136ee03015d23aec222471315ef8e3a6eba1e',
    'site/views/stats/tmpl/default_ranking.php': '71765f61ef735f3aab951a4b2ccb636a21fa72fbd4ad08718fd881ed176bada7',
    'site/views/teaminfo/tmpl/default_history_leagues.php': 'e39d04f9cb389109d3b27f38345b26daf99322e81e9558f0481d8c1e7ed3daa6',
    'site/views/teaminfo/tmpl/default_simple_league.php': '4342eb01225792a4738a8c231d840d7b41a319d793b7fd6bec752c0466d5e931',
    'site/views/teaminfo/tmpl/default_tournament.php': 'dcb3defbaa9078b7dcca3f9d814410bcac150a3487bd77bf2c89a9d728f3e228',
    'site/views/teamstats/tmpl/default_attendance_stats.php': 'f7a7edd49029d818550ed397b23a03115e2ff26b33aa33272cc5b20b9fd2d09c',
    'site/views/teamstats/tmpl/default_flashchart.php': '71c050e9e8b19bb5a658ec6dd07b8b47c41024eb95cdcb1c1af52c511ccb4f04',
    'site/views/teamstats/tmpl/default_homeaway_goals.php': '2270c66a71cb428cbe0fb6302e41eea4a16e90bea35288c2ac90edf333e681d2',
    'site/views/clubs/tmpl/default.php': 'f3cb718db7e39917b2b8edf0587086ea53ba58fc98c77bf9c146d951422693c7',
    'site/views/curve/tmpl/default.php': '09b7b60a4966fc359577dcb2f4a9600f1cef7390dd3414dca6afab26fbc5a66a',
    'site/views/editclub/tmpl/default.php': '087102472466d4eac1afb18ca321710a41b13f8581b94fb23ebdf9771e10e460',
    'site/views/editclub/tmpl/default_details.php': 'e1e0d5874318f863f8781f50c554b3f8d0d703b7e695d583030038184f45fdb8',
    'site/views/editclub/tmpl/default_extended.php': '6c714b25a429465fbe2acde87d7908a4e64e43bbb180197968b39564e5d668a1',
    'site/views/editclub/tmpl/default_picture.php': '432f41827812895aa42bee12ff35286b6e4af8e93f9e9ff6a2de8e0e0706e756',
    'site/views/editperson/tmpl/default.php': 'e4d063e9ca7d3cd0a6f03090cf10de1631892523d0733a490fb165e2e9b03940',
    'site/views/editprojectteam/tmpl/default.php': 'f82bb76e6c52abde05c8298bd8017f65ee1779305fb4e828331facedccea3932',
    'site/views/editteam/tmpl/default.php': '5045f8c2b22cb4a59abc513c5a6c152f6f777129320707ce5174f435a31df028',
    'site/views/eventsranking/tmpl/default.php': 'd102ecab0bfd0bc1d11964a5aa456f7d06481969cc39ec1ed222dd31ab47b4af',
    'site/views/hitlist/tmpl/default.php': '9c34131feaf08d3ca868faa6a7e49804600207c6afd294e6c4dd076db6ff33e2',
    'site/views/hitlist/tmpl/default_items.php': 'f7ac760a978a4d7f0304c72c7b167f05b8cc7262198d2603edbd75aacb777b50',
    'site/views/leaguechampionoverview/tmpl/default.php': 'b1f3fe2b2ff3560d96b48e778225d7277f595a6a1aa16beb78e2df08b3090a86',
    'site/views/playground/tmpl/default.php': '8be38ae728d0bb70be4e7f15e623311046f888df3188fe4a206f51f0ae64c04f',
    'site/views/playground/tmpl/default_description.php': '1247748d91dc2ab7b46141df4cbfe3f7f0c14471623bc201fbcd68986f87d6e8',
    'site/views/playground/tmpl/default_googlemap.php': '2154e94c68104f7b6ada48af7abfc73b01fd34507709c815fee625d8f1fb9efd',
    'site/views/playground/tmpl/default_googlemap_route.php': '4cd30912a4b817db167ffd2ab22e31b2f2278b1ddc2cbdfab76b81ce7c39850f',
    'site/views/playground/tmpl/default_matches.php': '72b70298b8abd24c33bbc43b5067a4ca02e4c3a0a6cc3735c41ea400623578b4',
    'site/views/predictionentry/tmpl/default.php': 'c7a73a5bdd10e4e17d1eb5c97fb46c318e9844bf5155edbdd6cb8f2bcf4c59be',
    'site/views/predictionranking/tmpl/default.php': '4c00e862d1d81851d4c137092a229b67d5068f9a3112949f5e05385fa432278a',
    'site/views/predictionresults/tmpl/default.php': '7fd46e35e2d2e91d278a24988d6d22bdc6de53a70b9726b01782e7163912992a',
    'site/views/predictionrules/tmpl/default.php': 'ab70ea1e50e3a48c40333f30d308b1bb4475f4c5603dfb6a4b5cb92d389b010a',
    'site/views/predictionusers/tmpl/default.php': 'dafbb4f5b8fa3c0780a37853e1c27c9076647e7819ebb568f480b896d46ac851',
    'site/views/referee/tmpl/default.php': 'f996ba5de90292610aaecc955130aef65780677f7e0b5defcbf864274913bf08',
    'site/views/referees/tmpl/default.php': '22b16ccb314fa24f5f8d5eb0ddf9a9759d50435406a19023a9848ac889b874b5',
    'site/views/results/tmpl/default.php': 'e88bca961e44aba6737f6f5c2333b3c65ab626568a64c3baac52e5950345ab9b',
    'site/views/rivals/tmpl/default.php': '7432e19f60ebbd0e8e079d50a656dd6631fbe98cc168373db41f99bea5a331ed',
    'site/views/staff/tmpl/default.php': '574340e15d0d5de99a9d9517555b987f2eceaee9c13af082b5fd6f9627267d70',
    'site/views/stats/tmpl/default.php': '11593f19f7211a2a131c6c8afcd8a6127c896c89e2683487854ddf52562b3540',
    'site/views/stats/tmpl/default_stats.php': '785b8634fd7285655ef2cebfc03d65599116e435b8d34f00e5a8f06dfb31d3f3',
    'site/views/statsranking/tmpl/default.php': '3ce366073fb3622ca167886702f701671885897ab3cc783e2a63fa80ef79308d',
    'site/views/statsrankingteams/tmpl/default.php': '79e574791daaf6ee33aff854a2de0427a077188b87da53b84d2ea9ecd027c8b3',
    'site/views/teaminfo/tmpl/default_divisions_league.php': 'df443e560e971c6c9cdbca310ad7dccc4d7ee3b8aaf9648dff41b187d293468e',
    'site/views/teaminfo/tmpl/default_friendly_matches.php': 'f9dea8e001168520a8887dd3eee8737982de139ba1f16198f6240a8ae2bac599',
    'site/views/teamstats/tmpl/default.php': 'fad1aedeec2eb804c92c6bb11773eae787c8af3f6635d147241cf0b25fc8926a',
    'site/views/teamstats/tmpl/default_stats.php': '9e5f85b0abdfa14db35b137ebc0b6577dec2798f38ebd7c123a53dab6dbdbe54',
    'site/views/teamstree/tmpl/default.php': '8072a85ab83bfe0698ed46e223ec629a5c4139f10f665fc3e8596dc8fe457118',
    'site/views/treetonode/tmpl/default.php': '4799c7250e85910e146170e67abe224e734a1f3294d7122e8cc66fe1cc8edb77',
    'site/views/allclubs/tmpl/default.php': '7403551c9180c98a7dddd1863eef802093e461459b27a71086827bc4620aa5d9',
    'site/views/allleagues/tmpl/default.php': '735f62754e675fd5bfe68ca1080ee7b8ece71db34c17ce800346e4e3224826c4',
    'site/views/allplaygrounds/tmpl/default.php': '2400d9d0815efcbe07cc7f544f1cb4033c6ee90ad5b754f446c0cdd789285005',
    'site/views/allprojectrounds/tmpl/default.php': '587bf7a2d83fd78fabcd20ff57cf3b0cf4be20c3c892e31bd2b63fa1eadebb52',
    'site/views/allprojectrounds/tmpl/default_results_all.php': 'b6e777244525811b160be069bde718a0267fd49209b8bd931c30371c9c3d7498',
    'site/views/allteams/tmpl/default.php': 'a5e040977064f9f9fded4d4c6a462ce855b5abb6bd3b4255b508a972df2bb402',
    'site/views/roster/tmpl/default.php': '5930048ec55ea1c7d8980b6c08b077d8347ee240ac4e4e45a454408d1ede35c6',
    'site/views/roster/tmpl/default_players.php': 'b9841eba1be1ef30e43d91264ce51a57d29d36ac894301b79629248e467f9278',
    'site/views/teaminfo/tmpl/default_description.php': '4a009df3d3e2818ec0360a31380ca33743c4dede652530ae029cfc29a4557338',
    'site/views/teaminfo/tmpl/default_teaminfo.php': '82d1629d7810b1d00ed46d7605a0d3b4427bcfe7f65bdf50f5c05e0d1c37de46',
    'site/views/teaminfo/tmpl/default_teamseasons.php': '773465b6cdb22b23872833f4f9094b4f54508b1e5a35dc6cfb7472d07eea9e17',
    'site/views/teaminfo/tmpl/default_training.php': '53470ff3cce0fe90a967aa0c176d635aeb83ff053548e2b80acb8070bf5f3d5d',
    'site/views/teams/tmpl/default.php': '00f2b3eb2f94c63242de5de4439a2e6aeaf26e775df88602b984d8561858ae80',
    'site/views/teams/tmpl/default_teams.php': 'afddc3df36080a7dd5182131a6bc7e39fadff1a4da5e58f9668b67de74e2dc94',
}


def legacy_layout_bridges(root, view, native_class, names, client='admin'):
    """Select reviewed forwarding layouts with no extra logic."""
    excluded = set()
    if client not in ("admin", "site"):
        raise ValueError("Invalid layout client")
    path_constant = "JPATH_ADMINISTRATOR" if client == "admin" else "JPATH_SITE"
    native_view = root / client / "src/View" / native_class / "HtmlView.php"
    if not native_view.is_file() or native_view.is_symlink():
        return excluded
    for name in names:
        relative = PurePosixPath(client) / "views" / view / "tmpl" / name
        source = root / relative
        target = root / client / "tmpl" / view / name
        if not target.is_file() or target.is_symlink():
            continue
        if not source.exists() and not source.is_symlink() and str(relative) in (SOURCE_RETIRED_ADMIN_LAYOUTS if client == "admin" else SOURCE_RETIRED_SITE_LAYOUTS):
            excluded.add(relative)
            continue
        if not source.is_file() or source.is_symlink():
            continue
        # Do not omit a bridge if it has acquired any additional PHP logic.
        try:
            code = source.read_text(encoding="utf-8")
        except UnicodeDecodeError:
            # Non-UTF-8 historical implementations are not exact forwarders.
            continue
        # Strip only a complete leading PHP docblock, not arbitrary lines
        # beginning with a comment marker or PHP opening tag.
        code, opening_tags = re.subn(r"\A<\?php[ \t]*\r?\n", "", code, count=1)
        if opening_tags != 1:
            continue
        code = re.sub(r"\A\s*/\*\*(?:(?!\*/)[\s\S])*\*/", "", code, count=1)
        statements = [line.strip() for line in code.splitlines() if line.strip()]
        expected = ["\\defined('_JEXEC') or die;",
                    "require " + path_constant + " . '/components/com_sportsmanagement/tmpl/" + view + "/"
                    + name + "';"]
        if statements == expected:
            excluded.add(relative)
    return excluded


# Exact hashes of reviewed MVC/table forwarders removed from source.
SOURCE_RETIRED_MVC_HASHES = {
    "admin/models/jlextdbbimport.php": "fc6c0d0e6ddb9fb9f38c8edd5bb3bed19e309b6760440234470dc86ab254fb27",
    "admin/models/jlextdfbnetplayerimport.php": "aecf8b418ecfb51df9ad4a95371791443d5175331d67733989c7b22a78fba297",
    "admin/models/jlextlmoimports.php": "10e8fafe54fa41bc30baf8938036135006c99033f4117f9fffa5c899030c6344",
    "admin/models/jlextprofleagimport.php": "1c0b9f0fbc10dd58163ecc8546bd260d6622334c1ca814ef834f1a46ab12e58c",
    "admin/models/jlextsisimport.php": "cba7bd4f4d1e1e4ab4610f68f97d2a3123731467cfd52bf3e541fc715b58e937",
    "admin/models/jlxmlexports.php": "e20d31b76f0512b45b20183a1a27d7ecee37fbe82a4de84822d962b04ff6cad5",
    "admin/models/joomleagueimport.php": "d49ccb75d3f70d3147be9934006a86dbe2b7ceb86a60e88b6f2f8fc5bf9daac0",
    "admin/models/joomleagueimports.php": "15deca92d69931af489724c200fd7a9dcb7c7029cb9ae597573c793fe9edd7d1",
    "admin/models/sportsmanagement.php": "eea809aa80e6bc282d9dfe316727aaed33f98515563ff229b7f375a7f4d7aba3",
    'admin/tables/matchsingle.php': 'c8e72ed05fa696859458f10179329486d35e89770570fb69ee3276acfb75a0dd',
    'admin/tables/sportsmanagement.php': '07ca5e01ae7d475c6245e88e443c7017b245eb7c03817bf7ec7df2aee1379a3b',
    'admin/tables/teamtrainingdata.php': 'd379bbd5e0b0945acecb0cc453acacddbc3a4063f3c86b4abad1818e4c99805a',
    'admin/tables/player.php': '4662f55258ea963803aa6c003e57d6fc922814201973b56ed00ebfc90d157e39',
    'admin/tables/jsmgcalendarimport.php': 'f74fa1c6a374dca5b7373cf3b301fff28d097ab21b163d4ab3cfc46dd9ebe2e6',
    'admin/controllers/databasetool.php': 'f18e8a23c04f0d4dbdcce1fe3eb424fc961caa640e309b01610324e49056082e',
    'admin/controllers/cpanel.php': '92dba9813ba7eed511d48c6f404deb76dc034dbeddfaa1bb05579d687a750b8c',
    'admin/controllers/season.php': 'b96f1e2993a64deba41e996e7529c50c3ac41de5e9394dafd2d5f5d3f4c8efa9',
    'admin/controllers/rounds.php': '73e44582b63a0fa408daa854d20756248e13d7980771280d493886d5689dc261',
    'admin/controllers/databasetools.php': 'c69879bf49ade2b6b7baddd6cf15aa453654afa0482027083599ef71ac757ba3',
    'admin/controllers/predictiongroup.php': '6336f36985f9503f8ddc4e41d34f415d810a2b6aba6d27364c87f7de7b0f033a',
    'admin/controllers/githubinstall.php': '8e8795cb288767144f3b36c264d0fbf9f4f5b703155c379565792a3f1619f154',
    'admin/controllers/projectteam.php': 'c88f14e790be3a28f3bc345b25b0f3ec6a75214d6682a806ee42fa2b63dcdf9d',
    'admin/controllers/projectteams.php': '00b514e92d7b926f46ec84b9b5efb37fb001e105b54d88d96c11434f9b395a2a',
    'admin/controllers/predictionmember.php': 'a9f310ca480bb26096b6577bdfa32dafe11da60b19e72ce60ea25b6e76e97a4d',
    'admin/controllers/predictionmembers.php': 'd4d1494305fb019461832a1b357c1ebc4f47f07651c79b868f4ff4e6b7e3c519',
    'admin/controllers/smextxmleditor.php': 'd092e2c991816f8c61347e328794bf62f5678e2abc79e9ca5b5f47bf6f0ac3ce',
    'admin/controllers/treetonode.php': '6437c0aa69cd0ffa042cbc83435e8f9d771c4e341f85cedb4b3a1582159b78e7',
    'admin/controllers/jlxmlexports.php': '9aabeea23036830803a44c47d4ab755bcee9f41ff9a78fd072d86008d7d667c1',
    'admin/controllers/jlextcountry.php': '21f983605bbd2f824dd3e71427f76adcac185be190744fdf5be8242872ad5fd2',
    'admin/controllers/jlextcountries.php': '4977c856d0defd916293d24b065013a6b0457906c50d1691dd0d1eb219ba42dd',
    "site/models/about.php": "fda5d8535fcfbaf039a2b8502c612ffd5357a76695ef96d884c9376d6ee7c460",
    "site/models/allclubs.php": "127d79e47d4cac5d51a9c87b152fa96e1425252740e0393e1363b4b4bda463eb",
    "site/models/allleagues.php": "80fb955427d65f5f7120e34cf2568381885788d13c17dcc20bbb5b701720715f",
    "site/models/allpersons.php": "430d2964b2875a7b0a4ab1befddbea25abd0dc8910e1aa9f626798378596c19f",
    "site/models/allplaygrounds.php": "0a640391f5f6e021b6cb26b37b25a7ede75fad0473f7e9173dcc6cb9706472af",
    "site/models/allprojectrounds.php": "c0cafc71604b12c055396d61651b7a17e9f39d81a5c258f32914db05b2cfaf42",
    "site/models/allprojects.php": "7cf836e6085198d4936e236844e468b5a2a91d6f56b7cbdd922f822d765a600f",
    "site/models/allteams.php": "32a330b44a868ba7387cfcc8ddcbb69bfcedea83b7ae538c74304da9977e2d36",
    "site/models/clubinfo.php": "d1030caef0bd7003efeb1c82963661ae202c535151b8ef0ba2b66be7ab0c760a",
    "site/models/clubplan.php": "6036da487869391bc00c714ea609a8dbcd98a4b61696fa317e85ed6430d4d7d9",
    "site/models/clubs.php": "3c72e5916450cd2f4ffc91a96e3672bb46c7480fcb8f928e9f3f1e89401ca6b8",
    "site/models/curve.php": "2879c3d18c51ae005fa18f6c23107597dd084a1d30ce4935437c508024985018",
    "site/models/event.php": "1f47ea0f59dda1b52cbdddd7f140809547cf872ef5a8e1bed0caba352080707b",
    "site/models/eventsranking.php": "8fe291e29001beb77f95fcd90de1fb2b1bd4ea596e7f714e74a4617b9b81d2e4",
    "site/models/hitlist.php": "a9d2724040b6aa12c67589fd79ab58e4ff818b193e119970fdb83170900b2831",
    "site/models/ical.php": "9a208f5fb7621c6399835f00a4d203b8b4c47e3eb48c480dc2229cefc9778541",
    "site/models/jsonfeed.php": "a29636fa04f509ffe30bc67994b515bdd73c7c2d78ee548d981826555ee6112e",
    "site/models/matrix.php": "b262296c2d445466331519ea08b8d2df9dd8bdb4d5853df337f338fc58698b05",
    "site/models/person.php": "5e8c8e0d7dd9054a77c41316dae57dc6aba71080aa910d9ebab345dd7d1d6396",
    "site/models/playground.php": "533ad993cc8e41acf75531ba654571bedd01b45168436e2dfef439b3b1d30c18",
    "site/models/predictionentry.php": "6eafbeb94ccb1331ada1b3b76af3c49553da225db3fa31380980b452d2748bbc",
    "site/models/predictionusers.php": "8eca64d06ba6c57d567cd2f8287e877601b5d1dc010abcce66400c8d29bbf3fb",
    "site/models/rankingalltime.php": "0957e1544a1f5e36a54d219c59744962527cf72366e6f60b26e78d3a23a998a8",
    "site/models/referee.php": "e8de81a52d3047f3b277aecb3ae29b10292b0eab79e1692979460844d2adfcbb",
    "site/models/roster.php": "e63a0c81228924197bc1467aeea039ab66a208d0483f2fc69f6d68b9c19b61a1",
    "site/models/scoresheet.php": "c95b75c75440837f2524dec9bf759a76eb05d326a11c59b4c3f48eec18ed39cb",
    "site/models/staff.php": "4a22a1d8592b425c04ae87bd5cfdfebdeccf1954deb0492a5b8f92db4e141e9b",
    "site/models/stats.php": "4a0ed3c9011333a92cae4dbd93996c86d8f350dc15f997549a2d5a54f4d98fb2",
    "site/models/teams.php": "540011321b48f383ee4ec9f92eded2ec7d1fe0f0beb94186e8300d757cdb4d90",
    "admin/models/cpanel.php": "85d563bb3d961a63abeff1ffc5db99de32f2f1ecb18dedc2771aeb16ba8ab246",
    "admin/models/imagehandler.php": "4a06a2c24d6cbf3b51a1b6634e51eb8515b314941ab4466b8fe9d35ef68546e6",
    "admin/models/jlxmlimport.php": "f14dc3cd46fb803f95d3f62a7807256bf4899faa6735bb8d46c0233985b1cf0e",
    "admin/models/jsmgcalendar.php": "4eaed3ae9266ff44303f1408a6703dfc1d6ec061cfeeeb96e3b8dec1ce340378",
    "admin/models/player.php": "7ec1b79803842df609cd9fe39c7e7f823044100e6e92cc217d68969a63a37ab5",
    "admin/models/predictionproject.php": "a633b5471be43a07087ef8f4fbf3c91930ee59ac8cf3ceaf88c4fa6b148d666d",
    "admin/models/predictionround.php": "ded2daafda1c1a29792d08c7d5e7d12ff7f0f7181bbbc49f91e19086ffae0b99",
    "admin/models/predictiontemplate.php": "2dd58e609b7d6fdc2403a6a410f420cca9182b5240e10e291f86d0bd9e189fd9",
    "admin/models/projectteam.php": "01ffaba098ec0fa6393d90b163bf652f646d5519ce5f32b8269eace0420fc03d",
    "admin/models/projectteams.php": "70488be083a14091f4a5555149d1a7bf8cfa5249e7f336cf80a24c8758baa7ab",
    "admin/models/round.php": "f4cdd8409bb916e7938f574aebf962bfa27209e9734f5792750f41433bb52728",
    "admin/models/rounds.php": "8cdc703738bb54602a38483c3b814f5e6bd32595ae91e4caf8c4162d91ed71fc",
    "admin/models/seasons.php": "057a8f80886b918edd1b265d6b5f3fcd5e98b35fb49d773da4a68bf8140c29e7",
    "admin/models/currentseasons.php": "907c21198c3e1ffc20516363d86e42d8a77ca5a37542df23c8f495383150d00d",
    "admin/models/databasetools.php": "8d7ff10db18a616bb33d67535e2f0ca51c5629aee9df8c9ff77e32be0153893e",
    "admin/models/github.php": "aaa1f3ad4f0216100736418c7de776a6346153979f707b5bb2565c9800b79a1e",
    "admin/models/githubinstall.php": "06bb5520b9f704f06a855ae2720f0caa0142411a0a5720a953682cf5a578e70b",
    "admin/models/imagelist.php": "63ba09bfbb83f06444182cfaaf62fd0c39c98f53e5e42589872ec59afa351aea",
    "admin/models/installhelper.php": "38e80d943e9c8519cd7a5864e7a41bb7cc886ecf5f3fc1a96e3f656624545722",
    "admin/models/predictiongames.php": "b5aad719ecceb5680637b1574f5473040e248c78ac32219024c471678ecaf428",
    "admin/models/predictiongroup.php": "d7433dcd3384da8a63819f58ec87e128d3341ab11cf223cfa164f457fd138e6e",
    "admin/models/seasonteam.php": "a76508748dddf155dc9c9e4ec71c2237e0b54579d22f13f37bb1ec5dc25f60ff",
    "admin/models/smextxmleditor.php": "64f484abb68afba3c25766e67bd108e653551fff56e684db6e58a187d7407123",
    "admin/models/teamplayer.php": "78634d2fe754612b79fd976ff25414b0fa789beea2953b8b76f7529cda8e3ab9",
    "admin/models/teamplayers.php": "0e6ca145b494db9e9a4d5cf77724ae11881c6b801f02909e087f22fb2ebcd2ce",
    "admin/models/teamstaff.php": "673648414424285c47f1ca011e67ec4ee16f8f834a691450b50f24e220975b71",
    "admin/models/club.php": "926d9f40634e9b6c904d477c748740721073ca6202b7481ba38c1c11245dcace",
    "admin/models/league.php": "fd5bf9f7db4145826b8fd4161bc63807fa812870bd24fe462ebfe167c2446e2b",
    "admin/models/playground.php": "c678aea37e5d5d1a3529f211f7f7589777d8f8f7cace152b7fe4fca3b9a4bfe4",
    "admin/models/position.php": "073677ca8274b96f604749e279d0a3bc1e965436673dc9d19bf2668245466ef3",
    "admin/models/projectposition.php": "55e1b3eb165183ee3051d3f717c0599ac709b5e97daae04d81fe86cc90171bb1",
    "admin/models/projectpositions.php": "5a97153688481a798a444e1e00d4803650929e0dce63fc87a9a2b1ce545b334b",
    "admin/models/rosterposition.php": "a682d93463ebb2fb1f06114d4c848c8a74c7c9f80441ce7d5fce066a63fc22a1",
    "admin/models/season.php": "74dd11bf3a721ab472cff659073b1a31a1ac5ca06185c8d29dbebf467691dfdd",
    "admin/models/smquote.php": "a6c604d0336cad72f49e53ae0ac36c6eb96e86b3872b145a6615e115549890b1",
    "admin/models/smquotes.php": "04274a78c53b990ad9b19ae58cfb1c6af4697feefd3c6e262c196f79d3290814",
    "admin/models/sportstype.php": "70037f0376b788de770aba336d6310517155188270247aa6c46a4654af2f05a1",
    "admin/models/statistic.php": "ee368f1cf0c36a177e6f0a0d30bcc968af90798362a204a1cfe84e0fb65bf9d5",
    "admin/models/team.php": "edb3d0ee11b4ab4d81d8784b066805a2de351b62b29fe4d246adce5b84438627",
    "admin/models/template.php": "0e296bb2264ae6c13f80f946b899fe81a6c0e497e86831fcfd05964f50e173c0",
    "admin/models/treeto.php": "1e4596d23889948e0f34115b1eec348ac584dcf341d73ed581adc195082023c1",
    "admin/models/agegroup.php": "460c1a1738afff6bd042636a561cf87ea82e397a3ce57f5c7e411abacd1d6e15",
    "admin/models/agegroups.php": "2c400f5a710a7c7cb30f218c03a8aed68cc55cc27654f22286d5d8de5b5d94c7",
    "admin/models/clubname.php": "7ca5dafa4fc0e0b459b9a0c85b4ba714ef27e843cd693dbdd2a99e11f14ed586",
    "admin/models/clubnames.php": "d825fa4023e53c0a56e3de131d47bfbac4e17841d8d881541e2db4e7565ad699",
    "admin/models/clubs.php": "a22df4ce0f56147d82e06e2b01cbb9733a96a6b4d7011ea0470c4100c3e2f144",
    "admin/models/division.php": "79eee58cd3120640567813661bfffec5c232a52a14ef6f02f62793cef7abbbd4",
    "admin/models/divisions.php": "7005a60f29ac91c0210edf6324cf4f2b176f9f5e98ae0b305b693bec2db6d12b",
    "admin/models/eventtype.php": "8a96efe3198c4a81750a39fda2fa052b3505aaad970ec1d5a78a1a1c1285baa6",
    "admin/models/eventtypes.php": "942c363308dc63f552f3b55bc0847d2217faa74780ede430bec914475cdb0d8e",
    "admin/models/extrafield.php": "9d22bcb2dd546f0d9da593bfe0b653662668b27e9fb6964e23832f958341b220",
    "admin/models/extrafields.php": "8eb884332fd292227cfc9f20bb8a355832d7aaaa87ab4f77beb716dae95cec6d",
    "admin/models/jlextassociation.php": "42c1cf5904268a1ac16f031137810fef5795ba94eeece6d0dc3c948635477389",
    "admin/models/jlextassociations.php": "ddfd9c371333bfd6f2a9c33fb167d2c6813eaa6893937cc07511cb1e618ffcd1",
    "admin/models/jlextcountries.php": "59b87fc07c6718c5cb19191fd38bc0c142b0d4a655efd7654de17323749dd3d7",
    "admin/models/jlextcountry.php": "d47ea49601eb92c1e5fa477d97e009665463541c952c340187493daacc746025",
    "admin/models/jlextfederation.php": "21cbfc2d0e7962f3c16c83d71f40c222dc41f34e373a218222c61f6e1f1b5d0e",
    "admin/tables/agegroup.php": "29e30733a1b9a4ed2abacfbeecbb0e24c82131e0d28a2160f731469f14f257d3",
    "admin/tables/club.php": "45319da28e627ee772fbb64c5979470cdbbbd8f52e3c6970d5f4bf4a6619499e",
    "admin/tables/clubname.php": "f1ba649a46212e5bbe849c400d2fe6f8d36489132819321e92fe98854eccb272",
    "admin/tables/division.php": "6002324377963dde41ef367fbe45c62994ddd5c113a64738f9103a7899a2e14e",
    "admin/tables/eventtype.php": "b6ca072c7407bc583ad092fe0dafb15c0c625c812951f1d2ff1425fe9ed1f88c",
    "admin/tables/jsmgcalendar.php": "65e0011c7c7edb273fa24e9e1a156544c0325a8a194510eba65d5c03560e3691",
    "admin/tables/jsmgcalendarcomment.php": "8cbb30d8a6cd121a9693a0de70c28372c1ee159225c385289ff6e355d130a676",
    "admin/tables/league.php": "8d2ef91413fb5ef481c7c57663d19ca3b83a6c548d3670bbc3f1203f9f1b9e97",
    "admin/tables/match.php": "89aa3494217535d4102467681bf5e77ad059eef5f0df52e99822cbbc82509aeb",
    "admin/tables/playground.php": "465f163e6f02bbfb870cf3efdb12bd271aaf31aec53c08acad8dbe408db9a718",
    "admin/tables/predictionadmin.php": "c337564108030893b6022a40ce5d97a28177732f09172a71947277d197cc94e4",
    "admin/tables/predictionmember.php": "1133b1c8a84e6939671ed2531469f7737965c8c463c4e528f33d15cc9d31473a",
    "admin/tables/predictionproject.php": "ddbbc1edbdaa0f139bc695a022af6f79c1283624d208c6c22ce0570586361cb4",
    "admin/tables/predictionresult.php": "391b5b172f73a2c25429f84b30903c36e011c4b36d6e4dd5b7b42558cc9521d6",
    "admin/tables/project.php": "5c552c89409fa09d3be44ebea68de1eb53d8ba5e565033f0c3c03ed65a95fd8d",
    "admin/tables/projectteam.php": "c519a4dcc55078dcb1b93efbbf60bf2532adb5c16f255faa4efb8bcc70e13dc2",
    "admin/tables/round.php": "6201e676fddb7feb7120d37d202f000e959f3f711a791f2ebb9d53eeec9e9338",
    "admin/tables/season.php": "82bf6134becd2118bd5491a1eb57b6914297fc5fe387d8fcd87bb3d560ef77e9",
    "admin/tables/seasonperson.php": "d0399f26556588d99d3537835e71be2963ddddae8ba5cfa1ebc2f1985429569b",
    "admin/tables/seasonteamperson.php": "86dfb0a2fe123102b285afd9f26cc5cfa5eb4f1f9dcc3f692393c759b9d5d2e2",
    "admin/tables/team.php": "07eeb1f7681be8aedc910b666dffc593bbdf4535fdb15544933bc634f8fac3ea",
    "admin/tables/treeto.php": "c700888894434cb5f303f9080e89f9aee313c57143b79c20bb748d8045c925df",
    "site/controllers/editmatch.php": "8b0002031d3bf5b34a587257b31f02898a777854c39c406af3f86c0d82885ea0",
    "site/controllers/eventsranking.php": "705e0c0d2169c253eee74f24eee98ac85322b2bfae4b9975053c8a76723616ea",
    "site/controllers/jlxmlexports.php": "2bf8ff6117ea13031a4c8854ab0759385d41bdb84c4faa49d50590e1e9e70c2f",
    "site/controllers/predictionranking.php": "3f3d6c7ad4bfeb04d863b1c40b4c5380752cf78db0ab50831d5f802ccaf64071",
    "site/controllers/results.php": "2593da8ee6fe29c43f384fa8158b80f1e818aa62c71713d6fc19883d5de13d95",
    "site/controllers/treetonode.php": "39ad336276c34f2774500d3036c568b69de3813369e0600ea0f61e027df395ce",
    "site/controllers/uefawertung.php": "7d6699cf72a8ac353edc62e661dad563f064adc4c10acd2569d9adcca6dcea12",
    "site/controllers/updsportsmanagement.php": "f68016029a46951b62a7f24c49be078b860f04b7bd1b029d0c6c2c067f9d79ea",
    "site/controllers/allpersons.php": "1a23b9f473f0bc1426b3403a2428e1ec06b0515d9b34ac6c76baff23c43c3cd9",
    "site/controllers/editperson.php": "49efbbf3b89474081349e167f3bfd4324c0142d6ecadf94b39889a39217262d9",
    "site/controllers/imagehandler.php": "195db5c4baf971e9bad4aa886c18958f85012c863ba7e716a1373a86ab6e2a8d",
    "site/controllers/predictionentry.php": "cda797a1299f9bb58da7eebcbdc69c47931f1b40ccd2363f2e726b9f1474810f",
    "site/controllers/predictiongame.php": "d3a05d6aee50e5bdc2a54638468455c6904d952e95de1b72c45ef348923cdd19",
    "site/controllers/predictionresults.php": "6674612cf520fc0db13c9fd4d9090a3dfd7972a571e5a7c0d761a67d1278dfea",
    "site/controllers/predictionuser.php": "45e9b9df0ce638db31870127cd28401ab6fdbcc0479464c00108ef3269bb9268",
    "site/controllers/predictionusers.php": "abd0f42fe8c2bb09d3b7e4e93ef2472a382372268f0524f08bcdc468afc564fb",
    "admin/controllers/update.php": "fc984ee4ae3c7ae674124a5c47f24f823ca534ab387f301b940d725104c24ddb",
    "site/models/predictionranking.php": "8a79f244cf9c1e929ef572358d5428f0fb3a7fdf4a5ff0d669c5b396b21c251b",
    "admin/models/predictionmember.php": "76f9ed4438ade01f0138e4c079b00b1b569e3e7e7bdca240a5f53d2989b33850",
    "admin/models/trainingdata.php": "32dd031957d53f15f7f4b9e9763f7cafcb5ebeca8f600ac5d8c2d89c2f8ae50a",
    "admin/models/trainingsdata.php": "20c0847a81ee6f3a9a39ce1e9c0d5d4a6c801fcebd05790e455aa3154cd9c0be",
    "site/models/jltournamenttree.php": "88fa44efa7120e9278878470654d4d9ad1d4d56a469ba59d5c1e1a22289b9774",
    "site/models/leaguechampionoverview.php": "166c3fa2185882604c51b5784413f6e514037f89d1f65eeb34f7e460eda040d0",
    "admin/models/projectreferees.php": "1f640c43a40981a81d9d3fa10cdda46868dbde8887cf19d2212061f6989be118",
    "admin/models/predictionmembers.php": "e05619f1ed60b88fe63cab8e578de0750ef97217facc459b8e2012a728591af9",
    "admin/models/projectreferee.php": "805b258584ec734f2d7400eabc61ba171d0a91816ab27d55b76371243da749a8",
    "admin/models/templates.php": "eaa0dc273ef4cb80e1725abcc6407cef9bcac5ab17e3a8968d688b95c58a7c49",
    "site/models/nextmatch.php": "170586d4438f3b1bb00f3ed74a88b9a436baed10e9e380ce8a22b2a8c6ed4394",
    "site/models/predictionrules.php": "1a1fa51a6748103ecca2dd76963199bc23c698c349cfaef496b3d14b05be268e",
    "admin/controllers/github.php": "a4c5e0be1cf8592a2ac2f1cdd38dac7bf7998f1648a22da384c6c9b131323985",
    'admin/controllers/clubs.php': '9bd250013296915f8eac5cc6b3ed044147bd2fc39fa26a7b6d2a9e69566050b2',
    'admin/controllers/currentseason.php': 'bafc625e62628e2575f3e1e56bf1a18b32427cad924e09a17ae6ecd0340bc8e2',
    'admin/controllers/imagehandler.php': '402c2d5e479ce4436a27ffe3f41ab5aab3e46c414ce8e92613531a614854baa9',
    'admin/controllers/jlextindividualsport.php': '23afcad78b7f88898f0fdf7376de61ba1d219eb11aafcc0b5638880ea18c78f9',
    'admin/controllers/jlextindividualsportes.php': '0579bf160c027102deddf571c17a55fcc39a68653ce7a8c989844e1b41012087',
    'admin/controllers/jlxmlimport.php': '2def3779e86483db8d863e94d83d1ab694c3253ecbf67400a33c9fccd51fc354',
    'admin/controllers/joomleagueimport.php': '85e38b5a7597223a0017edc8677d61052276ee78ad157fef63eb76f7ff26cbc0',
    'admin/controllers/joomleagueimports.php': 'c5679bd8a0b76960c46091d2eb8bbafab331e29f6302af0ad0444f59ef058d7b',
    'admin/controllers/jsmgcalendar.php': 'e5b23ccf291ee3789e41b0f133231750e108f5e1197937f0430a3db8c4d6d8e3',
    'admin/controllers/jsmgcalendarimport.php': 'acb54658a45a86ed28a644e603b3b4fe4ce26a248c3917c1efce77e216818ad4',
    'admin/controllers/predictionproject.php': 'e9dec582e271c75cec7da0edda571fcd461c8a4b96a4b7b2183b3148c97553bd',
    'admin/controllers/predictionround.php': '5364c788ac9226ffebedda35eaa03339425e056c6504c1a64eed83eb422b8fa7',
    'admin/controllers/predictiontemplate.php': '736842dbab137e80b1a784b408034a507e7bf71aeb8fb80100ec083d8351d805',
    'admin/controllers/predictiontemplates.php': '8e7525b0b0c58cb8cd6c33cbd0b4949bba8919d3b077183305e43c16e033798c',
    'admin/controllers/smimageimports.php': 'd327d33747c3628a0a973243633981b907a6b7d377fc1727122f9b9bc7e0a1f5',
    'admin/controllers/smquotetxt.php': 'bc06ada35abcfd910c5e71d03eca89ee158414e4be4367e8294a788d323cc89d',
    'admin/controllers/team.php': '0fd233395c6723ca29140800e4dc397b6b628a4de9bf32d663520c1d520c443c',
    'admin/controllers/teamtrainingsdata.php': 'db9eb338401af00fb98026c3c3b44e5759f95168e951a65ade99b819e010c4d5',
    'admin/controllers/teamtrainingsdatas.php': '0fb02c0a2d7b331227d482988ba7de58756f486588f2081345a9ef1ba9ec6f4d',
    'admin/controllers/transifex.php': '20543eab79488861244ef6a60c4e3ee478e737b96472b4108fed7646a9acd194',
    'admin/controllers/treetomatch.php': '936f3814758dfc3dcd09f7785b5b79b36aa563eb85a473a153eb944e25004930',
    'admin/models/jlextindividualsportes.php': '7e293255536ccc3b16c92cb97832145d432d4cf875569b09aa58e4ddf7d0cba3',
    'admin/models/jsmgcalendarimport.php': '02f8c8a2c836806958aaf4eed45becc4b978de53dcf6f628976dd06e848bbe7f',
    'admin/models/matchevent.php': 'df19d8911c93f431f13ffe4ab0b15f91b2172150a594d3585ae83710c526f664',
    'admin/models/matchplayer.php': 'fc52a3cde636bc06b7ec417b840615a848c1de38dfa050ca3368363e77c8a2c3',
    'admin/models/matchreferee.php': 'fbe0f1e38d26395cc68566920ef4a7ba312d5e75f114572b7448eef7e88e64e2',
    'admin/models/matchstaff.php': '2e9ff376bf84f9451d77a3a4c3f87ddc61e4a56f2e85c587bda96cb16bdf6cc3',
    'admin/models/matchstaffstatistic.php': 'f91b8b959382bb18bdc84cb3a332dad54817625f3e85adeb629136f692644f57',
    'admin/models/matchstatistic.php': '4d08825e97860beba235203f7c39b5b53443e4c4c92ca123dea0af847dcd9265',
    'admin/models/positioneventtype.php': 'c0cc85c20abec9af7cfb57737a0cd6aaa83fba70a84ce516bdc67704ba3f26d8',
    'admin/models/positionstatistic.php': 'c5e1982c10b86873b7f8231426bca24a60a592818958a1191e82c33a53f6afbd',
    'admin/models/quickadd.php': 'b6f7b1d91f1493bd469f3a10b88a38084b6074ce008286a656a82a24ccbce1cd',
    'admin/models/seasonperson.php': '667c4abaf98089267280dc6d46e3af7ed04c69e0c529cae553d9e21f79695bee',
    'admin/models/seasonteamperson.php': '6941c680547698a5168235380e32746aec92a5959eaebc117ae97f0b54fbde50',
    'admin/models/smextxmleditors.php': 'f19d19c01b6aa6a9eb888c7ddddec5062ba6ab99511b4fca8e33acbca4dda3d0',
    'admin/models/specialextensions.php': '69ba7dd5b2a1c29cc8e03555455f06c808a2efde4e5c3d4ad400055e595c18eb',
    'admin/models/statistics.php': 'caff420a885f8d0ca7df10908a7c4640b877fda5b7131d2ce6bb4faab5791620',
    'admin/models/teamstaffs.php': 'bacea1c0c3f7b32309dca8ce5ee92d2d8aac4c096cd1f3c1217d364d2a5d094e',
    'admin/models/updates.php': '0ec1a6105d8fced49b21de7341d4b59d702e30fca5718c66e4516e9cc7749121',
    'site/models/tournamentbracket.php': 'f3efe8dd85bdb884317f83498b690ab9dc82864dc8dcaaf77aa99d86edaf3e73',
    'admin/models/jsmgcalendars.php': '283b72db305d0455016abae1cbc6432e0e0fb40312acaab708f5506b7ac09905',
    'admin/models/players.php': '7e9182e70c232fc1ba4846bdee91a7fd3bb9847394825ceada0882170e889f6d',
    'admin/models/playgrounds.php': 'e1ac3637206f4f293d97c498f066f6442e269f11f2404b369ce37460792348b2',
    'admin/models/positions.php': 'ceed696e240da2a890cc20b488dfe4146baedf9a1f18acb9050edb5f27557497',
    'admin/models/predictiongame.php': '29c60ac210e5ecac945dcefbc123b6a38db110d50d461e7b55d3a4110b872ca7',
    'admin/models/predictiongroups.php': '14cb515bc4ed1a1a3ad678b3620df3b28019bfeecd06a624e1478d04e943d64e',
    'admin/models/predictiontemplates.php': '3b535ac7e72d0e284dd34ff2ba874057dd3312b95abf1bca51e9f8975865c06b',
    'admin/models/rosterpositions.php': '1abcd526d1e863877ab24a07821369e5773a89e73a405aae57d31c2ea22f716f',
    'admin/models/smimageimport.php': 'bf2e566f47d06cb0b520250ef045cf010d9c3014f55041a11fbf0e72b1be6e44',
    'admin/models/smimageimports.php': '2d6ebd6a68e078b9d9453609104f33134a2b0833a220774e8a76a5114c22c5f9',
    'admin/models/sportstypes.php': 'ce03b2469c3b278ee4a12192fe93bb79ff117b70683a5ee23bc964f42e3a909e',
    'admin/models/teams.php': '2da97646f5c4f233fa9f5c6da43f3ab601edbe86ee8c961b59bd513e18234d8f',
    'admin/models/treetos.php': '738fc4df3c8b24a48580516442b8d9bd0ab00a2bd3f1819aa3db7e8c73adbf51',
    'site/models/predictionresults.php': 'e34c8cbf893c0a5ef5f1a28e4429f9804f87809fc63984fe3bf689deb1a8c243',
    'site/models/predictionuser.php': 'acdce6579a426b4d27c7f07417e36d36500e640c295ec221400200d76cec5261',
    'site/models/resultsranking.php': 'd99dacf6124bc4e27e063238df5d694974bdb8488107366b45386075f37a0df2',
    'site/models/rosteralltime.php': '4e6d0f33d030c902fc48cf426547bbbb022299d138025be71e290ad4cc1f4c1e',
    'site/models/sishandball.php': 'b5f210772dce0300be814a0635c499cc15d016e29d5fc71277ce69a44d834bf0',
    'site/models/teamplan.php': '6f8f17037e087951cf7c324850af6ebf14832d783e4733f04abf0626c8897b90',
    'site/models/updsportsmanagement.php': 'caea2d7df5a2231c2d0129f0d250acfcd5f22270fde6aa1fe56a2904133dacae',
    'admin/controllers/extrafield.php': 'd816075428ecd9f00741f8fd1c39398238cde5706ac3a7d719280656e92aa26c',
    'admin/controllers/extrafields.php': 'e4e3e6aeb5630b29754dc69193cea26f0b1e5b41bd63efe048c7fd4196d56413',
    'admin/controllers/jlextassociation.php': '14b22db9a37593539b4092c4e3b786a05295c0cf5bc0e5b110e04d575f5462da',
    'admin/controllers/jlextassociations.php': '06d0f076565d567e8412a8a96d92954a82b0cf9f0856ce9a287f4694f1b71733',
    'admin/controllers/jlextfederation.php': '5149a3fedc02f785492a407e60bd0c316fea2a0805f02a476192b9acd1c8ccbb',
    'admin/controllers/jlextfederations.php': 'e4ee5a659b522028eb20a36b5042405d7a2966bab65848520e4889a5507d09ec',
    'admin/controllers/jsmgcalendars.php': '36f2f13a469ca1746af842c2b02d83a64e31a34b9dfdd9371b44cdbd4812ee17',
    'admin/controllers/player.php': 'f8d7c2b9aa477670bd22e61b7fe9ffe942b1d86cdd640381fc9cee3011314771',
    'admin/controllers/players.php': 'bfad38e73dbf48379cb8db271f16e993a07085a11d758e8f0c270916f3f8ae0c',
    'admin/controllers/playground.php': 'bd7da4f19269661125bf483268664407adb6334678e68368dbc228371390c453',
    'admin/controllers/playgrounds.php': 'a4232da6ed45d3e02c44b037b59b3781a614c9d2ddce566f53abe765ce337980',
    'admin/controllers/predictiongame.php': '3b88d05d1df21c48e3f0a69289a6dace4fecf09994530139a8fe527270d1421d',
    'admin/controllers/predictiongames.php': 'ef57f6e8f3d3af9ac8454ddfdd5b02da592b3c9fcb7ff719a70d7310eb7e02b1',
    'admin/controllers/predictiongroups.php': '74ecd057a83098635bc5cecff1b05db9c862883072a65ab80ea92db8102c2ba0',
    'admin/controllers/predictionrounds.php': 'c7a82faf44ef2125e7f1ffee8eb62ce4ed5f2a7e28c42ba69e3effbd630d3521',
    'admin/controllers/projectposition.php': '6f77fcfbc132833fe88563c438b058067300a18a14685faa1df752831c584e1c',
    'admin/controllers/projectpositions.php': '86ce509887fc3ad329b4ae0836a28ebac38eaf3890319c5d0ba32366897865b5',
    'admin/controllers/projectreferee.php': '3563b4a08412e0f4b0dbdba2e835284350d44c49ca5d0991f2b03684f91249b7',
    'admin/controllers/projectreferees.php': '6296b794ea77b10a58436f55b17c466dc2f4346c1da815abbfec0472cb4b4e36',
    'admin/controllers/rosterposition.php': 'c19bedb00afe5482d72744ec05f7ea7c52db9348bcf841111d746fd808b81eea',
    'admin/controllers/rosterpositions.php': 'cb618cd8d38b982a9cadcc9d55e0c0cacb3a8ef86f39768393d483dcf54569ba',
    'admin/controllers/round.php': '664dcbf657b112916634cf5135132e5c6e4d79303a035cffda19b62155e01add',
    'admin/controllers/seasons.php': '32adbc4ce6f7881db29631b89c9605de71fb911f836173e96e036742f5cf66c5',
    'admin/controllers/sportsmanagement.php': '86e036c29d53aac7359fd29614155afb5cc801fb9fbb45ab87541632bb0fb5a9',
    'admin/controllers/sportsmanagements.php': '0df46fe931a3bdef0fd02d906db06fb5a8c1d3b0450cb721ddb051b5e230b8cb',
    'admin/controllers/sportstype.php': '0cfa77e950def845f466cf229019d8640c723c2ffe68f1e748d63dc8f25890da',
    'admin/controllers/sportstypes.php': 'e27cd7d6894fa09add5e357aae30fdb82e7194fa36c8af86322c41699bf15732',
    'admin/controllers/statistic.php': '9833137f5055f6f8d003b27d058bd2a1650b449b1fb832ee1602ffde7828cebf',
    'admin/controllers/statistics.php': 'f2f597a1df76c4549fa62ddb6a4fc74f2eb42025d96f335a649f2bf194028cb5',
    'admin/controllers/teamplayer.php': 'd32d6605fe094ecec8233114efcb9fe2ca9a23d1cb97d0778b7ba32a53eaf707',
    'admin/controllers/teamplayers.php': 'c38ab4f1db6dd35421053cc86d4b563c3b94bfd3ac5509142c6bdecd2517967d',
    'admin/controllers/teams.php': '1948936490b842cde35b88acd99e1a91f3343a6241d9dad04d60e646ad40e8db',
    'admin/controllers/template.php': 'a8c6277a8637f7688756c3f4df736d5a70cacc729f357963e3f7d4600fedd570',
    'admin/controllers/templates.php': 'f284dd40331a7d4276a56c534084447d7cb11593cad02f98c5990aab214dcbce',
    'admin/controllers/treeto.php': '428ebbcfc7e2929294b58097caea88d549f541d5eeabc930a7cefaea17a52801',
    'admin/controllers/treetos.php': '9651d1bdb24bf3624be013fc55ebedacf23162f13f8acd5319c5a3c0b43c4498',
    'admin/controllers/agegroup.php': '4c1509348354a19dc7196e282dd96db884b4c769b8848058f289d2579e03847a',
    'admin/controllers/agegroups.php': 'ef6cd05c69fbf150526ceaa9592451d55f20011cdedaa7a1b8eef65bf338d5be',
    'admin/controllers/club.php': '1dd503fc36575b5c7158274eec28fac8b60a104ebbdd20dc7e8a0832f650d553',
    'admin/controllers/clubname.php': '64c7651a94c51513314dfcf615e938363ba835eb0daeedf75f9d9510576fd83c',
    'admin/controllers/clubnames.php': 'c8590f43ff64faccaa1bf4b5ae6b521fc6614225cb9e2f477f5f26db733a7cd5',
    'admin/controllers/division.php': 'a18420639d68b7c40cfc8eb805fa0b728a6a86fc63967db18bd415d9a3264ef5',
    'admin/controllers/divisions.php': 'ed59595eab82b566b39ee48f0c3447e84a53e1e9ff7640bea8b9b3853979f68e',
    'admin/controllers/eventtype.php': 'b85ec62ff5dcf89033fc22687eb6428ba74e467bc69043b36723c942430cb509',
    'admin/controllers/eventtypes.php': '702ffd15d8741cb1a83fd33bda86a9a44995eaff55c9916ef51dccb320a8246f',
    'admin/controllers/league.php': 'ed899e12c8ddc704d317deb94ae0e2e8270b8c1e2a8daa3cba01684951099827',
    'admin/controllers/leagues.php': '2c6b19e39f6091afa664dacccc78b4c5fc271d0c8326ad3a8cb5ac3c5d59fd1c',
    'admin/controllers/position.php': 'a19da91c5cbad1ec6c3cd041a00da74949f4b59caebcbc24126c39c5b15b30b7',
    'admin/controllers/positions.php': '488ce2e2c06e3a9a1bb870423bb6fdc996053b9f1f292ae4d8b182c00144e336',
    'admin/tables/jsmgcalendarap.php': '76b684011611e403228fbd0555754089bbba7e080270e2e7e125b4661fc7447f',
    'admin/tables/matchcommentary.php': 'b5d70ded09e235965710d91ab043ce9f3ccdc601b6c7e0a0bfe21a42b536917b',
    'admin/tables/matchevent.php': '68ec7db64d71086720559fccdabd170063d720548eb0c8e1034c0d41d697b453',
    'admin/tables/matchplayer.php': '012c1c3a1685504b087236a09440411abc4755834a906dbd6c6e925e386391a5',
    'admin/tables/matchreferee.php': 'ae3d68a075a3b167acc58925442a24ed5874200fe3e52e03883eb0a8c6e40ee0',
    'admin/tables/matchstaff.php': '17dc14eb2a017b5e404d375cf0efb19a756949165677c583dd79907ea9c47649',
    'admin/tables/matchstaffstatistic.php': '30689ecb8b033bc347a18f13469117ace868f83514960766cde5585d53ddf3fd',
    'admin/tables/matchstatistic.php': '9b9c49d7682310394bcb0421a7e36e2bfa9f9ecffec9c0183bdaa8bfc3351944',
    'admin/tables/pictures.php': '7a0065885ccd06e8db3f0f15e220d25bf25149e197c3e9c90363c4798fa24821',
    'admin/tables/position.php': 'af610f0572675d5f1738491de2c1194e64b6b33180c959b7623a7c55b76ba383',
    'admin/tables/positioneventtype.php': 'c84165688147f175cd6c4b533cbebf20a1910db8f0f80623dad74b193b45bf33',
    'admin/tables/positionstatistic.php': '1b7b52d1b4054c2153879ad831b3afe85afbb7a7a6126bbc5e9b78fb655d3665',
    'admin/tables/predictionround.php': '8391c11076d7f3eac7b54e3a34b4d94f6f93af7b1f120af9ae7ab2966886dd02',
    'admin/tables/predictiontemplate.php': 'b510c5787d3b15fd3fc4213b5c46cad64b49a76dd3141337fb6fc7ce666fb683',
    'admin/tables/projectposition.php': '92d748731daf4241b0270a89818aef23bc55fb6e29a05f42c88f8498ea02d26f',
    'admin/tables/projectreferee.php': 'a0b09a8e8c535935097e31c74ef7fa0b907d20e5619a12d02ea1bb986d056331',
    'admin/tables/rosterposition.php': '4ce5897e323efacbc91686b9bf2e83c2ad403d63a95c5d8b6707d311ce6d5cda',
    'admin/tables/seasonteam.php': '6d9b891b6ff5d809d60941f9b4e3984ff1fff42107f7b14959d680a48ea7afb0',
    'admin/tables/smquote.php': 'a7330b53b0a63a7527b512499b7dad91bd2a4f2e60da5c3ee6997ec62d627dc2',
    'admin/tables/sportstype.php': 'e6b644c2300e42c96dd1dec683ff4426a90544c277a5a6ec3f73ad1f55280924',
    'admin/tables/statistic.php': 'b8ec87ee77e6cdcac2dd4310e5fa9dbcb1dbf329bc03f8cc1174a4467cc6cbe5',
    'admin/tables/teamplayer.php': '080920318335d4cc173d45d15aaab24bf64d578fac6a1da3f6578e654f6f21b5',
    'admin/tables/teamstaff.php': '5bd6637fc2784dd5d4e4194bdd6de57e01f710918fdaa4b82ea2a4f44d964f8c',
    'admin/tables/template.php': 'bcc3a10471d4b939a3b118661d6b7462da0f75bd890c212792f199358e47c763',
    'admin/tables/trainingdata.php': 'c7bd7cce9a836f4bc1895981bf8acda5d7a31cdc6a57184b2deb2881601cc4a7',
    'admin/tables/treetomatch.php': 'b396c9233d7abd2aff449739b8f55c77f1fe20a2498128f9f8773996930a1039',
    'admin/tables/treetonode.php': 'a3f3ca4a92a27e090c01ae5071e256fb37e1439735b68b63169d3e47044c3be0',
    'admin/tables/userextrafieldsvalues.php': 'b37f1b540f435da47487aec4dad84f9af9c2afc36e78f56a4e4b2d9ec921b36f',
    'admin/controllers/installhelper.php': 'f19276405e5d0bd331f0d0047dcee8f1597ad32f007c0dc2bf804c78415a15ca',
    'admin/controllers/jlextdbbimport.php': 'eb66f61f89b94a6d2c6a8d7eb0a4ec14ad68092f8e0af6b65cf228f9738f4213',
    'admin/controllers/jlextdfbkeyimport.php': 'a6d976a6724710f15bad3060d7f06826e8a527660bdb9022cc89f940c0a74dd8',
    'admin/controllers/jlextdfbnetplayerimport.php': '87a2098309eaf1cfe11986dd398ef7460d2dcd1dcbf994650643f447c438a24f',
    'admin/controllers/jlexthandballnet.php': '191bcb824ca65c4da3d984a4ae3b028ef4b3dbfcda11e28b4341f95081cf6c50',
    'admin/controllers/jlextlmoimports.php': 'b0bfc359ca8018793c06bf3c79f5c49902bd5268a3d67bd188c65b1cc709001e',
    'admin/controllers/jlextprofleagimport.php': 'ad5c71f655f6978e75fdfb80d31b450323d892ea7955dac82f318c748ac32c90',
    'admin/controllers/jlextsisimport.php': '2938c90dcaef0dc9e43b87c74e1acf9368b68d93e4ee9cf4a7468066bc3c4c21',
    'admin/controllers/smextxmleditors.php': 'cb3210256fcef783a7e512680dfad7c043856f3bc0a16e06db0a8b618e2b1565',
    'admin/controllers/smimageimport.php': '6d3bede83cd049ff099946c43502c58d37b60247cacb070ced3e17d8c854930f',
    'admin/controllers/smquote.php': 'ec7c169c1b42647ffcd861c7eab82aa6a6c7f6a4ee5b30ef85a3291e8199a59b',
    'admin/controllers/smquotes.php': '40302a0e55d631012c022ebaab15673494b7fe4d56c49a5da4e542260055a428',
    'admin/models/jlextfederations.php': '7a79b2b7dc925efb436348c1360c0758d89b9d651111d1778daf53cdd018f54f',
    'admin/models/leagues.php': 'a45552a38ae3a8475fc8cd921e4a3a6e8f931594684f47208d776bf0c51cac52',
    'admin/models/predictionrounds.php': 'f48bfa8262dda0635eefb03b613017f4adad415469e90f6004c646fc90bb910c',
    'admin/models/smquotetxt.php': '81fc947a5c2f63a6486f6b84fce05a35dfe84d9574d544119c2563fd8807f5a1',
    'admin/models/sportsmanagements.php': '252127b478788d3bd5fc3d02661c6e0700c5c214280fd5b3f808545a1789ed76',
    'admin/models/treetomatchs.php': '61b065decc5ae83f00779f8a5034c0ad22067e8389b164429fcdabfc88985446',
    'admin/models/treetonodes.php': '9c1ae1d59f77b403b0a7fe190c59f2cf2ebc60e39b2e0e0e0862b1043a542c4e',
    'admin/tables/confidential.php': 'ff4bd66c76fd4dff77f43223b8ccaf6fd07b59d6a02be588000af167e70beb7c',
    'admin/tables/extrafield.php': '7f3fbcf9ffaff0fef6e1349f63fd6047dbbcebb4e27badd7544e7dd683be512e',
    'site/models/referees.php': '6bead296e9c4a51ff2fd54fbfbed2b267ccecc4d5004582d92495093213344c4',
    'site/models/rivals.php': '1db4b8104adebcce030455c8f4b1df224eb7124212b36c3858084ba77a233250',
    'site/models/teaminfo.php': 'd4cea2f06ede82b2c9319ad38209208681520d1a630d22ec4c0d32d5b5186f0a',
    'site/models/teamstats.php': 'd3da66cfc9019bb930b356ca85db9834fb4642cf359b1e9044cd4b8ba3239edc',
    'site/models/teamstree.php': '68761b97a87ecfa5387da078ab2770d4348f83f823d9f8ac05f58ae63fd19713',
    'site/models/uefawertung.php': '917cec42e7ee98e282732ae84897a315c4a121827bd47911449d47d9cb25379e',
    'admin/models/jlextdfbkeyimport.php': '64aeaba868e9bbf8e39025f56541d9761ef4d23d389c04b9127d884cd3fb766c',
    'admin/models/jlexthandballnet.php': 'c983fce625e4e0b745b59b8b0c4bdf0bf19703e439afd5ee2713f7302d4ca845',
    'admin/models/jlxmlimports.php': 'ad0d691fb2a4486e4055741868dc200a2a9f255f61a8c210c2164530056542e1',
    'admin/models/smquotestxt.php': 'c42e23b86c35322763a1972eb595dcc3afbb748a17570cc7bfc976034ba2a669',
    'admin/models/treetomatch.php': '85663270822809d33eea6e1d4e8b15650658ddb13c9f649a758188ab0c978202',
    'admin/models/treetonode.php': '7f3cae15fd4b203e1d498a6308505dbca64029586d448c4263337b38f71d0cee',
    'admin/tables/jlextassociation.php': '0c83d8d3da31218f7ca9a4d43b4ba7ae7aa009b3c65f5c0f7d8f03446a3d217a',
    'admin/tables/jlextcountry.php': 'c5d19df7e6622368f9e339d4d3411777a714991d5977a4a455b065264574cd32',
    'admin/tables/jlextfederation.php': '886f1b681f7ac5e1c656d8f77b6cb506f2d59db56b1d9d160bf1c7a034fccd54',
    'admin/tables/predictionentry.php': '3607bd5f367ed8a2fe1b139b9829e81f7e6a2afa8d16aef1f92c00779a1ad8d8',
    'admin/tables/predictiongame.php': '079e83655ed63e14cc33560e8d8a4a834a68b4e9ff9c97498b4bbf0390c34513',
    'admin/tables/predictiongroup.php': 'd0762999f743fc82622e40b214cefee8f1387768e3d5941f69b557340c67b649',
    'site/models/statsranking.php': '59b8194ec968ad21125b110021b630385e14fcbf5aeb4c9a500cfeebc6b11245',
    'site/models/statsrankingteams.php': '0bd8a86c6e7305774bd3c9e38c34e725a5d69339d627cddb06dfadbf17f8659e',
    'site/models/treetonode.php': '64f4a77544fb6ff896a2b0d6e4acb6aeebf24520ea06dc4fd79c76c81a73d4df',
}


# Historical table names that do not follow the standard class-name convention.
SPECIAL_TABLE_BRIDGES = {
    'matchsingle': ('MatchSingleTable', 'sportsmanagementTableMatchSingle'),
    'sportsmanagement': ('LegacySportsmanagementTable', 'sportsmanagementTablesportsmanagement'),
    'teamtrainingdata': ('TeamTrainingDataTable', 'sportsmanagementTableTeamTrainingData'),
    'player': ('PersonTable', 'sportsmanagementTableplayer'),
    'jsmgcalendarimport': ('JsmgcalendarTable', 'GCalendarTableImport'),
}


def reviewed_table_target(name):
    """Return a reviewed native table class and its historical global alias."""
    return SPECIAL_TABLE_BRIDGES.get(name, (name.capitalize() + "Table", "sportsmanagementTable" + name))


def retired_mvc_alias_registered(root, relative, target):
    """Ensure absent-source cleanup remains tied to its native alias registration."""
    if str(relative) not in SOURCE_RETIRED_MVC_HASHES:
        return False
    client, directory, _ = relative.parts
    kind = {"models": "model", "controllers": "controller", "tables": "table"}[directory]
    name = relative.stem
    if client == "site" and kind == "controller":
        registry = root / "site/src/Legacy/LegacySiteControllerAliases.php"
        if not registry.is_file() or registry.is_symlink():
            return False
        code = registry.read_text(encoding="utf-8")
        reviewed = re.search(r"private const CONTROLLERS = \[(.*?)\];", code, re.S)
        return bool(reviewed and f"'{name}' => '{target}'" in reviewed.group(1)
                    and "isset(self::CONTROLLERS[$name])" in code
                    and "self::load($name);" in code
                    and "class_alias($native, $legacy);" in code)
    if client == "site":
        registry = root / "site/src/Legacy/LegacySiteModelAliases.php"
        if not registry.is_file() or registry.is_symlink():
            return False
        code = registry.read_text(encoding="utf-8")
        reviewed = re.search(r"in_array\(\$name, \[(.*?)\], true\)", code, re.S)
        models = re.search(r"private const MODELS = \[(.*?)\];", code, re.S)
        return bool(reviewed and models and f"'{name}'" in reviewed.group(1)
                    and f"'{name}' => '{target}'" in models.group(1)
                    and "self::load($name);" in code
                    and "class_alias($native, $legacy);" in code
                    and "$target = self::MODELS[$name] ?? null;" in code)
    registry = root / "admin/src/Legacy" / (
        "LegacyTableAliases.php" if kind == "table" else "LegacyAdministratorMvcAliases.php")
    if not registry.is_file() or registry.is_symlink():
        return False
    code = registry.read_text(encoding="utf-8")
    if kind == "model":
        # Explicit and specialist aliases have no corresponding foreach entry.
        # Require the runtime mapping, the guarded loader and all reviewed
        # dependency files before allowing deletion during an upgrade.
        alias = "sportsmanagementmodel" + name
        if name == "projectteam":
            return (target == "ProjectteamModel"
                    and "$aliases['sportsmanagementmodelprojectteam'] = 'Model\\\\ProjectteamModel';" in code
                    and "class_alias($native, $class);" in code)
        special = re.search(r"\$specialModels = \[(.*?)\];", code, re.S)
        if special and f"'{alias}' => '{target}'" in special.group(1):
            loader = root / "admin/src/Legacy/LegacyModelAliases.php"
            if (not loader.is_file() or loader.is_symlink()
                    or "LegacyModelAliases::loadSpecialBridge($special, $class);" not in code):
                return False
            source = loader.read_text(encoding="utf-8")
            mapping = re.search(r"'" + re.escape(target) + r"'\s*=>\s*\[\s*'([^']+)',\s*\[(.*?)\]\s*,?\s*\]", source, re.S)
            if not mapping or mapping.group(1).lower() != alias:
                return False
            dependencies = re.findall(r"'([^']+)'", mapping.group(2))
            common = ["Helper/ActionLogHelper.php", "Helper/SportsManagementDatabaseResolver.php",
                      "Service/SportsManagementAdministratorApplicationResolver.php", "Table/SportsManagementTable.php"]
            expected = {
                "JlxmlimportModel": ["Service/SportsManagementAdministratorApplicationResolver.php", "Model/JlxmlimportModel.php"],
                "JlxmlexportsModel": ["Model/XmlExportModelTrait.php", "Model/JlxmlexportsModel.php"],
                "JoomleagueimportModel": ["Service/SportsManagementAdministratorApplicationResolver.php", "Model/JoomleagueimportModel.php"],
                "JoomLeagueConversionEngine": ["Service/JoomLeagueConversionEngine.php"],
                "ProjectteamsModel": ["Model/SportsManagementListModel.php", "Service/ProjectRelationService.php", "Model/ProjectteamsModel.php"],
            }
            for reviewed in ("Jsmgcalendar", "Predictionproject", "Predictionround", "Predictiontemplate"):
                expected[reviewed + "Model"] = common + ["Table/" + reviewed + "Table.php",
                    "Model/SportsManagementAdminModel.php", "Model/" + reviewed + "Model.php"]
            if (dependencies != expected.get(target)
                    or "if (!is_file($file))" not in source
                    or "class_alias($native, $legacy);" not in source):
                return False
            return all(re.fullmatch(r"(?:Model|Table|Service|Helper)/[A-Za-z0-9]+\.php", dep)
                       and (root / "admin/src" / dep).is_file()
                       and not (root / "admin/src" / dep).is_symlink()
                       for dep in dependencies)
    # These two reviewed project-team controller aliases are explicit entries,
    # not part of the controller foreach mapping.
    if kind == "controller" and name in ("projectteam", "projectteams"):
        return (target == name.capitalize() + "Controller"
                and f"$aliases['sportsmanagementcontroller{name}'] = 'Controller" + r"\\" + target + "';" in code
                and "$target = $aliases[strtolower($class)] ?? null;" in code
                and "class_alias($native, $class);" in code)
    if kind == "table" and name in SPECIAL_TABLE_BRIDGES:
        native, alias = reviewed_table_target(name)
        if (target != native or "$target = $aliases[strtolower($class)] ?? null;" not in code
                or "class_alias($native, $class);" not in code):
            return False
        if name in ("player", "sportsmanagement", "jsmgcalendarimport"):
            return f"$aliases['{alias.lower()}'] = '{native}';" in code
        # These two retain the shared alias loop, but their case is significant
        # for the PSR-4 native filename.
        for names, body in re.findall(r"foreach \(\[([^\]]*)\] as \$name\) \{([^}]+)\}", code, re.S):
            if (f"'{native[:-5]}'" in names
                    and "$aliases['sportsmanagementtable' . strtolower($name)] = $name . 'Table';" in body):
                return True
        return False
    # Match the alias loop, not an unrelated entry with the same class name.
    for names, body in re.findall(r"foreach \(\[([^\]]*)\] as \$name\) \{([^}]+)\}", code, re.S):
        assignment = f"$aliases['sportsmanagement{kind}' . strtolower($name)] = "
        rhs = ("$name . 'Table';" if kind == "table" else
               "'" + kind.capitalize() + r"\\" + "' . $name . '" + kind.capitalize() + "';")
        if (f"'{name.capitalize()}'" in names and assignment + rhs in body
                and target == name.capitalize() + kind.capitalize()):
            return True
    return False


def reviewed_table_bridges(root, extended=False):
    """Select only exact forwarding files with native targets and alias registry."""
    registry = root / "admin/src/Legacy/LegacyTableAliases.php"
    if not registry.is_file() or registry.is_symlink():
        return set()
    excluded = set()
    # First batch: standard table aliases already covered by native list tests.
    names = ("agegroup", "club", "clubname", "division", "eventtype",
             "league", "player", "playground", "position", "sportstype",
             "extrafield", "jlextassociation", "jlextcountry", "jlextfederation",
             "project", "projectposition", "projectreferee", "projectteam",
             "rosterposition", "round", "season", "statistic", "team", "predictiongame",
             "confidential", "match", "matchcommentary", "matchevent",
             "matchplayer", "matchreferee", "matchstaff", "matchstatistic",
             "matchstaffstatistic", "pictures", "positioneventtype",
             "positionstatistic", "seasonperson", "seasonteam", "seasonteamperson",
             "predictionadmin", "predictionentry", "predictiongroup",
             "predictionmember", "predictionproject", "predictionresult",
             "predictionround", "predictiontemplate", "smquote", "teamplayer",
             "teamstaff", "template", "trainingdata", "treeto", "treetomatch",
             "treetonode", "userextrafieldsvalues",
             "jsmgcalendar", "jsmgcalendarap", "jsmgcalendarcomment",
             "jsmgcalendarimport", "matchsingle", "sportsmanagement", "teamtrainingdata")
    # All 63 bridges passed reduced installation scenarios (49331441770).
    # Retain extended argument for callers of the earlier experimental API.
    for name in names:
        relative = PurePosixPath("admin/tables") / (name + ".php")
        source = root / relative
        target, alias = reviewed_table_target(name)
        native = root / "admin/src/Table" / (target + ".php")
        if not native.is_file() or native.is_symlink():
            continue
        if not source.exists() and not source.is_symlink() and retired_mvc_alias_registered(root, relative, target):
            excluded.add(relative)
            continue
        if not source.is_file() or source.is_symlink():
            continue
        code = source.read_text(encoding="utf-8")
        code = re.sub(r"\A<\?php\s*", "", code, count=1)
        code = re.sub(r"\A/\*\*.*?\*/\s*", "", code, count=1, flags=re.S)
        expected = (
            r"\defined('_JEXEC') or die;" + "\n\n"
            "require_once JPATH_ADMINISTRATOR . '/components/com_sportsmanagement/src/Legacy/LegacyTableAliases.php';" + "\n\n"
            r"\Diddipoeler\Component\SportsManagement\Administrator\Legacy\LegacyTableAliases::loadBridge("
            + "'" + target + "', '" + alias + "');"
        )
        if code.strip().lower() == expected.lower():
            excluded.add(relative)
    return excluded


def reviewed_administrator_mvc_bridges(root, extended=False):
    """Select reviewed forwarding-only MVC files with native targets and alias registry."""
    registry = root / "admin/src/Legacy/LegacyAdministratorMvcAliases.php"
    if not registry.is_file() or registry.is_symlink():
        return set()

    excluded = set()
    names = ("agegroup", "agegroups", "club", "clubs", "league", "leagues",
             "position", "positions", "playground", "playgrounds")
    # All sixty bridges passed the reduced Joomla 5/6 matrix (49344104994).
    names += ("player", "players", "team", "teams", "sportstype", "sportstypes",
              "season", "seasons", "division", "divisions", "eventtype", "eventtypes",
              "clubname", "clubnames", "rosterposition", "rosterpositions",
              "extrafield", "extrafields", "statistic", "statistics")
    # Twenty more bridges passed all four reduced installations (49348828736).
    names += ("round", "rounds", "predictiongame", "predictiongames",
              "jlextcountry", "jlextcountries", "projectreferee", "projectreferees",
              "jlextassociation", "jlextassociations")
    # All 32 additional bridges passed reduced installation run 49358349094.
    names += ("jlextfederation", "jlextfederations", "predictiongroup", "predictiongroups",
              "predictionmember", "predictionmembers", "projectposition", "projectpositions",
              "template", "templates", "smquote", "smquotes", "teamplayer", "teamplayers",
              "predictionrounds", "predictiontemplates")
    # Sixteen additional bridges passed reduced installation run 49359530964.
    names += ("smimageimport", "smimageimports", "treeto", "treetos", "treetonode",
              "sportsmanagement", "sportsmanagements", "jsmgcalendars")
    # Project-team list model passed reduced installation 49866379700.
    names += ("projectteam", "projectteams")
    # Eight specialist model bridges passed reduced installation 49875035203.
    special_models = {"projectteams", "predictionround", "predictiontemplate", "predictionproject",
                      "jsmgcalendar", "jlxmlexports", "jlxmlimport", "joomleagueimport", "joomleagueimports"}
    names += ("predictionround", "predictiontemplate", "predictionproject", "jsmgcalendar",
              "jlxmlexports", "jlxmlimport", "joomleagueimport", "joomleagueimports")
    for name in names:
        for kind, directory in (("Model", "models"), ("Controller", "controllers")):
            relative = PurePosixPath("admin") / directory / (name + ".php")
            source = root / relative
            target = name.capitalize() + kind
            native = root / "admin/src" / kind / (target + ".php")
            if name == "joomleagueimports" and kind == "Model":
                target = "JoomLeagueConversionEngine"
                native = root / "admin/src/Service" / (target + ".php")
            loader = root / "admin/src/Legacy" / ("Legacy" + kind + "Aliases.php")
            if any(not p.is_file() or p.is_symlink() for p in (native, loader)):
                continue
            if not source.exists() and not source.is_symlink() and retired_mvc_alias_registered(root, relative, target):
                excluded.add(relative)
                continue
            if not source.is_file() or source.is_symlink():
                continue
            code = source.read_text(encoding="utf-8")
            code = re.sub(r"\A<\?php\s*", "", code, count=1)
            code = re.sub(r"\A/\*\*.*?\*/\s*", "", code, count=1, flags=re.S)
            method = ("loadListBridge" if name.endswith("s") else "loadAdminBridge") if kind == "Model" else (
                "loadAdminBridge" if name.endswith("s") else "loadFormBridge")
            if name in special_models:
                if kind != "Model" and name != "projectteams":
                    continue
                if kind == "Model":
                    method = "loadSpecialBridge"
            expected = (
                r"\defined('_JEXEC') or die;" + "\n\n"
                "require_once __DIR__ . '/../src/Legacy/Legacy" + kind + "Aliases.php';\n\n"
                r"\Diddipoeler\Component\SportsManagement\Administrator\Legacy\Legacy"
                + kind + "Aliases::" + method + "('" + target + "', 'sportsmanagement"
                + kind + name + "');"
            )
            # Historical JoomLeague import bridge has no blank line after the guard.
            if name == "joomleagueimport" and kind == "Model":
                expected = expected.replace("die;\n\n", "die;\n", 1)
            if code.strip().lower() == expected.lower():
                excluded.add(relative)
    excluded.update(reviewed_specialist_administrator_mvc_bridges(root))
    return excluded


def reviewed_specialist_administrator_mvc_bridges(root):
    """Select the proven specialist MVC aliases with exact native bridges."""
    registry = root / "admin/src/Legacy/LegacyAdministratorMvcAliases.php"
    if not registry.is_file() or registry.is_symlink():
        return set()
    excluded = set()
    # All 77 specialist aliases passed the Joomla 5/6 reduced matrix (50171929574).
    section = registry.read_text(encoding="utf-8").split(
        "// Specialist MVC aliases verified on Joomla 5 and 6.", 1)
    if len(section) == 2:
        for kind, directory, candidates in (
            ("Controller", "controllers", (
                "cpanel", "github", "githubinstall", "imagehandler", "installhelper",
                "jlextdbbimport", "jlextdfbkeyimport", "jlextdfbnetplayerimport", "jlexthandballnet", "jlextlmoimports",
                "jlextprofleagimport", "jlextsisimport", "jlxmlexports", "jlxmlimport", "joomleagueimport",
                "joomleagueimports", "jsmgcalendar", "predictionproject", "predictionround", "predictiontemplate",
                "smextxmleditor", "smextxmleditors", "smquotetxt", "transifex", "update",
                "currentseason", "databasetool", "databasetools", "jlextindividualsport", "jlextindividualsportes",
                "jsmgcalendarimport", "teamtrainingsdata", "teamtrainingsdatas", "treetomatch",
            )),
            ("Model", "models", (
                "cpanel", "github", "githubinstall", "imagehandler", "imagelist",
                "installhelper", "jlextdbbimport", "jlextdfbkeyimport", "jlextdfbnetplayerimport", "jlexthandballnet",
                "jlextlmoimports", "jlextprofleagimport", "jlextsisimport", "jlxmlimports", "smextxmleditor",
                "smextxmleditors", "smquotestxt", "smquotetxt", "specialextensions", "updates",
                "currentseasons", "databasetools", "jlextindividualsportes", "jsmgcalendarimport", "matchevent",
                "matchplayer", "matchreferee", "matchstaff", "matchstaffstatistic", "matchstatistic",
                "positioneventtype", "positionstatistic", "quickadd", "seasonperson", "seasonteam",
                "seasonteamperson", "teamstaff", "teamstaffs", "trainingdata", "trainingsdata",
                "treetomatch", "treetomatchs", "treetonodes",
            )),
        ):
            target_section = re.search(
                r"foreach \(\[([^\]]*)\] as \$name\) \{\s*"
                + r"\$aliases\['sportsmanagement" + kind.lower() + r"'",
                section[1].split("// Project-team list model", 1)[0], re.S)
            if not target_section:
                continue
            registered = set(re.findall(r"'([A-Za-z][A-Za-z0-9]*)'", target_section.group(1)))
            loader = root / "admin/src/Legacy" / ("Legacy" + kind + "Aliases.php")
            if not loader.is_file() or loader.is_symlink():
                continue
            methods = ("loadNativeBridge", "loadAdminBridge",
                       "loadFormBridge" if kind == "Controller" else "loadListBridge")
            for name in candidates:
                target = name.capitalize() + kind
                relative = PurePosixPath("admin") / directory / (name + ".php")
                source = root / relative
                native = root / "admin/src" / kind / (target + ".php")
                if name.capitalize() not in registered or not native.is_file() or native.is_symlink():
                    continue
                if not source.exists() and not source.is_symlink() and retired_mvc_alias_registered(root, relative, target):
                    excluded.add(relative)
                    continue
                if not source.is_file() or source.is_symlink():
                    continue
                code = source.read_text(encoding="utf-8")
                code = re.sub(r"\A<\?php\s*", "", code, count=1)
                code = re.sub(r"\A/\*\*.*?\*/\s*", "", code, count=1, flags=re.S)
                statements = [line.strip() for line in code.splitlines() if line.strip()]
                # Older forwarding entries use the equivalent explicit guard.
                if statements and statements[0] == "defined('_JEXEC') or die('Restricted access');":
                    statements[0] = r"\defined('_JEXEC') or die;"
                for method in methods:
                    expected = [
                        r"\defined('_JEXEC') or die;",
                        "require_once __DIR__ . '/../src/Legacy/Legacy" + kind + "Aliases.php';",
                        r"\Diddipoeler\Component\SportsManagement\Administrator\Legacy\Legacy"
                        + kind + "Aliases::" + method + "('" + target + "', 'sportsmanagement"
                        + kind + name + "');",
                    ]
                    # Paths and native target names are case-sensitive on Linux.
                    # Only historical PHP global aliases are case-insensitive.
                    prefix, alias = expected[2].rsplit("', '", 1)
                    if (len(statements) == 3 and statements[:2] == expected[:2]
                            and statements[2].startswith(prefix + "', '")
                            and statements[2][len(prefix) + 4:].lower() == alias.lower()):
                        excluded.add(relative)
                        break
    return excluded


def legacy_agegroup_layout_bridges(root):
    return legacy_layout_bridges(root, "agegroups", "Agegroups",
                                 ("default.php", "default_data.php"))


def legacy_season_layout_bridges(root):
    # The legacy default_data.php initializes local variables; retain it.
    return legacy_layout_bridges(root, "seasons", "Seasons", ("default.php",))


# Explicitly reviewed native list views. Keep partials with extra logic and all view aliases.
REVIEWED_ADMIN_LIST_VIEWS = (
    "leagues", "teams", "players", "playgrounds", "clubs",
    "sportstypes", "projects", "positions",
    "matches", "rounds", "eventtypes", "divisions", "extrafields",
    "jlextcountries", "projectteams", "predictiongames",
    "clubnames", "currentseasons", "databasetools", "jlextassociations",
    "jlextfederations", "projectreferees", "rosterpositions", "statistics",
)


def reviewed_admin_list_layout_bridges(root, extended=False):
    excluded = set()
    for view in REVIEWED_ADMIN_LIST_VIEWS:
        excluded.update(legacy_layout_bridges(
            root, view, view.capitalize(),
            ("default.php", "default_3.php") if view == "currentseasons"
            else ("default.php", "default_data.php") if view in (
                "players", "projects", "databasetools", "jlextassociations",
                "jlextfederations", "projectreferees", "statistics")
            else ("default.php",)))
    # Reduced installation matrix passed on Joomla 5 and 6 (49771028205).
    excluded.update(legacy_layout_bridges(root, "projectteams", "Projectteams",
                                           ("editlist.php", "changeteams.php", "copy.php")))
    # All 23 list-layout bridges passed the four reduced installation scenarios
    # on Joomla 5 and 6 (50149875763).
    for view in ("predictiongroups", "predictionmembers", "predictionrounds", "predictiontemplates",
                 "jsmgcalendars", "templates", "smimageimports", "treetonodes", "treetos"):
        excluded.update(legacy_layout_bridges(root, view, view.capitalize(), ("default.php", "default_data.php")))
    for view in ("smquotes", "sportsmanagements", "teamplayers", "smextxmleditors", "predictions"):
        excluded.update(legacy_layout_bridges(root, view, view.capitalize(), ("default.php",)))
    # All 32 additional administrator layout bridges passed reduced installation 50151928810.
    for view in ("jlextcountries", "predictiongames", "rounds", "treetomatchs", "updates"):
        excluded.update(legacy_layout_bridges(root, view, view.capitalize(), ("default_data.php",)))
    for view in ("projectpositions", "treetomatchs", "updates"):
        excluded.update(legacy_layout_bridges(root, view, view.capitalize(), ("default.php",)))
    for view in ("club", "league", "player", "playground", "position", "predictiongame",
                 "predictiontemplate", "projectteam", "rosterposition", "sportsmanagement",
                 "team", "template", "treeto", "treetonode"):
        excluded.update(legacy_layout_bridges(root, view, view.capitalize(), ("edit.php",)))
    for view, filenames in (
        ("divisions", ("massadd.php",)), ("rounds", ("massadd.php", "populate.php")),
        ("predictionmembers", ("editlist.php",)), ("predictiontemplates", ("default_import.php",)),
        ("projectpositions", ("editlist.php",)), ("projectteams", ("default_persons.php", "default_teams.php")),
        ("sportsmanagements", ("default_body.php", "default_head.php")),
    ):
        excluded.update(legacy_layout_bridges(root, view, view.capitalize(), filenames))
    # All 58 specialist administrator layouts passed reduced installation 50252204493.
    # Shared fieldsets/listheader/footer and historical match forms are not included.
    for view in ("close", "databasetool", "extensions", "github", "githubinstall",
                 "imagehandler", "imagelist", "jlextdbbimport", "jlextdfbkeyimport",
                 "jlextdfbnetplayerimport", "jlexthandballnet", "jlextindividualsportes",
                 "jlextlmoimports", "jlextprofleagimport", "jlextsisimport", "jlxmlexports",
                 "jlxmlimport", "jlxmlimports", "joomleagueimport", "joomleagueimports",
                 "jsmgooglecalendar", "smextxmleditor", "smquotestxt", "smquotetxt",
                 "specialextensions", "transifex", "update"):
        excluded.update(legacy_layout_bridges(root, view, view.capitalize(), ("default.php",)))
    for view, filenames in (
        ("extensions", ("default_3.php", "default_4.php")),
        ("github", ("add_issue.php", "github_result.php")),
        ("imagehandler", ("default_image.php", "upload.php", "uploaddraganddrop.php")),
        ("imagelist", ("default_image.php",)),
        ("installhelper", ("install_step_1.php", "install_step_2.php")),
        ("jlextdfbkeyimport", ("default_getdivision.php",)),
        ("jlextdfbnetplayerimport", ("default_update.php",)),
        ("jlextindividualsportes", ("default_generate.php", "default_massadd.php", "default_matches.php",
                                   "default_matches_small_bore_rifle.php", "default_matrix.php")),
        ("jlextsisimport", ("default_update.php",)),
        ("jlxmlimports", ("form.php", "info.php", "selectpage.php", "update.php")),
        ("joomleagueimport", ("positions.php",)),
        ("joomleagueimports", ("import.php", "infofield.php")),
        ("jsmgooglecalendar", ("default_3.php",)),
        ("transifex", ("default_data.php",)),
        ("treeto", ("gennode.php", "gennode_data.php")),
        ("treetomatchs", ("editlist.php", "editlist_data.php")),
    ):
        excluded.update(legacy_layout_bridges(root, view, view.capitalize(), filenames))
    # Passed standard and reduced installation matrix, run 50253397989.
    # Final isolated specialist layouts; keep common partials and match editors.
    for view, filenames in (
        ("cpanel", ("default.php", "default_3.php", "default_4.php",
                    "default_4_start_menu.php", "default_start_menu.php")),
        ("jsmgcalendarimport", ("default.php", "default_25.php", "login.php", "login_25.php", "login_3.php")),
        ("player", ("assignperson.php", "edit_assign.php", "player_upload.php")),
        ("players", ("assignconfirm.php", "players_upload.php")),
        ("project", ("panel.php",)),
        ("projectteam", ("edit_3.php",)),
    ):
        excluded.update(legacy_layout_bridges(root, view, view.capitalize(), filenames))
    # All nineteen match editor forwarders passed the Joomla 5/6 reduced
    # reinstall/upgrade matrix (run 50307582266). Keep native layouts only.
    excluded.update(legacy_layout_bridges(root, "match", "Match", (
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
    )))
    return excluded


REVIEWED_SITE_VIEWS = (
    "about", "allclubs", "allleagues", "allpersons", "allplaygrounds",
    "allprojectrounds", "allprojects", "allteams",
    "clubs", "curve", "event", "eventsranking", "hitlist", "playground",
    "teams", "referees",
    "clubinfo", "clubplan", "nextmatch", "player", "ranking", "results",
    "teaminfo", "teamplan", "roster",
)


def reviewed_site_layout_bridges(root, extended=False):
    excluded = set()
    for view in REVIEWED_SITE_VIEWS:
        excluded.update(legacy_layout_bridges(
            root, view, view.capitalize(), ("default.php",), client="site"))
    # All 69 additional frontend partials passed reduced installation 50151928810.
    for view in ("allclubs", "allleagues", "allpersons", "allplaygrounds", "allprojects", "allteams", "hitlist"):
        excluded.update(legacy_layout_bridges(root, view, view.capitalize(), ("default_items.php",), client="site"))
    for view, parts in (
        ("allprojectrounds", ("results_all",)),
        ("clubs", ("clubs",)), ("referees", ("referees",)), ("teams", ("teams",)),
        ("clubinfo", ("clubinfo", "fusion", "googlemap", "rssfeed-table", "rssfeed", "rssfeed_4", "teams")),
        ("clubplan", ("datenav", "matches", "matches_sorted_by_date")),
        ("nextmatch", ("alloverevents", "allovereventsranking", "commentary", "comments", "details",
                       "history", "nextmatch", "preview", "previousx", "stats")),
        ("player", ("description", "gameshistory", "info", "playercareer", "playerstaffcareer",
                    "playerstats", "playfield", "status")),
        ("playground", ("description", "googlemap", "googlemap_route", "matches", "picture",
                        "played_matches", "playground", "teams")),
        ("roster", ("description", "person_player", "person_staff", "picture", "players", "players_card",
                    "players_johncage", "players_small_bore_rifle", "players_tabletennis",
                    "staff", "staff_card", "staff_johncage")),
        ("teaminfo", ("description", "divisions_league", "friendly_matches", "history", "history_leagues",
                      "simple_league", "teaminfo", "teamseasons", "tournament", "training")),
    ):
        excluded.update(legacy_layout_bridges(root, view, view.capitalize(),
                        tuple("default_" + part + ".php" for part in parts), client="site"))
    # All 39 additional public layouts passed reduced installation 50252204493.
    # Keep legacy-format feeds, scoresheets, match editors and ranking matrices.
    for view in ("leaguechampionoverview", "predictionentry", "predictionranking",
                 "predictionresults", "predictionrules", "predictionusers", "referee",
                 "rivals", "rosteralltime", "staff", "stats", "statsranking",
                 "statsrankingteams", "teamstats", "teamstree", "treetonode"):
        excluded.update(legacy_layout_bridges(root, view, view.capitalize(),
                                               ("default.php",), client="site"))
    for view, parts in (
        ("curve", ("colorlegend", "curvejs")),
        ("referee", ("career", "description", "gameshistory", "info")),
        ("rivals", ("rivals",)),
        ("rosteralltime", ("players", "players_tab")),
        ("staff", ("career", "careerstats", "description", "info", "status")),
        ("stats", ("attendance_stats", "flashchart", "goals_stats", "ranking", "stats")),
        ("teamstats", ("attendance_stats", "flashchart", "homeaway_goals", "stats")),
    ):
        excluded.update(legacy_layout_bridges(root, view, view.capitalize(),
                        tuple("default_" + part + ".php" for part in parts), client="site"))
    # Passed standard and reduced installation matrix, run 50253397989.
    # Isolated public and edit layouts already backed by native HTML views.
    # Do not omit the specialized editmatch or feed templates here.
    for view, filenames in (
        ("billardlivegames", ("default.php",)),
        ("editclub", ("default.php", "default_details.php", "default_extended.php", "default_picture.php")),
        ("editperson", ("default.php",)),
        ("editprojectteam", ("default.php",)),
        ("editteam", ("default.php",)),
        ("rankingplayerbillard", ("default.php",)),
    ):
        excluded.update(legacy_layout_bridges(root, view, view.capitalize(), filenames, client="site"))
    return excluded


# Verified installer hashes for retired native HTML-view forwarding files.
SOURCE_RETIRED_VIEW_HASHES = {
    "admin/views/jlxmlexports/view.html.php": "0605b75007d8f742d99d63c136bffdeed081dec96db39404f5d8bdeb39c2a93c",
    "admin/views/season/view.html.php": "ad0c459bd6cb92840dbff33e1be44c3183a435f6b54687def664b61c98bd8f92",
    "admin/views/sportsmanagement/view.html.php": "83dd402b969309a1585c3ba61a797d8456acb8eec30d9491bff16ecf9f9f7145",
    "admin/views/treetonode/view.html.php": "b2f62ea815ba4e010a56ca28dc6e4c987159f5d4a840cf95aadb413fc5fdb6fd",
    'admin/views/agegroups/view.html.php': '1e1a3fe1388bd0dc5c844a7fffb020e0183bc549e31ed48d2b20fe0df5b1320b',
    'admin/views/clubnames/view.html.php': 'b56d14ac442bd34a94b9898beefd4ae6b7f943f13f3a60f229cfcda9784a8a91',
    'admin/views/clubs/view.html.php': '54c604964d39c8de8aa6e4ff09d977a0bc4dcfda66f5747d16ed6b668e9c7355',
    'admin/views/eventtypes/view.html.php': '8d4df5123d04e99ac224f6b4a6b48baaaa54c76c004adf4d32f3f528c1d49eac',
    'admin/views/leagues/view.html.php': '03268e9807f44c49a47aedc48225f855f888fa325e310c4abb5067c3ea5e9b6f',
    'site/views/json/view.html.php': '2ff22120193208c4ec01e740f488cafef45c683ef5d12e1ec75f699d9fbbac03',
    'site/views/player/view.html.php': '0307a19dc73cd8b511e680749648c90bf117094fe12dba914cb78d014807284e',
    'site/views/sishandball/view.html.php': '623a59f93fa9cd92b9d715b40b46f81d76cbeba6344d8ec0552de3e6b68e4f05',
    'site/views/teaminfo/view.html.php': 'f443ad1f323c6ef23e9c06738866af9c203f24fad9c3e0478ef5a71b9d5e2be7',
    'admin/views/rounds/view.html.php': 'b2ad14da643ce22984cf4df8391fdf6c9d4463537630a22ca59a3bf4a001a4f3',
    'admin/views/player/view.html.php': 'c73ffb36bf0233710ca8b1726ad1bfbe695f83023129d7bb8633634d29cadc29',
    'admin/views/jlxmlimports/view.html.php': '1a321d2ac436492d5ebe2d2097a465525090ac4dbf01173aa9b9a8e102206715',
    'site/views/teamplan/view.html.php': '862bafb55b2db55439c653ff05f8764bcbc3acc870e1322e2f374ef397d18584',
    'site/views/tournamentbracket/view.html.php': 'b8c023781ffd7eb6bd5318ca3400ff3f77c8125c9343d551a485ea359a4a1ee2',
    'site/views/sportsmanagement/view.html.php': '7453734bef0a55d39da903e48c84f5baebf919e926f2d9b73893c8c61e3eddb1',
    "admin/views/teams/view.html.php": "1bfdffd0498fc672779f4faa5fa3a2875cdf3be463bfbdd047307018fe6a7faf",
    "site/views/matchreport/view.html.php": "fd5664bed13bf89cc72b6dcb55f71d2b8166c7f0470352bb8daf6a9752ace9c0",
    "site/views/rankingplayerbillard/view.html.php": "b1c1ee825413b31f5d750599dac2ccf37642ec84f160c98e6c3b654374ff606e",
    "admin/views/currentseasons/view.html.php": "dbb1bbd098ba6d9f1542394ffffaecc5aa1997bfae12e0ae9347bd64220cbeac",
    "admin/views/extensions/view.html.php": "9ad9b04547f132d4182c3c181f673d09083b0cede5b904ff1da45ae6aba1e433",
    "admin/views/projects/view.html.php": "45cc14ab8aa58772f8516e69fc41b0ebfe4c1290d26e230c0d8f9237be5c13cc",
    "site/views/nextmatch/view.html.php": "eec7756a30b8d110a332f47edd034c23db992ce5bb48ea18ab9fd6556a3f8e3f",
    "site/views/rankingmatrix/view.html.php": "901e2fa86015696aaa7ad8e952f813a4f72d6ae721b93cdfdc7dbeff7947a383",
    "site/views/resultsmatrix/view.html.php": "0e9586246779c9e41b5dfdc0bc868489745894dde3b6cf3f5da9f9ba86b6a2b5",
    "site/views/resultsranking/view.html.php": "d316ef6be07aedfb35e516d234a01870ba513087c8bc7d37837557db827025ee",
    "site/views/rivals/view.html.php": "5eff79b6c6dcf3ca37f1ff86ac53bf77bc03cb99cfb2de796af2a4ff4c88266b",
    "site/views/teamstats/view.html.php": "0ebaeb03ff46c2d7e234ec608b8eb29c732353e88bfa706344d805489ca81552",
    "admin/views/cpanel/view.html.php": "3e105502b48e00eb15b38901ee46aff95a00af47d4765b0f1d12bd1ec5bb6165",
    "admin/views/divisions/view.html.php": "dd36584d95d515f465b26d7c674bb380fb33e3499ba3f863547f6524628abb27",
    "admin/views/jsmgcalendars/view.html.php": "9469f3b5546256ec988130514340656ed446cff022de283df7a4f4f74d0039a0",
    "admin/views/predictiongames/view.html.php": "e078d7afe6cc0becc5b93b4e5c105d9395bc724e39988f04e01338c4a1540fbc",
    "admin/views/specialextensions/view.html.php": "d268e4c8520c64a404355be1d6eea8edb7fe5055b79644447a347c989c1cfa61",
    "admin/views/transifex/view.html.php": "5b42dba0a826e8b570d415dfbefe2f5ed856a95e9dde604bed4ead026f536135",
    "site/views/billardlivegames/view.html.php": "a5b4d6e90d1f80cfe5d3916373f395178be78a4d7e2d8bc5bf552c92f7526059",
    "site/views/jltournamenttree/view.html.php": "08888099abc413044df87282f6bff22ead3d66ede9533e05a493976f546fe19b",
    "site/views/predictionuser/view.html.php": "a9661c1bd8c2858db7a59c97c6ddbc91e977acf734539c517d14ca5255f33536",
    "site/views/rankingalltime/view.html.php": "770b639653a51c0d05265a8734a126a539589a270ecd95ebe1d9abcfeefe7fec",
    "site/views/treetonode/view.html.php": "33ba294dfa2c3752689006b3e525ff0e1352e2d05f5e56c90e5b913f2bba8d7e",
    "site/views/uefawertung/view.html.php": "d4ad9a157cd63e2f5ca0a56447eb9ad8c8080f9fbfa9e2c01341a69666c6829e",
    'admin/views/agegroup/view.html.php': '473d3d4ca2c45f26c00535c5c5275f63aa20aaf18fa2b58db5f69c97103eaae0',
    'admin/views/close/view.html.php': 'ae86624e49fd832026d857efa6b89ec28c6dabc63150cfb0683759f92f141a1c',
    'admin/views/club/view.html.php': 'fb4a5320b7d876b65cd65015dffe729b2edadb9b4b28e64795c093f9feaafa3c',
    'admin/views/clubname/view.html.php': '0f2f6cbd4a1f79758e82654ba5fb5a7956368b870523f8f0e63c774286a05f21',
    'admin/views/division/view.html.php': 'ea6b8b5ab60f9b8d59d8ff751fa743716955c5e4a282d486817779f1b095a41e',
    'admin/views/eventtype/view.html.php': 'b8986b3a9978b59b49cebded421cb8132972ae73f1696e2cc2ab484a883e21d6',
    'admin/views/extrafield/view.html.php': 'c25e03fa48541d45b4c801416434ee5cb19072237d76edafaa6068c9a0e51b79',
    'admin/views/extrafields/view.html.php': 'ad6119b4ae3ad615efefa44dcd6fc3e80992c93e97a974bbdeca1c390ac6d794',
    'admin/views/fieldsets/view.html.php': '31307b103167423ce2025161d4487ab52176d7190181c91efab35219aa98185c',
    'admin/views/footer/view.html.php': '5ac16ad7b80ad6a4947adb7d35c6bf1b1859a1f202acdbae363e2bc6f57bae58',
    'admin/views/github/view.html.php': 'ff3a6a5501c0f7959b8f0ee2469140209e4a5bfa62426d16905585382c135dc8',
    'admin/views/githubinstall/view.html.php': '727e02e7d8296b87137e581175b270c9be7ca01f29a176d0d3eaa53ae8c899d0',
    'admin/views/jlextcountry/view.html.php': '26d625e5b97ecde7ca9875727ee1a7d3e9b0e27c7dbd9af2653109b22967ca02',
    'admin/views/league/view.html.php': '0a1308ae67b3a29456a89b58a7a32169fcbd1437f406ace65b3a0bb7525af77b',
    'admin/views/listheader/view.html.php': '3736070dd9abbd407813a09b8353dcee6eea6d2a0745ff16e81b1815d36f854c',
    'admin/views/matches/view.html.php': 'c5944025a52f1f529d6269e7920c4e6d9d0f15ae295b16ec287988dd62b25a5b',
    'admin/views/playground/view.html.php': '272c875e53c4053b72ddbba7ec53a95e198fe0a9a584fac6a55e6c7a6856b35c',
    'admin/views/playgrounds/view.html.php': '9219611c68e1c8a140c8f88037201642327e823b3487a6eb0dcb087cce3c49b2',
    'admin/views/position/view.html.php': '2bdc43e0023d5cda4f053a755afd5ab127861ec9f9fd65d6a463dea4f23784c5',
    'admin/views/seasons/view.html.php': '456227b24d1d6471cf85cd53e6c7e412e94f2e06b1b8760eae63c4a5596d196d',
    'admin/views/smimageimports/view.html.php': '707c0d21b58fea9545aa4da680cb924d500d6c78efe356eee21db0157474398f',
    'admin/views/smquote/view.html.php': '164cc469271fe33b03b936c57a699adcd36741d26fee05c38abf75ba2701b102',
    'admin/views/smquotes/view.html.php': '90b9d1dcdbe76c83d0394251687d8d52f8b333c69042f6367e9f15ab00afd08b',
    'admin/views/sportstype/view.html.php': '2f4a7ac0664881709fe22fcfb9eebf9194443e3f4090308de715d5ed08cfdd90',
    'admin/views/sportstypes/view.html.php': '8d84b3abdbc141435617220d1fac462a80c2425c28c9b41565b00a842c4f0fb0',
    'admin/views/statistic/view.html.php': '5f44a522738c455c627ce8d284359a054fdb44c2e17d30de1fd11c2968e8f977',
    'admin/views/statistics/view.html.php': 'a2926f4fc9dfdc9082613ef22cca55269a0a41f5292bee7f1b68f5423cbb75d3',
    'admin/views/team/view.html.php': '8d448b31f923477568e14b70a1b179bf83eb586dbe7e11de64f0375b7f22c160',
    'admin/views/template/view.html.php': '82b583c9a9ba645bbe4960a1f513e2c3bee74f0f4b94aa48a2ae1c1b30633701',
    'admin/views/templates/view.html.php': '3ff0f3abee316621cfb3c63a1462a60d5a17534ad6f75632c5a64b6ac66a200a',
    'admin/views/update/view.html.php': 'd37a575b4eb78d1ae291600300ed5ad706532257b0f78d3e33f004e5f18399c8',
    'admin/views/updates/view.html.php': 'd5c2ab13549927f50587aeb0ecade001b14d1cc80146f07e08600d3d12f4d612',
    "admin/views/jlextcountries/view.html.php": "d414e07adc31010e78ddc8fbfa056b15486bc6ef29c09a259cb437e804454c96",
    "admin/views/project/view.html.php": "f6d1fbff7727134783b05d95236e1d66fb676a92de4df669f963028e78334e47",
    "admin/views/projectteams/view.html.php": "156524f1b31dbd2ce2f18d1b9217094f65523f8e1d98e8b8ecfd1b5c27945ffb",
    'admin/views/databasetool/view.html.php': 'fb1b1654dd952d557121924c0adb6d9d64e6b3a7856c2399649490250e7b3d1e',
    'admin/views/imagehandler/view.html.php': '29a28c827e0015c2fd4cd35dbddf3155eb885e00aa4bd92761cd535013a3c7d7',
    'admin/views/imagelist/view.html.php': 'addee811b205b87cf5b64f475333f6ff182910783a51686422f960c1eef3bb7b',
    'admin/views/installhelper/view.html.php': 'd2f8b6a5e0b2a9aa57f5dca949ecb62edf34c710660cdc6379054fd089306751',
    'admin/views/jlextassociation/view.html.php': 'e492293d547fab15dd11c4c9c7ac30eb9c8c8750feb9e92a9787c8782f03c60a',
    'admin/views/jlextassociations/view.html.php': '42aa847f08a935861a76d868945dba726c410a6533e811b8d0f1ded23ff70d7e',
    'admin/views/jlextdbbimport/view.html.php': '5c38daf74086d9f5a93c87c7b396179e8e0ad0007223499d7ab61a14be83386d',
    'admin/views/jlextdfbkeyimport/view.html.php': '87f558a72a60be0a748d6393b03b38f4e1f4741339b3be4e8048ace11a72b2cf',
    'admin/views/jlextdfbnetplayerimport/view.html.php': 'ec4fb6468ecd70cd86370fb788beda68c4efd1f194d39e5368ff41035c80b3ab',
    'admin/views/jlextfederation/view.html.php': '079bc990b9514854b975283f073736fba25d75d2a939318c6e96c7039ab4a896',
    'admin/views/jlextfederations/view.html.php': '853db43d7e3fe69af08554810df902702c67dc7955a980015d3a1e977f17e831',
    'admin/views/jlexthandballnet/view.html.php': '38fe1197fc466c43b203bc1018d23fbc70b87008dd92b857dcc00319ffaa7401',
    'admin/views/jlextindividualsportes/view.html.php': 'b2868c0bae7c395b73437224e2bd017e5bd5aaed5b6556ee8021fdcf65e0788e',
    'admin/views/jlextlmoimports/view.html.php': '2f800a50fef90ea611980bcbd2c04e112e8b0b3f2c6ed5de68671362ccebd090',
    'admin/views/jlextprofleagimport/view.html.php': 'b7d77b78b55fc9f8d1795c2d50ae06e2419a768657618434e76e8c46687eae69',
    'admin/views/jlextsisimport/view.html.php': '0888d0c7bbb7264d8806d4c8a5439f99f6a2b82c639607fb6c7a1c66656412e0',
    'admin/views/jlxmlimport/view.html.php': '7c40e72f2aea198a2425e050b6085c581e1e6240f07b056e724195ff7d0311cf',
    'admin/views/joomleagueimport/view.html.php': '24d93f48150b39024875343c2b6eecd586d02bc8f7a44ef2e7535ea0e5afee71',
    'admin/views/joomleagueimports/view.html.php': '1e5aec04cb0860f53ab2dd42a1470193e255439fb8647c8d7af781b073ecef91',
    'admin/views/jsmgcalendar/view.html.php': 'f732715691ba206fa473eabbc91edf6a3d0ea9dd16108971d9aca7a4eb4321f8',
    'admin/views/jsmgcalendarimport/view.html.php': 'eeffc663b88140a90d2dd3706329582259a81b07b933fa360cd6aa699611ee17',
    'admin/views/jsmgooglecalendar/view.html.php': '45b335da22f5b150ee464ab89b2c5bf17c59431e24cff4dd5ea532281cb11460',
    'admin/views/predictiongroup/view.html.php': '85eb0e889909acdad853e703cbd8b9d83274df6e9905ae861de3cccbeb5aec38',
    'admin/views/predictionmember/view.html.php': '11574cd5825a23262cff5d45ee346a8f8132a148771053cdf6b2a3fb3d04f0cb',
    'admin/views/predictionproject/view.html.php': '7d859c2978172d9f73217e0367d0551e9bc4f3f2541d789ed7ca9761c2c97c23',
    'admin/views/predictions/view.html.php': 'd3f338c9d155c7fd6f8bc2aa2b82e6030e0081d6157d6a10c5ac920211674a9f',
    'admin/views/predictiontemplate/view.html.php': '0fcd0a952f950ce9b1926405440cf8f094a48b6794aa524f5555acd002e7a7cd',
    'admin/views/projectpositions/view.html.php': 'ace9f65e284123cc9cc7facf41915c511a07420c6c5ca09b51ff3253d52cb8f2',
    'admin/views/projectreferee/view.html.php': 'd72d1acde79c53afbede02bf10d6b0de1d29e936c5377cb11c21efd94bad92f1',
    'admin/views/projectreferees/view.html.php': 'ffd20265bf342c9ae2f58007e396d6a2d65ebb6ecc24e1201bd966a99f2105df',
    'admin/views/projectteam/view.html.php': '1e94ca8d94cc426dfc4d7cda2445fd32a51bb5ae5e0822976c7b163066088620',
    'admin/views/rosterposition/view.html.php': '31beccd12e626a7008274280e35d0d69d7cffa8084b73cc72389e15c5b39b868',
    'admin/views/rosterpositions/view.html.php': '5d7f5dadcefe248cf025abb50ff6f27893d8a615149dcf2d1010e38a81ea81ef',
    'admin/views/smextxmleditor/view.html.php': 'a34871fbf0e5e5295f23b0ce83902af48e1570276f74b7d5c73995b159936a18',
    'admin/views/smextxmleditors/view.html.php': 'f3df25e35ede37e71190e4ba0fb5d4ef06a4651767684187e77d70f26eb1ce0e',
    'admin/views/smquotestxt/view.html.php': 'a7d3e945f703441537784b625be33db8bb76cc9458bb14c04f32d6deca8f73f9',
    'admin/views/smquotetxt/view.html.php': '5613d1c3e67c3f2fa531561270dbc635680c94ed5779bf7414e1a565e5b63952',
    'admin/views/teamplayer/view.html.php': 'f08b9cc5049b79e9ca6a18f9d1f381359881737967f3c5581a74b49833739e28',
    'admin/views/treetomatchs/view.html.php': '7ae5cf2c9b6a788db5dd11dfea03cec378e6f0a252e90d960cede450c270578b',
    'admin/views/treetos/view.html.php': '418ea9437bbebd75829f78d05b7dcef9d103ec52f79abf772c66d48e3c153f6d',
    'site/views/jlxmlexports/view.html.php': 'e5e7ee2857889f89886689d2298cb9388cd673a830229d9a392add21f4a432d3',
    'admin/views/databasetools/view.html.php': '364d7c89bb2530f2a9d2cd6e4ea11d1946776a5525429bdbe4866fe1e75420d7',
    'admin/views/players/view.html.php': '2f4d0e508e0036d8c20f9da591ea1cdf3f3f967946559c33c62802bd038f1383',
    'admin/views/positions/view.html.php': '71804b4cd7814033e819fc1141b3da096474ae7cd7d337bf90a3831fbec04bd3',
    'admin/views/predictiongame/view.html.php': '0f2a145b02e91ad5dfbf699cd36af7c14620f6cd0669a1bb94ff0786aafacd76',
    'admin/views/predictiongroups/view.html.php': '76945d79b5dcdaf38f41a6d08f63511cc5cbcdb788d8c68f30136edb6d0447ff',
    'admin/views/predictionmembers/view.html.php': 'cfb3d44642a8f4ea34d04d92b07cdfee8433e3bf97fbdc6bf6dba03557e357c5',
    'admin/views/predictionrounds/view.html.php': 'b29d752967b5c62b54db9c96128d38baa11432fcfc01d79f0c454612e7eb4d9e',
    'admin/views/predictiontemplates/view.html.php': '039b88e5266a8b591e23d90dad66d6554f50145cafebb389ff229c06caa1900e',
    'admin/views/round/view.html.php': '151e30290d74157262fa2f955703c31a2179901a3b47ea09398e78b8f9e9b584',
    'admin/views/sportsmanagements/view.html.php': '2b7beb174b69b41822c78256aa6481bff1786f05ced91a02ef217f9213fb864c',
    'admin/views/teamplayers/view.html.php': '4dcf460f7d80465b2f4841dcb230a956e10369c55782aa19dce65d4dc28ffe3b',
    'admin/views/treeto/view.html.php': '20f54bd70be141d727ad78b08b6ad28bcbd9e6822ecc4dcbd31e03f20fedb7be',
    'admin/views/treetonodes/view.html.php': '105c6242337bd93471cd311431399794722ad6eb0c1be99a425c296c6efea501',
}


def reviewed_site_view_bridges(root, extended=False):
    """Select proven frontend HTML bridge files with unambiguous lazy aliases."""
    # All 14 initial aliases passed 50171929574; eight more passed 50260902452.
    # The extended argument remains for callers of the earlier reduced-package API.
    loader = root / "site/src/Legacy/LegacySiteViewAliases.php"
    provider = root / "admin/services/provider.php"
    bootstrap = root / "site/sportsmanagement.php"
    if any(not p.is_file() or p.is_symlink() for p in (loader, provider, bootstrap)):
        return set()
    registry = loader.read_text(encoding="utf-8")
    match = re.search(r"private const REVIEWED_HTML_ALIASES = \[(.*?)\];", registry, re.S)
    if not match or "function register()" not in registry:
        return set()
    registered = set(re.findall(r"'([A-Za-z][A-Za-z0-9]*)'", match.group(1)))
    if any("LegacySiteViewAliases::register();" not in p.read_text(encoding="utf-8")
           for p in (provider, bootstrap)):
        return set()
    excluded = set()
    names = ("Jlxmlexports", "Json", "Nextmatch", "Player", "Rankingalltime",
                 "Rivals", "Sishandball", "Sportsmanagement", "Teaminfo", "Teamplan",
                 "Teamstats", "Tournamentbracket", "Treetonode", "Uefawertung",
                 "Billardlivegames", "Rankingplayerbillard", "Jltournamenttree", "Matchreport",
                 "Predictionuser", "Rankingmatrix", "Resultsmatrix", "Resultsranking")
    for view in names:
        relative = PurePosixPath("site/views") / view.lower() / "view.html.php"
        source = root / relative
        native = root / "site/src/View" / view / "HtmlView.php"
        if view not in registered or not native.is_file() or native.is_symlink():
            continue
        # A future RAW/PDF view or alternate entry point invalidates the omission.
        if (any(p != source for p in source.parent.glob("view.*.php"))
                or any(p != native for p in native.parent.glob("*View.php"))):
            continue
        if not source.exists() and not source.is_symlink() and str(relative) in SOURCE_RETIRED_VIEW_HASHES:
            excluded.add(relative)
            continue
        if not source.is_file() or source.is_symlink():
            continue
        code = source.read_text(encoding="utf-8")
        code = re.sub(r"\A<\?php\s*", "", code, count=1)
        code = re.sub(r"\A(?:\s*/\*\*(?:(?!\*/)[\s\S])*\*/\s*)+", "", code)
        prefix = (
            r"\defined('_JEXEC') or die;" + "\n\n"
            "require_once __DIR__ . '/../../src/Legacy/LegacySiteViewAliases.php';\n\n"
            r"\Diddipoeler\Component\SportsManagement\Site\Legacy\LegacySiteViewAliases::load('"
            + view + "', 'Html', '"
        )
        code = code.strip()
        if code.startswith(prefix) and code[len(prefix):].lower() == ("sportsmanagementView" + view + "');").lower():
            excluded.add(relative)
    return excluded


def reviewed_administrator_view_bridges(root, extended=False):
    """Select exact reviewed administrator HTML view forwarders."""
    excluded = set()
    registry = root / "admin/src/Legacy/LegacyAdministratorViewAliases.php"
    aliases = root / "admin/src/Legacy/LegacyAdministratorMvcAliases.php"
    if any(not p.is_file() or p.is_symlink() for p in (registry, aliases)):
        return excluded
    # Eight view bridges passed reduced installation run 49502063464.
    names = ("agegroups", "projectteams", "teams", "leagues",
             "clubs", "players", "positions", "sportstypes")
    # Twelve additional view bridges passed reduced installation run 49503748942.
    names += ("seasons", "divisions", "eventtypes", "extrafields", "jlextcountries", "clubnames", "jlextassociations", "jlextfederations", "rosterpositions", "statistics", "matches", "rounds")
    # Four additional view bridges passed reduced installation run 49578590843.
    names += ("predictiongames", "currentseasons", "databasetools", "projectreferees")
    # Five additional view bridges passed reduced installation run 49580050890.
    names += ("predictiongroups", "predictiontemplates", "predictionrounds", "templates", "smquotes")
    # Six additional view bridges passed reduced installation run 49585099079.
    names += ("playgrounds", "projects", "predictionmembers", "jsmgcalendars", "treetos", "sportsmanagements")
    # Both view bridges passed reduced installation run 49597513954.
    names += ("teamplayers", "smquotestxt")
    # Ten edit forms passed on both Joomla versions in run 49749821914.
    names += ("agegroup", "season", "eventtype", "position", "sportstype", "rosterposition", "extrafield", "jlextcountry", "jlextassociation", "clubname")
    # Both edit forms passed the Joomla 5/6 reduced matrix (49771028205).
    names += ("statistic", "division")
    # All 61 further aliases passed the Joomla 5/6 reduced matrix (50147508979).
    names += ("project", "round", "club", "team", "player", "league", "playground", "jlextfederation")
    names += (
        "close", "cpanel", "databasetool", "extensions", "fieldsets", "footer",
        "github", "githubinstall", "imagehandler", "imagelist", "installhelper", "jlextdbbimport",
        "jlextdfbkeyimport", "jlextdfbnetplayerimport", "jlexthandballnet", "jlextindividualsportes", "jlextlmoimports", "jlextprofleagimport",
        "jlextsisimport", "jlxmlexports", "jlxmlimport", "jlxmlimports", "joomleagueimport", "joomleagueimports",
        "jsmgcalendar", "jsmgcalendarimport", "jsmgooglecalendar", "listheader", "predictiongame", "predictiongroup",
        "predictionmember", "predictionproject", "predictions", "predictiontemplate", "projectpositions", "projectreferee",
        "projectteam", "smextxmleditor", "smextxmleditors", "smimageimports", "smquote", "smquotetxt",
        "specialextensions", "sportsmanagement", "teamplayer", "template", "transifex", "treeto",
        "treetomatchs", "treetonode", "treetonodes", "update", "updates",
    )
    # An omitted bridge must have a lazy alias as well as a native class file.
    registry_code = aliases.read_text(encoding="utf-8")
    marker = "// Native HTML views replace"
    if marker not in registry_code:
        return excluded
    section = registry_code.split(marker, 1)[1].split("] as $name)", 1)[0]
    registered = set(re.findall(r"'([A-Za-z][A-Za-z0-9]*)'", section))
    for name in names:
        if name.capitalize() not in registered:
            continue
        relative = PurePosixPath("admin/views") / name / "view.html.php"
        source = root / relative
        target = root / "admin/src/View" / name.capitalize() / "HtmlView.php"
        if not target.is_file() or target.is_symlink():
            continue
        if not source.exists() and not source.is_symlink() and str(relative) in SOURCE_RETIRED_VIEW_HASHES:
            excluded.add(relative)
            continue
        if not source.is_file() or source.is_symlink():
            continue
        code = source.read_text(encoding="utf-8")
        code = re.sub(r"\A<\?php\s*", "", code, count=1)
        # Strip only leading complete documentation blocks, never executable code.
        code = re.sub(r"\A(?:\s*/\*\*(?:(?!\*/)[\s\S])*\*/\s*)+", "", code)
        expected = (
            r"\defined('_JEXEC') or die;" + "\n\n"
            "require_once __DIR__ . '/../../src/Legacy/LegacyAdministratorViewAliases.php';\n\n"
            r"\Diddipoeler\Component\SportsManagement\Administrator\Legacy\LegacyAdministratorViewAliases::load('"
            + name.capitalize() + "', 'sportsmanagementView" + name + "');"
        )
        if code.strip().lower() == expected.lower():
            excluded.add(relative)
    return excluded


def reviewed_site_model_bridges(root, extended=False):
    """Select exact forwarding-only files for the experimental site model reduction."""
    excluded = set()
    registry = root / "site/src/Legacy/LegacySiteModelAliases.php"
    if not registry.is_file() or registry.is_symlink():
        return excluded
    # Seven bridges passed all reduced installations in run 49367033837.
    names = ("about", "allclubs", "allleagues", "allpersons", "allplaygrounds",
             "allprojects", "allteams")
    # Fourteen further bridges passed reduced installation run 49368546743.
    names += ("allprojectrounds", "event", "hitlist", "eventsranking", "clubplan",
              "curve", "matrix", "resultsranking", "clubinfo", "teaminfo",
              "teamplan", "nextmatch", "person", "roster")
    # Thirteen further bridges passed reduced installation run 49391606602.
    names += ("rankingalltime", "rosteralltime", "stats", "statsranking", "statsrankingteams",
              "staff", "referee", "teamstats", "teamstree", "rivals", "sishandball",
              "tournamentbracket", "jltournamenttree")
    # Passed reduced installation run 49492113103.
    names += ("ical", "jsonfeed", "leaguechampionoverview", "predictionentry", "predictionranking")
    # Passed reduced installation run 49502063464.
    names += ("predictionresults", "predictionrules", "predictionusers", "predictionuser",
              "scoresheet", "uefawertung", "updsportsmanagement")
    # All reduced installations passed in run 49777720757.
    names += ("clubs", "teams", "referees", "playground", "treetonode")
    for name in names:
        relative = PurePosixPath("site/models") / (name + ".php")
        source = root / relative
        target_name = "RankingalltimeCalculatorModel.php" if name == "rankingalltime" else name.capitalize() + "Model.php"
        target = root / "site/src/Model" / target_name
        if not target.is_file() or target.is_symlink():
            continue
        if not source.exists() and not source.is_symlink() and retired_mvc_alias_registered(root, relative, target.stem):
            excluded.add(relative)
            continue
        if not source.is_file() or source.is_symlink():
            continue
        code = source.read_text(encoding="utf-8")
        code = re.sub(r"\A<\?php\s*", "", code, count=1)
        code = re.sub(r"\A/\*\*.*?\*/\s*", "", code, count=1, flags=re.S)
        expected = (
            "defined('_JEXEC') or die;\n\n"
            "require_once __DIR__ . '/../src/Legacy/LegacySiteModelAliases.php';\n\n"
            r"\Diddipoeler\Component\SportsManagement\Site\Legacy\LegacySiteModelAliases::load('"
            + name + "');"
        )
        if code.strip().lstrip("\\") == expected:
            excluded.add(relative)
    return excluded


def reviewed_site_controller_bridges(root, extended=False):
    """Select exact reviewed site controller forwarders for reduced packages."""
    excluded = set()
    registry = root / "site/src/Legacy/LegacySiteControllerAliases.php"
    if not registry.is_file() or registry.is_symlink():
        return excluded
    names = ("allpersons", "eventsranking", "jlxmlexports", "predictionentry",
             "predictionranking", "predictionresults", "predictionusers", "treetonode", "uefawertung")
    # Passed reduced installation run 49492113103.
    names += ("editmatch", "editperson", "imagehandler", "predictiongame", "results", "updsportsmanagement")
    # Singular historical entry point passed reduced installation (49790142789).
    names += ("predictionuser",)
    for name in names:
        relative = PurePosixPath("site/controllers") / (name + ".php")
        source = root / relative
        target_name = "PredictionusersController.php" if name == "predictionuser" else name.capitalize() + "Controller.php"
        target = root / "site/src/Controller" / target_name
        if not target.is_file() or target.is_symlink():
            continue
        if not source.exists() and not source.is_symlink() and retired_mvc_alias_registered(root, relative, target.stem):
            excluded.add(relative)
            continue
        if not source.is_file() or source.is_symlink():
            continue
        code = source.read_text(encoding="utf-8")
        code = re.sub(r"\A<\?php\s*", "", code, count=1)
        code = re.sub(r"\A/\*\*.*?\*/\s*", "", code, count=1, flags=re.S)
        expected = (
            "defined('_JEXEC') or die;\n\n"
            "require_once __DIR__ . '/../src/Legacy/LegacySiteControllerAliases.php';\n\n"
            r"\Diddipoeler\Component\SportsManagement\Site\Legacy\LegacySiteControllerAliases::load('"
            + name + "');"
        )
        if code.strip().lstrip("\\") == expected:
            excluded.add(relative)
    return excluded


def form_signature(element, root=False):
    """Compare XML semantics while ignoring formatting and migrated root paths."""
    attributes = dict(element.attrib)
    if root:
        for key in ("addfieldpath", "addrulepath", "addfieldprefix"):
            attributes.pop(key, None)
    return (element.tag, sorted(attributes.items()), (element.text or "").strip(),
            [(form_signature(child), (child.tail or "").strip()) for child in element])


def reviewed_admin_migrated_forms(root):
    """Review native forms whose only differences are formatting and field routing."""
    excluded = set()
    custom = {
        "projectteam": {"playgroundlist2", "finaltablerank", "extensionradiobutton"},
        "predictionproject": {"projectteamlist"},
        "predictionround": set(),
        "predictiontemplate": set(),
        "agegroup": {"country", "sportstypelist"},
        "season": set(),
        "round": {"extensionradiobutton"},
        "predictiongroup": set(),
        "projectposition": set(),
        "projectreferee": {"projectpositionreferee"},
        "division": {"parentdivision"},
        "position": {"sportstypelist", "parentposition"},
        "sportstype": set(),
        "rosterposition": {"country"},
        "statistic": {"sportstypelist", "statstypelist"},
        "jlextcountry": {"federationslist"},
    }
    core = {"number", "hidden", "radio", "text", "user", "media", "editor", "calendar", "list", "imagelist", "textarea"}
    prefix = r"Diddipoeler\Component\SportsManagement\Administrator\Field"
    for name, fields in custom.items():
        relative = PurePosixPath("admin/models/forms") / (name + ".xml")
        old, new = root / relative, root / "admin/forms" / (name + ".xml")
        if any(not p.is_file() or p.is_symlink() for p in (old, new)):
            continue
        try:
            legacy, native = ET.parse(old).getroot(), ET.parse(new).getroot()
        except ET.ParseError:
            continue
        if legacy.tag != "form" or native.tag != "form":
            continue
        if any(key in node.attrib for node in native.iter()
               for key in ("addfieldpath", "addrulepath")):
            continue
        if fields and native.get("addfieldprefix") != prefix:
            continue
        if any(node.get("addfieldprefix", prefix) != prefix for node in native.iter()):
            continue
        if any(node.get("addruleprefix") for node in native.iter()):
            continue
        if any(node.get("validate") for node in native.iter("field")):
            continue
        if any(node.get("type", "").lower() not in core | fields for node in native.iter("field")):
            continue
        if any(not path.is_file() or path.is_symlink() for path in
               (root / "admin/src/Field" / (field.capitalize() + "Field.php") for field in fields)):
            continue
        if form_signature(legacy, root=True) == form_signature(native, root=True):
            excluded.add(relative)
    return excluded


def reviewed_admin_form_duplicates(root):
    """Select identical legacy XML forms with verified native counterparts."""
    excluded = set()
    for name in ("jsmgcalendar", "predictionround", "predictiontemplate", "predictionproject", "projectteam",
                 "team", "playground"):
        relative = PurePosixPath("admin/models/forms") / (name + ".xml")
        old, new = root / relative, root / "admin/forms" / (name + ".xml")
        if any(not p.is_file() or p.is_symlink() for p in (old, new)):
            continue
        # Initially exclude only byte-identical copies; migrated forms with
        # different field metadata require a separate runtime review.
        if old.read_bytes() == new.read_bytes():
            excluded.add(relative)
    return excluded


# These five byte-identical copies passed real reduced Joomla 5/6 installations
# (51283307011) and are now retired from the source tree. Keep the comparison
# guard for a restored original; never prune a locally customised XML file.
SOURCE_RETIRED_SITE_FORMS = tuple(
    "site/models/forms/" + name + ".xml"
    for name in ("editperson", "editteam", "editprojectteam", "editmatch", "updsportsmanagement")
)


def native_site_form_is_valid(root, relative):
    new = root / "site/forms" / PurePosixPath(relative).name
    if not new.is_file() or new.is_symlink():
        return False
    prefix = r"Diddipoeler\Component\SportsManagement\Administrator\Field"
    core = {"hidden", "text", "user", "list", "calendar", "textarea", "editor", "number", "media", "sql"}
    try:
        native = ET.parse(new).getroot()
    except ET.ParseError:
        return False
    if native.tag != "form" or native.get("addfieldprefix") != prefix:
        return False
    if any(key in node.attrib for node in native.iter() for key in ("addfieldpath", "addrulepath")):
        return False
    fields = {node.get("type", "").lower() for node in native.iter("field")} - core
    paths = (root / "admin/src/Field" / (field.capitalize() + "Field.php") for field in fields)
    return all(path.is_file() and not path.is_symlink() for path in paths)


def reviewed_site_form_duplicates(root):
    """Select identical restored legacy site forms with verified native counterparts."""
    excluded = set()
    for name in SOURCE_RETIRED_SITE_FORMS:
        relative = PurePosixPath(name)
        old, new = root / relative, root / "site/forms" / relative.name
        if not old.is_file() or old.is_symlink() or not native_site_form_is_valid(root, relative):
            continue
        if old.read_bytes() == new.read_bytes():
            excluded.add(relative)
    return excluded


# Reviewed differences are intentional native migrations, not XML equivalence.
# Pin both Git blob identities so future edits require a fresh review.
REVIEWED_NATIVE_FORM_REVISIONS = {
    # Native member form removes obsolete presentation and empty required attributes.
    "predictionmember": ("c843add7fab9e4712239103efc358c41d1bf1390", "f8c23acd22538bc9aeba584115e76ea5b4734b02"),
    # Native player form specifies the existing person image target folder.
    "player": ("a98bee95a61948864a605e4a13df706ad1e73c4d", "0582d128d36093e02c81816f52e2202852e021e4"),
    # Native project form retains custom fields and uses namespaced validation rules.
    "project": ("dd59d18a5e0428a314de6672097805041aef3bfb", "46e10cdb37ab3daf4cb22eaa1d2d5085bc7e6a24"),
    # Native club and league forms specify the media target directories.
    "club": ("7f831c379d34b08bc623e3941cf26e1afadf38c8", "48ca090c55ba37710651d8ad026138855a03b17e"),
    "league": ("61b570059c997e355a9e4ad8032aceb4b49056fd", "b6bd48bedde8b1361a38fd705dd41f0aec32ca50"),
    # Removed obsolete empty required attributes, media presentation and empty tab.
    "agegroup": ("c5fa262f0e14847b047110d1924f5fc255162ceb", "5d1f6efa6a1def5d19a5eec29b73ed23d44597a9"),
    # Simplified legacy styling and descriptions.
    "season": ("09125ca7299382818226484793330c2eb51fcb61", "5f6f35730bf75f9bd1c8323422beb9dba9c4f3e4"),
    # Native default is an existing option rather than the old unmatched zero.
    "predictionround": ("b4967e970c5a27db8f4b472659f6661b9f661763", "182cdae915e066c3f7d7b26b436bf04d4dcc4519"),
    # Native radio switchers replace the legacy extension field.
    "sportstype": ("e605836e4f4495d1fa418c47ee4bc120e9480e44", "e78ce95ab506c5d0731c8996aebc7777b50fa59d"),
    # Native field namespace and nested legacy element-path removal.
    "eventtype": ("d654615fd6db3072378cfd2346dbec74db3b1e17", "c75bb60f59ffee1bbf118c3d085943e78fd9a302"),
    # Native field namespace replaces stray legacy XML text.
    "extrafield": ("6b2bccb43a7958de51578e31af2c2c1a874636d3", "6636f96ed0f5a70aa934d294923ee1743ed4dca3"),
}


def git_blob_identity(data):
    return hashlib.sha1(b"blob " + str(len(data)).encode("ascii") + b"\0" + data).hexdigest()


def reviewed_admin_form_revisions(root):
    """Trial only exact reviewed old/native pairs; never infer equivalence."""
    excluded = set()
    for name, identities in REVIEWED_NATIVE_FORM_REVISIONS.items():
        relative = PurePosixPath("admin/models/forms") / (name + ".xml")
        old, new = root / relative, root / "admin/forms" / (name + ".xml")
        if any(not p.is_file() or p.is_symlink() for p in (old, new)):
            continue
        if tuple(git_blob_identity(p.read_bytes()) for p in (old, new)) != identities:
            continue
        try:
            native = ET.parse(new).getroot()
        except ET.ParseError:
            continue
        if native.tag != "form" or any(key in node.attrib for node in native.iter()
                                       for key in ("addfieldpath", "addrulepath")):
            continue
        if (native.text or "").strip():
            continue
        excluded.add(relative)
    return excluded


# Only exact, reviewed forwarding files are candidates for the reduced package.
REVIEWED_FORM_BRIDGES = {
    "country": ("CountryField", "7a710429f650a801cf94cbdb245e4c405f068615"),
    "sportstypelist": ("SportstypelistField", "e476fbe9135a6fef6bf522c60e373cb7cdc29dec"),
    "parentdivision": ("ParentdivisionField", "e2740a7ff68c95a7471645074c9c7b02f0221d76"),
    "extensionradiobutton": ("ExtensionradiobuttonField", "a981ac6d209c1ec004b2d23f2ccc6b5a035a543d"),
    "leaguelist": ("LeaguelistField", "1a0f0c53d1da157aa3e4029b787716e5e72366f7"),
    "seasonlist": ("SeasonlistField", "e95e0afe86183196a10103b98cdedc6bc62c9f2e"),
    "templatelist": ("TemplatelistField", "14bd93ddbaaaeb22fc868f43d80dceea6c153814"),
    "kunenacategorylist": ("KunenaCategoryListField", "7dd075a8615d5ea785f8a4c2c335a732ad0a37c9"),
    "extensionlist": ("ExtensionlistField", "f4f3d1643dc62337b8ace4bc2cc7c778dd0fadc7"),
    "gcalendar": ("GcalendarField", "b5c9325ad15b4d7307d145cc09d13c117fbdaae5"),
    "currentround": ("CurrentroundField", "0b94313301af389fc816817c089f31cad40425c0"),
    "favteam": ("FavteamField", "ff3cfb1147dfb6f374d1cdb1ac004959c76e2ab4"),
    "jlgcolor": ("JlgcolorField", "f38c553c871d1e8f0b6e4d2f14001ee36fedb069"),
    "dependsql": ("DependsqlField", "d61d625f82dfec03580233d2a578bb3feefea86e"),
    "statstypelist": ("StatstypelistField", "6e1d84453041f7a617a966f68c7a1d4e9c3f75f1"),
    "federationslist": ("FederationslistField", "aad6ebb5fcb8e2b632713ef4acbf71e67db66a34"),
    "playgroundlist2": ("Playgroundlist2Field", "884f07ca345b9c6947647a79af75437852bf0ee9"),
    "clublist": ("ClublistField", "811ded4ebd1cdcf1a22ccbfa64e770e9e38479df"),
    "projectteamlist": ("ProjectteamlistField", "841d8b43ca6cfcf1e9b4de1af49f3367ffa76529"),
    "finaltablerank": ("FinaltablerankField", "a1d018a1ddce0a18cf0c7457c377b0f79fc07f63"),
    "superiorzero": ("SuperiorzeroRule", "1b3549ea4cd456cb667d0f90bf56f772321c6199"),
    "time": ("TimeRule", "4640974809b702bcaf210572e1fc0f825fd45843"),
}


# Exact source hashes from the verified installer cleanup inventory. The
# original Git blob identities above still guard a restored source copy.
SOURCE_RETIRED_FORM_BRIDGE_HASHES = {
    'admin/models/fields/clublist.php': '820a88e5abdc5747b45e162bc26907af5a23c54b9b0bddd080fc3bfa759a0d7c',
    'admin/models/fields/country.php': 'c98c8593bf2f0f385c897897ef2348bd6812d3a8fb50e62d4af601e201aabd59',
    'admin/models/fields/currentround.php': 'a6c23c177ecdc2665cb013f2ef73dbefe8dc372d8f41a0a1f67b70bddc4bb7d7',
    'admin/models/fields/dependsql.php': 'bf995db91426028d1e8398c9c3cf2880ccff36ef4d82b0cb58eeff4b2608487b',
    'admin/models/fields/extensionlist.php': '7ca827e37f99fbb18058c8319b7db401e9fa86b10e32f1386ceaa180839c01a5',
    'admin/models/fields/extensionradiobutton.php': '9f27b4a1406ef7661c33af690217bdbe775d502f34ea519fbcbd3cf468d7f653',
    'admin/models/fields/favteam.php': 'f6b969fabdeeda4389f9417518973f0add29eb4a237a8cda7a69b7e484b0cc84',
    'admin/models/fields/federationslist.php': 'f880def19bb87e39e2d80d109198c008c4822dba6a9ef522060b8bf0842f61a4',
    'admin/models/fields/finaltablerank.php': 'c70bab3f01a29031ba911b9a836d8df69f056fcee6f2d7443303739963fe4eb1',
    'admin/models/fields/gcalendar.php': 'de9342fab60e1483bcf0166793f5ffe0df267496a52eb7a05c5beb832e3044ab',
    'admin/models/fields/jlgcolor.php': '4509cda66cae762408b48aff1ab0c152aa5182e2064c91cb98051d0656711dc8',
    'admin/models/fields/kunenacategorylist.php': '9847f7dcd4d62dcf865a6f3962f319d4ab5a8d94b32bf782db14e7063bb09b4e',
    'admin/models/fields/leaguelist.php': 'cc4382e2d80a523082c4322825a6a9caa42a5e8c7f1143550c968a50fb5cf1e3',
    'admin/models/fields/parentdivision.php': '9d6dc19a3ac3ffa0dbb89b163c14fd601518bd176a3696acd294121243861e2b',
    'admin/models/fields/playgroundlist2.php': 'f13aceaec2221ceda197c6daf100907ab504abbf901575ec8a3f6d4926009aae',
    'admin/models/fields/projectteamlist.php': 'f1c5b1509e4b5398f926bfc88951a59552653c44f5fc702bc70d8212dc70d3ec',
    'admin/models/fields/seasonlist.php': 'dd70710ac1e2cf0cf722e8dddc26c8dfc5e715bd0752138b9b9fb6e67149d227',
    'admin/models/fields/sportstypelist.php': '513244158c7fc24779a5bf10f9aa5d4f1dc1adb39ce4b1173fb97042cd629e79',
    'admin/models/fields/statstypelist.php': '9c97d9af433e8741abeb61e5e890a9d2c01c737a49bf603b5d7d40d81e07a756',
    'admin/models/fields/templatelist.php': 'e58dd09fa7d79892bc6824fce649d09feefde024d600547490ed686b04618773',
    'admin/models/rules/superiorzero.php': '2d3418d0ed73adb422939b1cf175159695856067ccc3042a9a801c3cb6e806d2',
    'admin/models/rules/time.php': '4803ff841aeeb0216f16dfe52b11be1f0e745ad1e2e715b443b5e7a7b0f85fc5',
}


def native_form_bridge_target(root, relative):
    """Return a verified PSR-4 field/rule target and alias registry mapping."""
    relative = PurePosixPath(relative)
    reviewed = REVIEWED_FORM_BRIDGES.get(relative.stem)
    if reviewed is None:
        return None
    target, _ = reviewed
    kind = "Rule" if target.endswith("Rule") else "Field"
    if relative != PurePosixPath("admin/models") / (kind.lower() + "s") / (relative.stem + ".php"):
        return None
    registry = root / "admin/src/Legacy/LegacyFormAliases.php"
    native = PurePosixPath("admin/src") / kind / (target + ".php")
    if any(not p.is_file() or p.is_symlink() for p in (registry, root / native)):
        return None
    mapping = registry.read_text(encoding="utf-8")
    expected = "'jform" + kind.lower() + relative.stem + "' => '" + kind + r"\\" + target + "'"
    return native if expected in mapping else None


def reviewed_admin_form_bridges(root):
    """Select restored exact legacy field/rule forwarders with native aliases."""
    excluded = set()
    for path in SOURCE_RETIRED_FORM_BRIDGE_HASHES:
        relative = PurePosixPath(path)
        source = root / relative
        if not source.is_file() or source.is_symlink() or native_form_bridge_target(root, relative) is None:
            continue
        _, identity = REVIEWED_FORM_BRIDGES[relative.stem]
        if git_blob_identity(source.read_bytes()) == identity:
            excluded.add(relative)
    return excluded


# SHA-256 values from the verified standard installer cleanup inventory.
# Retain the exact pre-retirement hashes so an upgrade still deletes only
# unchanged installed files. A modified/restored source file is never covered
# by the absent-source inventory.
SOURCE_RETIRED_ADMIN_FORMS = {
    'admin/models/forms/agegroup.xml': 'cc9218bd080ae7565870fc6025241c7557f9d566f38a05bb7265a28a129b2424',
    'admin/models/forms/club.xml': 'cf19af9b8dbc7ba25be85356df624826cdbb02517082026d0afb2cbcb90a2949',
    'admin/models/forms/division.xml': 'c8e24bb794dcf707dbfef299da89c220942c71eea024ddda55a4e62fb5af535a',
    'admin/models/forms/eventtype.xml': '187e5b2b540719c70da933f66191f526a4fce32d280968cce1ca86bcccc2c1a5',
    'admin/models/forms/extrafield.xml': '5991c8d2b9cba6d1cbdc7cd83aaa56fb1d7d7d396eb72b5e50675183da11c036',
    'admin/models/forms/jlextcountry.xml': '8b659d31d58c66c2fefda9f055df111c297341ed38d919bcdaa5b0d4a5a1d0a6',
    'admin/models/forms/jsmgcalendar.xml': 'a79a4c0826dcfa2ec73220434b728511cb76f17b492a7a7538d29673e2db6732',
    'admin/models/forms/league.xml': '37b81d664027058820cb3d20ad58230d68720d1c4c1eeee39045931f10cf75ed',
    'admin/models/forms/player.xml': '7575ec6568741aa045c4cb1e685c2ca74017282d19ea5d529a1354a450ba22ca',
    'admin/models/forms/playground.xml': '61fce5a9f9fb3eb4587bbd503bf2f8e88c13debafa51184011a50a1654e17ca2',
    'admin/models/forms/position.xml': 'f2c00f69a6d73ca334e5472bc790119fba1a0d62c8aa49b4ecd2f35180d664dc',
    'admin/models/forms/predictiongroup.xml': '69f41afa6213f6f1f1c4374143c1791c0b66301be116886cc3b19716084b3adb',
    'admin/models/forms/predictionmember.xml': '95648ca5073187cd315213493ba3753f745b1f710fd4ed173055f82c45106ef8',
    'admin/models/forms/predictionproject.xml': 'f53883428fbeab25d2d1267aacb85e1a828554d5d5998074f7bd2f58123a752a',
    'admin/models/forms/predictionround.xml': '9a60f4e4e937e7803f3e3f51364d14fdc8b2396cf7e0ce8d8446379b16715138',
    'admin/models/forms/predictiontemplate.xml': '1fb9e11e4b8d3ae0d050eae02fc771e28d907076623438791e4e9211b244a8df',
    'admin/models/forms/project.xml': '52e4afacfa58ed04f0b0685df0b4a42a95b45f1a13dbec98b1e6bf2ef618b459',
    'admin/models/forms/projectposition.xml': '0f1403c355ef52924e200ed42e8bde1ade30f075c9a86fda6404c9e8a73e8406',
    'admin/models/forms/projectreferee.xml': '94d43b2429a5c71fc555c27a224805f29bf354a49826af4abaae489bd915acb3',
    'admin/models/forms/projectteam.xml': 'b861c2ce3fba34f072b2a3a5154b3ee682b9c13b5da993425d1bfeda7fe016f0',
    'admin/models/forms/rosterposition.xml': '7ad2843e565ed6b9c19b0004b1644328228723f15e6177a2bb58675d0c33d2fe',
    'admin/models/forms/round.xml': '5071d37e2e8b1b0b5b451221f02b6285f7098727b16144740360c89fcf9cc119',
    'admin/models/forms/season.xml': '695037beff02628cc17eb2c443fc0d0a2e452749b4f822db20564fa9c45933e6',
    'admin/models/forms/sportstype.xml': 'fbf317208a68794f2656b4c10b71abd883cc5b07ce037bc9e4640369830dc144',
    'admin/models/forms/team.xml': '1d7ddf19f9cb2c5c5112a049a0089a8a656dfe6493cb5d7d1f215f0449596ffa',
}


def standard_admin_form_exclusions(root):
    """Select restored reviewed form copies using the original guards."""
    return ((reviewed_admin_form_duplicates(root) | reviewed_admin_migrated_forms(root)
             | reviewed_admin_form_revisions(root))
            & {PurePosixPath(path) for path in SOURCE_RETIRED_ADMIN_FORMS})


def source_retired_cleanup_inventory(root):
    """Keep cleanup hashes for source-retired files with valid native targets."""
    inventory = {}
    for path, digest in SOURCE_RETIRED_ADMIN_FORMS.items():
        old, native = root / path, root / "admin/forms" / PurePosixPath(path).name
        if old.exists() or old.is_symlink() or not native.is_file() or native.is_symlink():
            continue
        try:
            form = ET.parse(native).getroot()
        except ET.ParseError:
            continue
        if form.tag == "form" and not any(
                "addfieldpath" in node.attrib or "addrulepath" in node.attrib for node in form.iter()):
            inventory[path] = digest
    for path, digest in SOURCE_RETIRED_FORM_BRIDGE_HASHES.items():
        old = root / path
        if not old.exists() and not old.is_symlink() and native_form_bridge_target(root, path) is not None:
            inventory[path] = digest
    return inventory


def legacy_cleanup_inventory(root, redundant):
    """Record exact hashes of omitted PHP forwarders and approved native forms."""
    inventory = {}
    approved_forms = standard_admin_form_exclusions(root)
    retired_layouts = set()
    retired_layout_hashes = SOURCE_RETIRED_ADMIN_LAYOUTS | SOURCE_RETIRED_SITE_LAYOUTS
    if any(str(path) in SOURCE_RETIRED_ADMIN_LAYOUTS for path in redundant):
        retired_layouts = legacy_agegroup_layout_bridges(root) | legacy_season_layout_bridges(root) | reviewed_admin_list_layout_bridges(root)
    if any(str(path) in SOURCE_RETIRED_SITE_LAYOUTS for path in redundant):
        retired_layouts.update(reviewed_site_layout_bridges(root))
    retired_views = set()
    if any(str(path) in SOURCE_RETIRED_VIEW_HASHES for path in redundant):
        retired_views = reviewed_administrator_view_bridges(root) | reviewed_site_view_bridges(root)
    retired_mvc = set()
    if any(str(path) in SOURCE_RETIRED_MVC_HASHES for path in redundant):
        retired_mvc = (reviewed_administrator_mvc_bridges(root) | reviewed_table_bridges(root)
                       | reviewed_site_model_bridges(root) | reviewed_site_controller_bridges(root))
    for path in sorted(redundant):
        parts = path.parts
        if len(parts) < 3 or parts[0] not in ("admin", "site"):
            continue
        approved_form = path in approved_forms
        if not approved_form and (parts[1] not in ("views", "models", "controllers", "tables") or path.suffix != ".php"):
            continue
        source = root / path
        if source.is_file() and not source.is_symlink():
            inventory[path.as_posix()] = hashlib.sha256(source.read_bytes()).hexdigest()
        elif (str(path) in retired_layout_hashes and path in retired_layouts
              and not source.exists() and not source.is_symlink()):
            inventory[str(path)] = retired_layout_hashes[str(path)]
        elif (str(path) in SOURCE_RETIRED_VIEW_HASHES and path in retired_views
              and not source.exists() and not source.is_symlink()):
            inventory[str(path)] = SOURCE_RETIRED_VIEW_HASHES[str(path)]
        elif (str(path) in SOURCE_RETIRED_MVC_HASHES and path in retired_mvc
              and not source.exists() and not source.is_symlink()):
            inventory[str(path)] = SOURCE_RETIRED_MVC_HASHES[str(path)]
    return inventory


def reviewed_retired_helpers(root, candidates):
    """Match only the reviewed historical helper files, never local modifications."""
    excluded = set()
    for name, expected in candidates.items():
        path = PurePosixPath(name)
        source = root / path
        if source.is_file() and not source.is_symlink() and hashlib.sha256(source.read_bytes()).hexdigest() == expected:
            excluded.add(path)
    return excluded


def retired_installer_helper_trial(root):
    """Retire the reviewed old installer helper after successful reduced CI."""
    return reviewed_retired_helpers(root, {
        "admin/helpers/jinstallationhelper.php": "69ebdac96729aa95def1f69b849ed4f60813b7fa99cce588d0d360a82f724123",
    })


def retired_import_helper_trial(root):
    """Omit restored exact historical helper files after reduced CI passed."""
    return reviewed_retired_helpers(root, {
        "admin/helpers/xml_parser.php": "422e1a2bf4e49c68abd6526ed39216360061d5bf7c5bb70cda870f264b4e83e5",
        "admin/helpers/sepa_helper.php": "d4c1a5bfab6acf3dfa677611beea893d507b4160b0db66a87aa779e2dba54f2c",
    })


# All 29 no-op module entries and two plugin bridges passed the real Joomla
# 5/6 reinstall and upgrade matrix (51558807930). Require exact reviewed bytes
# for each source entry: a custom file, even one containing only modified
# comments or a different guard literal, is not silently discarded.
NATIVE_MODULE_ENTRYPOINTS = {
    "modules/mod_sportsmanagement_act_season/mod_sportsmanagement_act_season.php": "0ba648b93146df8e71dedceb06b48b5e53c7be1635310581034cf85ac260c237",
    "modules/mod_sportsmanagement_ajax_top_navigation_menu/mod_sportsmanagement_ajax_top_navigation_menu.php": "fc0ed9aa81e4a51dfd9bc3870fa6f9a051278c6f12583230d2b565e585434f21",
    "modules/mod_sportsmanagement_birthday/mod_sportsmanagement_birthday.php": "0ba648b93146df8e71dedceb06b48b5e53c7be1635310581034cf85ac260c237",
    "modules/mod_sportsmanagement_calendar/mod_sportsmanagement_calendar.php": "0e76f923e8d560ee0e6c054cb1b8576b93947eb4afb1dc5cc412cc410f0744f7",
    "modules/mod_sportsmanagement_club_birthday/mod_sportsmanagement_club_birthday.php": "4638722b29e421e043219a8d917267ec7218d1b367afa7bb2ed845b4a91cceb7",
    "modules/mod_sportsmanagement_clubicons/mod_sportsmanagement_clubicons.php": "76eeef26bc8231d461e21911f9df6040c4e96c51ca7e71280eda023dce3ebea5",
    "modules/mod_sportsmanagement_count_rekord/mod_sportsmanagement_count_rekord.php": "0ba648b93146df8e71dedceb06b48b5e53c7be1635310581034cf85ac260c237",
    "modules/mod_sportsmanagement_firstleagueoverview/mod_sportsmanagement_firstleagueoverview.php": "0e76f923e8d560ee0e6c054cb1b8576b93947eb4afb1dc5cc412cc410f0744f7",
    "modules/mod_sportsmanagement_gcalendar/mod_sportsmanagement_gcalendar.php": "32be03b0378a45f3c14eeefc76f12cfd21e3b6608c1a19d81ce70bc205a11fd2",
    "modules/mod_sportsmanagement_google_calendar/mod_sportsmanagement_google_calendar.php": "30cee38d88426380f1ca4deef12984a5303479bb1bc9c85ea17da608a4d2be2a",
    "modules/mod_sportsmanagement_liveticker/mod_sportsmanagement_liveticker.php": "65a8dac926734a489b7b39cea59b384e41627f63a10107259c55356988b67c7a",
    "modules/mod_sportsmanagement_matches/mod_sportsmanagement_matches.php": "16483654b01c76663d78eb00d0ce6603f78eb9d807efd51f1601ce3e1d4d9274",
    "modules/mod_sportsmanagement_matchesslider/mod_sportsmanagement_matchesslider.php": "c4da99078d9cedb9aeee7c82d3f0a8ddba0cb0d7298c74f15777c25a8c5f2406",
    "modules/mod_sportsmanagement_navigation_menu/mod_sportsmanagement_navigation_menu.php": "0ba648b93146df8e71dedceb06b48b5e53c7be1635310581034cf85ac260c237",
    "modules/mod_sportsmanagement_new_project/mod_sportsmanagement_new_project.php": "1493c06cc0f9b0b46a580c9720046d872daec37ca661f0d32dda42de945e96c3",
    "modules/mod_sportsmanagement_playground_ticker/mod_sportsmanagement_playground_ticker.php": "0ba648b93146df8e71dedceb06b48b5e53c7be1635310581034cf85ac260c237",
    "modules/mod_sportsmanagement_playgroundplan/mod_sportsmanagement_playgroundplan.php": "0ba648b93146df8e71dedceb06b48b5e53c7be1635310581034cf85ac260c237",
    "modules/mod_sportsmanagement_projectmap/mod_sportsmanagement_projectmap.php": "e590780ff29834bc1b060a43ca890685e85b0ac0c58a57aa45501d4bafbe92f7",
    "modules/mod_sportsmanagement_randomplayer/mod_sportsmanagement_randomplayer.php": "30d1239bd0b7c772f2d21ab11166d561d356201b9f405463cfad4dd5abe088bf",
    "modules/mod_sportsmanagement_ranking/mod_sportsmanagement_ranking.php": "0ba648b93146df8e71dedceb06b48b5e53c7be1635310581034cf85ac260c237",
    "modules/mod_sportsmanagement_rquotes/mod_sportsmanagement_rquotes.php": "0ba648b93146df8e71dedceb06b48b5e53c7be1635310581034cf85ac260c237",
    "modules/mod_sportsmanagement_sports_type_statistics/mod_sportsmanagement_sports_type_statistics.php": "0ba648b93146df8e71dedceb06b48b5e53c7be1635310581034cf85ac260c237",
    "modules/mod_sportsmanagement_teamplayers/mod_sportsmanagement_teamplayers.php": "0b247c0a6468735fbf65f3b94a9e9d6f0323afbc0a823e579257a43e281a870c",
    "modules/mod_sportsmanagement_teamstatistics_counter/mod_sportsmanagement_teamstatistics_counter.php": "41b4f26d44393f958c8979fd493822402fff2612bc85a0c07eda337340038d41",
    "modules/mod_sportsmanagement_teamstats_ranking/mod_sportsmanagement_teamstats_ranking.php": "64c157d7a3465e8ce8d5eae8b28232e649b8d24c1921c52e11401b8e9c8cb9fc",
    "modules/mod_sportsmanagement_top_tipper/mod_sportsmanagement_top_tipper.php": "b86e51535cbfd69f46f28c3d171f1b41e42613b54e76a3e8a12bf9cdf88c4ccb",
    "modules/mod_sportsmanagement_trainingsdata/mod_sportsmanagement_trainingsdata.php": "5afd2689d4a67ddbfcbdc273d911adbac9f955e86bc8a12204f177ff4fe29414",
    "modules/mod_sportsmanagement_uefawertung/mod_sportsmanagement_uefawertung.php": "c486b789646ef7304c4e71ebe5debe641ad5ce30d337e0a79271cadebd933e4c",
    "admin/modules/mod_sportsmanagement_quickicon/mod_sportsmanagement_quickicon.php": "cedaef57cf9ab7f23be47ee551901c116ac004cfe2f9035428184e74ab233f60",
}

# The two remaining plugin bridges still expose historical class aliases.
# Both historical plugin entry files are now source-retired; keep their
# reviewed hashes to recognise an unchanged copy in older source checkouts.
NATIVE_PLUGIN_BRIDGE_TRIAL = {
    "jsm_search": ("search_sportsmanagement.php", "650afc50807882c4c97b883151566d63eeaed0f755e2120a6a4f0af5bb89af30",
                   "src/Extension/Sportsmanagement.php"),
    "jsm_sportbootstrap": ("jsm_sportbootstrap.php", "e3eddd718f091102cf4a4950a07994b44b4ac25ce94a985f5bb0eed378ce6074",
                           "src/Extension/SportsmanagementSportbootstrap.php"),
}


# Physically removed after the source reference audit and successful fresh
# install/upgrade runs. Keep paths in verification inventories without adding
# them to the production upgrade deletion list.
SOURCE_RETIRED_NATIVE_BRIDGES = {
    "admin/helpers/sportsmanagement.php",
    "site/helpers/countries.php",
    "site/helpers/html.php",
    "site/helpers/comments.php",
    "site/helpers/imageselect.php",
    "site/helpers/route.php",
    "site/helpers/predictionroute.php",
    "site/helpers/ranking.php",
    "admin/helpers/csv_parser.php",
    "admin/helpers/csvhelper.php",
    "admin/helpers/icaljsm.php",
    "admin/helpers/Event.php",
    "admin/helpers/transifex.php",
    "site/helpers/jsmpagination.php",
    "site/helpers/pagination.php",
    "modules/mod_sportsmanagement_act_season/helper.php",
    "modules/mod_sportsmanagement_birthday/helper.php",
    "modules/mod_sportsmanagement_club_birthday/helper.php",
    "modules/mod_sportsmanagement_clubicons/helper.php",
    "modules/mod_sportsmanagement_count_rekord/helper.php",
    "modules/mod_sportsmanagement_eventsranking/helper.php",
    "modules/mod_sportsmanagement_firstleagueoverview/helper.php",
    "modules/mod_sportsmanagement_gcalendar/helper.php",
    "modules/mod_sportsmanagement_google_calendar/helper.php",
    "modules/mod_sportsmanagement_playgroundplan/helper.php",
    "modules/mod_sportsmanagement_randomplayer/helper.php",
    "modules/mod_sportsmanagement_ranking/helper.php",
    "modules/mod_sportsmanagement_rquotes/helper.php",
    "modules/mod_sportsmanagement_sports_type_statistics/helper.php",
    "modules/mod_sportsmanagement_teamplayers/helper.php",

    "modules/mod_sportsmanagement_trainingsdata/helper.php",
    "modules/mod_sportsmanagement_uefawertung/helper.php",
    "modules/mod_sportsmanagement_teamstatistics_counter/helper.php",
    "modules/mod_sportsmanagement_new_project/helper.php",
    "modules/mod_sportsmanagement_playground_ticker/helper.php",
    "modules/mod_sportsmanagement_teamstats_ranking/helper.php",
    "modules/mod_sportsmanagement_projectmap/helper.php",

    "admin/helpers/ical.php",
    "modules/mod_sportsmanagement_navigation_menu/helper.php",
    "modules/mod_sportsmanagement_top_tipper/helper.php",
    "modules/mod_sportsmanagement_liveticker/helper.php",
    "modules/mod_sportsmanagement_ajax_top_navigation_menu/helper.php",
    "modules/mod_sportsmanagement_matches/helper.php",
    "modules/mod_sportsmanagement_matchesslider/helper.php",
    "modules/mod_sportsmanagement_calendar/helper.php",

    "admin/modules/mod_sportsmanagement_quickicon/mod_sportsmanagement_quickicon.php",
    "modules/mod_sportsmanagement_act_season/mod_sportsmanagement_act_season.php",
    "modules/mod_sportsmanagement_club_birthday/mod_sportsmanagement_club_birthday.php",
    "modules/mod_sportsmanagement_count_rekord/mod_sportsmanagement_count_rekord.php",
    "modules/mod_sportsmanagement_eventsranking/mod_sportsmanagement_eventsranking.php",
    "modules/mod_sportsmanagement_firstleagueoverview/mod_sportsmanagement_firstleagueoverview.php",
    "modules/mod_sportsmanagement_gcalendar/mod_sportsmanagement_gcalendar.php",
    "modules/mod_sportsmanagement_google_calendar/mod_sportsmanagement_google_calendar.php",
    "modules/mod_sportsmanagement_liveticker/mod_sportsmanagement_liveticker.php",
    "modules/mod_sportsmanagement_matchesslider/mod_sportsmanagement_matchesslider.php",
    "modules/mod_sportsmanagement_navigation_menu/mod_sportsmanagement_navigation_menu.php",
    "modules/mod_sportsmanagement_new_project/mod_sportsmanagement_new_project.php",
    "modules/mod_sportsmanagement_projectmap/mod_sportsmanagement_projectmap.php",
    "modules/mod_sportsmanagement_randomplayer/mod_sportsmanagement_randomplayer.php",
    "modules/mod_sportsmanagement_ranking/mod_sportsmanagement_ranking.php",
    "modules/mod_sportsmanagement_birthday/mod_sportsmanagement_birthday.php",
    "modules/mod_sportsmanagement_matches/mod_sportsmanagement_matches.php",
    "modules/mod_sportsmanagement_playground_ticker/mod_sportsmanagement_playground_ticker.php",
    "modules/mod_sportsmanagement_playgroundplan/mod_sportsmanagement_playgroundplan.php",
    "modules/mod_sportsmanagement_sports_type_statistics/mod_sportsmanagement_sports_type_statistics.php",
    "modules/mod_sportsmanagement_teamstatistics_counter/mod_sportsmanagement_teamstatistics_counter.php",
    "modules/mod_sportsmanagement_teamstats_ranking/mod_sportsmanagement_teamstats_ranking.php",
    "modules/mod_sportsmanagement_trainingsdata/mod_sportsmanagement_trainingsdata.php",
    "admin/helpers/RRobin.class.php",
    "admin/helpers/SofeeXmlParser.php",
    "admin/helpers/TVarDumper.php",
    "admin/helpers/XMLParser.class.php",
    "admin/helpers/class.roundrobin.php",
    "admin/helpers/parser_php5.php",
    "admin/helpers/parsecsv.lib.php",
    "site/helpers/simpleGMapGeocoder.php",
    "modules/mod_sportsmanagement_calendar/mod_sportsmanagement_calendar.php",
    "modules/mod_sportsmanagement_ajax_top_navigation_menu/mod_sportsmanagement_ajax_top_navigation_menu.php",
    "modules/mod_sportsmanagement_clubicons/mod_sportsmanagement_clubicons.php",
    "modules/mod_sportsmanagement_rquotes/mod_sportsmanagement_rquotes.php",
    "modules/mod_sportsmanagement_teamplayers/mod_sportsmanagement_teamplayers.php",
    "modules/mod_sportsmanagement_top_tipper/mod_sportsmanagement_top_tipper.php",
    "modules/mod_sportsmanagement_uefawertung/mod_sportsmanagement_uefawertung.php",
    "plugins/jsm_search/search_sportsmanagement.php",
    "plugins/jsm_sportbootstrap/jsm_sportbootstrap.php",
    "admin/modules/mod_sportsmanagement_quickicon/helper.php",
}


def source_retired_bridge(root, path):
    source = root / path
    return str(path) in SOURCE_RETIRED_NATIVE_BRIDGES and not source.exists() and not source.is_symlink()


def reviewed_native_entrypoint_trial(root, manifest):
    """Select reviewed native entry-point exclusions for every Joomla 5/6 package.

    Return excluded or explicitly source-retired paths and manifest bytes.
    Never edit source manifests or add these files to the component's upgrade deletion
    inventory; Joomla's extension installer owns installed manifest updates.
    The historical function name remains for callers of the earlier trial API.
    """
    omissions, replacements = set(), {}
    candidates = []
    for node in manifest.findall("modules/module"):
        client = node.get("client", "site")
        if client not in ("site", "administrator"):
            continue
        group = "admin/modules" if client == "administrator" else "modules"
        element = str(relative_path(node.get("module", "")))
        entry = element + ".php"
        checksum = NATIVE_MODULE_ENTRYPOINTS.get(str(PurePosixPath(group) / element / entry))
        if checksum is not None:
            candidates.append(("module", group, element, element, entry,
                               checksum, "src/Dispatcher/Dispatcher.php"))
    for node in manifest.findall("plugins/plugin"):
        name = node.get("plugin", "")
        if name in NATIVE_PLUGIN_BRIDGE_TRIAL:
            entry, checksum, native = NATIVE_PLUGIN_BRIDGE_TRIAL[name]
            candidates.append(("plugin", "plugins", name, node.get("element", name),
                               entry, checksum, native))

    for kind, group, name, element, entry, checksum, native in candidates:
        base = PurePosixPath(group) / relative_path(name)
        entry_path = base / entry
        manifest_path = base / (str(relative_path(element)) + ".xml")
        required = (manifest_path, base / "services/provider.php",
                    base / native)
        if not all((root / path).is_file() and not (root / path).is_symlink() for path in required):
            continue
        retired = source_retired_bridge(root, entry_path)
        if not retired and (not (root / entry_path).is_file() or (root / entry_path).is_symlink()
                            or hashlib.sha256((root / entry_path).read_bytes()).hexdigest() != checksum):
            continue
        raw = (root / manifest_path).read_bytes()
        tree = ET.fromstring(raw)
        files = tree.find("files")
        expected_client = "administrator" if group == "admin/modules" else "site"
        if (tree.get("type") != kind or files is None or
                (kind == "module" and tree.get("client", "site") != expected_client) or
                tree.find("namespace[@path='src']") is None or
                not (tree.findtext("namespace") or "").strip() or
                not any(n.get(kind) == element and (n.text or "").strip() == "services"
                        for n in files.findall("folder")) or
                not any((n.text or "").strip() == "src" for n in files.findall("folder"))):
            continue
        declared = [n for n in files.findall("filename") if (n.text or "").strip() == entry]
        if retired:
            if not declared:
                omissions.add(entry_path)
                replacements[manifest_path] = raw
            continue
        if len(declared) != 1:
            continue
        pattern = rb"<filename\b[^>]*>\s*" + re.escape(entry.encode("utf-8")) + rb"\s*</filename>"
        patched, count = re.subn(pattern, b"", raw)
        if count != 1:
            continue
        # Compare parsed manifests after removing exactly the old entry.
        # No version, option, installer script, namespace or identity changes.
        files.remove(declared[0])
        def signature(node):
            return (node.tag, tuple(sorted(node.attrib.items())), (node.text or "").strip(),
                    tuple(signature(child) for child in node))
        if signature(tree) != signature(ET.fromstring(patched)):
            continue
        omissions.add(entry_path)
        replacements[manifest_path] = patched
    return omissions, replacements



# Eight additional bridges passed every real reduced Joomla 5/6 reinstall
# and upgrade scenario (run 51569160148). Omit reviewed bytes from all
# new packages, without deleting customized files from existing installations.
EXPERIMENTAL_MODULE_BRIDGES = {
    "mod_sportsmanagement_eventsranking": {
        "mod_sportsmanagement_eventsranking.php": "a2163520b6afb0d327b584bc00b56c5007c2a3232f687690a8a522d355dbcfe3",
        "helper.php": "2388d6700ca1378e2833053204edf0b02da0c5f87053d440c8e6d2c1cd0ca09f",
    },
    "mod_sportsmanagement_ranking": {
        "helper.php": "7c9933081f2de2fba5ec2806009fe238eb5980c13a8e945d8f02e20c79ad3ce7",
    },
    "mod_sportsmanagement_birthday": {
        "helper.php": "f175a38cd00f97e641c905a56f188cd11a404b23ed3d40eb02815a4f36ae95b6",
    },
    "mod_sportsmanagement_act_season": {
        "helper.php": "8f44061cb4e344cbb2f93a2a4a7e12f27414535bc2d2eb0e21e395ab63f36fc8",
    },
}

EXPERIMENTAL_MODULE_NATIVE_HELPERS = {
    "mod_sportsmanagement_eventsranking": "EventsRankingHelper.php",
    "mod_sportsmanagement_ranking": "RankingHelper.php",
    "mod_sportsmanagement_birthday": "BirthdayHelper.php",
    "mod_sportsmanagement_act_season": "ActSeasonHelper.php",
}

EXPERIMENTAL_COMPONENT_HELPERS = {
    "admin/helpers/TVarDumper.php": (
        "bed2a1ef2d5abf1d0a5a15cb0617a38026e127e0b616d3ca3f83a9a8a03ae38a",
        "admin/src/Legacy/Diagnostics/TVarDumper.php"),
    "admin/helpers/SofeeXmlParser.php": (
        "7ebc5d54dcfa364c0585ba7c90cbdb142a908f965efbbf8caceec4113f7a2b5f",
        "admin/src/Legacy/Xml/SofeeXmlParser.php"),
    "site/helpers/simpleGMapGeocoder.php": (
        "9864cccd6387abc01f94f2eeb7ff0a4d56bea12ed1c6386af558909f71198606",
        "site/src/Legacy/Geocoding/JSMsimpleGMapGeocoder.php"),
}


# Second-stage candidates: every remaining declared site's module helper and
# the administrator quickicon helper dispatch through namespaced classes.
# All additional exclusions passed all four reduced real installation jobs
# for Joomla 5 and 6 (run 51593145086). Apply to every new package.
NEXT_MODULE_HELPER_BRIDGES = {
    "mod_sportsmanagement_ajax_top_navigation_menu": ("site", "AjaxTopNavigationHelper.php",
        "1dd15c91d29222b73af310bd7b5e65df0dd2ffacad03b683cc9e45cc3641eafc"),
    "mod_sportsmanagement_calendar": ("site", "CalendarHelper.php",
        "38553602db96baefd9d18edcb7ad9370413d9cdf5ee0d3e4df614f756450a1a0"),
    "mod_sportsmanagement_club_birthday": ("site", "ClubBirthdayHelper.php",
        "ee383508caf66dc8cd9ef995104b3f1971296f57892995f9da95902697793441"),
    "mod_sportsmanagement_clubicons": ("site", "ClubiconsHelper.php",
        "3169557cfa678286d477daf01a1b99e2fcd15d889055d411776e637df78fdc66"),
    "mod_sportsmanagement_count_rekord": ("site", "CountRekordHelper.php",
        "8bcae36796ae96c7340876316820439638674c6efc645ab556b43c2221164f2e"),
    "mod_sportsmanagement_firstleagueoverview": ("site", "FirstLeagueOverviewHelper.php",
        "4733f33ed70af61c8605f27bc703e828bec890de617754b1a3d5a0eef306cd22"),
    "mod_sportsmanagement_gcalendar": ("site", "GcalendarHelper.php",
        "f91750486b179d6f61d4bbe7365d63b726e5e67a433cad27479d5cba70a1fb5d"),
    "mod_sportsmanagement_google_calendar": ("site", "GoogleCalendarHelper.php",
        "7d84321b4a2d024644231fa9016465bb37bc0d5d6ec6a218f1f56e6b7d023219"),
    "mod_sportsmanagement_liveticker": ("site", "LivetickerHelper.php",
        "de8348aa031a4b59f547527433496317a84b8104925b6243ff985aae43a648ec"),
    "mod_sportsmanagement_matches": ("site", "MatchesHelper.php",
        "0a9cae54052416b9f62c3e93c5e9e87d0c6ed4aa3b04218a400b604129759af8"),
    "mod_sportsmanagement_matchesslider": ("site", "MatchesSliderHelper.php",
        "632fdc2983afb79cd0d9cb6e67cd02f67dce7108644a084e342002a77f4a1660"),
    "mod_sportsmanagement_navigation_menu": ("site", "NativeNavigationMenuHelper.php",
        "27dd9836a5ed64850b63cff25781e66f4b61d6c139175c5c176064234e1f7fef"),
    "mod_sportsmanagement_new_project": ("site", "NewProjectHelper.php",
        "3f8d24d285fe09a0fe13754ce9a8caf09f9bd9b73e638af0a1623777acc14bd7"),
    "mod_sportsmanagement_playground_ticker": ("site", "PlaygroundTickerHelper.php",
        "e46dd6caa945a4b98526ce0518fe7803ac22740d7713f3c081ba06741734ae8c"),
    "mod_sportsmanagement_playgroundplan": ("site", "PlaygroundPlanHelper.php",
        "9a9ea0f05255fe1bd97e5c4033d9c1b5d13bdbb500f246fcba5dd83cc08777f0"),
    "mod_sportsmanagement_projectmap": ("site", "ProjectMapHelper.php",
        "11ef56d8b338775192df1c4de99690e359bfaa371ed9664526942ec5748a49a9"),
    "mod_sportsmanagement_randomplayer": ("site", "RandomPlayerHelper.php",
        "0d7898c5867915a03b6a00c2abcf847ed53150de51cd6acf3ad3f7c26564911a"),
    "mod_sportsmanagement_rquotes": ("site", "RquotesHelper.php",
        "f8eab9843de1c9d24aa7264b7d80d6d4b88da7f507223200d5ca559c0a062fee"),
    "mod_sportsmanagement_sports_type_statistics": ("site", "SportsTypeStatisticsHelper.php",
        "47c6ecffdda5b3306d8052ae3ae5de499985c67cdf80a9c2b5e6d546b46c1e4e"),
    "mod_sportsmanagement_teamplayers": ("site", "TeamPlayersHelper.php",
        "3215797ad9382d462393ed406dc86cca938dd76fe422e342013bc50b127ff815"),
    "mod_sportsmanagement_teamstatistics_counter": ("site", "TeamStatisticsCounterHelper.php",
        "522ff4ae4fde187791040a2aedd7ee533d7557a53fc12947914182d942299343"),
    "mod_sportsmanagement_teamstats_ranking": ("site", "TeamStatsRankingHelper.php",
        "762744fed26be6c0e4feba7bbfbed077962122fb06969c70d48bc8beb2d7fcb8"),
    "mod_sportsmanagement_top_tipper": ("site", "TopTipperHelper.php",
        "8985df8fa254c3449b0503300ea1a8f70ab30482189928caab0f40130f0fbaa4"),
    "mod_sportsmanagement_trainingsdata": ("site", "TrainingsDataHelper.php",
        "6d8ddb47c088eaaf3c2fc642a3998d9a7732d5dfa624536d381036c1ee3bec53"),
    "mod_sportsmanagement_uefawertung": ("site", "UefaWertungHelper.php",
        "3115966aa09c1271bce5376c6eb525fe331358d83980446aa6f2d403c5bbb0e4"),
    "mod_sportsmanagement_quickicon": ("administrator", "QuickIconHelper.php",
        "a0460965a1c0cb5e09790dd097b899f0545db8d38525ef9d2c7edad4391c4127"),
}

NEXT_COMPONENT_HELPER_BRIDGES = {
    "admin/helpers/RRobin.class.php": ("3e2c63c4ed49d2943ecf6efb774d9259795da40071c22ba81c8db049d1d68297",
        ("admin/src/Legacy/Scheduling/RRobin.php",)),
    "admin/helpers/class.roundrobin.php": ("5ec028becf002d77d25c494a7e3c69b243e77ee674269bdc9d56cc5f4791d4e5",
        ("admin/src/Legacy/Scheduling/RoundRobin.php",)),
    "admin/helpers/XMLParser.class.php": ("6574653f2823a276b466cb0a59ef672391999d2d23d5ff7580b468adc61c8778",
        ("admin/src/Legacy/Xml/SportsManagementLegacyXmlParser.php",)),
    "admin/helpers/parser_php5.php": ("d72cd36c67f703af4b6a03750ab9289c6d45666549838ad100202e17473324bf",
        ("admin/src/Legacy/Xml/XMLTag.php", "admin/src/Legacy/Xml/SportsManagementLegacyPhp5XmlParser.php",)),
    "admin/helpers/ical.php": ("5830f883a9c8f9b71aa4a06d510dfde5f4bad9bc424fba89c06cd0bd41295f5e",
        ("admin/src/Legacy/Calendar/IcalParser.php",)),
    "admin/helpers/parsecsv.lib.php": ("895fbc9d0efb2e780a37a0e9416e2d040eb8ae4eb05b649dd6548425a161005b",
        ("admin/src/Legacy/Csv/ParseCsv.php",)),
}


# All seven helpers passed the Joomla 5/6 reduced installation matrix
# (51758387779). Dependent wrappers are selected atomically;
# never omit a dependency of a locally modified compatibility entry.
REVIEWED_COMPONENT_HELPER_GROUPS = (
    ({
        "admin/helpers/csv_parser.php": "dfaa0f6fd6478fe322810f6d57203126474d9b4fdb64c670aa4572c1d3d24e5d",
        "admin/helpers/csvhelper.php": "09bedb619e5df94fdcc5026e46596029e751f80e57f564eb37d27d4949724c00",
    }, (
        "admin/src/Helper/CsvParser.php",
    )),
    ({
        "admin/helpers/icaljsm.php": "95f04b39f08bb90871c18947dca2873acb9fbd6ae926957614bd953388ef4f9b",
        "admin/helpers/Event.php": "a1f8a9b1a59327167ba99fb3ec0a8c808075fcf10cb6a1076e80ee3c57117339",
    }, (
        "admin/src/Legacy/Calendar/CalendarEvent.php",
        "admin/src/Legacy/Calendar/IcalRecurrenceParser.php",
    )),
    ({
        "admin/helpers/transifex.php": "1da006729552260ba5adfde07c5884ddcc6976b28811d6c8ac179eff93aad42f",
    }, (
        "admin/src/Helper/TransifexHelper.php",
    )),
    ({
        "site/helpers/jsmpagination.php": "d86839b84300d16aa93ff2d8abb8148b16e7fe2028db886284d9b2072b13d433",
    }, (
        "site/src/Pagination/JSMSportsmanagementPagination.php",
    )),
    ({
        "site/helpers/pagination.php": "42961c0d070d829f4ebb5d1712edc6726ae49a70a0957e4bfdf87b0b6727d955",
    }, (
        "site/src/Helper/RoundPaginationHelper.php",
    )),
)


# All three presentation helpers passed the reduced Joomla 5/6 installation
# matrix (51759484771). The registered native loader must match the reviewed bytes.
PRESENTATION_HELPER_TRIAL_LOADER = "site/src/Service/LegacyPresentationLoader.php"
PRESENTATION_HELPER_TRIAL_LOADER_SHA = "5c16fb4b22ff0462afd8628201582b5f43e34adada001bbfb408b8ff0d7ed500"
REVIEWED_PRESENTATION_HELPER_GROUPS = (
    ({"site/helpers/route.php": "d5a169c9c17f2862655b5e4dab9b21cea7a0a03fd16cf1b5ecd4b8cede50a189"}, (
        "site/src/Helper/RouteHelper.php",
        "site/src/Service/LegacyPresentationLoader.php",
    )),
    ({"site/helpers/predictionroute.php": "12c2ff5ae5d1d719ee679062068ba0b428c7ddcdd6571eb01f6840cc85dde2ca"}, (
        "site/src/Helper/PredictionRouteCompatibilityHelper.php",
        "site/src/Helper/SiteRouteHelper.php",
        "site/src/Service/LegacyPresentationLoader.php",
    )),
    ({"site/helpers/ranking.php": "96e1d6106a98fed4ee807b9506833d75205e88a593c7454796110eed07d41696"}, (
        "site/src/Legacy/Ranking/JSMRanking.php",
        "site/src/Legacy/Ranking/JSMRankingTeamClass.php",
        "site/src/Service/LegacyPresentationLoader.php",
    )),
    # Image-select wrapper passed Joomla 5/6 reduced installation (51806603461).
    ({"site/helpers/imageselect.php": "4e9aad806544723a25294923738795c42a13da31e7b8214fd8ced1817c5476af"}, (
        "site/src/Helper/ImageSelectHelper.php",
        PRESENTATION_HELPER_TRIAL_LOADER,
        "site/src/Legacy/LegacyBootstrap.php",
        "admin/src/Legacy/LegacyBootstrap.php",
    )),
)


# Passed all four reduced Joomla 5/6 installation scenarios (51830846656).
# Match the exact reviewed dependency bytes so an unreviewed loader or alias
# change cannot silently remove a compatibility entry from a test archive.
PROMOTED_PRESENTATION_HELPERS = {
    "site/helpers/html.php": ("ccc54b9caa8296e44250b346263c2ca73eac8d709d72e422c3d8096359e4fda5", {
        "site/src/Legacy/LegacyBootstrap.php": "272a5189827f70d59112ebac4ea1ec09cbe0626ad513270612b71e77d56c7eb7",
        "site/src/Service/LegacyPresentationLoader.php": "5c16fb4b22ff0462afd8628201582b5f43e34adada001bbfb408b8ff0d7ed500",
        "site/src/Helper/HtmlPresentationHelper.php": "99421205af6852c8df22ae7564f447486eb12cfe1250fdb714cd015dd0f465aa",
    }),
    "site/helpers/comments.php": ("ef234221a964895e5f58accd7a8b287db4183f2f5eb8c5b84df2cc0b63784ec3", {
        "site/src/Legacy/LegacyBootstrap.php": "272a5189827f70d59112ebac4ea1ec09cbe0626ad513270612b71e77d56c7eb7",
        "site/src/View/Results/HtmlView.php": "5988285846dc8fced35c3ebed108d2c4f8933c75d5643957e8ff085b527d6c75",
        "site/src/Helper/LegacyCommentsFacade.php": "45f6469fd600cc7d584a9f59aea97a935dfcbeb67aa44bc7396f6fae0a3db584",
        "site/src/Helper/MatchCommentsHelper.php": "73fdf5b4b604cf58564b43b2e98906dc6c418166986b4cf09e68b4f7ba40fda2",
        "site/src/Service/SportsManagementDatabaseResolver.php": "e07e60fd3f6fbeaff97bd34d26da61d2a255c739e0f8b0b3f1d2355cb57355c8",
    }),
    # Passed reduced Joomla 5 and 6 reinstall and upgrade run 51846705144.
    "admin/helpers/sportsmanagement.php": ("03c8ba39ccaa3a7422e39ec6acef7e1281358bf41dd6768292d61ee13713ee14", {
        "site/src/Service/LegacyPresentationLoader.php": "5c16fb4b22ff0462afd8628201582b5f43e34adada001bbfb408b8ff0d7ed500",
        "site/src/Legacy/LegacyBootstrap.php": "272a5189827f70d59112ebac4ea1ec09cbe0626ad513270612b71e77d56c7eb7",
        "admin/src/Legacy/LegacyBootstrap.php": "eb735d6f22b65977ff355b53c4b91cdcf35ea208ea429380918a40874b692ead",
        "admin/src/Helper/SportsManagementHelper.php": "329aff52f3682775f377e9bc020b37ac17282e44a3dfb1605bd0335b3e6e01f2",
    }),
    "site/helpers/countries.php": ("43455a49154edee2d13821b4f603af062f6935f1db77bb7b3680de971dd32af5", {
        "site/src/Service/LegacyPresentationLoader.php": "5c16fb4b22ff0462afd8628201582b5f43e34adada001bbfb408b8ff0d7ed500",
        "site/src/Legacy/LegacyBootstrap.php": "272a5189827f70d59112ebac4ea1ec09cbe0626ad513270612b71e77d56c7eb7",
        "admin/src/Legacy/LegacyBootstrap.php": "eb735d6f22b65977ff355b53c4b91cdcf35ea208ea429380918a40874b692ead",
        "site/src/View/Results/HtmlView.php": "5988285846dc8fced35c3ebed108d2c4f8933c75d5643957e8ff085b527d6c75",
        "site/src/Helper/CountriesHelper.php": "25465f1d81c911007de91b408a8fb6508b9a76fd4721e7fe3d119d7b6b70c548",
        "site/src/Service/SportsManagementDatabaseResolver.php": "e07e60fd3f6fbeaff97bd34d26da61d2a255c739e0f8b0b3f1d2355cb57355c8",
    }),
}

def experimental_native_helper_bridges(root, manifest, native_manifests, extended=False):
    """Select exact historical bridges confirmed in reduced installation tests.

    All 55 promoted candidates apply to every package. The extended
    option is retained for compatibility.

    Start with the standard package's already rewritten manifest where one
    exists; never reintroduce a removed entry. Require native providers,
    dispatchers and component helper classes before omitting old files.
    The input mapping and original source manifests are left untouched.
    """
    omissions = set()
    replacements = dict(native_manifests)

    def regular(path):
        source = root / path
        return source.is_file() and not source.is_symlink()

    def signature(node):
        return (node.tag, tuple(sorted(node.attrib.items())), (node.text or "").strip(),
                tuple(signature(child) for child in node))

    module_bridges = {element: ("site", EXPERIMENTAL_MODULE_NATIVE_HELPERS[element], candidates)
                      for element, candidates in EXPERIMENTAL_MODULE_BRIDGES.items()}
    module_bridges.update({element: (client, native, {"helper.php": checksum})
                           for element, (client, native, checksum) in NEXT_MODULE_HELPER_BRIDGES.items()})
    for node in manifest.findall("modules/module"):
        element = node.get("module", "")
        if element not in module_bridges:
            continue
        client, native, candidates = module_bridges[element]
        if node.get("client", "site") != client:
            continue
        base = PurePosixPath("admin/modules" if client == "administrator" else "modules") / element
        manifest_path = base / (element + ".xml")
        if not all(regular(path) for path in (manifest_path, base / "services/provider.php",
                                            base / "src/Dispatcher/Dispatcher.php",
                                            base / "src/Helper" / native)):
            continue
        raw = replacements.get(manifest_path, (root / manifest_path).read_bytes())
        tree = ET.fromstring(raw)
        files = tree.find("files")
        if (tree.get("type") != "module" or tree.get("client", "site") != client
                or tree.find("namespace[@path='src']") is None
                or not (tree.findtext("namespace") or "").strip() or files is None
                or not any(n.get("module") == element and (n.text or "").strip() == "services"
                           for n in files.findall("folder"))
                or not any((n.text or "").strip() == "src" for n in files.findall("folder"))):
            continue
        for filename, checksum in candidates.items():
            entry = base / filename
            retired = source_retired_bridge(root, entry)
            if not retired and (not regular(entry) or hashlib.sha256((root / entry).read_bytes()).hexdigest() != checksum):
                continue
            declared = [n for n in files.findall("filename") if (n.text or "").strip() == filename]
            if retired:
                if not declared:
                    omissions.add(entry)
                    replacements[manifest_path] = raw
                continue
            if len(declared) != 1:
                continue
            pattern = rb"<filename\b[^>]*>\s*" + re.escape(filename.encode("utf-8")) + rb"\s*</filename>"
            patched, count = re.subn(pattern, b"", raw)
            if count != 1:
                continue
            expected = ET.fromstring(raw)
            expected_files = expected.find("files")
            expected_files.remove(next(n for n in expected_files.findall("filename")
                                       if (n.text or "").strip() == filename))
            updated = ET.fromstring(patched)
            if signature(expected) != signature(updated):
                continue
            omissions.add(entry)
            tree = updated
            files = tree.find("files")
            raw = patched
            replacements[manifest_path] = raw

    component_bridges = {name: (checksum, (native,)) for name, (checksum, native)
                         in EXPERIMENTAL_COMPONENT_HELPERS.items()}
    component_bridges.update(NEXT_COMPONENT_HELPER_BRIDGES)
    for name, (checksum, natives) in component_bridges.items():
        path = PurePosixPath(name)
        if not all(regular(PurePosixPath(native)) for native in natives):
            continue
        if source_retired_bridge(root, path) or (regular(path) and hashlib.sha256(
                (root / path).read_bytes()).hexdigest() == checksum):
            omissions.add(path)
    helper_groups = list(REVIEWED_COMPONENT_HELPER_GROUPS)
    loader = PurePosixPath(PRESENTATION_HELPER_TRIAL_LOADER)
    if (regular(loader) and hashlib.sha256(
            (root / loader).read_bytes()).hexdigest() == PRESENTATION_HELPER_TRIAL_LOADER_SHA):
        helper_groups.extend(REVIEWED_PRESENTATION_HELPER_GROUPS)
    for group, natives in helper_groups:
        if not all(regular(PurePosixPath(native)) for native in natives):
            continue
        if all(source_retired_bridge(root, PurePosixPath(name)) or (
                regular(PurePosixPath(name)) and hashlib.sha256(
                    (root / name).read_bytes()).hexdigest() == checksum)
               for name, checksum in group.items()):
            omissions.update(map(PurePosixPath, group))
    for name, (checksum, dependencies) in PROMOTED_PRESENTATION_HELPERS.items():
        path = PurePosixPath(name)
        if not (source_retired_bridge(root, path) or (
                regular(path) and hashlib.sha256((root / path).read_bytes()).hexdigest() == checksum)):
            continue
        if all(regular(PurePosixPath(dep)) and hashlib.sha256(
                (root / dep).read_bytes()).hexdigest() == digest
               for dep, digest in dependencies.items()):
            omissions.add(path)
    return omissions, replacements


# All eight historical wrappers were absent in successful Joomla 5 and 6
# reinstall and upgrade scenarios (51969498767). Preserve customised or
# externally used copies on existing installations: no automatic deletion.
SOURCE_RETIRED_MVC_LIBRARY_BRIDGES = {
    "admin/libraries/sportsmanagement/controller.php": "3285284196e09cb246fdec0593e34bcc2045618443338fa69c9a504286b26cf5",
    "admin/libraries/sportsmanagement/formbehavior2.php": "bee113da002c8d0d40465a1af4566e970beea83f9146c4ce549c142b7f8ef595",
    "admin/libraries/sportsmanagement/model.php": "ffcfd80da14b636ff7b75ff2f0e4bed473620cb7f7c8b89cdbe5b8940d792678",
    "admin/libraries/sportsmanagement/table.php": "07d0a93fbe569f3dc1f7fa892c74cb69112a96017acf916f8b5d576fc241826d",
    "admin/libraries/sportsmanagement/view.php": "f58beae51260c0ec32ef5387162fec58ab9dfae654a021171c6e2f30263c700c",
    "site/libraries/sportsmanagement/controller.php": "4c0392c4b48d8a794f3f4b09b72218d102bc081cea3e585b772d7fc970f3fc46",
    "site/libraries/sportsmanagement/model.php": "5fedae78bbca6f5a6afb04d7f65764419c38b53ddfa24059de9dfa75ff820ddd",
    "site/libraries/sportsmanagement/view.php": "184803c407b02768ae58faeee57eae29663b44c5adaa2f6ccd2ead9e96da0eb1",
}

MVC_LIBRARY_DEPENDENCIES = {
    "admin/src/Legacy/LegacyAdministratorLibraryAliases.php": "fb08fd41daf75e3b6cb11f942d206c5e64ce02b2ea21e695f662df5f335e657a",
    "admin/src/Legacy/LegacyBootstrap.php": "eb735d6f22b65977ff355b53c4b91cdcf35ea208ea429380918a40874b692ead",
    "admin/src/Legacy/AdministratorControllerCompatibility.php": "cad1549edccd3dff9834581565dc43bac2fdcdc75c86e9eaf4c81b7a607f217c",
    "admin/src/Legacy/FormControllerCompatibility.php": "9c54dc18f49d088a1704392594ecfc7965fab78c25dbb74296326e69259d9d70",
    "admin/src/Legacy/JSMModelAdmin.php": "db72cf867ea20e7b72bc0337734adc2891ef168ef2984e1785e7c352f748373f",
    "admin/src/Legacy/JSMModelList.php": "5489930c7b40b7425a293b80db8b20e4309c6faa608c0847c5bafd744676b51f",
    "admin/src/Legacy/JSMModelLegacy.php": "3a15e1f12ecd1458d05618d56ab3c859658ab3041eaf40175f963b2638cb5663",
    "admin/src/Legacy/TableCompatibility.php": "218f03ae70cbba49de409af778dab14546629f6344ac1c2d8a33c3fdb7150e07",
    "admin/src/Legacy/sportsmanagementView.php": "ffbd3c7bd52af0d57625db3b4e7209732b9b5f13cdf6b56e5a5b3dd6f85affa3",
    "site/src/Legacy/LegacySiteLibraryAliases.php": "020f18dac41cd49f8fee0312559608628b2689d4bdb07cc41c8df8f966627b06",
    "site/src/Legacy/LegacyBootstrap.php": "272a5189827f70d59112ebac4ea1ec09cbe0626ad513270612b71e77d56c7eb7",
    "site/src/Legacy/JSMJoomlaServices.php": "010e1c45c357bad99bf12bce7a482f8234505a760a9ec314ca25117e74feb407",
    "site/src/Legacy/JSMModelSite.php": "e7892067e17603b8d2e0dd48eaa7ec2831275b9ed47542076b2c22359563eb49",
    "site/src/Legacy/JSMModelListSite.php": "c7570394caa6b002e5b19e4887d750f96ddd8f9cadb03988fa5137d097e37bc8",
    "site/src/Legacy/JSMModelLegacySite.php": "497e6c22a043a87591cc3b3b9fe87065e2e172365af1ddad80804398fe7fb825",
    "site/src/Legacy/SiteControllerCompatibility.php": "bbeec9b4327f7e3073d76dd0349ba89068139c9fe98ca60b32ab2f1ba19668dd",
    "site/src/Legacy/sportsmanagementView.php": "6cb7206968891c44b659827040664f141125aa7141d5dd53b1c73d7b6f0e1036",
    "admin/src/Helper/Select2FormBehaviorHelper.php": "0494831ba30d02019dab3d96b0190129f3aebbb9727bfca4c5e021bc736d97c2",
    "admin/src/Controller/SportsManagementAdminController.php": "161f275359a9dd9ef9ac55e07ca8303a8cdc10c57789b29707765a3d8922f5cb",
    "admin/src/Controller/SportsManagementFormController.php": "56e667147b2d1b2edde857c160fd384fea34d53a8e5707360917879be52aef64",
}


def reviewed_mvc_library_bridges(root):
    """Omit exact forwarding files only with every reviewed native dependency."""
    dependencies = reviewed_retired_helpers(root, MVC_LIBRARY_DEPENDENCIES)
    if len(dependencies) != len(MVC_LIBRARY_DEPENDENCIES):
        return set()
    reviewed = reviewed_retired_helpers(root, SOURCE_RETIRED_MVC_LIBRARY_BRIDGES)
    for name in SOURCE_RETIRED_MVC_LIBRARY_BRIDGES:
        source = root / name
        if not source.exists() and not source.is_symlink():
            reviewed.add(PurePosixPath(name))
    return reviewed


# Source retirement validated by all four reduced real installation jobs (51978814063).
# Keep old copies in existing installations; external custom consumers may exist.
SOURCE_RETIRED_OBSOLETE_HELPERS = {
    "admin/helpers/iCalcreator.class.php": "5fec0d421fe1fd8470d734d289d18d2b4e4b510a53e035b487b36e57b0024ea4",
    "admin/helpers/iCalUtilityFunctions.class.php": "406a18421b0191e4b3153588bbe05b529e8105250c68447a8d707e1c2e8d4e8f",
    "site/helpers/iCalcreator.php": "aa491f82a9ba454df77bb910f1fc7c1bdad3323871c2d16d6fd64dd9db5e6d36",
    "admin/helpers/SepaDirectDebit.php": "df5066f73485eec2c397b6009d1cca0e9b2ea16068f0974b2e3962a555e190e4",
    "site/libraries/sportsmanagement/arrayhelper.php": "1ee5caff090fddec096da6658c9b3b8bbc7b2e733afca1e474bd124bb4f30a3f",
}

OBSOLETE_HELPER_DEPENDENCIES = {
    "admin/src/Legacy/Calendar/IcalParser.php": "7b619ee42aff150b5aed3c00e846ba75ccf35a1dc62439d463c10c11a0f63e29",
    "admin/src/Legacy/Calendar/IcalRecurrenceParser.php": "005f4bb791e6b6837d9515a44fdf06684271e47908f12ad5057187aa5c85f72e",
    "admin/src/Legacy/Calendar/CalendarEvent.php": "805d9585829f67d838b2cbcf4114ea132e7f834b0efd286a9e4a781d5baf268d",
    "site/src/Helper/FixtureCalendarHelper.php": "724d4ffbb7a04b5aa00ad55d22f6babdc364a65c67565e0388800a4d4d0a433f",
    "site/src/Model/IcalModel.php": "4f1bcf6dd7d291202004eb8df23a2742c9b8ea4e22196ffa1f18117d3afe4588",
    "site/src/View/Ical/HtmlView.php": "0fd9240d13c5a58c7e0d70933726bfbab953e4ae85c2bd9832677c9131b3a5c2",
    "site/src/Legacy/LegacySiteLibraryAliases.php": "020f18dac41cd49f8fee0312559608628b2689d4bdb07cc41c8df8f966627b06",
    "site/src/Legacy/ArrayHelperCompatibility.php": "3aef6003dc33fec18e658d7dfb05f6068bff114513bb3c31e7cbec3e529a31e8",
    "site/src/Legacy/LegacyBootstrap.php": "272a5189827f70d59112ebac4ea1ec09cbe0626ad513270612b71e77d56c7eb7",
    "admin/src/Legacy/LegacyBootstrap.php": "eb735d6f22b65977ff355b53c4b91cdcf35ea208ea429380918a40874b692ead",
}


def obsolete_helper_runtime_references(root):
    """Report direct references to the retired library filenames or old class APIs."""
    pattern = re.compile(
        r"iCalcreator(?:\.class)?\.php|iCalUtilityFunctions\.class\.php|SepaDirectDebit\.php"
        r"|libraries[./]sportsmanagement[./]arrayhelper(?:\.php)?"
        r"|BlueStarSoftware\\SEPA|\b(?:new|extends)\s+\\?(?:vcalendar|vevent|vtodo|vjournal|vfreebusy|valarm|vtimezone|calendarComponent|SepaDirectDebit)\b"
        r"|\biCalUtilityFunctions\s*::", re.I)
    references = set()
    for folder in ("admin", "site", "modules", "plugins"):
        for source in (root / folder).rglob("*.php"):
            name = source.relative_to(root).as_posix()
            if name in SOURCE_RETIRED_OBSOLETE_HELPERS or source.is_symlink():
                continue
            if pattern.search(source.read_text(encoding="utf-8", errors="replace")):
                references.add(name)
    return references


def reviewed_obsolete_helpers(root):
    """Omit only reviewed originals with unchanged native dependencies and no consumers."""
    dependencies = reviewed_retired_helpers(root, OBSOLETE_HELPER_DEPENDENCIES)
    if (len(dependencies) != len(OBSOLETE_HELPER_DEPENDENCIES)
            or obsolete_helper_runtime_references(root)):
        return set()
    reviewed = reviewed_retired_helpers(root, SOURCE_RETIRED_OBSOLETE_HELPERS)
    for name in SOURCE_RETIRED_OBSOLETE_HELPERS:
        source = root / name
        if not source.exists() and not source.is_symlink():
            reviewed.add(PurePosixPath(name))
    return reviewed


# All four reduced real installation jobs passed (51991551285).
# Source-retired libraries are omitted from every archive. Existing copies
# are deliberately not auto-deleted on production upgrades.
SOURCE_RETIRED_PLATFORM_LIBRARIES = {
    "admin/libraries/cbootstrap.php": "785006bf48d69bbb17afee0788b51e70d1fda9e1d068dc8d5538fce45aeddce8",
    "admin/libraries/github/account.php": "313bd0bace2eb7c9e84585585a266aec505e2d0cbffb3bf1568fc730474fab5f",
    "admin/libraries/github/commits.php": "8810b7b32981c9290c856195fb5718b0b4d9ee209f1da9a3765ead90e0f55c59",
    "admin/libraries/github/forks.php": "65bc5343e11a2c0803a0542cec44400286f399d641be1356d6ad480c026dcdfe",
    "admin/libraries/github/github.php": "27e43e1fb0c4de58d99b09c4ab0db8d479a0cf88c4b577ababe174a962358c6f",
    "admin/libraries/github/hooks.php": "9efa145d6d62996238fc83abbb3998d77bec86c48a3d937a3382939708686a80",
    "admin/libraries/github/http.php": "e06b88fd8303792f0f9cac032052702cf5609c31f2ce294d32bee1e0e0af3679",
    "admin/libraries/github/meta.php": "31120e269b45ade42e32bbf0f5a7ada8d06b840056f4f36aee6cce69d5e2ed44",
    "admin/libraries/github/milestones.php": "eb011ecfe9e984b64b376939edb479163ddd9b1d1570b779b9c6f0550d1994ad",
    "admin/libraries/github/object.php": "f748df9462362fddf6231daa01797fa5f186c195f74a9b1d96230089918443e4",
    "admin/libraries/github/package/activity/events.php": "1b4ddbc15d352d7902ef17723c527d50cf318c32dd8044c3054f2032c768ab0b",
    "admin/libraries/github/package/activity/notifications.php": "faff011e65308075e40d1fb202082a5752e76bdde0ef3f592dbc5c6dba7a7b2c",
    "admin/libraries/github/package/activity/starring.php": "fc490d0ee2f3f750e34cd4630c4e1ffab250ae797700f27b64e979b9eccfae64",
    "admin/libraries/github/package/activity/watching.php": "521518a6502ad727d0c7b12169fd093e847a94dd83b6175728d29c46b05c6955",
    "admin/libraries/github/package/activity.php": "cc403b531b7d4d8ee7106a0c8db6012f4885b2133d2087df1db5bc5727216ba0",
    "admin/libraries/github/package/authorization.php": "713ee182177abfb516f7722436df0ddc591204823a312f21ff960c7f21a335fb",
    "admin/libraries/github/package/data/blobs.php": "10a8e0f0785dc9aef161f1659c87d6391bef78a93fcca88e4173208822561e97",
    "admin/libraries/github/package/data/commits.php": "a9bf88987a3de23c79acc3431a034fc5fad69081425163eddd4c82631ccf3c48",
    "admin/libraries/github/package/data/refs.php": "12cbaaff78d6f2cc4d6d4d175b8ebd64bf4b75a26b70ee28aa91d96227e19160",
    "admin/libraries/github/package/data/tags.php": "d1c04f4aab1997d8998dbd04890b8b6e5cc1b6207620f4021b4018a2c256d0e0",
    "admin/libraries/github/package/data/trees.php": "7879f705e1d5220ab479b2ecd7193fb5e35fe3998b580bd37cfc9e576060558c",
    "admin/libraries/github/package/data.php": "374688aa502e9084ac06f71e5e7e32ac64c2e99474d671c8c43eeecc96bb545d",
    "admin/libraries/github/package/gists/comments.php": "24b52089dfa45882fb2c895bcec417ef9c5145d7f674f81bcd789a97871a0bf2",
    "admin/libraries/github/package/gists.php": "8b0740a2355bcc70c917b63bd216ce081b53a2453fe4200089da7f92b29a1f1b",
    "admin/libraries/github/package/gitignore.php": "a1bc025b20fe1d7aad36d4c03fe54149b4a177c196d0a3a2b14105a866db79bf",
    "admin/libraries/github/package/issues/assignees.php": "5e8510b66e99ab52f9ea799df678533986ca25e2ad5ab56e864e869787864698",
    "admin/libraries/github/package/issues/comments.php": "dc9191e02697da4410a44d7e13bee618027447ba81d9196bad4551389f08987f",
    "admin/libraries/github/package/issues/events.php": "c3066e298128b3251a885ebd2cd84f19ec34d49243534f8215ac6d140c262368",
    "admin/libraries/github/package/issues/labels.php": "eb37a08801874602919d81d42e056eaf0149f14ff399cd1526a928a0a520f12f",
    "admin/libraries/github/package/issues/milestones.php": "1ef5b3e5cd3163ee2ff9f613553bf6a62b48a9835a5797451e1b5e45f60f68ec",
    "admin/libraries/github/package/issues.php": "ac8a08a2e9e07a61efd6ae315c3e5b708f7122a5408a27da80bcb45e34d42629",
    "admin/libraries/github/package/markdown.php": "eb41ea53009943bb64d53b6de2ce46d00b3a4500c8fb68aee53d9fadb056449f",
    "admin/libraries/github/package/orgs/members.php": "5e2510ceba905ec815169da734802e80eb7a16133a809eaa1781cdbfa1a4b2ab",
    "admin/libraries/github/package/orgs/teams.php": "a09a39c720da2d1105bc87ad8fa5164652b0617c6215783dc9dad33686ee2d47",
    "admin/libraries/github/package/orgs.php": "d57354d9753e2b356f9f9cdc7939e3d90f1e6d476e93d62518bba1cf6e67cdd2",
    "admin/libraries/github/package/pulls/comments.php": "6bc59c081f08231ed11df9e6f92475fe42691fe068a4f4faee1216d483ca41ff",
    "admin/libraries/github/package/pulls.php": "c94400d6aff09d2601ee6a94a698613d55ff6ce05a7e77f077fe51bfeab587d6",
    "admin/libraries/github/package/repositories/collaborators.php": "02301af70496cff499b76274e1c937ccf7086d16e62c7c02d4d25dc6a6149419",
    "admin/libraries/github/package/repositories/comments.php": "bbd2a8bf0536bb0e1ef66c10e8937969611fb24eec8c5eb3b3137707df3179b3",
    "admin/libraries/github/package/repositories/commits.php": "c99f56a50c9482a37cbb0068f2af37d806edb1146d735783ca1d3fc7bb619a9e",
    "admin/libraries/github/package/repositories/contents.php": "3669783b558e86d7e8236ae0603078794d68abaae5e0b776b1f23f628af4eb87",
    "admin/libraries/github/package/repositories/downloads.php": "cdacf27c4ea38c89979bc2abd8a388c3ed30ba34c52b10cba3457bcd1fa740fa",
    "admin/libraries/github/package/repositories/forks.php": "dffc77a7572d796e742ce873567a5793368940e2b9df1af8a006fa226b58f3cd",
    "admin/libraries/github/package/repositories/hooks.php": "d1d2e861232b2e31f12b2d17c8b391cd250f524a08bfa61110674787d9a0b5d9",
    "admin/libraries/github/package/repositories/keys.php": "9529a2c11ac24dee68e590da7de57de42b01d58565f8bc89569cbf055b73c366",
    "admin/libraries/github/package/repositories/merging.php": "8b89576280affa13991185735cf162176426efdb35fbda82f7775a3efedbf1b8",
    "admin/libraries/github/package/repositories/statistics.php": "343b6b720cf2e5783d67a7cb6f67941c7894835642d18da84a90c80095f6c51f",
    "admin/libraries/github/package/repositories/statuses.php": "75cc5b3fe8445df3b74a5c29e1c936b6c651408e616e19ec74f90daca96bdf4e",
    "admin/libraries/github/package/repositories.php": "540c53e068d8a999fc28f8e3e5aba6a546de121ecd5719d08dedd6af41c74a0e",
    "admin/libraries/github/package/search.php": "dfa4c6c95f5a3d3b3b3b6b95bd8c9f5d8021b547434dddf52095cf03bc4baf69",
    "admin/libraries/github/package/users/emails.php": "babef6a2f0fcb7e6d59b3194b80bacd28de0c5c8b649f6d13019ee868ee82025",
    "admin/libraries/github/package/users/followers.php": "8024cf35eb0a95e365400949d777493376ad2de272e80aa0f7450c94e3816767",
    "admin/libraries/github/package/users/keys.php": "6d105dcdef600e216e2b154d201b8124260e0f7a0d36c98e06a02c8be31567fe",
    "admin/libraries/github/package/users.php": "d72db95e6812975ad9bdb68e51b768936442729c2e0077e429352a15d669387a",
    "admin/libraries/github/package.php": "cc7658f564ca8d33cb13906a9cbcf5bff70736896ed861c9c0bd7a25cf082fa2",
    "admin/libraries/github/refs.php": "afe2f7f17fcf030e3bdbb90acf82ab5e10e9d5fda0cd1d61028f115a88f6a84e",
    "admin/libraries/github/statuses.php": "2b0303a765fc07c26338369621e8c7d29b1bd16d7f174c117c55d4cb68bed7ee",
    "admin/libraries/google/auth/oauth2.php": "9dd9ad7638f24369baa0de65494501d7d660fcb28309be2038b10aacf4e654f9",
    "admin/libraries/google/auth.php": "b6458743ebb8a734eeef0adb1605f33fbe46f7c89df7913b936259514af182c7",
    "admin/libraries/google/data/adsense.php": "f8753fa8256f9c4bcf0254b16b2104ad4d080fb7cae233e2b2d7e34f0e48c329",
    "admin/libraries/google/data/calendar.php": "caf4ea117b85f3b29b26bcce0a344d785d71db4a4628dd56da9f15d9e0a9555f",
    "admin/libraries/google/data/picasa/album.php": "525e202b8972a85d754a5398a1c6d10c69f8df1903d70621ea6aa60f32fc5722",
    "admin/libraries/google/data/picasa/photo.php": "2cb17e38a793be6d437decaf4ba0d5d8e7ec0a1bfb1010ba97c2493a33c258c9",
    "admin/libraries/google/data/picasa.php": "7d2a18c3f62384d978d819d06dc62ca94123db598892135915decd3c74096fff",
    "admin/libraries/google/data/plus/activities.php": "765bcc233dab7d5448ee289df58bd4bbbde5eb12853a010edd148d79ea7a9414",
    "admin/libraries/google/data/plus/comments.php": "4c9249d8befb3dcf4858d81d45de22dc0c33925d92a7b4895ead78169ef984b9",
    "admin/libraries/google/data/plus/people.php": "2c861c5ae75c31ad6a800d10cd6843215f94a65c3c2b94a628e95cb64f2c2886",
    "admin/libraries/google/data/plus.php": "ce1da72e9e8d29310b3f23a2f695c268e0d35c9c9fc0cfc9ce0b402aa360023c",
    "admin/libraries/google/data.php": "0b8a5447979d8a8989220b206343fb85e29ab971e84111abe9a3458e7eb7bfa0",
    "admin/libraries/google/embed/analytics.php": "c67374d6b5241855a51537c98e186dba8de36eecc3243cc40f63a38f01728efd",
    "admin/libraries/google/embed/maps.php": "1a72fc8d1526bfe077b02c9fb8b75f9f4b0be2c59442953d550352099a777d6f",
    "admin/libraries/google/embed.php": "f326cdde08a87180c76782ca2527ee80e638bba9dde1502847b2212dffd846b4",
    "admin/libraries/google/google.php": "6375dca56edd5f7a8070ff66518267f504f23601bfb2c4031d21d19a9e159100",
    "site/libraries/fullcalendar/fullcalendar.php": "7b6da11c6485366f5f0abfabfdc51adbb82145391252c4bc94913bbf8713d3b4",
    "site/libraries/gcalendar/view.php": "f073f232ee20faac26923522867e9568ca6909e7379c0b8b33302473a3dd2e43",
}

OBSOLETE_PLATFORM_LIBRARY_DEPENDENCIES = {
    "admin/src/Legacy/LegacyBootstrap.php": "eb735d6f22b65977ff355b53c4b91cdcf35ea208ea429380918a40874b692ead",
    "admin/src/Model/GithubModel.php": "1b59ccbfcd365fa866d261402cfbe4edff85b2e226d2e52044b7afa492af9e79",
    "admin/src/Model/CpanelModel.php": "da5a3c4f4b1acdc1c21428dc8569ea2c5df3bddb75b1d0014ddd4588a1b78b23",
    "admin/src/Model/JsmgcalendarimportModel.php": "41977eacfb40f68dc52b0bc86831989b455dcdc00bff336ad410b6e9df91f977",
    "admin/src/Service/GoogleCalendarMatchSynchronizer.php": "10bb519d8051e36519506a1e7db51f5cd49f988dd400b37aff5a6e7c568dbd08",
    "site/src/Service/GoogleCalendarReadService.php": "d41b1794031564d766720467afdf27ba901234faad73d4b8df36aa5176cf38d2",
    "modules/mod_sportsmanagement_gcalendar/src/Helper/GcalendarHelper.php": "3fecb0b6c8c03b758bae1d54c3a7830d87935be9e7b1ebd8e35da648e62567ff",
    "modules/mod_sportsmanagement_google_calendar/src/Helper/GoogleCalendarHelper.php": "240b3465a20afb790132f245cc5ec509058a2fb9fc026d8296303bf794a5c5b8",
    "plugins/jsm_bootstrap/src/Extension/SportsmanagementBootstrap.php": "edf32d6d96a8fb63742e65c43bec6ee0dcf7bab218da92e229ebc47d981a1eb7",
}


def obsolete_platform_library_references(root):
    """Conservative scan for direct class names and old library paths."""
    pattern = re.compile(
        r"\b(?:JGithub\w*|JGoogle\w*|CBootstrap|jsmFullcalendar|GCalendarView)\b"
        r"|libraries[./\\](?:github|google)(?:[./\\]|(?=['\"]))"
        r"|cbootstrap\.php|fullcalendar[/\\]fullcalendar\.php|gcalendar[/\\]view\.php",
        re.I)
    # Recognise dotted import lists passed to a dynamic libraries.<name> loader.
    dotted = [re.escape(".".join(PurePosixPath(name).with_suffix("").parts[2:]))
              for name in SOURCE_RETIRED_PLATFORM_LIBRARIES]
    dotted_import = re.compile(r"['\"](?:" + "|".join(dotted) + r")['\"]", re.I)
    references = set()
    for folder in ("admin", "site", "modules", "plugins", "media"):
        for source in (root / folder).rglob("*"):
            if source.suffix.lower() not in {".php", ".xml", ".js", ".json", ".ini"}:
                continue
            name = source.relative_to(root).as_posix()
            if name in SOURCE_RETIRED_PLATFORM_LIBRARIES or source.is_symlink() or not source.is_file():
                continue
            text = source.read_text(encoding="utf-8", errors="replace")
            if pattern.search(text) or dotted_import.search(text):
                references.add(name)
    return references


def reviewed_obsolete_platform_libraries(root):
    """Omit exact reviewed restores or absent files; protect customised groups."""
    candidates = reviewed_retired_helpers(root, SOURCE_RETIRED_PLATFORM_LIBRARIES)
    dependencies = reviewed_retired_helpers(root, OBSOLETE_PLATFORM_LIBRARY_DEPENDENCIES)
    if (len(dependencies) != len(OBSOLETE_PLATFORM_LIBRARY_DEPENDENCIES)
            or obsolete_platform_library_references(root)):
        return set()
    for name in SOURCE_RETIRED_PLATFORM_LIBRARIES:
        source = root / name
        if not source.exists() and not source.is_symlink():
            candidates.add(PurePosixPath(name))
    if len(candidates) != len(SOURCE_RETIRED_PLATFORM_LIBRARIES):
        return set()
    return candidates



# All 79 administrator form/alias paths passed the four real reduced Joomla
# 5/6 installations (51993525240). Source copies are now retired. Do not
# auto-delete existing copies on production upgrades.
SOURCE_RETIRED_ADDITIONAL_ADMIN_FORMS = {
    "admin/models/forms/filter_clubs.xml": ("1af50a61f130346de85e12fddf2f2bad944d61f39d5c090d7a998b12a70dd434", "376f98d34a952bcb992951959d9ace0c25b4165c256ac9a5eb3a80600dffc1f7"),
    "admin/models/forms/filter_divisions.xml": ("8340d5a615145d61fb46168ab18d5c02814cdef234f9790821808870b1ebdcb0", "dd6e449691b1e8cc763db1f0a24b8a452ae44bb075ee6ef63d024c3652485136"),
    "admin/models/forms/filter_players.xml": ("f30a66918a68b9fad4020c3341f65c8a883a1382ce2f89b47915377b8903429d", "f30a66918a68b9fad4020c3341f65c8a883a1382ce2f89b47915377b8903429d"),
    "admin/models/forms/filter_predictiongames.xml": ("76f642c86c8d85e0706e9597d52b3cade54b18afe37b047350ae20e80e976eaf", "d6703f6026e6ec960b953e5a9950c1a52b3e65798124a1ea4776e603144dc67d"),
    "admin/models/forms/filter_predictiongroups.xml": ("76f642c86c8d85e0706e9597d52b3cade54b18afe37b047350ae20e80e976eaf", "d6703f6026e6ec960b953e5a9950c1a52b3e65798124a1ea4776e603144dc67d"),
    "admin/models/forms/filter_predictionmembers.xml": ("76f642c86c8d85e0706e9597d52b3cade54b18afe37b047350ae20e80e976eaf", "d6703f6026e6ec960b953e5a9950c1a52b3e65798124a1ea4776e603144dc67d"),
    "admin/models/forms/filter_projectreferees.xml": ("e1d23bb968a1d9c83543015d2ef6be0061075b79353b2950ac3d7966b4ab41f0", "fb285054d2676812945fead83efe3b7a16e31dbb0e85dd1ca7068eab3662443b"),
    "admin/models/forms/filter_projects.xml": ("f940782b4f87b6a6c8b3fba229b5fb59f993416f1952a543d636c6f115a187ac", "f940782b4f87b6a6c8b3fba229b5fb59f993416f1952a543d636c6f115a187ac"),
    "admin/models/forms/filter_projectteams.xml": ("48bc0ae3cb180e21dde677e2d17ec2529456d412279ad8b2da76125e4c2ff4ff", "56e57adda3125f1ca26f5edd873e2a4cf4b870c1c61a687f55ac811f1bd0d964"),
    "admin/models/forms/filter_rounds.xml": ("768e63dc7175edddd1e6b064c703a323bde3ea084d183d4c69e472d82136ad7f", "768e63dc7175edddd1e6b064c703a323bde3ea084d183d4c69e472d82136ad7f"),
    "admin/models/forms/filter_smquotes.xml": ("306035eaa32758afb3930154ae134eb54b714d1e6d100d731025bfcdef6e97f3", "6cb9e3c094cb5c2ce0f1489db97b5f9af3fa3eab14989ffe68f86503abb3d10f"),
    "admin/models/forms/filter_teamplayers.xml": ("49e688f061a2ee4f2ca60c2030e58ce209c919f7fc4ef72c7bbafea4e539d8f5", "010fd41be25ba6b33851cebfcc87178808e9a49317d0a684c87a8086851a6911"),
    "admin/models/forms/match.xml": ("b8fd37d7129d87407d011d7eec01b2e2a204313d018608ec3657547347e3b834", "82a9953ac619efc4025150527510997b29780acb85760b0cc95924249f665077"),
    "admin/models/forms/player_original.xml": ("6d44f20d30415f610ce039118683fdb9b52249b2c8ab6c093c808c9ecc3ad0dc", "7307a8bef597dddf8da9cf5ea25a97ff90db0433911cd09b37a120093dc0c4d9"),
    "admin/models/forms/player_request.xml": ("69aa56980fc74ce7dfbebb0009cbe119fc08e013d56938dd766d08454c59a6e0", "bc3882801227066a26d1b1c5923bf3c0d1f035e6cefc47880fe9cea2ac74b9da"),
    "admin/models/forms/smquote.xml": ("8a9b833017c0cc558d83084aea7e65e44586d9fc5a863fc98a1752d949deb587", "7eb2c3e22de7085d5c33020d9d5f3ac7961e3b7e7844f9837c0562477750e350"),
    "admin/models/forms/teamplayer.xml": ("8e54900546fb41f1766892d74f50f184234ac28ad315b0ec6888d2b5afdf8dbf", "12d9f2ee1c63c8bd8286788d0245dec4a4a5c237c60e3c9fe509978212572ef9"),
    "admin/models/forms/teamstaff.xml": ("7ecd51db72499306f0bf81e233c966229de4e093ebf1b060371a8e0da035784a", "3edf2a34506d181157429dbe4c0cc184811870b59c418001952f9c13d5463078"),
    "admin/models/forms/template.xml": ("45f78ce2bd443d5b700f49fa38667b9e1a445ca29ec32ff6c371c11a28926935", "87e0965c6af7eb685d9c20956eda3156802dcf136b781b8e11e6f73bfb5e3e27"),
    "admin/models/forms/treeto.xml": ("2dc98ace5294e2c3096b388e7607012286003b0fe93faee942c3e3628f3590a3", "96faf0ee908813c84171d355a4d771a92a2953e07843df17f21302ae1be3084e"),
    "admin/models/forms/treetonode.xml": ("de441ce9b814c49896001e4ebac638d5f07d5f67387c1671df13edd150558a73", "4085008bc0999e3bd111df6c99286d4cff6d1ba7aefa613b6c8ff4e9a4f96785"),
}

# Exact forwarding bridges; generic Joomla field names and the historical
# dependsql_jl special case are deliberately not part of this trial.
SOURCE_RETIRED_ADDITIONAL_FORM_ALIASES = {
    "admin/models/fields/acteventtype.php": ("jformfieldacteventtype", "Field\\ActeventtypeField", "3417226ba67ca070e4feacea9e97ec03896c3babab538395d49fa3965383466c", "79d93d3a1e47b89e59a2f56dce7fcdf21350dfb8a073c05db4fd9d2373cde723"),
    "admin/models/fields/actseason.php": ("jformfieldactseason", "Field\\ActseasonField", "108d613fefa7b2b8285a8285778dcf0f99e34f65f97d3f86e16ac8d2dfd3ffe3", "bca6b9ca5aadaa71dec58c0483101786215bc26231449fcda85ca1e85becbd5b"),
    "admin/models/fields/agegrouplist.php": ("jformfieldagegrouplist", "Field\\AgegrouplistField", "dcabe7b55ee1857f17b22c6e202515a4f5e9e45fb8ec164c0126eddec58d38dd", "335b6585c17f187d91d9658de5bf0a9a85b79e1d54637fc2ca85aa24e2f6a078"),
    "admin/models/fields/associationslist.php": ("jformfieldassociationslist", "Field\\AssociationslistField", "15bbdc51e54fd22fd68a911d66966bf3d943a08a72cb5527eb43fd5ead9eaa48", "184c5ab31b9c45307b003fec2898bf82d2c62464b480f3907899d648803b296d"),
    "admin/models/fields/categorylistk2.php": ("jformfieldcategorylistk2", "Field\\Categorylistk2Field", "f156ddc433a67f4374d16fd7412158785a159e2ad6956f9ee38b40ced2f5e859", "66a071952bf4436fd339418fa3698c7fab491bcdd53ab96d638a6b664ac789ad"),
    "admin/models/fields/clubs.php": ("jformfieldclubs", "Field\\ClubsField", "35672804db0d350e608e7c05c2dfad0eb8a9827863859e4965c54f2f0c319106", "4dee65db4229c2907dfbbd6d7ea5d91f7539a24b3e7237c8b2838bb92b16e812"),
    "admin/models/fields/coefficientyears.php": ("jformfieldcoefficientyears", "Field\\CoefficientyearsField", "bc3815537df8c81cccd7b5fc3053329c46b0da3de4e30d7d28a25134e1dc3891", "b8fb3904f6a24b659b39043dab3c2f13fa0760362e51dfda617fb605dd1e1327"),
    "admin/models/fields/countryassociation.php": ("jformfieldcountryassociation", "Field\\CountryassociationField", "5b7bcb18599481f995bde2fda868592cfb7eaf305dbb65c9fdcc2647f684cba8", "1052cc5b7b438b1c4f77a1436ba44d25e14f68de2e2f63c93d37eafe8d643a73"),
    "admin/models/fields/countrylist.php": ("jformfieldcountrylist", "Field\\CountrylistField", "96a0ce64f230a88c29296d1847acf41124e3e0eaf6f7cd7ab268d41f7c779e1b", "eca5d958468a29341dab927e545d2b1e49f097d42528e6879803db5f5656f12c"),
    "admin/models/fields/customcalendar.php": ("jformfieldcustomcalendar", "Field\\CustomcalendarField", "9c92d5000638d04dba7f026708e9fa8a473ff51b03a8764d688ee7e037ef55d6", "747b96c05676bf18f1bb7f355e062786b91b8d2ef0b7238d53e71e07e8f7cdf3"),
    "admin/models/fields/datetimechooser.php": ("jformfielddatetimechooser", "Field\\DatetimechooserField", "77982917415106571afbdaaae38399b69d3f500f046aaa9ee644529b399b0d98", "a066d2249ac7d6f471e5d2e734f11c348053b109868f7f74fa6558c0a0216822"),
    "admin/models/fields/eventtypelist.php": ("jformfieldeventtypelist", "Field\\EventtypelistField", "c746076f1181ea527ee5815fd56cfc933c5c707f8b5ffb10ba70b0af40235229", "0af876ea423afa8873044176c2c474bc03767b2157eed5a5d10ef023de028b87"),
    "admin/models/fields/extensionauthor.php": ("jformfieldextensionauthor", "Field\\ExtensionauthorField", "95bd46b5e6e56f166921b9eb092a84109d646c89022dbfa080dda49983d2b7a6", "69c7942f354c5d367a8d83bd8a0241534ef1531aa2a2dbf88fb5ce30c2c28474"),
    "admin/models/fields/extensionlink.php": ("jformfieldextensionlink", "Field\\ExtensionlinkField", "d2de25c762f29370b1be47f21787432fe0c872aa42295e14f650143f6eb44296", "9373e8f5c2c905adac2d8b30c6445659d45b1451144d2e24b2706a170dad4ec3"),
    "admin/models/fields/extensionmessage.php": ("jformfieldextensionmessage", "Field\\ExtensionmessageField", "c7f903eff6ba0f53be9b4f3696df452e36ff4adc1de1b2c38678e19bd6711168", "68de1df77c78a5da268a51e445912e6207aa3fb774385e2ad0bc41159a1c5b1b"),
    "admin/models/fields/extensionsubtitle.php": ("jformfieldextensionsubtitle", "Field\\ExtensionsubtitleField", "9954af288c8bb1165c0c7010378b9b93f31cbe1e4c6950cfabda9579bb280783", "6d4da4d3b042a9d0f43a8bc6d82f5d09e6e5d7c0cdc51bd4518c894e3bfc5cc9"),
    "admin/models/fields/extensiontranslators.php": ("jformfieldextensiontranslators", "Field\\ExtensiontranslatorsField", "ee5e79f0486f69b7c90f216112aa7d0ead4a36fada5f55869a990c17ef8068b5", "3e3096a107eddfffe3ba0f38b52f74d884ee962fa2ebe746746c921e0d5d9cab"),
    "admin/models/fields/extensionversion.php": ("jformfieldextensionversion", "Field\\ExtensionversionField", "b4fd6ba084476bb2bedf1d6e785b1270821e2f0a736d8ea060dea6c27a22b71a", "5aa2fd8c5a0833efafef470531001a98d04d6367bf74ead68d307711d8b6b193"),
    "admin/models/fields/geocomplete.php": ("jformfieldgeocomplete", "Field\\GeocompleteField", "41e1fc1090be62cb9b91491edcee74079d08df7085bcf098a6ceb26eda6e9c95", "79d2544953f0a493fff6af8354660689d228067477a9318170582a726ad48669"),
    "admin/models/fields/googleapikey.php": ("jformfieldgoogleapikey", "Field\\GoogleapikeyField", "12b88ce93b7a277557bdab9261f6dd78cee0d796b32f64650ffe2c6f1c3df915", "cec12c6af3eabdf56a0ea440a9d2890bbe0d86de572a6d37daef27ac5c910ea1"),
    "admin/models/fields/googlecolorchooser.php": ("jformfieldgooglecolorchooser", "Field\\GooglecolorchooserField", "070fe5fc1bb24853ede0e9b063e9d53b2a50d7c0d2e224bc6cf602e617accd0c", "729c88857b6c62571a16cdeff7c777caaa40eca7e2839f07e22ebf0648245897"),
    "admin/models/fields/googletimezones.php": ("jformfieldgoogletimezones", "Field\\GoogletimezonesField", "ed0c793567638b6a10e137167358e524d78d345c6235edf9ea2dd5414f6f754a", "8473a74164d96b73b412e148b24bc5e31b313deb94e9b366ba20631ca4d38857"),
    "admin/models/fields/jlmenuitems.php": ("jformfieldjlmenuitems", "Field\\JlmenuitemsField", "a5b5fe2adb79cbbf4db2d09787e48ef20046ca9819a201a07933c1cd7e0b3dc4", "fa666b6e50423fbf3b40d64f5e90b2dc6a76b7114bd2b46753c9dcc67431a455"),
    "admin/models/fields/jsmcolorsranking.php": ("jformfieldjsmcolorsranking", "Field\\JsmcolorsrankingField", "4c139423d3b5da51bee7d32b1a30d832c24e19b7592b60e6d15c847a5277e1a0", "08ae1f4b148368693e00162444c7d8af56459a36ee7efe05840dc8d5cc94fbd9"),
    "admin/models/fields/jsmlink.php": ("jformfieldjsmlink", "Field\\JsmlinkField", "3993529a92613f9b06610b466ea59cc1ebbb517d432e6a63949369ca4f8cd6f9", "93cd9602f4ef1f61a8283aee1aa6993b91acd53d04204ea11dbf5159862b1876"),
    "admin/models/fields/jsmmenuitems.php": ("jformfieldjsmmenuitems", "Field\\JsmmenuitemsField", "3e294766b25f34c6caaddc19ac00d7fb5c63227b8e8c5424ea77cd9830429fe6", "74e4471d469f3d7b8811f8dcf053e48333430b5613f3a9086080fed17e193a77"),
    "admin/models/fields/jsmmessage.php": ("jformfieldjsmmessage", "Field\\JsmmessageField", "8c010d9b4a2ee5acfab15a9e90cea6a1a660e8fa2c7fc9be1ab2b6e387e7123b", "1af6e7cb2f5bf18a24a6639e8649d74e88aa7c20ca091780b208a7f3b43fac84"),
    "admin/models/fields/jsmsubtitle.php": ("jformfieldjsmsubtitle", "Field\\JsmsubtitleField", "44bdfb56722ecfa54987d0d07a4034eab6fa44a30b682162a1dc4f52f35f38b7", "adf1d9ee471f116df7d489856158ef55029ed24b58c74e30a5baf6f2b8e5bc90"),
    "admin/models/fields/jsmtitle.php": ("jformfieldjsmtitle", "Field\\JsmtitleField", "66564233d79739ff7fb7eb5f5e8bfc40ef7157ff0da041828166884affce190b", "b49e1154017a681edb7cda2476cd3d07b6cf9326af38fc664f72918c5990e2ec"),
    "admin/models/fields/languagecharacter.php": ("jformfieldlanguagecharacter", "Field\\LanguagecharacterField", "3e1c80947c79c79306b2771ceb2fb2268d14138a714f78986a67aff3422c0b4d", "1db996dd9ecf790abbc073f8d036f32d652a91240acb2578bdea1bfb5c4a19b9"),
    "admin/models/fields/leaguelevel.php": ("jformfieldleaguelevel", "Field\\LeaguelevelField", "5153aa0718769c7636dd10f4eb9eafbcbb693d6acac90a5455c99ed21c1a0729", "b263ffe49379d9ad9fb290158ba62b081112d5baea7a10859d54e5c5942bdfc5"),
    "admin/models/fields/matchdaylist.php": ("jformfieldmatchdaylist", "Field\\MatchdaylistField", "17c342c8e8216d7e4c337913320191ca286572d61821423689d0a0b903b564d1", "342ff9d9e80076600408b9a7bc833ddd6690566ce7b4eb9e66fc8d2d9e8cc31d"),
    "admin/models/fields/nameformat.php": ("jformfieldnameformat", "Field\\NameformatField", "c688f763510769690ce24065f7fa9a8ba822b2c4efbe9f32368bce81f6afa0e0", "366ce2bd54f973f03e83f9b8e77df01eb9e18557705e67609876b349b3ec12b0"),
    "admin/models/fields/pagetitleformat.php": ("jformfieldpagetitleformat", "Field\\PagetitleformatField", "c3d193cbd28769def456185e132fc1eba695e2e8a67a1e08861dece43e19b13e", "d8fbb0d086189299d699679931588514e829bcec647860636921d959ebd200e0"),
    "admin/models/fields/personagegroup.php": ("jformfieldpersonagegroup", "Field\\PersonagegroupField", "d22f03fa7d6b03007c873979bccaf9fbd3e4409db37612385e96d338d6a33ca2", "f422ebcde0a646dc313f17129d762b20ea4b1bf3c45019b7eb09053b982c3248"),
    "admin/models/fields/personlist.php": ("jformfieldpersonlist", "Field\\PersonlistField", "20065634fabdef136c9a3f6da5d8dde40ff2fce5960ef9ae37a179e2949c9d28", "6d935220150223e875ec71a5c2f9f8108fc022a26acaa5ea61ac2a3b38ae763f"),
    "admin/models/fields/playgroundlist.php": ("jformfieldplaygroundlist", "Field\\PlaygroundlistField", "f163861cafc3c84ad631a4d1ac0fd35b018fb49ad8f27f07e7ca55bcfed03944", "ce248b6111a399daec7b5a8dd31816b74781d16c92a8335e7251a4b346331a2d"),
    "admin/models/fields/playgrounds.php": ("jformfieldplaygrounds", "Field\\PlaygroundsField", "dea3bcb49e54d316c0b699bc4bddc6cb76e4b2217eeb665bf47d0d1f9dead4ba", "b0231b173f82ea45d35ac2bde211151db7318fb36a5107b3a903759ef0658ed8"),
    "admin/models/fields/positionlist.php": ("jformfieldpositionlist", "Field\\PositionlistField", "c7a2e2978ad6eec994440eef198e86d8dcf6b09051ee188ce6227a7852ceb2d4", "4d32eab26a735d853089d0da30a8b05b3d356f4b2b70f9a6d46f2737b88a8860"),
    "admin/models/fields/predictiongame.php": ("jformfieldpredictiongame", "Field\\PredictiongameField", "d4a1e7f3fbf16d64c78763654b7316a0cea8519bdf9b351864fe622c40bfe370", "85b565982bf618eaf3f92388dd38e7a349c0202888f5712b9d3b17ef34685217"),
    "admin/models/fields/predictiongames.php": ("jformfieldpredictiongames", "Field\\PredictiongamesField", "65f3228608a66ea514d9c48aed0c62304faca1215781e76d72cdea2f651612b0", "dd6e2b0c50a6e0de2706bbf6375762c73f240d79c49dd2d0fafc9fbc6382a19c"),
    "admin/models/fields/projectdivisionlist.php": ("jformfieldprojectdivisionlist", "Field\\ProjectdivisionField", "e7e084d662f5f06b96ac1dc30e72e67d7513126441720ff26fee45ca51095926", "90359700ba02d48a1706102af5798b3b6f915f26384ee01eae67c37a9fd25192"),
    "admin/models/fields/projectlist.php": ("jformfieldprojectlist", "Field\\ProjectlistField", "703e74c25b6a53cf39c48d7975cc19576a05254005216427ac47aa155bc811a8", "50c5d94bd8f1bebdd6312c542499a85cbd74556d1967bc37e8bf58f9570e9f8f"),
    "admin/models/fields/projectpositionlist.php": ("jformfieldprojectpositionlist", "Field\\ProjectpositionlistField", "99912aa73ea0d5a55224b6fc1a04da51a7f80108bd762aaa649acc4ada013a9a", "944776fb9a098afe039a28d99d10f9e6406b7d199b3e192aa734907ae81f838d"),
    "admin/models/fields/projectpositionreferee.php": ("jformfieldprojectpositionreferee", "Field\\ProjectpositionrefereeField", "4aa6589c88db61e691fd04d7b060fe833632f864574ed8372bd03b1427fe3d78", "ada3492477fadd0abfcbb126f35354f88a77c6fd4afd037555783eda8e0f066b"),
    "admin/models/fields/projectrounds.php": ("jformfieldprojectrounds", "Field\\ProjectroundsField", "f84730b9d7735cb473a1af8dba3ae25bc68004df7466fd83eac3ec11049d964e", "251579e7c9c7f55f771fb35b08e695ca23abe1f2adc3e73697f6bce17cb6c18c"),
    "admin/models/fields/projects.php": ("jformfieldprojects", "Field\\ProjectsField", "67ccb537172ea0a77eb1379eca89045d3817cb210bf6c3a760176f91ef83d5c4", "7cf41fbfa1ef84499ca86afa2c888f18eca7ee28e3914a7ac082d2219723769d"),
    "admin/models/fields/seasoncheckbox.php": ("jformfieldseasoncheckbox", "Field\\SeasoncheckboxField", "8a663f230adba6c810cb0fb355ce8f19adde837c7eb51df9a169a8e1937fecc2", "bd04479441470431278dbf54b6de794e13c13dbd024652b09c1f55e71d934503"),
    "admin/models/fields/seasonteamperson.php": ("jformfieldseasonteamperson", "Field\\SeasonteampersonField", "d68aeac05613d088aca83c6d8a2503cc41617f85d5ef11b24108e94e86af03ab", "db13e731cbdcd5e63c16a8e7ecb3ec7cddd66c2be89b728e28277e05cff9f19b"),
    "admin/models/fields/serialnumber.php": ("jformfieldserialnumber", "Field\\SerialnumberField", "862641802ac61d9b53c161da86d8d3f73f074e0f2aa2ec76b72f92899b432a63", "d226171cdf3313ea83f52cc762d1c7f31e8248949b89d7c6107205e4694a39d8"),
    "admin/models/fields/sortorder.php": ("jformfieldsortorder", "Field\\SortorderField", "f2f72f2804230277082e81e5f8e3ff48bfc52c80c0564124026d014957bad0b3", "0790c40b12762aae77d39d7287d118dc975f8baf66cbaaec187ee6cdf99b21d7"),
    "admin/models/fields/sportsmanagement.php": ("jformfieldsportsmanagement", "Field\\SportsmanagementField", "305eb8654f12039490f468076b1ecc26ec00eb56bd5908a15c78c9feea18fe47", "5401ab7ae1ccc8b2738f5de954eb7f324e58bcc8a41471196c37751687abf370"),
    "admin/models/fields/sywonlinehelp.php": ("jformfieldsywonlinehelp", "Field\\SywonlinehelpField", "26042d51ace6dda3bed2fcb62b9c9901a339c89b5ff9ac43dfc7e1408297dd97", "4ca2dae041cd41275304a2ff5727bf28fd44783f6eb4bddb697d169101040c52"),
    "admin/models/fields/teamlist.php": ("jformfieldteamlist", "Field\\TeamlistField", "3aeabf0e1c6a6f485a79c257d60caddcc0885b93ea023ebd07f96dfcd3104a56", "4d56df7fd0a14375903c9ae83162f1f886288f077ed3eaacf089eaba19f6ac1e"),
    "admin/models/fields/teams.php": ("jformfieldteams", "Field\\TeamsField", "6ff404f06ea083f514c7ee8da4d7c62db2f7992e311c21eca413f17fb359bfd2", "7b20f07afb3167fd576f931d3e6fe3d646eaf4421d2f6603f449acfd3a5d27ab"),
    "admin/models/fields/textarea2.php": ("jformfieldtextarea2", "Field\\Textarea2Field", "305efcd5c5723d6c6e81e9db5c97159ce078a6b3524533986c6a804d41f59739", "954876cf8aa0a76afe435d6d1411d03d2030a9814c65a1862f11aa8c46c01c77"),
    "admin/models/fields/userfields.php": ("jformfielduserfields", "Field\\UserfieldsField", "9c26bddaff9e2ec18cbbed33d702afecb41770df3d7deea44aa733cd85b3fba9", "783bce8dd230925b5c241dea89ba4eff8d6b67ea056ef24aba57a920180fd5c9"),
    "admin/models/rules/greeting.php": ("jformrulegreeting", "Rule\\GreetingRule", "b61c4b04b5610af182b249134abbab43af67c02479943024e8a90fe799f15641", "b4a0d63271a637cb076a6b9a1cb9cedcc6de2099b47b86b172750e65e7a3996c"),
}


def native_form_routing_signature(element):
    """Compare every field, attribute and value except native lookup routing."""
    attributes = {key: value for key, value in element.attrib.items()
                  if key not in {"addfieldpath", "addrulepath", "addfieldprefix", "addruleprefix"}}
    # Joomla field type names are case-insensitive; the Kunena field now uses
    # its actual PSR-4 casing in the native frontend club form.
    if element.tag == "field" and attributes.get("type", "").lower() == "kunenacategorylist":
        attributes["type"] = "kunenacategorylist"
    return (element.tag, sorted(attributes.items()), (element.text or "").strip(),
            [(native_form_routing_signature(child), (child.tail or "").strip()) for child in element])


def reviewed_additional_native_forms(root):
    """Select absent retired forms or exact restores with equivalent native XML."""
    return reviewed_native_form_pairs(root, SOURCE_RETIRED_ADDITIONAL_ADMIN_FORMS, client="admin")


def reviewed_native_form_pairs(root, pairs, client):
    reviewed = set()
    for name, hashes in pairs.items():
        relative = PurePosixPath(name)
        old, native = root / relative, root / client / "forms" / relative.name
        if not native.is_file() or native.is_symlink() or old.is_symlink():
            continue
        # A retired path stays absent even as its native replacement evolves.
        # For a restored old file, only omit the reviewed byte-exact pair.
        if not old.exists():
            reviewed.add(relative)
            continue
        if not old.is_file() or tuple(hashlib.sha256(path.read_bytes()).hexdigest() for path in (old, native)) != hashes:
            continue
        try:
            old_xml, native_xml = ET.parse(old).getroot(), ET.parse(native).getroot()
        except ET.ParseError:
            continue
        if old_xml.tag != "form" or native_xml.tag != "form":
            continue
        if any(key in node.attrib for node in native_xml.iter() for key in ("addfieldpath", "addrulepath")):
            continue
        if native_form_routing_signature(old_xml) == native_form_routing_signature(native_xml):
            reviewed.add(relative)
    return reviewed


def reviewed_additional_form_aliases(root):
    """Check exact legacy forwarder, native target and lazy alias registry."""
    return reviewed_retired_form_aliases(root, SOURCE_RETIRED_ADDITIONAL_FORM_ALIASES)


def reviewed_retired_form_aliases(root, candidates):
    registry = root / "admin/src/Legacy/LegacyFormAliases.php"
    if not registry.is_file() or registry.is_symlink():
        return set()
    mapping = registry.read_text(encoding="utf-8")
    reviewed = set()
    for name, (alias, target, old_hash, native_hash) in candidates.items():
        relative = PurePosixPath(name)
        native = root / "admin/src" / (target.replace("\\", "/") + ".php")
        old = root / relative
        if not native.is_file() or native.is_symlink() or old.is_symlink():
            continue
        if old.exists() and (not old.is_file() or tuple(hashlib.sha256(path.read_bytes()).hexdigest() for path in (old, native)) != (old_hash, native_hash)):
            continue
        expected = "'" + alias + "' => '" + target.replace("\\", "\\\\") + "'"
        if expected in mapping:
            reviewed.add(relative)
    return reviewed


# All 29 remaining site form, element and placeholder paths passed the four
# real reduced Joomla 5/6 installations (51994385901). ImageSelect remains
# intentionally retained to avoid changing a generic global field alias.
SOURCE_RETIRED_ELEMENT_ALIASES = {
    "admin/elements/actseason.php": ("jformfieldactseason", "Field\\ActseasonField", "a3edf34658b583aa02ede4d1175428a01c7f3ef466a1d82172b2c707c9480d03", "bca6b9ca5aadaa71dec58c0483101786215bc26231449fcda85ca1e85becbd5b"),
    "admin/elements/agegroups.php": ("jformfieldagegroups", "Field\\AgegroupsField", "aace42e0582ec3e4de713795f7efbc7070aa75b96b5bdc315f29df9d8ebd2914", "109c90b194649c29e4c1c6df00a54e21cdd5e5c69e79d37779a7b0c0957e8fb1"),
    "admin/elements/avatarfromcomponent.php": ("jformfieldavatarfromcomponent", "Field\\AvatarfromcomponentField", "3fb87f3336168ee56f4829c72d51e2bf372d68076d9e63d2dc81d848069a525f", "8256381dd8d71da358fd82c5c521fc4eb93c5ac9bc1de19a87daa3106a9413ba"),
    "admin/elements/club.php": ("jformfieldclub", "Field\\ClubField", "e11d09dda02659ca8982b856261ad4e1de08d9db143f07751b2fc4fec9d9b73e", "1eec711d986bcc140beb54e7fa1b2d721525e0deffa446a4f5375bc879b8524f"),
    "admin/elements/clubs.php": ("jformfieldclubs", "Field\\ClubsField", "5b65eeab3912b7d272b2ee69c177a9e5dde91722c602ca56d60a9c6442e780ee", "4dee65db4229c2907dfbbd6d7ea5d91f7539a24b3e7237c8b2838bb92b16e812"),
    "admin/elements/colorpicker.php": ("jformfieldcolorpicker", "Field\\ColorpickerField", "1dc52431ae6c659f7aba9863d3d01cb9e33b8ed24cb6c8c7336316c426f0b002", "5354cdd27871d94f636940486f98fd1d3926d5f8f9d6b4e6cbd26d5b275bedc0"),
    "admin/elements/dependsql.php": ("jformfielddependsql", "Field\\DependsqlField", "77bef6d620e480f89e447ddea09b70b975a216a20b60ad87d0fc2223edfac147", "b7ca857160a1e80127dfa9f1786b8759ff55f4ef2902736b6229b7ba97f6d2ae"),
    "admin/elements/event.php": ("jformfieldevent", "Field\\EventField", "2bccac6943c55936a3409f76f5ef7a44a65c705f2d3e1e88eaeb2429aa8b7181", "c6f53230ef34eae3e32e18033aae3c4fb7967b5e541a414c8a7e9e6a29b2b69c"),
    "admin/elements/events.php": ("jformfieldevents", "Field\\EventsField", "50fe57143fcf2f4529d35049de13f6dc671ea410bf82bf3fa6d9f5466a13d5e8", "b4f1b85a444df30e757e03eb4b820fdc0741b1df77bf8aa3db35f06eadd19ed4"),
    "admin/elements/jlsql.php": ("jformfieldjlsql", "Field\\DependsqlField", "19b7bfc8790de3122a0c382098609e4cf1710b18df2cc79797148ad00f1b0111", "b7ca857160a1e80127dfa9f1786b8759ff55f4ef2902736b6229b7ba97f6d2ae"),
    "admin/elements/multidependsql.php": ("jformfieldmultidependsql", "Field\\MultidependsqlField", "c07257ba871ed27e34edacd1850730e000fac7ed39a4288353ce34a50e19c285", "21d759d4da5bc35e14f22ed07b5113736c2a22a7790d13dcd0414374487ab214"),
    "admin/elements/multilist.php": ("jformfieldmultilist", "Field\\MultilistField", "30ef84792791fd9024887dd6ff0f8d349cae449928843f354fd09e9bda9b1e7d", "8129ee6e0fb67a21667d20f0aa9334bd456a61874532cbba97a329dc986c27b8"),
    "admin/elements/nameformat.php": ("jformfieldnameformat", "Field\\NameformatField", "c9c9534193e8c9755b5c6054fbcdcbae83270a2977abb54c8ba1d8f54cfe959f", "366ce2bd54f973f03e83f9b8e77df01eb9e18557705e67609876b349b3ec12b0"),
    "admin/elements/playgrounds.php": ("jformfieldplaygrounds", "Field\\PlaygroundsField", "d8fec1eb7e259cc9b47e6e885426d4f2b38c7abe4ea0472e92efcd2f6c627cec", "b0231b173f82ea45d35ac2bde211151db7318fb36a5107b3a903759ef0658ed8"),
    "admin/elements/predictiongame.php": ("jformfieldpredictiongame", "Field\\PredictiongameField", "e752b9d07cdf7b7cd1df4ba4b8df3864dbaee3de71a5a4dc735d162467554d9c", "85b565982bf618eaf3f92388dd38e7a349c0202888f5712b9d3b17ef34685217"),
    "admin/elements/predictionmatchid.php": ("jformfieldpredictionmatchid", "Field\\PredictionmatchidField", "e6349d34fd49c4da6fadd1328d2a34fd3b998fc64b7ac8b88e54950e512fc8ba", "d54397a7acc9e93d15beeb537baa83977e4050a2d8b5841bbed16abacfeba500"),
    "admin/elements/predictionproteamid.php": ("jformfieldpredictionproteamid", "Field\\PredictionproteamidField", "69e3ee6af5af811e2807cc861d3089c12bfad8bab457381038f71356b978bb12", "7b2b8132e81627646dc6d65a04223bb6e9c19916de0bae923ff66915aa641bbb"),
    "admin/elements/predictionroundid.php": ("jformfieldpredictionroundid", "Field\\PredictionroundidField", "1e80f7547f7ebd758b4b7c8c1f62eb8781ec5a57cc0bbe761535a728f1386cf8", "9c457e82a0218041bb87d86f8dd365cc18fe06763890b06a73dd60771c56217b"),
    "admin/elements/project.php": ("jformfieldproject", "Field\\ProjectField", "d7dc76b30100fe520e06fd3c2e72e4a715251c956ec2ebc4810dc7c63a126299", "cd297ceafc0c7a2bc3c364c5d16765efe694142a72edf1f2382c10bffddad58a"),
    "admin/elements/projects.php": ("jformfieldprojects", "Field\\ProjectsField", "bc03db0aa9c0234f2fcb3e6058dfe6c67978eab40b523e463ee28f87f25497e3", "7cf41fbfa1ef84499ca86afa2c888f18eca7ee28e3914a7ac082d2219723769d"),
    "admin/elements/rankingcolumns.php": ("jformfieldrankingcolumns", "Field\\RankingcolumnsField", "0dbf108022f353de078ac654809a74d4b53cd7bfbb8ab7aa02e9e6d5efc5ee35", "5a4777817966542459217c8b36946028b0c9f765656e1139225de15614f3b6fd"),
    "admin/elements/rounds.php": ("jformfieldrounds", "Field\\RoundsField", "c9c39ad9e3d42f0022c1beeb89763ae38c70c6ff5cc345728329d4c14e66f33c", "54237550aa1cbc4bb425536c8aa52738747f0ec6d087acdc6ac72d393d858105"),
    "admin/elements/team.php": ("jformfieldteam", "Field\\TeamField", "45c4c95f14e9d76fb103aba45da9084f68dea410f704a99985ca2adcfced62b4", "2f2f353940b0b4f73c756597796cc0f6805161d01f1aa932e1c580617d96c76a"),
    "admin/elements/teamnameformat.php": ("jformfieldteamnameformat", "Field\\TeamnameformatField", "eda8ff779c0df6c86d785397f8e0e01c7441230e48193e994d42c99a5335b003", "cb24b7e33ae1201b4e17974d3e4537ed93f422947b77cc6aae1e47c67ff3830a"),
    "admin/elements/teams.php": ("jformfieldteams", "Field\\TeamsField", "65662abcfa5f223b9ecda95ab37a4426ec3fe176faa915f08d0497b52082ef49", "7b20f07afb3167fd576f931d3e6fe3d646eaf4421d2f6603f449acfd3a5d27ab"),
    "admin/models/fields/dependsql_jl.php": ("jformfielddependsql", "Field\\DependsqlField", "460a9a702e7cdee622205643ced7f170536fb3eab9a206dc064e486b8e015684", "b7ca857160a1e80127dfa9f1786b8759ff55f4ef2902736b6229b7ba97f6d2ae"),
}

SOURCE_RETIRED_ADDITIONAL_SITE_FORMS = {
    "site/models/forms/editclub.xml": ("7b4be6bc2943c380b257b51d0ef7d2e42823a9105fe26d746cd177597f90e0f4", "b3595884c38b2856c416974118fd7c09dbcc0a8820600517842d76f4331e46f5"),
    "site/models/forms/predictionuser.xml": ("d98ca1851c326b9ef091811d5d8dbf08b037bfe26cff2927659d96eabee23e19", "5c9f27e8af1846a371eaa72317d8b9c1d438a36638b5790da35b95475be62f00"),
}

SOURCE_RETIRED_FIELD_PLACEHOLDER = {
    "admin/models/fields/playgroundnotiz.php": "89b4f356dc777c0156a81cb918b7641fcc295c88f708bf8363c342c7a9807bbb",
}


def reviewed_additional_element_aliases(root):
    """Reuse the exact forwarder/native target/alias registry contract."""
    return reviewed_retired_form_aliases(root, SOURCE_RETIRED_ELEMENT_ALIASES)


def reviewed_additional_site_forms(root):
    """Verify both frontend form copies and their native field/rule routing."""
    return reviewed_native_form_pairs(root, SOURCE_RETIRED_ADDITIONAL_SITE_FORMS, client="site")


def reviewed_obsolete_field_placeholder(root):
    """A no-op field file may be omitted only if no direct consumer exists."""
    candidates = reviewed_retired_helpers(root, SOURCE_RETIRED_FIELD_PLACEHOLDER)
    for name in SOURCE_RETIRED_FIELD_PLACEHOLDER:
        source = root / name
        if not source.exists() and not source.is_symlink():
            candidates.add(PurePosixPath(name))
    if not candidates:
        return set()
    pattern = re.compile(r"models[./\\]fields[./\\]playgroundnotiz(?:\.php)?|type\s*=\s*['\"]playgroundnotiz['\"]", re.I)
    for folder in ("admin", "site", "modules", "plugins"):
        for source in (root / folder).rglob("*"):
            if source.suffix.lower() not in {".php", ".xml"} or source.is_symlink() or not source.is_file():
                continue
            if pattern.search(source.read_text(encoding="utf-8", errors="replace")):
                return set()
    return candidates


# Revised native forms: unlike exact XML duplicates, these intentionally retain
# the existing modern presentation, field implementations, and filter defaults.
# All 26 passed the real reduced Joomla 5/6 matrix (52008464292).
# Source copies are retired without adding production upgrade deletions.
SOURCE_RETIRED_REMAINING_ADMIN_FORMS = {
    'admin/models/forms/clublogohistory.xml': ('fc5c58032cd146b85d981008493e3bb491c1dff2f493712fa1aaada9448a3a38', '2a0f3a558611d3595a20d9da07b436daef5c334f46dd843aa3b72e62cdd2fd4a'),
    'admin/models/forms/filter_agegroups.xml': ('40a5ce7b3579db178c66ae880a4f638b78b620ad3fea0a28ef5fc97efe247e33', '28106dd7b9118b5fdc09313458efe5c3a8df8321de6639965abe2ccdf49dbb33'),
    'admin/models/forms/filter_clubnames.xml': ('00c20965c341729aee7900314da0f035f6ee793ac40e5db9e04a674e1b89cd95', '87b9bb0544342922a8e7e88ea2a744ac761d0e385f166db7d84e4ff3846b3730'),
    'admin/models/forms/filter_eventtypes.xml': ('d902cf740e137b5357a9ebc16f693cc26dbfe1b188cf7eafaf7417d995f8dc11', '7c452928f7ce870beb375fe307cdeb8933264e4fc0ae499114119c6ee9f304f2'),
    'admin/models/forms/filter_extrafields.xml': ('fde689de249c002eda34b491f5e05a232499570f30e728c5544e4c6b0e964e2b', '6164118c0cdea8bb32d1813b187273ebd914157c7accd565247a0bad57403168'),
    'admin/models/forms/filter_jlextassociations.xml': ('9316fda47718f6332551f413d8e81384da91be3ce8537512f23b9be1eef12981', '8fb5ce01c704bedf38eb6f9145b6f30a7e837d1a5db596d0d9cf4365677b7bb8'),
    'admin/models/forms/filter_jlextcountries.xml': ('b66f4e0a20fed8f920c5faafd3ed821d6de26bf7f5221629ca19fb9a6595e57a', '0b62b8e9a95b81a3123bfa94ac7ba5e01275ded6d4069d694a9110db47ee9c90'),
    'admin/models/forms/filter_jlextfederations.xml': ('58118f7764ee6c8d34b831a40a84e485cbfd35f9c1a056cf1d39fac69182724a', '8d9bd8196d2cb55d6e3d7ed907bedefb85b0e05b86c84e1dd710281e993556e6'),
    'admin/models/forms/filter_leagues.xml': ('55d6ebc3e00c2a3d2ab613587e8953cffb67cb7981a065cef8a7c620c38a0f64', '1369abd27e62635536454aabe19fd53a5a1cc4b4cb3c92027007b107b0c1cb35'),
    'admin/models/forms/filter_playgrounds.xml': ('fb512b8c8fce9327a7c1a1cc66a122dce888ccf256d24252b8a6d30c11103d6f', 'e87f9dcf3b3450ff3fb517b44685bc9c829d1ec87fe368d95f9dca9068029409'),
    'admin/models/forms/filter_positions.xml': ('37aa21e008e042c71250afc173c695c843a04b4c460093846a74a78c7a64febc', '652dc810be08b6eb76f8a06f5857852aaf5264fdc68447728d526f60c41814ea'),
    'admin/models/forms/filter_predictiontemplates.xml': ('76f642c86c8d85e0706e9597d52b3cade54b18afe37b047350ae20e80e976eaf', '2cddc26336fe582882a8419bb8ae75e4b054a8c42e6f51bf633f825cacb439d3'),
    'admin/models/forms/filter_rosterpositions.xml': ('2921ced3f2c6cd11103bf55763814406f91330940bd5714a13f7d0d38ece671b', 'e82697f5a03738ea05656d10448a20814937f791443488adbcf1367af6b08131'),
    'admin/models/forms/filter_seasons.xml': ('40a5ce7b3579db178c66ae880a4f638b78b620ad3fea0a28ef5fc97efe247e33', '1eebaa5c3049714de8a6f8d4c8cfec036bd7a006e977d76d4fbae121ebd39075'),
    'admin/models/forms/filter_sportstypes.xml': ('3199ac8695a0cf9783ef0eaccf7d1336a8683d6a24767fed327ff31e4b18b54f', '90f8073cc4f89149ba2e248d53f1a4c267852d620043592ad55d3b3eaf5da5ac'),
    'admin/models/forms/filter_teams.xml': ('2e8662b0ef11ce9bce811e59137082f69dfb30db79ab8d16d19893164e650c14', 'e2a2b8704e4f115ca2811c373fe5466770c9c22ba6f001309924a5537914d23f'),
    'admin/models/forms/jlextassociation.xml': ('8c0e37b6b3a653e17b44dba9f9aaa7bbb8303fbddde0a9e9d68be3cbb2908a38', 'f5600528f3b1c4d81391f33ea739ed01577888af394b128c58b5052f985be6b0'),
    'admin/models/forms/jlextfederation.xml': ('1357210183938062466c568223e9137fcee2f6e5bae3b3d121c9872372276165', '55e517cb534b85d4d23cec88784b42583de27b1ebf7f9c73fe80238071193cba'),
    'admin/models/forms/leaguelogohistory.xml': ('f6b884fe58deed53bb97d4f01f6b080e51b3136707deea756601072363bb0ac8', '0fddb11ff594df7e292e0c24fd9feeaa462cbe4719dcd885b4a447b0e669b7cc'),
    'admin/models/forms/playgroundlogohistory.xml': ('23fb11a8a985eb022eea3f118a136d66fa44260d6e27792998a95e07f26bbe97', 'a1877c6ee3c8a619e46339d9c47c85cb065d159bc8992b0ee7daa0d36865d06b'),
    'admin/models/forms/predictiongame.xml': ('23676e67a3c0afb16243c122ce285b32367dafd8c4aadfff4793df54560a8488', '85e546607cf1dadab8fadbf0953a6879d79f18975d8e71616bcd16002450277e'),
    'admin/models/forms/smextxmleditor.xml': ('7125566d0ad49d9bde7c4ce51a1ad05b4d0e2c2d3847c0fc64c470c0b68ab088', '01407afff7cc67ea55e2df386d4439e4087181bdaa1e3227e850a4f09772c56f'),
    'admin/models/forms/smimageimport.xml': ('49c56d9ed043e358e21742e03718af6b6eea3bf83019290a531892aa69661790', '4b90595d41a9e866154c05dfd9bac22e148e4eaa38c1daf8d41112e2ae1d1d3f'),
    'admin/models/forms/smquotetxt.xml': ('67270c717318e8b38595af95777b98aad6bb7699a4765f78fc6a0399eaa5ede7', 'f70e73dcabc4533a6dfe8f290c7fee5eb5f3c3b1fc84b1c795ab11c7e2ccd56b'),
    'admin/models/forms/sportsmanagement.xml': ('bc8ba2122516cf39ceb05d6bdfb7cbed56bdbe72b65f2a5582d05f5f0959372f', '7bf5ee340e075dd010208c3814c73eb758aef56d8f4665d56216e5700111963f'),
    'admin/models/forms/statistic.xml': ('4e206d689b4ead3b58b1c19c2c4563a2db2a5d2b72b848b4a25e537460a91844', '67a4859fe4090233a17e3126994eba6349e2fa0243efd6940eebf1ad9970a899'),
}


def reviewed_remaining_admin_form_revisions(root):
    """Review absent source-retired forms or exact restored old/native pairs."""
    return reviewed_revised_admin_form_pairs(root, SOURCE_RETIRED_REMAINING_ADMIN_FORMS, retired=True)


def reviewed_revised_admin_form_pairs(root, pairs, retired=False):
    reviewed = set()
    for name, hashes in pairs.items():
        relative = PurePosixPath(name)
        old, native = root / relative, root / "admin/forms" / relative.name
        if not native.is_file() or native.is_symlink() or old.is_symlink():
            continue
        try:
            native_xml = ET.parse(native).getroot()
        except ET.ParseError:
            continue
        if native_xml.tag != "form" or any(key in node.attrib for node in native_xml.iter() for key in ("addfieldpath", "addrulepath")):
            continue
        if old.exists():
            if not old.is_file() or tuple(hashlib.sha256(path.read_bytes()).hexdigest() for path in (old, native)) != hashes:
                continue
            try:
                old_xml = ET.parse(old).getroot()
            except ET.ParseError:
                continue
            if old_xml.tag != "form" or not {field.get("name") for field in old_xml.iter("field")} <= {field.get("name") for field in native_xml.iter("field")}:
                continue
        elif not retired:
            continue
        if relative.stem.endswith("logohistory"):
            if not {"picture", "seasons"} <= {field.get("name") for field in native_xml.iter("fieldset")}:
                continue
        reviewed.add(relative)
    return reviewed


# All four final paths passed real reduced Joomla 5/6 installations (52010487778).
# Preserve existing copies on production upgrades.
SOURCE_RETIRED_FINAL_ADMIN_FORMS = {
    'admin/models/forms/clubname.xml': ('38cbfbe592ad97e642e78165e5a3743113070434d8e4e0ef25695b0d3f916c05', '57a621c0410c5b577c8649b5f46c9c28b14006a2e41dc4bafb64dc9b0ea6180a'),
    'admin/models/forms/filter_templates.xml': ('543e48809b10b27e041e51ae89215df77960e2ef0132f08b22b490c5008549e3', 'd33d670fe71bd2583b8a23a7a01d480aa11ec48b4557ca63dcd3f8c8af213c63'),
}
SOURCE_RETIRED_FINAL_FIELD_ALIAS = {
    'admin/models/fields/userlist.php': ('jformfielduserlist', 'Field\\UserlistField', '2187f7d8c08b2869f6993119fd1b00b6a69cf3d3755bd5c26dd233d575b20b78', 'aa366336cd7f62181f308553dafc1c1fe6ab9d0448b9b9a7d003a75315a94363'),
}
SOURCE_RETIRED_FORM_SCRIPT = {
    'admin/models/forms/sportsmanagement.js': ('admin/assets/js/sportsmanagement.js', '86af02c0d06d4a8a463a1879ff67b9ac4c70b27b85373fa442c4ac3eedc46fcb'),
}


def reviewed_final_admin_form_trial(root):
    return reviewed_revised_admin_form_pairs(root, SOURCE_RETIRED_FINAL_ADMIN_FORMS, retired=True)


def reviewed_final_field_alias_trial(root):
    return reviewed_retired_form_aliases(root, SOURCE_RETIRED_FINAL_FIELD_ALIAS)


def reviewed_legacy_form_script_trial(root):
    """Require exact old/new assets and no old runtime path references."""
    reviewed = set()
    pattern = re.compile(r"models[/\\]forms[/\\]sportsmanagement\.js", re.I)
    for folder in ("admin", "site", "modules", "plugins", "plugins_cb"):
        for path in (root / folder).rglob("*"):
            if path.suffix.lower() not in {".php", ".js", ".xml", ".json"} or path.is_symlink() or not path.is_file():
                continue
            if pattern.search(path.read_text(encoding="utf-8", errors="replace")):
                return set()
    for name, (replacement, digest) in SOURCE_RETIRED_FORM_SCRIPT.items():
        old, native = root / name, root / replacement
        if not native.is_file() or native.is_symlink() or old.is_symlink() or hashlib.sha256(native.read_bytes()).hexdigest() != digest:
            continue
        if not old.exists():
            reviewed.add(PurePosixPath(name))
        elif all(path.is_file() and hashlib.sha256(path.read_bytes()).hexdigest() == digest for path in (old, native)):
            reviewed.add(PurePosixPath(name))
    return reviewed


# All five historical paths passed reduced real Joomla 5/6 installations
# (52011901032). Keep installed copies outside automatic upgrade deletion.
SOURCE_RETIRED_LEGACY_RUNTIME = {
    'site/legacy/matchreportplayer.php': '25824016f7399f9ece7b287a4ee002a33c743b5368ab6837e1089cfcfe43cf6b',
    'site/legacy/resultsmatch.php': 'e3438073030577ddb4d373ac884287a11c9ab88114908d1aa6dd6a95ed36964f',
    'site/legacy/resultsround.php': '411e1cb695f19009f5a2d805f97831697620f01632db347bf0f5e2a32a59c18e',
    'site/legacy/rosterplayer.php': '06e1469e24d98511d44e3eae16d7594a4a4c229c310b4211903d4a97433be7cb',
    'admin/models/forms/treeto.js': '299ead296aeeaa3f8cc9775f1bfdf6f53bcc87a5d9b8248845fa63056fbd16f6',
}
UNREFERENCED_LEGACY_RUNTIME_DEPENDENCIES = {
    'site/models/player.php': 'fa93e83951c88f2f016889cbec3cf8fc7e3f9e81daa5173457082125302de48e',
    'site/src/Legacy/LegacySiteModelAliases.php': '8892551a41ed74de2394827d70aef430641c282fef569014f81c82d51846c72e',
    'site/src/Model/PlayerLegacyModel.php': 'ed23df3b0a17def51dc9e84086e6b2bf55c16a4e9fb202fda9b717e532f5de88',
    'site/src/Model/ResultsDataModel.php': 'eabe8b2b1d546ce9534fd138ec506f849f86ccb893b4336651eed74ad31e20df',
    'site/src/Model/ResultsModel.php': '8440001c80903a5cefd91d5c219911d882738185e02cc7d04cf6c20a4fb9e255',
    'site/src/Service/SportsManagementSiteApplicationResolver.php': 'b79693d83ad7a44e0ca6b0f4cea87d08f3c1c0f814709a2eb4e9dd182bfd80a2',
    'admin/forms/treeto.xml': '96faf0ee908813c84171d355a4d771a92a2953e07843df17f21302ae1be3084e',
    'admin/tmpl/treeto/edit.php': '4c61f6ffcbbc1f52264be1145412a9637f074ee1a9e9067dc58432821ea7250d',
    'admin/tmpl/treeto/gennode.php': '360ab8d8df6d56fc4daaafa9916682942ff1fc167851d56962c1f64334961739',
}


def reviewed_unreferenced_legacy_runtime(root):
    """Only omit byte-exact adapters with no direct references or manifest entry."""
    candidates = set()
    for name, digest in SOURCE_RETIRED_LEGACY_RUNTIME.items():
        path = root / name
        if path.is_symlink() or (path.exists() and not (path.is_file() and hashlib.sha256(path.read_bytes()).hexdigest() == digest)):
            return set()
        candidates.add(PurePosixPath(name))
    dependencies = reviewed_retired_helpers(root, UNREFERENCED_LEGACY_RUNTIME_DEPENDENCIES)
    if len(dependencies) != len(UNREFERENCED_LEGACY_RUNTIME_DEPENDENCIES):
        return set()
    manifest = root / "sportsmanagement.xml"
    if not manifest.is_file() or manifest.is_symlink():
        return set()
    try:
        xml = ET.parse(manifest).getroot()
    except ET.ParseError:
        return set()
    for files in xml.findall("files"):
        if files.get("folder") == "site" and any((node.text or "").strip().startswith("legacy") for node in files):
            return set()
    terms = [re.escape(path.name) for path in sorted(candidates)]
    terms += [re.escape("legacy." + path.stem) for path in sorted(candidates) if path.parts[0] == "site"]
    pattern = re.compile("|".join(terms), re.I)
    for folder in ("admin", "site", "modules", "plugins", "plugins_cb"):
        for path in (root / folder).rglob("*"):
            if path.suffix.lower() not in {".php", ".js", ".xml", ".json", ".ini", ".html"} or path.is_symlink() or not path.is_file():
                continue
            if PurePosixPath(path.relative_to(root).as_posix()) in candidates:
                continue
            if pattern.search(path.read_text(encoding="utf-8", errors="replace")):
                return set()
    return candidates



# Two repository-only administrator paths passed the reduced matrix (52016753801).
# Do not schedule old installed copies for production upgrade deletion.
SOURCE_RETIRED_UNINSTALLED_ADMIN_DUPLICATES = {
    'admin/baseball.xml': '950d515cf4875bfe6a167a94b878a53203d908bec645c91d46774155e2de4668',
    'admin/extensions/index.html': '0dfff9dffde60c4be8bd4e92ef423acdcfbcb191cba3b7c3731e7c0f26b2f765',
}
BASEBALL_STRUCTURE = "admin/helpers/sp_structur/baseball.xml"


def reviewed_uninstalled_admin_duplicates(root):
    """Keep the original sports structure and never prune a changed directory."""
    candidates = set()
    for name, digest in SOURCE_RETIRED_UNINSTALLED_ADMIN_DUPLICATES.items():
        path = root / name
        if path.is_symlink() or (path.exists() and not (path.is_file() and hashlib.sha256(path.read_bytes()).hexdigest() == digest)):
            return set()
        candidates.add(PurePosixPath(name))
    native = root / BASEBALL_STRUCTURE
    if not native.is_file() or native.is_symlink() or hashlib.sha256(native.read_bytes()).hexdigest() != SOURCE_RETIRED_UNINSTALLED_ADMIN_DUPLICATES["admin/baseball.xml"]:
        return set()
    directory = root / "admin/extensions"
    if directory.is_symlink() or (directory.exists() and (not directory.is_dir() or {p.name for p in directory.iterdir()} - {"index.html"})):
        return set()
    manifest = root / "sportsmanagement.xml"
    if not manifest.is_file() or manifest.is_symlink():
        return set()
    try:
        admin = ET.parse(manifest).getroot().find("administration/files")
    except ET.ParseError:
        return set()
    if admin is None or admin.get("folder") != "admin":
        return set()
    if any((n.text or "").strip().split("/")[0] in {"baseball.xml", "extensions"} for n in admin):
        return set()
    references = re.compile(r"(?:admin(?:istrator)?[/\\]baseball\.xml|com_sportsmanagement[/\\]baseball\.xml|admin[/\\]extensions[/\\]index\.html)", re.I)
    for folder in ("admin", "site", "modules", "plugins", "plugins_cb"):
        for path in (root / folder).rglob("*"):
            if path.suffix.lower() in {".php", ".js", ".xml", ".json", ".ini", ".html"} and path.is_file() and not path.is_symlink():
                if references.search(path.read_text(encoding="utf-8", errors="replace")):
                    return set()
    return candidates



# Last four field bridges passed all reduced installations (52078096819).
# Native Joomla field prefixes already route
# custom image selectors; keep Joomla's core Color field and both spellings
# of the component's native ImageSelect class intact.
SOURCE_RETIRED_FINAL_FIELD_BRIDGES = {
    'admin/models/fields/title.php': 'ef61c022c04a2485a370ff237ab476a0ef8662df200c7dc192961196e67fd73f',
    'admin/models/fields/color.php': '9348ddda99b524aacfccc3e48df9ef6e3210c4f5f69f466de093ae54a6a3491a',
    'admin/models/fields/imageselect.php': 'b29c9c9860e186400abb04bb38bcc5a942139edf6c5a819964dde4ede0a77341',
    'admin/elements/imageselect.php': 'c9090b42bcc62ade6c45cd9a3f98203aeb201f4b6f7ea9dff342ba1df18e77ae',
}
FINAL_FIELD_BRIDGE_DEPENDENCIES = {
    'admin/src/Field/TitleField.php': 'e45460496f66b4465d5f7b343deea185ddfe1984382b758fb9b7ba6f0ec14578',
    'admin/src/Field/ColorField.php': 'e6ba39df376995a993b6627a57fc21869d1fec35281d533838b182c3d61da9dc',
    'admin/src/Field/ImageSelectField.php': 'be9473c2f5302f3157840493c84d1f7f8019da049956865f1f7028b855db1ddc',
    'admin/src/Field/ImageselectField.php': '3088088f5da3bd0bf7d1e9ab5cf2c1469f2eeb0df5b8cae84bb3a7d4602f2326',
    'admin/src/Legacy/LegacyFormAliases.php': 'fe261610f0d53079db2fa05a0ab74952db71bb7f39fc222cc5a72c0c3cb78416',
    'site/src/Helper/ImageSelectHelper.php': 'f2305d6aa66ed8ecae6c4e67897c9b07923ea48f545b5e852b7dec1c92ae71aa',
}
FINAL_FIELD_PREFIX = r"Diddipoeler\Component\SportsManagement\Administrator\Field"


def reviewed_retired_final_field_bridges(root):
    """Omit only known bridges with native targets and no old field consumers."""
    candidates = set()
    for name, digest in SOURCE_RETIRED_FINAL_FIELD_BRIDGES.items():
        path = root / name
        if path.is_symlink() or (path.exists() and not (path.is_file() and hashlib.sha256(path.read_bytes()).hexdigest() == digest)):
            return set()
        candidates.add(PurePosixPath(name))
    if len(reviewed_retired_helpers(root, FINAL_FIELD_BRIDGE_DEPENDENCIES)) != len(FINAL_FIELD_BRIDGE_DEPENDENCIES):
        return set()
    reference = re.compile(r"(?:\bJFormField(?:Title|Color|ImageSelect)\b|(?:models[/\\]fields|elements)[/\\](?:title|color|imageselect)\.php)", re.I)
    custom_type = re.compile(r"type\s*=\s*['\"](?:title|imageselect)['\"]", re.I)
    for folder in ("admin", "site", "modules", "plugins", "plugins_cb"):
        for path in (root / folder).rglob("*"):
            if path.suffix.lower() not in {".php", ".xml", ".js", ".json", ".ini", ".html"} or path.is_symlink() or not path.is_file():
                continue
            if PurePosixPath(path.relative_to(root).as_posix()) in candidates:
                continue
            content = path.read_text(encoding="utf-8", errors="replace")
            if reference.search(content):
                return set()
            if path.suffix.lower() == ".xml" and custom_type.search(content):
                try:
                    xml = ET.fromstring(content)
                except ET.ParseError:
                    return set()
                # All custom occurrences must have a native prefix; core
                # color fields can continue using Joomla's own class.
                if any(node.get("type", "").lower() in {"title", "imageselect"} for node in xml.iter("field")):
                    if xml.get("addfieldprefix") != FINAL_FIELD_PREFIX or any("addfieldpath" in node.attrib for node in xml.iter()):
                        return set()
    return candidates



# The last standalone editor models and match/project controllers passed
# all four reduced Joomla installations (52079147171). Retain native aliases.
SOURCE_RETIRED_SPECIAL_MVC_BRIDGES = {
    'site/models/editclub.php': '0a628f5efb86b1bf3e92a45bd38db83bd39565f767befbf7bb54421d0f8e1f61',
    'site/models/editperson.php': '439f58875f4e38cb2f6729bc2548451357c4880437f7d99d770d4ff0b11a5e40',
    'site/models/editprojectteam.php': '44ecfcad88146bc4de151b580c85a65c5201f79686b5b4ca2e7102331b328cc5',
    'site/models/editteam.php': 'e5ccb915be001bfd28740d0f1f791c2c7a1234d3ae6b26d0bcd8ee5ca7692df8',
    'site/models/imagehandler.php': '8dce648d2309f2274d2583d81d377a9e2f1042b66f79eb5d3ebfe931dcd0793b',
    'admin/controllers/match.php': '14cb28a7c2ed3a25e3b8f394889e4cfb50a18b40b3efbb50924d11b9b7ff9e93',
    'admin/controllers/matches.php': '5cb1a05f407cdbd63db947434519e29685b85d3ac6b5619d8d36ad91e5d0877f',
    'admin/controllers/project.php': 'e01c97759797ee6276215efa392b0f4f7fff81454ed1f8cbbb321dcb976aeb35',
    'admin/controllers/projects.php': 'b19a3344e8204d869444a9f3d6dd0f10bda1f80b3743e0b3837cb75f5d91a7c8',
}
SPECIAL_MVC_NATIVE_TARGETS = {
    'site/models/editclub.php': 'site/src/Model/EditclubModel.php',
    'site/models/editperson.php': 'site/src/Model/EditpersonModel.php',
    'site/models/editprojectteam.php': 'site/src/Model/EditprojectteamModel.php',
    'site/models/editteam.php': 'site/src/Model/EditteamModel.php',
    'site/models/imagehandler.php': 'site/src/Model/ImagehandlerModel.php',
    'admin/controllers/match.php': 'admin/src/Controller/MatchController.php',
    'admin/controllers/matches.php': 'admin/src/Controller/MatchesController.php',
    'admin/controllers/project.php': 'admin/src/Controller/ProjectController.php',
    'admin/controllers/projects.php': 'admin/src/Controller/ProjectsController.php',
}
SPECIAL_MVC_BRIDGE_DEPENDENCIES = {
    'site/src/Legacy/LegacySiteModelAliases.php': '8892551a41ed74de2394827d70aef430641c282fef569014f81c82d51846c72e',
    'admin/src/Legacy/LegacyAdministratorMvcAliases.php': 'b2d1593d03c02b5417b917803227324add3707a8f80e9a9b3afe01024f2ca24c',
    'site/src/Model/EditclubModel.php': '8b2b62afbcc2aeb108d7af235272c38b5a0e793a857f22a2456003ccaad1c776',
    'site/src/Model/EditpersonModel.php': 'b5091ef601eec9c5fbe55b3f0ecf6b966fd7c66f113b6f6e9eb2c2a356bb14eb',
    'site/src/Model/EditprojectteamModel.php': '8ac9c36aa832f223f1d99f349f0e301b971942408d7269545120b2075d6c3823',
    'site/src/Model/EditteamModel.php': 'e680187782317071de17e18a1cd877f97b8d3914a39c323947755ad5cdda1abb',
    'site/src/Model/ImagehandlerModel.php': '53205052e589fcadfaf261f8c0545c3c3c0e3c72c0946b763550d5389dd9c300',
    'admin/src/Controller/MatchController.php': '404223af693ffa9ee09224a3a8d416a2f920b4e3e43304b86b449fb6f32480ca',
    'admin/src/Controller/MatchesController.php': '8987bf12c6978f84b3ba515b64918ba496b0e62a426c5add682398fd94c851c3',
    'admin/src/Controller/ProjectController.php': '8f00b4b284f81892d898558bcbdc8561e8b2c9ce80db28fa60544f4bb4b82ee4',
    'admin/src/Controller/ProjectsController.php': 'cdd31da53cde0f2de2a93454116d9564588d93a6cf4b7e590caac888b421c4cc',
    'admin/src/Controller/SportsManagementFormController.php': '56e667147b2d1b2edde857c160fd384fea34d53a8e5707360917879be52aef64',
    'admin/src/Controller/SportsManagementAdminController.php': '161f275359a9dd9ef9ac55e07ca8303a8cdc10c57789b29707765a3d8922f5cb',
    'site/src/Service/SportsManagementSiteApplicationResolver.php': 'b79693d83ad7a44e0ca6b0f4cea87d08f3c1c0f814709a2eb4e9dd182bfd80a2',
    'admin/src/Helper/SportsManagementDatabaseResolver.php': 'eb2095db64ce1ce5bcd407b3307e822664b70ad7b6533b64a0cfb8ed5e82631b',
    'admin/src/Table/SportsManagementTable.php': 'aea52843ab141c9f8331f8275bbcd19320665cc93f3eeb371c19b1baf3d1430f',
    'admin/src/Table/ClubTable.php': 'c1e9e00db4b56a4e94f04ccad3c9bd314f9d218f24a1f0703c1bb5355d74a172',
    'admin/src/Table/PersonTable.php': '447ac76509207d91364152708c7847f44071c7160e35fb3995e838f5a8f73161',
    'admin/src/Table/ProjectteamTable.php': 'b0c9461d45e0e8b372a3120e7ce08bedc1486fdad61d96dedd0b600260848e15',
    'admin/src/Table/TeamTable.php': '34125ab59ba721f75cb92c5c4db90c69b835e1f930626faaf25c8391b08abef5',
    'admin/services/provider.php': '11f0bab0bcd88e52dfa54196e1c324898366a1bfdc4e3278b1f13b019292ffe3',
}
    

def reviewed_retired_special_mvc_bridges(root):
    """Recognise reviewed source retirements, without deleting customized files."""
    candidates = set()
    for name, digest in SOURCE_RETIRED_SPECIAL_MVC_BRIDGES.items():
        path = root / name
        if path.is_symlink() or (path.exists() and not (path.is_file() and hashlib.sha256(path.read_bytes()).hexdigest() == digest)):
            return set()
        candidates.add(PurePosixPath(name))
    if len(reviewed_retired_helpers(root, SPECIAL_MVC_BRIDGE_DEPENDENCIES)) != len(SPECIAL_MVC_BRIDGE_DEPENDENCIES):
        return set()
    # Do not omit a file directly required by a first-party consumer. Native
    # class aliases are separate from physical path compatibility.
    terms = [re.escape(p.parts[1]) + r"[/\\]" + re.escape(p.name)
             for p in candidates]
    terms += [re.escape(p.parts[1] + "." + p.stem) + r"\b" for p in candidates]
    pattern = re.compile("|".join(terms), re.I)
    for folder in ("admin", "site", "modules", "plugins", "plugins_cb"):
        for path in (root / folder).rglob("*"):
            if path.suffix.lower() not in {".php", ".xml", ".js", ".json", ".ini", ".html"} or path.is_symlink() or not path.is_file():
                continue
            if PurePosixPath(path.relative_to(root).as_posix()) in candidates:
                continue
            if pattern.search(path.read_text(encoding="utf-8", errors="replace")):
                return set()
    return candidates



# Three specialised site adapters passed all four reduced installations
# (52079853724) with a native alias or explicit import
# route. In particular pagination is not an MVC model; keep its historical
# namespaced alias distinct from the ordinary global model alias registry.
SOURCE_RETIRED_SITE_SPECIAL_RUNTIME = {
    'site/models/results.php': '6a81ee71384dc29ebfa3b174db586e2302a431651095d74652f045ac358703fb',
    'site/models/prediction.php': '99e009acaece44df5687cc34d0cec2675d35e11953c6cd2dd584cb7b2d83b0b2',
    'site/models/pagination.php': '331fb495c6f16043d44c1e980eff00fb74bd43c39436aaba9b4dcd9fdc478fb6',
}
SITE_SPECIAL_RUNTIME_DEPENDENCIES = {
    'site/src/Legacy/LegacySiteModelAliases.php': '8892551a41ed74de2394827d70aef430641c282fef569014f81c82d51846c72e',
    'site/src/Legacy/LegacyBootstrap.php': '272a5189827f70d59112ebac4ea1ec09cbe0626ad513270612b71e77d56c7eb7',
    'site/src/Model/ResultsModel.php': '8440001c80903a5cefd91d5c219911d882738185e02cc7d04cf6c20a4fb9e255',
    'site/src/Model/PredictionModel.php': '3b9316877132d2f0eea4da933846957d7deac6a438188ec0f3067395784019d1',
    'site/src/Pagination/JSMSportsmanagementPagination.php': 'e5f8a2172ed8492be88752e0a20706148efc91b02514cda8a8b6c502c451e528',
    'site/src/Model/ResultsDataModel.php': 'eabe8b2b1d546ce9534fd138ec506f849f86ccb893b4336651eed74ad31e20df',
    'site/src/Model/ResultsAccessModel.php': '35db080d43b23a25476a0c060a7a799c28dd5e625dd2953abcc251f61a9306b2',
    'site/src/Model/ResultsEditModel.php': 'a251c8f7b8912eec7506a4afed0121d96689e7618d5a184e107b6719e4d234de',
    'site/src/Model/SportsManagementModel.php': '4c0248a0222b1a4e7a47d74cb81fe0e8ec5ce989c6fe5c1a6fb75dd38f2f2a25',
    'site/src/Model/SportsManagementProjectModel.php': 'c6c479a2fb44dac630b12776d8535a75a6a480917f5c243e728a1e9af293b741',
    'site/src/Model/SportsManagementListModel.php': 'a863ddf85ca52bd1c6619b5f766901d867eb1e8b81100fbc736819331c456c14',
    'site/src/Service/SportsManagementSiteApplicationResolver.php': 'b79693d83ad7a44e0ca6b0f4cea87d08f3c1c0f814709a2eb4e9dd182bfd80a2',
    'site/src/Service/SportsManagementDatabaseResolver.php': 'e07e60fd3f6fbeaff97bd34d26da61d2a255c739e0f8b0b3f1d2355cb57355c8',
    'site/src/Service/SiteModelFactory.php': '2b830448a4ab816e755147a345b46d8995901d629239cbfdb27b720da051c81f',
}
SITE_SPECIAL_RUNTIME_TARGETS = {
    'site/models/results.php': 'site/src/Model/ResultsModel.php',
    'site/models/prediction.php': 'site/src/Model/PredictionModel.php',
    'site/models/pagination.php': 'site/src/Pagination/JSMSportsmanagementPagination.php',
}


def reviewed_retired_site_special_runtime(root):
    """Keep the former paths if custom copies or physical consumers exist."""
    candidates = set()
    for name, digest in SOURCE_RETIRED_SITE_SPECIAL_RUNTIME.items():
        path = root / name
        if path.is_symlink() or (path.exists() and not (path.is_file() and hashlib.sha256(path.read_bytes()).hexdigest() == digest)):
            return set()
        candidates.add(PurePosixPath(name))
    if len(reviewed_retired_helpers(root, SITE_SPECIAL_RUNTIME_DEPENDENCIES)) != len(SITE_SPECIAL_RUNTIME_DEPENDENCIES):
        return set()
    physical = re.compile(r"models[/\\](?:results|prediction|pagination)\.php", re.I)
    dotted = re.compile(r"models\.(?:results|prediction|pagination)\b", re.I)
    for folder in ("admin", "site", "modules", "plugins", "plugins_cb"):
        for path in (root / folder).rglob("*"):
            if path.suffix.lower() not in {".php", ".xml", ".js", ".json", ".ini", ".html"} or path.is_symlink() or not path.is_file():
                continue
            relative = PurePosixPath(path.relative_to(root).as_posix())
            if relative in candidates:
                continue
            text = path.read_text(encoding="utf-8", errors="replace")
            if physical.search(text):
                return set()
            if dotted.search(text) and str(relative) != "site/src/Legacy/LegacyBootstrap.php":
                return set()
    return candidates



# The native module dispatchers no longer refer to these historical helper
# implementations. Trial all 23 together, with the exact native providers,
# manifests, dispatcher classes and helper targets preserved.
# All twenty-three helpers completed the Joomla 5/6 reduced matrix (52080631897).
SOURCE_RETIRED_MODULE_HELPERS = {
    'modules/mod_sportsmanagement_new_project/src/Helper/NewProjectCompatibilityHelper.php': '87dedc5829b3275237a492eb0806a14bf7c04d6cd2d24c611381ae5482c7178f',
    'modules/mod_sportsmanagement_teamstatistics_counter/src/Helper/TeamStatisticsCounterCompatibilityHelper.php': 'fb5828922c5572b1571216577479d1e69a7e9c1fce04ca90c6cc8c43ec8d59d1',
    'modules/mod_sportsmanagement_trainingsdata/src/Helper/TrainingsDataCompatibilityHelper.php': '9ebd618cc5f9cbfd591fba2d039a6d9c0653a3433abeb9e3e660a864cf0900c2',
    'modules/mod_sportsmanagement_uefawertung/src/Helper/UefaWertungCompatibilityHelper.php': '2281ad1a67dd7d3734ea44a7395ea043a22fc55d8b11ca134907d2d7a35e6537',
    'modules/mod_sportsmanagement_clubicons/src/Helper/ClubiconsCompatibilityHelper.php': 'f18097255d1b2b95e51c689b8e2115689812e8f82cee0dcfb351e54393591976',
    'modules/mod_sportsmanagement_count_rekord/src/Helper/CountRekordCompatibilityHelper.php': 'ee40ace4b171b8f73bb2b6fcfbe758549c7ec1ceaf0c1064bd1e747320f58b98',
    'modules/mod_sportsmanagement_gcalendar/src/Helper/GcalendarCompatibilityHelper.php': 'ed23316e08b1d9f79463448e5ee61e03b6f184eff0a921fff2ece1c610680b84',
    'modules/mod_sportsmanagement_playground_ticker/src/Helper/PlaygroundTickerCompatibilityHelper.php': 'b5c0800bd23c1f40fa224f5ed8686a3eb5e376aef3e1cc55f624a08b3e25b14c',
    'modules/mod_sportsmanagement_projectmap/src/Helper/ProjectMapCompatibilityHelper.php': 'ed2f48e6e1a0ec6a1c2329c72cbaaf15ffdfef3f6ac28cedba1cc50b32160c9f',
    'modules/mod_sportsmanagement_playgroundplan/src/Helper/PlaygroundPlanCompatibilityHelper.php': 'b02cf6b2c6a66cefd8562c8fb87d2c94d4ffb54b6fbd0d1516fcaf8afdac3fb2',
    'modules/mod_sportsmanagement_randomplayer/src/Helper/RandomPlayerCompatibilityHelper.php': '23267b3b14a71f77daab836a2388363e97ca88752775555104bcee32753e2468',
    'modules/mod_sportsmanagement_rquotes/src/Helper/RquotesCompatibilityHelper.php': '09b68cb67a23169da9ce47f017418fdde8d8da89057662d36d0513dddc1cec8b',
    'modules/mod_sportsmanagement_teamplayers/src/Helper/TeamPlayersCompatibilityHelper.php': '51c91ed1171d1f27e0abe7c3a615a32c7a0ce4ae8f36263c340f96b5dfb5794d',
    'modules/mod_sportsmanagement_teamstats_ranking/src/Helper/TeamStatsRankingCompatibilityHelper.php': '7038e98f09e2eb158487384fd08ab918c224d691ec69bc1c91739c5d5b831963',
    'modules/mod_sportsmanagement_club_birthday/src/Helper/ClubBirthdayCompatibilityHelper.php': '510f4aca5176df39e62293df8c48e3be5de3ffa887185e88e0cbef6a65110b21',
    'modules/mod_sportsmanagement_eventsranking/src/Helper/EventsRankingCompatibilityHelper.php': '95d947477d1903d37af0e58a53862c2a4556174f5e10f751bc0a79aeac61f9c4',
    'modules/mod_sportsmanagement_firstleagueoverview/src/Helper/FirstLeagueOverviewCompatibilityHelper.php': 'b9d14ba819f9d6d8c352c22fc971208ccf5304bd9f591d376e559a953a1a1b6d',
    'modules/mod_sportsmanagement_act_season/src/Helper/ActSeasonCompatibilityHelper.php': '73ccbbdb24c20510da1060c1c1b40d5e0dc8d174cda158846cda05b3894f2ebe',
    'modules/mod_sportsmanagement_birthday/src/Helper/BirthdayCompatibilityHelper.php': '57366ca42835d4634ff3e2e95a1e56b8f0f8b930e56d9b47e3f901c868b818b8',
    'modules/mod_sportsmanagement_birthday/src/Helper/BirthdayDataCompatibilityHelper.php': '64f5e09dc091507e8f93272b9ae7b3ee6167a1783b741715c11457c088ae27f9',
    'modules/mod_sportsmanagement_sports_type_statistics/src/Helper/SportsTypeStatisticsCompatibilityHelper.php': '0169a0d36e68bc600bc3d96522bc8593417e004365c100e91b0b2ff8f73f5fa0',
    'modules/mod_sportsmanagement_google_calendar/src/Helper/GoogleCalendarCompatibilityHelper.php': 'a331dd25d9dd18d7079ff13b6145ff20c44655567d169dd7b4fa5f6479f03f25',
    'modules/mod_sportsmanagement_ranking/src/Helper/RankingCompatibilityHelper.php': '224d0d0735afd517c883dec163fd1d97a4bf4bfc7e2f712f22fac341d29d7815',
}
UNUSED_MODULE_HELPER_TRIAL = {
}
NATIVE_MODULE_HELPER_TARGETS = {
    'mod_sportsmanagement_act_season': 'ActSeasonHelper',
    'mod_sportsmanagement_birthday': 'BirthdayHelper',
    'mod_sportsmanagement_club_birthday': 'ClubBirthdayHelper',
    'mod_sportsmanagement_clubicons': 'ClubiconsHelper',
    'mod_sportsmanagement_count_rekord': 'CountRekordHelper',
    'mod_sportsmanagement_eventsranking': 'EventsRankingHelper',
    'mod_sportsmanagement_firstleagueoverview': 'FirstLeagueOverviewHelper',
    'mod_sportsmanagement_gcalendar': 'GcalendarHelper',
    'mod_sportsmanagement_google_calendar': 'GoogleCalendarHelper',
    'mod_sportsmanagement_new_project': 'NewProjectHelper',
    'mod_sportsmanagement_playground_ticker': 'PlaygroundTickerHelper',
    'mod_sportsmanagement_playgroundplan': 'PlaygroundPlanHelper',
    'mod_sportsmanagement_projectmap': 'ProjectMapHelper',
    'mod_sportsmanagement_randomplayer': 'RandomPlayerHelper',
    'mod_sportsmanagement_ranking': 'RankingHelper',
    'mod_sportsmanagement_rquotes': 'RquotesHelper',
    'mod_sportsmanagement_sports_type_statistics': 'SportsTypeStatisticsHelper',
    'mod_sportsmanagement_teamplayers': 'TeamPlayersHelper',
    'mod_sportsmanagement_teamstatistics_counter': 'TeamStatisticsCounterHelper',
    'mod_sportsmanagement_teamstats_ranking': 'TeamStatsRankingHelper',
    'mod_sportsmanagement_trainingsdata': 'TrainingsDataHelper',
    'mod_sportsmanagement_uefawertung': 'UefaWertungHelper',
}
UNUSED_MODULE_HELPER_DEPENDENCIES = {
    'modules/mod_sportsmanagement_act_season/mod_sportsmanagement_act_season.xml': '2913d6a474c0c2714dd6a0b9dd5b336dd84feebfa406b71a0d6338d2483aac95',
    'modules/mod_sportsmanagement_act_season/services/provider.php': 'dd3c338b6dbe11c8fff26e0218593d8ff70781a1171360dd8346317fc99ad49e',
    'modules/mod_sportsmanagement_act_season/src/Dispatcher/Dispatcher.php': 'b46306509e7685ea9aab39d3dfe154b50926a9272223de6bae1f3c4989400a97',
    'modules/mod_sportsmanagement_act_season/src/Helper/ActSeasonHelper.php': '63a28fc14e720bc6be3815cbe9e87fce68eaa50324221e43f4d44bffabb826bf',
    'modules/mod_sportsmanagement_birthday/mod_sportsmanagement_birthday.xml': '7169b1a5abe9090848da9d06c18c158bd2dd13a4a13254502be56b50a5d48f61',
    'modules/mod_sportsmanagement_birthday/services/provider.php': 'ef298be78c1db585b2cbf8991ef516b6e28366ef6cadf4656ffa87012b94e3c0',
    'modules/mod_sportsmanagement_birthday/src/Dispatcher/Dispatcher.php': 'bf33c51b1ddb4d6b7bb57a250810fbf774dc8c3c153aab86646d31519b13d302',
    'modules/mod_sportsmanagement_birthday/src/Helper/BirthdayHelper.php': '5cfce606445419e331e900907e8ade6250e30dbdddb6e60a69aa4a63a1362c77',
    'modules/mod_sportsmanagement_club_birthday/mod_sportsmanagement_club_birthday.xml': '25a24d2b2dfda590471bf57244e338502b3a09c92ed3ec8efe2f94f7b01d8754',
    'modules/mod_sportsmanagement_club_birthday/services/provider.php': '60e2d1c8d0c32cf0873bb90fb576f4e2ab2f4c30dae01e0a16d896808039ae17',
    'modules/mod_sportsmanagement_club_birthday/src/Dispatcher/Dispatcher.php': 'ca22afc4ecf026097c2f29b103ae3fd38bd98a4ef5963384e86a83c0b9d55be7',
    'modules/mod_sportsmanagement_club_birthday/src/Helper/ClubBirthdayHelper.php': '8de2726014b2712fcaad539046114da4c0a96950d678ff09deaf2115888788a5',
    'modules/mod_sportsmanagement_clubicons/mod_sportsmanagement_clubicons.xml': '19767a424ae5cbf2b7d0a13c933c959a8bec7b8181b388aeb1ccebd42bed2788',
    'modules/mod_sportsmanagement_clubicons/services/provider.php': '875489c35def248e638008034220a7acb4f63aace7075cbfed8af2e3eac490f5',
    'modules/mod_sportsmanagement_clubicons/src/Dispatcher/Dispatcher.php': '1225c318ea3f85bef3c4bdfc1a0784a2bb8d88c85d6c9417f41de83be834226d',
    'modules/mod_sportsmanagement_clubicons/src/Helper/ClubiconsHelper.php': '8d78d824d88c9b84ec76ed96f57363d76082f66f13ff5ae83ea9700a719be2bc',
    'modules/mod_sportsmanagement_count_rekord/mod_sportsmanagement_count_rekord.xml': '85d8f4ec2cfc7956e467675226c7f25bce8dc131ddc5ba78eaafe1b0cd3156da',
    'modules/mod_sportsmanagement_count_rekord/services/provider.php': '936b62719f431aacc8b2f72a6a933be3d3c60226afc4766fa51dc5cd69cc3801',
    'modules/mod_sportsmanagement_count_rekord/src/Dispatcher/Dispatcher.php': '30ef1448275c1f34ff49adde9dde7a08399860b43c6dabde74258b726ec4adf6',
    'modules/mod_sportsmanagement_count_rekord/src/Helper/CountRekordHelper.php': '9557a196e80014862c576888385d83949ef50811a1079a995251fb8085676586',
    'modules/mod_sportsmanagement_eventsranking/mod_sportsmanagement_eventsranking.xml': '380d6454c33ce0ed78aed698136cddc237a25f4de2640136077da38cb5665f26',
    'modules/mod_sportsmanagement_eventsranking/services/provider.php': '97fde3dee583ce859b3e9f19e83fdb3bafc03f468f40a8a04fb41d65b10275c9',
    'modules/mod_sportsmanagement_eventsranking/src/Dispatcher/Dispatcher.php': '013864ad1f9cba0248ceafc6396c130d13a68dd8397e106b097dcb826e1a2a83',
    'modules/mod_sportsmanagement_eventsranking/src/Helper/EventsRankingHelper.php': '050279a2054bdaa737f06af66f989d96c8bf7df9e43aa4c355d4e32c102a8108',
    'modules/mod_sportsmanagement_firstleagueoverview/mod_sportsmanagement_firstleagueoverview.xml': 'bf38442b2644acf44429df25f4a7fefef884d975a0763f45c4009c82b3a6d2eb',
    'modules/mod_sportsmanagement_firstleagueoverview/services/provider.php': 'a1905104f77d6357473c4010662719eaf7c366f4b5aa883df9afd6abe38423c9',
    'modules/mod_sportsmanagement_firstleagueoverview/src/Dispatcher/Dispatcher.php': '9b805de53e17dbc5571586edcdfaa476a1103d9f1e29fb2a82cb3e729b7d8abb',
    'modules/mod_sportsmanagement_firstleagueoverview/src/Helper/FirstLeagueOverviewHelper.php': '91bbd2504f606c97c3e875249d80bcb8e75b02dfe7db50be603263c6c1616f64',
    'modules/mod_sportsmanagement_gcalendar/mod_sportsmanagement_gcalendar.xml': '4d25b662ac078edf1d6413e9e9297107906af13a766dc6c1f4c1d8cd7b6afbcc',
    'modules/mod_sportsmanagement_gcalendar/services/provider.php': '28bff98110281751a02432846bd485acd8678819ad0deba14157ff9f97f80c36',
    'modules/mod_sportsmanagement_gcalendar/src/Dispatcher/Dispatcher.php': 'b955e7c5f2d548dd9d63a837fdb2cfcacf5109de97ba29aa36cd24cf8ff38d12',
    'modules/mod_sportsmanagement_gcalendar/src/Helper/GcalendarHelper.php': '3fecb0b6c8c03b758bae1d54c3a7830d87935be9e7b1ebd8e35da648e62567ff',
    'modules/mod_sportsmanagement_google_calendar/mod_sportsmanagement_google_calendar.xml': 'f771002b1c6a44ea54a1748f76f766e589770b84f367d50056b950b7b4bee110',
    'modules/mod_sportsmanagement_google_calendar/services/provider.php': '8772e4ff8cc50b54dff782dba5e172f5dd04ac0398577a9b0910cc177092d26c',
    'modules/mod_sportsmanagement_google_calendar/src/Dispatcher/Dispatcher.php': 'c2eeb841bc8b9d099df3a5b1817dfac2ef4e4a405f50a70c4af3924be95ae488',
    'modules/mod_sportsmanagement_google_calendar/src/Helper/GoogleCalendarHelper.php': '240b3465a20afb790132f245cc5ec509058a2fb9fc026d8296303bf794a5c5b8',
    'modules/mod_sportsmanagement_new_project/mod_sportsmanagement_new_project.xml': 'f33881b4c9e40fe2f921a4e1b00ff3c40b444cfe97bec2c4cb0b39f373a71d1f',
    'modules/mod_sportsmanagement_new_project/services/provider.php': '0181d5ae07405288efc198e817a187b2ac224f8b24bef30f120a04858e584d31',
    'modules/mod_sportsmanagement_new_project/src/Dispatcher/Dispatcher.php': '92498473b840126780164beed9d4fa4212b5bcd274169c3a48d717ed9b631b40',
    'modules/mod_sportsmanagement_new_project/src/Helper/NewProjectHelper.php': 'a2c3ab404003f72a4b9f4d18e3256735cc9946a4f3dd248447c48bb1d8c8e1ab',
    'modules/mod_sportsmanagement_playground_ticker/mod_sportsmanagement_playground_ticker.xml': '7206a9992290c98e77fef9f2fce0acf21e171f8776e6edb303c43d28d6ba5cf0',
    'modules/mod_sportsmanagement_playground_ticker/services/provider.php': 'd608101d43e65d7be8a042be111acb924b79e463a077bb79b42cf22b7931017a',
    'modules/mod_sportsmanagement_playground_ticker/src/Dispatcher/Dispatcher.php': '5118e421e7e539f122471349c1a368543bbf9530e4745962f6acd9e51c0f9de0',
    'modules/mod_sportsmanagement_playground_ticker/src/Helper/PlaygroundTickerHelper.php': '0e49c4b8d410f86de3d55cf2887545fb629a2007c1738e8516d46264cc8c596b',
    'modules/mod_sportsmanagement_playgroundplan/mod_sportsmanagement_playgroundplan.xml': 'cfccf8e4cca20aab9bd1f9e6806b086a9ff3c8cce4e3333b580c3ff990080e4b',
    'modules/mod_sportsmanagement_playgroundplan/services/provider.php': '105705a25b5742874f427d55771e9b2b5657cca12ed5d95b04abcde8acad028a',
    'modules/mod_sportsmanagement_playgroundplan/src/Dispatcher/Dispatcher.php': '3481bf7a3d103d47c3276923dbb426f0e4c867bcc63869fa0b47ccd33e57126e',
    'modules/mod_sportsmanagement_playgroundplan/src/Helper/PlaygroundPlanHelper.php': 'ecdba418c9b1f862bad0504b34857fcbcdcfad94838fed190713f3094f98ef00',
    'modules/mod_sportsmanagement_projectmap/mod_sportsmanagement_projectmap.xml': 'a22257a38de8478813e84711b859b208e6f9dd09c9e94f0d5dec31d714ca13cf',
    'modules/mod_sportsmanagement_projectmap/services/provider.php': '4f75235f054eb9ca9355718d5e9310f627e0f0fb82e6f4833e87088eded6c0f0',
    'modules/mod_sportsmanagement_projectmap/src/Dispatcher/Dispatcher.php': '824fa2f5e2ddbb77e6b733f3db0311bc0c6d0dff4e0af6f464dba74f97513a78',
    'modules/mod_sportsmanagement_projectmap/src/Helper/ProjectMapHelper.php': '89dd8b34a74bcc41ea01a879e907726c72c0f71f08e7a9cd62f70849354b863d',
    'modules/mod_sportsmanagement_randomplayer/mod_sportsmanagement_randomplayer.xml': 'a559b35c20e3757ee05ad91d7442667cc08a36d65844c599ffc6212cbe3a6446',
    'modules/mod_sportsmanagement_randomplayer/services/provider.php': '59bc8d698eaa691349ce3872b083a48c59ff5dd4463de2fd36caacefdaac2c48',
    'modules/mod_sportsmanagement_randomplayer/src/Dispatcher/Dispatcher.php': '407557d99ee691381f0d5a700ba80a68ebba2815b775d2aa2fb9e87425303efe',
    'modules/mod_sportsmanagement_randomplayer/src/Helper/RandomPlayerHelper.php': 'd0f15f663be9dac540cbab62f707fd397cd94b78c5f99bec4eacf047032b080d',
    'modules/mod_sportsmanagement_ranking/mod_sportsmanagement_ranking.xml': '2dd197e5928b4b159eed8bd5a1a0755bee11c1ac72a5ad504cc2ff0f46c33b36',
    'modules/mod_sportsmanagement_ranking/services/provider.php': '1f283a77f1d06fdfe2628541fc7e4f953d537b9df00828ac5e1adb837ba54129',
    'modules/mod_sportsmanagement_ranking/src/Dispatcher/Dispatcher.php': '62308854b2ec13bd9131d926a21a06e70d1b3877036fbd699ebdb1ce784c6dde',
    'modules/mod_sportsmanagement_ranking/src/Helper/RankingHelper.php': '69faf8c5b96f60db45516bbad475d906d1da9ad4134f802732796e72502dc6d8',
    'modules/mod_sportsmanagement_rquotes/mod_sportsmanagement_rquotes.xml': '08347f18f9c7c2f08896f963a9ac957c99bf035bb763933d62dce8eaf978eb01',
    'modules/mod_sportsmanagement_rquotes/services/provider.php': '66cedb982485a19c538ecf1f9954dd1a174269273e58de868a8f6cdc80765659',
    'modules/mod_sportsmanagement_rquotes/src/Dispatcher/Dispatcher.php': '2438c94a4724b2a56dbe42b7e39d6f2309538a14e6aebd9772baadee115d4fb7',
    'modules/mod_sportsmanagement_rquotes/src/Helper/RquotesHelper.php': '4a4e772f19c8b1c6c9ea70c133e05f1186820a936b5b1aea8d97877c1ffb3c3d',
    'modules/mod_sportsmanagement_sports_type_statistics/mod_sportsmanagement_sports_type_statistics.xml': '8f717622c2b2a0ab3f31effa86d1d68cdce25335e2d7bef1c3c61352ce91bf57',
    'modules/mod_sportsmanagement_sports_type_statistics/services/provider.php': 'c46d6c7bbe90aa8227edb184845541c861034504cf713b3b6d5ede514af7da45',
    'modules/mod_sportsmanagement_sports_type_statistics/src/Dispatcher/Dispatcher.php': '42718b9d99dab83db565c590104b35498dfd63ef39a7ad6c87308d960ae5b841',
    'modules/mod_sportsmanagement_sports_type_statistics/src/Helper/SportsTypeStatisticsHelper.php': 'd333e8b287263f463de102dd0d0bce2b72c911440087d83c6231c802a6c5ac79',
    'modules/mod_sportsmanagement_teamplayers/mod_sportsmanagement_teamplayers.xml': '21a8e1f814fd9c8d66d6554dc93c7c9ca874fd5eb4b333e329f282eb0517f7dd',
    'modules/mod_sportsmanagement_teamplayers/services/provider.php': 'cd6336ae79e03cb992ce8f1ddc81792942b5bd0dceb1b51ac2d8b1b4b8bfae19',
    'modules/mod_sportsmanagement_teamplayers/src/Dispatcher/Dispatcher.php': '4b18aaad87eed3ce5b1468a1acc75df9c2015530b80d2a6b601a256b3ae917ce',
    'modules/mod_sportsmanagement_teamplayers/src/Helper/TeamPlayersHelper.php': '7e056e43b4dfac31334fe1ddc17075cad05b9eb74bb8eb01ff0281b04775b2dc',
    'modules/mod_sportsmanagement_teamstatistics_counter/mod_sportsmanagement_teamstatistics_counter.xml': '0bdcfe547522605b5b973177940ba1a06f2e04e318a1b7debbd8840f075780e7',
    'modules/mod_sportsmanagement_teamstatistics_counter/services/provider.php': '7b7501871bd68c5b5adf2bee7011108410dc9e6c9e30a9e372ea5cf325a8eb30',
    'modules/mod_sportsmanagement_teamstatistics_counter/src/Dispatcher/Dispatcher.php': '4ee41816f1f2fb95c49c7813bcb97402feee457070b5d405127f92195de3c9ca',
    'modules/mod_sportsmanagement_teamstatistics_counter/src/Helper/TeamStatisticsCounterHelper.php': 'adba76c348482d3f1a94063fe8fc436c9b7ecf1d1a64f19207a046eab397b47d',
    'modules/mod_sportsmanagement_teamstats_ranking/mod_sportsmanagement_teamstats_ranking.xml': 'ea5fac5d5eadec9c2b6f8c1d858e389e191cd464d9bf7f69f094db9ad9caee51',
    'modules/mod_sportsmanagement_teamstats_ranking/services/provider.php': '31632305c48913983f84ef6eb35cc47c63542689f65f8fadda3886ec65f1cd74',
    'modules/mod_sportsmanagement_teamstats_ranking/src/Dispatcher/Dispatcher.php': '4f50fa7d580bdf54cba31ca26ac81b437c68a833a2c6ecf0a315fa0ce47d2202',
    'modules/mod_sportsmanagement_teamstats_ranking/src/Helper/TeamStatsRankingHelper.php': '40ac8b3776f54cbdbc33f7f78da5824bc7230a86a737daf753698eddc7aa81a1',
    'modules/mod_sportsmanagement_trainingsdata/mod_sportsmanagement_trainingsdata.xml': '8c3992db62a3a7cb7e0331afd6d374fc00e30d60386091452e2bbbb542fff142',
    'modules/mod_sportsmanagement_trainingsdata/services/provider.php': '2bb05d14c3b36ef31b655be982e949d76d8cb5d95754e2cc70075efdfbd5e2fe',
    'modules/mod_sportsmanagement_trainingsdata/src/Dispatcher/Dispatcher.php': '2c7bec8edbca7bd60022004e85d55903a18b4827730dd05ec6b0ef3ef804f463',
    'modules/mod_sportsmanagement_trainingsdata/src/Helper/TrainingsDataHelper.php': '1dbbb9f81844a1e7a5b5869ba31d6f47c60cf3a5ed5f63ca62ba7ba7d18ad523',
    'modules/mod_sportsmanagement_uefawertung/mod_sportsmanagement_uefawertung.xml': 'ef1d48904ae4c184e5f6d2cb81edddb9823f014a15c96a6907124d6d59346728',
    'modules/mod_sportsmanagement_uefawertung/services/provider.php': 'cadd68902896763cad269168a92e883c82efc5c441c9cba84c49fe0767ba5a4f',
    'modules/mod_sportsmanagement_uefawertung/src/Dispatcher/Dispatcher.php': 'a1176376e7d68c3cb4994f584258fd9f7a6ad189c033211ea7a31bf168e5102b',
    'modules/mod_sportsmanagement_uefawertung/src/Helper/UefaWertungHelper.php': '58da08c56e75cb6ceca3932174f5eeae61b4a7abd3d331c60183c9f7be472fa4',
}


def reviewed_unused_module_helpers(root):
    """Fail closed on changed files, missing native targets or legacy consumers."""
    candidates = reviewed_retired_helpers(root, UNUSED_MODULE_HELPER_TRIAL)
    if len(candidates) != len(UNUSED_MODULE_HELPER_TRIAL) or len(reviewed_retired_helpers(root, UNUSED_MODULE_HELPER_DEPENDENCIES)) != len(UNUSED_MODULE_HELPER_DEPENDENCIES):
        return set()
    for name, digest in SOURCE_RETIRED_MODULE_HELPERS.items():
        path = root / name
        if path.is_symlink() or (path.exists() and not (path.is_file() and hashlib.sha256(path.read_bytes()).hexdigest() == digest)):
            return set()
        candidates.add(PurePosixPath(name))
    for module, helper in NATIVE_MODULE_HELPER_TARGETS.items():
        base = root / "modules" / module
        try:
            manifest = ET.parse(base / (module + ".xml")).getroot()
        except (ET.ParseError, OSError):
            return set()
        files = manifest.find("files")
        namespace = manifest.find("namespace")
        if files is None or namespace is None or namespace.get("path") != "src":
            return set()
        if not any(n.tag == "folder" and (n.text or "").strip() == "services" and n.get("module") == module for n in files):
            return set()
        if not any(n.tag == "folder" and (n.text or "").strip() == "src" for n in files):
            return set()
        if any(n.tag == "filename" and (n.text or "").strip().endswith("CompatibilityHelper.php") for n in files):
            return set()
        dispatcher = (base / "src/Dispatcher/Dispatcher.php").read_text(encoding="utf-8")
        if f"getHelper('{helper}')" not in dispatcher:
            return set()
    pattern = re.compile(r"\b(?:" + "|".join(re.escape(path.stem) for path in sorted(candidates)) + r")\b", re.I)
    for folder in ("admin", "site", "modules", "plugins", "plugins_cb"):
        for path in (root / folder).rglob("*"):
            if path.suffix.lower() not in {".php", ".xml", ".js", ".json", ".ini", ".html"} or path.is_symlink() or not path.is_file():
                continue
            if PurePosixPath(path.relative_to(root).as_posix()) in candidates:
                continue
            if pattern.search(path.read_text(encoding="utf-8", errors="replace")):
                return set()
    return candidates


def reviewed_module_cleanup_inventory(root, reviewed, manifest, archive_manifests=None):
    """Build a separate upgrade inventory only for declared, retired module helpers."""
    declared = {m.get("module") for m in manifest.findall("modules/module")
                if m.get("client", "site") == "site"}
    inventory = {}
    for relative, digest in sorted(SOURCE_RETIRED_MODULE_HELPERS.items()):
        path = PurePosixPath(relative)
        module = path.parts[1]
        if (path not in reviewed or module not in declared
                or (root / path).exists() or (root / path).is_symlink()):
            continue
        base = PurePosixPath("modules") / module
        required = {}
        for file in (module + ".xml", "services/provider.php", "src/Dispatcher/Dispatcher.php",
                     "src/Helper/" + NATIVE_MODULE_HELPER_TARGETS[module] + ".php"):
            required[file] = UNUSED_MODULE_HELPER_DEPENDENCIES[str(base / file)]
            if file == module + ".xml" and archive_manifests and base / file in archive_manifests:
                required[file] = hashlib.sha256(archive_manifests[base / file]).hexdigest()
        entry = inventory.setdefault(module, {"required": required, "retired": {}})
        entry["retired"][str(path.relative_to(base))] = digest
    return inventory


def build(root, output, declared_only=False, prune_legacy_metadata=False,
          prune_admin_layouts=False, prune_pdf_readmes=False, prune_site_layouts=False,
          prune_retired_installer=False, prune_retired_import_helpers=False,
          prune_native_entrypoints=False, prune_native_helper_bridges=False,
          prune_remaining_helper_bridges=False):
    """Create and verify a ZIP with no repository wrapper directory."""
    manifest = ET.parse(root / "sportsmanagement.xml").getroot()
    validate_manifest(root, manifest)
    excluded = optional_media_roots(manifest)
    # Reviewed documentation-only exclusions now apply to every installer.
    # The combined reduced Joomla 5/6 install and upgrade checks passed.
    validate_retired_jcomments_sources(root)
    redundant = set(PDF_README_FILES)
    # Identical legacy menu XML files have native Joomla metadata counterparts.
    redundant.update(duplicate_legacy_menu_metadata(root))
    # These nine administrator lists passed authenticated HTTP checks with
    # their legacy layouts absent on both supported Joomla majors.
    redundant.update(legacy_agegroup_layout_bridges(root))
    redundant.update(legacy_season_layout_bridges(root))
    # One reviewed list replaces the former overlapping per-view exclusions.
    # Layouts passed run 49331441770; all eighty MVC bridges passed run 49348828736.
    redundant.update(reviewed_admin_list_layout_bridges(root, extended=prune_admin_layouts))
    redundant.update(reviewed_administrator_view_bridges(root, extended=prune_admin_layouts))
    redundant.update(reviewed_administrator_mvc_bridges(root, extended=prune_admin_layouts))
    # All four reduced installation scenarios passed without these bridges (49307195138).
    redundant.update(reviewed_table_bridges(root, extended=prune_admin_layouts))
    # All reviewed forwarding-only frontend layouts were absent during the
    # successful four-scenario reduced installation run (49331441770).
    # Native templates and all non-forwarding partials remain in every package.
    redundant.update(reviewed_site_layout_bridges(root, extended=prune_site_layouts))
    redundant.update(reviewed_site_view_bridges(root, extended=prune_site_layouts))
    redundant.update(reviewed_site_model_bridges(root, extended=prune_site_layouts))
    # Nine controller bridges passed all reduced installations in run 49484686017.
    redundant.update(reviewed_site_controller_bridges(root, extended=prune_site_layouts))
    redundant.update(standard_admin_form_exclusions(root))
    # All five site form pairs passed the four real reduced Joomla 5/6
    # installation/reinstall/upgrade jobs in run 51283307011. Omit only verified
    # duplicates from every new archive, but keep all existing site XML copies
    # outside the automatic upgrade deletion inventory.
    redundant.update(reviewed_site_form_duplicates(root))
    # All 22 forwarding files passed four reduced install/upgrade scenarios.
    redundant.update(reviewed_admin_form_bridges(root))
    # Reviewed reduced installations passed on Joomla 5 and 6 (51307249559).
    # Promote guarded form exclusions to regular archives; retain existing
    # installed copies by keeping them outside the upgrade cleanup inventory.
    redundant.update(reviewed_admin_form_duplicates(root))
    redundant.update(reviewed_admin_migrated_forms(root))
    redundant.update(reviewed_admin_form_revisions(root))
    # Reduced real installations passed in run 50317433606. Keep this
    # omission out of automatic upgrade cleanup: old custom extensions may
    # still use the file in an existing installation.
    redundant.update(retired_installer_helper_trial(root))
    # All four reduced installation scenarios passed in run 50329610482.
    # Do not place these obsolete helpers in the upgrade deletion inventory.
    redundant.update(retired_import_helper_trial(root))
    # Proven by the four real Joomla 5/6 reduced installation jobs (51558807930).
    # All installers, including the independent module package derived from
    # this ZIP, now omit the exact reviewed entries. Keep the old CLI flag
    # accepted as a compatibility no-op.
    native_entries, native_manifests = reviewed_native_entrypoint_trial(root, manifest)
    redundant.update(native_entries)
    experimental_entries, native_manifests = experimental_native_helper_bridges(
        root, manifest, native_manifests, extended=prune_remaining_helper_bridges)
    redundant.update(experimental_entries)
    library_entries = reviewed_mvc_library_bridges(root)
    redundant.update(library_entries)
    helper_entries = reviewed_obsolete_helpers(root)
    redundant.update(helper_entries)
    platform_entries = reviewed_obsolete_platform_libraries(root)
    redundant.update(platform_entries)
    form_entries = (reviewed_additional_native_forms(root) | reviewed_additional_form_aliases(root)
                  | reviewed_additional_site_forms(root) | reviewed_additional_element_aliases(root)
                  | reviewed_obsolete_field_placeholder(root))
    redundant.update(form_entries)
    form_revision_entries = reviewed_remaining_admin_form_revisions(root)
    redundant.update(form_revision_entries)
    final_form_trial = (reviewed_final_admin_form_trial(root) | reviewed_final_field_alias_trial(root)
                        | reviewed_legacy_form_script_trial(root))
    redundant.update(final_form_trial)
    legacy_runtime_trial = reviewed_unreferenced_legacy_runtime(root)
    redundant.update(legacy_runtime_trial)
    admin_duplicate_trial = reviewed_uninstalled_admin_duplicates(root)
    redundant.update(admin_duplicate_trial)
    field_bridge_trial = reviewed_retired_final_field_bridges(root)
    redundant.update(field_bridge_trial)
    special_mvc_trial = reviewed_retired_special_mvc_bridges(root)
    redundant.update(special_mvc_trial)
    site_special_trial = reviewed_retired_site_special_runtime(root)
    redundant.update(site_special_trial)
    module_helper_trial = reviewed_unused_module_helpers(root)
    if not prune_remaining_helper_bridges:
        module_helper_trial &= {PurePosixPath(path) for path in SOURCE_RETIRED_MODULE_HELPERS}
    redundant.update(module_helper_trial)
    native_manifests = candidate_update_manifests(root, manifest, native_manifests)
    sources = package_sources(manifest, declared_only)
    omitted_count = omitted_bytes = 0
    output.parent.mkdir(parents=True, exist_ok=True)
    temporary = output.with_suffix(".tmp")
    try:
        with zipfile.ZipFile(temporary, "w", zipfile.ZIP_DEFLATED, compresslevel=6) as archive:
            # Include only standard exclusions in the production upgrade cleanup inventory.
            standard = (legacy_agegroup_layout_bridges(root) | legacy_season_layout_bridges(root)
                        | reviewed_admin_list_layout_bridges(root) | reviewed_administrator_view_bridges(root)
                        | reviewed_administrator_mvc_bridges(root) | reviewed_table_bridges(root)
                        | reviewed_site_layout_bridges(root) | reviewed_site_view_bridges(root) | reviewed_site_model_bridges(root)
                        | reviewed_site_controller_bridges(root) | standard_admin_form_exclusions(root)
                        | reviewed_admin_form_bridges(root))
            info = zipfile.ZipInfo("jsm-legacy-cleanup.json", (1980, 1, 1, 0, 0, 0))
            info.create_system = 3
            info.external_attr = 0o100644 << 16
            cleanup = legacy_cleanup_inventory(root, standard)
            cleanup.update(source_retired_cleanup_inventory(root))
            archive.writestr(info, json.dumps(cleanup, sort_keys=True),
                             compress_type=zipfile.ZIP_DEFLATED, compresslevel=6)
            module_cleanup = reviewed_module_cleanup_inventory(root, module_helper_trial, manifest, native_manifests)
            if module_cleanup:
                cleanup_script = root / "package/modules/legacy-cleanup.php"
                require(cleanup_script.is_file(), "Missing reviewed module cleanup runner")
                for name, data in (
                    ("jsm-module-cleanup.json", json.dumps(module_cleanup, sort_keys=True)),
                    ("jsm-module-cleanup.php", cleanup_script.read_bytes()),
                ):
                    item = zipfile.ZipInfo(name, (1980, 1, 1, 0, 0, 0))
                    item.create_system = 3
                    item.external_attr = 0o100644 << 16
                    archive.writestr(item, data, compress_type=zipfile.ZIP_DEFLATED, compresslevel=6)
            for name in sources:
                source = root / name
                require(source.exists(), f"Missing package source: {name}")
                files = sorted(source.rglob("*")) if source.is_dir() else [source]
                for file in files:
                    require(not file.is_symlink(), f"Unexpected symlink: {file}")
                    if file.is_file():
                        relative = PurePosixPath(file.relative_to(root).as_posix())
                        if (relative in DEVELOPMENT_FILES or relative in redundant
                                or any(path in relative.parents for path in excluded)):
                            omitted_count += 1
                            omitted_bytes += file.stat().st_size
                            continue
                        # Normalise ZIP metadata so checkout times and local
                        # umask do not change the checksum of unchanged files.
                        info = zipfile.ZipInfo(file.relative_to(root).as_posix(), (1980, 1, 1, 0, 0, 0))
                        info.create_system = 3
                        mode = 0o100755 if file.stat().st_mode & 0o111 else 0o100644
                        info.external_attr = mode << 16
                        archive.writestr(info, native_manifests.get(relative, file.read_bytes()),
                                         compress_type=zipfile.ZIP_DEFLATED, compresslevel=6)
        with zipfile.ZipFile(temporary) as archive:
            names = archive.namelist()
            require(len(names) == len(set(names)), "Duplicate ZIP entries")
            require(not set(names).intersection(SOURCE_RETIRED_JCOMMENTS_DUPLICATES),
                    "Retired JComments duplicate in installer")
            validate_archived_manifest_files(manifest, names)
            for module, entry in module_cleanup.items():
                for file, digest in entry["required"].items():
                    name = f"modules/{module}/{file}"
                    require(name in names and hashlib.sha256(archive.read(name)).hexdigest() == digest,
                            f"Module cleanup native target mismatch: {name}")
                require(not any(f"modules/{module}/{file}" in names for file in entry["retired"]),
                        f"Module cleanup would remove a shipped file: {module}")
            for manifest_path, expected in native_manifests.items():
                require(archive.read(manifest_path.as_posix()) == expected,
                        f"Native manifest was not applied: {manifest_path}")
            require(not any(path.as_posix() in names for path in native_entries | experimental_entries | library_entries | helper_entries | platform_entries | form_entries | form_revision_entries | final_form_trial | legacy_runtime_trial | admin_duplicate_trial | field_bridge_trial | special_mvc_trial | site_special_trial | module_helper_trial),
                    "Reviewed legacy entry point leaked into ZIP")
            require("sportsmanagement.xml" in names, "Missing root manifest")
            require("script.joomla56.php" in names, "Missing root installer")
            require(archive.testzip() is None, "ZIP integrity check failed")
            infos = archive.infolist()
            directories = {
                parent.as_posix()
                for info in infos
                for parent in PurePosixPath(info.filename).parents
                if parent != PurePosixPath(".")
            }
            file_count = sum(not info.is_dir() for info in infos)
            unpacked_bytes = sum(info.file_size for info in infos)
            require(not any(PurePosixPath(name).parts[0] in (".github", "docs")
                            for name in names), "Development files leaked into package")
            require(not any(PurePosixPath(name).parts[0] == "plugins_cb"
                            for name in names), "Community Builder source leaked into Joomla installer")
            require(ET.fromstring(archive.read("sportsmanagement.xml")).tag == "extension",
                    "Invalid archived manifest")
        temporary.replace(output)
    finally:
        temporary.unlink(missing_ok=True)
    print(f"Verified Joomla installation archive: {output} ({output.stat().st_size} bytes)")
    print(f"Extracted footprint: {file_count} files, {len(directories)} directories, "
          f"{unpacked_bytes / 1048576:.1f} MiB")
    # Report the largest payload groups without excluding runtime files.
    groups = defaultdict(lambda: [0, 0, 0])
    for info in infos:
        if info.is_dir():
            continue
        parts = PurePosixPath(info.filename).parts
        depth = 3 if parts[0] == "media" else 2
        group = "/".join(parts[:depth])
        groups[group][0] += 1
        groups[group][1] += info.file_size
        groups[group][2] += info.compress_size
    print(f"Optional media, development and duplicate archives omitted: {omitted_count:,} files, {omitted_bytes:,} bytes")
    if declared_only:
        print("Undeclared standalone extensions omitted (files, extracted bytes):")
        for group, (count, size) in omitted_companion_footprint(root, sources).items():
            print(f"  {group}: {count:,} files, {size:,} B")
    print("Largest payload groups (files, extracted bytes, compressed payload bytes):")
    for group, (count, extracted, compressed) in sorted(
            groups.items(), key=lambda item: (-item[1][1], item[0]))[:20]:
        print(f"  {group}: {count:,} files, {extracted:,} B, {compressed:,} B")
    print("Allow additional space and file entries for installed copies and bundled extensions; "
          "hosting account quotas are not measured by this build.")


def main():
    """Read CLI arguments and package the checked-out repository."""
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--root", type=Path, default=Path(__file__).resolve().parents[2])
    parser.add_argument("--output", type=Path, required=True)
    parser.add_argument("--declared-only", action="store_true",
                        help="Omit undeclared standalone Joomla modules and plugins; experimental")
    parser.add_argument("--prune-legacy-metadata", action="store_true",
                        help="Compatibility option: identical legacy menu XML copies are omitted by default")
    parser.add_argument("--prune-admin-layouts", action="store_true",
                        help="Compatibility option: reviewed administrator MVC bridges are omitted by default")
    parser.add_argument("--prune-pdf-readmes", action="store_true",
                        help="Compatibility option: reviewed PDF README files are already omitted by default")
    parser.add_argument("--prune-site-layouts", action="store_true",
                        help="Compatibility option: reviewed frontend PHP layout bridges are already omitted by default")
    parser.add_argument("--prune-retired-installer", action="store_true",
                        help="Compatibility option: the reviewed old installer helper is now omitted by default")
    parser.add_argument("--prune-retired-import-helpers", action="store_true",
                        help="Compatibility option: the reviewed XML parser and empty SEPA placeholder are now omitted by default")
    parser.add_argument("--prune-native-entrypoints", action="store_true",
                        help="Compatibility option: reviewed native entry points are omitted by default")
    parser.add_argument("--prune-native-helper-bridges", action="store_true",
                        help="Compatibility option: reviewed native helper bridges are now omitted by default")
    parser.add_argument("--prune-remaining-helper-bridges", action="store_true",
                        help="Experimental: omit reviewed native MVC and unused module helper bridges")
    args = parser.parse_args()
    build(args.root.resolve(), args.output.resolve(), args.declared_only, args.prune_legacy_metadata,
          args.prune_admin_layouts, args.prune_pdf_readmes, args.prune_site_layouts, args.prune_retired_installer,
          args.prune_retired_import_helpers, args.prune_native_entrypoints, args.prune_native_helper_bridges,
          args.prune_remaining_helper_bridges)


if __name__ == "__main__":
    main()
