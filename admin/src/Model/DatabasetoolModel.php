<?php
/**
 * Native Joomla 5/6 database maintenance and bootstrap-data model.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Administrator\Model;

\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Administrator\Helper\SportsManagementDatabaseResolver;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Application\AdministratorApplication;
use Joomla\CMS\Factory;
use Joomla\CMS\Filter\OutputFilter;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Log\Log;
use Joomla\CMS\MVC\Model\BaseDatabaseModel;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use Joomla\Registry\Registry;

/**
 * Native Joomla 5/6 database maintenance and bootstrap-data model.
 *
 * Public method/property names intentionally preserve the historic API because
 * the control panel and the JoomLeague import code still call this model.
 */
final class DatabasetoolModel extends BaseDatabaseModel
{
    public static int $db_num_rows = 0;
    public static array $jsmtables = [];
    public static int $bar_value = 0;

    public array $_sport_types_events = [];
    public array $_sport_types_position = [];
    public array $_sport_types_position_parent = [];
    public array $_assoclist = [];
    public string $_success_text = '';
    public string $my_text = '';
    public string $storeFailedColor = 'red';
    public string $storeSuccessColor = 'green';
    public string $existingInDbColor = 'orange';

    /**
     * Normalise a database error code and message for legacy consumers.
     * Recognises MySQL duplicate-column and duplicate-key errors so maintenance
     * actions distinguish warnings from failures. Malformed nested data is
     * rejected without PHP 8 casts and messages are bounded to 4096 bytes.
     *
     * @param mixed $getcode Parameter used by the native getExeptionMessage() operation.
     * @param mixed $getmessage Parameter used by the native getExeptionMessage() operation.
     * @return array Result of the getExeptionMessage() operation.
     */
    public static function getExeptionMessage($getcode = '', $getmessage = ''): array
    {
        // Legacy import callers can pass arbitrary option values. Never
        // convert arrays or objects to strings or numeric error codes.
        $code = self::safeDiagnosticInteger($getcode);
        $message = is_string($getmessage)
            ? trim(substr($getmessage, 0, 4096))
            : '';

        if (preg_match('/(?:SQLSTATE\[[^\]]+\].*?)(?:1060|1062)|(?:^|\D)(1060|1062)(?:\D|$)/', $message, $match)) {
            if (str_contains($message, '1060')) {
                $code = 1060;
            } elseif (str_contains($message, '1062')) {
                $code = 1062;
            }
        }

        return [
            'code' => $code,
            'message' => $message,
            'log' => $code === 1060 ? Log::NOTICE : Log::ERROR,
            'error' => $code === 1060 ? 0 : 1,
        ];
    }

    /**
     * Capture a high-resolution timestamp for database maintenance timing.
     * Returns PHP microtime as a float for elapsed-time calculations.
     *
     * @return float Result of the getRunTime() operation.
     */
    public static function getRunTime(): float
    {
        return microtime(true);
    }

    /** The historic form no longer has a matching XML definition. */
    public function getForm($data = [], $loadData = true)
    {
        return false;
    }

    /**
     * Create start, end and delta memory statistics for the admin interface.
     * Produces legacy display rows containing the measurement label and byte count.
     * Invalid or overflowing scalar counters become zero instead of raising
     * PHP 8 conversion warnings.
     *
     * @param mixed $startmemory Parameter used by the native getMemory() operation.
     * @param mixed $endmemory Parameter used by the native getMemory() operation.
     * @return array Result of the getMemory() operation.
     */
    public function getMemory($startmemory, $endmemory): array
    {
        $rows = [];

        foreach ([
            ['start', self::safeDiagnosticInteger($startmemory)],
            ['ende', self::safeDiagnosticInteger($endmemory)],
            ['verbrauch', self::safeDiagnosticInteger($endmemory) - self::safeDiagnosticInteger($startmemory)],
        ] as [$name, $memory]) {
            $row = new \stdClass();
            $row->name = $name;
            $row->memory = $memory;
            $rows[] = $row;
        }

        return $rows;
    }

    /**
     * Calculate elapsed query time from scalar or legacy microtime values.
     * Accepts numeric timestamps or space-separated microtime strings and
     * rounds the duration to milliseconds. Rejects arrays, objects, nonfinite
     * values and malformed legacy strings without warning-producing casts.
     *
     * @param mixed $starttime Parameter used by the native getQueryTime() operation.
     * @param mixed $endtime Parameter used by the native getQueryTime() operation.
     * @return float Result of the getQueryTime() operation.
     */
    public function getQueryTime($starttime, $endtime): float
    {
        $start = self::safeDiagnosticTime($starttime);
        $end = self::safeDiagnosticTime($endtime);

        return round($end - $start, 3);
    }

    /**
     * Convert a bounded scalar database diagnostic to a safe native integer.
     *
     * Legacy maintenance forms may deliver booleans, arrays, objects or
     * overflowing decimal strings. These values become zero rather than
     * triggering PHP 8 conversion warnings or wrapping diagnostic counters.
     *
     * @param mixed $value Raw code or byte count.
     * @return int Valid signed integer diagnostic or zero on malformed input.
     */
    private static function safeDiagnosticInteger(mixed $value): int
    {
        if (is_int($value)) {
            return $value;
        }

        if (!is_string($value) || $value === '' || strlen($value) > 32
            || preg_match('/^-?[0-9]+$/D', $value) !== 1) {
            return 0;
        }

        $converted = filter_var($value, FILTER_VALIDATE_INT);

        return $converted === false ? 0 : $converted;
    }

    /**
     * Read a numeric timestamp or traditional PHP microtime string safely.
     *
     * Historic callers supply either a number of seconds or two decimal
     * segments separated by whitespace (microseconds and seconds).
     * Invalid, nested, excessively long, NaN and infinite values resolve
     * to zero and never generate PHP 8 array-to-string warnings.
     *
     * @param mixed $value Legacy query timestamp or microtime string.
     * @return float Finite time value in seconds, or zero if invalid.
     */
    private static function safeDiagnosticTime(mixed $value): float
    {
        if (!is_int($value) && !is_float($value) && !is_string($value)) {
            return 0.0;
        }

        if (is_string($value)) {
            if ($value === '' || strlen($value) > 128) {
                return 0.0;
            }

            $parts = preg_split('/\\s+/', trim($value));

            if (!is_array($parts) || count($parts) < 1 || count($parts) > 2) {
                return 0.0;
            }

            foreach ($parts as $part) {
                if ($part === '' || !is_numeric($part)) {
                    return 0.0;
                }
            }

            $time = count($parts) === 2
                ? (float) $parts[0] + (float) $parts[1]
                : (float) $parts[0];
        } else {
            $time = (float) $value;
        }

        return is_finite($time) ? $time : 0.0;
    }

