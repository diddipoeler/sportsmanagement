<?php
/**
 * Native Joomla 5/6 controller for the DFB-key schedule importer.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Administrator\Controller;

\defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\BaseController;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;

/** Native Joomla 5/6 controller for the DFB-key schedule importer. */
final class JlextdfbkeyimportController extends BaseController
{
    /**
     * Select the project and division for a DFB key import.
     * Requires a valid POST token, component administration access and
     * strictly positive project and division identifiers.
     * @return bool True after redirecting to the selection form.
     */
    public function getdivisionfirst()
    {
        $this->assertImportPermission();

        $post = $this->app->getInput()->post;
        $divisionId = self::positiveId($post->get('divisionid', null, 'raw'));
        $projectId = self::positiveId($post->get('projectid', null, 'raw'));

        if ($projectId <= 0 || $divisionId <= 0) {
            throw new \UnexpectedValueException('Invalid DFB import project or division selection.', 400);
        }
        $this->setRedirect(
            'index.php?option=com_sportsmanagement&view=jlextdfbkeyimport&layout=default'
            . '&pid=' . $projectId . '&divisionid=' . $divisionId
        );

        return true;
    }

    /**
     * Store selected DFB import options and open matchday editing.
     * Validates the Joomla session token, administrator access and submitted
     * project and optional division identifiers before changing user state.
     * @return bool True after preparing the next importer layout.
     */
    public function apply()
    {
        $this->assertImportPermission();

        $app = $this->app;
        $post = $app->getInput()->post->getArray();
        $projectId = self::positiveId($post['projectid'] ?? null);
        $divisionId = self::optionalId($post['divisionid'] ?? 0);

        if ($projectId <= 0 || $divisionId === null) {
            throw new \UnexpectedValueException('Invalid DFB import preview selection.', 400);
        }

        $app->setUserState('com_sportsmanagement.first_post', $post);
        $this->setRedirect(
            'index.php?option=com_sportsmanagement&view=jlextdfbkeyimport&layout=default_savematchdays'
            . '&pid=' . $projectId
            . '&divisionid=' . $divisionId
        );

        return true;
    }

    /**
     * Validate and persist imported DFB project round records.
     * Validates project, division, unique round codes, row length and dates before
     * the native import model receives any records for persistence.
     * @return mixed Import-save result from the controller workflow.
     * @throws \UnexpectedValueException For malformed import rows.
     */
    public function save()
    {
        $this->assertImportPermission();

        $app = $this->app;
        $post = $app->getInput()->post->getArray();
        $projectId = self::positiveId($post['projectid'] ?? null);
        $divisionId = self::optionalId($post['divisionid'] ?? 0);
        $roundCodes = $this->rows($post, 'roundcode', 500);
        $names = $this->rows($post, 'name', 500);
        $firstDates = $this->rows($post, 'round_date_first', 500);
        $lastDates = $this->rows($post, 'round_date_last', 500);

        if ($projectId <= 0 || $divisionId === null || $roundCodes === []
            || count($names) !== count($roundCodes)
            || ($firstDates !== [] && count($firstDates) !== count($roundCodes))
            || ($lastDates !== [] && count($lastDates) !== count($roundCodes))) {
            throw new \UnexpectedValueException('Invalid DFB import round selection.', 400);
        }

        $modified = Factory::getDate()->toSql();
        $userId = (int) $app->getIdentity()->id;
        $records = [];

        // Validate all rows before writing any of them.
        $seenRoundCodes = [];
        foreach ($roundCodes as $index => $roundCode) {
            $code = self::positiveId($roundCode);
            $name = $names[$index];
            $first = $firstDates[$index] ?? '';
            $last = $lastDates[$index] ?? '';

            if ($code <= 0 || isset($seenRoundCodes[$code]) || !is_string($name)
                || trim($name) === '' || mb_strlen($name, 'UTF-8') > 75
                || !self::validDateInput($first) || !self::validDateInput($last)) {
                throw new \UnexpectedValueException('Invalid DFB import round record.', 400);
            }

            $seenRoundCodes[$code] = true;
            $records[] = (object) [
                'roundcode' => $code,
                'project_id' => $projectId,
                'name' => trim($name),
                'round_date_first' => $this->normaliseDate($first, '0000-00-00'),
                'round_date_last' => $this->normaliseDate($last, '0000-00-00'),
                'modified' => $modified,
                'modified_by' => $userId,
            ];
        }

        $model = $this->getModel();

        if (!$model) {
            throw new \RuntimeException('DFB import model is unavailable.', 500);
        }

        $db = $model->getSportsManagementDatabase();

        if (!$this->storeImportRecords($db, '#__sportsmanagement_round', $records, $projectId, $divisionId)) {
            return false;
        }

        $this->setRedirect(
            'index.php?option=com_sportsmanagement&view=jlextdfbkeyimport&layout=default_firstmatchday'
            . '&pid=' . $projectId . '&divisionid=' . $divisionId
        );

        return true;
    }

