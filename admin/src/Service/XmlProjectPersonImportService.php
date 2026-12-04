<?php
/**
 * Joomla 5/6 native project XML person importer.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Administrator\Service;

\defined('_JEXEC') or die;

use Joomla\CMS\Filter\OutputFilter;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use RuntimeException;

/**
 * Prepares project XML import step 13 and promotes local person IDs.
 */
final class XmlProjectPersonImportService
{
    private readonly PlaygroundGeocoder $geocoder;

    /**
     * Initialise the XML person importer with the target database and an optional geocoder, creating the default geocoder when none is supplied.
     * @param DatabaseInterface $database Target database connection.
     * @param PlaygroundGeocoder|null $geocoder Optional geocoder.
     */
    public function __construct(
        private readonly DatabaseInterface $database,
        ?PlaygroundGeocoder $geocoder = null
    ) {
        $this->geocoder = $geocoder ?? new PlaygroundGeocoder($database);
    }

    /**
     * Prepare imported person records for the selected season. Validate explicit existing-person selections, match new candidates by identity, resolve position mappings and ensure seasonal person assignments. Return the updated import form selections.
     * Validate name encodings before identity lookup and preserve complete UTF-8 characters within the historical 45-byte limits.
     * @param array<string,mixed> $post Current import selections.
     * @param array<string,mixed> $parsedData Parsed XML records.
     * @return array<string,mixed> Updated person selections.
     */
    public function prepare(array $post, array $parsedData): array
    {
        $rawSeason = $post['season'] ?? ($post['filter_season'] ?? 0);
        $seasonId = XmlImportIdentifier::positiveId($rawSeason);

        if ($seasonId <= 0 && !XmlImportIdentifier::isAbsentId($rawSeason)) {
            throw new RuntimeException('Invalid season for project person import.', 400);
        }
        $positionIdMap = $this->buildPositionIdMap($post, $parsedData);

        $columns = null;
        $verifiedSeasonPersons = [];

        foreach (array_values((array) ($parsedData['person'] ?? [])) as $key => $source) {
            if (!is_object($source)) {
                continue;
            }

            $rawAgeGroup = $post['personAgeGroup_' . $key] ?? ($source->agegroup_id ?? 0);
            $rawDatabaseId = $post['dbPersonID_' . $key] ?? 0;
            $ageGroupId = XmlImportIdentifier::positiveId($rawAgeGroup);
            $databaseId = XmlImportIdentifier::positiveId($rawDatabaseId);

            if (($ageGroupId <= 0 && !XmlImportIdentifier::isAbsentId($rawAgeGroup))
                || ($databaseId <= 0 && !XmlImportIdentifier::isAbsentId($rawDatabaseId))) {
                throw new RuntimeException('Invalid person selection or age group for project XML import.', 400);
            }

            if ($databaseId > 0) {
                if ($this->findById($databaseId) === null) {
                    throw new RuntimeException('Selected person was not found.', 404);
                }

                $columns ??= $this->database->getTableColumns('#__sportsmanagement_person');
                $this->updateExistingPerson($databaseId, $source, $ageGroupId, $columns);
                $this->ensureSeasonPerson($databaseId, $seasonId, $verifiedSeasonPersons);
                unset($post['personID_' . $key]);
                continue;
            }

            if (!array_key_exists('personID_' . $key, $post)) {
                continue;
            }

            $rawNames = [
                $post['personLastname_' . $key] ?? ($source->lastname ?? ''),
                $post['personFirstname_' . $key] ?? ($source->firstname ?? ''),
                $post['personNickname_' . $key] ?? ($source->nickname ?? ''),
            ];
            $names = [];

            foreach ($rawNames as $rawName) {
                if (!is_scalar($rawName) || !mb_check_encoding((string) $rawName, 'UTF-8')) {
                    throw new RuntimeException('Invalid person name for project XML import.', 400);
                }

                $names[] = mb_strcut(trim((string) $rawName), 0, 45, 'UTF-8');
            }

            [$lastname, $firstname, $nickname] = $names;
            $birthday = substr(
                trim((string) ($post['personBirthday_' . $key] ?? ($source->birthday ?? ''))),
                0,
                10
            );

            if ($lastname === '' || $firstname === '') {
                throw new RuntimeException('Missing person name for project XML import.', 400);
            }

            $existing = $this->findByIdentity($lastname, $firstname, $nickname, $birthday);

            if ($existing !== null) {
                $databaseId = XmlImportIdentifier::positiveId($existing->id ?? null);

                if ($databaseId <= 0) {
                    throw new RuntimeException('Existing person has no valid database ID.', 500);
                }
                $columns ??= $this->database->getTableColumns('#__sportsmanagement_person');
                $this->updateExistingPerson($databaseId, $source, $ageGroupId, $columns);
                $this->ensureSeasonPerson($databaseId, $seasonId, $verifiedSeasonPersons);
            } else {
                $columns ??= $this->database->getTableColumns('#__sportsmanagement_person');
                $row = $this->filterSourceFields($source, $columns);
                $row->lastname = $lastname;
                $row->firstname = $firstname;
                $row->nickname = $nickname;
                $row->birthday = $birthday;
                $row->info = array_key_exists('personInfo_' . $key, $post)
                    ? substr((string) $post['personInfo_' . $key], 0, 50)
                    : (string) ($source->info ?? '');
                $row->knvbnr = array_key_exists('personKnvbnr_' . $key, $post)
                    ? substr((string) $post['personKnvbnr_' . $key], 0, 10)
                    : (string) ($source->knvbnr ?? '');
                $row->agegroup_id = $ageGroupId;
                $row->published = 1;
                $row->alias = OutputFilter::stringURLSafe(trim($firstname . ' ' . $lastname));

                $oldPositionId = XmlImportIdentifier::positiveId($source->position_id ?? null);
                $row->position_id = $oldPositionId > 0
                    ? XmlImportIdentifier::positiveId($positionIdMap[$oldPositionId] ?? null)
                    : 0;

                if ((!isset($row->location) || trim((string) $row->location) === '')
                    && isset($source->city)
                ) {
                    $row->location = (string) $source->city;
                }

                $addressCountry = $this->normaliseCountry(
                    (string) ($row->address_country ?? ($source->address_country ?? ''))
                );

                if ($addressCountry !== '') {
                    $row->address_country = $addressCountry;
                }

                $location = (object) [
                    'address' => (string) ($source->address ?? ($row->address ?? '')),
                    'city' => (string) ($source->city ?? ($source->location ?? ($row->location ?? ''))),
                    'zipcode' => (string) ($source->zipcode ?? ($row->zipcode ?? '')),
                    'country' => $addressCountry,
                ];
                $geo = $this->geocoder->geocode($location);

                if ($geo !== null) {
                    if ($geo['latitude'] !== null) {
                        $row->latitude = $geo['latitude'];
                    }

                    if ($geo['longitude'] !== null) {
                        $row->longitude = $geo['longitude'];
                    }

                    if ($geo['state'] !== '') {
                        $row->state = $geo['state'];
                    }
                }

                $row = $this->filterTableFields($row, $columns);

                XmlImportPicturePath::normaliseFields($row, ['picture']);

                if (!$this->database->insertObject('#__sportsmanagement_person', $row)) {
                    throw new RuntimeException(
                        'Unable to store project person: ' . $firstname . ' ' . $lastname,
                        500
                    );
                }

                $databaseId = XmlImportIdentifier::positiveId($this->database->insertid());

                if ($databaseId <= 0) {
                    throw new RuntimeException('Imported person has no database ID.', 500);
                }
                $this->ensureSeasonPerson($databaseId, $seasonId, $verifiedSeasonPersons);
            }

            if ($databaseId <= 0) {
                throw new RuntimeException('Prepared project person has no database ID.', 500);
            }

            $post['dbPersonID_' . $key] = $databaseId;
            unset($post['personID_' . $key]);
        }

        return $post;
    }

