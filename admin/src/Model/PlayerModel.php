<?php
/**
 * Joomla 5/6 administrator model for persons/players.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Administrator\Model;

\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Administrator\Table\PersonTable;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Date\Date;
use Joomla\CMS\Form\Form;
use Joomla\CMS\Filter\OutputFilter;
use Joomla\Filesystem\File;
use Joomla\Registry\Registry;
use Joomla\Database\ParameterType;

/** Native Joomla 5/6 administrator model for persons/players. */
final class PlayerModel extends SportsManagementAdminModel
{
    /** Persist the player extra fields against the final saved person ID. */
    protected function afterSportsManagementSave(array $data, int $id, bool $isNew): void
    {
        $post = $this->administratorApplication()->getInput()->post->getArray();
        (new \Diddipoeler\Component\SportsManagement\Administrator\Helper\ExtraFieldsSaveHelper())->saveForEntity($post, $id, 'player', $this->getDatabase());
        parent::afterSportsManagementSave($data, $id, $isNew);
    }

    /**
     * Load the administrator player edit form with supported image fields.
     *
     * Resolves the Joomla player form, configures its stored person picture
     * placeholder and retains the native Media relative directory. Both
     * Joomla's Media field and the SportsManagement imageselect field need a
     * valid mode, while the latter additionally needs a non-empty "persons"
     * targetfolder for its image-browser and upload dialogs. Malformed media
     * settings fall back to the native Media field instead of the old "0"
     * field type, without weakening the shared image path validation.
     *
     * @param array<string,mixed> $data Player form data passed by Joomla.
     * @param bool $loadData Whether to populate persisted values.
     * @return mixed Joomla player form or false on load failure.
     */
    public function getForm($data = [], $loadData = true)
    {
        Form::addFormPath(JPATH_ADMINISTRATOR . '/components/com_sportsmanagement/forms');
        Form::addFormPath(JPATH_ADMINISTRATOR . '/components/com_sportsmanagement/models/forms');

        $form = $this->loadForm(
            'com_sportsmanagement.player',
            'player',
            ['control' => 'jform', 'load_data' => $loadData]
        );

        if (!$form) {
            return false;
        }

        $params = ComponentHelper::getParams('com_sportsmanagement');
        $mediaTool = trim((string) $params->get('cfg_which_media_tool', 'media'));

        if (!in_array($mediaTool, ['media', 'imageselect'], true)) {
            $mediaTool = 'media';
        }

        if ($form->getField('picture')) {
            $form->setFieldAttribute('picture', 'default', (string) $params->get('ph_player', ''));
            // ImageSelectHelper::getFolder() expects the validated folder
            // type, while the Joomla Media field expects a directory.
            $form->setFieldAttribute('picture', 'targetfolder', 'persons');
            $form->setFieldAttribute('picture', 'directory', 'com_sportsmanagement/database/persons');
            $form->setFieldAttribute('picture', 'type', $mediaTool);
        }

        return $form;
    }

    /**
     * Resolve the native person table for administrator editing.
     *
     * @param string $type type value.
     * @param string $prefix prefix value.
     * @param array $config config value.
     * @return mixed
     */
    public function getTable($type = 'player', $prefix = 'sportsmanagementTable', $config = [])
    {
        if (in_array(strtolower((string) $type), ['player', 'person'], true)) {
            return new PersonTable($this->getDatabase(), true);
        }

        return parent::getTable($type, $prefix, $config);
    }

    /**
     * Find the age group matching a supplied player age.
     *
     * @param mixed $age age value.
     * @return int|false
     */
    public function getAgeGroupID($age)
    {
        if (!is_numeric($age)) {
            return 0;
        }

        $age = max(0, (int) $age);
        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select($db->quoteName('id'))
            ->from($db->quoteName('#__sportsmanagement_agegroup'))
            ->where(':ageMinimum >= ' . $db->quoteName('age_from'))
            ->bind(':ageMinimum', $age, ParameterType::INTEGER)
            ->where(':ageMaximum <= ' . $db->quoteName('age_to'))
            ->bind(':ageMaximum', $age, ParameterType::INTEGER);

        try {
            return (int) $db->setQuery($query, 0, 1)->loadResult();
        } catch (\Throwable $e) {
            $this->setError($e->getMessage());
            return false;
        }
    }

