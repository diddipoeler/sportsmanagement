#!/usr/bin/env bash
# Exercise real anonymous Joomla HTTP routes using the upgraded fixture.
set -euo pipefail
prefix="$(docker exec jsm-joomla php -r 'require "/var/www/html/configuration.php"; echo (new JConfig())->dbprefix;')"
[[ "$prefix" =~ ^[a-zA-Z0-9_]+$ ]]
db() { docker exec "$DB_CONTAINER" mariadb -ujoomla -pci-database-only joomla -N -B -e "$1"; }
t="${prefix}sportsmanagement_"
p="$(db "SELECT id FROM ${t}project WHERE alias='jsm-ci-preservation'")"
r="$(db "SELECT id FROM ${t}round WHERE project_id=$p AND name='CI Round'")"
mid="$(db "SELECT id FROM ${t}match WHERE match_number='ci-upgrade-match'")"
tid="$(db "SELECT id FROM ${t}team WHERE alias='ci-upgrade-home'")"
pid="$(db "SELECT id FROM ${t}person WHERE alias='ci-upgrade-player'")"
sid="$(db "SELECT season_id FROM ${t}project WHERE id=$p")"
ptid="$(db "SELECT projectteam1_id FROM ${t}match WHERE id=$mid")"
for id in "$p" "$r" "$mid" "$tid" "$pid" "$sid" "$ptid"; do [[ "$id" =~ ^[1-9][0-9]*$ ]]; done
mkdir -p frontend-reports
# Enable detailed Joomla exceptions ONLY in the disposable CI installation.
# Write configuration through PHP token-safe property replacement and verify it.
docker exec jsm-joomla php -r '
    $path = "/var/www/html/configuration.php";
    $source = file_get_contents($path);
    foreach (["debug" => "true", "error_reporting" => var_export("maximum", true)] as $key => $value) {
        $pattern = "~(public\\s+\\$" . $key . "\\s*=\\s*)[^;]*;~";
        $source = preg_replace_callback($pattern, static fn($m) => $m[1] . $value . ";", $source, 1, $count);
        if ($count !== 1) { throw new RuntimeException("Missing CI config field: " . $key); }
    }
    if (file_put_contents($path, $source) === false) { exit(1); }
    require $path;
    if (!(new JConfig())->debug) { exit(1); }
'

