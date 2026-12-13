<?php
/**
 * SportsManagement ein Programm zur Verwaltung für Sportarten
 * @version    5.6.0
 * @package    Sportsmanagement
 * @subpackage models
 * @file       joomleagueimport.php
 * @author     diddipoeler, stony, svdoldie und donclumsy (diddipoeler@gmx.de)
 * @copyright  Copyright: © 2013-2023 Fussball in Europa http://fussballineuropa.de/ All rights reserved.
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Administrator\Model;

\defined('_JEXEC') or die;

use stdClass;
use Diddipoeler\Component\SportsManagement\Administrator\Service\SportsManagementAdministratorApplicationResolver;
use Joomla\CMS\Factory;
use Joomla\CMS\MVC\Model\ListModel;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use Diddipoeler\Component\SportsManagement\Administrator\Table\ProjectteamTable;
use Diddipoeler\Component\SportsManagement\Administrator\Table\SportsManagementTable;

$maxImportTime = 1920;

if ((int) ini_get('max_execution_time') > 0 && (int) ini_get('max_execution_time') < $maxImportTime)
{
	@set_time_limit($maxImportTime);
}

/**
 * sportsmanagementModeljoomleagueimport
 *
 * @package
 * @author
 * @copyright diddi
 * @version   2014
 * @access    public
 */
class JoomleagueimportModel extends ListModel
{

