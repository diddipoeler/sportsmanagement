#!/usr/bin/env python3
"""Exercise the administrator project search in the disposable Joomla CI instance."""
import os
import re
import subprocess
import urllib.parse
from html.parser import HTMLParser

BASE = "http://127.0.0.1/administrator/index.php"
PROJECTS = BASE + "?option=com_sportsmanagement&view=projects"
COOKIE = "/tmp/jsm-project-search-ci.cookies"


def docker(*args):
    return subprocess.check_output(["docker", "exec", "jsm-joomla", *args], text=True)


class FormParser(HTMLParser):
    def __init__(self, source):
        super().__init__()
        self.inputs = {}
        self.rows = set()
        self.club_rows = set()
        self.selects = set()
        self.toolbar_tasks = []
        self.element_ids = []
        self.admin_tokens = []
        self.in_admin_form = False
        self.feed(source)

    def handle_starttag(self, tag, attrs):
        attrs = dict(attrs)
        if attrs.get('id'):
            self.element_ids.append(attrs['id'])
        if tag == 'joomla-toolbar-button' and attrs.get('task'):
            self.toolbar_tasks.append(attrs['task'])
        if tag == "form":
            self.in_admin_form = attrs.get("id") == "adminForm" or attrs.get("name") == "adminForm"
        if tag == "input" and attrs.get("name"):
            self.inputs[attrs["name"]] = attrs.get("value", "")
            if self.in_admin_form and re.fullmatch(r"[a-f0-9]{32}", attrs["name"]) and attrs.get("value") == "1":
                self.admin_tokens.append(attrs["name"])
        if tag == "select" and attrs.get("name"):
            self.selects.add(attrs["name"])
        if tag == "a":
            query = urllib.parse.parse_qs(urllib.parse.urlsplit(attrs.get("href", "")).query)
            if query.get("task") == ["project.edit"]:
                self.rows.update(query.get("id", []))
            if query.get("task") == ["club.edit"]:
                self.club_rows.update(query.get("id", []))

    def handle_endtag(self, tag):
        if tag == "form":
            self.in_admin_form = False

    def token(self):
        if self.admin_tokens:
            return self.admin_tokens[-1]
        candidates = [k for k, v in self.inputs.items() if re.fullmatch(r"[a-f0-9]{32}", k) and v == "1"]
        assert candidates, "Joomla form token not found"
        return candidates[0]


def request(url, fields=None):
    args = ["curl", "--silent", "--show-error", "--fail", "--max-time", "45",
            "--cookie", COOKIE, "--cookie-jar", COOKIE, "--location", "--max-redirs", "4"]
    if fields is not None:
        args += ["--data", urllib.parse.urlencode(fields)]
    try:
        return docker(*args, url)
    except subprocess.CalledProcessError:
        # Read-only retry without --fail captures a bounded, sanitized error heading.
        # Never replay a POST or print forms, session tokens or credentials.
        if fields is None:
            diagnostic = docker(*[arg for arg in args if arg != "--fail"], url)
            headings = re.findall(r"<(?:title|h1|h2)\b[^>]*>(.*?)</(?:title|h1|h2)>", diagnostic, re.I | re.S)
            print("HTTP diagnostic:", url, " | ".join(re.sub(r"<[^>]+>", "", x).strip()[:300] for x in headings[:4]), flush=True)
        raise