    /**
     * Read person details by person or season-person identifier.
     *
     * @param int $personId personId value.
     * @param int $seasonPersonId seasonPersonId value.
     * @param int $insertHits insertHits value.
     * @return object|false|null
     */
    public function getPerson($personId = 0, $seasonPersonId = 0, $insertHits = 0)
    {
        $personId = max(0, (int) $personId);
        $seasonPersonId = max(0, (int) $seasonPersonId);
        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select('p.*')
            ->from($db->quoteName('#__sportsmanagement_person', 'p'));

        if ($seasonPersonId > 0) {
            $query->join(
                'INNER',
                $db->quoteName('#__sportsmanagement_season_person_id', 'sp')
                . ' ON sp.person_id = p.id'
            )->where($db->quoteName('sp.id') . ' = :seasonPersonId')
                ->bind(':seasonPersonId', $seasonPersonId, ParameterType::INTEGER);
        } elseif ($personId > 0) {
            $query->where($db->quoteName('p.id') . ' = :personId')
                ->bind(':personId', $personId, ParameterType::INTEGER);
        } else {
            return null;
        }

        try {
            return $db->setQuery($query, 0, 1)->loadObject();
        } catch (\Throwable $e) {
            $this->setError($e->getMessage());
            return false;
        }
    }

    /** Update selected person rows from the compact administrator list. */
    public function saveshort(?array $ids = null, ?array $post = null): bool
    {
        $input = $this->administratorApplication()->getInput();
        $ids ??= (array) $input->post->get('cid', [], 'array');
        $post ??= $input->post->getArray();
        $ids = $this->normaliseIds($ids);

        if (!$ids) {
            return true;
        }

        $db = $this->getDatabase();
        $db->transactionStart();

        try {
            foreach ($ids as $id) {
                $row = (object) [
                    'id' => $id,
                    'firstname' => trim((string) ($post['firstname' . $id] ?? '')),
                    'lastname' => trim((string) ($post['lastname' . $id] ?? '')),
                    'nickname' => trim((string) ($post['nickname' . $id] ?? '')),
                    'knvbnr' => trim((string) ($post['knvbnr' . $id] ?? '')),
                    'country' => trim((string) ($post['country' . $id] ?? '')),
                    'position_id' => max(0, (int) ($post['position' . $id] ?? 0)),
                    'agegroup_id' => max(0, (int) ($post['agegroup' . $id] ?? 0)),
                ];

                foreach (['birthday', 'deathday'] as $field) {
                    $raw = trim((string) ($post[$field . $id] ?? ''));

                    if ($raw === '' || str_contains($raw, chr(0)) || str_starts_with($raw, '0000-00-00')) {
                        continue;
                    }

                    [$date, $timestamp] = $this->normaliseDate($raw);

                    if ($date !== null) {
                        $row->{$field} = $date;
                        $row->{$field . '_timestamp'} = $timestamp;
                    }
                }

                $db->updateObject('#__sportsmanagement_person', $row, 'id');
            }

            $db->transactionCommit();
            return true;
        } catch (\Throwable $e) {
            $db->transactionRollback();
            $this->setError($e->getMessage());
            return false;
        }
    }

    /**
     * Import persons from a semicolon separated CSV upload.
     *
     * CSV headers are explicitly mapped; request-controlled column names are
     * never interpolated into SQL.
     */
    public function importupload(array $post = [], ?array $file = null): bool
    {
        $input = $this->administratorApplication()->getInput();
        $file ??= (array) $input->files->get('fileToUpload', [], 'array');

        if (empty($file['name']) || empty($file['tmp_name']) || (int) ($file['error'] ?? 0) !== UPLOAD_ERR_OK) {
            $this->setError('No valid CSV upload was received.');
            return false;
        }

        $size = (int) ($file['size'] ?? @filesize((string) $file['tmp_name']));

        if ($size <= 0 || $size > 5 * 1024 * 1024) {
            $this->setError('The CSV upload is empty or exceeds 5 MB.');
            return false;
        }

        $safeName = preg_replace('/[^A-Za-z0-9._-]+/', '_', basename((string) $file['name']));

        if ($safeName === '' || strtolower(pathinfo($safeName, PATHINFO_EXTENSION)) !== 'csv') {
            $this->setError('Only CSV files are accepted.');
            return false;
        }

        $targetDir = JPATH_ROOT . '/tmp';

        if (!is_dir($targetDir) && !@mkdir($targetDir, 0755, true) && !is_dir($targetDir)) {
            $this->setError('The Joomla temporary directory is unavailable.');
            return false;
        }

        $target = $targetDir . '/' . uniqid('jsm-players-', true) . '-' . $safeName;

        try {
            if (!File::upload((string) $file['tmp_name'], $target)) {
                $this->setError('Unable to store the uploaded CSV file.');
                return false;
            }

            return $this->importCsvFile($target);
        } catch (\Throwable $e) {
            $this->setError($e->getMessage());
            return false;
        } finally {
            if (is_file($target)) {
                @unlink($target);
            }
        }
    }

