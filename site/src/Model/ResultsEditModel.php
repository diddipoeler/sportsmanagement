<?php
/**
 * Native Joomla 5/6 write model for the compact results edit form.
 *
 * @version    5.6.0
 * @author     diddipoeler, stony, svdoldie und donclumsy (diddipoeler@gmx.de)
 * @copyright  Copyright: © 2013-2023 Fussball in Europa http://fussballineuropa.de/ All rights reserved.
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Site\Model;

\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Site\Service\SiteModelFactory;
use Diddipoeler\Component\SportsManagement\Administrator\Helper\SportsManagementDateHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Log\Log;
use Joomla\CMS\MVC\Factory\MVCFactoryInterface;
use Joomla\Database\ParameterType;
use Throwable;

/**
 * Joomla 5/6 write model for the compact results edit form.
 */
final class ResultsEditModel extends SportsManagementModel
{
    /**
     * Initialise the frontend results edit model.
     * @param array $config Joomla model configuration.
     * @param MVCFactoryInterface|null $factory Optional MVC factory.
     */
    public function __construct($config = [], ?MVCFactoryInterface $factory = null)
    {
        parent::__construct($config, $factory);
    }

    /**
     * Save compact match results only when selected IDs pass access checks.
     * Rejects oversized direct-model selections and preflights all edited
     * scalar/split fields before any match is written, preventing corrupted
     * PHP 8 form inputs from causing partial match updates or type warnings.
     * @param array $post Submitted result form data.
     * @param array $matchIds Selected match IDs.
     * @return bool Whether all selected match changes succeeded.
     */
    public function saveShort(array $post = [], array $matchIds = []): bool
    {
        $app = $this->siteApplication();
        $input = $app->getInput();

        if (!$post) {
            $post = $input->post->getArray();
        }

        if (!$matchIds) {
            $matchIds = (array) $input->post->get('cid', [], 'array');
        }

        // The model can be invoked without the controller's 500-match guard.
        // Bound the direct write API as well, before creating any queries.
        if (count($matchIds) > 500) {
            return false;
        }

        $validIds = [];

        foreach ($matchIds as $rawId) {
            if (!is_int($rawId) && (!is_string($rawId) || preg_match('/^[1-9][0-9]*$/D', $rawId) !== 1)) {
                return false;
            }

            $matchId = filter_var($rawId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

            if ($matchId === false) {
                return false;
            }

            $validIds[$matchId] = $matchId;
        }

        $matchIds = array_values($validIds);

        if (!$matchIds) {
            return true;
        }

        $access = SiteModelFactory::create($app, ResultsAccessModel::class, $this->selectedDatabaseMode());
        $access->useWriterDatabase($this->getDatabase());
        $access->setProjectId($input->getInt('p', 0));

        if (!$access->canEditMatches($matchIds)) {
            return false;
        }

        // Validate every selected match before the first database write.
        // An invalid nested POST value must never partially update earlier
        // matches, cast an array to a string or reach Joomla's updateObject().
        foreach ($matchIds as $matchId) {
            if (!self::hasValidMatchFields($post, $matchId)) {
                $app->enqueueMessage(Text::_('JERROR_AN_ERROR_HAS_OCCURRED'), 'error');

                return false;
            }
        }

        if (!class_exists(SportsManagementDateHelper::class)) {
            require_once JPATH_ADMINISTRATOR
                . '/components/com_sportsmanagement/src/Helper/SportsManagementDateHelper.php';
        }

        $db = $this->getDatabase();
        $success = true;

        foreach ($matchIds as $matchId) {
            // Never trust a hidden POST flag to select the scoring algorithm:
            // each match inherits this rule from its persisted project.
            try {
                $useLegs = $this->matchUsesLegs($matchId);
            } catch (Throwable $e) {
                // If the persisted scoring rules cannot be read, reject this
                // write rather than treating a leg-based match as a normal one.
                Log::add(__METHOD__ . ' (match ' . $matchId . '): ' . $e->getMessage(), Log::ERROR, 'jsmerror');
                $app->enqueueMessage(Text::_('JERROR_AN_ERROR_HAS_OCCURRED'), 'error');
                $success = false;
                continue;
            }
            $currentDate = $this->getCurrentMatchDate($matchId);
            $record = (object) ['id' => $matchId];

            $matchDateKey = 'match_date' . $matchId;
            $matchTimeKey = 'match_time' . $matchId;
            $submittedDate = trim((string) ($post[$matchDateKey] ?? ''));
            $submittedTime = trim((string) ($post[$matchTimeKey] ?? ''));

            if ($submittedDate !== '' || $submittedTime !== '') {
                if ($submittedDate === '' && $currentDate !== '') {
                    $submittedDate = substr($currentDate, 0, 10);
                }
                if ($submittedTime === '') {
                    $submittedTime = strlen($currentDate) >= 16
                        ? substr($currentDate, 11, 5)
                        : '00:00';
                }

                $sqlDate = SportsManagementDateHelper::toSqlDate($submittedDate);
                if ($sqlDate !== null && $sqlDate !== '') {
                    $record->match_date = $sqlDate . ' ' . $this->normaliseTime($submittedTime) . ':00';

                    if ($currentDate !== '' && $record->match_date !== $currentDate) {
                        $app->enqueueMessage(
                            Text::_('COM_SPORTSMANAGEMENT_ADMIN_MATCHES_ADMIN_CHANGE'),
                            'notice'
                        );
                    }
                }
            }

            $this->assignIfPresent($record, $post, 'match_number', $matchId);
            $this->assignIntIfPresent($record, $post, 'result_type', $matchId);
            $this->assignIntIfPresent($record, $post, 'match_result_type', $matchId);
            $this->assignIntIfPresent($record, $post, 'crowd', $matchId);

            // This is a results editor, not the match assignment editor. Never
            // accept injected round, division, team or content ownership fields.
            foreach ([
                'team1_single_matchpoint',
                'team2_single_matchpoint',
                'team1_single_sets',
                'team2_single_sets',
                'team1_single_games',
                'team2_single_games',
            ] as $field) {
                $this->assignIfPresent($record, $post, $field, $matchId);
            }

            $homeSplitsKey = 'team1_result_split' . $matchId;
            $awaySplitsKey = 'team2_result_split' . $matchId;
            $splitsSubmitted = array_key_exists($homeSplitsKey, $post) || array_key_exists($awaySplitsKey, $post);
            $homeSplits = $this->normaliseSplitValues($post[$homeSplitsKey] ?? []);
            $awaySplits = $this->normaliseSplitValues($post[$awaySplitsKey] ?? []);

            if ($useLegs && $splitsSubmitted) {
                // Only recalculate when the client actually submitted leg
                // scores. An unrelated update must not zero an existing result.
                $record->team1_result = 0;
                $record->team2_result = 0;

                $partCount = max(count($homeSplits), count($awaySplits));
                for ($index = 0; $index < $partCount; $index++) {
                    $home = $homeSplits[$index] ?? '';
                    $away = $awaySplits[$index] ?? '';

                    if (!is_numeric($home) || !is_numeric($away)) {
                        continue;
                    }

                    if ((float) $home > (float) $away) {
                        $record->team1_result++;
                    } elseif ((float) $home < (float) $away) {
                        $record->team2_result++;
                    } else {
                        $record->team1_result++;
                        $record->team2_result++;
                    }
                }
            } elseif (!$useLegs) {
                $this->assignNumericPair($record, $post, $matchId, 'team1_result', 'team2_result', true);
                $this->assignNumericPair($record, $post, $matchId, 'team1_result_ot', 'team2_result_ot');
                $this->assignNumericPair($record, $post, $matchId, 'team1_result_so', 'team2_result_so');
                $this->assignNumericPair($record, $post, $matchId, 'team1_legs', 'team2_legs');
            }

            if ($splitsSubmitted) {
                $record->team1_result_split = implode(';', $homeSplits);
                $record->team2_result_split = implode(';', $awaySplits);
            }

            try {
                $db->updateObject('#__sportsmanagement_match', $record, 'id', true);
                $app->enqueueMessage(
                    Text::sprintf('COM_SPORTSMANAGEMENT_ADMIN_MATCH_SAVED', $matchId),
                    'notice'
                );
            } catch (Throwable $e) {
                // Keep driver details in the Joomla log rather than in public UI.
                Log::add(__METHOD__ . ' (match ' . $matchId . '): ' . $e->getMessage(), Log::ERROR, 'jsmerror');
                $app->enqueueMessage(Text::_('JERROR_AN_ERROR_HAS_OCCURRED'), 'error');
                $success = false;
            }
        }

        return $success;
    }

    /**
     * Reject malformed submitted match fields before any write begins.
     *
     * Inspects the exact per-match keys used by the compact results editor,
     * distinguishing ordinary scalar fields from the two split-score arrays.
     * This prevents arrays, objects and booleans from becoming database
     * values or triggering PHP 8 conversion warnings. An explicitly supplied
     * split list must contain at most 100 scalar scores; absent lists remain
     * valid for partial updates. Fields not owned by this editor are ignored
     * here and are never copied into the match update object.
     *
     * @param array<string,mixed> $post Complete submitted results form.
     * @param int $matchId Validated positive match ID.
     * @return bool Whether all supported fields for this match have safe types.
     */
    private static function hasValidMatchFields(array $post, int $matchId): bool
    {
        $scalarFields = [
            'match_date', 'match_time', 'match_number', 'result_type',
            'match_result_type', 'crowd', 'team1_single_matchpoint',
            'team2_single_matchpoint', 'team1_single_sets',
            'team2_single_sets', 'team1_single_games', 'team2_single_games',
            'team1_result', 'team2_result', 'team1_result_ot',
            'team2_result_ot', 'team1_result_so', 'team2_result_so',
            'team1_legs', 'team2_legs',
        ];

        foreach ($scalarFields as $field) {
            $key = $field . $matchId;

            if (!array_key_exists($key, $post)) {
                continue;
            }

            $value = $post[$key];

            if ($value !== null && !is_string($value) && !is_int($value) && !is_float($value)) {
                return false;
            }
        }

        foreach (['team1_result_split', 'team2_result_split'] as $field) {
            $key = $field . $matchId;

            if (!array_key_exists($key, $post)) {
                continue;
            }

            $values = $post[$key];

            if (!is_array($values) || count($values) > 100) {
                return false;
            }

            foreach ($values as $value) {
                if ($value !== null && !is_string($value) && !is_int($value) && !is_float($value)) {
                    return false;
                }
            }
        }

        return true;
    }

    /**
     * Read the current match date for partial result updates.
     * @param int $matchId Match identifier.
     * @return string Stored date or empty string.
     */
    private function getCurrentMatchDate(int $matchId): string
    {
        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select($db->quoteName('match_date'))
            ->from($db->quoteName('#__sportsmanagement_match'))
            ->where($db->quoteName('id') . ' = :matchId')
            ->bind(':matchId', $matchId, ParameterType::INTEGER);

        try {
            $db->setQuery($query, 0, 1);
            return (string) ($db->loadResult() ?? '');
        } catch (Throwable) {
            return '';
        }
    }

    /**
     * Check the persisted project's leg-based scoring setting.
     * @param int $matchId Match identifier.
     * @return bool Whether the match uses legs.
     */
    private function matchUsesLegs(int $matchId): bool
    {
        if ($matchId <= 0) {
            return false;
        }

        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select($db->quoteName('p.use_legs'))
            ->from($db->quoteName('#__sportsmanagement_match', 'm'))
            ->join(
                'INNER',
                $db->quoteName('#__sportsmanagement_round', 'r')
                . ' ON ' . $db->quoteName('r.id') . ' = ' . $db->quoteName('m.round_id')
            )
            ->join(
                'INNER',
                $db->quoteName('#__sportsmanagement_project', 'p')
                . ' ON ' . $db->quoteName('p.id') . ' = ' . $db->quoteName('r.project_id')
            )
            ->where($db->quoteName('m.id') . ' = :matchId')
            ->bind(':matchId', $matchId, ParameterType::INTEGER);

        $db->setQuery($query, 0, 1);
        return (int) $db->loadResult() === 1;
    }

    /**
     * Normalise a submitted time to hours and minutes.
     * @param string $time Input time string.
     * @return string HH:MM time string.
     */
    private function normaliseTime(string $time): string
    {
        $time = trim($time);

        if (preg_match('/^(\d{1,2}):(\d{2})$/', $time, $matches)) {
            $hour = min(23, max(0, (int) $matches[1]));
            $minute = min(59, max(0, (int) $matches[2]));
            return sprintf('%02d:%02d', $hour, $minute);
        }

        if (preg_match('/^\d{1,2}$/', $time)) {
            return sprintf('%02d:00', min(23, max(0, (int) $time)));
        }

        return '00:00';
    }

    /**
     * Normalise submitted split scores as trimmed strings.
     * Values are already prevalidated by hasValidMatchFields() on writes;
     * the secondary scalar guard also makes direct helper calls warning-free.
     * @param mixed $values Submitted split score array.
     * @return array<int,string> Normalised split values.
     */
    private function normaliseSplitValues($values): array
    {
        if (!is_array($values)) {
            return [];
        }

        return array_map(
            static fn ($value): string => is_scalar($value) ? trim((string) $value) : '',
            array_values($values)
        );
    }

    /**
     * Apply submitted home and away numeric scores when valid.
     * @param object $record Match update object.
     * @param array $post Submitted fields.
     * @param int $matchId Match identifier.
     * @param string $homeField Home result field.
     * @param string $awayField Away result field.
     * @param bool $allowEmptyClear Whether both empty fields clear scores.
     * @return void
     */
    private function assignNumericPair(
        object $record,
        array $post,
        int $matchId,
        string $homeField,
        string $awayField,
        bool $allowEmptyClear = false
    ): void {
        $homeKey = $homeField . $matchId;
        $awayKey = $awayField . $matchId;
        if (!array_key_exists($homeKey, $post) && !array_key_exists($awayKey, $post)) {
            return;
        }

        $home = $post[$homeKey] ?? null;
        $away = $post[$awayKey] ?? null;

        if (is_numeric($home) && is_numeric($away)) {
            $record->{$homeField} = $home;
            $record->{$awayField} = $away;
            return;
        }

        if ($allowEmptyClear && trim((string) $home) === '' && trim((string) $away) === '') {
            $record->{$homeField} = null;
            $record->{$awayField} = null;
        }
    }

    /**
     * Copy an allowed form field to the update object when submitted.
     * @param object $record Match update object.
     * @param array $post Submitted fields.
     * @param string $field Allowed match field.
     * @param int $matchId Match identifier.
     * @return void
     */
    private function assignIfPresent(object $record, array $post, string $field, int $matchId): void
    {
        $key = $field . $matchId;
        if (array_key_exists($key, $post)) {
            $record->{$field} = $post[$key];
        }
    }

    /**
     * Copy an allowed numeric form field into the match update object.
     * @param object $record Match update object.
     * @param array $post Submitted fields.
     * @param string $field Allowed numeric field.
     * @param int $matchId Match identifier.
     * @return void
     */
    private function assignIntIfPresent(object $record, array $post, string $field, int $matchId): void
    {
        $key = $field . $matchId;
        if (array_key_exists($key, $post)) {
            $record->{$field} = (int) $post[$key];
        }
    }

}