    /**
     * Parse a positive, finite sport or bootstrap record identifier.
     *
     * Accepts native positive integers and bounded decimal Joomla form
     * strings with leading zeros. Rejects arrays, objects, negative values
     * and integers beyond PHP_INT_MAX before any database or file access.
     *
     * @param mixed $value Raw legacy sport-type or record ID.
     * @return int Positive identifier, or zero for invalid input.
     */
    private static function positiveBootstrapId(mixed $value): int
    {
        if (is_int($value)) {
            return $value > 0 ? $value : 0;
        }

        if (!is_string($value) || $value === '' || strlen($value) > 128
            || preg_match('/^[0-9]+$/D', $value) !== 1) {
            return 0;
        }

        $digits = ltrim($value, '0');

        if ($digits === '') {
            return 0;
        }

        $id = filter_var($digits, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

        return $id === false ? 0 : $id;
    }

    /**
     * Enumerate tables owned by the SportsManagement component.
     * Restricts discovery to the configured Joomla database prefix and component-specific table names.
     *
     * @return array Result of the getSportsManagementTables() operation.
     */
    public function getSportsManagementTables(): array
    {
        self::$jsmtables = $this->componentTables('sportsmanagement_');

        return self::$jsmtables;
    }

    /**
     * Enumerate legacy JoomLeague tables eligible for controlled cleanup.
     * Uses prefix-matched table discovery instead of accepting arbitrary database table names.
     *
     * @return array Result of the getJoomleagueTablesTruncate() operation.
     */
    public function getJoomleagueTablesTruncate(): array
    {
        self::$jsmtables = $this->componentTables('joomleague_');

        return self::$jsmtables;
    }

    /**
     * Validate the discovered JoomLeague tables against supported import mappings.
     * Checks source/destination tables and builds a status list for the
     * administrator migration interface. Malformed nested names and oversized
     * table sets are rejected before database access or PHP 8 string casts.
     *
     * @param mixed $tables Parameter used by the native checkImportTablesJlJsm() operation.
     * @return array Result of the checkImportTablesJlJsm() operation.
     */
    public function checkImportTablesJlJsm($tables): array
    {
        // This legacy method receives table mappings from both Joomla forms
        // and import integrations. Reject malformed outer input before opening
        // a database connection, and filter each record before string casts.
        if (!is_array($tables) || count($tables) > 1000) {
            return [];
        }

        $tables = array_values(array_filter(
            $tables,
            static fn (mixed $row): bool => is_object($row)
                && is_string($row->name ?? null)
                && $row->name !== ''
                && strlen($row->name) <= 255
                && preg_match('/^[A-Za-z0-9_]+$/D', $row->name) === 1
        ));

        if ($tables === []) {
            return [];
        }

        $db = self::sportsDatabase();
        $available = array_flip($db->getTableList());
        $prefix = (string) $db->getPrefix();
        $rows = [];
        $newStructure = ['project_team', 'team_player', 'team_staff'];
        $supported = [
            'match', 'club', 'league', 'person', 'playground', 'project', 'round', 'season', 'team',
            'match_commentary', 'match_player', 'match_statistic', 'prediction_groups', 'prediction_member',
            'template_config',
        ];

        foreach ($tables as $value) {
            $jlTable = $value->name;
            $jsmTable = str_replace('joomleague', 'sportsmanagement', $jlTable);

            if (!isset($available[$jsmTable])) {
                continue;
            }

            $short = str_starts_with($jlTable, $prefix . 'joomleague_')
                ? substr($jlTable, strlen($prefix . 'joomleague_'))
                : preg_replace('/^.*?joomleague_/', '', $jlTable);

            $row = new \stdClass();
            $row->id = $value->id ?? 0;
            $row->jl = $jlTable;
            $row->jsm = $jsmTable;
            $row->import = $value->import ?? 0;
            $row->import_data = $value->import_data ?? 0;
            $row->checked_out = $value->checked_out ?? 0;

            if (in_array($short, $newStructure, true)) {
                $row->info = Text::_('COM_SPORTSMANAGEMENT_ADMIN_IMPORT_JL_NEW_STRUCTUR');
                $row->color = $this->existingInDbColor;
            } elseif (in_array($short, $supported, true)) {
                $row->info = Text::_('COM_SPORTSMANAGEMENT_ADMIN_IMPORT_JL_OK');
                $row->color = $this->storeSuccessColor;
            } else {
                $row->info = Text::_('COM_SPORTSMANAGEMENT_ADMIN_IMPORT_JL_NOT_IMPORT');
                $row->color = $this->storeFailedColor;
            }

            $rows[] = $row;
        }

        return $rows;
    }

    /**
     * Retrieve legacy import table mappings from the component's registry.
     * Uses the native query builder and shared error-tolerant object-list loader.
     *
     * @return array Result of the getJoomleagueImportTables() operation.
     */
    public function getJoomleagueImportTables(): array
    {
        $db = self::sportsDatabase();
        $query = $db->createQuery()
            ->select('*')
            ->from($db->quoteName('#__sportsmanagement_jl_tables'));

        return $this->loadObjectList($db, $query);
    }

    /**
     * Scan the Joomla database for legacy JoomLeague tables.
     * Sorts discovered tables and compares them with the recorded import mappings.
     *
     * @return array Result of the getJoomleagueTables() operation.
     */
    public function getJoomleagueTables(): array
    {
        $db = self::sportsDatabase();
        $prefix = (string) $db->getPrefix();
        $tables = array_values(array_filter(
            $db->getTableList(),
            static fn (string $table): bool => str_starts_with($table, $prefix . 'joomleague_')
        ));
        sort($tables, SORT_NATURAL | SORT_FLAG_CASE);

        foreach ($tables as $table) {
            $query = $db->createQuery()
                ->select($db->quoteName('id'))
                ->from($db->quoteName('#__sportsmanagement_jl_tables'))
                ->where($db->quoteName('name') . ' = :joomleagueTableName')
                ->bind(':joomleagueTableName', $table, ParameterType::STRING);
            $db->setQuery($query, 0, 1);

            if ((int) $db->loadResult() > 0) {
                continue;
            }

            $record = (object) ['name' => $table, 'import' => 0, 'import_data' => 0];

            try {
                $db->insertObject('#__sportsmanagement_jl_tables', $record);
            } catch (\Throwable $e) {
                Log::add('SportsManagement database maintenance failed (' . get_class($e) . ').', Log::ERROR, 'com_sportsmanagement');
                self::resolveAdministratorApplication()->enqueueMessage(Text::_('JERROR_AN_ERROR_HAS_OCCURRED'), 'error');
            }
        }

        return $tables;
    }

    /**
     * Convert imported legacy template parameters to Joomla-compatible JSON.
     * Examines migrated template configuration rows and normalises nonempty parameter data.
     *
     * @return void Result of the setParamstoJSON() operation.
     */
    public function setParamstoJSON(): void
    {
        $db = self::sportsDatabase();
        $emptyParams = '';
        $query = $db->createQuery()
            ->select([$db->quoteName('template'), $db->quoteName('params')])
            ->from($db->quoteName('#__sportsmanagement_template_config'))
            ->where($db->quoteName('params') . ' <> :emptyParams')
            ->where($db->quoteName('import_id') . ' <> 0')
            ->bind(':emptyParams', $emptyParams, ParameterType::STRING)
            ->group([$db->quoteName('template'), $db->quoteName('params')]);

        foreach ($this->loadObjectList($db, $query) as $row) {
            $template = basename((string) $row->template);

            if ($template === '' || $template !== (string) $row->template) {
                continue;
            }

            $parameter = new Registry();
            $legacy = explode("\n", (string) $row->params, 2)[0];
            $parameter->loadString($legacy);
            $values = $parameter->toArray();
            $xmlFile = JPATH_COMPONENT_SITE . '/settings/default/' . $template . '.xml';
            $xml = $this->loadXml($xmlFile);

            if ($xml !== null) {
                $values = [];

                foreach ($xml->fieldset as $fieldset) {
                    foreach ($fieldset->field as $field) {
                        $values[(string) $field['name']] = (string) $field['default'];
                    }
                }
            }

            $encodedValues = (string) json_encode($values);
            $update = $db->createQuery()
                ->update($db->quoteName('#__sportsmanagement_template_config'))
                ->set($db->quoteName('params') . ' = :templateParams')
                ->where($db->quoteName('template') . ' = :templateName')
                ->bind(':templateParams', $encodedValues, ParameterType::STRING)
                ->bind(':templateName', $template, ParameterType::STRING);
            $db->setQuery($update);
            self::runJoomlaQuery(self::class, $db);
        }
    }

    /**
     * Execute a previously prepared database statement and record affected rows.
     * Updates legacy static row-count properties and reports SQL failures via the Joomla administrator application.
     *
     * @param mixed $setModelVar Parameter used by the native runJoomlaQuery() operation.
     * @param mixed $db Parameter used by the native runJoomlaQuery() operation.
     * @return bool Result of the runJoomlaQuery() operation.
     */
    public static function runJoomlaQuery($setModelVar = '', $db = null): bool
    {
        $database = $db instanceof DatabaseInterface ? $db : self::sportsDatabase();

        try {
            $database->execute();
            $affected = (int) $database->getAffectedRows();
            self::$db_num_rows = $affected;

            if (is_string($setModelVar) && $setModelVar !== '' && class_exists($setModelVar)
                && property_exists($setModelVar, 'db_num_rows')) {
                $setModelVar::$db_num_rows = $affected;
            }

            return true;
        } catch (\Throwable $e) {
            Log::add('SportsManagement database maintenance failed (' . get_class($e) . ').', Log::ERROR, 'com_sportsmanagement');
                self::resolveAdministratorApplication()->enqueueMessage(Text::_('JERROR_AN_ERROR_HAS_OCCURRED'), 'error');

            return false;
        }
    }

    /**
     * Replace obsolete JoomLeague translation prefixes in migrated data.
     * Updates only predefined component tables and fields using the shared string replacement routine.
     *
     * @return void Result of the setNewComponentName() operation.
     */
    public function setNewComponentName(): void
    {
        foreach ([
            ['#__sportsmanagement_template_config', 'title', 'COM_JOOMLEAGUE', 'COM_SPORTSMANAGEMENT'],
            ['#__sportsmanagement_rosterposition', 'extended', 'COM_JOOMLEAGUE', 'COM_SPORTSMANAGEMENT'],
            ['#__sportsmanagement_rosterposition', 'extended', 'JL_EXT', 'COM_SPORTSMANAGEMENT_EXT'],
            ['#__sportsmanagement_eventtype', 'name', 'COM_JOOMLEAGUE', 'COM_SPORTSMANAGEMENT'],
        ] as [$table, $field, $search, $replace]) {
            $this->replaceFieldValue($table, $field, $search, $replace);
        }
    }

    /**
     * Rewrite historical media paths for supported component records.
     * Applies the known Joomla 5/6 image path substitutions to a fixed list of picture and icon columns.
     *
     * @return void Result of the setNewPicturePath() operation.
     */
    public function setNewPicturePath(): void
    {
        foreach ([
            ['#__sportsmanagement_person', 'picture'],
            ['#__sportsmanagement_playground', 'picture'],
            ['#__sportsmanagement_team', 'picture'],
            ['#__sportsmanagement_club', 'logo_big'],
            ['#__sportsmanagement_club', 'logo_middle'],
            ['#__sportsmanagement_club', 'logo_small'],
            ['#__sportsmanagement_associations', 'picture'],
            ['#__sportsmanagement_associations', 'assocflag'],
            ['#__sportsmanagement_eventtype', 'icon'],
            ['#__sportsmanagement_project_team', 'picture'],
            ['#__sportsmanagement_project_team', 'trikot_home'],
            ['#__sportsmanagement_project_team', 'trikot_away'],
            ['#__sportsmanagement_season_team_person_id', 'picture'],
            ['#__sportsmanagement_season_person_id', 'picture'],
        ] as [$table, $field]) {
            $this->replaceFieldValue($table, $field, 'com_joomleague', 'com_sportsmanagement');
        }
    }

    /**
     * Run a controlled maintenance operation on one component database table.
     * Accepts only REPAIR, OPTIMIZE or TRUNCATE and validates the table
     * against the selected Joomla database prefix and the actual table list.
     * Rejects nested or non-string arguments before accessing the database:
     * malformed legacy requests must not trigger PHP 8 array-to-string
     * warnings or accidentally select unrelated maintenance targets.
     *
     * @param mixed $table Untrusted name of a component-owned SQL table.
     * @param mixed $command Requested maintenance command.
     * @return bool Whether the validated maintenance statement succeeded.
     */
    public function setSportsManagementTableQuery($table, $command): bool
    {
        if (!is_string($table) || $table === '' || strlen($table) > 255
            || !is_string($command) || strlen($command) > 16) {
            return false;
        }

        $action = strtoupper(trim($command));

        if (!in_array($action, ['REPAIR', 'OPTIMIZE', 'TRUNCATE'], true)) {
            return false;
        }

        $db = self::sportsDatabase();
        $tableName = $table;
        $prefix = (string) $db->getPrefix();
        $allowedPrefix = str_starts_with($tableName, $prefix . 'sportsmanagement_')
            || str_starts_with($tableName, $prefix . 'joomleague_');

        if (!$allowedPrefix || !in_array($tableName, $db->getTableList(), true)) {
            return false;
        }

        $db->setQuery($action . ' TABLE ' . $db->quoteName($tableName));

        return self::runJoomlaQuery(self::class, $db);
    }

    /**
     * Validate configured quote imports and load permitted XML quote sources.
     * Validates bounded quote-type and daily-number settings before
     * obtaining a database, rejects nested or malformed legacy parameters
     * without PHP 8 conversion warnings, and loads only local XML files
     * associated with permitted quote tokens.
     *
     * @param mixed $sm_quotes Parameter used by the native checkQuotes() operation.
     * @return string Result of the checkQuotes() operation.
     */
    public function checkQuotes($sm_quotes): string
    {
        $this->my_text = '';
        $definitions = self::normaliseQuoteDefinitions($sm_quotes);

        if ($definitions === []) {
            // Never open the database for corrupt or empty import settings.
            return '';
        }

        $db = self::sportsDatabase();

        foreach ($definitions as [$type, $dailyNumber]) {
            $file = JPATH_ADMINISTRATOR . '/components/com_sportsmanagement/helpers/xml_files/quote_' . $type . '.xml';
            $xml = $this->loadXml($file);

            if ($xml === null) {
                continue;
            }

            $query = $db->createQuery()
                ->select('COUNT(*)')
                ->from($db->quoteName('#__sportsmanagement_rquote'))
                ->where($db->quoteName('daily_number') . ' = :quoteDailyNumber')
                ->bind(':quoteDailyNumber', $dailyNumber, ParameterType::INTEGER);
            $db->setQuery($query);
            $exists = (int) $db->loadResult() > 0;
            $version = (string) ($xml->version ?? '');

            if ($exists) {
                $this->my_text .= '<span style="color:' . $this->existingInDbColor . '"><strong>'
                    . Text::_('Installierte Zitate') . '</strong></span><br />';
                $this->my_text .= Text::_('Zitate ' . $type . ' Version : ' . $version . ' ist installiert !') . '<br />';
                continue;
            }

            $this->my_text .= '<span style="color:' . $this->storeSuccessColor . '"><strong>'
                . Text::_('Installiere Zitate') . '</strong></span><br />';
            $this->my_text .= Text::_('Zitate ' . $type . ' Version : ' . $version . ' wird installiert !') . '<br />';

            foreach ($xml->children() as $node) {
                if (!isset($node->quote)) {
                    continue;
                }

                $quote = trim((string) $node->quote);

                if ($quote === '') {
                    continue;
                }

                $attrs = $node->quote->attributes();
                $record = (object) [
                    'daily_number' => isset($attrs['daily_number']) ? (int) $attrs['daily_number'] : $dailyNumber,
                    'author' => isset($attrs['author']) ? (string) $attrs['author'] : '',
                    'quote' => $quote,
                    'notes' => isset($attrs['notes']) ? (string) $attrs['notes'] : '',
                ];

                try {
                    $db->insertObject('#__sportsmanagement_rquote', $record);
                } catch (\Throwable $e) {
                    self::writeErrorLog(self::class, __FUNCTION__, __FILE__, $e->getMessage(), __LINE__);
                }
            }
        }

        return $this->my_text;
    }

    /**
     * Parse bounded legacy quote-import definitions before database access.
     *
     * Accepts a legacy single CSV string or a list of up to 100
     * comma-delimited quote-type and positive daily-number values. Nested data, objects, signed or overflowing
     * numbers, path separators and oversized strings are skipped without
     * casting them to text. This also prevents malformed options from
     * selecting arbitrary local XML files or generating PHP 8 warnings.
     *
     * @param mixed $raw Untrusted Joomla quote-import configuration.
     * @return array<int,array{0:string,1:int}> Validated quote import pairs.
     */
    private static function normaliseQuoteDefinitions(mixed $raw): array
    {
        // Historic single-select settings may be stored as one CSV string.
        if (is_string($raw)) {
            $raw = [$raw];
        }

        if (!is_array($raw) || count($raw) > 100) {
            return [];
        }

        $definitions = [];

        foreach ($raw as $definition) {
            if (!is_string($definition) || strlen($definition) > 128) {
                continue;
            }

            $parts = explode(',', $definition, 2);

            if (count($parts) !== 2) {
                continue;
            }

            $type = trim($parts[0]);
            $days = trim($parts[1]);

            if ($type === '' || strlen($type) > 64
                || preg_match('/^[A-Za-z0-9_-]+$/D', $type) !== 1
                || $days === '' || strlen($days) > 32
                || preg_match('/^[0-9]+$/D', $days) !== 1) {
                continue;
            }

            $digits = ltrim($days, '0');
            $number = filter_var(
                $digits === '' ? '0' : $digits,
                FILTER_VALIDATE_INT,
                ['options' => ['min_range' => 1]]
            );

            if ($number === false) {
                continue;
            }

            $definitions[] = [$type, $number];
        }

        return $definitions;
    }

    /**
     * Record a sanitized database-tool failure without private SQL messages.
     *
     * Preserves the legacy logger signature but records only bounded source
     * labels and line numbers. Never converts arbitrary arrays or objects to
     * strings and never writes the raw error description, which may contain
     * query parameters, passwords or filesystem paths. Blank descriptions
     * produce no log entry.
     *
     * @param mixed $class Source class identifier.
     * @param mixed $function Source method identifier.
     * @param mixed $file Source PHP file path.
     * @param mixed $text Failure message, used only to detect empty errors.
     * @param mixed $line Source line number.
     * @return void
     */
    public static function writeErrorLog($class, $function, $file, $text, $line): void
    {
        if (!is_string($text) || trim($text) === '') {
            return;
        }

        // Drop arbitrary paths and control characters before logging.
        $className = is_string($class) && preg_match('/^[A-Za-z0-9_\\\\]+$/D', $class) === 1
            ? substr($class, 0, 160) : 'unknown';
        $method = is_string($function) && preg_match('/^[A-Za-z0-9_]+$/D', $function) === 1
            ? substr($function, 0, 80) : 'unknown';
        $fileName = is_string($file) ? basename(str_replace('\\', '/', $file)) : '';
        $fileName = preg_match('/^[A-Za-z0-9_.-]{1,120}$/D', $fileName) === 1 ? $fileName : 'unknown';
        $lineNumber = max(0, self::safeDiagnosticInteger($line));

        Log::add(
            sprintf('%s::%s (%s:%d) database operation failed', $className, $method, $fileName, $lineNumber),
            Log::ERROR,
            'jsmerror'
        );
    }

    /**
     * Import standard age groups for the selected nation and sport.
     * Validates country tokens and positive sport IDs before database
     * lookups or file access. Uses parameter-bound sport-category queries to
     * determine required defaults without PHP 8 array/object casts.
     *
     * @param mixed $search_nation Parameter used by the native insertAgegroup() operation.
     * @param mixed $filter_sports_type Parameter used by the native insertAgegroup() operation.
     * @return string Result of the insertAgegroup() operation.
     */
    public function insertAgegroup($search_nation, $filter_sports_type): string
    {
        if (!is_string($search_nation) || $search_nation === ''
            || strlen($search_nation) > 32
            || preg_match('/^[A-Za-z0-9_-]+$/D', $search_nation) !== 1
            || self::positiveBootstrapId($filter_sports_type) === 0) {
            $this->my_text = Text::_('JERROR_AN_ERROR_HAS_OCCURRED');

            return $this->my_text;
        }

        $country = strtoupper($search_nation);
        $sportTypeId = self::positiveBootstrapId($filter_sports_type);
        $db = self::sportsDatabase();
        $query = $db->createQuery()
            ->select($db->quoteName('name'))
            ->from($db->quoteName('#__sportsmanagement_sports_type'))
            ->where($db->quoteName('id') . ' = :agegroupSportTypeId')
            ->bind(':agegroupSportTypeId', $sportTypeId, ParameterType::INTEGER);
        $db->setQuery($query, 0, 1);
        $sportTypeName = (string) $db->loadResult();
        $parts = explode('_', $sportTypeName);
        $sportToken = strtolower((string) array_pop($parts));

        if (preg_match('/^[a-z0-9-]+$/D', $sportToken) !== 1) {
            return Text::_('JERROR_AN_ERROR_HAS_OCCURRED');
        }

        $filename = JPATH_ADMINISTRATOR . '/components/com_sportsmanagement/helpers/xml_files/agegroup_'
            . strtolower($country) . '_' . $sportToken . '.xml';
        $xml = $this->loadXml($filename);

        if ($country === '' || $sportTypeId <= 0 || $xml === null) {
            $this->my_text = '<span style="color:' . $this->storeFailedColor . '"><strong>'
                . Text::_('Fehlende Altersgruppen') . '</strong></span><br />'
                . Text::sprintf('Die Datei %1$s ist nicht vorhanden!', basename($filename)) . '<br />';

            return $this->my_text;
        }

        $this->my_text = '<span style="color:' . $this->existingInDbColor . '"><strong>'
            . Text::_('Installierte Altersgruppen') . '</strong></span><br />'
            . Text::sprintf('Die Datei %1$s ist vorhanden!', basename($filename)) . '<br />';

        foreach ($xml->agegroups as $node) {
            $name = trim((string) $node->agegroup);

            if ($name === '') {
                continue;
            }

            $attrs = $node->agegroup->attributes();
            $query = $db->createQuery()
                ->select($db->quoteName('id'))
                ->from($db->quoteName('#__sportsmanagement_agegroup'))
                ->where($db->quoteName('name') . ' = :agegroupName')
                ->where($db->quoteName('country') . ' = :agegroupCountry')
                ->where($db->quoteName('sportstype_id') . ' = :agegroupSportstypeId')
                ->bind(':agegroupName', $name, ParameterType::STRING)
                ->bind(':agegroupCountry', $country, ParameterType::STRING)
                ->bind(':agegroupSportstypeId', $sportTypeId, ParameterType::INTEGER);
            $db->setQuery($query, 0, 1);

            if ((int) $db->loadResult() > 0) {
                continue;
            }

            $record = (object) [
                'name' => $name,
                'picture' => 'images/com_sportsmanagement/database/agegroups/' . basename((string) ($attrs['picture'] ?? '')),
                'info' => (string) ($attrs['info'] ?? ''),
                'sportstype_id' => $sportTypeId,
                'country' => $country,
            ];

            try {
                $db->insertObject('#__sportsmanagement_agegroup', $record);
                $this->my_text .= '<span style="color:' . $this->storeSuccessColor . '"><strong>'
                    . Text::_('Installierte Altersgruppen') . '</strong></span><br />'
                    . Text::sprintf('Die Altersgruppe %1$s wurde angelegt!!', $name) . '<br />';
            } catch (\Throwable $e) {
                Log::add('SportsManagement database maintenance failed (' . get_class($e) . ').', Log::ERROR, 'com_sportsmanagement');
                self::resolveAdministratorApplication()->enqueueMessage(Text::_('JERROR_AN_ERROR_HAS_OCCURRED'), 'error');
            }
        }

        return $this->my_text;
    }

    /**
     * Verify or populate country associations configured for the component.
     * Validates the complete country list before the destructive association
     * cleanup query, rejects malformed or oversized settings without database
     * access, and preserves valid legacy single-country configuration values.
     *
     * @return bool Result of the checkAssociations() operation.
     */
    public function checkAssociations(): bool
    {
        $configured = ComponentHelper::getParams('com_sportsmanagement')->get('cfg_country_associations', []);

        // Country configuration controls a DELETE statement. Never interpret
        // nested or truncated values as valid countries and silently remove
        // legitimate association rows. An empty list means no maintenance.
        if (is_string($configured)) {
            $configured = [$configured];
        }

        if (!is_array($configured) || count($configured) > 300) {
            return false;
        }

        $countries = [];

        foreach ($configured as $country) {
            if (!is_string($country) || $country === '' || strlen($country) > 32
                || preg_match('/^[A-Za-z0-9_-]+$/D', $country) !== 1) {
                return false;
            }

            $countries[] = strtoupper($country);
        }

        $countries = array_values(array_unique($countries));

        if ($countries === []) {
            return true;
        }

        $db = self::sportsDatabase();
        $app = self::resolveAdministratorApplication();

        $query = $db->createQuery()
            ->delete($db->quoteName('#__sportsmanagement_associations'));
        $countryPlaceholders = $query->bindArray($countries, ParameterType::STRING);
        $query->where($db->quoteName('country') . ' NOT IN (' . implode(',', $countryPlaceholders) . ')');
        $db->setQuery($query);
        self::runJoomlaQuery(self::class, $db);

        $this->_assoclist = [];

        foreach ($countries as $country) {
            $file = JPATH_ADMINISTRATOR . '/components/com_sportsmanagement/helpers/xml_files/associations_' . $country . '.xml';
            $xml = $this->loadXml($file);

            if ($xml === null) {
                $app->enqueueMessage('Für das Land: ' . $country . ' gibt es keine Datei mit Regionen.', 'error');
                continue;
            }

            $idMap = [];

            foreach ($xml->associations as $association) {
                if (!isset($association->assocname)) {
                    continue;
                }

                $attrs = $association->assocname->attributes();
                $name = trim((string) $association->assocname);
                $rowCountry = strtoupper((string) ($attrs['country'] ?? $country));
                $main = (string) ($attrs['main'] ?? '');
                $parentMain = (string) ($attrs['parentmain'] ?? '');

                if ($name === '' || $rowCountry !== $country) {
                    continue;
                }

                $parentId = $parentMain !== '' && $parentMain !== '0' ? (int) ($idMap[$parentMain] ?? 0) : 0;
                $shortName = trim((string) ($attrs['shortname'] ?? '')) ?: $name;
                $values = [
                    'country' => $country,
                    'name' => $name,
                    'parent_id' => $parentId,
                    'picture' => 'images/com_sportsmanagement/database/associations/' . basename((string) ($attrs['icon'] ?? '')),
                    'assocflag' => (string) ($attrs['flag'] ?? ''),
                    'website' => (string) ($attrs['website'] ?? ''),
                    'short_name' => $shortName,
                    'middle_name' => $name,
                    'alias' => OutputFilter::stringURLSafe($name),
                ];

                $query = $db->createQuery()
                    ->select($db->quoteName('id'))
                    ->from($db->quoteName('#__sportsmanagement_associations'))
                    ->where($db->quoteName('country') . ' = :associationCountry')
                    ->where($db->quoteName('name') . ' = :associationName')
                    ->bind(':associationCountry', $country, ParameterType::STRING)
                    ->bind(':associationName', $name, ParameterType::STRING);
                $db->setQuery($query, 0, 1);
                $id = (int) $db->loadResult();

                try {
                    if ($id > 0) {
                        $record = (object) (['id' => $id] + $values);
                        $db->updateObject('#__sportsmanagement_associations', $record, 'id');
                    } else {
                        $record = (object) $values;
                        $db->insertObject('#__sportsmanagement_associations', $record);
                        $id = (int) $db->insertid();
                    }
                } catch (\Throwable $e) {
                    Log::add('SportsManagement database maintenance failed (' . get_class($e) . ').', Log::ERROR, 'com_sportsmanagement');
                    $app->enqueueMessage(Text::_('JERROR_AN_ERROR_HAS_OCCURRED'), 'error');
                    continue;
                }

                if ($main !== '') {
                    $idMap[$main] = $id;
                    $holder = new \stdClass();
                    $holder->id = $id;
                    $this->_assoclist[$country][$main] = [$holder];
                }
            }
        }

        return true;
    }

    /**
     * Import bundled country data from the component's SQL file.
     * Rejects missing or unreadable files, executes the bundled statements and returns a translated success or failure message.
     *
     * @return string Result of the insertCountries() operation.
     */
    public function insertCountries(): string
    {
        $db = self::sportsDatabase();
        $file = JPATH_ADMINISTRATOR . '/components/com_sportsmanagement/sql/countries.sql';

        if (!is_file($file) || !is_readable($file)) {
            return $this->countryStatus(false);
        }

        $sql = file_get_contents($file);

        if ($sql === false) {
            return $this->countryStatus(false);
        }

        $sql = preg_replace('/^\s*--.*$/m', '', $sql) ?? $sql;
        $statements = array_values(array_filter(array_map('trim', preg_split('/;\s*(?:\R|$)/', $sql) ?: [])));

        try {
            foreach ($statements as $statement) {
                $db->setQuery($db->replacePrefix($statement));
                $db->execute();
            }
        } catch (\Throwable $e) {
            Log::add('SportsManagement database maintenance failed (' . get_class($e) . ').', Log::ERROR, 'com_sportsmanagement');
                self::resolveAdministratorApplication()->enqueueMessage(Text::_('JERROR_AN_ERROR_HAS_OCCURRED'), 'error');

            return $this->countryStatus(false);
        }

        return $this->countryStatus(true);
    }

    /**
     * Create a standard sport-type definition from an approved XML structure.
     * Validates the sport name without lossy string coercion, reads bundled
     * XML and populates default events and positions. Malformed form values
     * cannot trigger filesystem or database access on PHP 8.
     *
     * @param mixed $type Parameter used by the native insertSportType() operation.
     * @return mixed Result of the insertSportType() operation.
     */
    public function insertSportType($type)
    {
        // Use the same strict token contract as checkSportTypeStructur().
        // Malformed values must not be silently transformed into another
        // sport before attempting a bootstrap insert.
        $validType = is_string($type) && $type !== '' && strlen($type) <= 64
            && preg_match('/^[A-Za-z0-9_-]+$/D', $type) === 1;
        $token = $validType ? strtolower($type) : '';

        if (!$validType || !$this->checkSportTypeStructur($token)) {
            $this->my_text = '<span style="color:' . $this->storeFailedColor . '"><strong>'
                . Text::sprintf('COM_SPORTSMANAGEMENT_ADMIN_GLOBAL_SPORT_TYPE_INSERT_XML_ERROR', strtoupper($token))
                . '</strong></span><br />';

            return false;
        }

        $db = self::sportsDatabase();
        $name = 'COM_SPORTSMANAGEMENT_ST_' . strtoupper($token);
        $query = $db->createQuery()
            ->select($db->quoteName('id'))
            ->from($db->quoteName('#__sportsmanagement_sports_type'))
            ->where($db->quoteName('name') . ' = :sportTypeName')
            ->bind(':sportTypeName', $name, ParameterType::STRING);
        $db->setQuery($query, 0, 1);
        $id = (int) $db->loadResult();
        $isNew = $id <= 0;

        if ($isNew) {
            $record = (object) [
                'name' => $name,
                'icon' => 'images/com_sportsmanagement/database/placeholders/placeholder_21.png',
            ];

            try {
                $db->insertObject('#__sportsmanagement_sports_type', $record);
                $id = (int) $db->insertid();
                $this->my_text .= '<span style="color:' . $this->storeSuccessColor . '"><strong>'
                    . Text::sprintf('COM_SPORTSMANAGEMENT_ADMIN_GLOBAL_SPORT_TYPE_INSERT_SUCCESS', strtoupper($token))
                    . '</strong></span><br />';
            } catch (\Throwable $e) {
                Log::add('SportsManagement database maintenance failed (' . get_class($e) . ').', Log::ERROR, 'com_sportsmanagement');
                self::resolveAdministratorApplication()->enqueueMessage(Text::_('JERROR_AN_ERROR_HAS_OCCURRED'), 'error');

                return false;
            }
        }

        if ((bool) ComponentHelper::getParams('com_sportsmanagement')->get('install_standard_position', 0)) {
            $this->addStandardForSportType($name, $id, $token, $isNew ? 0 : 1);
        }

        return $id;
    }

    /**
     * Read the bundled standard event and position structure for a sport.
     * Validates bounded string sport tokens before selecting local XML files,
     * parses XML without network access and populates the import arrays for
     * later bootstrap writes. Rejects nested legacy values before file access.
     *
     * @param mixed $type Parameter used by the native checkSportTypeStructur() operation.
     * @return bool Result of the checkSportTypeStructur() operation.
     */
    public function checkSportTypeStructur($type): bool
    {
        // Reject malformed legacy form values before selecting an XML file.
        // Never cast nested values or silently strip traversal characters.
        if (!is_string($type) || $type === '' || strlen($type) > 64
            || preg_match('/^[A-Za-z0-9_-]+$/D', $type) !== 1) {
            return false;
        }

        $token = strtolower($type);

        $file = JPATH_ADMINISTRATOR . '/components/com_sportsmanagement/helpers/sp_structur/' . $token . '.xml';
        $xml = $this->loadXml($file);

        if ($xml === null) {
            return false;
        }

        $this->_sport_types_events[$token] = [];
        $this->_sport_types_position[$token] = [];

        foreach ($xml->events as $event) {
            $row = new \stdClass();
            $row->name = 'COM_SPORTSMANAGEMENT_' . strtoupper($token) . '_E_' . strtoupper((string) $event->name);
            $row->icon = 'images/com_sportsmanagement/database/events/' . $token . '/' . basename(strtolower((string) $event->name['icon']));
            $this->_sport_types_events[$token][] = $row;
        }

        foreach ($xml->mainpositions as $position) {
            $row = new \stdClass();
            $row->name = 'COM_SPORTSMANAGEMENT_' . strtoupper($token) . '_F_' . strtoupper((string) $position->mainname);
            $row->switch = strtolower((string) $position->mainname['switch']);
            $row->parent = (int) $position->mainname['parent'];
            $row->content = (string) $position->mainname['content'];
            $this->_sport_types_position[$token][] = $row;
        }

        foreach ($xml->parentpositions as $parent) {
            $mainKey = 'COM_SPORTSMANAGEMENT_' . strtoupper($token) . '_F_' . strtoupper((string) $parent->parentname['main']);
            $row = new \stdClass();
            $row->name = 'COM_SPORTSMANAGEMENT_' . strtoupper($token) . '_'
                . strtoupper((string) $parent->parentname['art']) . '_' . strtoupper((string) $parent->parentname);
            $row->switch = strtolower((string) $parent->parentname['switch']);
            $row->parent = (int) $parent->parentname['parent'];
            $row->content = (string) $parent->parentname['content'];
            $row->events = (string) $parent->parentname['events'];
            $this->_sport_types_position_parent[$mainKey][] = $row;
        }

        return true;
    }

    /**
     * Insert missing event and position defaults for an existing sports category.
     * Uses cached XML definitions and avoids duplicating named records already
     * linked to the sport ID. Rejects malformed token and identifier inputs
     * before attempting filesystem or database operations.
     *
     * @param mixed $name Parameter used by the native addStandardForSportType() operation.
     * @param mixed $id Parameter used by the native addStandardForSportType() operation.
     * @param mixed $type Parameter used by the native addStandardForSportType() operation.
     * @param mixed $update Parameter used by the native addStandardForSportType() operation.
     * @return void Result of the addStandardForSportType() operation.
     */
    public function addStandardForSportType($name, $id, $type, $update = 0): void
    {
        // Validate identifiers and sport tokens before loading XML or SQL.
        $sportTypeId = self::positiveBootstrapId($id);

        if ($sportTypeId === 0 || !is_string($type) || $type === ''
            || strlen($type) > 64
            || preg_match('/^[A-Za-z0-9_-]+$/D', $type) !== 1) {
            return;
        }

        $token = strtolower($type);

        if (!isset($this->_sport_types_events[$token]) && !$this->checkSportTypeStructur($token)) {
            return;
        }

        $db = self::sportsDatabase();

        foreach ($this->_sport_types_events[$token] ?? [] as $event) {
            if ($this->findNamedSportRow($db, '#__sportsmanagement_eventtype', (string) $event->name, $sportTypeId) > 0) {
                continue;
            }

            $query = $this->build_InsertQuery_Event('eventtype', $event->name, $event->icon, $sportTypeId, 2);
            $db->setQuery($query);
            self::runJoomlaQuery(self::class, $db);

            if (!(bool) $update) {
                $this->my_text .= '<span style="color:' . $this->storeSuccessColor . '"><strong>'
                    . Text::sprintf('COM_SPORTSMANAGEMENT_ADMIN_GLOBAL_EVENTS_INSERT_SUCCESS', $event->name)
                    . '</strong></span><br />';
            }
        }

        foreach ($this->_sport_types_position[$token] ?? [] as $position) {
            $parentId = $this->findNamedSportRow($db, '#__sportsmanagement_position', (string) $position->name, $sportTypeId);

            if ($parentId <= 0) {
                $query = $this->build_InsertQuery_Position(
                    'position',
                    $position->name,
                    $position->switch,
                    $position->parent,
                    $position->content,
                    $sportTypeId,
                    1
                );
                $db->setQuery($query);
                self::runJoomlaQuery(self::class, $db);
                $parentId = (int) $db->insertid();

                if (!(bool) $update) {
                    $this->my_text .= '<span style="color:' . $this->storeSuccessColor . '"><strong>'
                        . Text::sprintf('COM_SPORTSMANAGEMENT_ADMIN_GLOBAL_POSITION_INSERT_SUCCESS', $position->name)
                        . '</strong></span><br />';
                }
            }

            foreach ($this->_sport_types_position_parent[$position->name] ?? [] as $child) {
                if ($this->findNamedSportRow($db, '#__sportsmanagement_position', (string) $child->name, $sportTypeId) > 0) {
                    continue;
                }

                $query = $this->build_InsertQuery_Position(
                    'position',
                    $child->name,
                    $child->switch,
                    $parentId,
                    $child->content,
                    $sportTypeId,
                    2
                );
                $db->setQuery($query);
                self::runJoomlaQuery(self::class, $db);

                if (!(bool) $update) {
                    $this->my_text .= '<span style="color:' . $this->storeSuccessColor . '"><strong>'
                        . Text::sprintf('COM_SPORTSMANAGEMENT_ADMIN_GLOBAL_PARENT_POSITION_INSERT_SUCCESS', $child->name)
                        . '</strong></span><br />';
                }
            }
        }
    }

    /**
     * Construct a name/sport-scoped lookup query for bootstrap records.
     * Restricts selectable tables to the eventtype and position allowlist,
     * validates legacy text and sport IDs before database resolution, and
     * binds both query parameters through Joomla's native query builder.
     *
     * @param mixed $tablename Parameter used by the native build_SelectQuery() operation.
     * @param mixed $param1 Parameter used by the native build_SelectQuery() operation.
     * @param mixed $st_id Parameter used by the native build_SelectQuery() operation.
     * @return mixed Result of the build_SelectQuery() operation.
     */
    public function build_SelectQuery($tablename, $param1, $st_id = 0)
    {
        $table = $this->allowedBootstrapTable(self::bootstrapText($tablename), ['eventtype', 'position']);
        $name = self::bootstrapText($param1, false);
        $sportTypeId = self::bootstrapId($st_id, true);
        $db = self::sportsDatabase();

        return $db->createQuery()
            ->select('*')
            ->from($db->quoteName('#__sportsmanagement_' . $table))
            ->where($db->quoteName('name') . ' = :bootstrapName')
            ->where($db->quoteName('sports_type_id') . ' = :bootstrapSportTypeId')
            ->bind(':bootstrapName', $name, ParameterType::STRING)
            ->bind(':bootstrapSportTypeId', $sportTypeId, ParameterType::INTEGER);
    }

    /**
     * Build a SQL insert for a standard sport event type.
     * Validates the whitelisted eventtype table, bounded text and numeric
     * fields before requesting a database, then quotes the safe insert values.
     *
     * @param mixed $tablename Parameter used by the native build_InsertQuery_Event() operation.
     * @param mixed $param1 Parameter used by the native build_InsertQuery_Event() operation.
     * @param mixed $param2 Parameter used by the native build_InsertQuery_Event() operation.
     * @param mixed $sports_type_id Parameter used by the native build_InsertQuery_Event() operation.
     * @param mixed $order_count Parameter used by the native build_InsertQuery_Event() operation.
     * @return mixed Result of the build_InsertQuery_Event() operation.
     */
    public function build_InsertQuery_Event($tablename, $param1, $param2, $sports_type_id, $order_count)
    {
        $table = $this->allowedBootstrapTable(self::bootstrapText($tablename), ['eventtype']);
        $name = self::bootstrapText($param1, false);
        $icon = self::bootstrapText($param2);
        $sportId = self::bootstrapId($sports_type_id);
        $ordering = self::bootstrapId($order_count, true);
        $db = self::sportsDatabase();
        $this->ensureImportIdColumn($db, '#__sportsmanagement_' . $table);

        return $db->createQuery()
            ->insert($db->quoteName('#__sportsmanagement_' . $table))
            ->columns($db->quoteName(['name', 'alias', 'icon', 'sports_type_id', 'published', 'ordering', 'import_id']))
            ->values(implode(',', [
                $db->quote($name),
                $db->quote(OutputFilter::stringURLSafe($name)),
                $db->quote($icon),
                $sportId,
                1,
                $ordering,
                0,
            ]));
    }

    /**
     * Build an insert query for a standard sport position.
     * Allows only the position table, validates bounded input and the switch
     * column against the physical schema, and inserts position details safely.
     *
     * @param mixed $tablename Parameter used by the native build_InsertQuery_Position() operation.
     * @param mixed $param1 Parameter used by the native build_InsertQuery_Position() operation.
     * @param mixed $param2 Parameter used by the native build_InsertQuery_Position() operation.
     * @param mixed $param3 Parameter used by the native build_InsertQuery_Position() operation.
     * @param mixed $param4 Parameter used by the native build_InsertQuery_Position() operation.
     * @param mixed $sports_type_id Parameter used by the native build_InsertQuery_Position() operation.
     * @param mixed $order_count Parameter used by the native build_InsertQuery_Position() operation.
     * @return mixed Result of the build_InsertQuery_Position() operation.
     */
    public function build_InsertQuery_Position($tablename, $param1, $param2, $param3, $param4, $sports_type_id, $order_count)
    {
        $table = $this->allowedBootstrapTable(self::bootstrapText($tablename), ['position']);
        $name = self::bootstrapText($param1, false);
        $switchColumn = self::bootstrapText($param2, false);
        $parentId = self::bootstrapId($param3, true);
        $content = self::bootstrapText($param4);
        $sportId = self::bootstrapId($sports_type_id);
        $ordering = self::bootstrapId($order_count, true);

        if (preg_match('/^[A-Za-z0-9_]+$/D', $switchColumn) !== 1) {
            throw new \InvalidArgumentException('Invalid position switch column.');
        }

        $db = self::sportsDatabase();
        $fullTable = '#__sportsmanagement_' . $table;
        $this->ensureImportIdColumn($db, $fullTable);
        $columns = $db->getTableColumns($fullTable, false);

        if ($switchColumn === '' || !array_key_exists($switchColumn, $columns)) {
            throw new \InvalidArgumentException('Invalid position switch column.');
        }

        return $db->createQuery()
            ->insert($db->quoteName($fullTable))
            ->columns($db->quoteName(['name', 'alias', $switchColumn, 'parent_id', 'sports_type_id', 'published', 'ordering', 'import_id']))
            ->values(implode(',', [
                $db->quote($name),
                $db->quote(OutputFilter::stringURLSafe($name)),
                $db->quote($content),
                $parentId,
                $sportId,
                1,
                $ordering,
                0,
            ]));
    }

    /**
     * Create a relation insert for a sport position and event type.
     * Validates both positive numeric identifiers before database access,
     * then checks import_id support and inserts into the fixed relation table.
     *
     * @param mixed $param1 Parameter used by the native build_InsertQuery_PositionEventType() operation.
     * @param mixed $param2 Parameter used by the native build_InsertQuery_PositionEventType() operation.
     * @return mixed Result of the build_InsertQuery_PositionEventType() operation.
     */
    public function build_InsertQuery_PositionEventType($param1, $param2)
    {
        $positionId = self::bootstrapId($param1);
        $eventId = self::bootstrapId($param2);
        $db = self::sportsDatabase();
        $table = '#__sportsmanagement_position_eventtype';
        $this->ensureImportIdColumn($db, $table);

        return $db->createQuery()
            ->insert($db->quoteName($table))
            ->columns($db->quoteName(['position_id', 'eventtype_id', 'import_id']))
            ->values(implode(',', [$positionId, $eventId, 0]));
    }

    /**
     * Validate a bounded string for sport bootstrap query construction.
     *
     * Rejects arrays, objects and oversized legacy values before the
     * database service is requested; empty text is accepted only for fields
     * such as optional icons and position content.
     *
     * @param mixed $value Legacy bootstrap text field.
     * @param bool $allowEmpty Whether an empty field is permitted.
     * @return string A safe scalar text value.
     * @throws \InvalidArgumentException When the input is invalid.
     */
    private static function bootstrapText(mixed $value, bool $allowEmpty = true): string
    {
        if (!is_string($value) || strlen($value) > 255
            || (!$allowEmpty && $value === '') || str_contains($value, "\0")) {
            throw new \InvalidArgumentException('Invalid bootstrap text field.');
        }

        return $value;
    }

    /**
     * Parse a bounded decimal bootstrap ID before issuing any SQL queries.
     *
     * Accepts positive native integers and zero-padded numeric strings.
     * Only ordering and parent references may explicitly allow zero.
     *
     * @param mixed $value Raw integer or decimal string from legacy XML.
     * @param bool $allowZero Whether a zero value is valid for this field.
     * @return int Validated integer identifier.
     * @throws \InvalidArgumentException For malformed or overflowing values.
     */
    private static function bootstrapId(mixed $value, bool $allowZero = false): int
    {
        if ($allowZero && ($value === 0 || $value === '0')) {
            return 0;
        }

        if (!is_int($value) && !is_string($value)) {
            throw new \InvalidArgumentException('Invalid bootstrap numeric identifier.');
        }

        if ($allowZero && is_string($value) && $value !== ''
            && strlen($value) <= 128 && preg_match('/^[0-9]+$/D', $value) === 1
            && trim($value, '0') === '') {
            return 0;
        }

        $id = self::positiveBootstrapId($value);

        if ($id === 0) {
            throw new \InvalidArgumentException('Invalid bootstrap numeric identifier.');
        }

        return $id;
    }

    /**
     * List existing tables with a permitted component prefix.
     * Filters the database driver table list to the current Joomla prefix plus the requested namespace and sorts it predictably.
     *
     * @param mixed $needle Parameter used by the native componentTables() operation.
     * @return array Result of the componentTables() operation.
     */
    private function componentTables(string $needle): array
    {
        $db = self::sportsDatabase();
        $prefix = (string) $db->getPrefix();
        $wanted = $prefix . $needle;
        $tables = array_values(array_filter(
            $db->getTableList(),
            static fn (string $table): bool => str_starts_with($table, $wanted)
        ));
        sort($tables, SORT_NATURAL | SORT_FLAG_CASE);

        return $tables;
    }

    /**
     * Replace an obsolete translation or path fragment in a trusted column.
     * Uses parameter-bound search and replacement strings to update only matching entries in a predefined table and field.
     *
     * @param mixed $table Parameter used by the native replaceFieldValue() operation.
     * @param mixed $field Parameter used by the native replaceFieldValue() operation.
     * @param mixed $search Parameter used by the native replaceFieldValue() operation.
     * @param mixed $replace Parameter used by the native replaceFieldValue() operation.
     * @return int Result of the replaceFieldValue() operation.
     */
    private function replaceFieldValue(string $table, string $field, string $search, string $replace): int
    {
        $db = self::sportsDatabase();
        $likeSearch = '%' . $search . '%';
        $query = $db->createQuery()
            ->update($db->quoteName($table))
            ->set(
                $db->quoteName($field) . ' = REPLACE('
                . $db->quoteName($field) . ', :replaceSearch, :replaceValue)'
            )
            ->where($db->quoteName($field) . ' LIKE :replaceLike')
            ->bind(':replaceSearch', $search, ParameterType::STRING)
            ->bind(':replaceValue', $replace, ParameterType::STRING)
            ->bind(':replaceLike', $likeSearch, ParameterType::STRING);
        $db->setQuery($query);

        if (!self::runJoomlaQuery(self::class, $db)) {
            return 0;
        }

        $affected = (int) $db->getAffectedRows();
        self::resolveAdministratorApplication()->enqueueMessage(Text::_('Wir haben ' . $affected . ' Datensätze aktualisiert.'), 'notice');

        return $affected;
    }

    /**
     * Construct translated administrator feedback for country bootstrap results.
     * Stores a success or error message with the configured colour used by the legacy database-tool view.
     *
     * @param mixed $success Parameter used by the native countryStatus() operation.
     * @return string Result of the countryStatus() operation.
     */
    private function countryStatus(bool $success): string
    {
        if ($success) {
            $this->my_text = '<span style="color:' . $this->storeSuccessColor . '"><strong>'
                . Text::_('COM_SPORTSMANAGEMENT_ADMIN_GLOBAL_COUNTRIES_INSERT_SUCCESS') . '</strong></span><br />';
        } else {
            $this->my_text = '<span style="color:' . $this->storeFailedColor . '"><strong>'
                . Text::_('COM_SPORTSMANAGEMENT_ADMIN_GLOBAL_COUNTRIES_INSERT_ERROR') . '</strong></span><br />';
        }

        return $this->my_text;
    }

    /**
     * Read trusted local bootstrap XML without external entity or network access.
     * Rejects missing/unreadable files, enables safe libxml error handling and returns parsed XML or null.
     *
     * @param mixed $file Parameter used by the native loadXml() operation.
     * @return ?\SimpleXMLElement Result of the loadXml() operation.
     */
    private function loadXml(string $file): ?\SimpleXMLElement
    {
        if (!is_file($file) || !is_readable($file)) {
            return null;
        }

        $previous = libxml_use_internal_errors(true);

        try {
            $xml = simplexml_load_file($file, \SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOBLANKS);

            return $xml instanceof \SimpleXMLElement ? $xml : null;
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }

    /**
     * Execute a Joomla query and return object rows with error reporting.
     * Uses the provided DatabaseInterface and enqueues an administrator error message instead of propagating SQL exceptions.
     *
     * @param mixed $db Parameter used by the native loadObjectList() operation.
     * @param mixed $query Parameter used by the native loadObjectList() operation.
     * @return array Result of the loadObjectList() operation.
     */
    private function loadObjectList(DatabaseInterface $db, $query): array
    {
        try {
            $db->setQuery($query);

            return $db->loadObjectList() ?: [];
        } catch (\Throwable $e) {
            Log::add('SportsManagement database maintenance failed (' . get_class($e) . ').', Log::ERROR, 'com_sportsmanagement');
                self::resolveAdministratorApplication()->enqueueMessage(Text::_('JERROR_AN_ERROR_HAS_OCCURRED'), 'error');

            return [];
        }
    }

    /**
     * Find an existing sport event or position by name and sports-type ID.
     * Builds a parameter-bound single-record lookup so defaults are not inserted twice.
     *
     * @param mixed $db Parameter used by the native findNamedSportRow() operation.
     * @param mixed $table Parameter used by the native findNamedSportRow() operation.
     * @param mixed $name Parameter used by the native findNamedSportRow() operation.
     * @param mixed $sportTypeId Parameter used by the native findNamedSportRow() operation.
     * @return int Result of the findNamedSportRow() operation.
     */
    private function findNamedSportRow(DatabaseInterface $db, string $table, string $name, int $sportTypeId): int
    {
        $query = $db->createQuery()
            ->select($db->quoteName('id'))
            ->from($db->quoteName($table))
            ->where($db->quoteName('name') . ' = :namedSportName')
            ->where($db->quoteName('sports_type_id') . ' = :namedSportTypeId')
            ->bind(':namedSportName', $name, ParameterType::STRING)
            ->bind(':namedSportTypeId', $sportTypeId, ParameterType::INTEGER);
        $db->setQuery($query, 0, 1);

        return (int) $db->loadResult();
    }

    /**
     * Add the legacy import_id column when a trusted bootstrap table lacks it.
     * Inspects current table columns and performs the required schema update through the guarded query runner.
     *
     * @param mixed $db Parameter used by the native ensureImportIdColumn() operation.
     * @param mixed $table Parameter used by the native ensureImportIdColumn() operation.
     * @return void Result of the ensureImportIdColumn() operation.
     */
    private function ensureImportIdColumn(DatabaseInterface $db, string $table): void
    {
        $columns = $db->getTableColumns($table, false);

        if (array_key_exists('import_id', $columns)) {
            return;
        }

        $db->setQuery(
            'ALTER TABLE ' . $db->quoteName($table)
            . ' ADD ' . $db->quoteName('import_id') . " INT NOT NULL DEFAULT 0"
        );
        self::runJoomlaQuery(self::class, $db);
    }

    /**
     * Enforce the exact allowlist of tables used by sport bootstrap SQL.
     * Rejects punctuation, whitespace and table names that are not explicitly permitted to prevent arbitrary table selection.
     *
     * @param mixed $table Parameter used by the native allowedBootstrapTable() operation.
     * @param mixed $allowed Parameter used by the native allowedBootstrapTable() operation.
     * @return string Result of the allowedBootstrapTable() operation.
     */
    private function allowedBootstrapTable(string $table, array $allowed): string
    {
        $clean = preg_replace('/[^A-Za-z0-9_]/', '', $table) ?? '';

        if ($clean !== $table || !in_array($clean, $allowed, true)) {
            throw new \InvalidArgumentException('Invalid bootstrap table.');
        }

        return $clean;
    }

    /**
     * Resolve the primary SportsManagement database through Joomla DI.
     * Obtains DatabaseInterface from the service container and delegates its selection to the administrator database resolver.
     *
     * @return DatabaseInterface Result of the sportsDatabase() operation.
     */
    private static function sportsDatabase(): DatabaseInterface
    {
        return (new SportsManagementDatabaseResolver())->resolve(
            0,
            Factory::getContainer()->get(DatabaseInterface::class)
        );
    }
    /**
     * Resolve the native Joomla administrator application for database tooling.
     * Loads AdministratorApplication from the container and checks its client type before maintenance error reporting.
     *
     * @return AdministratorApplication Result of the resolveAdministratorApplication() operation.
     */
    private static function resolveAdministratorApplication(): AdministratorApplication
    {
        /** @var AdministratorApplication $app */
        $app = Factory::getContainer()->get(AdministratorApplication::class);

        if (!$app->isClient('administrator')) {
            throw new \RuntimeException('SportsManagement database tool model requires the Joomla administrator application.', 500);
        }

        return $app;
    }

}