# PHP runs inside Joomla's Apache container; use its HTTP endpoint, not CLI MVC mocks.
request() {
  local name="$1" query="$2" marker="$3"
  local status=0
  docker exec jsm-joomla php -r '
    $origin = "http://127.0.0.1";
    $url = str_starts_with($argv[1], "/") && !str_starts_with($argv[1], "//")
        ? $origin . $argv[1] : $origin . "/index.php?" . $argv[1];
    $context = stream_context_create(["http" => ["timeout" => 15, "ignore_errors" => true, "follow_location" => 0]]);
    $visited = [];
    for ($hop = 0; $hop <= 5; $hop++) {
        if (isset($visited[$url])) { fwrite(STDERR, "Redirect loop: " . $url . PHP_EOL); exit(4); }
        $visited[$url] = true;
        $body = file_get_contents($url, false, $context);
        if ($body === false) { exit(2); }
        $status = $http_response_header[0] ?? "missing status";
        fwrite(STDERR, $status . " " . $url . PHP_EOL);
        if (preg_match("~^HTTP/\\S+ 200(?: |$)~", $status)) { echo $body; exit(0); }
        if (!preg_match("~^HTTP/\\S+ (301|302|303|307|308)(?: |$)~", $status)) { echo $body; exit(3); }
        $location = null;
        foreach ($http_response_header as $header) {
            if (stripos($header, "Location:") === 0) { $location = trim(substr($header, 9)); break; }
        }
        if ($location === null || $location === "" || preg_match("~[\\x00-\\x20\\x7f\\\\\\\\]~", $location)) {
            fwrite(STDERR, "Invalid redirect Location" . PHP_EOL); echo $body; exit(4);
        }
        if (str_starts_with($location, "/") && !str_starts_with($location, "//")) {
            $url = $origin . $location;
        } elseif (str_starts_with($location, "?")) {
            $url = $origin . (parse_url($url, PHP_URL_PATH) ?: "/") . $location;
        } elseif (str_starts_with($location, $origin . "/")) {
            $url = $location;
        } elseif (!str_contains($location, ":") && !str_starts_with($location, "//")) {
            $url = $origin . rtrim(dirname(parse_url($url, PHP_URL_PATH) ?: "/"), "/") . "/" . $location;
        } else {
            fwrite(STDERR, "External redirect refused: " . $location . PHP_EOL); echo $body; exit(4);
        }
    }
    fwrite(STDERR, "Too many redirects" . PHP_EOL); echo $body; exit(4);
  ' "$query" > "frontend-reports/$name.html" 2> "frontend-reports/$name.status" || status=$?
  if (( status != 0 )); then
    echo "$name: $(cat "frontend-reports/$name.status")" >&2
    # Print the Joomla error heading from the disposable CI response only.
    python3 -c 'import re,html,sys; s=open(sys.argv[1]).read(); print("\n".join(html.unescape(re.sub("<[^>]+>","",x)).strip()[:500] for x in re.findall(r"<(?:title|h1|h2)[^>]*>(.*?)</(?:title|h1|h2)>",s,re.I|re.S)[:8]))' "frontend-reports/$name.html" >&2
    python3 -c 'import re,html,sys; from html.parser import HTMLParser
class TextOnly(HTMLParser):
 def __init__(self): super().__init__(); self.skip=0; self.parts=[]
 def handle_starttag(self,t,a): self.skip += int(t in ("script","style"))
 def handle_endtag(self,t): self.skip=max(0,self.skip-int(t in ("script","style")))
 def handle_data(self,d):
  if not self.skip and d.strip(): self.parts.append(d.strip())
p=TextOnly(); p.feed(open(sys.argv[1]).read()); print("\n".join(p.parts)[:12000])' "frontend-reports/$name.html" >&2
    return 1
  fi
  local error_pattern='Fatal error:|Parse error:|Uncaught (Error|Exception|TypeError)|Call to undefined method|Call to a member function .* on null|Cannot assign .* to property|Class .* not found|Error: ProjectID was not submitted'
  if grep -Eiq "$error_pattern" "frontend-reports/$name.html"; then
    echo "PHP or project error in $name" >&2
    grep -Eio "$error_pattern[^<]{0,240}" "frontend-reports/$name.html" | head -n 10 >&2 || true
    return 1
  fi
  if ! grep -Fiq "$marker" "frontend-reports/$name.html"; then
    echo "Expected content missing in $name: $marker" >&2
    python3 -c 'from html.parser import HTMLParser
import sys
class VisibleText(HTMLParser):
 def __init__(self): super().__init__(); self.skip=0; self.parts=[]
 def handle_starttag(self,t,a): self.skip += int(t in ("script","style"))
 def handle_endtag(self,t): self.skip=max(0,self.skip-int(t in ("script","style")))
 def handle_data(self,d):
  if not self.skip and d.strip(): self.parts.append(d.strip())
p=VisibleText(); p.feed(open(sys.argv[1]).read()); print("\n".join(p.parts)[:6000])' "frontend-reports/$name.html" >&2
    return 1
  fi
  echo "HTTP 200 and expected content after local redirects: $name"
}
base="option=com_sportsmanagement&cfg_which_database=0&s=$sid&p=$p"
failed=0
# Load the native champion overview model in the real Joomla runtime.
# Mark the preserved fixture as a champion only for this HTTP regression.
league_id="$(db "SELECT league_id FROM ${t}project WHERE id=$p")"
old_champion="$(db "SELECT champion FROM ${t}project_team WHERE id=$ptid")"
old_overview="$(db "SELECT use_leaguechampion FROM ${t}project WHERE id=$p")"
db "UPDATE ${t}project SET use_leaguechampion=1 WHERE id=$p; UPDATE ${t}project_team SET champion=1 WHERE id=$ptid"
request leaguechampionoverview "$base&view=leaguechampionoverview&l=$league_id" 'CI Home' || failed=1
db "UPDATE ${t}project SET use_leaguechampion=$old_overview WHERE id=$p; UPDATE ${t}project_team SET champion=$old_champion WHERE id=$ptid"

