<?php
/**
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Administrator\Model;

\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Administrator\Helper\ExtraFieldsSaveHelper;
use Diddipoeler\Component\SportsManagement\Administrator\Helper\SeasonReferenceHelper;
use Diddipoeler\Component\SportsManagement\Administrator\Helper\SportsManagementDatabaseResolver;
use Diddipoeler\Component\SportsManagement\Administrator\Helper\SportsManagementDateHelper;
use Diddipoeler\Component\SportsManagement\Administrator\Service\SportsManagementAdministratorApplicationResolver;
use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Date\Date;
use Joomla\CMS\Factory;
use Joomla\CMS\Form\FormFactoryInterface;
use Joomla\CMS\MVC\Factory\MVCFactoryInterface;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use Joomla\Registry\Registry;

/**
 * Native Joomla 5/6 administrator model for playground editing and reads.
 */
final class PlaygroundModel extends SportsManagementAdminModel
{
    /**
     * Resolve the native playground table on the model's active database connection.
     * Preserve Joomla's factory for custom table names, prefixes and options.
     * @param string $name Requested table name, or empty for the default.
     * @param string $prefix Optional table prefix.
     * @param array $options Optional factory configuration.
     * @return mixed Native table or parent factory result.
     */
    public function getTable($name = '', $prefix = '', $options = [])
    {
        if (is_string($name) && ($name === '' || strcasecmp($name, 'Playground') === 0)
            && in_array($prefix, ['', 'Administrator', 'sportsmanagementTable'], true)
            && $options === []) {
            $table = new \Diddipoeler\Component\SportsManagement\Administrator\Table\PlaygroundTable($this->getDatabase(), true);
            if (method_exists($this, 'shouldUseExceptions') && $this->shouldUseExceptions()) {
                $table->setUseExceptions(true);
            }
            return $table;
        }

        return parent::getTable($name, $prefix, $options);
    }

    public static $playground = null;
    public static int $cfg_which_database = 0;

    private static ?DatabaseInterface $database = null;
    private static int $cachedPlaygroundId = 0;

    /**
     * Initialise the playground model and configured database and form services.
     *
     * @param mixed $config config value.
     * @param ?MVCFactoryInterface $factory factory value.
     * @param ?FormFactoryInterface $formFactory formFactory value.
     */
    public function __construct(
        $config = [],
        ?MVCFactoryInterface $factory = null,
        ?FormFactoryInterface $formFactory = null
    ) {
        parent::__construct($config, $factory, $formFactory);

        $app = $this->administratorApplication();
        $input = $app->getInput();
        self::$cfg_which_database = max(
            0,
            $input->getInt(
                'cfg_which_database',
                (int) $app->getUserState('com_sportsmanagement.cfg_which_database', 0)
            )
        );

        try {
            self::$database = (new SportsManagementDatabaseResolver())->resolve(
                self::$cfg_which_database,
                $this->getDatabase()
            );
        } catch (\Throwable) {
            self::$database = null;
        }
    }

    /**
     * Load the playground edit form with an approved picture field type.
     *
     * Retains the Joomla Media form for empty or unsupported configured
     * types instead of allowing obsolete values to instantiate unavailable
     * field classes. The playground XML definition already provides the
     * image handler's safe targetfolder="playgrounds" for imageselect mode.
     *
     * @param array<string,mixed> $data Existing playground values.
     * @param bool $loadData Whether to populate persisted edit values.
     * @return mixed Joomla playground form or false if loading failed.
     */
    public function getForm($data = [], $loadData = true)
    {
        $form = parent::getForm($data, $loadData);

        if ($form) {
            $mediaTool = trim((string) ComponentHelper::getParams('com_sportsmanagement')
                ->get('cfg_which_media_tool', 'media'));

            if (!in_array($mediaTool, ['media', 'imageselect'], true)) {
                $mediaTool = 'media';
            }

            $form->setFieldAttribute('picture', 'type', $mediaTool);
        }

        return $form;
    }

