<?php
/**
 * Batched Joomla 5/6 presentation data for the team-plan view.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Site\Model;

\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Site\Service\MatchPresentationReader;
use Joomla\CMS\MVC\Factory\MVCFactoryInterface;
use Joomla\Database\ParameterType;
use Throwable;

/**
 * Batched Joomla 5/6 presentation data for the team-plan view.
 */
final class TeamplanViewDataModel extends SportsManagementProjectModel
{
    /**
     * Initialise the Joomla 5/6 team-plan presentation reader.
     *
     * Delegate the MVC factory and configuration to the project-bound
     * base model so database selection and current project context are
     * resolved consistently for view-data queries.
     *
     * @param array $config Joomla MVC model configuration.
     * @param MVCFactoryInterface|null $factory Optional Joomla MVC factory.
     * @return void
     */
    public function __construct($config = [], ?MVCFactoryInterface $factory = null)
    {
        parent::__construct($config, $factory);
    }

    /**
     * Load ordered referee assignments for distinct matches in the selected project.
     * @param array<int, int> $matchIds Match identifiers from the view.
     * @param bool $teamsAsReferees Whether teams rather than persons act as referees.
     * @return array<int, array<int, object>> Assignments indexed by match identifier.
     */
    public function getMatchReferees(array $matchIds, bool $teamsAsReferees): array
    {
        $projectId = $this->getProjectId();
        if ($projectId <= 0) {
            return [];
        }

        $ids = [];
        foreach ($matchIds as $value) {
            $id = MatchPresentationReader::id($value);
            if ($id > 0) {
                $ids[$id] = $id;
            }
        }

        if ($ids === []) {
            return [];
        }

        $db = $this->getDatabase();
        $query = $db->createQuery();

        if ($teamsAsReferees) {
            $query
                ->select([
                    $db->quoteName('mr.match_id'),
                    $db->quoteName('mr.project_referee_id', 'value'),
                    $db->quoteName('t.name', 'referee_name'),
                    $db->quoteName('pos.name', 'position_name'),
                    $db->quoteName('pos.ordering'),
                    $db->quoteName('mr.ordering', 'match_referee_ordering'),
                ])
                ->from($db->quoteName('#__sportsmanagement_match_referee', 'mr'))
                ->join(
                    'LEFT',
                    $db->quoteName('#__sportsmanagement_project_team', 'pt')
                    . ' ON ' . $db->quoteName('pt.id') . ' = ' . $db->quoteName('mr.project_referee_id')
                )
                ->join(
                    'LEFT',
                    $db->quoteName('#__sportsmanagement_season_team_id', 'st')
                    . ' ON ' . $db->quoteName('st.id') . ' = ' . $db->quoteName('pt.team_id')
                )
                ->join(
                    'LEFT',
                    $db->quoteName('#__sportsmanagement_team', 't')
                    . ' ON ' . $db->quoteName('t.id') . ' = ' . $db->quoteName('st.team_id')
                )
                ->join(
                    'LEFT',
                    $db->quoteName('#__sportsmanagement_project_position', 'ppos')
                    . ' ON ' . $db->quoteName('ppos.id') . ' = ' . $db->quoteName('mr.project_position_id')
                )
                ->join(
                    'LEFT',
                    $db->quoteName('#__sportsmanagement_position', 'pos')
                    . ' ON ' . $db->quoteName('pos.id') . ' = ' . $db->quoteName('ppos.position_id')
                );
        } else {
            $query
                ->select([
                    $db->quoteName('link.match_id'),
                    $db->quoteName('ref.firstname', 'referee_firstname'),
                    $db->quoteName('ref.lastname', 'referee_lastname'),
                    $db->quoteName('ref.id', 'referee_id'),
                    $db->quoteName('ref.nickname', 'referee_nickname'),
                    "CONCAT_WS(':', ref.id, ref.alias) AS referee_slug",
                    $db->quoteName('ppos.position_id'),
                    $db->quoteName('pos.name', 'referee_position_name'),
                    $db->quoteName('pos.ordering'),
                    $db->quoteName('link.ordering', 'match_referee_ordering'),
                ])
                ->from($db->quoteName('#__sportsmanagement_match_referee', 'link'))
                ->join(
                    'LEFT',
                    $db->quoteName('#__sportsmanagement_project_referee', 'pref')
                    . ' ON ' . $db->quoteName('pref.id') . ' = ' . $db->quoteName('link.project_referee_id')
                )
                ->join(
                    'LEFT',
                    $db->quoteName('#__sportsmanagement_season_person_id', 'sp')
                    . ' ON ' . $db->quoteName('sp.id') . ' = ' . $db->quoteName('pref.person_id')
                )
                ->join(
                    'LEFT',
                    $db->quoteName('#__sportsmanagement_person', 'ref')
                    . ' ON ' . $db->quoteName('ref.id') . ' = ' . $db->quoteName('sp.person_id')
                )
                ->join(
                    'LEFT',
                    $db->quoteName('#__sportsmanagement_project_position', 'ppos')
                    . ' ON ' . $db->quoteName('ppos.id') . ' = ' . $db->quoteName('link.project_position_id')
                )
                ->join(
                    'LEFT',
                    $db->quoteName('#__sportsmanagement_position', 'pos')
                    . ' ON ' . $db->quoteName('pos.id') . ' = ' . $db->quoteName('ppos.position_id')
                )
                ->where('COALESCE(' . $db->quoteName('ref.published') . ', 1) = 1');
        }

        $matchAlias = $teamsAsReferees ? 'mr' : 'link';
        $query
            ->join(
                'INNER',
                $db->quoteName('#__sportsmanagement_match', 'm')
                . ' ON ' . $db->quoteName('m.id') . ' = ' . $db->quoteName($matchAlias . '.match_id')
            )
            // Die Spieltabelle hat kein project_id, das Projekt steht an der Runde.
            ->join(
                'INNER',
                $db->quoteName('#__sportsmanagement_round', 'r')
                . ' ON ' . $db->quoteName('r.id') . ' = ' . $db->quoteName('m.round_id')
            )
            ->where($db->quoteName('r.project_id') . ' = :refereeProjectId')
            ->bind(':refereeProjectId', $projectId, ParameterType::INTEGER)
            ->whereIn(
                $db->quoteName($teamsAsReferees ? 'mr.match_id' : 'link.match_id'),
                array_values($ids),
                ParameterType::INTEGER
            )
            ->order([
                $db->quoteName($teamsAsReferees ? 'mr.match_id' : 'link.match_id') . ' ASC',
                $db->quoteName('pos.ordering') . ' ASC',
                $db->quoteName($teamsAsReferees ? 'mr.ordering' : 'link.ordering') . ' ASC',
            ]);

        try {
            $db->setQuery($query);
            $rows = $db->loadObjectList() ?: [];
        } catch (Throwable) {
            return [];
        }

        $result = [];
        foreach ($rows as $row) {
            $matchId = (int) ($row->match_id ?? 0);
            if (isset($ids[$matchId])) {
                $result[$matchId][] = $row;
            }
        }

        return $result;
    }
}