    /** Assign selected people as players, staff or referees. */
    public function storeAssign(array $post): bool
    {
        $app = $this->administratorApplication();
        $option = 'com_sportsmanagement';
        $projectId = max(0, (int) ($post['project_id'] ?? $app->getUserState($option . '.pid', 0)));
        $teamId = max(0, (int) ($post['team_id'] ?? $app->getUserState($option . '.team_id', 0)));
        $seasonId = max(0, (int) ($post['season_id'] ?? $app->getUserState($option . '.season_id', 0)));
        $personType = max(0, (int) ($post['persontype'] ?? 0));
        $ids = $this->normaliseIds((array) ($post['cid'] ?? []));

        if (!$ids || $seasonId <= 0 || !in_array($personType, [1, 2, 3], true)) {
            return true;
        }

        if ($personType !== 3 && $teamId <= 0) {
            $this->setError('A team is required for player or staff assignment.');
            return false;
        }

        $db = $this->getDatabase();
        $now = (new Date('now', new \DateTimeZone('UTC')))->toSql();
        $userId = (int) $app->getIdentity()->id;
        $db->transactionStart();

        try {
            foreach ($ids as $personId) {
                $person = $this->getPerson($personId);

                if (!$person) {
                    continue;
                }

                if ($personType === 3) {
                    $seasonPersonId = $this->ensureSeasonPerson(
                        $personId,
                        $seasonId,
                        3,
                        (string) ($person->picture ?? ''),
                        $now,
                        $userId
                    );
                    $this->ensureProjectReferee($projectId, $seasonPersonId, $now, $userId);
                    continue;
                }

                $this->ensureSeasonTeamPerson(
                    $personId,
                    $teamId,
                    $seasonId,
                    $personType,
                    (string) ($person->picture ?? ''),
                    $now,
                    $userId
                );

                if ($projectId > 0) {
                    $projectPositionId = $this->findProjectPosition($projectId, (int) ($person->position_id ?? 0));
                    $this->ensurePersonProjectPosition(
                        $personId,
                        $projectId,
                        $projectPositionId,
                        $personType,
                        $now,
                        $userId
                    );
                }
            }

            $db->transactionCommit();
            return true;
        } catch (\Throwable $e) {
            $db->transactionRollback();
            $this->setError($e->getMessage());
            return false;
        }
    }

    /**
     * Normalise player names, aliases and date fields before saving.
     *
     * @param array $data data value.
     * @return array
     */
    protected function prepareSportsManagementData(array $data): array
    {
        $parts = [trim((string) ($data['firstname'] ?? '')), trim((string) ($data['lastname'] ?? ''))];

        if (empty($data['alias'])) {
            $data['alias'] = OutputFilter::stringURLSafe(implode(' ', $parts));
        } else {
            $data['alias'] = OutputFilter::stringURLSafe((string) $data['alias']);
        }

        foreach (['birthday', 'deathday'] as $field) {
            $raw = trim((string) ($data[$field] ?? ''));
            [$date, $timestamp] = $this->normaliseDate($raw);
            $data[$field] = $date;
            $data[$field . '_timestamp'] = $timestamp;
        }

        $input = $this->administratorApplication()->getInput();

        foreach (['extended', 'extendeduser'] as $field) {
            $values = $input->post->get($field, [], 'array');

            if ($values) {
                $registry = new Registry();
                $registry->loadArray($values);
                $data[$field] = $registry->toString();
            }
        }

        return $data;
    }

