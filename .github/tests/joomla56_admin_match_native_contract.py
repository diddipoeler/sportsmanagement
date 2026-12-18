#!/usr/bin/env python3
"""Check the consolidated native match editor and its controller boundaries."""
from pathlib import Path
import re
from joomla56_legacy_bridge_contract import verify

ROOT = Path(__file__).resolve().parents[2]
VIEW = ROOT / "admin/src/View/Match/HtmlView.php"
view = VIEW.read_text(encoding="utf-8")
controller = (ROOT / "admin/src/Controller/MatchController.php").read_text(encoding="utf-8")
verify("admin/views/match/view.html.php", "Match", "sportsmanagementViewMatch")
assert not VIEW.with_name("LegacyView.php").exists()

# Each editor has an actual native layout and uses its dedicated data preparation.
editors = {
    "editevents": "prepareEvents",
    "editeventsbb": "prepareBasketballEvents",
    "editlineup": "prepareLineup",
    "editstats": "prepareStatistics",
    "editreferees": "prepareReferees",
    "edit": "prepareScoreFields",
}
for layout, method in editors.items():
    assert (ROOT / f"admin/tmpl/match/{layout}.php").is_file(), layout
    assert f"function {method}(" in view and f"$this->{method}(" in view, method
for layout in ("pressebericht", "readpressebericht"):
    assert (ROOT / f"admin/tmpl/match/{layout}.php").is_file(), layout
    assert f"$this->getLayout() === '{layout}'" in view

# The old view string/count checks are replaced by native data and WAM contracts.
for required in (
    "SportsManagementAdministratorApplicationResolver::resolve()",
    "$app->getInput()", "$app->getIdentity()->authorise('core.edit'",
    "preg_replace('/_[34]$/'", "instanceof MatchModel",
    "$model->getMatchData(", "$model->getMatchTeams(", "ProjectModel::getProject(",
    "$model->getEventsOptions(", "$model->getMatchPersons(",
    "$model->getTeamPersons(", "$model->getRoster(", "$model->getSubstitutions(",
    "$model->getInputStats(", "$model->getMatchStatsInput(", "$model->getMatchStaffStatsInput(",
    "$model->getRefereePositions(", "$model->getAvailableRefereeOptions(", "$model->getAssignedReferees(",
    "$model->getMatchRelationsOptions(", "$this->oldMatchOptions", "$this->newMatchOptions",
    "$this->positions = []", "$assignedPlayers = []",
    "getWebAssetManager()", "registerAndUseScript(", "addInlineScript(", "JSON_HEX_TAG",
    "PressReportImportService::preparePreview(", "ExtendedFormHelper()",
    "parent::display($tpl)", "getUserState('com_sportsmanagement.pid', 0)",
    "['savepressebericht', 'picture']",
):
    # Typed properties have an explicit array initialiser instead of an assignment in display().
    if required == "$this->positions = []":
        required = "public array $positions = []"
    assert required in view, required
for forbidden in (
    "Factory::getApplication(", "Factory::getUser(", "BaseDatabaseModel::getInstance(",
    "->getVar(", "->addScript(", "->addStyleSheet(", "->addCustomTag(",
    "->addScriptDeclaration(", "jimport(", "->savePressebericht(",
    "COM_HELLOWORLD_", "Browser::getInstance()",
):
    assert forbidden not in view, forbidden
assert not re.search(r"foreach\s*\([^\n]*\sAS\s", view)
for method in ("picture", "savepressebericht", "confirmpressreport"):
    assert f"function {method}(" in controller
assert "assertMatchWritePermission('core.edit')" in controller
assert "Session::checkToken('post')" in controller
assert "$import->savePressebericht(" in controller
assert "match.confirmpressreport" in (ROOT / "admin/tmpl/match/readpressebericht.php").read_text()
print("Consolidated native match editor, data, assets and controller contracts passed.")