    /**
     * Collect positive source-to-target position identifiers from the parent-position and position import selections, allowing later mappings to replace earlier ones.
     * @param array<string,mixed> $post Current import selections.
     * @param array<string,mixed> $parsedData Parsed XML records.
     * @return array<int,int> Source position IDs mapped to target IDs.
     */
    private function buildPositionIdMap(array $post, array $parsedData): array
    {
        $map = [];

        foreach (array_values((array) ($parsedData['parentposition'] ?? [])) as $key => $source) {
            if (!is_object($source)) {
                continue;
            }

            $oldId = XmlImportIdentifier::positiveId($source->id ?? null);
            $databaseId = XmlImportIdentifier::positiveId($post['dbParentPositionID_' . $key] ?? null);

            if ($oldId > 0 && $databaseId > 0) {
                $map[$oldId] = $databaseId;
            }
        }

        foreach (array_values((array) ($parsedData['position'] ?? [])) as $key => $source) {
            if (!is_object($source)) {
                continue;
            }

            $oldId = XmlImportIdentifier::positiveId($source->id ?? null);
            $databaseId = XmlImportIdentifier::positiveId($post['dbPositionID_' . $key] ?? null);

            if ($oldId > 0 && $databaseId > 0) {
                $map[$oldId] = $databaseId;
            }
        }

        return $map;
    }