    /**
     * Load playground logo history for the selected season.
     *
     * @param mixed $playground_id playground id value.
     * @param mixed $season_id season id value.
     * @param mixed $logoonly logoonly value.
     * @return array
     */
    public function getlogohistoryPlayground($playground_id = 0, $season_id = 0, $logoonly = false): array
    {
        $playgroundId = max(0, (int) $playground_id);
        $seasonId = max(0, (int) $season_id);
        $db = $this->getDatabase();

        $query = $db->createQuery()
            ->select([
                $db->quoteName('cl.id'),
                $db->quoteName('cl.playground_id'),
                $db->quoteName('cl.season_id'),
                $db->quoteName('cl.logo_big'),
                $db->quoteName('cl.modified'),
                $db->quoteName('cl.modified_by'),
                $db->quoteName('se.name', 'seasonname'),
            ])
            ->from($db->quoteName('#__sportsmanagement_playground_logos', 'cl'))
            ->join(
                'INNER',
                $db->quoteName('#__sportsmanagement_season', 'se')
                . ' ON ' . $db->quoteName('se.id') . ' = ' . $db->quoteName('cl.season_id')
            )
            ->order($db->quoteName('se.name') . ' DESC');

        if ($playgroundId > 0) {
            $query->where($db->quoteName('cl.playground_id') . ' = :playgroundId')
                ->bind(':playgroundId', $playgroundId, ParameterType::INTEGER);
        }

        if ($seasonId > 0) {
            $query->where($db->quoteName('cl.season_id') . ' = :seasonId')
                ->bind(':seasonId', $seasonId, ParameterType::INTEGER);
        }

        try {
            $db->setQuery($query);
            $rows = $db->loadObjectList() ?: [];
        } catch (\Throwable) {
            return [];
        }

        if ($logoonly) {
            return array_values(
                array_filter(
                    array_map(static fn($row): string => (string) ($row->logo_big ?? ''), $rows)
                )
            );
        }

        return $rows;
    }