request ranking "$base&view=ranking&r=$r" 'CI Historical Home' || failed=1
# The baseline round intentionally has no alias. Explicitly enable the native
# result header and dropdown in the disposable fixture, regardless of defaults.
db "UPDATE ${t}round SET alias='' WHERE id=$r;
DELETE FROM ${t}template_config WHERE project_id=$p AND template='results';
INSERT INTO ${t}template_config(project_id,template,params,checked_out_time)
VALUES ($p,'results',JSON_OBJECT('show_sectionheader',1,'show_matchday_dropdown',1),'2026-01-01');"
request results "$base&view=results&r=$r" 'CI Away' || failed=1
# The results header must use the prepared native selector, not an old model alias.
if python3 - frontend-reports/results.html "$r" <<'PYTHON'
from html.parser import HTMLParser
from pathlib import Path
from urllib.parse import parse_qs, urljoin, urlsplit
import sys

class NativeRoundSelect(HTMLParser):
    def __init__(self):
        super().__init__()
        self.in_selector = False
        self.options = []
        self.selected = None

    def handle_starttag(self, tag, attrs):
        values = dict(attrs)
        if tag == 'select' and 'data-jsm-selectround' in values:
            self.in_selector = True
            assert 'onchange' not in values, values
        elif tag == 'option' and self.in_selector:
            self.options.append(values.get('value', ''))
            if 'selected' in values:
                self.selected = values.get('value')

    def handle_endtag(self, tag):
        if tag == 'select':
            self.in_selector = False

parser = NativeRoundSelect()
parser.feed(Path(sys.argv[1]).read_text(encoding='utf-8'))
assert parser.options and parser.selected in parser.options, 'Native results dropdown missing or no selected option'
assert 'amp;' not in parser.selected, 'Double-escaped option URL'
url = urlsplit(urljoin('http://127.0.0.1/index.php', parser.selected))
assert url.netloc == '127.0.0.1' and url.scheme == 'http', parser.selected
# SEF routes can put the round in the path. Explicit query selectors must
# contain the canonical numeric ID, never a dangling colon.
query = parse_qs(url.query)
if 'r' in query:
    assert query['r'] == [sys.argv[2]], query['r']
Path('frontend-reports/results_selected_round.url').write_text(url.path + ('?' + url.query if url.query else ''))
print('Native results round selector and selected option confirmed.')
PYTHON
then
  request results_selected_round "$(cat frontend-reports/results_selected_round.url)" 'CI Away' || failed=1
else
  failed=1
fi
# Cover the combined views and the cross-table on actual Joomla HTTP responses.
# Enable both logo axes only in the disposable upgrade fixture.
db "DELETE FROM ${t}template_config WHERE project_id=$p AND template='matrix';
INSERT INTO ${t}template_config(project_id,template,params,checked_out_time)
VALUES ($p,'matrix','{\"crosstable_icons_horizontal\":1,\"crosstable_icons_vertical\":1,\"show_matrix\":1}','2026-01-01');"
request matrix "$base&view=matrix&r=$r" 'jsm-native-matrix' || failed=1
request rankingmatrix "$base&view=rankingmatrix&r=$r" 'jsm-native-matrix' || failed=1
# A matrix shell is not sufficient: confirm the seeded score in its actual cell.
if ! python3 - frontend-reports/matrix.html frontend-reports/rankingmatrix.html <<'PY'
import re
import sys
from html.parser import HTMLParser
from pathlib import Path