    /**
     * Update the existing person's information and age-group assignment only when those columns are supported by the installed schema. Skip the update if neither field exists.
     * @param int $personId Target person identifier.
     * @param object $source Imported person record.
     * @param int $ageGroupId Selected age-group identifier.
     * @param array<string,mixed> $columns Installed person table metadata for this import.
     * @return void
     * @throws RuntimeException If the update fails.
     */
    private function updateExistingPerson(int $personId, object $source, int $ageGroupId, array $columns): void
    {
        $row = (object) ['id' => $personId];

        if (array_key_exists('info', $columns)) {
            $row->info = (string) ($source->info ?? '');
        }

        if (array_key_exists('agegroup_id', $columns)) {
            $row->agegroup_id = $ageGroupId;
        }

        if (count(get_object_vars($row)) === 1) {
            return;
        }

        if (!$this->database->updateObject('#__sportsmanagement_person', $row, 'id')) {
            throw new RuntimeException('Unable to update existing project person.', 500);
        }
    }

    /**
     * Ensure that a positive person and season have a seasonal assignment of player type with team identifier zero. Reuse an existing relation and insert one only when none exists.
     * @param int $personId Person identifier.
     * @param int $seasonId Season identifier.
     * @param array<string,bool> $verified Successfully checked relations in this import only.
     * @return void
     * @throws RuntimeException If insertion fails.
     */
    private function ensureSeasonPerson(int $personId, int $seasonId, array &$verified): void
    {
        if ($personId <= 0 || $seasonId <= 0) {
            return;
        }

        $key = $seasonId . ':' . $personId;
        if (isset($verified[$key])) {
            return;
        }

        $personType = 1;
        $teamId = 0;
        $query = $this->database->createQuery()
            ->select('COUNT(*)')
            ->from($this->database->quoteName('#__sportsmanagement_season_person_id'))
            ->where($this->database->quoteName('person_id') . ' = :personId')
            ->where($this->database->quoteName('season_id') . ' = :seasonId')
            ->where($this->database->quoteName('team_id') . ' = :teamId')
            ->where($this->database->quoteName('persontype') . ' = :personType')
            ->bind(':personId', $personId, ParameterType::INTEGER)
            ->bind(':seasonId', $seasonId, ParameterType::INTEGER)
            ->bind(':teamId', $teamId, ParameterType::INTEGER)
            ->bind(':personType', $personType, ParameterType::INTEGER);
        $this->database->setQuery($query);

        if (XmlImportIdentifier::positiveId($this->database->loadResult()) > 0) {
            $verified[$key] = true;
            return;
        }

        $relation = (object) [
            'person_id' => $personId,
            'season_id' => $seasonId,
            'team_id' => $teamId,
            'persontype' => $personType,
        ];

        if (!$this->database->insertObject('#__sportsmanagement_season_person_id', $relation)) {
            throw new RuntimeException('Unable to store project person season relation.', 500);
        }

        $verified[$key] = true;
    }

