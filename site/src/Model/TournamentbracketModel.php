<?php
/**
 * Native Joomla 5/6 tournament-bracket model.
 *
 * @version    5.6.0
 * @author     diddipoeler, stony, svdoldie und donclumsy (diddipoeler@gmx.de)
 * @copyright  Copyright: © 2013-2023 Fussball in Europa http://fussballineuropa.de/ All rights reserved.
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Site\Model;

\defined('_JEXEC') or die;

use Joomla\CMS\MVC\Factory\MVCFactoryInterface;
use Joomla\CMS\Uri\Uri;
use Joomla\Database\ParameterType;
use Throwable;

if (!class_exists(SportsManagementProjectModel::class)) {
    require_once __DIR__ . '/SportsManagementProjectModel.php';
}

if (!class_exists(TournamentbracketResultNormalizer::class)) {
    require_once __DIR__ . '/TournamentbracketResultNormalizer.php';
}

/**
 * Native Joomla 5/6 tournament-bracket model.
 *
 * The historic bracket ordering and double-leg aggregation are preserved, but
 * database access now runs entirely through SportsManagementModel.
 */
final class TournamentbracketModel extends SportsManagementProjectModel
{
    private TournamentbracketResultNormalizer $resultNormalizer;

    /**
     * Initialise the native tournament bracket model and create the result normalizer used to interpret match scores.
     * @param array $config Model configuration.
     * @param MVCFactoryInterface|null $factory Optional Joomla MVC factory.
     */
    public function __construct($config = [], ?MVCFactoryInterface $factory = null)
    {
        parent::__construct($config, $factory);
        $this->resultNormalizer = new TournamentbracketResultNormalizer();
    }

