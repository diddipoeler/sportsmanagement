<?php
/**
 * Native Joomla 5/6 facade for the XML import workflow.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Administrator\Model;

\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Administrator\Service\SportsManagementAdministratorApplicationResolver;
use Diddipoeler\Component\SportsManagement\Administrator\Service\XmlClubImportService;
use Diddipoeler\Component\SportsManagement\Administrator\Service\XmlElanskaImportParserService;
use Diddipoeler\Component\SportsManagement\Administrator\Service\XmlEventImportService;
use Diddipoeler\Component\SportsManagement\Administrator\Service\XmlPersonImportService;
use Diddipoeler\Component\SportsManagement\Administrator\Service\XmlPlaygroundImportService;
use Diddipoeler\Component\SportsManagement\Administrator\Service\XmlPositionImportService;
use Diddipoeler\Component\SportsManagement\Administrator\Service\XmlProjectImportService;
use Diddipoeler\Component\SportsManagement\Administrator\Service\XmlStatisticImportService;
use Diddipoeler\Component\SportsManagement\Administrator\Service\XmlTeamImportService;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Model\BaseDatabaseModel;
use Joomla\Database\ParameterType;
use Joomla\Database\DatabaseInterface;
use Diddipoeler\Component\SportsManagement\Administrator\Helper\LegacyModelDatabaseHelper;

/**
 * Native Joomla 5/6 facade for the XML import workflow.
 *
 * Normal JLG/XML parsing, the Èlanska source format, standalone XML writes,
 * the complete numbered project import graph and read-only lookup/update
 * operations are handled natively.
 */
final class JlxmlimportModel extends BaseDatabaseModel
{
    /**
     * Bind the XML import engine to the authorised administrator database.
     * Validates the request or saved selection before resolving the connection.
     * Import services subsequently receive this exact driver via getDatabase().
     * @param DatabaseInterface $db Default Joomla database connection.
     * @return void
     * @throws \InvalidArgumentException If the database selector is malformed.
     */
    public function setDatabase(DatabaseInterface $db): void
    {
        parent::setDatabase(LegacyModelDatabaseHelper::resolve($db));
    }

    private const RECORD_COLLECTIONS = [
        'LeagueDivision' => 'division',
        'Club' => 'club',
        'JL_Team' => 'team',
        'ProjectTeam' => 'projectteam',
        'TeamTool' => 'teamtool',
        'Round' => 'round',
        'Match' => 'match',
        'Playground' => 'playground',
        'Template' => 'template',
        'EventType' => 'event',
        'Position' => 'position',
        'ParentPosition' => 'parentposition',
        'ProjectReferee' => 'projectreferee',
        'ProjectPosition' => 'projectposition',
        'Person' => 'person',
        'TeamPlayer' => 'teamplayer',
        'TeamStaff' => 'teamstaff',
        'TeamTraining' => 'teamtraining',
        'MatchPlayer' => 'matchplayer',
        'MatchStaff' => 'matchstaff',
        'MatchReferee' => 'matchreferee',
        'MatchEvent' => 'matchevent',
        'PositionEventType' => 'positioneventtype',
        'Statistic' => 'statistic',
        'PositionStatistic' => 'positionstatistic',
        'MatchStaffStatistic' => 'matchstaffstatistic',
        'MatchStatistic' => 'matchstatistic',
        'Treeto' => 'treeto',
        'TreetoNode' => 'treetonode',
        'TreetoMatch' => 'treetomatch',
    ];

    public string $import_version = '';

    private array $parsedData = [];

    /**
     * Determine the original import project ID for the currently selected project.
     * Reads the active project from administrator session state and retrieves its import mapping using a parameter-bound database query.
     * @return int|false Legacy import project identifier, or false if no project is selected or mapped.
     */
    public function getDataUpdateImportID(): int|false
    {
        $app = SportsManagementAdministratorApplicationResolver::resolve();
        $option = $app->getInput()->getCmd('option', 'com_sportsmanagement');
        $projectId = (int) $app->getUserState($option . '.pid', 0);

        if ($projectId <= 0) {
            return false;
        }

        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select($db->quoteName('import_project_id'))
            ->from($db->quoteName('#__sportsmanagement_project'))
            ->where($db->quoteName('id') . ' = :projectId')
            ->bind(':projectId', $projectId, ParameterType::INTEGER);
        $db->setQuery($query, 0, 1);
        $importProjectId = $db->loadResult();

        return $importProjectId === null ? false : (int) $importProjectId;
    }

