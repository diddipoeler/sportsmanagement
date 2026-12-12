<?php
/**
 * Transitional press-report preview model for Joomla 5/6.
 * @version 5.6.0
 * @author diddipoeler, stony, svdoldie und donclumsy
 * @copyright Copyright (C) SportsManagement contributors
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Administrator\Model;

\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Administrator\Service\PressReportImportService;
use Diddipoeler\Component\SportsManagement\Administrator\Table\MatchTable;
use Diddipoeler\Component\SportsManagement\Administrator\Table\ProjectTable;
use Diddipoeler\Component\SportsManagement\Administrator\Table\TeamTable;
use Joomla\CMS\Language\Text;

trait PressReportPreviewTrait
{

	/**
	 * sportsmanagementModelMatch::getPressebericht()
	 *
	 * @return
	 */
	public function getPressebericht()
	{
		$matchId = $this->jsmapp->getInput()->getInt('match_id', 0);
		$this->_id = $matchId;
		$this->jsmapp->setUserState('com_sportsmanagement.pressreport.' . $matchId, null);
		return PressReportImportService::read($matchId, new \Diddipoeler\Component\SportsManagement\Administrator\Helper\CsvParser);
	}

	/**
	 * sportsmanagementModelMatch::getPresseberichtMatchnumber()
	 *
	 * @param   mixed  $csv_file
	 *
	 * @return
	 */
	public function getPresseberichtMatchnumber($csv_file)
	{
		$app      = $this->jsmapp;
		$option   = $app->getInput()->getCmd('option');
		$match_id = $app->getInput()->getInt('match_id', 0);
		$tblmatch = new MatchTable($this->jsmdb, true);
		if ($match_id <= 0 || !$tblmatch->load($match_id)) {
			return false;
		}
		$match_number = trim((string) $tblmatch->match_number);
		$csv_match_number = trim((string) ($csv_file->data[0]['Spielberichtsnummer'] ?? ''));
		if ($match_number === '' || $csv_match_number === '') {
			return false;
		}
		$teile            = explode(".", $csv_match_number);

		if (!PressReportImportService::matchesNumber($match_number, $csv_match_number))
		{
			$app->enqueueMessage(Text::_('Spielnummer der Datei passt nicht zur Spielnummer im Projekt.'), 'Error');
			$app->enqueueMessage(Text::_($teile[0]), 'Error');
			return false;
		}
		else
		{
			$app->enqueueMessage(Text::_('Spielnummern sind identisch. Datei wird verarbeitet'), 'Notice');
			return true;
		}

	}

	/**
	 * sportsmanagementModelMatch::getPresseberichtReadPlayers()
	 *
	 * @param   mixed  $csv_file
	 *
	 * @return void
	 */
	public function getPresseberichtReadPlayers($csv_file)
	{
		$app    = $this->jsmapp;
		$option = $app->getInput()->getCmd('option');
		$db     = $this->jsmdb;
		$query  = $db->getQuery(true);

		$csv_player_count = 40;
		$find_csv = '';
		
		$match_id         = $app->getInput()->getInt('match_id', 0);
		$tblmatch         = new MatchTable($db, true);
		$stateKey = $option . '.pressreport.' . $match_id;
		$app->setUserState($stateKey, null);
		$this->csv_referee = $this->csv_player = $this->csv_staff = $this->csv_cards = $this->csv_in_out = [];
		$this->projectteamid = 0;
		if ($match_id <= 0 || !$tblmatch->load($match_id)) {
			return false;
		}
		$project_id = (int) $tblmatch->project_id;
		$tblproject = new ProjectTable($db, true);
		if ($project_id <= 0 || !$tblproject->load($project_id)) {
			return false;
		}
		$favteam   = $tblproject->fav_team;
		$season_id = $tblproject->season_id;

		for ($a = 0; $a < count($csv_file->titles); $a++)
		{
			$csv_file->titles[$a] = mb_convert_encoding($csv_file->titles[$a], 'UTF-8', 'ISO-8859-1');
		}

		foreach ($csv_file->data as $key => $key2)
		{
			foreach ($key2 as $key3 => $value)
			{
				$key4[$key3] = $value;
			}

			$csv_file->data[$key] = $key4;
		}

		if (!$favteam)
		{
			$app->enqueueMessage(Text::_('COM_SPORTSMANAGEMENT_ADMIN_MATCHES_EDIT_PRESSEBERICHT_NO_FAV_TEAM'), 'error');

			return false;
		}

		$tblteam = new TeamTable($db, true);
		$tblteam->load($favteam);

		// Select some fields
		$query->clear();
		$query->select('pt1.id');

		// From the table
		$query->from('#__sportsmanagement_project_team as pt1');
		$query->join('INNER', '#__sportsmanagement_season_team_id AS st1 ON st1.id = pt1.team_id ');
		$query->join('INNER', '#__sportsmanagement_team AS t1 ON t1.id = st1.team_id');
		$query->where('pt1.project_id = ' . $project_id);
		$query->where('st1.team_id = ' . $favteam);

		$db->setQuery($query);

		$projectteamid = 0;
		try
		{
			$projectteamid = $db->loadResult();
		}
		catch (\Exception $e)
		{
			$msg  = $e->getMessage(); // Returns "Normally you would have other code...
			$code = $e->getCode(); // Returns '500';
		}

		if ($projectteamid && in_array((int) $projectteamid, [(int) $tblmatch->projectteam1_id, (int) $tblmatch->projectteam2_id], true))
		{
			$this->projectteamid = $projectteamid;
			$app->enqueueMessage(Text::_('Spieldetails von ' . $tblteam->name . ' werden verarbeitet.'), 'Notice');

			if ($projectteamid == $tblmatch->projectteam1_id)
			{
				$app->enqueueMessage(Text::_('Heimteam ' . $tblteam->name . ' wird verarbeitet.'), 'Notice');
				$find_csv = 'H';
			}
			elseif ($projectteamid == $tblmatch->projectteam2_id)
			{
				$app->enqueueMessage(Text::_('Auswärtsteam ' . $tblteam->name . ' wird verarbeitet.'), 'Notice');
				$find_csv = 'G';
			}

			// Schiedsrichtergespann
			$schiedsrichter_gespann = array('Schiedsrichter', 'Assistent-1', 'Assistent-2', 'Vierter-Offizieller');

			foreach ($schiedsrichter_gespann as $schiedsrichter)
			{
				// Ist ein Schiedsrichter gepflegt?
				if (isset($csv_file->data[0][$schiedsrichter]) && !empty($csv_file->data[0][$schiedsrichter]))
				{
					// Falls wir den Schiedsrichter noch nicht im Objekt halten müssen wir eine neue stdClass anlegen
					if (!isset($this->csv_referee[$csv_file->data[0][$schiedsrichter]]))
					{
						$this->csv_referee[$csv_file->data[0][$schiedsrichter]] = new \stdClass;
					}

					// Aufbau eines Schiedsrichters: Vorname Nachname (Ort)
					$teile     = explode("(", ($csv_file->data[0][$schiedsrichter]));
					$name      = explode(" ", trim($teile[0]), 2);
					$firstname = htmlspecialchars(trim($name[0]), ENT_QUOTES);
					$lastname  = htmlspecialchars(trim($name[1] ?? ''), ENT_QUOTES);

					$this->csv_referee[$csv_file->data[0][$schiedsrichter]]->csv_position        = $schiedsrichter;
					$this->csv_referee[$csv_file->data[0][$schiedsrichter]]->firstname           = $firstname;
					$this->csv_referee[$csv_file->data[0][$schiedsrichter]]->lastname            = $lastname;
					$this->csv_referee[$csv_file->data[0][$schiedsrichter]]->person_id           = 0;
					$this->csv_referee[$csv_file->data[0][$schiedsrichter]]->project_referee_id  = 0;
					$this->csv_referee[$csv_file->data[0][$schiedsrichter]]->project_position_id = 0;

					// Falls es die Person schon gibt, laden wir ein paar grundlegende Daten
					if ($firstname && $lastname)
					{
						$person_id = $this->getPersonId($firstname, $lastname);

						if ($person_id)
						{
							$this->csv_referee[$csv_file->data[0][$schiedsrichter]]->person_id = $person_id;

							$season_person_id = ($this->getSeasonPersonAssignment($person_id, $season_id, 3)->id ?? 0);

							if ($season_person_id)
							{
								$this->csv_referee[$csv_file->data[0][$schiedsrichter]]->season_person_id = $season_person_id;

								$project_referee = $this->getProjectReferee($season_person_id, $project_id);

								if ($project_referee)
								{
									$this->csv_referee[$csv_file->data[0][$schiedsrichter]]->project_referee_id  = $project_referee->id ?? 0;
									$this->csv_referee[$csv_file->data[0][$schiedsrichter]]->project_position_id = $project_referee->project_position_id ?? 0;
								}
							}
						}
					}
				}
			}

			// Stammspieler
			for ($i = 1; $i <= $csv_player_count; $i++)
			{
				if (isset($csv_file->data[0][$find_csv . '-S' . $i . '-Nr']) && !empty($csv_file->data[0][$find_csv . '-S' . $i . '-Nr']))
				{
					if (!isset($this->csv_player[$csv_file->data[0][$find_csv . '-S' . $i . '-Nr']]))
					{
						$this->csv_player[$csv_file->data[0][$find_csv . '-S' . $i . '-Nr']] = new \stdClass;
					}

					$this->csv_player[$csv_file->data[0][$find_csv . '-S' . $i . '-Nr']]->nummer  = $csv_file->data[0][$find_csv . '-S' . $i . '-Nr'];
					$this->csv_player[$csv_file->data[0][$find_csv . '-S' . $i . '-Nr']]->name    = $csv_file->data[0][$find_csv . '-S' . $i . '-Spieler'];
					$this->csv_player[$csv_file->data[0][$find_csv . '-S' . $i . '-Nr']]->hinweis = $csv_file->data[0][$find_csv . '-S' . $i . '-Hinweis'];
					$this->csv_player[$csv_file->data[0][$find_csv . '-S' . $i . '-Nr']]->status  = $csv_file->data[0][$find_csv . '-S' . $i . '-Status'];

					$teile                                                                                    = explode(",", $csv_file->data[0][$find_csv . '-S' . $i . '-Spieler']);
					$this->csv_player[$csv_file->data[0][$find_csv . '-S' . $i . '-Nr']]->lastname            = htmlspecialchars(trim($teile[0]), ENT_QUOTES);
					$this->csv_player[$csv_file->data[0][$find_csv . '-S' . $i . '-Nr']]->firstname           = htmlspecialchars(trim($teile[1] ?? ''), ENT_QUOTES);
					$this->csv_player[$csv_file->data[0][$find_csv . '-S' . $i . '-Nr']]->person_id           = 0;
					$this->csv_player[$csv_file->data[0][$find_csv . '-S' . $i . '-Nr']]->project_person_id   = 0;
					$this->csv_player[$csv_file->data[0][$find_csv . '-S' . $i . '-Nr']]->project_position_id = 0;
					$this->csv_player[$csv_file->data[0][$find_csv . '-S' . $i . '-Nr']]->position_id         = 0;
					$this->csv_player[$csv_file->data[0][$find_csv . '-S' . $i . '-Nr']]->startaufstellung    = 1;

					// Gibt es den spieler
					// Select some fields
					if ($teile[0])
					{
						$person_id = $this->getPersonId($teile[1], $teile[0]);
					}

					if ($person_id)
					{
						if (!isset($this->csv_player[$csv_file->data[0][$find_csv . '-S' . $i . '-Nr']]))
						{
							$this->csv_player[$csv_file->data[0][$find_csv . '-S' . $i . '-Nr']] = new \stdClass;
						}

						$this->csv_player[$csv_file->data[0][$find_csv . '-S' . $i . '-Nr']]->person_id           = $person_id;
						$projectpersonid                                                                          = $this->getSeasonTeamPersonId($person_id, $favteam, $season_id);
						$this->csv_player[$csv_file->data[0][$find_csv . '-S' . $i . '-Nr']]->project_person_id   = $projectpersonid->id ?? 0;
						$this->csv_player[$csv_file->data[0][$find_csv . '-S' . $i . '-Nr']]->project_position_id = $projectpersonid->project_position_id ?? 0;
						$this->csv_player[$csv_file->data[0][$find_csv . '-S' . $i . '-Nr']]->position_id         = $projectpersonid->position_id ?? 0;
					}
				}
			}

			// Auswechselspieler
			for ($i = 1; $i <= $csv_player_count; $i++)
			{
				if (isset($csv_file->data[0][$find_csv . '-A' . $i . '-Nr']) && !empty($csv_file->data[0][$find_csv . '-A' . $i . '-Nr']))
				{
					if (!isset($this->csv_player[$csv_file->data[0][$find_csv . '-A' . $i . '-Nr']]))
					{
						$this->csv_player[$csv_file->data[0][$find_csv . '-A' . $i . '-Nr']] = new \stdClass;
					}

					$this->csv_player[$csv_file->data[0][$find_csv . '-A' . $i . '-Nr']]->nummer  = $csv_file->data[0][$find_csv . '-A' . $i . '-Nr'];
					$this->csv_player[$csv_file->data[0][$find_csv . '-A' . $i . '-Nr']]->name    = $csv_file->data[0][$find_csv . '-A' . $i . '-Spieler'];
					$this->csv_player[$csv_file->data[0][$find_csv . '-A' . $i . '-Nr']]->hinweis = $csv_file->data[0][$find_csv . '-A' . $i . '-Hinweis'];
					$this->csv_player[$csv_file->data[0][$find_csv . '-A' . $i . '-Nr']]->status  = $csv_file->data[0][$find_csv . '-A' . $i . '-Status'];

					$teile                                                                                    = explode(",", $csv_file->data[0][$find_csv . '-A' . $i . '-Spieler']);
					$this->csv_player[$csv_file->data[0][$find_csv . '-A' . $i . '-Nr']]->lastname            = htmlspecialchars(trim($teile[0]), ENT_QUOTES);
					$this->csv_player[$csv_file->data[0][$find_csv . '-A' . $i . '-Nr']]->firstname           = htmlspecialchars(trim($teile[1] ?? ''), ENT_QUOTES);
					$this->csv_player[$csv_file->data[0][$find_csv . '-A' . $i . '-Nr']]->person_id           = 0;
					$this->csv_player[$csv_file->data[0][$find_csv . '-A' . $i . '-Nr']]->project_person_id   = 0;
					$this->csv_player[$csv_file->data[0][$find_csv . '-A' . $i . '-Nr']]->project_position_id = 0;
					$this->csv_player[$csv_file->data[0][$find_csv . '-A' . $i . '-Nr']]->position_id         = 0;
					$this->csv_player[$csv_file->data[0][$find_csv . '-A' . $i . '-Nr']]->startaufstellung    = 0;

					// Gibt es den spieler ?
					// Select some fields
					if ($teile[0])
					{
						$person_id = $this->getPersonId($teile[1], $teile[0]);
					}

					if ($person_id)
					{
						if (!isset($this->csv_player[$csv_file->data[0][$find_csv . '-A' . $i . '-Nr']]))
						{
							$this->csv_player[$csv_file->data[0][$find_csv . '-A' . $i . '-Nr']] = new \stdClass;
						}

						$this->csv_player[$csv_file->data[0][$find_csv . '-A' . $i . '-Nr']]->person_id           = $person_id;
						$projectpersonid                                                                          = $this->getSeasonTeamPersonId($person_id, $favteam, $season_id);
						$this->csv_player[$csv_file->data[0][$find_csv . '-A' . $i . '-Nr']]->project_person_id   = $projectpersonid->id ?? 0;
						$this->csv_player[$csv_file->data[0][$find_csv . '-A' . $i . '-Nr']]->project_position_id = $projectpersonid->project_position_id ?? 0;
						$this->csv_player[$csv_file->data[0][$find_csv . '-A' . $i . '-Nr']]->position_id         = $projectpersonid->position_id ?? 0;
					}
				}
			}

			// Auswechslungen
			for ($i = 1; $i <= $csv_player_count; $i++)
			{
				if (isset($csv_file->data[0][$find_csv . '-S' . $i . '-Ausw-Zeit']) && !empty($csv_file->data[0][$find_csv . '-S' . $i . '-Ausw-Zeit']))
				{
					if (!isset($this->csv_in_out[$i]))
					{
						$this->csv_in_out[$i] = new \stdClass;
					}

					$this->csv_in_out[$i]->in_out_time = $csv_file->data[0][$find_csv . '-S' . $i . '-Ausw-Zeit'];
					$this->csv_in_out[$i]->came_in     = 1;
					$this->csv_in_out[$i]->in          = $csv_file->data[0][$find_csv . '-S' . $i . '-Ausw-Nr'];
					$this->csv_in_out[$i]->out         = $csv_file->data[0][$find_csv . '-S' . $i . '-Ausw-Für Nr'];
					$this->csv_in_out[$i]->spieler     = $csv_file->data[0][$find_csv . '-S' . $i . '-Ausw-Spieler'];
					$this->csv_in_out[$i]->spielerout  = $csv_file->data[0][$find_csv . '-S' . $i . '-Ausw-für-Spieler'];
				}
			}

			// Karten
			$karten_index = 0;
			$karten_typen = array(
				'Gelb'    => 'COM_SPORTSMANAGEMENT_SOCCER_E_YELLOW_CARD',
				'Gelbrot' => 'COM_SPORTSMANAGEMENT_SOCCER_E_YELLOW-RED_CARD',
				'Rot'     => 'COM_SPORTSMANAGEMENT_SOCCER_E_RED_CARD'
			);

			foreach ($karten_typen as $csv_karte => $event_type_name)
			{
				// Event Type ID aus der DB holen, wenn es ein Event gibt, das den gleichen Namen hat
				$karten_event_type_id = 0;
				$karten_event_type    = $this->getEventType($event_type_name);

				if ($karten_event_type)
				{
					$karten_event_type_id = $karten_event_type->id;
				}

				for ($i = 1; $i <= $csv_player_count; $i++)
				{
					if (isset($csv_file->data[0][$find_csv . '-S' . $i . '-' . $csv_karte . '-Zeit']) && !empty($csv_file->data[0][$find_csv . '-S' . $i . '-' . $csv_karte . '-Zeit']))
					{
						if (!isset($this->csv_cards[$karten_index]))
						{
							$this->csv_cards[$karten_index] = new \stdClass;
						}

						$this->csv_cards[$karten_index]->event_time    = $csv_file->data[0][$find_csv . '-S' . $i . '-' . $csv_karte . '-Zeit'];
						$this->csv_cards[$karten_index]->event_name    = $event_type_name;
						$this->csv_cards[$karten_index]->event_sum     = 1;
						$this->csv_cards[$karten_index]->spielernummer = $csv_file->data[0][$find_csv . '-S' . $i . '-' . $csv_karte . '-Nr'];
						$this->csv_cards[$karten_index]->spieler       = $csv_file->data[0][$find_csv . '-S' . $i . '-' . $csv_karte . '-Spieler'];
						$this->csv_cards[$karten_index]->notice        = $csv_file->data[0][$find_csv . '-S' . $i . '-' . $csv_karte . '-Grund'];
						$this->csv_cards[$karten_index]->event_type_id = $karten_event_type_id;
						$karten_index++;
					}
				}
			}

			// Gibt es die karten schon ?
			// gibt es das event schon ?
			foreach ($this->csv_cards as $key => $value)
			{
				$spielernummer = $value->spielernummer;

				if (!isset($this->csv_player[$spielernummer]))
				{
					$this->csv_player[$spielernummer] = new \stdClass;
				}

				$project_person_id = $this->csv_player[$spielernummer]->project_person_id;

				if ($project_person_id)
				{
					$query->clear();
					$query->select('event_type_id');

					// From the table
					$query->from('#__sportsmanagement_match_event');
					$query->where('match_id = ' . $match_id);
					$query->where('projectteam_id = ' . $projectteamid);
					$query->where('teamplayer_id = ' . $project_person_id);

					$db->setQuery($query);

					try
					{
						$match_event_id = $db->loadResult();

						if ($match_event_id)
						{
							$this->csv_cards[$key]->event_type_id = $match_event_id;
						}
					}
					catch (\Exception $e)
					{
						$app->enqueueMessage(__METHOD__ . ' ' . __LINE__ . ' ' . $e->getMessage(), 'error'); // Commonly to still display that error
						$app->enqueueMessage(__METHOD__ . ' ' . __LINE__ . ' ' . $e->getCode(), 'error'); // commonly to still display that error
					}
				}
			}

			// Sämtliche Mannschaftsverantwortlichen verarbeiten
			$i                                    = 1;
			$mannschaftsverantwortlichePositionen = array('Trainer', 'Trainerassistent', 'Arzt', 'Masseur', 'Zeugwart', 'Mannschaftsverantwortlicher');

			foreach ($mannschaftsverantwortlichePositionen as $mannschaftsverantwortlichePosition)
			{
				if (!empty($csv_file->data[0][$find_csv . '-' . $mannschaftsverantwortlichePosition]))
				{
				if (!isset($this->csv_staff[$i]))
				{
					$this->csv_staff[$i] = new \stdClass;
				}

				$this->csv_staff[$i]->position            = $mannschaftsverantwortlichePosition;
				$this->csv_staff[$i]->name                = $csv_file->data[0][$find_csv . '-' . $mannschaftsverantwortlichePosition];
				$teile                                    = explode(" ", $this->csv_staff[$i]->name);
				$firstname                                = htmlspecialchars(trim($teile[0]), ENT_QUOTES);
				$lastname                                 = htmlspecialchars(trim($teile[1] ?? ''), ENT_QUOTES);
				$this->csv_staff[$i]->lastname            = $lastname;
				$this->csv_staff[$i]->firstname           = $firstname;
				$this->csv_staff[$i]->person_id           = 0;
				$this->csv_staff[$i]->project_person_id   = 0;
				$this->csv_staff[$i]->project_position_id = 0;
				$this->csv_staff[$i]->position_id         = 0;

				/** Falls es den Staff gibt, ein paar Felder selektieren */
				if ($lastname)
				{
					$person_id = $this->getPersonId($firstname, $lastname);
					if ($person_id)
					{
						$this->csv_staff[$i]->person_id           = $person_id;
						$projectpersonid                          = $this->getSeasonTeamPersonId($person_id, $favteam, $season_id);
						$this->csv_staff[$i]->project_person_id   = $projectpersonid->id ?? 0;
						$this->csv_staff[$i]->project_position_id = $projectpersonid->project_position_id ?? 0;
						$this->csv_staff[$i]->position_id         = $projectpersonid->position_id ?? 0;
					}
				}
				$i++;
			}
			}
		}

		if (!$this->projectteamid) {
			return false;
		}
		$app->setUserState($stateKey, [
			'project_id' => $project_id,
			'season_id' => (int) $season_id,
			'fav_team' => (int) $favteam,
			'projectteamid' => (int) $this->projectteamid,
			'csv_referee' => $this->csv_referee,
			'csv_staff' => $this->csv_staff,
			'csv_cards' => $this->csv_cards,
			'csv_in_out' => $this->csv_in_out,
			'csv_player' => $this->csv_player,
		]);
		return true;

	}

}