    /**
     * Import person records from an uploaded CSV document.
     *
     * @param string $path path value.
     * @return bool
     */
    private function importCsvFile(string $path): bool
    {
        $handle = @fopen($path, 'rb');

        if (!$handle) {
            $this->setError('Unable to read the uploaded CSV file.');
            return false;
        }

        $header = fgetcsv($handle, 0, ';');

        if (!is_array($header) || !$header) {
            fclose($handle);
            $this->setError('The CSV file does not contain a header row.');
            return false;
        }

        $headerMap = [
            'firstname' => 'firstname',
            'lastname' => 'lastname',
            'nickname' => 'nickname',
            'birthday' => 'birthday',
            'country' => 'country',
            'knvbnr' => 'knvbnr',
            'licence/registrationn' => 'knvbnr',
            'licence' => 'knvbnr',
            'gender' => 'gender',
            'email' => 'email',
            'phone' => 'phone',
            'mobile' => 'mobile',
            'sports_type_id' => 'sports_type_id',
            'position_id' => 'position_id',
            'agegroup_id' => 'agegroup_id',
        ];
        $columns = [];

        foreach ($header as $index => $name) {
            $normalised = strtolower(trim((string) $name));

            if (isset($headerMap[$normalised])) {
                $columns[(int) $index] = $headerMap[$normalised];
            }
        }

        if (!in_array('firstname', $columns, true) && !in_array('lastname', $columns, true)) {
            fclose($handle);
            $this->setError('The CSV header must contain firstname or lastname.');
            return false;
        }

        $db = $this->getDatabase();
        $db->transactionStart();

        try {
            while (($row = fgetcsv($handle, 0, ';')) !== false) {
                $data = [];

                foreach ($columns as $index => $column) {
                    $data[$column] = trim((string) ($row[$index] ?? ''));
                }

                if (($data['firstname'] ?? '') === '' && ($data['lastname'] ?? '') === '') {
                    continue;
                }

                if ($this->personAlreadyExists($data)) {
                    continue;
                }

                if (!empty($data['birthday'])) {
                    [$date] = $this->normaliseDate((string) $data['birthday']);
                    $data['birthday'] = $date;
                }

                foreach (['gender', 'sports_type_id', 'position_id', 'agegroup_id'] as $integerField) {
                    if (array_key_exists($integerField, $data)) {
                        $data[$integerField] = max(0, (int) $data[$integerField]);
                    }
                }

                $data['alias'] = OutputFilter::stringURLSafe(
                    trim(($data['firstname'] ?? '') . ' ' . ($data['lastname'] ?? ''))
                );
                $data['published'] = 1;
                $databaseWriteRecord1 = (object) $data;
                $db->insertObject('#__sportsmanagement_person', $databaseWriteRecord1);
            }

            fclose($handle);
            $db->transactionCommit();
            return true;
        } catch (\Throwable $e) {
            fclose($handle);
            $db->transactionRollback();
            throw $e;
        }
    }

    /**
     * Check whether a player record already exists in the database.
     *
     * @param array $data data value.
     * @return bool
     */
    private function personAlreadyExists(array $data): bool
    {
        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select('id')
            ->from($db->quoteName('#__sportsmanagement_person'));

        if (!empty($data['knvbnr'])) {
            $registrationNumber = (string) $data['knvbnr'];
            $query->where($db->quoteName('knvbnr') . ' = :registrationNumber')
                ->bind(':registrationNumber', $registrationNumber, ParameterType::STRING);
        } else {
            $firstname = (string) ($data['firstname'] ?? '');
            $lastname = (string) ($data['lastname'] ?? '');
            $query->where($db->quoteName('firstname') . ' = :duplicateFirstname')
                ->bind(':duplicateFirstname', $firstname, ParameterType::STRING)
                ->where($db->quoteName('lastname') . ' = :duplicateLastname')
                ->bind(':duplicateLastname', $lastname, ParameterType::STRING);

            if (!empty($data['birthday'])) {
                [$date] = $this->normaliseDate((string) $data['birthday']);

                if ($date !== null) {
                    $query->where($db->quoteName('birthday') . ' = :duplicateBirthday')
                        ->bind(':duplicateBirthday', $date, ParameterType::STRING);
                }
            }
        }

        return (bool) $db->setQuery($query, 0, 1)->loadResult();
    }