    /**
     * Assemble the historical tournament bracket payload from tournament rounds and published matches. Track participants through rounds, combine single or multiple match results, fill result placeholders and return the team, score, round and detailed-result strings used by the bracket layout.
     * @param mixed $project_id Tournament project identifier.
     * @return array<string,mixed> Legacy bracket presentation payload.
     */
    public function gettournamentbracket($project_id = 0): array
    {
        $projectId = max(0, (int) $project_id);
        $country = $this->getProjectCountry($projectId);
        $rounds = $this->getTournamentRounds($projectId);

        $start = 0;
        $selectFirstRound = true;
        $results = [];
        $roundTeams = [];
        $roundNames = [];
        $detailResults = [];
        $finalTeams = [];
        $detailIndex = 0;
        $doubleRound = false;

        foreach ($rounds as $roundIndex => $round) {
            $matches = $this->getRoundMatches((int) $round->id);

            if ($matches !== [] && $selectFirstRound) {
                $start = $roundIndex + 1;

                // Group first-round legs by their unordered participant pair.
                // Keep the first encounter's orientation and stable result index.
                $pairIndexes = [];
                foreach ($matches as $match) {
                    $homeId = (int) ($match->projectteam1_id ?? 0);
                    $awayId = (int) ($match->projectteam2_id ?? 0);
                    $pairKey = min($homeId, $awayId) . ':' . max($homeId, $awayId);

                    if (!array_key_exists($pairKey, $pairIndexes)) {
                        $pairIndexes[$pairKey] = count($pairIndexes);
                        $roundTeams[$roundIndex][] = $homeId;
                        $roundTeams[$roundIndex][] = $awayId;
                        $results[$roundIndex][] = $this->resultPlaceholder($homeId, $awayId, (string) $round->name);

                        if (count($rounds) === 1) {
                            $finalTeams[] = $this->buildTeamPair(
                                $this->getTeamInfo($homeId, $country),
                                $awayId > 0 ? $this->getTeamInfo($awayId, $country) : null
                            );
                        }
                    }

                    $detailIndex = $pairIndexes[$pairKey];
                    $normalised = $this->resultNormalizer->normalise($match);
                    $detailResults[$roundIndex][$detailIndex][$homeId][] = $normalised['home'];
                    $detailResults[$roundIndex][$detailIndex][$awayId][] = $normalised['away'];
                }

                $selectFirstRound = false;
            }

            $roundNames[] = json_encode((string) $round->name, JSON_INVALID_UTF8_SUBSTITUTE | JSON_HEX_TAG) ?: '""';
        }

        for ($roundIndex = $start; $roundIndex < count($rounds); $roundIndex++) {
            $previousRoundIndex = $roundIndex - 1;
            $detailIndex = 0;

            foreach (($roundTeams[$previousRoundIndex] ?? []) as $startTeamId) {
                $startTeamId = (int) $startTeamId;
                $singleMatches = $this->getMatchesForTeam((int) $rounds[$roundIndex]->id, $startTeamId);
                $doubleRound = count($singleMatches) > 1;
                $selectedHome = 0;
                $selectedAway = 0;
                $lastMatch = null;

                foreach ($singleMatches as $match) {
                    $lastMatch = $match;
                    $homeId = (int) ($match->projectteam1_id ?? 0);
                    $awayId = (int) ($match->projectteam2_id ?? 0);
                    $normalised = $this->resultNormalizer->normalise($match);

                    $detailResults[$roundIndex][$detailIndex][$homeId][] = $normalised['home'];
                    $detailResults[$roundIndex][$detailIndex][$awayId][] = $normalised['away'];

                    if (!$doubleRound) {
                        $roundTeams[$roundIndex][] = $homeId;
                        $roundTeams[$roundIndex][] = $awayId;
                        $results[$roundIndex][] = $this->resultPlaceholder(
                            $homeId,
                            $awayId,
                            (string) $rounds[$roundIndex]->name
                        );
                    }

                    $selectedHome = $homeId;
                    $selectedAway = $awayId;
                }

                if ($singleMatches === []) {
                    $results[$roundIndex][] = '[null,null]';
                    $roundTeams[$roundIndex][] = $startTeamId;
                    $roundTeams[$roundIndex][] = null;
                    $selectedHome = $startTeamId;
                    $selectedAway = 0;
                }

                if ($roundIndex === count($rounds) - 1) {
                    $homeTeam = $this->getTeamInfo($selectedHome, $country);
                    $awayTeam = $this->getTeamInfo($selectedAway, $country);
                    $finalTeams[] = $this->buildTeamPair($homeTeam, $selectedAway > 0 ? $awayTeam : null);
                }

                if ($doubleRound && $lastMatch !== null) {
                    $homeId = (int) ($lastMatch->projectteam1_id ?? 0);
                    $awayId = (int) ($lastMatch->projectteam2_id ?? 0);
                    $roundName = (string) $rounds[$roundIndex]->name;

                    if ($selectedHome === $startTeamId) {
                        $results[$roundIndex][] = $this->resultPlaceholder($homeId, $awayId, $roundName);
                        $roundTeams[$roundIndex][] = $selectedHome;
                        $roundTeams[$roundIndex][] = $selectedAway;
                    }

                    if ($selectedAway === $startTeamId) {
                        $results[$roundIndex][] = $this->resultPlaceholder($awayId, $homeId, $roundName);
                        $roundTeams[$roundIndex][] = $selectedHome;
                        $roundTeams[$roundIndex][] = $selectedAway;
                    }
                }

                $detailIndex++;
            }
        }

        krsort($detailResults);
        krsort($results);

        foreach ($detailResults as $roundIndex => $roundDetail) {
            foreach ($roundDetail as $resultIndex => $teamResults) {
                if (!isset($results[$roundIndex][$resultIndex])) {
                    continue;
                }

                // Match complete placeholder tokens, not prefixes (e.g. 1/10).
                // Encode text as JSON so annotated scores cannot break the payload.
                $results[$roundIndex][$resultIndex] = preg_replace_callback(
                    '/@@JSM_(result|teil)_([0-9]+)@@/',
                    function (array $token) use ($teamResults): string {
                        $values = $teamResults[(int) $token[2]] ?? [];
                        if ($token[1] === 'result') {
                            return json_encode($this->sumResultValues($values)) ?: 'null';
                        }
                        $partial = implode(' ', array_filter($values, static fn ($value) => $value !== null && $value !== ''));
                        $encoded = json_encode($partial, JSON_INVALID_UTF8_SUBSTITUTE | JSON_HEX_TAG);
                        return $encoded === false ? '' : substr($encoded, 1, -1);
                    },
                    $results[$roundIndex][$resultIndex]
                );
            }
        }

        $resultRows = [];
        $shootoutRows = [];

        foreach ($results as $roundResult) {
            $resultRows[] = '[' . implode(',', $roundResult) . ']';
            $shootoutRows[] = implode('#', $roundResult);
        }

        krsort($roundNames);

        return [
            'elfmeter' => [implode('#', $shootoutRows)],
            'teams' => '[' . implode(',', $finalTeams) . ']',
            'results' => '[' . implode(',', $resultRows) . ']',
            'runden' => '[' . implode(',', $roundNames) . ']',
        ];
    }