    /**
     * Validate and insert DFB match records into selected project rounds.
     * Checks unique round/match-number pairs, teams and optional dates against
     * bounded input arrays before creating imported match records.
     * @return mixed Import-insert operation result.
     * @throws \UnexpectedValueException If the match input is malformed.
     */
    public function insert()
    {
        $this->assertImportPermission();

        $app = $this->app;
        $post = $app->getInput()->post->getArray();
        $projectId = self::positiveId($post['projectid'] ?? null);
        $divisionId = self::optionalId($post['divisionid'] ?? 0);
        $roundIds = $this->rows($post, 'round_id', 5000);
        $matchNumbers = $this->rows($post, 'match_number', 5000);
        $team1Ids = $this->rows($post, 'projectteam1_id', 5000);
        $team2Ids = $this->rows($post, 'projectteam2_id', 5000);
        $matchDates = $this->rows($post, 'match_date', 5000);

        if ($projectId <= 0 || $divisionId === null || $roundIds === [] || count($matchNumbers) !== count($roundIds)
            || count($team1Ids) !== count($roundIds)
            || count($team2Ids) !== count($roundIds)
            || ($matchDates !== [] && count($matchDates) !== count($roundIds))) {
            throw new \UnexpectedValueException('Invalid DFB import match selection.', 400);
        }

        $modified = Factory::getDate()->toSql();
        $userId = (int) $app->getIdentity()->id;
        $records = [];

        $seenMatches = [];
        $seenPairings = [];
        foreach ($roundIds as $index => $roundId) {
            $round = self::positiveId($roundId);
            $number = self::positiveId($matchNumbers[$index]);
            $home = self::positiveId($team1Ids[$index]);
            $away = self::positiveId($team2Ids[$index]);
            $date = $matchDates[$index] ?? '';

            $matchKey = $round . ':' . $number;
            $pairingKey = $round . ':' . $home . ':' . $away;
            if ($round <= 0 || $number <= 0 || isset($seenMatches[$matchKey]) || isset($seenPairings[$pairingKey]) || $home <= 0 || $away <= 0
                || $home === $away || !self::validDateInput($date)) {
                throw new \UnexpectedValueException('Invalid DFB import match record.', 400);
            }

            $seenMatches[$matchKey] = true;
            $seenPairings[$pairingKey] = true;
            $records[] = (object) [
                'round_id' => $round,
                'match_number' => $number,
                'projectteam1_id' => $home,
                'projectteam2_id' => $away,
                'published' => 1,
                'match_date' => $this->normaliseDate($date, null),
                'modified' => $modified,
                'modified_by' => $userId,
            ];
        }

        $model = $this->getModel();

        if (!$model) {
            throw new \RuntimeException('DFB import model is unavailable.', 500);
        }

        $db = $model->getSportsManagementDatabase();

        if (!$this->storeImportRecords($db, '#__sportsmanagement_match', $records, $projectId, $divisionId)) {
            return false;
        }

        $this->setRedirect(
            'index.php?option=com_sportsmanagement&view=rounds',
            Text::_('COM_SPORTSMANAGEMENT_ADMIN_DFBKEYS_INFO_1')
        );

        return true;
    }

    /**
     * Persist a complete set of validated import records in one transaction.
     * Roll back this batch on any failed insertion or commit. This requires
     * transactional storage engines, as used by the current installation schema.
     * Existing round codes and pairings are checked before the first insert;
     * existing records are not modified by the import.
     *
     * @param \Joomla\Database\DatabaseInterface $db Active model database.
     * @param string $table Internal destination table name.
     * @param array $records Validated records to insert.
     * @param int $projectId Selected project identifier.
     * @param int $divisionId Selected division, or zero for a project without division filtering.
     * @return bool Whether the complete batch was committed.
     */
    private function storeImportRecords(DatabaseInterface $db, string $table, array $records, int $projectId, int $divisionId): bool
    {
        $started = false;

        try {
            $db->transactionStart();
            $started = true;

            $this->assertImportContext($db, $table, $records, $projectId, $divisionId);

            foreach ($records as $record) {
                if ($this->importRecordExists($db, $table, $record)) {
                    throw new \RuntimeException('DFB import record already exists.');
                }
            }

            foreach ($records as $record) {
                if (!$db->insertObject($table, $record, 'id')) {
                    throw new \RuntimeException('DFB import insertion failed.');
                }
            }

            $db->transactionCommit();

            return true;
        } catch (\Throwable) {
            if ($started) {
                try {
                    $db->transactionRollback();
                } catch (\Throwable $rollbackError) {
                    \Joomla\CMS\Log\Log::add(
                        'DFB import rollback failed (' . get_class($rollbackError) . ').',
                        \Joomla\CMS\Log\Log::ERROR,
                        'jsmerror'
                    );
                }
            }

            $this->setRedirect(
                'index.php?option=com_sportsmanagement&view=jlextdfbkeyimport',
                Text::_('JLIB_DATABASE_ERROR_STORE_FAILED'),
                'error'
            );

            return false;
        }
    }