    /**
     * Load stored playground description and notice records.
     *
     * @param mixed $playground_id playground id value.
     * @return array
     */
    public function getPlaygroundNotic($playground_id): array
    {
        $playgroundId = max(0, (int) $playground_id);
        if ($playgroundId <= 0) {
            return [];
        }

        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select('*')
            ->from($db->quoteName('#__sportsmanagement_playground_details'))
            ->where($db->quoteName('playground_id') . ' = :playgroundId')
            ->bind(':playgroundId', $playgroundId, ParameterType::INTEGER)
            ->order($db->quoteName('date_von') . ' DESC');

        try {
            $db->setQuery($query);
            return $db->loadObjectList() ?: [];
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * Build a display address from current playground metadata.
     * @return string|null
     */
    public function getAddressString(): ?string
    {
        $playground = self::getPlayground();

        if (!$playground) {
            return null;
        }

        $parts = [];
        foreach (['address', 'state'] as $field) {
            $value = trim((string) ($playground->{$field} ?? ''));
            if ($value !== '') {
                $parts[] = $value;
            }
        }

        $city = trim((string) ($playground->city ?? $playground->location ?? ''));
        $zipcode = trim((string) ($playground->zipcode ?? ''));
        if ($city !== '') {
            $parts[] = trim($zipcode . ' ' . $city);
        }

        $country = trim((string) ($playground->country ?? ''));
        if ($country !== '') {
            if (!class_exists('JSMCountries', false)) {
                $countriesHelper = JPATH_SITE . '/components/com_sportsmanagement/helpers/countries.php';

                if (is_file($countriesHelper)) {
                    require_once $countriesHelper;
                }
            }

            $parts[] = class_exists('JSMCountries', false)
                ? (string) \JSMCountries::getShortCountryName($country)
                : $country;
        }

        return implode(', ', array_filter($parts, static fn($value): bool => $value !== ''));
    }

    /**
     * Load and cache playground details by identifier.
     *
     * @param mixed $pgid pgid value.
     * @param mixed $inserthits inserthits value.
     * @return object|null
     */
    public static function getPlayground($pgid = 0, $inserthits = 0)
    {
        $app = self::backendApplication();
        $input = $app->getInput();
        $playgroundId = max(0, (int) $pgid);

        if ($playgroundId <= 0) {
            $playgroundId = max(0, $input->getInt('pgid', $input->getInt('id', 0)));
        }

        if ($playgroundId <= 0) {
            return null;
        }

        self::updateHits($playgroundId, $inserthits);

        if (self::$playground !== null && self::$cachedPlaygroundId === $playgroundId) {
            return self::$playground;
        }

        $db = self::getStaticDatabase();
        $query = $db->createQuery()
            ->select('*')
            ->from($db->quoteName('#__sportsmanagement_playground'))
            ->where($db->quoteName('id') . ' = :playgroundId')
            ->bind(':playgroundId', $playgroundId, ParameterType::INTEGER);

        $db->setQuery($query, 0, 1);
        self::$playground = $db->loadObject();
        self::$cachedPlaygroundId = self::$playground ? $playgroundId : 0;

        return self::$playground;
    }

    /**
     * Increment playground view counts when requested.
     *
     * @param mixed $pgid pgid value.
     * @param mixed $inserthits inserthits value.
     * @return void
     */
    public static function updateHits($pgid = 0, $inserthits = 0): void
    {
        $playgroundId = max(0, (int) $pgid);

        if (!$inserthits || $playgroundId <= 0) {
            return;
        }

        $db = self::getStaticDatabase();
        $query = $db->createQuery()
            ->update($db->quoteName('#__sportsmanagement_playground'))
            ->set($db->quoteName('hits') . ' = ' . $db->quoteName('hits') . ' + 1')
            ->where($db->quoteName('id') . ' = :playgroundId')
            ->bind(':playgroundId', $playgroundId, ParameterType::INTEGER);

        $db->setQuery($query);
        $db->execute();
    }

    /**
     * List future or past matches at the selected playground.
     *
     * @param mixed $project project value.
     * @param mixed $pgid pgid value.
     * @param mixed $played played value.
     * @param mixed $allproject allproject value.
     * @return array
     */
    public function getNextGames($project = 0, $pgid = 0, $played = 0, $allproject = 0): array
    {
        $projectId = max(0, (int) $project);
        $playgroundId = max(0, (int) $pgid);
        $playground = self::getPlayground($playgroundId);

        if (!$playground || (int) $playground->id <= 0) {
            return [];
        }

        $matchPlaygroundId = (int) $playground->id;
        $matchTimestamp = time();
        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select([
                $db->quoteName('m.id'),
                $db->quoteName('m.match_date'),
                $db->quoteName('m.projectteam1_id'),
                $db->quoteName('m.projectteam2_id'),
                $db->quoteName('m.team1_result'),
                $db->quoteName('m.team2_result'),
                $db->quoteName('m.time_present'),
                $db->quoteName('p.name', 'project_name'),
                $db->quoteName('st1.team_id', 'team1'),
                $db->quoteName('st2.team_id', 'team2'),
            ])
            ->from($db->quoteName('#__sportsmanagement_match', 'm'))
            ->join(
                'INNER',
                $db->quoteName('#__sportsmanagement_project_team', 'tj')
                . ' ON ' . $db->quoteName('tj.id') . ' = ' . $db->quoteName('m.projectteam1_id')
            )
            ->join(
                'INNER',
                $db->quoteName('#__sportsmanagement_project_team', 'tj2')
                . ' ON ' . $db->quoteName('tj2.id') . ' = ' . $db->quoteName('m.projectteam2_id')
            )
            ->join(
                'INNER',
                $db->quoteName('#__sportsmanagement_project', 'p')
                . ' ON ' . $db->quoteName('p.id') . ' = ' . $db->quoteName('tj.project_id')
            )
            ->join(
                'INNER',
                $db->quoteName('#__sportsmanagement_season_team_id', 'st1')
                . ' ON ' . $db->quoteName('st1.id') . ' = ' . $db->quoteName('tj.team_id')
            )
            ->join(
                'INNER',
                $db->quoteName('#__sportsmanagement_season_team_id', 'st2')
                . ' ON ' . $db->quoteName('st2.id') . ' = ' . $db->quoteName('tj2.team_id')
            )
            ->where($db->quoteName('m.playground_id') . ' = :playgroundId')
            ->bind(':playgroundId', $matchPlaygroundId, ParameterType::INTEGER)
            ->where($db->quoteName('m.published') . ' = 1')
            ->where($db->quoteName('p.published') . ' = 1')
            ->where(
                $db->quoteName('m.match_timestamp')
                . ($played ? ' < ' : ' > ')
                . ' :matchTimestamp'
            )
            ->bind(':matchTimestamp', $matchTimestamp, ParameterType::INTEGER)
            ->order($db->quoteName('m.match_date') . ' ASC');

        if ($projectId > 0 && !$allproject) {
            $query->where($db->quoteName('p.id') . ' = :projectId')
                ->bind(':projectId', $projectId, ParameterType::INTEGER);
        }

        try {
            $db->setQuery($query);
            $rows = $db->loadObjectList() ?: [];

            foreach ($rows as $row) {
                $row->time_present = self::formatTimePresent($row->time_present ?? null);
            }

            return $rows;
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * Normalise submitted playground media and other save fields.
     * Validate the optional picture as text and retain deliberate empty selections.
     *
     * @param array $data data value.
     * @return array
     */
    protected function prepareSportsManagementData(array $data): array
    {
        $post = $this->administratorApplication()->getInput()->post->getArray();

        $this->prepareDetailRecords($post);
        $logoRequest = self::prepareLogoHistory($post);
        if ($logoRequest['seasons']) {
            SeasonReferenceHelper::assertExisting($this->getDatabase(), $logoRequest['seasons']);
        }

        $data = $this->prepareOptionalPicture($data, $post);

        $data['max_visitors'] = max(0, (int) ($data['max_visitors'] ?? 0));
        $data['max_visitors_int'] = max(0, (int) ($data['max_visitors_int'] ?? 0));

        foreach (['extended', 'extendeduser'] as $field) {
            if (isset($post[$field]) && is_array($post[$field])) {
                $registry = new Registry();
                $registry->loadArray($post[$field]);
                $data[$field] = (string) $registry;
            }
        }

        return $data;
    }

    /**
     * Persist playground details, logos and extended data after saving.
     *
     * @param array $data data value.
     * @param int $id id value.
     * @param bool $isNew isNew value.
     * @return void
     */
    protected function afterSportsManagementSave(array $data, int $id, bool $isNew): void
    {
        if ($id <= 0) {
            return;
        }

        self::$playground = null;
        self::$cachedPlaygroundId = 0;

        $app = $this->administratorApplication();
        $post = $app->getInput()->post->getArray();

        $this->storePlaygroundHistory($post, $id, $data);

        try {
            (new ExtraFieldsSaveHelper())->save($post, $id, $this->getDatabase());
        } catch (\Throwable) {
            // Extra-field persistence must not invalidate the saved playground.
        }

        $app->setUserState('com_sportsmanagement.playground_id', $id);
    }

    /**
     * Store date-scoped playground details and seasonal logos together.
     * Validate both submissions before writing and verify existing detail
     * ownership. Commit both InnoDB history tables in one transaction.
     * The main playground and optional extra fields remain separate.
     *
     * @param array $post post value.
     * @param int $playgroundId playgroundId value.
     * @param array $data data value.
     * @return void
     */
    private function storePlaygroundHistory(array $post, int $playgroundId, array $data): void
    {
        $records = $this->prepareDetailRecords($post);
        $logos = self::prepareLogoHistory($post);

        if (!$records && !$logos['seasons']) {
            return;
        }

        $db = $this->getDatabase();
        $modified = (string) ($data['modified'] ?? (new Date('now', new \DateTimeZone('UTC')))->toSql());
        $modifiedBy = (int) ($data['modified_by'] ?? ($this->administratorApplication()->getIdentity()?->id ?? 0));

        $db->transactionStart(true);

        try {
            if ($logos['seasons']) {
                SeasonReferenceHelper::assertExisting($db, $logos['seasons']);
            }

            // Validate ownership of every existing history row before writes.
            foreach ($records as $record) {
                if (!isset($record->id)) {
                    continue;
                }

                $detailId = $record->id;
                $query = $db->createQuery()
                    ->select($db->quoteName('id'))
                    ->from($db->quoteName('#__sportsmanagement_playground_details'))
                    ->where($db->quoteName('id') . ' = :detailId')
                    ->bind(':detailId', $detailId, ParameterType::INTEGER)
                    ->where($db->quoteName('playground_id') . ' = :playgroundId')
                    ->bind(':playgroundId', $playgroundId, ParameterType::INTEGER);
                $db->setQuery($query, 0, 1);

                if ((int) $db->loadResult() !== $detailId) {
                    throw new \RuntimeException('Playground detail does not belong to this playground.');
                }
            }

            foreach ($records as $record) {
                $record->modified = $modified;
                $record->modified_by = $modifiedBy;

                if (isset($record->id)) {
                    // Do not change the owner of an existing history row.
                    if (!$db->updateObject('#__sportsmanagement_playground_details', $record, 'id', true)) {
                        throw new \RuntimeException('Playground detail update failed.');
                    }
                } else {
                    $record->playground_id = $playgroundId;

                    if (!$db->insertObject('#__sportsmanagement_playground_details', $record)) {
                        throw new \RuntimeException('Playground detail insert failed.');
                    }
                }
            }

            $this->storeLogoHistory($db, $logos, $playgroundId, $modified, $modifiedBy);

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
                    // Preserve the original failure if diagnostics are unavailable.
                }
            }

            throw $exception;
        }
    }

    /**
     * Prepare bounded history rows before saving the main playground.
     *
     * The native editor submits parallel arrays in row order. Existing
     * historical callers may use detail IDs as field keys. Reject malformed
     * records and duplicate IDs rather than coercing input into another row.
     *
     * @param array $post Submitted playground history fields.
     * @return array<int,object> Validated detail records.
     * @throws \InvalidArgumentException If a row or field map is invalid.
     */
    private function prepareDetailRecords(array $post): array
    {
        $fields = ['date_von', 'date_bis', 'name_visitors', 'notes', 'max_visitors', 'max_visitors_int'];
        $records = [];
        $seen = [];

        foreach (array_merge(['change_id'], $fields, array_map(static fn(string $field): string => 'change_' . $field, $fields)) as $field) {
            if (isset($post[$field]) && (!is_array($post[$field]) || count($post[$field]) > 500)) {
                throw new \InvalidArgumentException('Invalid playground history field list.');
            }
        }

        foreach ([false, true] as $existing) {
            $rows = $existing ? ($post['change_id'] ?? []) : ($post['date_von'] ?? []);

            // Native form arrays are positional, even when an ID happens to
            // equal another row's index. Only use ID keys for associative maps.
            foreach ($rows as $key => $raw) {
                $record = new \stdClass();

                if ($existing) {
                    $id = self::historyInteger($raw);
                    if ($id === 0 || isset($seen[$id])) {
                        throw new \InvalidArgumentException('Invalid or duplicate playground detail ID.');
                    }
                    $seen[$id] = true;
                    $record->id = $id;
                }

                foreach ($fields as $field) {
                    $map = $post[($existing ? 'change_' : '') . $field] ?? [];
                    $default = $field === 'name_visitors' ? 'VISITORS' : '';
                    $value = $existing && !array_is_list($map)
                        ? $this->postArrayValue($map, $key, $id, $default)
                        : ($map[$key] ?? $default);

                    if (str_starts_with($field, 'date_')) {
                        $record->$field = $this->normaliseLegacyDate($value);
                    } elseif (str_starts_with($field, 'max_visitors')) {
                        $record->$field = self::historyInteger($value === '' ? 0 : $value);
                    } elseif (!is_string($value) || str_contains($value, chr(0))
                        || preg_match('//u', $value) !== 1 || mb_strlen($value, 'UTF-8') > 255
                        || ($field === 'name_visitors' && !in_array($value, ['NAME', 'VISITORS'], true))) {
                        throw new \InvalidArgumentException('Invalid playground history text.');
                    } else {
                        $record->$field = $value;
                    }
                }

                $record->timestamp_von = $this->legacyTimestamp($record->date_von);
                $record->timestamp_bis = $this->legacyTimestamp($record->date_bis);
                $records[] = $record;
            }
        }

        return $records;
    }

    /**
     * Validate a non-negative signed SQL integer without lossy coercion.
     *
     * @param mixed $value Submitted history identifier or visitor count.
     * @return int Normalised integer within the schema range.
     * @throws \InvalidArgumentException For malformed or overflowing values.
     */
    private static function historyInteger(mixed $value): int
    {
        if (is_string($value) && strlen($value) <= 64 && preg_match('/^[0-9]+$/D', $value) === 1) {
            $value = filter_var(ltrim($value, '0') ?: '0', FILTER_VALIDATE_INT);
        }

        if (!is_int($value) || $value < 0 || $value > 2147483647) {
            throw new \InvalidArgumentException('Invalid playground history integer.');
        }

        return $value;
    }

    /**
     * Validate the optional seasonal logo submission without coercing IDs.
     *
     * Legacy checkbox placeholders are ignored and duplicates normalised.
     * With no selected season, preserve the existing no-op behaviour.
     * With a selection, require an explicit textual logo value; an empty
     * string intentionally clears that season's image. The database column
     * holds at most 255 characters.
     *
     * @param array $post Submitted playground history fields.
     * @return array{seasons: array<int,int>, logo: string} Validated logo request.
     * @throws \InvalidArgumentException If a season or logo is malformed.
     */
    private static function prepareLogoHistory(array $post): array
    {
        $raw = $post['season_history'] ?? [];

        if (!is_array($raw) || count($raw) > 500) {
            throw new \InvalidArgumentException('Invalid playground logo season list.');
        }

        $ids = [];

        foreach ($raw as $value) {
            if ($value === null || $value === '') {
                continue;
            }

            $id = self::historyInteger($value);
            if ($id > 0) {
                $ids[$id] = $id;
            }
        }

        if (!$ids) {
            return ['seasons' => [], 'logo' => ''];
        }

        $logo = $post['playground_logo_history'] ?? null;

        if (!is_string($logo) || preg_match('/[\x00-\x1F\x7F]/', $logo) === 1
            || preg_match('//u', $logo) !== 1 || mb_strlen($logo, 'UTF-8') > 255) {
            throw new \InvalidArgumentException('Invalid playground history logo.');
        }

        return ['seasons' => array_values($ids), 'logo' => $logo];
    }

    /**
     * Write validated seasonal playground logos within the history transaction.
     *
     * Look up the season and playground pair and retain ownership on existing
     * rows. Database failures propagate to the caller's transaction rollback.
     *
     * @param DatabaseInterface $db Active history transaction connection.
     * @param array{seasons: array<int,int>, logo: string} $logos Validated request.
     * @param int $playgroundId Persisted owning playground.
     * @param string $modified Audit timestamp.
     * @param int $modifiedBy Audit user ID.
     * @return void
     */
    private function storeLogoHistory(DatabaseInterface $db, array $logos, int $playgroundId, string $modified, int $modifiedBy): void
    {
        foreach ($logos['seasons'] as $seasonId) {
            $query = $db->createQuery()
                ->select($db->quoteName('id'))
                ->from($db->quoteName('#__sportsmanagement_playground_logos'))
                ->where($db->quoteName('playground_id') . ' = :playgroundId')
                ->bind(':playgroundId', $playgroundId, ParameterType::INTEGER)
                ->where($db->quoteName('season_id') . ' = :seasonId')
                ->bind(':seasonId', $seasonId, ParameterType::INTEGER);
            $db->setQuery($query, 0, 1);
            $existingId = (int) $db->loadResult();

            $profile = (object) [
                'logo_big' => $logos['logo'],
                'modified' => $modified,
                'modified_by' => $modifiedBy,
            ];

            if ($existingId > 0) {
                $profile->id = $existingId;
                if (!$db->updateObject('#__sportsmanagement_playground_logos', $profile, 'id', true)) {
                    throw new \RuntimeException('Playground logo update failed.');
                }
            } else {
                $profile->playground_id = $playgroundId;
                $profile->season_id = $seasonId;
                if (!$db->insertObject('#__sportsmanagement_playground_logos', $profile)) {
                    throw new \RuntimeException('Playground logo insert failed.');
                }
            }
        }
    }

    /**
     * Convert valid legacy dates to SQL format while retaining empty dates.
     * Reject invalid calendar values before database persistence.
     *
     * @param mixed $value value value.
     * @return string
     */
    private function normaliseLegacyDate($value): string
    {
        if (!is_string($value) || strlen($value) > 32 || str_contains($value, chr(0))) {
            throw new \InvalidArgumentException('Invalid playground history date.');
        }

        $value = trim($value);
        if ($value === '' || $value === '00-00-0000' || $value === '0000-00-00') {
            return '0000-00-00';
        }

        $converted = SportsManagementDateHelper::convertDate($value, 0);
        $date = $converted !== '' ? $converted : $value;

        if (preg_match('/^([0-9]{4})-([0-9]{2})-([0-9]{2})$/D', $date, $parts) !== 1
            || (int) $parts[1] < 1000 || !checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
            throw new \InvalidArgumentException('Invalid playground history date.');
        }

        return $date;
    }

    /**
     * Convert a valid legacy date to its Unix timestamp.
     *
     * @param string $date date value.
     * @return int
     */
    private function legacyTimestamp(string $date): int
    {
        if ($date === '' || $date === '0000-00-00') {
            return 0;
        }

        return SportsManagementDateHelper::getTimestamp($date);
    }

    /**
     * Read per-row input by record ID or original input index.
     *
     * @param array $values values value.
     * @param mixed $key key value.
     * @param int $id id value.
     * @param mixed $default default value.
     * @return mixed
     */
    private function postArrayValue(array $values, $key, int $id, $default = '')
    {
        if (array_key_exists($id, $values)) {
            return $values[$id];
        }

        if (array_key_exists($key, $values)) {
            return $values[$key];
        }

        return $default;
    }

    /**
     * Format a supplied time value for legacy playground display.
     *
     * @param mixed $value value value.
     * @return mixed
     */
    private static function formatTimePresent($value)
    {
        if ($value === null) {
            return null;
        }

        $time = trim((string) $value);

        if ($time === '') {
            return '';
        }

        if (preg_match('/^(\d{1,2}):(\d{2})/', $time, $matches)) {
            return sprintf('%02d:%02d', (int) $matches[1], (int) $matches[2]);
        }

        $timestamp = strtotime($time);

        return $timestamp === false ? $time : date('H:i', $timestamp);
    }

    /**
     * Resolve the Joomla administrator application.
     * @return CMSApplicationInterface
     */
    private static function backendApplication(): CMSApplicationInterface
    {
        return SportsManagementAdministratorApplicationResolver::resolve();
    }

    /**
     * Resolve and validate Joomla's primary database service.
     * @return DatabaseInterface
     */
    private static function joomlaDatabase(): DatabaseInterface
    {
        $database = Factory::getContainer()->get(DatabaseInterface::class);

        if (!$database instanceof DatabaseInterface) {
            throw new \RuntimeException('SportsManagement playground database service is unavailable.', 500);
        }

        return $database;
    }

    /**
     * Reuse or resolve the active playground database connection.
     * @return DatabaseInterface
     */
    private static function getStaticDatabase(): DatabaseInterface
    {
        if (self::$database instanceof DatabaseInterface) {
            return self::$database;
        }

        self::$database = (new SportsManagementDatabaseResolver())->resolve(
            self::$cfg_which_database,
            self::joomlaDatabase()
        );

        return self::$database;
    }
}
