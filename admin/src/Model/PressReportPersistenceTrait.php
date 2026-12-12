<?php
/**
 * Transitional press-report persistence workflow for Joomla 5/6.
 * @version 5.6.0
 * @author diddipoeler, stony, svdoldie und donclumsy
 * @copyright Copyright (C) SportsManagement contributors
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Administrator\Model;

\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Administrator\Table\MatchTable;
use Joomla\CMS\Language\Text;

/** Shares the existing write workflow while its model dependencies are migrated. */
trait PressReportPersistenceTrait
{
    /**
     * Persist the validated press report assignments atomically.
     * @param array|null $post Submitted import selections.
     * @return void
     * @throws \Throwable If validation or persistence fails.
     */
	public function savePressebericht($post = null)
	{
		$app    = $this->jsmapp;
		$jinput = $app->getInput();
		$option = $jinput->getCmd('option');

		$match_id        = $app->getInput()->getInt('match_id', 0);
		$stateKey = $option . '.pressreport.' . $match_id;
		$preview = $app->getUserState($stateKey);
		$db = $this->jsmdb;
		$match = new MatchTable($db, true);
		if ($match_id <= 0 || !is_array($preview) || !$match->load($match_id)
			|| (int) $match->project_id !== (int) $preview['project_id']) {
			throw new \RuntimeException(Text::_('JGLOBAL_NO_MATCHING_RESULTS'), 400);
		}
		$project_id = (int) $preview['project_id'];
		$season_id = (int) $preview['season_id'];
		$fav_team = (int) $preview['fav_team'];
		$project_team_id = (int) $preview['projectteamid'];
		if (!in_array($project_team_id, [(int) $match->projectteam1_id, (int) $match->projectteam2_id], true)) {
			throw new \RuntimeException(Text::_('JGLOBAL_NO_MATCHING_RESULTS'), 400);
		}

        // Recreate the same sequential row keys used by the preview template.
        // Names and database identifiers must come from the server session.
        $csv_referee_person_id = $csv_referee_firstname = $csv_referee_lastname = [];
        $csv_player_number = $csv_player_csvname = $csv_player_firstname = $csv_player_lastname = [];
        $csv_player_person_id = $csv_player_project_person_id = $csv_player_hinweis = [];
        $csv_staff_lastnames = $csv_staff_firstnames = [];
        $row = 0;
        foreach ($preview['csv_referee'] as $referee) {
            $csv_referee_person_id[$row] = (int) ($referee->person_id ?? 0);
            $csv_referee_firstname[$row] = (string) ($referee->firstname ?? '');
            $csv_referee_lastname[$row] = (string) ($referee->lastname ?? '');
            ++$row;
        }
        foreach ($preview['csv_player'] as $player) {
            $csv_player_number[$row] = $player->nummer ?? 0;
            $csv_player_csvname[$row] = (string) ($player->name ?? '');
            $csv_player_firstname[$row] = (string) ($player->firstname ?? '');
            $csv_player_lastname[$row] = (string) ($player->lastname ?? '');
            $csv_player_person_id[$row] = (int) ($player->person_id ?? 0);
            $csv_player_project_person_id[$row] = (int) ($player->project_person_id ?? 0);
            $csv_player_hinweis[$row] = (string) ($player->hinweis ?? '');
            ++$row;
        }
        foreach ($preview['csv_staff'] as $staff) {
            $csv_staff_firstnames[$row] = (string) ($staff->firstname ?? '');
            $csv_staff_lastnames[$row] = (string) ($staff->lastname ?? '');
            ++$row;
        }

        $csv_referee_project_position_id = $post['referee_project_position_id'] ?? [];
        $csv_player_project_position_id = $post['player_project_position_id'] ?? [];
        $csv_player_startaufstellung = $post['startaufstellung'] ?? [];
        $csv_player_inout_project_position_id = $post['player_inout_project_position_id'] ?? [];
        $csv_player_project_events_id = $post['project_events_id'] ?? [];
        $csv_staff_project_position_id = $post['staff_project_position_id'] ?? [];

        foreach ([
            [$csv_referee_project_position_id, $csv_referee_lastname],
            [$csv_player_project_position_id, $csv_player_csvname],
            [$csv_staff_project_position_id, $csv_staff_lastnames],
            [$csv_player_startaufstellung, $csv_player_csvname],
        ] as [$selection, $expectedRows]) {
            if (!is_array($selection) || array_diff_key($selection, $expectedRows) !== []
                || array_diff_key($expectedRows, $selection) !== []) {
                throw new \InvalidArgumentException('Report preview rows changed.', 400);
            }
        }
        foreach ($csv_player_startaufstellung as $starter) {
            if (!in_array($starter, [0, 1, '0', '1'], true)) {
                throw new \InvalidArgumentException('Invalid report lineup selection.', 400);
            }
        }

        // Event choices must be published and available to this project.
        if (!is_array($csv_player_project_events_id)) {
            throw new \InvalidArgumentException('Invalid report event selection.', 400);
        }
        if ($csv_player_project_events_id !== []) {
            $allowedEvents = [];
            foreach ($this->getEventsOptions($project_id) as $event) {
                $allowedEvents[(int) $event->value] = true;
            }
            foreach ($csv_player_project_events_id as $eventId) {
                if (in_array($eventId, ['', '0', 0], true)) {
                    continue;
                }
                $id = filter_var($eventId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                if ($id === false || !isset($allowedEvents[$id])) {
                    throw new \InvalidArgumentException('Invalid report project event.', 400);
                }
            }
        }

        // Reject foreign or malformed position selections before creating any records.
        foreach ([$csv_referee_project_position_id, $csv_player_project_position_id, $csv_staff_project_position_id, $csv_player_inout_project_position_id] as $positions) {
            if (!is_array($positions)) {
                throw new \InvalidArgumentException('Invalid report position selection.', 400);
            }
            foreach ($positions as $position) {
                if ($position === '' || $position === '0' || $position === 0) {
                    continue;
                }
                if (!$this->getProjectPosition($position, $project_id)) {
                    throw new \InvalidArgumentException('Invalid report project position.', 400);
                }
            }
        }

		$this->csv_referee = $preview['csv_referee'];
		$this->csv_staff   = $preview['csv_staff'];
		$this->csv_cards   = $preview['csv_cards'];
		$this->csv_in_out  = $preview['csv_in_out'];
		$this->csv_player  = $preview['csv_player'];

		$db->transactionStart();
        try {
		// Schiedsrichter verarbeiten
		foreach ($csv_referee_lastname as $referee_key => $referee_lastname)
		{
			$ref_firstname           = $csv_referee_firstname[$referee_key];
			$ref_lastname            = $referee_lastname;
			$ref_person_id           = $csv_referee_person_id[$referee_key];
			$ref_project_position_id = $csv_referee_project_position_id[$referee_key];

			// Wir verarbeiten den Schiedsrichter nur, wenn der Benutzer eine Position ausgewählt hat
			if ($ref_project_position_id)
			{
				// Hat der Schiedsrichter noch keine Person-ID, muss diese Person angelegt werden
				if (!$ref_person_id)
				{
					$staff_position_id = $this->getProjectPosition($ref_project_position_id, $project_id)->position_id;
					$ref_person_id     = $this->createPerson($ref_firstname, $ref_lastname, $staff_position_id);
				}

				// Die nachfolgenden Schritte nur ausführen, wenn eine Person existiert
				if ($ref_person_id)
				{
					// Zuordnung zur Saison
					$ref_season_person_id = $this->createSeasonPersonAssignment($ref_person_id, $season_id, 3, $ref_project_position_id);

					// Zuordnung zum Projekt
					$ref_project_id = $this->getProjectReferee($ref_season_person_id, $project_id)->id ?? 0;

					if (!$ref_project_id)
					{
						$ref_project_id = $this->createProjectReferee($project_id, $ref_season_person_id, $ref_project_position_id);
					}

					// Zuordnung zum Spiel
					$ref_match_id = $this->createMatchReferee($match_id, $ref_project_id, $ref_project_position_id);
				}
			}
		}

		// Spieler verarbeiten
		foreach ($csv_player_csvname as $player_key => $player_csvname)
		{
			$player_firstname           = $csv_player_firstname[$player_key];
            $player_lastname            = $csv_player_lastname[$player_key];
			$player_person_id           = $csv_player_person_id[$player_key];
			$player_project_position_id = $csv_player_project_position_id[$player_key];
			$player_startaufstellung    = $csv_player_startaufstellung[$player_key];
			$player_jerseynumber        = $csv_player_number[$player_key];
			$player_hinweis             = $csv_player_hinweis[$player_key];
			$player_captain             = ($player_hinweis == 'C') ? 1 : 0;

			// Wir verarbeiten den Spieler nur, wenn der Benutzer eine Position ausgewählt hat
			if ($player_project_position_id)
			{
				// Hat der Spieler noch keine Person-ID, muss diese Person angelegt werden
				$player_position_id = $this->getProjectPosition($player_project_position_id, $project_id)->position_id;

				if (!$player_person_id)
				{
					$player_person_id = $this->createPerson($player_firstname, $player_lastname, $player_position_id);
				}

				// Die nachfolgenden Schritte nur ausführen, wenn eine Person existiert
				if ($player_person_id)
				{
					// Zuordnung zur Saison
					$player_season_person_id = $this->createSeasonPersonAssignment($player_person_id, $season_id, 1, $player_project_position_id);

					// Zuordnung Person -> Projekt Position
					$player_person_project_position_id = $this->createPersonProjektPositionAssignment($player_person_id, $project_id, 1, $player_project_position_id);

					// Zuordnung zur Season Team Person
					$player_season_team_person_id = $this->createSeasonTeamPersonAssignment($player_person_id, $season_id, $fav_team, 1, $player_project_position_id, $player_jerseynumber);

					// Zuordnung zum Spiel
					if ($player_startaufstellung)
					{
						// Der Spieler war in der Startelf
						$player_match_id = $this->createMatchPlayer($match_id, $player_season_team_person_id, $player_position_id, $player_jerseynumber, $player_captain);
					}
					else
					{
						// Der Spieler wurde eingewechselt, hier brauchen wir mehr Informationen
						$player_came_in     = 0;
						$player_in_for      = null;
						$player_in_out_time = null;

						foreach ($this->csv_in_out as $player_inout_key => $player_inout_object)
						{
							// Überprüfen ob der eingewechselte Spieler zum aktuellen Spieler passt (Nachname + Nummer muss stimmen)
							if ($player_inout_object->spieler == $player_csvname && $player_inout_object->in == $player_jerseynumber)
							{
								// Hat der Benutzer eine Position beim Import ausgewählt? Wenn nicht wird die selbe Position verwendet, wie der ausgewechselte Spieler
								if (($csv_player_inout_project_position_id[$player_inout_object->in] ?? 0))
								{
									$player_position_id = $csv_player_inout_project_position_id[$player_inout_object->in];
								}

								// Die ID des ausgewechselten Spielers suchen (Nachname + Nummer muss stimmen)
								foreach ($csv_player_csvname as $player_out_key => $player_out_object)
								{
									if ($csv_player_number[$player_out_key] == $player_inout_object->out && $player_out_object == $player_inout_object->spielerout)
									{
										$player_in_for = $csv_player_project_person_id[$player_out_key];

										// Finden wir keinen Spieler kann es sein, dass dieser erst mit diesem Pressebericht angelegt wurde.
										// Deswegen müssen wir ihn hier nun von der DB laden, falls es ihn gibt
										if (!$player_in_for)
										{
											$player_out_lastname           = $player_out_object;
											$player_out_firstname          = $csv_player_firstname[$player_out_key];
											$player_out_person_id          = $this->getPersonId($player_out_firstname, $player_out_lastname);
											$player_out_season_team_person = $this->getSeasonTeamPersonAssignment($player_out_person_id, $season_id, $fav_team, 1);
											$player_in_for                 = $player_out_season_team_person->id ?? null;
										}
									}
								}

								// Wir notieren uns die Auswechselzeit und dass der Spieler eingewechselt wurde
								$player_came_in     = $player_inout_object->came_in;
								$player_in_out_time = $player_inout_object->in_out_time;
							}
						}

						if ($player_came_in && $player_in_for)
						{
							$player_match_id = $this->createMatchPlayer($match_id, $player_season_team_person_id, $player_position_id, $player_jerseynumber, $player_captain, $player_came_in, $player_in_for, $player_in_out_time);
						}
					}

					// Events für den Spieler verarbeiten
					foreach ($this->csv_cards as $event_key => $event_object)
					{
						// Überprüfen ob das Event zum aktuellen Spieler passt (Nachname + Nummer muss stimmen)
						if ($event_object->spieler == $player_csvname && $event_object->spielernummer == $player_jerseynumber)
						{
							$player_event_time   = $event_object->event_time;
							$player_event_type   = $csv_player_project_events_id[$event_key] ?? 0;
							$player_event_notice = $event_object->notice;

							// Hat der User ein ProjectEvent ausgewählt? Wenn nicht können wir den Datensatz nicht verarbeiten
							if ($player_event_type)
							{
								// Zuordnung des Events
								$player_event_id = $this->createMatchEvent($match_id, $project_team_id, $player_season_team_person_id, $player_event_time, $player_event_type, $player_event_notice);
							}
						}
					}
				}
			}
		}

		// Jetzt werden die Staffs eingearbeitet
		foreach ($csv_staff_lastnames as $staff_key => $staff_lastname)
		{
			// Zu Beginn holen wir uns das Staff-Objekt (Vor- und Nachname muss gleich sein)
			$staff_firstname           = $csv_staff_firstnames[$staff_key];
			$staff_person_id           = 0;
			$staff_position_id         = 0;
			$staff_project_position_id = $csv_staff_project_position_id[$staff_key];

			foreach ($this->csv_staff as $csv_staff_key => $csv_staff_value)
			{
				if ($csv_staff_value->lastname == $staff_lastname && $csv_staff_value->firstname == $staff_firstname)
				{
					$staff_person_id = $csv_staff_value->person_id;
				}
			}

			// Wir verarbeiten den Staff nur, wenn der Benutzer eine Position ausgewählt hat
			if ($staff_project_position_id)
			{
				// Dann schauen wir, ob der Staff als Person schon angelegt ist und legen diese Person ggf. an
				$staff_position_id = $this->getProjectPosition($staff_project_position_id, $project_id)->position_id;

				if ($staff_person_id == 0)
				{
					$staff_person_id = $this->createPerson($staff_firstname, $staff_lastname, $staff_position_id);
				}

				// Die nachfolgenden Schritte nur ausführen, wenn eine Person existiert
				if ($staff_person_id)
				{
					// Zuordnung zur Saison
					$staff_season_person_id = $this->createSeasonPersonAssignment($staff_person_id, $season_id, 2, $staff_project_position_id);

					// Zuordnung Person -> Projekt Position
					$staff_person_project_position_id = $this->createPersonProjektPositionAssignment($staff_person_id, $project_id, 2, $staff_project_position_id);

					// Zuordnung zur Season Team Person
					$staff_season_team_person_id = $this->createSeasonTeamPersonAssignment($staff_person_id, $season_id, $fav_team, 2, $staff_project_position_id);

					// Zuordnung zum Spiel
					$staff_match_id = $this->createMatchStaff($match_id, $staff_season_team_person_id, $staff_position_id);
				}
			}
		}

        $db->transactionCommit();
        } catch (\Throwable $exception) {
            $db->transactionRollback();
            throw $exception;
        }

		$my_text                                               = 'Pressebericht imported successfully ';
		$this->_success_text['Importing general Person data:'] = $my_text;
	}

}
