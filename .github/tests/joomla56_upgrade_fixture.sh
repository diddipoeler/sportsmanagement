#!/usr/bin/env bash
# Seed and compare linked sports data in the disposable Joomla CI database.
set -euo pipefail
prefix="$(docker exec jsm-joomla php -r 'require "/var/www/html/configuration.php"; echo (new JConfig())->dbprefix;')"
[[ "$prefix" =~ ^[a-zA-Z0-9_]+$ ]]
db() { docker exec "$DB_CONTAINER" mariadb -ujoomla -pci-database-only joomla -N -B -e "$1"; }
t="${prefix}sportsmanagement_"
baseline_version="${BASELINE_COMPONENT_VERSION:-4.24.03}"
version() { db "SELECT JSON_UNQUOTE(JSON_EXTRACT(manifest_cache,'$.version')) FROM ${prefix}extensions WHERE element='$1' AND type='$2'"; }
snapshot() {
  db "SELECT 'project-context',p.id,p.sports_type_id,st.name,p.league_id,l.name,l.country,p.season_id,p.current_round FROM ${t}project p JOIN ${t}sports_type st ON st.id=p.sports_type_id JOIN ${t}league l ON l.id=p.league_id WHERE p.alias='jsm-ci-preservation'"
  db "SELECT p.id,p.name,p.alias,r.id,r.notes,m.match_number,a.id,a.name,b.id,b.name,pa.id,pb.id,m.id,m.team1_result,m.team2_result,m.match_date,m.published,m.count_result,m.cancel,r.roundcode,r.published,r.tournement,pa.is_in_score,pb.is_in_score,s.id,s.firstname,s.lastname,sp.id,sp.jerseynumber FROM ${t}project p JOIN ${t}round r ON r.project_id=p.id JOIN ${t}match m ON m.round_id=r.id JOIN ${t}project_team pa ON pa.id=m.projectteam1_id AND pa.project_id=p.id JOIN ${t}project_team pb ON pb.id=m.projectteam2_id AND pb.project_id=p.id JOIN ${t}season_team_id sa ON sa.id=pa.team_id JOIN ${t}season_team_id sb ON sb.id=pb.team_id JOIN ${t}team a ON a.id=sa.team_id JOIN ${t}team b ON b.id=sb.team_id JOIN ${t}season_team_person_id sp ON sp.team_id=a.id JOIN ${t}person s ON s.id=sp.person_id WHERE p.alias='jsm-ci-preservation' AND m.match_number='ci-upgrade-match' AND s.alias='ci-upgrade-player'"
  db "SELECT 'season',p.id,se.id,se.name,se.picture,SHA2(se.picture_blob,256),st.id,st.team_id,st.season_teamname,sp.id,sp.contract_from,sp.contract_to FROM ${t}project p JOIN ${t}season se ON se.id=p.season_id JOIN ${t}season_team_id st ON st.season_id=se.id JOIN ${t}season_team_person_id sp ON sp.season_id=se.id AND sp.team_id=st.team_id WHERE p.alias='jsm-ci-preservation' AND se.alias='ci-upgrade-season' AND st.season_teamname='CI Historical Home'"
  db "SELECT 'images',c.id,c.logo_big,c.logo_middle,c.logo_small,a.id,a.picture,SHA2(a.picture_blob,256),s.id,s.picture,SHA2(s.picture_blob,256) FROM ${t}club c JOIN ${t}team a ON a.club_id=c.id JOIN ${t}season_team_person_id sp ON sp.team_id=a.id JOIN ${t}person s ON s.id=sp.person_id WHERE c.alias='ci-upgrade-club' AND s.alias='ci-upgrade-player'"
  db "SELECT 'event',e.id,e.match_id,e.projectteam_id,e.teamplayer_id,e.event_time,e.event_sum,e.notice,et.id,et.name FROM ${t}match_event e JOIN ${t}eventtype et ON et.id=e.event_type_id JOIN ${t}match m ON m.id=e.match_id JOIN ${t}season_team_person_id sp ON sp.id=e.teamplayer_id JOIN ${t}person s ON s.id=sp.person_id WHERE m.match_number='ci-upgrade-match' AND e.notice='CI goal' AND s.alias='ci-upgrade-player'"
  db "SELECT 'ranking',pt.id,pt.start_points,pt.penalty_points,pt.finaltablerank,pt.points_finally,pt.cache_points_finally,pt.cache_won_finally,pt.cache_homegoals_finally,pt.cache_guestgoals_finally FROM ${t}project_team pt JOIN ${t}project p ON p.id=pt.project_id JOIN ${t}season_team_id st ON st.id=pt.team_id JOIN ${t}team a ON a.id=st.team_id WHERE p.alias='jsm-ci-preservation' AND a.alias='ci-upgrade-home'"
  db "SELECT 'prediction',g.id,g.name,pp.id,pp.points_correct_result,pm.id,pm.user_id,pr.id,pr.match_id,pr.tipp_home,pr.tipp_away,pr.points,pr.joker FROM ${t}prediction_game g JOIN ${t}prediction_project pp ON pp.prediction_id=g.id JOIN ${t}prediction_member pm ON pm.prediction_id=g.id JOIN ${t}prediction_result pr ON pr.prediction_id=g.id AND pr.project_id=pp.project_id AND pr.user_id=pm.user_id JOIN ${t}match m ON m.id=pr.match_id WHERE g.alias='ci-upgrade-prediction' AND m.match_number='ci-upgrade-match'"
  db "SELECT id,module,client_id,title,position,published,ordering,params FROM ${prefix}modules WHERE module LIKE 'mod_sportsmanagement_%' ORDER BY id"
  db "SELECT mm.moduleid,mm.menuid FROM ${prefix}modules_menu mm JOIN ${prefix}modules m ON m.id=mm.moduleid WHERE m.module LIKE 'mod_sportsmanagement_%' ORDER BY mm.moduleid,mm.menuid"
}
case "${1:-}" in
 seed)
  test "$(version com_sportsmanagement component)" = "$baseline_version"
  db "SET @p=(SELECT id FROM ${t}project WHERE alias='jsm-ci-preservation');
  INSERT INTO ${t}team(name,alias,checked_out_time) VALUES ('CI Home','ci-upgrade-home','2026-01-01'); SET @a=LAST_INSERT_ID();
  INSERT INTO ${t}team(name,alias,checked_out_time) VALUES ('CI Away','ci-upgrade-away','2026-01-01'); SET @b=LAST_INSERT_ID();
  INSERT INTO ${t}season(name,alias) VALUES ('CI Upgrade Season','ci-upgrade-season'); SET @season=LAST_INSERT_ID();
  INSERT INTO ${t}season_team_id(team_id,season_id,season_teamname,checked_out_time) VALUES (@a,@season,'CI Historical Home','2026-01-01'); SET @sa=LAST_INSERT_ID();
  INSERT INTO ${t}season_team_id(team_id,season_id,season_teamname,checked_out_time) VALUES (@b,@season,'CI Away','2026-01-01'); SET @sb=LAST_INSERT_ID();
  INSERT INTO ${t}project_team(project_id,team_id,checked_out_time,is_in_score) VALUES (@p,@sa,'2026-01-01',1); SET @pa=LAST_INSERT_ID();
  INSERT INTO ${t}project_team(project_id,team_id,checked_out_time,is_in_score) VALUES (@p,@sb,'2026-01-01',1); SET @pb=LAST_INSERT_ID();
  INSERT INTO ${t}round(project_id,name,notes,roundcode,published,tournement) VALUES (@p,'CI Round','Preserved round notes',1,1,1); SET @r=LAST_INSERT_ID();
  INSERT INTO ${t}match(round_id,match_number,projectteam1_id,projectteam2_id,match_date,team1_result,team2_result,checked_out_time,approved_date,published,count_result,cancel) VALUES (@r,'ci-upgrade-match',@pa,@pb,'2026-01-02 15:00:00',3,2,'2026-01-01','2026-01-02',1,1,0);
  INSERT INTO ${t}person(firstname,lastname,alias,birthday,deathday,checked_out_time,injury_date_start,injury_date_end,susp_date_start,susp_date_end,away_date_start,away_date_end,published) VALUES ('CI','Player','ci-upgrade-player','2000-01-01','2000-01-01','2026-01-01','2026-01-01','2026-01-01','2026-01-01','2026-01-01','2026-01-01','2026-01-01',1); SET @s=LAST_INSERT_ID();
  INSERT INTO ${t}season_team_person_id(person_id,team_id,season_id,jerseynumber,checked_out_time,contract_from,contract_to,published) VALUES (@s,@a,@season,9,'2026-01-01','2026-01-01','2026-12-31',1); SET @sp=LAST_INSERT_ID();
  SET @m=(SELECT id FROM ${t}match WHERE match_number='ci-upgrade-match');
  SET @img=FROM_BASE64('R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7');
  INSERT INTO ${t}sports_type(name,checked_out_time,published,eventtime) VALUES ('COM_SPORTSMANAGEMENT_ST_CI_TEST','2026-01-01',1,1); SET @sport=LAST_INSERT_ID();
  INSERT INTO ${t}league(name,alias,country,sports_type_id,checked_out_time) VALUES ('CI Upgrade League','ci-upgrade-league','DEU',@sport,'2026-01-01'); SET @league=LAST_INSERT_ID();
  UPDATE ${t}project SET season_id=@season,current_round=@r,sports_type_id=@sport,league_id=@league WHERE id=@p;
  UPDATE ${t}season SET picture='images/ci-upgrade-season.gif',picture_blob=@img WHERE id=@season;
  INSERT INTO ${t}club(name,alias,founded,dissolved,checked_out_time,logo_big,logo_middle,logo_small) VALUES ('CI Club','ci-upgrade-club','1900-01-01','1900-01-01','2026-01-01','images/ci-big.gif','images/ci-middle.gif','images/ci-small.gif'); SET @club=LAST_INSERT_ID();
  UPDATE ${t}team SET club_id=@club,picture='images/ci-team.gif',picture_blob=@img WHERE id=@a;
  UPDATE ${t}person SET picture='images/ci-player.gif',picture_blob=@img WHERE id=@s;
  UPDATE ${t}project_team SET start_points=2,penalty_points=1,finaltablerank=1,points_finally=4,cache_points_finally=3,cache_won_finally=1,cache_homegoals_finally=3,cache_guestgoals_finally=2 WHERE id=@pa;
  INSERT INTO ${t}eventtype(name,alias,checked_out_time) VALUES ('CI Upgrade Goal','ci-upgrade-goal','2026-01-01'); SET @et=LAST_INSERT_ID();
  INSERT INTO ${t}match_event(match_id,projectteam_id,teamplayer_id,event_time,event_type_id,event_sum,notice,checked_out_time) VALUES (@m,@pa,@sp,23,@et,1,'CI goal','2026-01-01');
  SET @uid=(SELECT id FROM ${prefix}users WHERE username='jsmci');
  INSERT INTO ${t}prediction_game(name,alias,notify_to,checked_out_time) VALUES ('CI Prediction','ci-upgrade-prediction','','2026-01-01'); SET @g=LAST_INSERT_ID();
  INSERT INTO ${t}prediction_project(prediction_id,project_id,points_correct_result,checked_out_time) VALUES (@g,@p,7,'2026-01-01');
  INSERT INTO ${t}prediction_member(prediction_id,user_id,registerDate,last_tipp,checked_out_time,approved) VALUES (@g,@uid,'2026-01-01','2026-01-01','2026-01-01',1);
  INSERT INTO ${t}prediction_result(prediction_id,user_id,project_id,match_id,tipp_home,tipp_away,points,joker,checked_out_time) VALUES (@g,@uid,@p,@m,3,2,7,0,'2026-01-01');"
  snapshot > upgrade-before.txt
  test "$(grep -Fc 'ci-upgrade-match' upgrade-before.txt)" = 1
  for kind in project-context season images event ranking prediction; do
    test "$(awk -F '\t' -v kind="$kind" '$1 == kind { count++ } END { print count+0 }' upgrade-before.txt)" = 1
  done
  ;;
 verify)
  expected="$(python3 -c 'import xml.etree.ElementTree as E; print(E.parse("sportsmanagement.xml").findtext("version"))')"
  test "$expected" != "$baseline_version"
  test "$(version com_sportsmanagement component)" = "$expected"
  test "$(version pkg_sportsmanagement_modules package)" = "${EXPECTED_MODULE_VERSION:-$(cat package/modules/version.txt)}"
  snapshot > upgrade-after.txt
  diff -u upgrade-before.txt upgrade-after.txt
  ;;
 *) exit 2 ;;
esac