def main():
    prefix = docker("php", "-r", 'require "/var/www/html/configuration.php"; echo (new JConfig())->dbprefix;')
    assert re.fullmatch(r"[A-Za-z0-9_]+", prefix)
    def db(sql):
        return subprocess.check_output(["docker", "exec", os.environ["DB_CONTAINER"],
            "mariadb", "-ujoomla", "-pci-database-only", "joomla", "-N", "-B", "-e", sql], text=True).strip()
    t = prefix + "sportsmanagement_"
    for country, alias in [("DEU", "ci-search-german"), ("AUT", "ci-search-austrian")]:
        db(f"INSERT INTO {t}league (name,alias,country,checked_out_time) VALUES ('{alias}','{alias}','{country}','2026-01-01 00:00:00')")
    german = db(f"SELECT id FROM {t}league WHERE alias='ci-search-german'")
    austrian = db(f"SELECT id FROM {t}league WHERE alias='ci-search-austrian'")
    assert german.isdigit() and austrian.isdigit()
    for alias, name, league in [
        ("ci-search-alpha", "CI Needle Alpha 100%_!", german),
        ("ci-search-beta", "CI Needle Beta", austrian),
        ("ci-search-other", "CI Unrelated Gamma", german),
    ]:
        db(f"INSERT INTO {t}project (name,alias,league_id,published,start_date,checked_out_time) VALUES ('{name}','{alias}',{league},1,'2026-01-01','2026-01-01 00:00:00')")
    login = FormParser(request(BASE))
    request(BASE, {"username":os.environ["CI_JOOMLA_USER"], "passwd":os.environ["CI_JOOMLA_PASSWORD"],
                   "option":"com_login", "task":"login", login.token():"1"})
    form = FormParser(request(PROJECTS))
    assert "filter[search]" in form.inputs, "Native project search field missing"
    assert {"filter[search_nation]", "filter[search_league]"} <= form.selects, "Country or league selector missing"
    ids = [db(f"SELECT id FROM {t}project WHERE alias='ci-search-{suffix}'") for suffix in ("alpha","beta","other")]
    cases = [
        ("name only", "needle alpha", "", "0", [True, False, False]),
        ("middle substring", "eedl", "", "0", [True, True, False]),
        ("suffix substring", "Gamma", "", "0", [False, False, True]),
        ("prefix substring", "CI Needle", "", "0", [True, True, False]),
        ("country only", "", "DEU", "0", [True, False, True]),
        ("league only", "", "", german, [True, False, True]),
        ("country and league", "", "DEU", german, [True, False, True]),
        ("combined text and filters", "alpha", "DEU", german, [True, False, False]),
        ("wildcard substring", "needle%alpha", "", "0", [True, False, False]),
        ("wildcard multiple matches", "CI%Needle%", "", "0", [True, True, False]),
        ("wildcard reversed order", "alpha%needle", "", "0", [False, False, False]),
        ("wildcard combined with country", "CI%Needle", "AUT", "0", [False, True, False]),
        ("wildcard with literal underscore and escape", "100%_!", "", "0", [True, False, False]),
        ("no match", "CI-impossible-search-xyz", "", "0", [False, False, False]),
        ("clear", "", "", "0", [True, True, True]),
    ]
    failures = []
    for label, search, country, league, expected in cases:
        fields = {"filter[search]": search, "filter[search_nation]": country,
                  "filter[search_league]": league, "filter[state]": "",
                  "filter[season]": "", "filter[sports_type]": "",
                  "filter[search_agegroup]": "", "filter[search_associations_leagues]": "0",
                  "filter[userfields]": "", "filter[project_type]": "", "filter[show_notassign]": "0",
                  "list[limit]": "100", "task": "", "boxchecked": "0", form.token(): "1"}
        response = request(PROJECTS, fields)
        form = FormParser(response)
        if "filter[search]" not in form.inputs:
            # Tiny error responses are not project lists. Report their bounded
            # text without dumping HTML, cookies or session tokens.
            summary = re.sub(r"<[^>]*>", " ", response)
            summary = re.sub(r"[a-fA-F0-9]{32,}", "[redacted]", summary)
            print(f"Unexpected project response: {len(response)} chars; "
                  f"{summary[:500]!r}", flush=True)
            raise AssertionError(f"{label}: project search form missing")
        actual = [ident in form.rows for ident in ids]
        retained = form.inputs.get("filter[search]")
        if retained != search or actual != expected:
            # Print only synthetic fixture information, never session tokens.
            message = (f"{label}: submitted={search!r}, rendered={retained!r}, "
                       f"expected rows={expected}, actual rows={actual}")
            failures.append(message)
            print("FAIL: " + message, flush=True)
        else:
            print(f"PASS: {label}", flush=True)
    assert not failures, "Project search regression: " + "; ".join(failures)

    # Search disposable club fixtures with the same authenticated session.
    club_url = BASE + "?option=com_sportsmanagement&view=clubs"
    for suffix, name, country in [
        ("alpha", "CI TSV 1910 Gladbeck", "DEU"),
        ("beta", "CI TSV Gladbeck", "AUT"),
        ("other", "CI Gladbeck TSV", "DEU"),
    ]:
        db(f"INSERT INTO {t}club (name,alias,country,published,founded,dissolved,checked_out_time) VALUES ('{name}','ci-club-search-{suffix}','{country}',1,'1900-01-01','1900-01-01','2026-01-01')")
    club_ids = [db(f"SELECT id FROM {t}club WHERE alias='ci-club-search-{suffix}'") for suffix in ("alpha", "beta", "other")]
    form = FormParser(request(club_url))
    assert "list[limit]" in form.selects, "Club page-size selector missing"
    for term, country, expected in [
        ("tsv%gladb", "", [True, True, False]),
        ("TSV%%GLADB", "DEU", [True, False, False]),
        ("gladb%tsv", "", [False, False, True]),
        ("gladbeck", "", [True, True, True]),
        ("ci-impossible-club-xyz", "", [False, False, False]),
        ("", "", [True, True, True]),
    ]:
        fields = {"filter_search": term, "filter_search_nation": country,
                  "filter_state": "", "filter_season": "", "filter_geo_daten": "",
                  "filter_standard_picture": "", "filter_search_association": "",
                  "filter_association": "", "list[limit]": "100", "task": "",
                  "boxchecked": "0", form.token(): "1"}
        form = FormParser(request(club_url, fields))
        assert form.inputs.get("filter_search") == term, "Club search value was not retained"
        actual = [ident in form.club_rows for ident in club_ids]
        assert actual == expected, f"Club search {term!r}: expected {expected}, got {actual}"
        print(f"PASS: club wildcard search {term!r}", flush=True)

    # The limit must affect actual query rows, not just render a selector.
    fields.update({"filter_search": "CI TSV", "filter_search_nation": "", "list[limit]": "1", form.token(): "1"})
    limited = FormParser(request(club_url, fields))
    assert len(limited.club_rows.intersection(club_ids)) == 1, "Club page size not applied"
    fields.update({"list[limit]": "100", limited.token(): "1"})
    form = FormParser(request(club_url, fields))
    assert len(form.club_rows.intersection(club_ids)) == 2, "Club page size did not reset"
    country_source = request(BASE + "?option=com_sportsmanagement&view=jlextcountries")
    country_form = FormParser(country_source)
    assert country_form.toolbar_tasks.count("jlextcountries.delete") == 1, "Expected exactly one native country delete toolbar action"
    assert "jsm-country-delete" not in country_form.element_ids, "Redundant legacy country delete button returned"

    # Exercise additional native administrator list layouts in the same authenticated session.
    # These are read-only requests; no publication or deletion tasks are submitted.
    project_id = db(f"SELECT id FROM {t}project WHERE alias='jsm-ci-preservation'")
    assert project_id.isdigit() and int(project_id) > 0
    for view in ("leagues", "teams", "players", "playgrounds", "clubs",
                 "sportstypes", "positions", "agegroups", "seasons",
                 "eventtypes", "extrafields", "jlextcountries", "clubnames",
                 "jlextassociations", "jlextfederations", "rosterpositions", "statistics",
                 "matches", "rounds", "divisions", "projectteams", "predictiongames",
                 "currentseasons", "databasetools", "projectreferees",
                 "predictiongroups", "predictiontemplates", "predictionrounds", "templates", "smquotes",
                 "predictionmembers", "jsmgcalendars", "treetos", "sportsmanagements"):
        url = BASE + "?option=com_sportsmanagement&view=" + view
        if view in ("matches", "rounds", "divisions", "projectteams", "projectreferees", "templates", "treetos"):
            url += "&pid=" + project_id
        source = request(url)
        form = FormParser(source)
        assert not re.search(r"Fatal error|Call to undefined method|Class .* not found|Layout .* not found",
                             source, re.I), f"{view}: runtime error"
        if view == "currentseasons":
            assert 'id="jsm-currentseasons-dashboard"' in source, "Native season dashboard missing"
        elif view == "databasetools":
            assert 'id="adminForm"' in source and 'id="jsmEngineMigrationForm"' in source, "Native database tools forms missing"
            form.token()
        else:
            assert "boxchecked" in form.inputs, f"{view}: administrator list form missing"
            form.token()
        print(f"PASS: native administrator list {view}", flush=True)

    # The quote source picker is a read-only layout without an adminForm.
    source = request(BASE + "?option=com_sportsmanagement&view=smquotestxt")
    assert 'id="jsm-quote-source-list"' in source, "Native quote file list missing"
    print("PASS: native administrator quote source list", flush=True)

    # Use a dedicated fixture in every scenario, including clean reinstall.
    # Do not depend on the upgrade-only match or change its project type.
    db(f"INSERT INTO {t}project (name,alias,project_art_id,published,start_date,checked_out_time) VALUES ('CI Individual Sport','ci-single-match-project',2,1,'2026-01-01','2026-01-01')")
    single_project = db(f"SELECT id FROM {t}project WHERE alias='ci-single-match-project'")
    assert single_project.isdigit()
    db(f"INSERT INTO {t}round (project_id,name,roundcode,published) VALUES ({single_project},'CI Singles Round',1,1)")
    round_id = db(f"SELECT id FROM {t}round WHERE project_id={single_project}")
    assert round_id.isdigit()
    db(f"INSERT INTO {t}season (name,alias) VALUES ('CI Singles Season','ci-singles-season')")
    season_id = db(f"SELECT id FROM {t}season WHERE alias='ci-singles-season'")
    assert season_id.isdigit()
    team_ids = []
    for side in ("home", "away"):
        db(f"INSERT INTO {t}team (name,alias,checked_out_time) VALUES ('CI Singles {side}','ci-singles-{side}','2026-01-01')")
        team_id = db(f"SELECT id FROM {t}team WHERE alias='ci-singles-{side}'")
        db(f"INSERT INTO {t}season_team_id (team_id,season_id,season_teamname,checked_out_time) VALUES ({team_id},{season_id},'CI Singles {side}','2026-01-01')")
        season_team_id = db(f"SELECT id FROM {t}season_team_id WHERE team_id={team_id} AND season_id={season_id}")
        db(f"INSERT INTO {t}project_team (project_id,team_id,checked_out_time,is_in_score) VALUES ({single_project},{season_team_id},'2026-01-01',1)")
        team_ids.append(db(f"SELECT id FROM {t}project_team WHERE project_id={single_project} AND team_id={season_team_id}"))
    db(f"UPDATE {t}project SET season_id={season_id},current_round={round_id} WHERE id={single_project}")
    roster_url = BASE + f"?option=com_sportsmanagement&view=teamplayers&pid={single_project}&project_team_id={team_ids[0]}&persontype=1"
    roster_source = request(roster_url)
    roster = FormParser(roster_source)
    assert "boxchecked" in roster.inputs and 'id="adminForm"' in roster_source, "Native team players form missing"
    roster.token()
    print("PASS: native administrator team players list", flush=True)
    # Joomla replaces SELECT when calculating a list total. Detect any orphan
    # query bindings even when the list response is still HTTP 200.
    logs = subprocess.check_output(["docker", "logs", "jsm-joomla"],
                                   stderr=subprocess.STDOUT, text=True)
    orphaned = re.findall(r'Undefined array key "(:[A-Za-z0-9_]+)"[^\n]*MysqliStatement[.]php', logs)
    assert not orphaned, f"Native list pagination left orphaned SQL parameters: {sorted(set(orphaned))}"
    print("PASS: native list pagination has no orphaned SQL bindings", flush=True)

    db(f"INSERT INTO {t}match (round_id,match_number,projectteam1_id,projectteam2_id,match_date,checked_out_time,approved_date,published,count_result,cancel) VALUES ({round_id},'ci-single',{team_ids[0]},{team_ids[1]},'2026-01-02','2026-01-01','2026-01-02',1,1,0)")
    match_id = db(f"SELECT id FROM {t}match WHERE round_id={round_id} AND match_number='ci-single'")
    assert match_id.isdigit()
    url = BASE + f"?option=com_sportsmanagement&view=matches&pid={single_project}&rid={round_id}"
    marker = f'class="jsm-single-match-count" data-match-id="{match_id}">'
    try:
        assert marker + "(0)</span>" in request(url), "Empty individual games count missing"
        db(f"INSERT INTO {t}match_single (match_id,round_id,teamplayer1_id,teamplayer2_id,match_date,checked_out_time) VALUES ({match_id},{round_id},0,0,'2026-01-01','2026-01-01'),({match_id},{round_id},0,0,'2026-01-01','2026-01-01')")
        assert marker + "(2)</span>" in request(url), "Stored individual games count missing"
        print("PASS: individual-sport match list with zero and two games", flush=True)
    finally:
        db(f"DELETE FROM {t}match_single WHERE match_id={match_id}")

    # Round reassignment must use Joomla value/text options, not raw database rows.
    db(f"INSERT INTO {t}round (project_id,name,roundcode,published) VALUES ({single_project},'CI Alternate Round',2,1)")
    alternate_round = db(f"SELECT id FROM {t}round WHERE project_id={single_project} AND roundcode=2")

    class RoundOptions(HTMLParser):
        def __init__(self, source):
            super().__init__()
            self.active = False
            self.option = None
            self.options = {}
            self.feed(source)
        def handle_starttag(self, tag, attrs):
            values = dict(attrs)
            if tag == "select":
                self.active = values.get("name") == "round_id" + match_id
            elif tag == "option" and self.active:
                self.option = values.get("value", "")
                self.options[self.option] = ["", "selected" in values]
        def handle_data(self, data):
            if self.active and self.option is not None:
                self.options[self.option][0] += data
        def handle_endtag(self, tag):
            if tag == "option":
                self.option = None
            elif tag == "select":
                self.active = False

    options = RoundOptions(request(url)).options
    assert round_id in options and alternate_round in options, "Round reassignment options missing"
    assert "CI Singles Round" in options[round_id][0] and options[round_id][1], "Current round label or selection missing"
    assert "CI Alternate Round" in options[alternate_round][0], "Alternate round label missing"
    print("PASS: round reassignment labels and selected value", flush=True)

    # Six fixtures in one round: verify actual rendered rows, not just the selector.
    for number in range(2, 7):
        db(f"INSERT INTO {t}match (round_id,match_number,projectteam1_id,projectteam2_id,match_date,checked_out_time,approved_date,published,count_result,cancel) VALUES ({round_id},'ci-limit-{number}',{team_ids[0]},{team_ids[1]},'2026-01-0{number+1}','2026-01-01','2026-01-02',1,1,0)")
    source = request(url)
    form = FormParser(source)
    assert "list[limit]" in form.selects, "Match page-size selector missing"

    class MatchLimit(HTMLParser):
        def __init__(self, source):
            super().__init__()
            self.active = False
            self.selected = None
            self.rows = set()
            self.feed(source)
        def handle_starttag(self, tag, attrs):
            values = dict(attrs)
            if tag == "select":
                self.active = values.get("id") == "jsm-matches-limit"
            elif tag == "option" and self.active and "selected" in values:
                self.selected = values.get("value")
            elif tag == "span" and "jsm-single-match-count" in values.get("class", "").split():
                self.rows.add(values["data-match-id"])
        def handle_endtag(self, tag):
            if tag == "select":
                self.active = False

    for field, value, expected in [
        ("list[limit]", "5", 5),
        ("list[limit]", "10", 6),
        ("list[limit]", "0", 6),
        ("limit", "2", 2),
        ("list[limit]", "5", 5),
    ]:
        fields = {field: value, "limitstart": "0", "task": "", "boxchecked": "0",
                  "filter_match_number_presence": "", "filter_match_date_presence": "",
                  form.token(): "1"}
        source = request(url, fields)
        page = MatchLimit(source)
        assert page.selected == value, f"Match limit {value} not retained: {page.selected}"
        assert len(page.rows) == expected, f"Match limit {value}: expected {expected}, got {len(page.rows)}"
        form = FormParser(source)
        print(f"PASS: matches page size {field}={value}, {expected} rows", flush=True)

    page = MatchLimit(request(url + "&limitstart=5"))
    assert page.selected == "5" and len(page.rows) == 1, "Match pagination did not retain the selected page size"
    # A new page size starts at offset zero, as the selector's change handler submits.
    source = request(url, {"list[limit]": "10", "limitstart": "0", "task": "", form.token(): "1"})
    page = MatchLimit(source)
    assert page.selected == "10" and len(page.rows) == 6, "Match page size did not reset the offset"
    print("PASS: matches page navigation and page-size reset", flush=True)

    # Use opposing date and match-number orders so a reset cannot pass unnoticed.
    db(f"UPDATE {t}match SET match_number=CONCAT('sort-', LPAD(id, 10, '0')), match_date=DATE_SUB('2026-03-01', INTERVAL id DAY) WHERE round_id={round_id}")
    expected_ids = db(f"SELECT id FROM {t}match WHERE round_id={round_id} ORDER BY match_number ASC").splitlines()

    class MatchSort(HTMLParser):
        def __init__(self, source):
            super().__init__()
            self.form = None
            self.team_fields = {}
            self.ids = []
            self.feed(source)
        def handle_starttag(self, tag, attrs):
            values = dict(attrs)
            if tag == "form":
                self.form = values.get("id")
            elif tag == "input" and self.form == "projectteamForm" and values.get("name"):
                self.team_fields[values["name"]] = values.get("value", "")
            elif tag == "span" and "jsm-single-match-count" in values.get("class", "").split():
                self.ids.append(values["data-match-id"])
        def handle_endtag(self, tag):
            if tag == "form":
                self.form = None

    for direction in ("ASC", "DESC"):
        current = FormParser(request(url))
        sorted_source = request(url, {"filter_order": "mc.match_number", "filter_order_Dir": direction,
                                      "list[limit]": "0", "limitstart": "0", current.token(): "1"})
        sorted_page = MatchSort(sorted_source)
        expected = expected_ids if direction == "ASC" else expected_ids[::-1]
        assert sorted_page.ids == expected, f"Initial match number sort failed: {direction}"
        assert sorted_page.team_fields.get("list[ordering]") == "mc.match_number"
        assert sorted_page.team_fields.get("list[direction]") == direction
        fields = dict(sorted_page.team_fields, projectteam=team_ids[0])
        filtered = MatchSort(request(url, fields))
        assert filtered.ids == expected, f"Team filter reset match number sort: {direction}"
        assert filtered.team_fields.get("list[direction]") == direction
        # Older overrides may submit only the team and token.
        legacy = MatchSort(request(url, {"projectteam": team_ids[1], "pid": single_project,
                                        FormParser(sorted_source).token(): "1"}))
        assert legacy.ids == expected, f"Legacy team filter reset match number sort: {direction}"
        print(f"PASS: match number sort retained after team selection ({direction})", flush=True)

    # Presence filters deliberately ignore the selected round but never its
    # project. Use actual rows in two rounds, including valid zero and blanks.
    db(f"INSERT INTO {t}match (round_id,match_number,projectteam1_id,projectteam2_id,match_date,checked_out_time,approved_date,published,count_result,cancel) VALUES "
       f"({round_id},'',{team_ids[0]},{team_ids[1]},'2026-04-01','2026-01-01','2026-01-02',1,1,0),"
       f"({round_id},NULL,{team_ids[0]},{team_ids[1]},'2026-04-02','2026-01-01','2026-01-02',1,1,0),"
       f"({alternate_round},'   ',{team_ids[0]},{team_ids[1]},'2026-04-03','2026-01-01','2026-01-02',1,1,0),"
       f"({alternate_round},'0',{team_ids[0]},{team_ids[1]},'2026-04-04','2026-01-01','2026-01-02',1,1,0)")
    assert project_id != single_project, "The isolation fixture needs another project"
    db(f"INSERT INTO {t}round (project_id,name,roundcode,published) VALUES ({project_id},'CI Foreign Match Number Round',9977,1)")
    other_round = db(f"SELECT id FROM {t}round WHERE project_id={project_id} AND roundcode=9977")
    # Use the same team references deliberately: the round's project must be
    # authoritative even if historical fixture metadata is inconsistent.
    db(f"INSERT INTO {t}match (round_id,match_number,projectteam1_id,projectteam2_id,match_date,checked_out_time,approved_date,published,count_result,cancel) VALUES "
       f"({other_round},'ci-foreign-number',{team_ids[0]},{team_ids[1]},'2026-04-05','2026-01-01','2026-01-02',1,1,0),"
       f"({other_round},'',{team_ids[0]},{team_ids[1]},'2026-04-06','2026-01-01','2026-01-02',1,1,0)")
    selected_round_rows = set(db(f"SELECT id FROM {t}match WHERE round_id={round_id}").splitlines())
    filled_rows = set(db(f"SELECT id FROM {t}match WHERE round_id IN ({round_id},{alternate_round}) AND match_number IS NOT NULL AND TRIM(match_number)<>''").splitlines())
    empty_rows = set(db(f"SELECT id FROM {t}match WHERE round_id IN ({round_id},{alternate_round}) AND (match_number IS NULL OR TRIM(match_number)='')").splitlines())
    assert len(filled_rows) == 7 and len(empty_rows) == 3, "Presence fixtures were not created correctly"

    current = FormParser(request(url))
    for presence, wanted in (("filled", filled_rows), ("empty", empty_rows), ("", selected_round_rows)):
        fields = {"filter_match_number_presence": presence, "filter_match_date_presence": "",
                  "projectteam": "0", "list[limit]": "0", "limitstart": "0",
                  "filter_order": "mc.id", "filter_order_Dir": "ASC", "task": "",
                  current.token(): "1"}
        source = request(url, fields)
        actual = set(MatchSort(source).ids)
        assert actual == wanted, f"Match number filter {presence!r}: expected {wanted}, got {actual}"
        assert ('id="jsm-match-number-all-rounds"' in source) == bool(presence), "Round scope feedback incorrect"
        current = FormParser(source)
        print(f"PASS: match number presence {presence or 'all'} across intended rounds ({len(actual)} records)", flush=True)

    # Exercise all twenty native edit forms without saving or creating records.
    # Run last because some legacy-compatible forms update administrator context.
    failures = []
    for view in ("agegroup", "season", "eventtype", "position", "sportstype", "rosterposition", "statistic", "extrafield", "jlextcountry", "jlextassociation", "clubname", "division", "project", "round", "club", "team", "player", "league", "playground", "jlextfederation"):
        source = ""
        try:
            form_url = BASE + f"?option=com_sportsmanagement&view={view}&layout=edit&id=0"
            if view in ("division", "round"):
                form_url += f"&pid={single_project}"
            source = request(form_url)
            form = FormParser(source)
            assert 'class="form-validate"' in source or "form-validate" in source, "Edit form missing"
            assert any(name.startswith("jform[") for name in form.inputs | dict.fromkeys(form.selects)), "Native form fields missing"
            form.token()
            if view == "division":
                assert form.inputs.get("pid") == str(single_project), "Division edit lost requested project ID"
            print(f"PASS: native administrator edit form {view}", flush=True)
        except (AssertionError, subprocess.CalledProcessError) as exc:
            failures.append(view)
            detail = str(exc) if isinstance(exc, AssertionError) else "HTTP request failed"
            print(f"FAIL: native administrator edit form {view}: {detail}", flush=True)
            if isinstance(exc, AssertionError):
                # Small non-form responses are typically dispatcher errors. Never dump a full page or token.
                if len(source) < 500 and 'form' not in source.lower() and '<input' not in source.lower():
                    diagnostic = re.sub(r'[a-fA-F0-9]{32,}', '[redacted]', re.sub(r'<[^>]+>', ' ', source))
                    print(f"Short response diagnostic: {diagnostic.strip()[:300]}", flush=True)
                print(f"Form diagnostic: validation marker={'form-validate' in source}; jform inputs={sum(name.startswith('jform[') for name in form.inputs)}; jform selects={sum(name.startswith('jform[') for name in form.selects)}; token candidates={len(form.admin_tokens)}", flush=True)
    assert not failures, f"Native edit forms failed: {', '.join(failures)}"



if __name__ == "__main__":
    try:
        main()
    finally:
        docker("rm", "-f", COOKIE)