    /**
     * Verify project and division ownership before writing any import records.
     * Check the selected project, then each distinct round and project team
     * against that context using bounded, parameterised identifier lookups.
     *
     * @param DatabaseInterface $db Active database connection.
     * @param string $table Internal import destination table.
     * @param array $records Validated proposed records.
     * @param int $projectId Selected project.
     * @param int $divisionId Selected division, or zero.
     * @return void
     * @throws \UnexpectedValueException When the selection no longer exists or belongs elsewhere.
     */
    private function assertImportContext(DatabaseInterface $db, string $table, array $records, int $projectId, int $divisionId): void
    {
        $query = $db->createQuery()
            ->select($db->quoteName('project_type'))
            ->from($db->quoteName('#__sportsmanagement_project'))
            ->where($db->quoteName('id') . ' = :projectId')
            ->bind(':projectId', $projectId, ParameterType::INTEGER);
        $db->setQuery($query, 0, 1);
        $projectType = $db->loadResult();

        if (!is_string($projectType) || $projectType === ''
            || ($projectType === 'DIVISIONS_LEAGUE' && $divisionId === 0)) {
            throw new \UnexpectedValueException('Invalid DFB import project context.');
        }

        if ($divisionId > 0) {
            $query = $db->createQuery()
                ->select($db->quoteName('id'))
                ->from($db->quoteName('#__sportsmanagement_division'))
                ->where($db->quoteName('id') . ' = :divisionId')
                ->where($db->quoteName('project_id') . ' = :projectId')
                ->bind(':divisionId', $divisionId, ParameterType::INTEGER)
                ->bind(':projectId', $projectId, ParameterType::INTEGER);
            $db->setQuery($query, 0, 1);
            if ((int) $db->loadResult() !== $divisionId) {
                throw new \UnexpectedValueException('Invalid DFB import division context.');
            }
        }

        if ($table !== '#__sportsmanagement_match') {
            return;
        }

        $roundIds = [];
        $teamIds = [];
        foreach ($records as $record) {
            $roundIds[(int) $record->round_id] = true;
            $teamIds[(int) $record->projectteam1_id] = true;
            $teamIds[(int) $record->projectteam2_id] = true;
        }

        foreach ([
            '#__sportsmanagement_round' => array_keys($roundIds),
            '#__sportsmanagement_project_team' => array_keys($teamIds),
        ] as $source => $ids) {
            foreach (array_chunk($ids, 250) as $chunk) {
                $query = $db->createQuery()
                    ->select($db->quoteName('id'))
                    ->from($db->quoteName($source))
                    ->where($db->quoteName('project_id') . ' = :projectId')
                    ->bind(':projectId', $projectId, ParameterType::INTEGER)
                    ->whereIn($db->quoteName('id'), $chunk, ParameterType::INTEGER);

                if ($source === '#__sportsmanagement_project_team' && $divisionId > 0) {
                    $query->where($db->quoteName('division_id') . ' = :divisionId')
                        ->bind(':divisionId', $divisionId, ParameterType::INTEGER);
                }

                $db->setQuery($query);
                $found = array_map('intval', $db->loadColumn() ?: []);

                if (array_diff($chunk, $found) !== []) {
                    throw new \UnexpectedValueException('DFB import contains foreign or missing records.');
                }
            }
        }
    }

    /**
     * Check whether a proposed round or home/away pairing is already stored.
     * Match numbers may be reused by separate divisions, so compare the round
     * and actual project teams rather than the match number alone.
     * The check is performed before any records in the batch are inserted.
     *
     * @param DatabaseInterface $db Active database connection.
     * @param string $table Internal import destination table.
     * @param object $record Validated proposed round or match.
     * @return bool Whether a corresponding record already exists.
     */
    private function importRecordExists(DatabaseInterface $db, string $table, object $record): bool
    {
        $query = $db->createQuery()
            ->select($db->quoteName('id'))
            ->from($db->quoteName($table));

        if ($table === '#__sportsmanagement_round') {
            $projectId = (int) $record->project_id;
            $roundCode = (int) $record->roundcode;
            $query->where($db->quoteName('project_id') . ' = :projectId')
                ->where($db->quoteName('roundcode') . ' = :roundCode')
                ->bind(':projectId', $projectId, ParameterType::INTEGER)
                ->bind(':roundCode', $roundCode, ParameterType::INTEGER);
        } elseif ($table === '#__sportsmanagement_match') {
            $roundId = (int) $record->round_id;
            $homeId = (int) $record->projectteam1_id;
            $awayId = (int) $record->projectteam2_id;
            $query->where($db->quoteName('round_id') . ' = :roundId')
                ->where($db->quoteName('projectteam1_id') . ' = :homeId')
                ->where($db->quoteName('projectteam2_id') . ' = :awayId')
                ->bind(':roundId', $roundId, ParameterType::INTEGER)
                ->bind(':homeId', $homeId, ParameterType::INTEGER)
                ->bind(':awayId', $awayId, ParameterType::INTEGER);
        } else {
            throw new \InvalidArgumentException('Unsupported DFB import destination.');
        }

        $db->setQuery($query, 0, 1);

        return (int) $db->loadResult() > 0;
    }

