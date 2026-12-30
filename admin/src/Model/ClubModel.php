<?php
/**
 * Joomla 5/6 administrator model for clubs.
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
use Diddipoeler\Component\SportsManagement\Administrator\Helper\ClubAddressHelper;
use Diddipoeler\Component\SportsManagement\Administrator\Helper\LocationHelper;
use Diddipoeler\Component\SportsManagement\Administrator\Helper\RemoteImageDownloadHelper;
use Diddipoeler\Component\SportsManagement\Administrator\Helper\SportsManagementDateHelper;
use Diddipoeler\Component\SportsManagement\Administrator\Service\AdministratorModelFactory;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Filter\OutputFilter;
use Joomla\CMS\Helper\MediaHelper;
use Joomla\CMS\Language\Text;
use Joomla\Database\ParameterType;

final class ClubModel extends SportsManagementAdminModel
{
    /**
     * Delete a selection of clubs and their teams only when no project uses them.
     * Resolve membership through season-team IDs, independently of list filters.
     * Check the complete selection before any write, preserve people and venues,
     * and roll back all database changes when native deletion fails.
     * @param array $pks Selected club identifiers.
     * @return bool Whether the complete selection was deleted.
     */
    public function delete(&$pks)
    {
        $identity = $this->administratorApplication()->getIdentity();
        if ($identity === null || !$identity->authorise('core.delete', 'com_sportsmanagement')
            || !is_array($pks) || !$pks) {
            $this->setError(Text::_('JLIB_APPLICATION_ERROR_DELETE_NOT_PERMITTED'));
            return false;
        }

        $ids = [];
        foreach ($pks as $value) {
            $id = is_int($value) ? $value : (
                is_string($value) && strlen($value) <= 64 && preg_match('/^[0-9]+$/D', $value) === 1
                    ? filter_var(ltrim($value, '0'), FILTER_VALIDATE_INT)
                    : false
            );
            if ($id === false || $id <= 0) {
                $this->setError(Text::_('JLIB_APPLICATION_ERROR_DELETE_NOT_PERMITTED'));
                return false;
            }
            $ids[$id] = $id;
        }
        $ids = array_values($ids);
        $db = $this->getDatabase();
        $transactionStarted = false;

        try {
            $db->transactionStart();
            $transactionStarted = true;
            if (array_diff($ids, $this->clubDeletionIds('club', 'id', $ids))) {
                throw new \DomainException(Text::_('JLIB_APPLICATION_ERROR_DELETE_NOT_PERMITTED'));
            }

            $teamIds = $this->clubDeletionIds('team', 'club_id', $ids);
            if ($teamIds) {
                $seasonIds = $this->clubDeletionIds('season_team_id', 'team_id', $teamIds);
                if ($seasonIds && $this->clubDeletionIds('project_team', 'team_id', $seasonIds)) {
                    throw new \DomainException(Text::_('COM_SPORTSMANAGEMENT_CLUB_TEAM_IN_PROJECT'));
                }

                // Remove only team-owned registration and training rows.
                // Do not delete the master persons, games, projects or images.
                foreach (['season_team_person_id', 'team_trainingdata', 'season_team_id'] as $table) {
                    $this->deleteClubRelatedRows($table, 'team_id', $teamIds);
                }

                $teamModel = AdministratorModelFactory::createFromFactory(
                    $this->getMVCFactory(), TeamModel::class, $db
                );
                $deleteTeams = $teamIds;
                if (!$teamModel->delete($deleteTeams)
                    || $this->clubDeletionIds('team', 'id', $teamIds)) {
                    throw new \RuntimeException('Team deletion failed.');
                }
            }

            $this->deleteClubRelatedRows('club_logos', 'club_id', $ids);
            // Preserve independent records, removing only the obsolete club link.
            foreach (['playground', 'season_person_id'] as $table) {
                $query = $db->createQuery()
                    ->update($db->quoteName('#__sportsmanagement_' . $table))
                    ->set($db->quoteName('club_id') . ' = 0')
                    ->whereIn($db->quoteName('club_id'), $ids, ParameterType::INTEGER);
                if (!$db->setQuery($query)->execute()) {
                    throw new \RuntimeException('Club reference cleanup failed.');
                }
            }

            $deleteClubs = $ids;
            if (!parent::delete($deleteClubs) || $this->clubDeletionIds('club', 'id', $ids)) {
                throw new \RuntimeException('Club deletion failed.');
            }

            $db->transactionCommit();
            $pks = $ids;
            return true;
        } catch (\Throwable $error) {
            if ($transactionStarted) {
                try {
                    $db->transactionRollback();
                } catch (\Throwable) {
                    // Preserve the original failure.
                }
            }

            $this->setError($error instanceof \DomainException
                ? $error->getMessage()
                : Text::_('COM_SPORTSMANAGEMENT_CLUB_DELETE_FAILED'));
            return false;
        }
    }

    /**
     * Read matching primary IDs for a fixed internal deletion scope.
     * @param string $table Component table suffix.
     * @param string $column Reference column.
     * @param array<int,int> $ids Nonempty validated identifiers.
     * @return array<int,int> Matching IDs.
     * @throws \RuntimeException If the database read fails.
     */
    private function clubDeletionIds(string $table, string $column, array $ids): array
    {
        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select($db->quoteName('id'))
            ->from($db->quoteName('#__sportsmanagement_' . $table))
            ->whereIn($db->quoteName($column), $ids, ParameterType::INTEGER);
        $rows = $db->setQuery($query)->loadColumn();
        if (!is_array($rows)) {
            throw new \RuntimeException('Club deletion reference lookup failed.');
        }

        return array_map('intval', $rows);
    }

    /**
     * Delete only dependent rows explicitly scoped to the selected IDs.
     * @param string $table Component table suffix.
     * @param string $column Reference column.
     * @param array<int,int> $ids Nonempty validated identifiers.
     * @return void
     * @throws \RuntimeException If the database write fails.
     */
    private function deleteClubRelatedRows(string $table, string $column, array $ids): void
    {
        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->delete($db->quoteName('#__sportsmanagement_' . $table))
            ->whereIn($db->quoteName($column), $ids, ParameterType::INTEGER);
        if (!$db->setQuery($query)->execute()) {
            throw new \RuntimeException('Club deletion relation cleanup failed.');
        }
    }

    /**
     * Resolve the native club table on this model's active database connection.
     * Other table types continue through Joomla's MVC table factory.
     * @param string $type Requested table type.
     * @param string $prefix Table class prefix.
     * @param array $config Optional factory configuration.
     * @return mixed Native table or parent factory result.
     */
    public function getTable($type = 'Club', $prefix = 'Administrator', $config = [])
    {
        if (is_string($type) && strcasecmp($type, 'Club') === 0
            && in_array(strtolower((string) $prefix), ['administrator', 'sportsmanagementtable'], true)
            && $config === []) {
            return new \Diddipoeler\Component\SportsManagement\Administrator\Table\ClubTable($this->getDatabase(), true);
        }

        return parent::getTable($type, $prefix, $config);
    }

    /**
     * Load the club edit form and configure permitted image directories.
     *
     * Both Joomla media and SportsManagement's custom image selector can
     * render the club logo and trikot fields. Assign a fixed, nonempty
     * targetfolder to every configurable field before switching its type.
     * Without the mapping a custom selector receives an empty type and
     * ImageSelectHelper rejects the club edit form. Keep directory paths
     * consistent with the existing stored media paths and preserve the
     * original hidden/media field switching behaviour.
     *
     * @param array<string,mixed> $data Submitted or existing club fields.
     * @param bool $loadData Whether Joomla should load the saved club values.
     * @return mixed Joomla form instance or false when not available.
     */
    public function getForm($data = [], $loadData = true)
    {
        $form = parent::getForm($data, $loadData);

        if (!$form) {
            return false;
        }

        $params = ComponentHelper::getParams('com_sportsmanagement');
        $mediaTool = trim((string) $params->get('cfg_which_media_tool', 'media'));

        if (!in_array($mediaTool, ['media', 'imageselect'], true)) {
            $mediaTool = 'media';
        }

        if (!(bool) $params->get('show_team_community', 0)) {
            $form->setFieldAttribute('merge_teams', 'type', 'hidden');
        }

        // The image-select field expects a safe *type*, not an empty Joomla
        // media directory. Use ASCII command-safe aliases for upload dialogs:
        // getCmd('type') would strip "/" from a raw folder path.
        $clubImageFolders = [
            'logo_small' => ['clubs_small', 'clubs/small'],
            'logo_middle' => ['clubs_medium', 'clubs/medium'],
            'logo_big' => ['clubs_large', 'clubs/large'],
            'trikot_home' => ['clubkits_home', 'clubs/trikot_home'],
            'trikot_away' => ['clubkits_away', 'clubs/trikot_away'],
        ];

        foreach ($clubImageFolders as $fieldName => [$folderType, $folderPath]) {
            if ($form->getField($fieldName)) {
                $form->setFieldAttribute($fieldName, 'targetfolder', $folderType);
                $form->setFieldAttribute(
                    $fieldName,
                    'directory',
                    'images/com_sportsmanagement/database/' . $folderPath
                );
                $form->setFieldAttribute($fieldName, 'type', $mediaTool);
            }
        }

        if ((bool) $params->get('cfg_use_plz_table', 0)) {
            $clubId = (int) $form->getValue('id');
            $country = '';

            if ($clubId > 0) {
                $table = $this->getTable();

                if ($table->load($clubId)) {
                    $country = (string) ($table->country ?? '');
                }
            }

            if ($country !== '' && $this->countryHasPostalCodes($country)) {
                $form->setFieldAttribute('zipcode', 'type', 'dependsql');
                $form->setFieldAttribute('zipcode', 'size', '10');
                $form->setFieldAttribute('location', 'type', 'dependsql');
                $form->setFieldAttribute('location', 'size', '10');
            }
        }

        try {
            $tableName = $this->getDatabase()->getPrefix() . 'sportsmanagement_club';

            foreach ($this->getDatabase()->getTableColumns($tableName, true) as $fieldName => $type) {
                if (!$form->getField((string) $fieldName)) {
                    continue;
                }

                if (preg_match('/varchar\s*\(\s*(\d+)\s*\)/i', (string) $type, $match)) {
                    $form->setFieldAttribute((string) $fieldName, 'size', (string) (int) $match[1]);
                }
            }
        } catch (\Throwable) {
            // Dynamic input sizes are only a UI enhancement.
        }

        return $form;
    }

    /**
     * Read previous club logos by club, season and team.
     *
     * @param int $club_id club_id value.
     * @param int $season_id season_id value.
     * @param int $team_id team_id value.
     * @param bool $logoonly logoonly value.
     * @return array
     */
    public function getlogohistory($club_id = 0, $season_id = 0, $team_id = 0, $logoonly = false)
    {
        $app = $this->administratorApplication();
        $db = $this->getDatabase();
        $clubId = (int) $club_id;
        $seasonId = (int) $season_id;
        $teamId = (int) $team_id;
        $query = $db->createQuery()
            ->select('cl.*, se.name AS seasonname')
            ->from($db->quoteName('#__sportsmanagement_club_logos', 'cl'))
            ->join('INNER', $db->quoteName('#__sportsmanagement_season', 'se') . ' ON se.id = cl.season_id');

        if ($teamId > 0) {
            $query->join('INNER', $db->quoteName('#__sportsmanagement_club', 'c') . ' ON c.id = cl.club_id')
                ->join('INNER', $db->quoteName('#__sportsmanagement_team', 't') . ' ON t.club_id = c.id')
                ->where($db->quoteName('t.id') . ' = :logoTeamId')
                ->bind(':logoTeamId', $teamId, ParameterType::INTEGER);
        }

        if ($clubId > 0) {
            $query->where($db->quoteName('cl.club_id') . ' = :logoClubId')
                ->bind(':logoClubId', $clubId, ParameterType::INTEGER);
        }

        if ($seasonId > 0) {
            $query->where($db->quoteName('se.id') . ' = :logoSeasonId')
                ->bind(':logoSeasonId', $seasonId, ParameterType::INTEGER);
        }

        $query->order('seasonname DESC');

        try {
            $db->setQuery($query);
            return $db->loadObjectList();
        } catch (\Throwable $e) {
            $app->enqueueMessage(__METHOD__ . ' ' . $e->getMessage(), 'error');
            return [];
        }
    }

    /**
     * Read an extra field value for the selected club.
     *
     * @param int $club_id club_id value.
     * @param string $fieldtext fieldtext value.
     * @return mixed
     */
    public function getuserextrafieldvalue($club_id = 0, $fieldtext = '')
    {
        $clubId = (int) $club_id;
        $fieldText = trim((string) $fieldtext);

        if ($clubId <= 0 || $fieldText === '') {
            return null;
        }

        $db = $this->getDatabase();
        $fieldPattern = '%' . $db->escape($fieldText, true) . '%';
        $templateBackend = 'club';
        $query = $db->createQuery()
            ->select($db->quoteName('uefv.fieldvalue'))
            ->from($db->quoteName('#__sportsmanagement_user_extra_fields_values', 'uefv'))
            ->join(
                'INNER',
                $db->quoteName('#__sportsmanagement_user_extra_fields', 'uef') . ' ON uef.id = uefv.field_id'
            )
            ->where($db->quoteName('uefv.jl_id') . ' = :extraFieldClubId')
            ->bind(':extraFieldClubId', $clubId, ParameterType::INTEGER)
            ->where($db->quoteName('uef.name') . ' LIKE :extraFieldName')
            ->bind(':extraFieldName', $fieldPattern, ParameterType::STRING)
            ->where($db->quoteName('uef.template_backend') . ' = :extraFieldTemplate')
            ->bind(':extraFieldTemplate', $templateBackend, ParameterType::STRING);

        try {
            $db->setQuery($query);
            return $db->loadResult();
        } catch (\Throwable $e) {
            $this->administratorApplication()->enqueueMessage(
                Text::sprintf('COM_SPORTSMANAGEMENT_DATABASE_ERROR_FUNCTION_FAILED', $e->getCode(), $e->getMessage()),
                'notice'
            );
            return false;
        }
    }

    /**
     * Save permitted club quick-edit fields for selected rows.
     * @return bool
     */
    public function saveshort(): bool
    {
        $app = $this->administratorApplication();
        $input = $app->getInput();
        $modified = (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format('Y-m-d H:i:s');
        $user = $app->getIdentity();
        $ids = array_values(array_filter(array_map('intval', (array) $input->post->get('cid', [], 'array'))));
        $post = $input->post->getArray();

        if (!$ids) {
            $this->setError(Text::_('COM_SPORTSMANAGEMENT_ADMIN_CLUBS_SAVE_NO_SELECT'));
            return false;
        }

        foreach ($ids as $id) {
            $table = $this->getTable();

            if (!$table->load($id)) {
                return false;
            }

            $table->zipcode = ClubAddressHelper::text($post['zipcode' . $id] ?? $table->zipcode ?? '');
            $table->location = ClubAddressHelper::text($post['location' . $id] ?? $table->location ?? '');
            $table->address = ClubAddressHelper::text($post['address' . $id] ?? $table->address ?? '');
            $table->country = ClubAddressHelper::text($post['country' . $id] ?? $table->country ?? '');
            $table->founded_year = (string) ($post['founded_year' . $id] ?? $table->founded_year ?? '');
            $table->unique_id = (string) ($post['unique_id' . $id] ?? $table->unique_id ?? '');
            $table->new_club_id = (int) ($post['new_club_id' . $id] ?? $table->new_club_id ?? 0);
            $table->name = trim((string) ($post['club_name' . $id] ?? $table->name ?? ''));
            $table->alias = OutputFilter::stringURLSafe($table->name);
            $table->modified = $modified;
            $table->modified_by = (int) $user->id;

            $this->applyCoordinates($table);

            if (!$table->check() || !$table->store()) {
                return false;
            }
        }

        return true;
    }

    /**
     * List teams assigned to the selected club.
     *
     * @param mixed $club_id club_id value.
     * @return array|false
     */
    public function teamsofclub($club_id)
    {
        $clubId = (int) $club_id;
        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select(['t.id', 't.name', 't.club_id', 't.short_name'])
            ->from($db->quoteName('#__sportsmanagement_team', 't'))
            ->where($db->quoteName('t.club_id') . ' = :teamClubId')
            ->bind(':teamClubId', $clubId, ParameterType::INTEGER)
            ->order($db->quoteName('t.name') . ' ASC');
        try {
            $db->setQuery($query);
            return $db->loadObjectList();
        } catch (\Throwable $e) {
            $this->administratorApplication()->enqueueMessage(
                Text::sprintf('COM_SPORTSMANAGEMENT_DATABASE_ERROR_FUNCTION_FAILED', $e->getCode(), $e->getMessage()),
                'notice'
            );
            return false;
        }
    }

    /**
     * Normalise club fields, media and extended data before saving.
     * Accepts string media paths and uses configured placeholder logos when
     * submitted values are empty or malformed. Validate related team and logo
     * requests before the main record or remote image is saved.
     *
     * @param array $data data value.
     * @return array
     */
    protected function prepareSportsManagementData(array $data): array
    {
        $app = $this->administratorApplication();
        $post = $app->getInput()->post->getArray();
        self::prepareTeamAssignments($post);
        $logoRequest = self::prepareClubLogoHistory($post);
        if ($logoRequest['seasons']) {
            SeasonReferenceHelper::assertExisting($this->getDatabase(), $logoRequest['seasons']);
        }

        $params = ComponentHelper::getParams('com_sportsmanagement');

        if (isset($post['copy_jform']) && is_array($post['copy_jform'])) {
            foreach (['logo_big', 'logo_middle', 'logo_small', 'trikot_home', 'trikot_away'] as $fieldName) {
                if (array_key_exists($fieldName, $post['copy_jform'])) {
                    $data[$fieldName] = $post['copy_jform'][$fieldName];
                }
            }
        }

        if (is_string($data['link_logo_big'] ?? null) && trim($data['link_logo_big']) !== '') {
            $downloaded = $this->downloadClubLogo((string) $data['link_logo_big']);

            if ($downloaded !== '') {
                $data['logo_big'] = $downloaded;
            }
        }

        $defaults = [
            'logo_big' => (string) $params->get('ph_logo_big', ''),
            'logo_middle' => (string) $params->get('ph_logo_medium', ''),
            'logo_small' => (string) $params->get('ph_logo_small', ''),
        ];

        foreach ($defaults as $fieldName => $defaultValue) {
            if (!is_string($data[$fieldName] ?? null) || trim($data[$fieldName]) === '') {
                $data[$fieldName] = $defaultValue;
            } else {
                $data[$fieldName] = MediaHelper::getCleanMediaFieldValue((string) $data[$fieldName]);
            }
        }

        foreach (['trikot_home', 'trikot_away'] as $fieldName) {
            if (is_string($data[$fieldName] ?? null) && trim($data[$fieldName]) !== '') {
                $data[$fieldName] = MediaHelper::getCleanMediaFieldValue((string) $data[$fieldName]);
            }
        }

        $data = $this->normaliseClubDate($data, 'founded');
        $data = $this->normaliseClubDate($data, 'dissolved');

        if (array_key_exists('founded', $data) && empty($data['founded_year'])) {
            $data['founded_year'] = 'kein';
        }

        return parent::prepareSportsManagementData($data);
    }

    /**
     * Synchronise submitted club teams, logo history and extra fields.
     * Team assignments and logo history are one InnoDB transaction.
     *
     * @param array $data data value.
     * @param int $id id value.
     * @param bool $isNew isNew value.
     * @return void
     */
    protected function afterSportsManagementSave(array $data, int $id, bool $isNew): void
    {
        $app = $this->administratorApplication();
        $post = $app->getInput()->post->getArray();

        $this->storeClubRelations($post, $id, $isNew);

        (new ExtraFieldsSaveHelper())->saveForEntity($post, $id, 'club', $this->getDatabase());

        $app->setUserState('com_sportsmanagement.club_id', $id);
    }

    /**
     * Check whether a country has postal code data.
     *
     * @param string $country country value.
     * @return bool
     */
    private function countryHasPostalCodes(string $country): bool
    {
        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select('COUNT(*)')
            ->from($db->quoteName('#__sportsmanagement_countries_plz', 'a'))
            ->join('INNER', $db->quoteName('#__sportsmanagement_countries', 'c') . ' ON c.alpha2 = a.country_code')
            ->where($db->quoteName('c.alpha3') . ' = :postalCountry')
            ->bind(':postalCountry', $country, ParameterType::STRING);
        $db->setQuery($query);

        return (int) $db->loadResult() > 0;
    }

    /**
     * Resolve and apply geographical coordinates for a club.
     *
     * @param object $table table value.
     * @return void
     */
    private function applyCoordinates(object $table): void
    {
        $request = ClubAddressHelper::buildRequest([
            'address' => $table->address ?? '',
            'zipcode' => $table->zipcode ?? '',
            'location' => $table->location ?? '',
            'country' => $table->country ?? '',
        ], $this->getDatabase());

        if ($request['query'] === '') {
            return;
        }

        $coords = (new LocationHelper())->resolve($request['query'], $request['countryCode']);

        if (isset($coords['latitude'], $coords['longitude'])) {
            $table->latitude = $coords['latitude'];
            $table->longitude = $coords['longitude'];
        }
    }

    /**
     * Retrieve a validated remote logo under a new unique filename.
     * Preserve existing media shared by other clubs and apply the configured
     * size limit, capped at the shared downloader maximum.
     *
     * @param string $url Remote logo URL.
     * @return string Relative image path, or an empty string on failure.
     */
    private function downloadClubLogo(string $url): string
    {
        $parts = parse_url($url);

        if (!is_array($parts) || !in_array(strtolower((string) ($parts['scheme'] ?? '')), ['http', 'https'], true)) {
            return '';
        }

        $basename = basename((string) ($parts['path'] ?? ''));
        $basename = preg_replace('/[^A-Za-z0-9._-]/', '_', $basename) ?: '';

        if ($basename === '' || $basename === '.' || $basename === '..') {
            return '';
        }

        $extension = strtolower((string) pathinfo($basename, PATHINFO_EXTENSION));

        if (!in_array($extension, ['jpg', 'jpeg', 'png', 'gif', 'webp'], true)) {
            return '';
        }

        $directory = 'images/com_sportsmanagement/database/clubs/large/';
        $maxBytes = min(10240, max(
            1,
            (int) ComponentHelper::getParams('com_sportsmanagement')->get('image_max_size', 120)
        )) * 1024;

        $helper = new RemoteImageDownloadHelper();
        $body = $helper->downloadBytes($url, $maxBytes);

        if ($body === null) {
            return '';
        }

        // A unique filename avoids replacing logos shared by other clubs.
        $info = @getimagesizefromstring($body);
        $extensions = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_GIF => 'gif', IMAGETYPE_WEBP => 'webp'];
        $extension = $extensions[$info[2] ?? 0] ?? null;

        if ($extension === null) {
            return '';
        }

        $stem = substr(pathinfo($basename, PATHINFO_FILENAME), 0, 100);
        $relativePath = $directory . $stem . '-' . bin2hex(random_bytes(12)) . '.' . $extension;

        return $helper->storeNewImage(JPATH_ROOT . '/' . $relativePath, $body)
            ? $relativePath : '';
    }

    /**
     * Normalise a club date field to the database format.
     * Rejects structured values and null bytes; clearing a date also clears
     * its derived year and timestamp to prevent stale metadata.
     *
     * @param array $data data value.
     * @param string $field field value.
     * @return array
     */
    private function normaliseClubDate(array $data, string $field): array
    {
        if (!array_key_exists($field, $data)) {
            return $data;
        }

        $date = SportsManagementDateHelper::validatedSqlDate($data[$field]);
        // Keep the existing NOT NULL schema's historical empty-date convention.
        $data[$field] = $date ?? '0000-00-00';
        $data[$field . '_year'] = $date === null ? '' : substr($date, 0, 4);
        $data[$field . '_timestamp'] = $date === null ? 0 : SportsManagementDateHelper::getTimestamp($date);

        return $data;
    }

    /**
     * Validate the signed SQL identifier range used by club relations.
     *
     * @param mixed $value Raw form identifier.
     * @return int Nonnegative integer without lossy conversion.
     * @throws \InvalidArgumentException For malformed identifiers.
     */
    private static function relationId(mixed $value): int
    {
        if (is_string($value) && strlen($value) <= 64 && preg_match('/^[0-9]+$/D', $value) === 1) {
            $value = filter_var(ltrim($value, '0') ?: '0', FILTER_VALIDATE_INT);
        }

        if (!is_int($value) || $value < 0 || $value > 2147483647) {
            throw new \InvalidArgumentException('Invalid club relation identifier.');
        }

        return $value;
    }

    /**
     * Validate the parallel team form arrays before any database write.
     *
     * Preserve deliberate transfers to another club or to club zero.
     * Require complete fields for each selected row and reject duplicate
     * identifiers and values exceeding the actual team table column lengths.
     *
     * @param array $post Raw administrator POST values.
     * @return array<int,object> Prepared team changes indexed by team ID.
     * @throws \InvalidArgumentException For malformed team rows.
     */
    private static function prepareTeamAssignments(array $post): array
    {
        $ids = $post['team_id'] ?? [];
        if (!is_array($ids) || count($ids) > 500) {
            throw new \InvalidArgumentException('Invalid club team list.');
        }

        if (!$ids) {
            return [];
        }

        foreach (['team_value_id', 'team_short_name', 'club_value_id'] as $field) {
            if (!isset($post[$field]) || !is_array($post[$field])
                || count($post[$field]) !== count($ids)
                || array_diff_key($ids, $post[$field])) {
                throw new \InvalidArgumentException('Incomplete club team fields.');
            }
        }

        $records = [];

        foreach ($ids as $key => $raw) {
            $id = self::relationId($raw);
            if ($id === 0 || isset($records[$id])) {
                throw new \InvalidArgumentException('Invalid or duplicate club team.');
            }

            $names = [];
            foreach (['team_value_id' => 75, 'team_short_name' => 15] as $field => $limit) {
                $value = $post[$field][$key];
                if (!is_string($value) || preg_match('/[\\x00-\\x1F\\x7F]/', $value) === 1
                    || preg_match('//u', $value) !== 1 || mb_strlen(trim($value), 'UTF-8') > $limit) {
                    throw new \InvalidArgumentException('Invalid club team name.');
                }
                $names[$field] = trim($value);
            }

            $alias = OutputFilter::stringURLSafe($names['team_value_id']);
            if (mb_strlen($alias, 'UTF-8') > 75) {
                throw new \InvalidArgumentException('Invalid club team alias length.');
            }

            $records[$id] = (object) [
                'id' => $id,
                'name' => $names['team_value_id'],
                'short_name' => $names['team_short_name'],
                'club_id' => self::relationId($post['club_value_id'][$key]),
                'alias' => $alias,
            ];
        }

        return $records;
    }

    /**
     * Validate selected seasons and the seasonal club logo.
     *
     * Unselected season fields are a no-op. Explicit empty logos clear a
     * selected season's logo; absent or malformed values must not erase it.
     * Strip Joomla media metadata before checking the SQL field length.
     *
     * @param array $post Raw administrator POST values.
     * @return array{seasons: array<int,int>, logo: string} Validated request.
     * @throws \InvalidArgumentException For invalid season IDs or image text.
     */
    private static function prepareClubLogoHistory(array $post): array
    {
        $raw = $post['season_history'] ?? [];
        if (!is_array($raw) || count($raw) > 500) {
            throw new \InvalidArgumentException('Invalid club logo season list.');
        }

        $ids = [];
        foreach ($raw as $value) {
            if ($value === null || $value === '') {
                continue;
            }

            $id = self::relationId($value);
            if ($id > 0) {
                $ids[$id] = $id;
            }
        }

        if (!$ids) {
            return ['seasons' => [], 'logo' => ''];
        }

        $logo = $post['logo_big_history'] ?? null;
        if (!is_string($logo) || strlen($logo) > 8192
            || preg_match('/[\\x00-\\x1F\\x7F]/', $logo) === 1 || preg_match('//u', $logo) !== 1) {
            throw new \InvalidArgumentException('Invalid seasonal club logo.');
        }

        $logo = $logo === '' ? '' : MediaHelper::getCleanMediaFieldValue($logo);
        if (!is_string($logo) || mb_strlen($logo, 'UTF-8') > 255) {
            throw new \InvalidArgumentException('Invalid seasonal club logo length.');
        }

        return ['seasons' => array_values($ids), 'logo' => $logo];
    }

    /**
     * Store the club's team changes and seasonal logos in a single transaction.
     *
     * Before writing, verify that each edited team belongs to this club and
     * each nonzero transfer destination exists. A newly inserted club must
     * not modify the source club's teams when using Save as Copy.
     * The primary club row and optional extra fields remain separate.
     *
     * @param array $post Raw administrator POST values.
     * @param int $clubId Saved club identifier.
     * @param bool $isNew Whether the primary save inserted a new row.
     * @return void
     * @throws \Throwable When validation or relation persistence fails.
     */
    private function storeClubRelations(array $post, int $clubId, bool $isNew): void
    {
        $teams = self::prepareTeamAssignments($post);
        $logos = self::prepareClubLogoHistory($post);

        if ($isNew) {
            $teams = [];
        }

        if (!$teams && !$logos['seasons']) {
            return;
        }

        $db = $this->getDatabase();
        $modified = (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format('Y-m-d H:i:s');
        $modifiedBy = (int) $this->administratorApplication()->getIdentity()->id;
        $db->transactionStart(true);

        try {
            if ($logos['seasons']) {
                SeasonReferenceHelper::assertExisting($db, $logos['seasons']);
            }

            $destinations = [];

            foreach ($teams as $team) {
                $teamId = $team->id;
                $query = $db->createQuery()
                    ->select($db->quoteName('id'))
                    ->from($db->quoteName('#__sportsmanagement_team'))
                    ->where($db->quoteName('id') . ' = :relationTeamId')
                    ->bind(':relationTeamId', $teamId, ParameterType::INTEGER)
                    ->where($db->quoteName('club_id') . ' = :relationClubId')
                    ->bind(':relationClubId', $clubId, ParameterType::INTEGER);
                $db->setQuery($query, 0, 1);

                if ((int) $db->loadResult() !== $teamId) {
                    throw new \RuntimeException('Team is not assigned to the edited club.');
                }

                if ($team->club_id > 0 && $team->club_id !== $clubId) {
                    $destinations[$team->club_id] = $team->club_id;
                }
            }

            foreach ($destinations as $destination) {
                $query = $db->createQuery()
                    ->select($db->quoteName('id'))
                    ->from($db->quoteName('#__sportsmanagement_club'))
                    ->where($db->quoteName('id') . ' = :destinationClubId')
                    ->bind(':destinationClubId', $destination, ParameterType::INTEGER);
                $db->setQuery($query, 0, 1);

                if ((int) $db->loadResult() !== $destination) {
                    throw new \RuntimeException('Destination club does not exist.');
                }
            }

            foreach ($teams as $team) {
                if (!$db->updateObject('#__sportsmanagement_team', $team, 'id', true)) {
                    throw new \RuntimeException('Club team update failed.');
                }
            }

            foreach ($logos['seasons'] as $seasonId) {
                $query = $db->createQuery()
                    ->select($db->quoteName('id'))
                    ->from($db->quoteName('#__sportsmanagement_club_logos'))
                    ->where($db->quoteName('club_id') . ' = :historyClubId')
                    ->bind(':historyClubId', $clubId, ParameterType::INTEGER)
                    ->where($db->quoteName('season_id') . ' = :historySeasonId')
                    ->bind(':historySeasonId', $seasonId, ParameterType::INTEGER);
                $db->setQuery($query, 0, 1);
                $existingId = (int) $db->loadResult();

                $object = (object) [
                    'logo_big' => $logos['logo'],
                    'modified' => $modified,
                    'modified_by' => $modifiedBy,
                ];

                if ($existingId > 0) {
                    $object->id = $existingId;
                    if (!$db->updateObject('#__sportsmanagement_club_logos', $object, 'id', true)) {
                        throw new \RuntimeException('Club logo update failed.');
                    }
                } else {
                    $object->club_id = $clubId;
                    $object->season_id = $seasonId;
                    if (!$db->insertObject('#__sportsmanagement_club_logos', $object)) {
                        throw new \RuntimeException('Club logo insert failed.');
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
