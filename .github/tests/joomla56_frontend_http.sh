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
# PHP runs inside Joomla's Apache container; use its HTTP endpoint, not CLI MVC mocks.
request() {
  local name="$1" query="$2" marker="$3"
  docker exec jsm-joomla php -r '
    $url = "http://127.0.0.1/index.php?" . $argv[1];
    $context = stream_context_create(["http" => ["timeout" => 45, "ignore_errors" => true, "follow_location" => 0]]);
    $body = file_get_contents($url, false, $context);
    if ($body === false) { exit(2); }
    fwrite(STDERR, ($http_response_header[0] ?? "missing status") . PHP_EOL);
    echo $body;
    if (!preg_match("~^HTTP/\\S+ 200(?: |$)~", $http_response_header[0] ?? "")) { exit(3); }
  ' "$query" > "frontend-reports/$name.html" 2> "frontend-reports/$name.status"
  if grep -Eiq 'Fatal error:|Parse error:|Uncaught (Error|Exception|TypeError)|Call to undefined method|Cannot assign .* to property|Class .* not found|Error: ProjectID was not submitted' "frontend-reports/$name.html"; then
    echo "PHP or project error in $name" >&2; return 1
  fi
  grep -Fiq "$marker" "frontend-reports/$name.html"
  echo "HTTP 200 and expected content: $name"
}
base="option=com_sportsmanagement&cfg_which_database=0&s=$sid&p=$p"
request ranking "$base&view=ranking&r=$r" 'CI Historical Home'
request results "$base&view=results&r=$r" 'CI Away'
request teaminfo "$base&view=teaminfo&tid=$tid&ptid=$ptid" 'CI Home'
request player "$base&view=player&tid=$tid&pid=$pid" 'Player'
request nextmatch "$base&view=nextmatch&mid=$mid" 'CI Away'