    /**
     * Find or create a person's seasonal team relation.
     *
     * @param int $personId personId value.
     * @param int $teamId teamId value.
     * @param int $seasonId seasonId value.
     * @param int $personType personType value.
     * @param string $picture picture value.
     * @param string $now now value.
     * @param int $userId userId value.
     * @return int
     */
    private function ensureSeasonTeamPerson(
        int $personId,
        int $teamId,
        int $seasonId,
        int $personType,
        string $picture,
        string $now,
        int $userId
    ): int {
        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select('id')
            ->from($db->quoteName('#__sportsmanagement_season_team_person_id'))
            ->where($db->quoteName('person_id') . ' = :teamPersonId')
            ->bind(':teamPersonId', $personId, ParameterType::INTEGER)
            ->where($db->quoteName('team_id') . ' = :teamId')
            ->bind(':teamId', $teamId, ParameterType::INTEGER)
            ->where($db->quoteName('season_id') . ' = :teamSeasonId')
            ->bind(':teamSeasonId', $seasonId, ParameterType::INTEGER)
            ->where($db->quoteName('persontype') . ' = :teamPersonType')
            ->bind(':teamPersonType', $personType, ParameterType::INTEGER);
        $id = (int) $db->setQuery($query, 0, 1)->loadResult();
        $row = (object) [
            'id' => $id,
            'person_id' => $personId,
            'team_id' => $teamId,
            'season_id' => $seasonId,
            'persontype' => $personType,
            'picture' => $picture,
            'active' => 1,
            'published' => 1,
            'modified' => $now,
            'modified_by' => $userId,
        ];

        if ($id > 0) {
            $db->updateObject('#__sportsmanagement_season_team_person_id', $row, 'id');
            return $id;
        }

        unset($row->id);
        $db->insertObject('#__sportsmanagement_season_team_person_id', $row);
        return (int) $db->insertid();
    }

    /**
     * Find or create a person's season membership.
     *
     * @param int $personId personId value.
     * @param int $seasonId seasonId value.
     * @param int $personType personType value.
     * @param string $picture picture value.
     * @param string $now now value.
     * @param int $userId userId value.
     * @return int
     */
    private function ensureSeasonPerson(
        int $personId,
        int $seasonId,
        int $personType,
        string $picture,
        string $now,
        int $userId
    ): int {
        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select('id')
            ->from($db->quoteName('#__sportsmanagement_season_person_id'))
            ->where($db->quoteName('person_id') . ' = :seasonPersonPersonId')
            ->bind(':seasonPersonPersonId', $personId, ParameterType::INTEGER)
            ->where($db->quoteName('season_id') . ' = :seasonPersonSeasonId')
            ->bind(':seasonPersonSeasonId', $seasonId, ParameterType::INTEGER)
            ->where($db->quoteName('persontype') . ' = :seasonPersonType')
            ->bind(':seasonPersonType', $personType, ParameterType::INTEGER);
        $id = (int) $db->setQuery($query, 0, 1)->loadResult();
        $row = (object) [
            'id' => $id,
            'person_id' => $personId,
            'team_id' => 0,
            'season_id' => $seasonId,
            'persontype' => $personType,
            'picture' => $picture,
            'published' => 1,
            'modified' => $now,
            'modified_by' => $userId,
        ];

        if ($id > 0) {
            $db->updateObject('#__sportsmanagement_season_person_id', $row, 'id');
            return $id;
        }

        unset($row->id);
        $db->insertObject('#__sportsmanagement_season_person_id', $row);
        return (int) $db->insertid();
    }

    /**
     * Ensure a project referee entry exists for a season person.
     *
     * @param int $projectId projectId value.
     * @param int $seasonPersonId seasonPersonId value.
     * @param string $now now value.
     * @param int $userId userId value.
     * @return void
     */
    private function ensureProjectReferee(int $projectId, int $seasonPersonId, string $now, int $userId): void
    {
        if ($projectId <= 0 || $seasonPersonId <= 0) {
            return;
        }

        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select('id')
            ->from($db->quoteName('#__sportsmanagement_project_referee'))
            ->where($db->quoteName('project_id') . ' = :refereeProjectId')
            ->bind(':refereeProjectId', $projectId, ParameterType::INTEGER)
            ->where($db->quoteName('person_id') . ' = :refereePersonId')
            ->bind(':refereePersonId', $seasonPersonId, ParameterType::INTEGER);
        $id = (int) $db->setQuery($query, 0, 1)->loadResult();
        $row = (object) [
            'id' => $id,
            'project_id' => $projectId,
            'person_id' => $seasonPersonId,
            'published' => 1,
            'modified' => $now,
            'modified_by' => $userId,
        ];

        if ($id > 0) {
            $db->updateObject('#__sportsmanagement_project_referee', $row, 'id');
        } else {
            unset($row->id);
            $db->insertObject('#__sportsmanagement_project_referee', $row);
        }
    }