    /**
     * Look up the target person identifier using a bound primary-key parameter to verify that a selected person exists.
     * @param int $id Target person identifier.
     * @return object|null Matching record or null.
     */
    private function findById(int $id): ?object
    {
        $query = $this->database->createQuery()
            ->select($this->database->quoteName('id'))
            ->from($this->database->quoteName('#__sportsmanagement_person'))
            ->where($this->database->quoteName('id') . ' = :id')
            ->bind(':id', $id, ParameterType::INTEGER);
        $this->database->setQuery($query, 0, 1);

        return $this->database->loadObject() ?: null;
    }

    /**
     * Find a person matching the exact last name, first name, nickname and birthday to avoid creating duplicate person records during import.
     * @param string $lastname Last name.
     * @param string $firstname First name.
     * @param string $nickname Nickname.
     * @param string $birthday Birthday string.
     * @return object|null Matching person or null.
     */
    private function findByIdentity(
        string $lastname,
        string $firstname,
        string $nickname,
        string $birthday
    ): ?object {
        $query = $this->database->createQuery()
            ->select($this->database->quoteName('id'))
            ->from($this->database->quoteName('#__sportsmanagement_person'))
            ->where($this->database->quoteName('lastname') . ' = :lastname')
            ->where($this->database->quoteName('firstname') . ' = :firstname')
            ->where($this->database->quoteName('nickname') . ' = :nickname')
            ->where($this->database->quoteName('birthday') . ' = :birthday')
            ->bind(':lastname', $lastname, ParameterType::STRING)
            ->bind(':firstname', $firstname, ParameterType::STRING)
            ->bind(':nickname', $nickname, ParameterType::STRING)
            ->bind(':birthday', $birthday, ParameterType::STRING);
        $this->database->setQuery($query, 0, 1);

        return $this->database->loadObject() ?: null;
    }

    /**
     * Copy supported XML person fields using the current import's column metadata.
     * Exclude the source primary key and nested values; convert scalars to strings and preserve null.
     * @param object $source Imported record.
     * @param array<string,mixed> $columns Installed person table columns.
     * @return object Filtered insert record.
     */
    private function filterSourceFields(object $source, array $columns): object
    {
        $row = new \stdClass();

        foreach ($source as $field => $value) {
            $field = (string) $field;

            if ($field === 'id' || !array_key_exists($field, $columns) || (!is_scalar($value) && $value !== null)) {
                continue;
            }

            $row->{$field} = is_scalar($value) ? (string) $value : $value;
        }

        return $row;
    }

    /**
     * Retain only properties present in the installed person table schema, using the
     * same column metadata as the source filter while preserving prepared values.
     * @param object $source Proposed record.
     * @param array<string,mixed> $columns Installed person table columns.
     * @return object Schema-compatible record.
     */
    private function filterTableFields(object $source, array $columns): object
    {
        $row = new \stdClass();

        foreach ($source as $field => $value) {
            if (array_key_exists((string) $field, $columns)) {
                $row->{$field} = $value;
            }
        }

        return $row;
    }

    /**
     * Trim the imported country value and convert numeric legacy country identifiers using the historical country-code table. Preserve nonnumeric and unmapped values.
     * @param string $country Source country value.
     * @return string Country code or unmapped value.
     */
    private function normaliseCountry(string $country): string
    {
        $country = trim($country);

        if ($country === '' || !ctype_digit($country)) {
            return $country;
        }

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

        return $countries[(int) $country] ?? $country;
    }
}