class MatrixCells(HTMLParser):
    def __init__(self):
        super().__init__(convert_charrefs=True)
        self.depth = 0
        self.cell = None
        self.cells = []
        self.axis = None
        self.logo_axes = set()

    def handle_starttag(self, tag, attrs):
        if tag == "table":
            if self.depth:
                self.depth += 1
            elif "jsm-native-matrix" in dict(attrs).get("class", "").split():
                self.depth = 1
        elif self.depth == 1 and tag == "td":
            self.cell = []
        elif self.depth == 1 and tag == "th":
            self.axis = dict(attrs).get("scope")
        elif self.depth == 1 and tag == "img" and self.axis in ("row", "col"):
            attributes = dict(attrs)
            if "jsm-matrix-logo" in attributes.get("class", "").split() and attributes.get("src"):
                self.logo_axes.add(self.axis)

    def handle_data(self, data):
        if self.cell is not None:
            self.cell.append(data)

    def handle_endtag(self, tag):
        if tag == "td" and self.cell is not None:
            self.cells.append("".join(self.cell).strip())
            self.cell = None
        elif tag == "th":
            self.axis = None
        elif tag == "table" and self.depth:
            self.depth -= 1

for filename in sys.argv[1:]:
    parser = MatrixCells()
    parser.feed(Path(filename).read_text(encoding="utf-8"))
    assert any(re.search(r"(?<![0-9])3\s*:\s*2(?![0-9])", cell)
               for cell in parser.cells), f"{filename}: seeded 3:2 score missing in matrix cells"
    print(f"{filename}: seeded 3:2 matrix result confirmed")
    assert parser.logo_axes == {"row", "col"}, f"{filename}: missing logo axes: {parser.logo_axes}"
PY
then
  failed=1
fi
request resultsranking "$base&view=resultsranking&r=$r" 'id="resultsranking"' || failed=1
# Verify the actual fixture row in the combined results section, not the ranking.
if ! python3 - frontend-reports/resultsranking.html <<'PY'
import re
import sys
from html.parser import HTMLParser
from pathlib import Path

class FixtureRows(HTMLParser):
    def __init__(self):
        super().__init__(convert_charrefs=True)
        self.active = False
        self.row = None
        self.cell = None
        self.rows = []

    def handle_starttag(self, tag, attrs):
        if tag == "section" and dict(attrs).get("id") == "resultsranking-results":
            self.active = True
        elif self.active and tag == "tr":
            self.row = []
        elif self.row is not None and tag == "td":
            self.cell = []

    def handle_data(self, data):
        if self.cell is not None:
            self.cell.append(data)

    def handle_endtag(self, tag):
        if tag == "td" and self.cell is not None:
            self.row.append(" ".join("".join(self.cell).split()))
            self.cell = None
        elif tag == "tr" and self.row is not None:
            self.rows.append(self.row)
            self.row = None
        elif tag == "section" and self.active:
            self.active = False

parser = FixtureRows()
parser.feed(Path(sys.argv[1]).read_text(encoding="utf-8"))
assert any(len(row) == 4 and "CI Historical Home" in row[1]
           and re.fullmatch(r"3\s*:\s*2", row[2])
           and "CI Away" in row[3] for row in parser.rows), parser.rows
print("resultsranking: home team, 3:2 result and away team confirmed in one fixture row")
PY
then
  failed=1
fi
request teaminfo "$base&view=teaminfo&tid=$tid&ptid=$ptid" 'CI Home' || failed=1
# Exercise the reference-sensitive updateObject path, which is not reached
# when the fixture already has the correct current round or ranking cache is forced.
old_round="$(db "SELECT current_round FROM ${t}project WHERE id=$p")"
old_round_mode="$(db "SELECT current_round_auto FROM ${t}project WHERE id=$p")"
old_component_params="$(db "SELECT HEX(params) FROM ${prefix}extensions WHERE type='component' AND element='com_sportsmanagement'")"
[[ "$old_round" =~ ^[0-9]+$ && "$old_round_mode" =~ ^[0-9]+$ && "$old_component_params" =~ ^[0-9A-Fa-f]*$ ]]
db "UPDATE ${prefix}extensions SET params=JSON_SET(IF(JSON_VALID(params),params,'{}'),'$.force_ranking_cache',0) WHERE type='component' AND element='com_sportsmanagement';
UPDATE ${t}project SET current_round=0,current_round_auto=0 WHERE id=$p;"
request teaminfo_current_round "$base&view=teaminfo&tid=$tid&ptid=$ptid" 'CI Home' || failed=1
if [[ "$(db "SELECT current_round FROM ${t}project WHERE id=$p")" != "$r" ]]; then
  echo 'Teaminfo did not persist the resolved current round' >&2
  failed=1