    /**
     * Find the project position mapping for a sport position.
     *
     * @param int $projectId projectId value.
     * @param int $positionId positionId value.
     * @return int
     */
    private function findProjectPosition(int $projectId, int $positionId): int
    {
        if ($projectId <= 0 || $positionId <= 0) {
            return 0;
        }

        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select('id')
            ->from($db->quoteName('#__sportsmanagement_project_position'))
            ->where($db->quoteName('project_id') . ' = :positionProjectId')
            ->bind(':positionProjectId', $projectId, ParameterType::INTEGER)
            ->where($db->quoteName('position_id') . ' = :positionId')
            ->bind(':positionId', $positionId, ParameterType::INTEGER);

        return (int) $db->setQuery($query, 0, 1)->loadResult();
    }

    /**
     * Ensure the person's project-position assignment exists.
     *
     * @param int $personId personId value.
     * @param int $projectId projectId value.
     * @param int $projectPositionId projectPositionId value.
     * @param int $personType personType value.
     * @param string $now now value.
     * @param int $userId userId value.
     * @return void
     */
    private function ensurePersonProjectPosition(
        int $personId,
        int $projectId,
        int $projectPositionId,
        int $personType,
        string $now,
        int $userId
    ): void {
        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select('id')
            ->from($db->quoteName('#__sportsmanagement_person_project_position'))
            ->where($db->quoteName('person_id') . ' = :projectPersonId')
            ->bind(':projectPersonId', $personId, ParameterType::INTEGER)
            ->where($db->quoteName('project_id') . ' = :personProjectId')
            ->bind(':personProjectId', $projectId, ParameterType::INTEGER)
            ->where($db->quoteName('persontype') . ' = :projectPersonType')
            ->bind(':projectPersonType', $personType, ParameterType::INTEGER);
        $id = (int) $db->setQuery($query, 0, 1)->loadResult();
        $row = (object) [
            'id' => $id,
            'person_id' => $personId,
            'project_id' => $projectId,
            'project_position_id' => $projectPositionId,
            'persontype' => $personType,
            'published' => 1,
            'modified' => $now,
            'modified_by' => $userId,
        ];

        if ($id > 0) {
            $db->updateObject('#__sportsmanagement_person_project_position', $row, 'id');
        } else {
            unset($row->id);
            $db->insertObject('#__sportsmanagement_person_project_position', $row);
        }
    }

    /**
     * Normalise an imported date and timestamp pair.
     * Rejects embedded null bytes and invalid calendar dates rather than
     * accepting PHP's automatic rollover into another month.
     *
     * @param string $raw raw value.
     * @return array{0:string|null,1:int}
     */
    private function normaliseDate(string $raw): array
    {
        $raw = trim($raw);

        if ($raw === '' || str_starts_with($raw, '0000-00-00')) {
            return [null, 0];
        }

        foreach (['!Y-m-d', '!d-m-Y', '!d.m.Y'] as $format) {
            $date = \DateTimeImmutable::createFromFormat($format, $raw);

            if ($date instanceof \DateTimeImmutable) {
                $errors = \DateTimeImmutable::getLastErrors();
                if ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0)) {
                    return [null, 0];
                }
                return [$date->format('Y-m-d'), $date->getTimestamp()];
            }
        }

        $timestamp = strtotime($raw);

        return $timestamp === false ? [null, 0] : [date('Y-m-d', $timestamp), $timestamp];
    }

    /**
     * Normalise selected player IDs without lossy conversion.
     * Accepts positive integers and decimal strings, including zero-padded
     * values, and rejects nested values, partial numbers and overflow.
     *
     * @param array $ids ids value.
     * @return array<int>
     */
    private function normaliseIds(array $ids): array
    {
        $result = [];

        foreach ($ids as $value) {
            if (!is_int($value) && !is_string($value)) {
                continue;
            }

            if (is_string($value)) {
                $value = trim($value);
                if (strlen($value) > 64 || preg_match('/^[0-9]+$/D', $value) !== 1) {
                    continue;
                }
                $value = ltrim($value, '0');
            }

            $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($id !== false) {
                $result[$id] = $id;
            }
        }

        return array_values($result);
    }
}