    /**
     * Resolve the DFB importer model using Joomla administrator MVC.
     * @param string $name Requested importer model.
     * @param string $prefix Administrator MVC namespace.
     * @param array $config Additional Joomla model settings.
     * @return mixed Model result from the parent controller.
     */
    public function getModel($name = 'Jlextdfbkeyimport', $prefix = 'Administrator', $config = [])
    {
        return parent::getModel($name, $prefix, $config);
    }

    /**
     * Require a valid form token and component core.admin permission.
     * @return void
     * @throws \RuntimeException If the import request is unauthorised.
     */
    private function assertImportPermission(): void
    {
        $this->checkToken();
        $identity = $this->app->getIdentity();

        if ($identity === null || !$identity->authorise('core.admin', 'com_sportsmanagement')) {
            throw new \RuntimeException(Text::_('JERROR_ALERTNOAUTHOR'), 403);
        }
    }

    /**
     * Convert a strictly positive decimal identifier without loose casting.
     * @param mixed $value Submitted numeric identifier.
     * @return int Positive integer or zero for invalid input.
     */
    private static function positiveId(mixed $value): int
    {
        if (!is_int($value) && !is_string($value)) {
            return 0;
        }

        $raw = trim((string) $value);

        if (!preg_match('/^[1-9][0-9]*$/D', $raw)) {
            return 0;
        }

        $id = filter_var($raw, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1],
        ]);

        return $id === false ? 0 : $id;
    }

    /**
     * Convert an optional identifier, preserving an explicit empty value.
     * @param mixed $value Optional submitted identifier.
     * @return int|null Zero for empty, positive ID for valid input or null if invalid.
     */
    private static function optionalId(mixed $value): ?int
    {
        if ($value === '' || $value === 0 || $value === '0' || $value === null) {
            return 0;
        }

        $id = self::positiveId($value);

        return $id > 0 ? $id : null;
    }

    /**
     * Read an importer form array while enforcing the requested row bound.
     * @param array $post Submitted form values.
     * @param string $key Array field to extract.
     * @param int $maximum Maximum permitted number of rows.
     * @return array Validated indexed rows.
     * @throws \UnexpectedValueException For malformed or oversized input.
     */
    private function rows(array $post, string $key, int $maximum): array
    {
        $raw = $post[$key] ?? [];

        if (!is_array($raw) || count($raw) > $maximum) {
            throw new \UnexpectedValueException('Invalid or oversized DFB import rows.', 400);
        }

        return array_values($raw);
    }

    /**
     * Validate a submitted ISO or legacy day-month-year calendar date.
     * Rejects malformed and nonexistent dates without PHP's date rollover.
     * @param mixed $value Submitted date value.
     * @return bool Whether the date is valid or omitted.
     */
    private static function validDateInput(mixed $value): bool
    {
        if ($value === null || $value === '') {
            return true;
        }

        if (!is_string($value) || str_contains($value, chr(0)) || strlen($value) > 32) {
            return false;
        }

        $value = trim($value);

        foreach (['Y-m-d', 'd-m-Y'] as $format) {
            $date = \DateTimeImmutable::createFromFormat('!' . $format, $value);
            if ($date instanceof \DateTimeImmutable && $date->format($format) === $value
                && (int) $date->format('Y') >= 1000) {
                return true;
            }
        }

        return false;
    }

    /**
     * Normalise a validated ISO or legacy calendar date for SQL storage.
     * @param mixed $value Submitted date value.
     * @param string|null $fallback Optional default date.
     * @return string|null Normalised date value.
     */
    private function normaliseDate($value, ?string $fallback): ?string
    {
        if (!is_string($value) || trim($value) === '') {
            return $fallback;
        }

        $value = trim($value);
        $format = preg_match('/^\d{2}-\d{2}-\d{4}$/D', $value) === 1 ? 'd-m-Y' : 'Y-m-d';
        $date = \DateTimeImmutable::createFromFormat('!' . $format, $value);

        return $date instanceof \DateTimeImmutable ? $date->format('Y-m-d') : $fallback;
    }
}
