<?php
/**
 * Joomla 5/6 standalone person XML import service.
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

/** Native writer for standalone person XML imports. */
final class XmlPersonImportService
{
    private readonly PlaygroundGeocoder $geocoder;

    /**
     * Initialise standalone person XML importing with Joomla's database and geocoder.
     * Uses an injected geocoder where available, otherwise creates the native service that resolves optional location coordinates.
     *
     * @param DatabaseInterface $database Joomla database driver.
     * @param PlaygroundGeocoder|null $geocoder Optional address geocoding service.
     * @return void
     */
    public function __construct(
        private readonly DatabaseInterface $database,
        ?PlaygroundGeocoder $geocoder = null
    ) {
        $this->geocoder = $geocoder ?? new PlaygroundGeocoder($database);
    }

    /**
     * Import selected people from a legacy SportsManagement XML document.
     * Rejects invalid season selectors before importing and skips rows with
     * malformed age-group or explicit local person IDs.
     * Reuses or creates person records, applies name and age-group overrides, avoids duplicate identities, normalises country/location data and ensures optional season-person relations.
     *
     * Validate name encodings before identity lookup and preserve complete UTF-8 characters within the historical 45-byte limits.
     * @param array<string,mixed> $post Administrator form selections, overrides and season.
     * @param array<string,mixed> $parsedData Parsed XML person records.
     * @return array<string,string> Escaped HTML import status messages.
     */
    public function import(array $post, array $parsedData): array
    {
        $message = '';
        $rawSeason = $post['filter_season'] ?? 0;
        $seasonId = XmlImportIdentifier::positiveId($rawSeason);

        if ($seasonId <= 0 && !XmlImportIdentifier::isAbsentId($rawSeason)) {
            return ['Importing person data:' => $message];
        }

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
                continue;
            }

            if ($databaseId > 0) {
                $existing = $this->findById($databaseId);

                if ($existing === null) {
                    continue;
                }

                $columns ??= $this->database->getTableColumns('#__sportsmanagement_person');
                $this->updateExistingPerson($databaseId, $source, $ageGroupId, $columns);
                $this->ensureSeasonPerson($databaseId, $seasonId, $verifiedSeasonPersons);
                $message .= $this->existingMessage($existing);
                continue;
            }