    /**
     * Return Joomla users that can be assigned during an XML import.
     * Loads user IDs and usernames from the modern users table without relying on the removed Joomla usertype column.
     * @param bool $isAdmin Historical administrator filter retained for API compatibility; the complete list is returned.
     * @return array<int, object> User records sorted by username.
     */
    public function getUserList(bool $isAdmin = false): array
    {
        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select([
                $db->quoteName('id'),
                $db->quoteName('username'),
            ])
            ->from($db->quoteName('#__users'))
            ->order($db->quoteName('username') . ' ASC');

        // The historical `usertype` column no longer exists in modern Joomla.
        // Current XML import callers request the complete user list, so keep
        // the argument for API compatibility without reintroducing that query.
        $db->setQuery($query);

        return $db->loadObjectList() ?: [];
    }

    /**
     * List existing projects that may be selected as XML import templates.
     * Queries non-master SportsManagement projects and returns value/text option records sorted by project name.
     * @return array<int, object> Existing project choices for the import form.
     */
    public function getTemplateList(): array
    {
        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select([
                $db->quoteName('id', 'value'),
                $db->quoteName('name', 'text'),
            ])
            ->from($db->quoteName('#__sportsmanagement_project'))
            ->where($db->quoteName('master_template') . ' = 0')
            ->order($db->quoteName('name') . ' ASC');
        $db->setQuery($query);

        return $db->loadObjectList() ?: [];
    }

    /**
     * Load available clubs for matching imported records to existing clubs.
     * Reads club identifiers, display names and countries from the native component database.
     * @return array<int, object> Existing club records sorted alphabetically.
     */
    public function getNewClubList(): array
    {
        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select([
                $db->quoteName('id'),
                $db->quoteName('name'),
                $db->quoteName('country'),
            ])
            ->from($db->quoteName('#__sportsmanagement_club'))
            ->order($db->quoteName('name') . ' ASC');
        $db->setQuery($query);

        return $db->loadObjectList() ?: [];
    }

    /**
     * Build select-box choices from clubs already stored in SportsManagement.
     * Aliases the club ID and name as value and text and includes the country for import mapping.
     * @return array<int, object> Club select options with country metadata.
     */
    public function getNewClubListSelect(): array
    {
        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select([
                $db->quoteName('id', 'value'),
                $db->quoteName('name', 'text'),
                $db->quoteName('country'),
            ])
            ->from($db->quoteName('#__sportsmanagement_club'))
            ->order($db->quoteName('name') . ' ASC');
        $db->setQuery($query);

        return $db->loadObjectList() ?: [];
    }

    /**
     * Collect existing club/team associations for incoming XML records.
     * Joins club and team records so imports can compare names and countries before linking teams.
     * @return array<int, object> Club-team records for the import matching interface.
     */
    public function getClubAndTeamList(): array
    {
        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select([
                $db->quoteName('c.id'),
                $db->quoteName('c.name', 'club_name'),
                $db->quoteName('t.name', 'team_name'),
                $db->quoteName('c.country'),
            ])
            ->from($db->quoteName('#__sportsmanagement_club', 'c'))
            ->join(
                'INNER',
                $db->quoteName('#__sportsmanagement_team', 't')
                . ' ON ' . $db->quoteName('t.club_id') . ' = ' . $db->quoteName('c.id')
            )
            ->order($db->quoteName('c.name') . ' ASC, ' . $db->quoteName('t.name') . ' ASC');
        $db->setQuery($query);

        return $db->loadObjectList() ?: [];
    }

    /**
     * Build human-readable team selectors for the import wizard.
     * Joins clubs and teams and formats an option label combining the club, team and team information.
     * @return array<int, object> Value/text team options and corresponding club data.
     */
    public function getClubAndTeamListSelect(): array
    {
        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select([
                $db->quoteName('t.id', 'value'),
                'CONCAT('
                    . $db->quoteName('c.name') . ', '
                    . $db->quote(' - ') . ', '
                    . $db->quoteName('t.name') . ', '
                    . $db->quote(' (') . ', '
                    . $db->quoteName('t.info') . ', '
                    . $db->quote(')')
                    . ') AS ' . $db->quoteName('text'),
                $db->quoteName('t.club_id'),
                $db->quoteName('c.name', 'club_name'),
                $db->quoteName('t.name', 'team_name'),
                $db->quoteName('c.country'),
            ])
            ->from($db->quoteName('#__sportsmanagement_club', 'c'))
            ->join(
                'INNER',
                $db->quoteName('#__sportsmanagement_team', 't')
                . ' ON ' . $db->quoteName('t.club_id') . ' = ' . $db->quoteName('c.id')
            )
            ->order($db->quoteName('c.name') . ' ASC, ' . $db->quoteName('t.name') . ' ASC');
        $db->setQuery($query);

        return $db->loadObjectList() ?: [];
    }

