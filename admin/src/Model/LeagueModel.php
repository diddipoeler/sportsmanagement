<?php
/**
 * Native Joomla 5/6 administrator model for leagues.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Administrator\Model;

\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Administrator\Helper\ExtraFieldsSaveHelper;
use Diddipoeler\Component\SportsManagement\Administrator\Helper\SeasonReferenceHelper;
use Diddipoeler\Component\SportsManagement\Administrator\Helper\SportsManagementDateHelper;
use Diddipoeler\Component\SportsManagement\Administrator\Table\LeagueTable;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Helper\MediaHelper;
use Joomla\Database\ParameterType;
use Joomla\Registry\Registry;

final class LeagueModel extends SportsManagementAdminModel
{
    /**
     * Load the league editor with the same configurable image tool as clubs.
     *
     * The custom image selector uses the leagues folder alias, while Joomla
     * media uses the existing league image directory. Preserve the field
     * name and stored image path in both modes.
     * @param array<string,mixed> $data Submitted or existing league fields.
     * @param bool $loadData Whether Joomla should load the saved league values.
     * @return mixed Joomla form instance or false when unavailable.
     */
    public function getForm($data = [], $loadData = true)
    {
        $form = parent::getForm($data, $loadData);

        if (!$form) {
            return false;
        }

        $params = ComponentHelper::getParams('com_sportsmanagement');
        $mediaTool = $params->get('cfg_which_media_tool', 'media');
        $mediaTool = is_string($mediaTool) ? trim($mediaTool) : 'media';

        if (!in_array($mediaTool, ['media', 'imageselect'], true)) {
            $mediaTool = 'media';
        }

        if ($form->getField('picture')) {
            $form->setFieldAttribute('picture', 'targetfolder', 'leagues');
            $form->setFieldAttribute('picture', 'directory', 'images/com_sportsmanagement/database/leagues');
            $form->setFieldAttribute('picture', 'type', $mediaTool);
        }

        return $form;
    }

    /**
     * Resolve the native Joomla league table for edits and inline saves.
     * Uses LeagueTable with the model's active database for league rows
     * and delegates other table types to the parent MVC factory.
     * @param string $type Requested table type.
     * @param string $prefix Legacy table class prefix.
     * @param array $config Additional table construction options.
     * @return mixed LeagueTable or parent-resolved table.
     */
    public function getTable($type = 'League', $prefix = 'sportsmanagementTable', $config = [])
    {
        if (strcasecmp((string) $type, 'League') === 0) {
            return new LeagueTable($this->getDatabase(), true);
        }

        return parent::getTable($type, $prefix, $config);
    }

    /**
     * Load historical league logos together with season labels.
     * Queries season-scoped league-logo records and optionally
     * returns only display logo values for the backend editor.
     * @param mixed $leagueId League identifier to retrieve.
     * @param mixed $seasonId Optional season restriction.
     * @param mixed $logoonly Whether to limit results to logos.
     * @return array<int,object> Matching league logo history records.
     */
    public function getlogohistoryLeague($leagueId = 0, $seasonId = 0, $logoonly = false): array
    {
        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select([
                $db->quoteName('cl') . '.*',
                $db->quoteName('se.name', 'seasonname'),
            ])
            ->from($db->quoteName('#__sportsmanagement_league_logos', 'cl'))
            ->join(
                'INNER',
                $db->quoteName('#__sportsmanagement_season', 'se')
                . ' ON ' . $db->quoteName('se.id') . ' = ' . $db->quoteName('cl.season_id')
            )
            ->order($db->quoteName('se.name') . ' DESC');

        $leagueId = (int) $leagueId;
        $seasonId = (int) $seasonId;

        if ($leagueId > 0) {
            $query
                ->where($db->quoteName('cl.league_id') . ' = :leagueId')
                ->bind(':leagueId', $leagueId, ParameterType::INTEGER);
        }

        if ($seasonId > 0) {
            $query
                ->where($db->quoteName('se.id') . ' = :seasonId')
                ->bind(':seasonId', $seasonId, ParameterType::INTEGER);
        }

        try {
            $db->setQuery($query);

            return $db->loadObjectList() ?: [];
        } catch (\Throwable $e) {
            $this->setError($e->getMessage());

            return [];
        }
    }

    /**
     * Return the configured administrator extra fields and the value for one league.
     *
     * @return array<object>
     */
    public function getExtraFields(int $leagueId): array
    {
        if ($leagueId <= 0) {
            return [];
        }

        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select([
                $db->quoteName('ef') . '.*',
                $db->quoteName('ev.fieldvalue', 'fvalue'),
                $db->quoteName('ev.id', 'value_id'),
            ])
            ->from($db->quoteName('#__sportsmanagement_user_extra_fields', 'ef'))
            ->join(
                'LEFT',
                $db->quoteName('#__sportsmanagement_user_extra_fields_values', 'ev')
                . ' ON ' . $db->quoteName('ef.id') . ' = ' . $db->quoteName('ev.field_id')
                . ' AND ' . $db->quoteName('ev.jl_id') . ' = :extraLeagueId'
            )
            ->where($db->quoteName('ef.template_backend') . ' LIKE ' . $db->quote('league'))
            ->order($db->quoteName('ef.ordering') . ' ASC')
            ->bind(':extraLeagueId', $leagueId, ParameterType::INTEGER);

        try {
            $db->setQuery($query);

            return $db->loadObjectList() ?: [];
        } catch (\Throwable $e) {
            $this->setError($e->getMessage());

            return [];
        }
    }

    /**
     * Save league properties edited inline in the administrator list.
     * Validates posted league IDs without partial integer conversion,
     * loads each table row, applies submitted country, association,
     * age group and publication flags, then checks and stores changes.
     * @return bool Whether all selected league rows were saved.
     */
    public function saveshort(): bool
    {
        $identity = $this->administratorApplication()->getIdentity();

        if ($identity === null || !$identity->authorise('core.edit', 'com_sportsmanagement')) {
            throw new \RuntimeException(\Joomla\CMS\Language\Text::_('JERROR_ALERTNOAUTHOR'), 403);
        }


        $input = $this->administratorApplication()->getInput();
        $ids = self::normaliseSelectionIds($input->post->get('cid', [], 'array'));
        $post = $input->post->getArray();
        $result = true;

        foreach ($ids as $id) {
            $table = $this->getTable();

            if (!$table->load($id)) {
                $result = false;
                continue;
            }

            $table->country = (string) ($post['country' . $id] ?? $table->country);
            $table->associations = (int) ($post['association' . $id] ?? $table->associations);
            $table->agegroup_id = (int) ($post['agegroup' . $id] ?? $table->agegroup_id);
            $table->published_act_season = (int) ($post['published_act_season' . $id] ?? $table->published_act_season);
            $table->champions_complete = (int) ($post['champions_complete' . $id] ?? $table->champions_complete);

            if (!$table->check() || !$table->store()) {
                $result = false;
            }
        }

        return $result;
    }

    /**
     * Prepare league form values for the native Joomla save pipeline.
     * Merges legacy form group fields, validates dates into stored format
     * and sanitises league media paths before persistence. Validates the
     * complete seasonal logo request before the main record is stored.
     * @param array $data Submitted Joomla league form values.
     * @return array Normalised league data ready for validation.
     */
    protected function prepareSportsManagementData(array $data): array
    {
        $post = $this->administratorApplication()->getInput()->post->getArray();
        $logoRequest = self::prepareLogoHistory($post);
        if ($logoRequest['seasons']) {
            SeasonReferenceHelper::assertExisting($this->getDatabase(), $logoRequest['seasons']);
        }
        $request = isset($data['request']) && is_array($data['request']) ? $data['request'] : [];

        if ($request !== []) {
            $data['sports_type_id'] = (int) ($request['sports_type_id'] ?? $data['sports_type_id'] ?? 0);
            $data['agegroup_id'] = (int) ($request['agegroup_id'] ?? $data['agegroup_id'] ?? 0);
            unset($data['request']);
        }


        foreach (['founded', 'dissolved'] as $field) {
            $data = $this->normaliseLeagueDate($data, $field);
        }

        if (!empty($data['picture'])) {
            $data['picture'] = MediaHelper::getCleanMediaFieldValue((string) $data['picture']);
        }

        return parent::prepareSportsManagementData($data);
    }

    /**
     * Persist optional logo history and extra fields after league save.
     * Reads supplemental POST data, writes season-specific logo history,
     * handles extra-field errors as warnings and restores the selected
     * league ID in administrator user state.
     * @param array $data Saved league form data.
     * @param int $id Persisted league identifier.
     * @param bool $isNew Whether the record was newly created.
     * @return void
     */
    protected function afterSportsManagementSave(array $data, int $id, bool $isNew): void
    {
        $app = $this->administratorApplication();
        $post = $app->getInput()->post->getArray();

        $this->storeLogoHistory($post, $id);

        (new ExtraFieldsSaveHelper())->saveForEntity($post, $id, 'league', $this->getDatabase());

        $app->setUserState('com_sportsmanagement.league_id', $id);
    }

    /**
     * Normalise a league founding/dissolution date and year metadata.
     * Accepts empty and zero dates, converts supported human date formats
     * and extracts the stored four-digit year when available.
     * @param array $data Submitted league data.
     * @param string $field Date field to normalise.
     * @return array League data with normalised date and year.
     */
    private function normaliseLeagueDate(array $data, string $field): array
    {
        if (!array_key_exists($field, $data)) {
            return $data;
        }

        $date = SportsManagementDateHelper::validatedSqlDate($data[$field]);
        // Keep the existing NOT NULL schema's historical empty-date convention.
        $data[$field] = $date ?? '0000-00-00';
        $data[$field . '_year'] = $date === null ? null : substr($date, 0, 4);

        return $data;
    }

    /**
     * Parse positive league or season IDs from Joomla form selections.
     * Accepts decimal IDs and ID:alias slugs, rejecting malformed
     * strings, booleans, nested structures and overflowing values.
     * @param mixed $values Raw submitted ID collection.
     * @return array<int> Unique validated positive IDs.
     */
    private static function normaliseSelectionIds(mixed $values): array
    {
        $ids = [];

        foreach ((array) $values as $value) {
            if (!is_int($value) && !is_string($value)) {
                continue;
            }

            $raw = trim((string) $value);

            if (!preg_match('/^([0-9]+)(?::[^:\\s,;]+)?$/D', $raw, $matches)) {
                continue;
            }

            $digits = ltrim($matches[1], '0');

            if ($digits === '') {
                continue;
            }

            $id = filter_var($digits, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

            if ($id !== false) {
                $ids[$id] = $id;
            }
        }

        return array_values($ids);
    }

    /**
     * Validate the complete seasonal league logo request before persistence.
     *
     * Preserve decimal identifiers and the legacy ID:alias selection format.
     * Ignore empty checkbox placeholders, reject malformed or overflowing
     * identifiers, and deduplicate selected seasons. A selected season requires
     * an explicit logo value; an empty string intentionally clears its image.
     *
     * @param array $post Additional submitted form fields.
     * @return array{seasons: array<int,int>, logo: string} Validated request.
     * @throws \InvalidArgumentException If a season or media value is invalid.
     */
    private static function prepareLogoHistory(array $post): array
    {
        $raw = $post['season_history'] ?? [];

        if (!is_array($raw) || count($raw) > 500) {
            throw new \InvalidArgumentException('Invalid league logo season list.');
        }

        $ids = [];

        foreach ($raw as $value) {
            if ($value === null || $value === '') {
                continue;
            }

            if ((!is_int($value) && !is_string($value))
                || strlen((string) $value) > 255
                || preg_match('/^([0-9]+)(?::[^:\\s,;]+)?$/D', trim((string) $value), $matches) !== 1) {
                throw new \InvalidArgumentException('Invalid league logo season identifier.');
            }

            $digits = ltrim($matches[1], '0');

            if ($digits === '') {
                continue;
            }

            $id = filter_var($digits, FILTER_VALIDATE_INT, [
                'options' => ['min_range' => 1, 'max_range' => 2147483647],
            ]);

            if ($id === false) {
                throw new \InvalidArgumentException('League logo season identifier out of range.');
            }

            $ids[$id] = $id;
        }

        if (!$ids) {
            return ['seasons' => [], 'logo' => ''];
        }

        $logo = $post['league_logo_history'] ?? null;

        if (!is_string($logo) || strlen($logo) > 8192
            || preg_match('/[\\x00-\\x1F\\x7F]/', $logo) === 1 || preg_match('//u', $logo) !== 1) {
            throw new \InvalidArgumentException('Invalid league logo field.');
        }

        $logo = $logo === '' ? '' : MediaHelper::getCleanMediaFieldValue($logo);

        if (!is_string($logo) || mb_strlen($logo, 'UTF-8') > 255) {
            throw new \InvalidArgumentException('League logo exceeds the database field length.');
        }

        return ['seasons' => array_values($ids), 'logo' => $logo];
    }

    /**
     * Upsert validated historical league logos in a single transaction.
     *
     * Keep existing row ownership, set audit metadata on each write and
     * roll back every selected season if a database operation fails.
     * The primary league record is saved separately by the base model.
     *
     * @param array $post Additional league form submission fields.
     * @param int $leagueId Saved positive league ID.
     * @return void
     * @throws \Throwable When validation or history persistence fails.
     */
    private function storeLogoHistory(array $post, int $leagueId): void
    {
        $history = self::prepareLogoHistory($post);

        if (!$history['seasons']) {
            return;
        }

        if ($leagueId <= 0) {
            throw new \InvalidArgumentException('Invalid league logo owner.');
        }

        $db = $this->getDatabase();
        $modified = (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format('Y-m-d H:i:s');
        $modifiedBy = (int) ($this->administratorApplication()->getIdentity()?->id ?? 0);
        $db->transactionStart(true);

        try {
            if ($history['seasons']) {
                SeasonReferenceHelper::assertExisting($db, $history['seasons']);
            }

            foreach ($history['seasons'] as $seasonId) {
                $query = $db->createQuery()
                    ->select($db->quoteName('id'))
                    ->from($db->quoteName('#__sportsmanagement_league_logos'))
                    ->where($db->quoteName('league_id') . ' = :historyLeagueId')
                    ->where($db->quoteName('season_id') . ' = :historySeasonId')
                    ->bind(':historyLeagueId', $leagueId, ParameterType::INTEGER)
                    ->bind(':historySeasonId', $seasonId, ParameterType::INTEGER);
                $db->setQuery($query, 0, 1);
                $existingId = (int) $db->loadResult();

                $record = (object) [
                    'logo_big' => $history['logo'],
                    'modified' => $modified,
                    'modified_by' => $modifiedBy,
                ];

                if ($existingId > 0) {
                    $record->id = $existingId;

                    if (!$db->updateObject('#__sportsmanagement_league_logos', $record, 'id', true)) {
                        throw new \RuntimeException('League logo update failed.');
                    }
                } else {
                    $record->league_id = $leagueId;
                    $record->season_id = $seasonId;

                    if (!$db->insertObject('#__sportsmanagement_league_logos', $record)) {
                        throw new \RuntimeException('League logo insert failed.');
                    }
                }
            }

            $db->transactionCommit(true);
        } catch (\Throwable $exception) {
            try {
                $db->transactionRollback(true);
            } catch (\Throwable $rollbackException) {
                try {
                    \Joomla\CMS\Log\Log::add(
                        __METHOD__ . ' rollback failed (' . get_class($rollbackException) . ').',
                        \Joomla\CMS\Log\Log::ERROR,
                        'com_sportsmanagement'
                    );
                } catch (\Throwable) {
                    // Preserve the original transaction failure.
                }
            }

            throw $exception;
        }
    }
}