fi
db "UPDATE ${t}project SET current_round=$old_round,current_round_auto=$old_round_mode WHERE id=$p;
UPDATE ${prefix}extensions SET params=UNHEX('$old_component_params') WHERE type='component' AND element='com_sportsmanagement';"
request player "$base&view=player&tid=$tid&pid=$pid" 'Player' || failed=1
request nextmatch "$base&view=nextmatch&mid=$mid" 'CI Away' || failed=1
# The historical HTML scoresheet URL must emit an actual filled PDF, not an
# HTML page or a PDF with the Joomla template appended.
if ! docker exec jsm-joomla php -r '
    $url = "http://127.0.0.1/index.php?" . $argv[1];
    $context = stream_context_create(["http" => ["timeout" => 20, "ignore_errors" => true]]);
    $body = file_get_contents($url, false, $context);
    $headers = implode("\n", $http_response_header ?? []);
    if (!is_string($body) || !preg_match("~^HTTP/\\S+ 200(?: |$)~m", $headers)
        || !preg_match("~^Content-Type: application/pdf(?:[;\\s]|$)~im", $headers)
        || !str_starts_with($body, "%PDF-") || !str_ends_with(rtrim($body), "%%EOF")) {
        fwrite(STDERR, "Scoresheet response is not a complete PDF: " . $headers . PHP_EOL);
        exit(1);
    }
    echo "Native scoresheet PDF response verified." . PHP_EOL;
  ' "$base&view=scoresheet&mid=$mid" > frontend-reports/scoresheet.status 2>&1; then
  cat frontend-reports/scoresheet.status >&2
  failed=1
fi
# Exercise the exact shared-heading/Atum failure reported on the frontend.
request tournamentbracket "$base&view=tournamentbracket" 'id="tournamentbracket"' || failed=1
# A successful page alone is insufficient: inspect the actual inline JSON.
if ! python3 - frontend-reports/tournamentbracket.html <<'PY'
import json
import re
import sys
from pathlib import Path

source = Path(sys.argv[1]).read_text()
match = re.search(r"const minimalData\s*=\s*\{\s*teams:\s*(.*?)\s*,\s*results:\s*(.*?)\s*\};", source, re.S)
assert match, "Tournament payload missing"
teams, results = (json.loads(value) for value in match.groups())
assert len(teams) == 1 and len(teams[0]) == 2, teams
assert "CI Historical Home" in teams[0][0], teams
assert "CI Away" in teams[0][1], teams
assert results and results[0] and results[0][0][:2] == [3, 2], results
print("Tournament payload: historical team names and 3:2 result confirmed")
PY
then
  failed=1