    /**
     * Parse the uploaded XML import file into collections of SportsManagement records.
     * Loads the staged XML file, detects historical export formats, maps record types into collections and normalises media paths and language keys. The previous libxml error-reporting mode is restored on every return path.
     * @param array $post Optional import form data retained for compatibility with legacy callers.
     * @return array<string, mixed>|false Parsed import collections or false when the import is invalid.
     */
    public function getData(array $post = []): mixed
    {
        $app = SportsManagementAdministratorApplicationResolver::resolve();
        $option = $app->getInput()->getCmd('option', 'com_sportsmanagement') ?: 'com_sportsmanagement';
        $isElanskaImport = (bool) $app->getUserState($option . 'importelanska', false);

        $this->parsedData = [];
        $this->import_version = '';
        $previousXmlErrorMode = libxml_use_internal_errors(true);
        libxml_clear_errors();

        try {
        $xmlData = $this->loadXmlImport();

        if ($xmlData === false) {
            $this->reportXmlErrors();

            return false;
        }

        if ($isElanskaImport) {
            try {
                $this->parsedData = (new XmlElanskaImportParserService($this->getDatabase()))->parse(
                    $xmlData,
                    (string) $app->getUserState($option . 'country', ''),
                    (int) $app->getUserState($option . 'agegroup', 0),
                    (int) $app->getUserState($option . 'seasons', 0)
                );
                $this->import_version = 'NEW';
                $this->normaliseParsedData($option);

                return $this->parsedData;
            } catch (\Throwable $e) {
                $app->enqueueMessage($e->getMessage(), 'error');

                return false;
            }
        }

        if (!isset($xmlData->record) || !is_object($xmlData->record)) {
            $app->enqueueMessage(
                Text::sprintf(
                    'COM_SPORTSMANAGEMENT_ADMIN_XML_IMPORT_ERROR',
                    'Something is wrong inside the import file'
                ),
                'error'
            );

            return false;
        }

        foreach ($xmlData->record as $record) {
            $objectType = (string) $record['object'];

            switch ($objectType) {
                case 'JoomLeagueVersion':
                case 'SportsManagementVersion':
                    $this->parsedData['exportversion'] = $record;
                    break;

                case 'JoomLeague':
                    $this->parsedData['project'] = $record;
                    $this->import_version = 'OLD';
                    $app->enqueueMessage(Text::_('COM_SPORTSMANAGEMENT_ADMIN_XML_IMPORT_RENDERING_093'), '');
                    break;

                case 'JoomLeague15':
                    $this->parsedData['project'] = $record;
                    $this->import_version = 'NEW';
                    $app->enqueueMessage(Text::_('COM_SPORTSMANAGEMENT_ADMIN_XML_IMPORT_RENDERING_15'), '');
                    break;

                case 'JoomLeague20':
                case 'SportsManagement':
                    $this->parsedData['project'] = $record;
                    $this->import_version = 'NEW';
                    $app->enqueueMessage(Text::_('COM_SPORTSMANAGEMENT_ADMIN_XML_IMPORT_RENDERING_20'), '');
                    break;

                case 'League':
                    $this->parsedData['league'] = $record;
                    break;

                case 'Season':
                    $this->parsedData['season'] = $record;
                    break;

                case 'SportsType':
                    $this->parsedData['sportstype'] = $record;
                    break;

                default:
                    $collection = self::RECORD_COLLECTIONS[$objectType] ?? null;

                    if ($collection !== null) {
                        $this->parsedData[$collection][] = $record;
                    }
                    break;
            }
        }

        $this->normaliseParsedData($option);

        if (!empty($this->parsedData['teamtool'])) {
            $this->parsedData['projectteam'] = array_values($this->parsedData['teamtool']);
        }

        return $this->parsedData;
        } finally {
            // libxml's error mode is process-global; never leak import
            // settings into unrelated Joomla requests or components.
            libxml_clear_errors();
            libxml_use_internal_errors($previousXmlErrorMode);
        }
    }