    /**
     * Retrieve the country of the league associated with the selected project, returning an empty string for an invalid project or a failed result query.
     * @param int $projectId Project identifier.
     * @return string League country code or empty string.
     */
    private function getProjectCountry(int $projectId): string
    {
        if ($projectId <= 0) {
            return '';
        }

        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select($db->quoteName('l.country'))
            ->from($db->quoteName('#__sportsmanagement_project', 'p'))
            ->join('INNER', $db->quoteName('#__sportsmanagement_league', 'l') . ' ON ' . $db->quoteName('p.league_id') . ' = ' . $db->quoteName('l.id'))
            ->where($db->quoteName('p.id') . ' = :projectId')
            ->bind(':projectId', $projectId, ParameterType::INTEGER);

        try {
            $db->setQuery($query, 0, 1);
            return (string) ($db->loadResult() ?? '');
        } catch (Throwable) {
            return '';
        }
    }

    /**
     * Load the selected project's rounds marked as tournament rounds in descending round-code order.
     * @param int $projectId Project identifier.
     * @return array<int,object> Tournament rounds or an empty list on query failure.
     */
    private function getTournamentRounds(int $projectId): array
    {
        if ($projectId <= 0) {
            return [];
        }

        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select('*')
            ->from($db->quoteName('#__sportsmanagement_round'))
            ->where($db->quoteName('project_id') . ' = :projectId')
            ->where($db->quoteName('tournement') . ' = 1')
            ->bind(':projectId', $projectId, ParameterType::INTEGER)
            ->order($db->quoteName('roundcode') . ' DESC');

        try {
            $db->setQuery($query);
            return $db->loadObjectList() ?: [];
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * Load published matches belonging to a given tournament round.
     * @param int $roundId Round identifier.
     * @return array<int,object> Published matches or an empty list.
     */
    private function getRoundMatches(int $roundId): array
    {
        if ($roundId <= 0) {
            return [];
        }

        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select('*')
            ->from($db->quoteName('#__sportsmanagement_match'))
            ->where($db->quoteName('round_id') . ' = :roundId')
            ->where($db->quoteName('published') . ' = 1')
            ->bind(':roundId', $roundId, ParameterType::INTEGER)
            ->order($db->quoteName('match_date') . ' ASC, ' . $db->quoteName('id') . ' ASC');

        try {
            $db->setQuery($query);
            return $db->loadObjectList() ?: [];
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * Load the published matches in a given round in which the selected project team participates as either home or away team.
     * @param int $roundId Round identifier.
     * @param int $projectTeamId Project-team identifier.
     * @return array<int,object> Matching games or an empty list.
     */
    private function getMatchesForTeam(int $roundId, int $projectTeamId): array
    {
        if ($roundId <= 0 || $projectTeamId <= 0) {
            return [];
        }

        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select('*')
            ->from($db->quoteName('#__sportsmanagement_match'))
            ->where($db->quoteName('round_id') . ' = :roundId')
            ->where($db->quoteName('published') . ' = 1')
            ->where('(' . $db->quoteName('projectteam1_id') . ' = :homeProjectTeamId'
                . ' OR ' . $db->quoteName('projectteam2_id') . ' = :awayProjectTeamId)')
            ->bind(':roundId', $roundId, ParameterType::INTEGER)
            ->bind(':homeProjectTeamId', $projectTeamId, ParameterType::INTEGER)
            ->bind(':awayProjectTeamId', $projectTeamId, ParameterType::INTEGER)
            ->order($db->quoteName('match_date') . ' ASC, ' . $db->quoteName('id') . ' ASC');

        try {
            $db->setQuery($query);
            return $db->loadObjectList() ?: [];
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * Resolve a project team's name, club logo and country through its seasonal team relation. Return the historical bye label and placeholder logo for an invalid identifier, absent record or failed result query.
     * @param int $projectTeamId Project-team identifier.
     * @param string $fallbackCountry Country used by the placeholder team.
     * @return object Team display information.
     */
    private function getTeamInfo(int $projectTeamId, string $fallbackCountry): object
    {
        $fallback = (object) [
            'country' => $fallbackCountry,
            'logo_big' => 'images/com_sportsmanagement/database/clubs/large/placeholder_wappen_150.png',
            'name' => 'FREI',
        ];

        if ($projectTeamId <= 0) {
            return $fallback;
        }

        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select([
                "COALESCE(NULLIF(TRIM(st.season_teamname), ''), t.name) AS name",
                $db->quoteName('c.logo_big'),
                $db->quoteName('c.country'),
            ])
            ->from($db->quoteName('#__sportsmanagement_team', 't'))
            ->join('LEFT', $db->quoteName('#__sportsmanagement_season_team_id', 'st') . ' ON ' . $db->quoteName('t.id') . ' = ' . $db->quoteName('st.team_id'))
            ->join('LEFT', $db->quoteName('#__sportsmanagement_project_team', 'pt') . ' ON ' . $db->quoteName('pt.team_id') . ' = ' . $db->quoteName('st.id'))
            ->join('LEFT', $db->quoteName('#__sportsmanagement_club', 'c') . ' ON ' . $db->quoteName('c.id') . ' = ' . $db->quoteName('t.club_id'))
            ->where($db->quoteName('pt.id') . ' = :projectTeamId')
            ->bind(':projectTeamId', $projectTeamId, ParameterType::INTEGER);

        try {
            $db->setQuery($query, 0, 1);
            return $db->loadObject() ?: $fallback;
        } catch (Throwable) {
            return $fallback;
        }
    }


    /**
     * Aggregate numeric results and leading numeric portions of annotated score strings, ignoring unrecognised values. Return an integer when the total has no fractional part.
     * @param array $values Normalised or annotated match scores.
     * @return int|float|null Aggregate result, or null when no numeric score exists.
     */
    private function sumResultValues(array $values): int|float|null
    {
        $sum = 0.0;
        $hasScore = false;

        foreach ($values as $value) {
            if (is_int($value) || is_float($value)) {
                $hasScore = true;
                $sum += $value;
                continue;
            }

            if (is_numeric($value)) {
                $hasScore = true;
                $sum += (float) $value;
                continue;
            }

            if (is_string($value) && preg_match('/^\\s*([+-]?(?:\\d+(?:\\.\\d*)?|\\.\\d+))/', $value, $match)) {
                $hasScore = true;
                $sum += (float) $match[1];
            }
        }

        if (!$hasScore || !is_finite($sum)) {
            return null;
        }
        return floor($sum) === $sum && $sum < PHP_INT_MAX && $sum >= PHP_INT_MIN ? (int) $sum : $sum;
    }

    /**
     * Construct the historical bracket result template containing home and away team identifiers, round name and placeholders for aggregate and partial scores.
     * @param int $homeId Home project-team identifier.
     * @param int $awayId Away project-team identifier.
     * @param string $roundName Tournament round name.
     * @return string Result template.
     */
    private function resultPlaceholder(int $homeId, int $awayId, string $roundName): string
    {
        $encodedRound = json_encode($roundName, JSON_INVALID_UTF8_SUBSTITUTE | JSON_HEX_TAG) ?: '""';
        return '[@@JSM_result_' . $homeId . '@@,@@JSM_result_' . $awayId . '@@,' . $encodedRound
            . ',"@@JSM_teil_' . $homeId . '@@ - @@JSM_teil_' . $awayId . '@@"]';
    }

    /**
     * Construct a legacy bracket pair from the formatted home and away team labels, representing a missing opponent with null.
     * @param object $homeTeam Home team display record.
     * @param object|null $awayTeam Optional opponent display record.
     * @return string Legacy team pair representation.
     */
    private function buildTeamPair(object $homeTeam, ?object $awayTeam): string
    {
        return json_encode([
            $this->buildTeamLabel($homeTeam),
            $awayTeam === null ? null : $this->buildTeamLabel($awayTeam),
        ], JSON_INVALID_UTF8_SUBSTITUTE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?: '[null,null]';
    }

    /**
     * Build the team label used by the historical bracket script from the converted country flag code, club logo and team name, with fallback values for missing logo or name.
     * @param object $team Team display information.
     * @return string Team label with image markup.
     */
    private function buildTeamLabel(object $team): string
    {
        $country = (string) ($team->country ?? '');
        $flag = strtolower((string) \JSMCountries::convertIso3to2($country));
        $logo = (string) ($team->logo_big ?? 'images/com_sportsmanagement/database/clubs/large/placeholder_wappen_150.png');
        $name = (string) ($team->name ?? 'FREI');

        $escape = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $flag = preg_match('/^[a-z]{2}$/D', $flag) ? $flag : '';
        $flagUrl = Uri::base() . 'images/com_sportsmanagement/database/flags/' . $flag;
        $logoUrl = Uri::base() . ltrim($logo, '/');

        return '<img src="' . $escape($flagUrl) . '" width="16" alt=""> <img src="'
            . $escape($logoUrl) . '" width="16" alt=""> ' . $escape($name);
    }
}