            // Disabled controls are not submitted. personID_* is only enabled
            // when the administrator chose creation of this imported person.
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
                    continue 2;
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
                continue;
            }

            $existing = $this->findByIdentity($lastname, $firstname, $nickname, $birthday);

            if ($existing !== null) {
                $message .= $this->existingMessage($existing);
                continue;
            }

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

            // A standalone person XML file cannot safely preserve a position
            // ID from a different SportsManagement database.
            $row->position_id = 0;

            // Older JoomLeague person exports used `city`, while the current
            // SportsManagement person table stores the same value as `location`.
            if ((!isset($row->location) || trim((string) $row->location) === '')
                && isset($source->city)
            ) {
                $row->location = (string) $source->city;
            }

            $addressCountry = $this->normaliseCountry((string) ($row->address_country ?? ($source->address_country ?? '')));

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
                    'Unable to store imported person: ' . $firstname . ' ' . $lastname,
                    500
                );
            }

            $personId = XmlImportIdentifier::positiveId($this->database->insertid());

            if ($personId <= 0) {
                throw new RuntimeException('Imported person has no database ID.', 500);
            }
            $this->ensureSeasonPerson($personId, $seasonId, $verifiedSeasonPersons);
            $message .= '<span style="color:green">Created new person data: </span><strong>'
                . $this->escape($this->personLabel($row)) . '</strong><br />';
        }

        return ['Importing person data:' => $message];
    }

    /**
     * Apply supported XML information and age-group values to a selected existing person.
     * Uses the current import's installed column metadata and leaves the person unchanged when there is no supported information to write.
     *
     * @param int $personId Local person identifier to update.
     * @param object $source Imported person information.
     * @param int $ageGroupId Validated destination age-group ID.
     * @param array<string,mixed> $columns Installed person table metadata for this import.
     * @return void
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
            throw new RuntimeException('Unable to update existing imported person.', 500);
        }
    }

    /**
     * Ensure the imported person has a team-independent player relation for the season.
     * Checks the person, season, team-zero and person-type identifiers before inserting a missing season-person relation.
     *
     * @param int $personId Existing or newly inserted person ID.
     * @param int $seasonId Target season identifier.
     * @param array<string,bool> $verified Successfully checked relations in this import only.
     * @return void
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
            throw new RuntimeException('Unable to store imported person season relation.', 500);
        }

        $verified[$key] = true;
    }

    /**
     * Load a local person record by a bound identifier during XML import.
     * Selects name, nickname and birthday details so the importer can reuse the chosen person and report their identity.
     *
     * @param int $id Local person identifier.
     * @return object|null Matching person identity, or null.
     */
    private function findById(int $id): ?object
    {
        $query = $this->database->createQuery()
            ->select([
                $this->database->quoteName('id'),
                $this->database->quoteName('lastname'),
                $this->database->quoteName('firstname'),
                $this->database->quoteName('nickname'),
                $this->database->quoteName('birthday'),
            ])
            ->from($this->database->quoteName('#__sportsmanagement_person'))
            ->where($this->database->quoteName('id') . ' = :id')
            ->bind(':id', $id, ParameterType::INTEGER);
        $this->database->setQuery($query, 0, 1);

        return $this->database->loadObject() ?: null;
    }

    /**
     * Look up an existing person using name, nickname and birth date.
     * Uses a combined bound query to prevent duplicate person creation across repeated imports when all identifying fields match.
     *
     * @param string $lastname Person's family name.
     * @param string $firstname Person's given name.
     * @param string $nickname Optional nickname.
     * @param string $birthday Birth date in the import format.
     * @return object|null Existing person with matching identity, or null.
     */
    private function findByIdentity(
        string $lastname,
        string $firstname,
        string $nickname,
        string $birthday
    ): ?object {
        $query = $this->database->createQuery()
            ->select([
                $this->database->quoteName('id'),
                $this->database->quoteName('lastname'),
                $this->database->quoteName('firstname'),
                $this->database->quoteName('nickname'),
                $this->database->quoteName('birthday'),
            ])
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
     * Retain XML person properties that exist in the local Joomla database schema.
     * Reuses the current import's schema metadata. Strips unknown fields, nested values
     * and source IDs, converts scalars to strings and preserves null.
     *
     * @param object $source Parsed external person record.
     * @param array<string,mixed> $columns Installed person table columns.
     * @return object Imported values that can be written to local columns.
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
     * Restrict a prepared person to columns supported by the installed schema.
     * Reuses the initial column metadata to drop temporary importer and geocoder
     * properties that are not defined on the destination person table.
     *
     * @param object $source Prepared person row.
     * @param array<string,mixed> $columns Installed person table columns.
     * @return object Person data with supported database fields only.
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
     * Convert a numeric legacy country index into the historic alpha-three code.
     * Preserves existing country strings and looks up numerical values in the original JoomLeague mapping when importing old XML records.
     *
     * @param string $country Raw address-country value.
     * @return string Normalised three-character country code, or the original value.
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

    /**
     * Build a safe administrator status line for a reused person.
     * Formats the person's identifying label and HTML-escapes it before inserting it into the legacy import report.
     *
     * @param object $person Existing local person record.
     * @return string HTML status line identifying a reused person.
     */
    private function existingMessage(object $person): string
    {
        return '<span style="color:orange">Using existing person data: </span><strong>'
            . $this->escape($this->personLabel($person)) . '</strong><br />';
    }

    /**
     * Format a readable person identity from the stored name and date fields.
     * Combines surname, given name, optional nickname and birthday so similarly named people are distinguishable in import results.
     *
     * @param object $person Person row or prepared imported record.
     * @return string Human-readable person name and optional identifying details.
     */
    private function personLabel(object $person): string
    {
        $label = trim((string) ($person->lastname ?? '')) . ', '
            . trim((string) ($person->firstname ?? ''));
        $nickname = trim((string) ($person->nickname ?? ''));
        $birthday = trim((string) ($person->birthday ?? ''));

        if ($nickname !== '') {
            $label .= ' [' . $nickname . ']';
        }

        if ($birthday !== '') {
            $label .= ' - ' . $birthday;
        }

        return trim($label);
    }

    /**
     * Escape imported person values before displaying administrator status messages.
     * Encodes HTML-sensitive characters and quotes to prevent XML-derived text from becoming executable markup.
     *
     * @param string $value Person label or external import value.
     * @return string HTML-escaped display text.
     */
    private function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
    }
}