    /**
     * Find existing match records corresponding to incoming XML match IDs.
     * Loads parsed import records when necessary, looks up existing fixtures and prepares update status messages for the import interface.
     * @return array<string, string> Match update preview and status messages.
     */
    public function getDataUpdate(): array
    {
        if ($this->parsedData === []) {
            $data = $this->getData();

            if (!is_array($data)) {
                return [];
            }
        }

        $db = $this->getDatabase();
        $message = '';

        foreach ((array) ($this->parsedData['match'] ?? []) as $value) {
            $importMatchId = (int) ($value->id ?? 0);

            if ($importMatchId <= 0) {
                continue;
            }

            $query = $db->createQuery()
                ->select([
                    $db->quoteName('m.id'),
                    $db->quoteName('m.match_date'),
                    $db->quoteName('t1.name', 'hometeam'),
                    $db->quoteName('t2.name', 'awayteam'),
                ])
                ->from($db->quoteName('#__sportsmanagement_match', 'm'))
                ->join(
                    'INNER',
                    $db->quoteName('#__sportsmanagement_project_team', 'pt1')
                    . ' ON ' . $db->quoteName('pt1.id') . ' = ' . $db->quoteName('m.projectteam1_id')
                )
                ->join(
                    'INNER',
                    $db->quoteName('#__sportsmanagement_season_team_id', 'st1')
                    . ' ON ' . $db->quoteName('st1.id') . ' = ' . $db->quoteName('pt1.team_id')
                )
                ->join(
                    'INNER',
                    $db->quoteName('#__sportsmanagement_team', 't1')
                    . ' ON ' . $db->quoteName('t1.id') . ' = ' . $db->quoteName('st1.team_id')
                )
                ->join(
                    'INNER',
                    $db->quoteName('#__sportsmanagement_project_team', 'pt2')
                    . ' ON ' . $db->quoteName('pt2.id') . ' = ' . $db->quoteName('m.projectteam2_id')
                )
                ->join(
                    'INNER',
                    $db->quoteName('#__sportsmanagement_season_team_id', 'st2')
                    . ' ON ' . $db->quoteName('st2.id') . ' = ' . $db->quoteName('pt2.team_id')
                )
                ->join(
                    'INNER',
                    $db->quoteName('#__sportsmanagement_team', 't2')
                    . ' ON ' . $db->quoteName('t2.id') . ' = ' . $db->quoteName('st2.team_id')
                )
                ->where($db->quoteName('m.import_match_id') . ' = :importMatchId')
                ->bind(':importMatchId', $importMatchId, ParameterType::INTEGER);
            $db->setQuery($query, 0, 1);
            $match = $db->loadObject();

            if (!$match) {
                continue;
            }

            $message .= '<span style="color:green">';
            $message .= Text::sprintf(
                'Update Match: %1$s / Match: %2$s - %3$s / Result: %4$s - %5$s',
                '</span><strong>' . (int) $match->id . '</strong><span style="color:green">',
                '</span><strong>' . (string) $match->hometeam . '</strong>',
                '<strong>' . (string) $match->awayteam . '</strong>',
                '<strong>' . (string) ($value->team1_result ?? '') . '</strong>',
                '<strong>' . (string) ($value->team2_result ?? '') . '</strong>'
            );
            $message .= '<br />';

            if (!isset($value->team1_result) || (string) $value->team1_result === '') {
                continue;
            }

            $update = (object) [
                'id' => (int) $match->id,
                'team1_result' => (int) $value->team1_result,
                'team2_result' => (int) ($value->team2_result ?? 0),
            ];

            try {
                $stored = $db->updateObject('#__sportsmanagement_match', $update, 'id');
            } catch (\Throwable) {
                $stored = false;
            }

            if (!$stored) {
                $message .= '<span style="color:red"> nicht gesichert - '
                    . (string) $match->match_date . '</span><br />';
                continue;
            }

            $message .= '<span style="color:green"> gesichert - '
                . (string) $match->match_date . '</span><br />';
        }

        return ['Update match data:' => $message];
    }