fi
request tournamentbracket_print "$base&view=tournamentbracket&print=1&tmpl=component" 'id="tournamentbracket"' || failed=1
# Separate project with stored final standings and no rounds or matches.
db "INSERT INTO ${t}project (name,alias,start_date,checked_out_time,published,sports_type_id,league_id,season_id,project_type,current_round)
SELECT 'CI final standings only','ci-final-standings-only',start_date,checked_out_time,1,sports_type_id,league_id,season_id,'SIMPLE_LEAGUE',0 FROM ${t}project WHERE id=$p;
SET @final=LAST_INSERT_ID();
INSERT INTO ${t}project_team (project_id,team_id,checked_out_time,is_in_score,use_finally,finaltablerank,points_finally,matches_finally,won_finally,draws_finally,lost_finally,homegoals_finally,guestgoals_finally,diffgoals_finally)
SELECT @final,team_id,checked_out_time,1,1,IF(id=$ptid,1,2),IF(id=$ptid,37,19),20,IF(id=$ptid,11,5),4,IF(id=$ptid,5,11),IF(id=$ptid,42,21),IF(id=$ptid,25,35),IF(id=$ptid,17,-14) FROM ${t}project_team WHERE project_id=$p;
INSERT INTO ${t}template_config (project_id,template,params,checked_out_time) VALUES (@final,'ranking',JSON_OBJECT('show_ranking',1,'show_table_1',1,'show_rankingnav',1,'ordered_columns','PLAYED,POINTS','ranking_order','POINTS','ranking_sort_order','DESC'),'2026-01-01');"
finalp="$(db "SELECT id FROM ${t}project WHERE alias='ci-final-standings-only'")"
[[ "$finalp" =~ ^[1-9][0-9]*$ ]]
test "$(db "SELECT COUNT(*) FROM ${t}round WHERE project_id=$finalp")" = 0
test "$(db "SELECT COUNT(*) FROM ${t}match m JOIN ${t}project_team pt ON pt.id=m.projectteam1_id WHERE pt.project_id=$finalp")" = 0
finalbase="option=com_sportsmanagement&cfg_which_database=0&s=$sid&p=$finalp"
for view in ranking resultsranking rankingmatrix resultsrankingmatrix; do
for suffix in normal stale_filter; do
  query="$finalbase&view=$view"
  tableid="combined-ranking-current-all"
  if [[ "$view" == ranking ]]; then tableid="ranking-current-all"; fi
  if [[ "$suffix" == stale_filter ]]; then query+="&r=$r&from=$r&to=$r&type=1&part=2"; fi
  request "${view}_final_$suffix" "$query" "id=\"$tableid\"" || failed=1
  if ! python3 - "frontend-reports/${view}_final_$suffix.html" "$tableid" <<'PY'
from html.parser import HTMLParser
from pathlib import Path
import sys

class Standings(HTMLParser):
    def __init__(self):
        super().__init__()
        self.active = False
        self.row = None
        self.cell = None
        self.rows = []
    def handle_starttag(self, tag, attrs):
        if tag == "table" and dict(attrs).get("id") == sys.argv[2]:
            self.active = True
        elif self.active and tag == "tr":
            self.row = []
        elif self.row is not None and tag == "td":
            self.cell = []
    def handle_data(self, data):
        if self.cell is not None:
            self.cell.append(data)
    def handle_endtag(self, tag):
        if tag == "td" and self.cell is not None:
            self.row.append(" ".join("".join(self.cell).split()))
            self.cell = None
        elif tag == "tr" and self.row is not None:
            self.rows.append(self.row)
            self.row = None
        elif tag == "table" and self.active:
            self.active = False

source = Path(sys.argv[1]).read_text(encoding="utf-8")
parser = Standings()
parser.feed(source)
assert any("CI Historical Home" in " ".join(row) and "37" in row and "20" in row for row in parser.rows), parser.rows
assert any("CI Away" in " ".join(row) and "19" in row and "20" in row for row in parser.rows), parser.rows
assert 'id="ranking-from"' not in source and 'id="ranking-type"' not in source
assert 'id="resultsranking-results"' not in source
assert 'id="rankingmatrix-matrix"' not in source
assert 'id="resultsrankingmatrix-results"' not in source
assert 'id="resultsrankingmatrix-matrix"' not in source
print("Stored final standings without fixtures confirmed:", sys.argv[1])
PY
  then failed=1; fi
done
done