	/**
	 * sportsmanagementModeljoomleagueimport::newstructurjlimport()
	 *
	 * @param   mixed  $season_id
	 * @param   mixed  $jl_table
	 * @param   mixed  $jsm_table
	 * @param   mixed  $project_id
	 *
	 * @return void
	 */
	public function newstructurjlimport($season_id, $jl_table, $jsm_table, $project_id)
	{
		$app       = SportsManagementAdministratorApplicationResolver::resolve();
		if (!$app->getIdentity() || !$app->getIdentity()->authorise('core.manage', 'com_sportsmanagement')) {
            throw new \RuntimeException('Not authorized to convert JoomlaLeague data.', 403);
        }
        $db = Factory::getContainer()->get(DatabaseInterface::class);
        $project_id = filter_var($project_id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $season_id = filter_var($season_id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
        if ($project_id === false || $season_id === false) {
            throw new \InvalidArgumentException('Invalid import project or season.');
        }
        foreach ([$jl_table, $jsm_table] as $table) {
            if (!is_string($table) || !preg_match('/^(?:#__|[a-zA-Z0-9_]+_)?(?:joomleague|sportsmanagement)_(?:project_team|team_player|team_staff|project_referee)$/D', $table)) {
                throw new \InvalidArgumentException('Invalid JoomlaLeague conversion table.');
            }
        }
        $sourceType = substr($jl_table, strrpos($jl_table, 'league_') !== false ? strrpos($jl_table, 'league_') + 7 : strrpos($jl_table, 'management_') + 11);
        $targetType = substr($jsm_table, strrpos($jsm_table, 'management_') + 11);
        if ($sourceType !== $targetType || !preg_match('/sportsmanagement_(?:project_team|team_player|team_staff|project_referee)$/D', $jsm_table)) {
            throw new \InvalidArgumentException('Mismatched conversion tables.');
        }
        // Person conversions delete rows by primary key: only convert the actual staging table.
        if (in_array($targetType, ['team_player', 'team_staff'], true)
            && $db->replacePrefix($jl_table) !== $db->replacePrefix($jsm_table)) {
            throw new \InvalidArgumentException('Person conversion requires the same source and staging table.');
        }
		$query     = $db->createQuery();

		$jl_fields = $db->getTableColumns($jl_table);
		$jsm_fields = $db->getTableColumns($jsm_table);
		$jl_fields[$jl_table] = $jl_fields;
		$jsm_fields[$jsm_table] = $jsm_fields;

        // Restore shared import state as well as SQL writes if conversion fails.
        $snapshot = [
            \sportsmanagementModeljoomleagueimports::$_success,
            \sportsmanagementModeljoomleagueimports::$team_player,
            \sportsmanagementModeljoomleagueimports::$team_staff,
            \sportsmanagementModeljoomleagueimports::$project_referee,
        ];
        $db->transactionStart(true);
        try {
		/** umsetzung der project teams */
		if (preg_match("/project_team/i", $jsm_table))
		{
			$my_text = '';
			$my_text .= '<span style="color:' . \sportsmanagementModeljoomleagueimports::$storeInfo . '"<strong> ( ' . __METHOD__ . ' )  ( ' . __LINE__ . ' ) </strong>' . '</span>';
			$my_text .= '<br />';
			$my_text .= '<span style="color:' . \sportsmanagementModeljoomleagueimports::$existingInDbColor . '"<strong>Daten aus der Tabelle: ( ' . $jl_table . ' ) werden in die neue Struktur umgesetzt!"!</strong>' . '</span>';
			$my_text .= '<br />';

			$query = $db->createQuery();
			$query->select('p.name as importprojectname');
			$query->from($db->quoteName($jl_table, 'pt'));
			$query->join('INNER', '#__sportsmanagement_project AS p ON p.id = pt.project_id');
			$query->where($db->quoteName('p.id') . ' = :conversion1');
			$conversion1 = (int) $project_id;
			$query->bind(':conversion1', $conversion1, ParameterType::INTEGER);

			if ($season_id)
			{
				$query->where($db->quoteName('p.season_id') . ' = :conversion2');
			$conversion2 = (int) $season_id;
			$query->bind(':conversion2', $conversion2, ParameterType::INTEGER);
			}

			$db->setQuery($query);
			$importprojectname = $db->loadResult();

			$my_text .= '<span style="color:' . \sportsmanagementModeljoomleagueimports::$existingInDbColor . '"<strong>Daten aus dem Projekt: ( ' . htmlspecialchars((string) $importprojectname, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . ' ) werden in die neue Struktur umgesetzt!"!</strong>' . '</span>';
			$my_text .= '<br />';

			$query = $db->createQuery();
			$query->select('pt.*, p.season_id');
			$query->select('p.name as importprojectname');
			$query->from($db->quoteName($jl_table, 'pt'));
			$query->join('INNER', '#__sportsmanagement_project AS p ON p.id = pt.project_id');
			$query->where($db->quoteName('p.id') . ' = :conversion3');
			$conversion3 = (int) $project_id;
			$query->bind(':conversion3', $conversion3, ParameterType::INTEGER);

			if ($season_id)
			{
				$query->where($db->quoteName('p.season_id') . ' = :conversion4');
			$conversion4 = (int) $season_id;
			$query->bind(':conversion4', $conversion4, ParameterType::INTEGER);
			}

			$db->setQuery($query);

			$result = $db->loadObjectList();

			foreach ($result as $row)
			{
				$query = $db->createQuery();
				$query->select('id');

				$query->from('#__sportsmanagement_season_team_id');
				$query->where($db->quoteName('season_id') . ' = :conversion5');
			$conversion5 = (int) $row->season_id;
			$query->bind(':conversion5', $conversion5, ParameterType::INTEGER);
				$query->where($db->quoteName('team_id') . ' = :conversion6');
			$conversion6 = (int) $row->team_id;
			$query->bind(':conversion6', $conversion6, ParameterType::INTEGER);
				$db->setQuery($query);
				$new_id = $db->loadResult();

				if (!$new_id)
				{
					$temp            = new stdClass;
					$temp->season_id = $row->season_id;
					$temp->team_id   = $row->team_id;

					$result = $db->insertObject('#__sportsmanagement_season_team_id', $temp);
                    if (!$result) {
                        throw new \RuntimeException('Season team conversion failed.');
                    }

					if ($result)
					{
						$new_id = $db->insertid();
					}
				}

				$object          = new stdClass;
				$jsm_field_array = $jsm_fields[$jsm_table];

				foreach ($jl_fields[$jl_table] as $key2 => $value2)
				{
					if (array_key_exists($key2, $jsm_field_array))
					{
						$object->$key2 = $row->$key2;
					}
				}

				if ((int) $new_id <= 0) {
                    throw new \RuntimeException('Missing converted season team ID.');
                }
                /** Jetzt die neue team_id */
				$object->team_id = $new_id;
				$result2 = $db->insertObject($jsm_table, $object);

				if ($result2)
				{
					/** Alles in ordnung */
				}
				else
				{
					/** Eintrag schon vorhanden, ein update */
					$nativeTableDependencies = [
						SportsManagementTable::class => __DIR__ . '/../Table/SportsManagementTable.php',
						ProjectteamTable::class => __DIR__ . '/../Table/ProjectteamTable.php',
					];

					foreach ($nativeTableDependencies as $class => $file) {
						if (class_exists($class, false)) {
                            continue;
                        }

                        if (!is_file($file)) {
                            throw new \RuntimeException('SportsManagement administrator table dependency is missing: ' . basename($file), 500);
                        }

                        require_once $file;
					}

					if (!class_exists(ProjectteamTable::class)) {
						throw new \RuntimeException('SportsManagement native Projectteam table could not be loaded.', 500);
					}

					$tblProjectteam = new ProjectteamTable($db);
					$tblProjectteam->load($row->id);

					if (empty($tblProjectteam->team_id))
					{
						$tblProjectteam->team_id = $new_id;

						if (!$tblProjectteam->store()) {
                            throw new \RuntimeException('Project team update failed.');
                        }
					}
				}

				$my_text .= '<span style="color:' . \sportsmanagementModeljoomleagueimports::$storeSuccessColor . '"<strong>Projectteam: ( ' . $row->team_id . ' ) mit ( ' . $new_id . ' ) umgesetzt!</strong>' . '</span>';
				$my_text .= '<br />';
			}
			\sportsmanagementModeljoomleagueimports::$_success['Projectteam:'] = (\sportsmanagementModeljoomleagueimports::$_success['Projectteam:'] ?? '') . $my_text;
		}
		elseif (preg_match("/team_player/i", $jsm_table))
		{
			/** umsetzung der teamplayer */
			\sportsmanagementModeljoomleagueimports::$team_player[$project_id][0] = 0;
			$my_text = '';
			$my_text .= '<span style="color:' . \sportsmanagementModeljoomleagueimports::$storeInfo . '"<strong> ( ' . __METHOD__ . ' )  ( ' . __LINE__ . ' ) </strong>' . '</span>';
			$my_text .= '<br />';

			$my_text .= '<span style="color:' . \sportsmanagementModeljoomleagueimports::$existingInDbColor . '"<strong>Daten aus der Tabelle: ( ' . $jl_table . ' ) werden in die neue Struktur umgesetzt!"!</strong>' . '</span>';
			$my_text .= '<br />';

			$query = $db->createQuery();
			$query->select('p.name as importprojectname');
			$query->from('#__sportsmanagement_project AS p');
			$query->where($db->quoteName('p.id') . ' = :conversion7');
			$conversion7 = (int) $project_id;
			$query->bind(':conversion7', $conversion7, ParameterType::INTEGER);
			$db->setQuery($query);
			$importprojectname = $db->loadResult();

			$my_text .= '<span style="color:' . \sportsmanagementModeljoomleagueimports::$existingInDbColor . '"<strong>team_player Daten aus dem Projekt: ( ' . htmlspecialchars((string) $importprojectname, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . ' ) werden in die neue Struktur umgesetzt!"!</strong>' . '</span>';
			$my_text .= '<br />';

			$query = $db->createQuery();
			$query->select('tp.*,st.team_id,p.season_id');
			$query->select('pers.firstname,pers.lastname');
			$query->from($db->quoteName($jl_table, 'tp'));
			$query->join('INNER', '#__sportsmanagement_project_team AS pt ON pt.id = tp.projectteam_id');
			$query->join('INNER', '#__sportsmanagement_project AS p ON p.id = pt.project_id');
			$query->join('INNER', '#__sportsmanagement_season_team_id as st ON st.id = pt.team_id ');
			$query->join('INNER', '#__sportsmanagement_person as pers ON pers.id = tp.person_id ');

			$query->where($db->quoteName('p.id') . ' = :conversion8');
			$conversion8 = (int) $project_id;
			$query->bind(':conversion8', $conversion8, ParameterType::INTEGER);

			if ($season_id)
			{
				$query->where($db->quoteName('p.season_id') . ' = :conversion9');
			$conversion9 = (int) $season_id;
			$query->bind(':conversion9', $conversion9, ParameterType::INTEGER);
			}

			$db->setQuery($query);

			$result = $db->loadObjectList();

			foreach ($result as $row)
			{
				$query = $db->createQuery();
				$query->select('id');
				$query->from('#__sportsmanagement_season_person_id');
				$query->where($db->quoteName('person_id') . ' = :conversion10');
			$conversion10 = (int) $row->person_id;
			$query->bind(':conversion10', $conversion10, ParameterType::INTEGER);
				$query->where($db->quoteName('season_id') . ' = :conversion11');
			$conversion11 = (int) $row->season_id;
			$query->bind(':conversion11', $conversion11, ParameterType::INTEGER);
				$query->where($db->quoteName('team_id') . ' = :conversion12');
			$conversion12 = (int) $row->team_id;
			$query->bind(':conversion12', $conversion12, ParameterType::INTEGER);
				$query->where('persontype = 1');
				$db->setQuery($query);
				$new_id = $db->loadResult();

				if (!$new_id)
				{
					/** Als erstes wird der spieler der saison zugeordnet */
					$temp             = new stdClass;
					$temp->person_id  = $row->person_id;
					$temp->season_id  = $row->season_id;
					$temp->team_id    = $row->team_id;
					$temp->picture    = $row->picture;
					$temp->persontype = 1;
					if (!$db->insertObject('#__sportsmanagement_season_person_id', $temp)) {
                        throw new \RuntimeException('Season person conversion failed.');
                    }
                    $result = true;
				}

				/** Ist der spieler schon in der season team person tabelle ? */
				$query = $db->createQuery();
				$query->select('id');
				$query->from('#__sportsmanagement_season_team_person_id');
				$query->where($db->quoteName('person_id') . ' = :conversion13');
			$conversion13 = (int) $row->person_id;
			$query->bind(':conversion13', $conversion13, ParameterType::INTEGER);
				$query->where($db->quoteName('season_id') . ' = :conversion14');
			$conversion14 = (int) $row->season_id;
			$query->bind(':conversion14', $conversion14, ParameterType::INTEGER);
				$query->where($db->quoteName('team_id') . ' = :conversion15');
			$conversion15 = (int) $row->team_id;
			$query->bind(':conversion15', $conversion15, ParameterType::INTEGER);
                $query->where('persontype = 1');
				$db->setQuery($query);
				$new_id = $db->loadResult();

				if (!$new_id)
				{
					$temp                      = new stdClass;
					$temp->season_id           = $row->season_id;
					$temp->team_id             = $row->team_id;
					$temp->person_id           = $row->person_id;
					$temp->picture             = $row->picture;
					$temp->project_position_id = $row->project_position_id;
					$temp->persontype          = 1;
					$temp->active              = 1;
					$temp->published           = 1;
					if (!$db->insertObject('#__sportsmanagement_season_team_person_id', $temp)) {
                        throw new \RuntimeException('Season team person conversion failed.');
                    }
                    $result = true;

					if ($result)
					{
						$new_id = $db->insertid();
					}
					else
					{
					}

					$my_text .= '<span style="color:' . \sportsmanagementModeljoomleagueimports::$storeSuccessColor . '"<strong>Team PLayer: [' . htmlspecialchars((string) $row->firstname, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . ' - ' . htmlspecialchars((string) $row->lastname, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . ' ] ( ' . $row->person_id . ' ) mit ( ' . $new_id . ' ) umgesetzt!</strong>' . '</span>';
					$my_text .= '<br />';
				}
				else
				{
					$my_text .= '<span style="color:' . \sportsmanagementModeljoomleagueimports::$existingInDbColor . '"<strong>Team PLayer: [' . htmlspecialchars((string) $row->firstname, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . ' - ' . htmlspecialchars((string) $row->lastname, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . ' ] ( ' . $row->person_id . ' ) mit ( ' . $new_id . ' ) vorhanden!</strong>' . '</span>';
					$my_text .= '<br />';
				}

				if ((int) $new_id <= 0) {
                    throw new \RuntimeException('Missing converted person assignment.');
                }
                /** Kein update, sondern den datensatz aus der importierten tabelle löschen */
				$query = $db->createQuery();
				$legacyId = (int) $row->id;
                if ($legacyId <= 0 || (int) $new_id <= 0) {
                    throw new \RuntimeException('Invalid legacy or converted assignment ID.');
                }
                $conditions = $db->quoteName('id') . ' = :legacyId';

				$query->delete($db->quoteName($jsm_table));
				$query->where($conditions)->bind(':legacyId', $legacyId, ParameterType::INTEGER);
				$db->setQuery($query);
				$result_update = $db->execute();

				if (!$result_update) {
                    throw new \RuntimeException('Legacy assignment deletion failed.');
                }

				\sportsmanagementModeljoomleagueimports::$team_player[$project_id][$row->id] = $new_id;
			}
			\sportsmanagementModeljoomleagueimports::$_success['Team Player Projekt(' . $project_id . '):'] = (\sportsmanagementModeljoomleagueimports::$_success['Team Player Projekt(' . $project_id . '):'] ?? '') . $my_text;
		}
		elseif (preg_match("/team_staff/i", $jsm_table))
		{
			/**
			 * umsetzung der team mitarbeiter
			 */

			$my_text = '';
			$my_text .= '<span style="color:' . \sportsmanagementModeljoomleagueimports::$storeInfo . '"<strong> ( ' . __METHOD__ . ' )  ( ' . __LINE__ . ' ) </strong>' . '</span>';
			$my_text .= '<br />';

			\sportsmanagementModeljoomleagueimports::$team_staff[$project_id][0] = 0;

			$my_text .= '<span style="color:' . \sportsmanagementModeljoomleagueimports::$existingInDbColor . '"<strong>Daten aus der Tabelle: ( ' . $jl_table . ' ) werden in die neue Struktur umgesetzt!"!</strong>' . '</span>';
			$my_text .= '<br />';

			$query = $db->createQuery();
			$query->select('p.name as importprojectname');
			$query->from('#__sportsmanagement_project AS p');
			$query->where($db->quoteName('p.id') . ' = :conversion16');
			$conversion16 = (int) $project_id;
			$query->bind(':conversion16', $conversion16, ParameterType::INTEGER);
			$db->setQuery($query);
			$importprojectname = $db->loadResult();

			$my_text .= '<span style="color:' . \sportsmanagementModeljoomleagueimports::$existingInDbColor . '"<strong>team_player Daten aus dem Projekt: ( ' . htmlspecialchars((string) $importprojectname, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . ' ) werden in die neue Struktur umgesetzt!"!</strong>' . '</span>';
			$my_text .= '<br />';

			$query = $db->createQuery();
			$query->select('tp.*,st.team_id,p.season_id');
			$query->from($db->quoteName($jl_table, 'tp'));
			$query->select('pers.firstname,pers.lastname');
			$query->join('INNER', '#__sportsmanagement_project_team AS pt ON pt.id = tp.projectteam_id');
			$query->join('INNER', '#__sportsmanagement_project AS p ON p.id = pt.project_id');
			$query->join('INNER', '#__sportsmanagement_season_team_id as st ON st.id = pt.team_id ');
			$query->join('INNER', '#__sportsmanagement_person as pers ON pers.id = tp.person_id ');
			$query->where($db->quoteName('p.id') . ' = :conversion17');
			$conversion17 = (int) $project_id;
			$query->bind(':conversion17', $conversion17, ParameterType::INTEGER);

			if ($season_id)
			{
				$query->where($db->quoteName('p.season_id') . ' = :conversion18');
			$conversion18 = (int) $season_id;
			$query->bind(':conversion18', $conversion18, ParameterType::INTEGER);
			}

			$db->setQuery($query);

			$result = $db->loadObjectList();

			foreach ($result as $row)
			{
				$query = $db->createQuery();
				$query->select('id');
				$query->from('#__sportsmanagement_season_person_id');
				$query->where($db->quoteName('person_id') . ' = :conversion19');
			$conversion19 = (int) $row->person_id;
			$query->bind(':conversion19', $conversion19, ParameterType::INTEGER);
				$query->where($db->quoteName('season_id') . ' = :conversion20');
			$conversion20 = (int) $row->season_id;
			$query->bind(':conversion20', $conversion20, ParameterType::INTEGER);
				$query->where($db->quoteName('team_id') . ' = :conversion21');
			$conversion21 = (int) $row->team_id;
			$query->bind(':conversion21', $conversion21, ParameterType::INTEGER);
				$query->where('persontype = 2');
				$db->setQuery($query);
				$new_id = $db->loadResult();

				if (!$new_id)
				{
					/** Als erstes wird der spieler der saison zugeordnet */
					$temp             = new stdClass;
					$temp->person_id  = $row->person_id;
					$temp->season_id  = $row->season_id;
					$temp->team_id    = $row->team_id;
					$temp->picture    = $row->picture;
					$temp->persontype = 2;
					if (!$db->insertObject('#__sportsmanagement_season_person_id', $temp)) {
                        throw new \RuntimeException('Season person conversion failed.');
                    }
                    $result = true;
				}

				/** Ist der spieler schon in der season team person tabelle ? */
				$query = $db->createQuery();
				$query = $db->createQuery();
				$query->select('id');
				$query->from('#__sportsmanagement_season_team_person_id');
				$query->where($db->quoteName('person_id') . ' = :conversion22');
			$conversion22 = (int) $row->person_id;
			$query->bind(':conversion22', $conversion22, ParameterType::INTEGER);
				$query->where($db->quoteName('season_id') . ' = :conversion23');
			$conversion23 = (int) $row->season_id;
			$query->bind(':conversion23', $conversion23, ParameterType::INTEGER);
				$query->where($db->quoteName('team_id') . ' = :conversion24');
			$conversion24 = (int) $row->team_id;
			$query->bind(':conversion24', $conversion24, ParameterType::INTEGER);
                $query->where('persontype = 2');
				$db->setQuery($query);
				$new_id = $db->loadResult();

				if (!$new_id)
				{
					$temp                      = new stdClass;
					$temp->season_id           = $row->season_id;
					$temp->team_id             = $row->team_id;
					$temp->person_id           = $row->person_id;
					$temp->picture             = $row->picture;
					$temp->project_position_id = $row->project_position_id;
					$temp->persontype          = 2;
					$temp->active              = 1;
					$temp->published           = 1;
					if (!$db->insertObject('#__sportsmanagement_season_team_person_id', $temp)) {
                        throw new \RuntimeException('Season team person conversion failed.');
                    }
                    $result = true;

					if ($result)
					{
						$new_id = $db->insertid();
					}
					else
					{
					}

					$my_text .= '<span style="color:' . \sportsmanagementModeljoomleagueimports::$storeSuccessColor . '"<strong>Team Staff: [' . htmlspecialchars((string) $row->firstname, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . ' - ' . htmlspecialchars((string) $row->lastname, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . ' ] ( ' . $row->id . ' ) mit ( ' . $new_id . ' ) umgesetzt!</strong>' . '</span>';
					$my_text .= '<br />';
				}
				else
				{
					$my_text .= '<span style="color:' . \sportsmanagementModeljoomleagueimports::$existingInDbColor . '"<strong>Team Staff: [' . htmlspecialchars((string) $row->firstname, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . ' - ' . htmlspecialchars((string) $row->lastname, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . ' ] ( ' . $row->id . ' ) mit ( ' . $new_id . ' ) vorhanden!</strong>' . '</span>';
					$my_text .= '<br />';
				}

				$query = $db->createQuery();
				$legacyId = (int) $row->id;
                if ($legacyId <= 0 || (int) $new_id <= 0) {
                    throw new \RuntimeException('Invalid legacy or converted assignment ID.');
                }
                $conditions = $db->quoteName('id') . ' = :legacyId';

				$query->delete($db->quoteName($jsm_table));
				$query->where($conditions)->bind(':legacyId', $legacyId, ParameterType::INTEGER);
				$db->setQuery($query);
				$result_update = $db->execute();

				if (!$result_update) {
                    throw new \RuntimeException('Legacy assignment deletion failed.');
                }

				\sportsmanagementModeljoomleagueimports::$team_staff[$project_id][$row->id] = $new_id;
			}
			\sportsmanagementModeljoomleagueimports::$_success['Team Staff (' . $project_id . '):'] = (\sportsmanagementModeljoomleagueimports::$_success['Team Staff (' . $project_id . '):'] ?? '') . $my_text;
		}
		elseif (preg_match("/project_referee/i", $jsm_table))
		{
			/** projekt schiedsrichter */
			$my_text = '';
			$my_text .= '<span style="color:' . \sportsmanagementModeljoomleagueimports::$storeInfo . '"<strong> ( ' . __METHOD__ . ' )  ( ' . __LINE__ . ' ) </strong>' . '</span>';
			$my_text .= '<br />';

			\sportsmanagementModeljoomleagueimports::$project_referee[$project_id][0] = 0;

			$my_text .= '<span style="color:' . \sportsmanagementModeljoomleagueimports::$existingInDbColor . '"<strong>Daten aus der Tabelle: ( ' . $jsm_table . ' ) werden in die neue Struktur umgesetzt!"!</strong>' . '</span>';
			$my_text .= '<br />';

			$query = $db->createQuery();
			$query->select('p.name as importprojectname');
			$query->from('#__sportsmanagement_project AS p');
			$query->where($db->quoteName('p.id') . ' = :conversion25');
			$conversion25 = (int) $project_id;
			$query->bind(':conversion25', $conversion25, ParameterType::INTEGER);
			$db->setQuery($query);
			$importprojectname = $db->loadResult();

			$my_text .= '<span style="color:' . \sportsmanagementModeljoomleagueimports::$existingInDbColor . '"<strong>team_player Daten aus dem Projekt: ( ' . htmlspecialchars((string) $importprojectname, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . ' ) werden in die neue Struktur umgesetzt!"!</strong>' . '</span>';
			$my_text .= '<br />';

			$query = $db->createQuery();
			$query->select('tp.*,p.season_id');
			$query->select('pers.firstname,pers.lastname');
			$query->from($db->quoteName($jl_table, 'tp'));
			$query->join('INNER', '#__sportsmanagement_project AS p ON p.id = tp.project_id');
			$query->join('INNER', '#__sportsmanagement_person as pers ON pers.id = tp.person_id ');
			$query->where($db->quoteName('p.id') . ' = :conversion26');
			$conversion26 = (int) $project_id;
			$query->bind(':conversion26', $conversion26, ParameterType::INTEGER);

			if ($season_id)
			{
				$query->where($db->quoteName('p.season_id') . ' = :conversion27');
			$conversion27 = (int) $season_id;
			$query->bind(':conversion27', $conversion27, ParameterType::INTEGER);
			}

			$db->setQuery($query);
			$result = $db->loadObjectList();

			foreach ($result as $row)
			{
				$query = $db->createQuery();
				$query->select('id');
				$query->from('#__sportsmanagement_season_person_id');
				$query->where($db->quoteName('person_id') . ' = :conversion28');
			$conversion28 = (int) $row->person_id;
			$query->bind(':conversion28', $conversion28, ParameterType::INTEGER);
				$query->where($db->quoteName('season_id') . ' = :conversion29');
			$conversion29 = (int) $row->season_id;
			$query->bind(':conversion29', $conversion29, ParameterType::INTEGER);
				$query->where('team_id = 0');
				$query->where('persontype = 3');
				$db->setQuery($query);
				$new_id = $db->loadResult();

				if (!$new_id)
				{
					/** Als erstes wird der spieler der saison zugeordnet */
					$temp             = new stdClass;
					$temp->person_id  = $row->person_id;
					$temp->season_id  = $row->season_id;
					$temp->team_id    = 0;
					$temp->picture    = $row->picture;
					$temp->persontype = 3;
					$temp->published  = 1;
					if (!$db->insertObject('#__sportsmanagement_season_person_id', $temp)) {
                        throw new \RuntimeException('Season person conversion failed.');
                    }
                    $new_id = $db->insertid();
                }
                if ((int) $new_id <= 0) {
                    throw new \RuntimeException('Missing converted referee assignment.');
                }
                $my_text .= '<br />Project Referee: ' . (int) $row->person_id . ' -> ' . (int) $new_id . '<br />';

				\sportsmanagementModeljoomleagueimports::$project_referee[$project_id][$row->person_id] = $new_id;
			}
			\sportsmanagementModeljoomleagueimports::$_success['Project Referee neue Struktur (' . $project_id . '):'] = (\sportsmanagementModeljoomleagueimports::$_success['Project Referee neue Struktur (' . $project_id . '):'] ?? '') . $my_text;
		}

            $db->transactionCommit(true);
        } catch (\Throwable $error) {
            [
                \sportsmanagementModeljoomleagueimports::$_success,
                \sportsmanagementModeljoomleagueimports::$team_player,
                \sportsmanagementModeljoomleagueimports::$team_staff,
                \sportsmanagementModeljoomleagueimports::$project_referee,
            ] = $snapshot;
            $db->transactionRollback(true);
            throw $error;
        }
    }
}