    /**
     * Dispatch a validated XML import to the appropriate native data writer.
     * Selects the club, event, person, playground or position import service when supported and delegates other import formats to the established workflow.
     * @param array $post Import form settings including the requested record type.
     * @return mixed Imported data or legacy status/error result.
     */
    public function importData(array $post): mixed
    {
        $nativeWriter = null;

        if (empty($post['importProject'])) {
            $nativeWriter = match ((string) ($post['importType'] ?? '')) {
                'clubs' => new XmlClubImportService($this->getDatabase()),
                'events' => new XmlEventImportService($this->getDatabase()),
                'persons' => new XmlPersonImportService($this->getDatabase()),
                'playgrounds' => new XmlPlaygroundImportService($this->getDatabase()),
                'positions' => new XmlPositionImportService($this->getDatabase()),
                'statistics' => new XmlStatisticImportService($this->getDatabase()),
                'teams' => new XmlTeamImportService($this->getDatabase()),
                default => null,
            };
        }

        if ($nativeWriter !== null) {
            if ($this->parsedData === []) {
                $data = $this->getData($post);

                if (!is_array($data)) {
                    $this->deleteImportFile();

                    return false;
                }
            }

            try {
                return $nativeWriter->import($post, $this->parsedData);
            } catch (\Throwable $e) {
                SportsManagementAdministratorApplicationResolver::resolve()->enqueueMessage($e->getMessage(), 'error');

                return false;
            } finally {
                $this->deleteImportFile();
            }
        }

        if (!empty($post['importProject'])) {
            $app = SportsManagementAdministratorApplicationResolver::resolve();
            $option = $app->getInput()->getCmd('option', 'com_sportsmanagement') ?: 'com_sportsmanagement';

            if ($this->parsedData === []) {
                $data = $this->getData($post);

                if (!is_array($data)) {
                    $this->deleteImportFile();

                    return false;
                }
            }

            try {
                $projectStep = (string) ComponentHelper::getParams('com_sportsmanagement')->get(
                    'backend_xmlimport_step',
                    1000
                );

                return (new XmlProjectImportService($this->getDatabase()))->import(
                    $post,
                    $this->parsedData,
                    $projectStep,
                    (int) $app->getUserState($option . 'projectidimport', 0),
                    $this->import_version
                );
            } catch (\Throwable $e) {
                $app->enqueueMessage($e->getMessage(), 'error');

                return false;
            } finally {
                $this->deleteImportFile();
            }
        }

        $type = trim((string) ($post['importType'] ?? ''));
        SportsManagementAdministratorApplicationResolver::resolve()->enqueueMessage(
            'Unsupported XML import type' . ($type !== '' ? ': ' . $type : '.'),
            'error'
        );
        $this->deleteImportFile();

        return false;
    }

    /**
     * Create the historical country-number to three-letter-code mapping.
     * Provides ISO-style and legacy football codes required by older XML export formats.
     * @return array<int, string> Country codes indexed by legacy country identifiers.
     */
    public function getCountryByOldid(): array
    {
        $countries = explode(
            ',',
            ',AFG,ALB,DZA,ASM,AND,AGO,AIA,ATA,ATG,ARG,ARM,ABW,AUS,AUT,AZE,BHS,BHR,BGD,BRB,BLR,BEL,BLZ,BEN,BMU,BTN,BOL,BIH,BWA,BVT,BRA,IOT,BRN,BGR,BFA,BDI,KHM,CMR,CAN,CPV,CYM,CAF,TCD,CHL,CHN,CXR,CCK,COL,COM,COG,COK,CRI,CIV,HRV,CUB,CYP,CZE,DNK,DJI,DMA,DOM,TMP,ECU,EGY,SLV,GNQ,ERI,EST,ETH,FLK,FRO,FJI,FIN,FRA,FXX,GUF,PYF,ATF,GAB,GMB,GEO,DEU,GHA,GIB,GRC,GRL,GRD,GLP,GUM,GTM,GIN,GNB,GUY,HTI,HMD,HND,HKG,HUN,ISL,IND,IDN,IRN,IRQ,IRL,ISR,ITA,JAM,JPN,JOR,KAZ,KEN,KIR,PRK,KOR,KWT,KGZ,LAO,LVA,LBN,LSO,LBR,LBY,LIE,LTU,LUX,MAC,MKD,MDG,MWI,MYS,MDV,MLI,MLT,MHL,MTQ,MRT,MUS,MYT,MEX,FSM,MDA,MCO,MNG,MSR,MAR,MOZ,MMR,NAM,NRU,NPL,NLD,ANT,NCL,NZL,NIC,NER,NGA,NIU,NFK,MNP,NOR,OMN,PAK,PLW,PAN,PNG,PRY,PER,PHL,PCN,POL,PRT,PRI,QAT,REU,ROM,RUS,RWA,KNA,LCA,VCT,WSM,SMR,STP,SAU,SEN,SYC,SLE,SGP,SVK,SVN,SLB,SOM,ZAF,SGS,ESP,LKA,SHN,SPM,SDN,SUR,SJM,SWZ,SWE,CHE,SYR,TWN,TJK,TZA,THA,TGO,TKL,TON,TTO,TUN,TUR,TKM,TCA,TUV,UGA,UKR,ARE,GBR,USA,UMI,URY,UZB,VUT,VAT,VEN,VNM,VGB,VIR,WLF,ESH,YEM'
        );
        $countries[238] = 'ZMB';
        $countries[239] = 'ZWE';
        $countries[240] = 'ENG';
        $countries[241] = 'SCO';
        $countries[242] = 'WAL';
        $countries[243] = 'ALA';
        $countries[244] = 'NEI';
        $countries[245] = 'MNE';
        $countries[246] = 'SRB';

        return $countries;
    }

