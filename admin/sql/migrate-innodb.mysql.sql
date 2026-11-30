-- Optional maintenance migration for existing SportsManagement databases.
-- Back up the target database and stop concurrent writes before execution.
-- Replace #__ with the target database's actual Joomla table prefix.
-- Run only against a complete JSM schema; missing tables must be investigated.
-- DDL commits implicitly and may rebuild/lock tables; this script is not atomic.
-- Already InnoDB tables should be skipped by the administrator when possible.
-- Not registered as an automatic Joomla schema update until release approval.

ALTER TABLE `#__sportsmanagement_associations` ENGINE=InnoDB;
ALTER TABLE `#__sportsmanagement_federations` ENGINE=InnoDB;
ALTER TABLE `#__sportsmanagement_club` ENGINE=InnoDB;
ALTER TABLE `#__sportsmanagement_club_names` ENGINE=InnoDB;
ALTER TABLE `#__sportsmanagement_countries` ENGINE=InnoDB;
ALTER TABLE `#__sportsmanagement_dfbkey` ENGINE=InnoDB;
ALTER TABLE `#__sportsmanagement_division` ENGINE=InnoDB;
ALTER TABLE `#__sportsmanagement_error_log` ENGINE=InnoDB;
ALTER TABLE `#__sportsmanagement_eventtype` ENGINE=InnoDB;
ALTER TABLE `#__sportsmanagement_league` ENGINE=InnoDB;
ALTER TABLE `#__sportsmanagement_match` ENGINE=InnoDB;
ALTER TABLE `#__sportsmanagement_match_commentary` ENGINE=InnoDB;
ALTER TABLE `#__sportsmanagement_match_event` ENGINE=InnoDB;
ALTER TABLE `#__sportsmanagement_match_player` ENGINE=InnoDB;
ALTER TABLE `#__sportsmanagement_match_statistic` ENGINE=InnoDB;
ALTER TABLE `#__sportsmanagement_match_staff_statistic` ENGINE=InnoDB;
ALTER TABLE `#__sportsmanagement_match_referee` ENGINE=InnoDB;
ALTER TABLE `#__sportsmanagement_match_staff` ENGINE=InnoDB;
ALTER TABLE `#__sportsmanagement_person` ENGINE=InnoDB;
ALTER TABLE `#__sportsmanagement_playground` ENGINE=InnoDB;
ALTER TABLE `#__sportsmanagement_position` ENGINE=InnoDB;
ALTER TABLE `#__sportsmanagement_position_eventtype` ENGINE=InnoDB;
ALTER TABLE `#__sportsmanagement_position_statistic` ENGINE=InnoDB;
ALTER TABLE `#__sportsmanagement_project` ENGINE=InnoDB;
ALTER TABLE `#__sportsmanagement_project_position` ENGINE=InnoDB;
ALTER TABLE `#__sportsmanagement_project_referee` ENGINE=InnoDB;
ALTER TABLE `#__sportsmanagement_project_team` ENGINE=InnoDB;
ALTER TABLE `#__sportsmanagement_project_team_division` ENGINE=InnoDB;
ALTER TABLE `#__sportsmanagement_rosterposition` ENGINE=InnoDB;
ALTER TABLE `#__sportsmanagement_round` ENGINE=InnoDB;
ALTER TABLE `#__sportsmanagement_season` ENGINE=InnoDB;
ALTER TABLE `#__sportsmanagement_season_team_id` ENGINE=InnoDB;
ALTER TABLE `#__sportsmanagement_season_person_id` ENGINE=InnoDB;
ALTER TABLE `#__sportsmanagement_season_team_person_id` ENGINE=InnoDB;
ALTER TABLE `#__sportsmanagement_sports_type` ENGINE=InnoDB;
ALTER TABLE `#__sportsmanagement_statistic` ENGINE=InnoDB;
ALTER TABLE `#__sportsmanagement_team` ENGINE=InnoDB;
ALTER TABLE `#__sportsmanagement_team_player` ENGINE=InnoDB;
ALTER TABLE `#__sportsmanagement_team_staff` ENGINE=InnoDB;
ALTER TABLE `#__sportsmanagement_team_trainingdata` ENGINE=InnoDB;
ALTER TABLE `#__sportsmanagement_template_config` ENGINE=InnoDB;
ALTER TABLE `#__sportsmanagement_treeto` ENGINE=InnoDB;
ALTER TABLE `#__sportsmanagement_treeto_match` ENGINE=InnoDB;
ALTER TABLE `#__sportsmanagement_treeto_node` ENGINE=InnoDB;
ALTER TABLE `#__sportsmanagement_user_extra_fields` ENGINE=InnoDB;
ALTER TABLE `#__sportsmanagement_user_extra_fields_values` ENGINE=InnoDB;
ALTER TABLE `#__sportsmanagement_version` ENGINE=InnoDB;
ALTER TABLE `#__sportsmanagement_version_history` ENGINE=InnoDB;
ALTER TABLE `#__sportsmanagement_agegroup` ENGINE=InnoDB;
ALTER TABLE `#__sportsmanagement_match_single` ENGINE=InnoDB;
ALTER TABLE `#__sportsmanagement_prediction_admin` ENGINE=InnoDB;
ALTER TABLE `#__sportsmanagement_prediction_game` ENGINE=InnoDB;
ALTER TABLE `#__sportsmanagement_prediction_groups` ENGINE=InnoDB;
ALTER TABLE `#__sportsmanagement_prediction_member` ENGINE=InnoDB;
ALTER TABLE `#__sportsmanagement_prediction_project` ENGINE=InnoDB;
ALTER TABLE `#__sportsmanagement_prediction_result` ENGINE=InnoDB;
ALTER TABLE `#__sportsmanagement_prediction_tippround` ENGINE=InnoDB;
ALTER TABLE `#__sportsmanagement_prediction_result_round` ENGINE=InnoDB;
ALTER TABLE `#__sportsmanagement_prediction_template` ENGINE=InnoDB;
ALTER TABLE `#__sportsmanagement_position_ringen` ENGINE=InnoDB;
ALTER TABLE `#__sportsmanagement_rquote` ENGINE=InnoDB;
ALTER TABLE `#__sportsmanagement_pictures` ENGINE=InnoDB;
ALTER TABLE `#__sportsmanagement_jl_tables` ENGINE=InnoDB;
ALTER TABLE `#__sportsmanagement_gcalendar` ENGINE=InnoDB;
ALTER TABLE `#__sportsmanagement_gcalendarap` ENGINE=InnoDB;
ALTER TABLE `#__sportsmanagement_gcalendarap_comment` ENGINE=InnoDB;
ALTER TABLE `#__sportsmanagement_confidential` ENGINE=InnoDB;
ALTER TABLE `#__sportsmanagement_countries_gazetteer` ENGINE=InnoDB;
ALTER TABLE `#__sportsmanagement_countries_plz` ENGINE=InnoDB;
ALTER TABLE `#__sportsmanagement_person_project_position` ENGINE=InnoDB;
ALTER TABLE `#__sportsmanagement_log_entries` ENGINE=InnoDB;
ALTER TABLE `#__sportsmanagement_playground_details` ENGINE=InnoDB;
ALTER TABLE `#__sportsmanagement_club_logos` ENGINE=InnoDB;
ALTER TABLE `#__sportsmanagement_league_logos` ENGINE=InnoDB;
ALTER TABLE `#__sportsmanagement_playground_logos` ENGINE=InnoDB;
