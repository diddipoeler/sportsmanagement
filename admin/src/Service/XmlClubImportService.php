<?php
/**
 * Joomla 5/6 standalone club XML import service.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Administrator\Service;

\defined('_JEXEC') or die;

use Joomla\Database\DatabaseInterface;
use RuntimeException;

/** Native writer for standalone club XML imports. */
final class XmlClubImportService
{
    private readonly PlaygroundGeocoder $geocoder;
    private readonly XmlVenueTeamLookupService $lookup;

    /**
     * Initialise standalone club XML import with Joomla's database and a geocoder.
     * Uses the injected playground geocoder if available, otherwise creates a native geocoder to enrich imported club locations.
     *
     * @param DatabaseInterface $database Joomla database driver.
     * @param PlaygroundGeocoder|null $geocoder Optional geocoding service.
     * @return void
     */
    public function __construct(
        private readonly DatabaseInterface $database,
        ?PlaygroundGeocoder $geocoder = null
    ) {
        $this->geocoder = $geocoder ?? new PlaygroundGeocoder($database);
        $this->lookup = new XmlVenueTeamLookupService($database);
    }

    /**
     * Import standalone club records from a parsed XML document.
     * Rejects malformed explicit club IDs and structured form name/country values.
     * Matches explicitly selected or existing clubs, validates names and countries, filters unknown database columns, resets foreign playground references and records created clubs with escaped status messages. Limit new-record success details to 1000 and preserve existing-record notices.
     *
     * @param array<string,mixed> $post Administrator form selections and club overrides.
     * @param array<string,mixed> $parsedData Parsed XML club data objects.
     * @return array<string,string> Escaped HTML messages describing reused or newly created clubs.
     */
    public function import(array $post, array $parsedData): array
    {
        $message = '';
        $admin = $post['admin'] ?? null;
        if (XmlImportIdentifier::positiveId($admin) <= 0 && !XmlImportIdentifier::isAbsentId($admin)) {
            return ['Importing club data:' => $message];
        }

        $columns = null;
        $successReport = new XmlImportSuccessReport();

        foreach (array_values((array) ($parsedData['club'] ?? [])) as $key => $source) {
            if (!is_object($source)) {
                continue;
            }

            $rawDatabaseId = $post['dbClubID_' . $key] ?? 0;
            $databaseId = XmlImportIdentifier::positiveId($rawDatabaseId);

            if ($databaseId <= 0 && !XmlImportIdentifier::isAbsentId($rawDatabaseId)) {
                continue;
            }

            if ($databaseId > 0) {
                $existing = $this->lookup->findClubById($databaseId);

                if ($existing !== null) {
                    $message .= $this->existingMessage((string) $existing->name);
                }

                continue;
            }

            // The historical standalone-club form reuses the combined
            // club/team controls and may leave clubName_* empty. Prefer an
            // explicitly submitted value, but fall back to the XML record.
            $rawName = $post['clubName_' . $key] ?? '';
            if (!is_string($rawName)) {
                continue;
            }
            // Only a genuinely empty submitted string permits the XML fallback.
            $name = XmlImportName::prepare($rawName);

            if ($name === '') {
                $name = is_string($source->name ?? null) ? XmlImportName::prepare($source->name) : '';
            }

            $name = XmlImportName::truncate($name ?? '', 100);

            if ($name === '') {
                continue;
            }

            $rawCountry = $post['clubCountry_' . $key] ?? '';
            if (!is_string($rawCountry) && !is_int($rawCountry)) {
                continue;
            }
            $country = trim((string) $rawCountry);

            if ($country === '') {
                $country = trim((string) ($source->country ?? ''));
            }

            $country = XmlImportCountry::normalise($country);
            $existing = $this->lookup->findClubByNameAndCountry($name, $country);

            if ($existing !== null) {
                $message .= $this->existingMessage((string) $existing->name);
                continue;
            }

            $columns ??= $this->database->getTableColumns('#__sportsmanagement_club');
            $row = XmlImportFieldFilter::filterSourceFields($source, $columns);
            $row->name = $name;
            $row->country = $country;
            $row->alias = XmlImportName::alias($name);

            // Foreign playground IDs are not valid for a standalone club
            // import. Project imports keep their explicit ID-conversion path.
            $row->standard_playground = 0;
            $row->admin = XmlImportIdentifier::positiveId($post['admin'] ?? 62);

            $geo = $this->geocoder->geocode($row);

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

            $row = XmlImportFieldFilter::filterTableFields($row, $columns);

            XmlImportPicturePath::normaliseFields($row, ['logo_big', 'logo_middle', 'logo_small']);

            if (!$this->database->insertObject('#__sportsmanagement_club', $row)) {
                throw new RuntimeException('Unable to store imported club: ' . $name, 500);
            }

            if ($successReport->allowsDetail('club')) {
                $message .= '<span style="color:green">Created new club data: </span><strong>'
                    . $this->escape($name) . '</strong>';

                if ($country !== '') {
                    $message .= ' (<strong>' . $this->escape($country) . '</strong>)';
                }

                $message .= '<br />';
            }
        }

        return ['Importing club data:' => $message . $successReport->summary('created')];
    }











    /**
     * Format an escaped import status message for a reused club.
     * Preserves the legacy administrator HTML message format while escaping the club name to prevent output markup injection.
     *
     * @param string $name Name of the reused existing club.
     * @return string HTML status line indicating that local club data was reused.
     */
    private function existingMessage(string $name): string
    {
        return '<span style="color:orange">Using existing club data: </span><strong>'
            . $this->escape($name) . '</strong><br />';
    }

    /**
     * Encode imported strings safely for administrator import-result markup.
     * Escapes HTML quotes and special characters before embedding external club values in the import report.
     *
     * @param string $value Club name, country or other import summary value.
     * @return string HTML-escaped display text.
     */
    private function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
    }
}