    /**
     * Load the staged XML document using SimpleXML without external network access.
     * Checks that the temporary import file exists and the PHP XML extension is available, then parses the file with entity network access disabled.
     * @return \SimpleXMLElement|false Parsed XML root or false on validation or parsing failure.
     */
    private function loadXmlImport(): \SimpleXMLElement|false
    {
        $app = SportsManagementAdministratorApplicationResolver::resolve();
        $path = JPATH_SITE . '/tmp/sportsmanagement_import.jlg';

        if (!is_file($path)) {
            $app->enqueueMessage(
                Text::sprintf('COM_SPORTSMANAGEMENT_ADMIN_XML_IMPORT_ERROR', 'Missing import file'),
                'error'
            );

            return false;
        }

        if (!function_exists('simplexml_load_file')) {
            $app->enqueueMessage(
                Text::_('SimpleXML does not exist on your system!'),
                'error'
            );

            return false;
        }

        return @simplexml_load_file(
            $path,
            \SimpleXMLElement::class,
            LIBXML_NOCDATA | LIBXML_NONET
        );
    }

    /**
     * Remove the temporary XML upload after an import has finished.
     * Checks for the staged import file and deletes it when present, preserving the legacy cleanup contract.
     * @return void The temporary import file is removed where possible.
     */
    private function deleteImportFile(): void
    {
        $path = JPATH_SITE . '/tmp/sportsmanagement_import.jlg';

        if (is_file($path)) {
            @unlink($path);
        }
    }

    /**
     * Report libxml parsing diagnostics through Joomla administrator notifications.
     * Displays a generic error when no details exist and enumerates parser errors when available.
     * @return void Messages are queued in the administrator application.
     */
    private function reportXmlErrors(): void
    {
        $app = SportsManagementAdministratorApplicationResolver::resolve();
        $app->enqueueMessage(
            Text::sprintf(
                'COM_SPORTSMANAGEMENT_ADMIN_XML_IMPORT_ERROR',
                ' Load of the importfile failed:'
            ),
            'error'
        );
        $errors = libxml_get_errors();

        if ($errors === []) {
            $app->enqueueMessage(
                Text::sprintf('COM_SPORTSMANAGEMENT_ADMIN_XML_IMPORT_ERROR', ' Unknown error :-('),
                'error'
            );

            return;
        }

        foreach ($errors as $error) {
            $app->enqueueMessage(
                Text::sprintf('COM_SPORTSMANAGEMENT_ADMIN_XML_IMPORT_ERROR', trim($error->message)),
                'error'
            );
        }
    }

