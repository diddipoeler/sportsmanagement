#!/usr/bin/env bash
# Seed and compare linked sports data in the disposable Joomla CI database.
set -euo pipefail
prefix="$(docker exec jsm-joomla php -r 'require "/var/www/html/configuration.php"; echo (new JConfig())->dbprefix;')"
[[ "$prefix" =~ ^[a-zA-Z0-9_]+$ ]]
db() { docker exec "$DB_CONTAINER" mariadb -ujoomla -pci-database-only joomla -N -B -e "$1"; }
t="${prefix}sportsmanagement_"
version() { db "SELECT JSON_UNQUOTE(JSON_EXTRACT(manifest_cache,'$.version')) FROM ${prefix}extensions WHERE element='$1' AND type='$2'"; }
snapshot() {
  db "SELECT p.id,p.name,p.alias,r.id,r.notes,a.id,a.name,b.id,b.name,pa.id,pb.id,m.id,m.team1_result,m.team2_result,m.match_date,s.id,s.firstname,s.lastname,sp.id,sp.jerseynumber FROM ${t}project p JOIN ${t}round r ON r.project_id=p.id JOIN ${t}match m ON m.round_id=r.id JOIN ${t}project_team pa ON pa.id=m.projectteam1_id AND pa.project_id=p.id JOIN ${t}project_team pb ON pb.id=m.projectteam2_id AND pb.project_id=p.id JOIN ${t}team a ON a.id=pa.team_id JOIN ${t}team b ON b.id=pb.team_id JOIN ${t}season_team_person_id sp ON sp.team_id=a.id JOIN ${t}person s ON s.id=sp.person_id WHERE p.alias='jsm-ci-preservation' AND m.match_number='ci-upgrade-match' AND s.alias='ci-upgrade-player'"
  db "SELECT id,module,client_id,title,position,published,ordering,params FROM ${prefix}modules WHERE module LIKE 'mod_sportsmanagement_%' ORDER BY id"
  db "SELECT mm.moduleid,mm.menuid FROM ${prefix}modules_menu mm JOIN ${prefix}modules m ON m.id=mm.moduleid WHERE m.module LIKE 'mod_sportsmanagement_%' ORDER BY mm.moduleid,mm.menuid"
}
case "${1:-}" in
 seed)
  test "$(version com_sportsmanagement component)" = 4.24.03
  db "UPDATE ${prefix}modules SET title='JSM CI upgrade ranking',params=JSON_OBJECT('limit',7,'ci_upgrade','yes') WHERE module='mod_sportsmanagement_ranking' AND client_id=0" 
  test "$(db "SELECT COUNT(*) FROM ${prefix}modules WHERE title='JSM CI upgrade ranking'")" -ge 1
  db "SET @p=(SELECT id FROM ${t}project WHERE alias='jsm-ci-preservation');
  INSERT INTO ${t}team(name,alias,checked_out_time) VALUES ('CI Home','ci-upgrade-home','2026-01-01'); SET @a=LAST_INSERT_ID();
  INSERT INTO ${t}team(name,alias,checked_out_time) VALUES ('CI Away','ci-upgrade-away','2026-01-01'); SET @b=LAST_INSERT_ID();
  INSERT INTO ${t}project_team(project_id,team_id,checked_out_time) VALUES (@p,@a,'2026-01-01'); SET @pa=LAST_INSERT_ID();
  INSERT INTO ${t}project_team(project_id,team_id,checked_out_time) VALUES (@p,@b,'2026-01-01'); SET @pb=LAST_INSERT_ID();
  INSERT INTO ${t}round(project_id,name,notes) VALUES (@p,'CI Round','Preserved round notes'); SET @r=LAST_INSERT_ID();
  INSERT INTO ${t}match(round_id,match_number,projectteam1_id,projectteam2_id,match_date,team1_result,team2_result,checked_out_time,approved_date) VALUES (@r,'ci-upgrade-match',@pa,@pb,'2026-01-02 15:00:00',3,2,'2026-01-01','2026-01-02');
  INSERT INTO ${t}person(firstname,lastname,alias,birthday,deathday,checked_out_time,injury_date_start,injury_date_end,susp_date_start,susp_date_end,away_date_start,away_date_end) VALUES ('CI','Player','ci-upgrade-player','2000-01-01','2000-01-01','2026-01-01','2026-01-01','2026-01-01','2026-01-01','2026-01-01','2026-01-01','2026-01-01'); SET @s=LAST_INSERT_ID();
  INSERT INTO ${t}season(name,alias) VALUES ('CI Upgrade Season','ci-upgrade-season'); SET @season=LAST_INSERT_ID();
  INSERT INTO ${t}season_team_person_id(person_id,team_id,season_id,jerseynumber,checked_out_time,contract_from,contract_to) VALUES (@s,@a,@season,9,'2026-01-01','2026-01-01','2026-12-31');"
  snapshot > upgrade-before.txt
  grep -F 'ci-upgrade-match' upgrade-before.txt >/dev/null || grep -F 'Preserved round notes' upgrade-before.txt >/dev/null
  ;;
 verify)
  expected="$(python3 -c 'import xml.etree.ElementTree as E; print(E.parse("sportsmanagement.xml").findtext("version"))')"
  test "$expected" != 4.24.03
  test "$(version com_sportsmanagement component)" = "$expected"
  test "$(version pkg_sportsmanagement_modules package)" = "$(cat package/modules/version.txt)"
  snapshot > upgrade-after.txt
  diff -u upgrade-before.txt upgrade-after.txt
  ;;
 *) exit 2 ;;
esac