# Test adjacent seasons on real links for both native standings layouts.
# Use the separate stored-final fixture; never change the preserved project.
for direction in previous next; do
  if [[ "$direction" == previous ]]; then name='CI final standings onlx'; else name='CI final standings onlyz'; fi
  db "INSERT INTO ${t}season(name,alias) VALUES ('CI Navigation $direction','ci-nav-$direction'); SET @navseason=LAST_INSERT_ID();
  INSERT INTO ${t}project (name,alias,start_date,checked_out_time,published,sports_type_id,league_id,season_id,project_type,current_round)
  SELECT '$name','ci-nav-$direction',start_date,checked_out_time,1,sports_type_id,league_id,@navseason,'SIMPLE_LEAGUE',0 FROM ${t}project WHERE id=$finalp;
  SET @navproject=LAST_INSERT_ID();
  INSERT INTO ${t}season_team_id(team_id,season_id,season_teamname,checked_out_time)
  SELECT st.team_id,@navseason,st.season_teamname,st.checked_out_time FROM ${t}project_team pt JOIN ${t}season_team_id st ON st.id=pt.team_id WHERE pt.project_id=$finalp;
  INSERT INTO ${t}project_team(project_id,team_id,checked_out_time,is_in_score,use_finally,finaltablerank,points_finally,matches_finally,won_finally,draws_finally,lost_finally,homegoals_finally,guestgoals_finally,diffgoals_finally)
  SELECT @navproject,ns.id,pt.checked_out_time,1,1,pt.finaltablerank,pt.points_finally,pt.matches_finally,pt.won_finally,pt.draws_finally,pt.lost_finally,pt.homegoals_finally,pt.guestgoals_finally,pt.diffgoals_finally
  FROM ${t}project_team pt JOIN ${t}season_team_id st ON st.id=pt.team_id JOIN ${t}season_team_id ns ON ns.team_id=st.team_id AND ns.season_id=@navseason WHERE pt.project_id=$finalp;
  INSERT INTO ${t}template_config(project_id,template,params,checked_out_time) SELECT @navproject,template,params,checked_out_time FROM ${t}template_config WHERE project_id=$finalp AND template='ranking';"
done
for view in ranking rankingmatrix; do
  request "${view}_navigation" "$finalbase&view=$view" 'data-jsm-project-navigation' || failed=1
  if ! python3 - "frontend-reports/${view}_navigation.html" "$view" <<'PY'
from html.parser import HTMLParser
from pathlib import Path
from urllib.parse import urljoin, urlsplit
import sys

class Links(HTMLParser):
    def __init__(self):
        super().__init__()
        self.links = {}
        self.current = None
    def handle_starttag(self, tag, attrs):
        values = dict(attrs)
        if tag == 'a' and values.get('data-jsm-season-navigation') in ('previous', 'next'):
            self.current = values['data-jsm-season-navigation']
            self.links[self.current] = [values['href'], '']
    def handle_data(self, text):
        if self.current:
            self.links[self.current][1] += text
    def handle_endtag(self, tag):
        if tag == 'a':
            self.current = None

parser = Links()
parser.feed(Path(sys.argv[1]).read_text(encoding='utf-8'))
assert set(parser.links) == {'previous', 'next'}, parser.links
for direction, expected in [('previous', 'CI final standings onlx'), ('next', 'CI final standings onlyz')]:
    href, label = parser.links[direction]
    assert expected in label, (direction, label)
    url = urlsplit(urljoin('http://127.0.0.1/index.php', href))
    assert url.netloc == '127.0.0.1' and url.scheme == 'http', href
    path = url.path + ('?' + url.query if url.query else '')
    Path(f'frontend-reports/{sys.argv[2]}_{direction}.url').write_text(path)
PY
  then failed=1; continue; fi
  for direction in previous next; do
    target="$(cat "frontend-reports/${view}_$direction.url")"
    marker='id="rankingmatrix"'
    if [[ "$view" == ranking ]]; then marker='id="defaultranking"'; fi
    request "${view}_season_$direction" "$target" "$marker" || failed=1
    # The destination must be the adjacent project, not the current project.
    if [[ "$direction" == previous ]]; then name='CI final standings onlx'; else name='CI final standings onlyz'; fi
    if ! python3 - "frontend-reports/${view}_season_$direction.html" "$name" <<'PY'
from html.parser import HTMLParser
from pathlib import Path
import sys
class PageTitle(HTMLParser):
    def __init__(self):
        super().__init__()
        self.active = False
        self.title = ''
    def handle_starttag(self, tag, attrs):
        if tag == 'title':
            self.active = True
    def handle_endtag(self, tag):
        if tag == 'title':
            self.active = False
    def handle_data(self, text):
        if self.active:
            self.title += text
parser = PageTitle()
parser.feed(Path(sys.argv[1]).read_text(encoding='utf-8'))
assert sys.argv[2] in parser.title, parser.title
PY
    then failed=1; fi
  done
done

exit "$failed"