    /**
     * Normalise imported record properties before handing them to import writers.
     * Rewrites image paths and placeholders for people, teams, clubs and grounds, applies default country values, and updates language tokens.
     * @param string $option Joomla component option used to resolve placeholder settings.
     * @return void Updates the parsed import record collections in place.
     */
    private function normaliseParsedData(string $option): void
    {
        $params = ComponentHelper::getParams($option);

        foreach (['person', 'teamplayer', 'teamstaff', 'projectreferee'] as $collection) {
            foreach ((array) ($this->parsedData[$collection] ?? []) as $record) {
                $this->normaliseImageProperty($record, 'picture', (string) $params->get('ph_player', ''));
            }
        }

        foreach (['team', 'projectteam'] as $collection) {
            foreach ((array) ($this->parsedData[$collection] ?? []) as $record) {
                $this->normaliseImageProperty($record, 'picture', (string) $params->get('ph_team', ''));
            }
        }

        foreach ((array) ($this->parsedData['club'] ?? []) as $club) {
            $this->normaliseImageProperty($club, 'logo_big', (string) $params->get('ph_logo_big', ''));
            $this->normaliseImageProperty($club, 'logo_middle', (string) $params->get('ph_logo_medium', ''));
            $this->normaliseImageProperty($club, 'logo_small', (string) $params->get('ph_logo_small', ''));
        }

        foreach ((array) ($this->parsedData['playground'] ?? []) as $playground) {
            if (trim((string) ($playground->country ?? '')) === '') {
                $playground->country = 'DEU';
            }

            $this->normaliseImageProperty(
                $playground,
                'picture',
                (string) $params->get('ph_stadium', '')
            );
        }

        $this->normaliseLanguageKeys($option);
    }

    /**
     * Convert one imported image property to the SportsManagement media layout.
     * Replaces legacy JoomLeague paths, maps old media locations to images and substitutes configured placeholders for missing assets.
     * @param object $record Import record whose image property is updated.
     * @param string $property Name of the image property to normalise.
     * @param string $placeholder Fallback image path from component options.
     * @return void Mutates the selected record property.
     */
    private function normaliseImageProperty(object $record, string $property, string $placeholder): void
    {
        $value = (string) ($record->{$property} ?? '');
        $value = str_replace('com_joomleague', 'com_sportsmanagement', $value);
        $value = str_replace('media', 'images', $value);

        if ($value === '' || preg_match('/placeholders/i', $value)) {
            $value = $placeholder;
        }

        $record->{$property} = $value;
    }

    /**
     * Rewrite JoomLeague language constants to SportsManagement translation keys.
     * Derives the sport type, updates event and position names and reconciles imported positions with existing translated names.
     * @param string $option Component option prefix used for replacement tokens.
     * @return void Renames imported language keys and corresponding aliases.
     */
    private function normaliseLanguageKeys(string $option): void
    {
        $prefix = strtoupper($option);
        $sportTypeName = '';

        if (isset($this->parsedData['sportstype'])) {
            $name = str_replace(
                'COM_JOOMLEAGUE',
                $prefix,
                (string) ($this->parsedData['sportstype']->name ?? '')
            );
            $this->parsedData['sportstype']->name = $name;
            $parts = explode('_', $name);
            $sportTypeName = (string) array_pop($parts);
        }

        foreach ((array) ($this->parsedData['event'] ?? []) as $event) {
            $event->name = str_replace(
                'COM_JOOMLEAGUE',
                $prefix . ($sportTypeName !== '' ? '_' . $sportTypeName : ''),
                (string) ($event->name ?? '')
            );
        }

        $knownPositions = [];

        if ($sportTypeName !== '') {
            $db = $this->getDatabase();
            $positionNamePattern = '%' . $sportTypeName . '%';
            $query = $db->createQuery()
                ->select([
                    $db->quoteName('name'),
                    $db->quoteName('alias'),
                ])
                ->from($db->quoteName('#__sportsmanagement_position'))
                ->where($db->quoteName('name') . ' LIKE :positionNamePattern')
                ->bind(':positionNamePattern', $positionNamePattern, ParameterType::STRING);
            $db->setQuery($query);
            $knownPositions = $db->loadObjectList() ?: [];
        }

        foreach (['position', 'parentposition'] as $collection) {
            foreach ((array) ($this->parsedData[$collection] ?? []) as $position) {
                $position->name = str_replace(
                    'COM_JOOMLEAGUE',
                    $prefix . ($sportTypeName !== '' ? '_' . $sportTypeName : ''),
                    (string) ($position->name ?? '')
                );

                foreach ($knownPositions as $knownPosition) {
                    if ((string) $position->name === Text::_((string) $knownPosition->name)) {
                        $position->name = $knownPosition->name;
                        $position->alias = $knownPosition->alias;
                        break;
                    }
                }
            }
        }
    }
}
