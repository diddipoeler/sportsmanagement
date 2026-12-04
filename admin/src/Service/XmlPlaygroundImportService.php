<?php
/**
 * Joomla 5/6 standalone playground XML import service.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Administrator\Service;

\defined('_JEXEC') or die;

use Joomla\CMS\Component\ComponentHelper;
use Joomla\Database\DatabaseInterface;
use RuntimeException;

/** Native writer for standalone playground XML imports. */
final class XmlPlaygroundImportService
{
    private readonly PlaygroundGeocoder $geocoder;
    private readonly XmlVenueTeamLookupService $lookup;

    /**
     * Initialise the standalone venue importer with the target database and an optional geocoder, constructing the default geocoder when none is supplied.
     * @param DatabaseInterface $database Target database connection.
     * @param PlaygroundGeocoder|null $geocoder Optional venue geocoder.
     */
    public function __construct(
        private readonly DatabaseInterface $database,
        ?PlaygroundGeocoder $geocoder = null
    ) {
        $this->geocoder = $geocoder ?? new PlaygroundGeocoder($database);
        $this->lookup = new XmlVenueTeamLookupService($database);
    }

    /**
     * Process venue records selected in the XML import form. Reuse existing identifiers or name matches, prepare new venue names, aliases and fallback images, clear foreign club identifiers, enrich records with available geocoding results and insert schema-compatible rows. Limit new-record success details to 1000 and preserve existing-record notices.
     * @param array<string,mixed> $post Import form selections.
     * @param array<string,mixed> $parsedData Parsed XML records.
     * @return array<string,string> HTML venue import report.
     * @throws RuntimeException If a venue insertion fails.
     */
    public function import(array $post, array $parsedData): array
    {
        $message = '';
        $placeholder = (string) ComponentHelper::getParams('com_sportsmanagement')->get('ph_stadium', '');

        $columns = null;
        $successReport = new XmlImportSuccessReport();

        foreach (array_values((array) ($parsedData['playground'] ?? [])) as $key => $source) {
            if (!is_object($source)) {
                continue;
            }

            $rawDatabaseId = $post['dbPlaygroundID_' . $key] ?? null;
            $databaseId = XmlImportIdentifier::positiveId($rawDatabaseId);

            if ($databaseId <= 0 && !XmlImportIdentifier::isAbsentId($rawDatabaseId)) {
                continue;
            }

            if ($databaseId > 0) {
                $existing = $this->lookup->findPlaygroundById($databaseId);

                if ($existing !== null) {
                    $message .= $this->existingMessage((string) $existing->name);
                }

                continue;
            }

            // Disabled form controls are not posted. playgroundID_* is only
            // enabled when the administrator selected creation of this row.
            if (!array_key_exists('playgroundID_' . $key, $post)) {
                continue;
            }

            $rawName = $post['playgroundName_' . $key] ?? ($source->name ?? '');
            $name = XmlImportName::prepare($rawName, 74) ?? '';

            if ($name === '') {
                continue;
            }

            $existing = $this->lookup->findPlaygroundByName($name);

            if ($existing !== null) {
                $message .= $this->existingMessage((string) $existing->name);
                continue;
            }

            $columns ??= $this->database->getTableColumns('#__sportsmanagement_playground');
            $row = XmlImportFieldFilter::filterSourceFields($source, $columns);
            $row->name = $name;
            $row->short_name = XmlImportName::shortName($name);
            $row->alias = XmlImportName::alias($name, 74);
            $row->country = trim((string) ($source->country ?? '')) ?: 'DEU';
            $row->picture = trim((string) ($source->picture ?? '')) ?: $placeholder;

            // A standalone playground import cannot safely preserve a club ID
            // from another database. Project imports keep their legacy ID
            // conversion path until clubs/playgrounds are migrated together.
            $row->club_id = 0;

            $geo = $this->geocoder->geocode($row);

            if ($geo !== null) {
                if ($geo['latitude'] !== null) {
                    $row->latitude = $geo['latitude'];
                }

                if ($geo['longitude'] !== null) {
                    $row->longitude = $geo['longitude'];
                }

                if ($geo['state'] !== '' && property_exists($row, 'state')) {
                    $row->state = $geo['state'];
                }
            }

            $row = XmlImportFieldFilter::filterTableFields($row, $columns);

            XmlImportPicturePath::normaliseFields($row, ['picture']);

            if (!$this->database->insertObject('#__sportsmanagement_playground', $row)) {
                throw new RuntimeException('Unable to store imported playground: ' . $name, 500);
            }

            if ($successReport->allowsDetail('playground')) {
                $message .= '<span style="color:green">Created new playground data: </span><strong>'
                    . $this->escape($name) . '</strong>';

                if ($row->country !== '') {
                    $message .= ' (<strong>' . $this->escape((string) $row->country) . '</strong>)';
                }

                $message .= '<br />';
            }
        }

        return ['Importing playground data:' => $message . $successReport->summary('created')];
    }









    /**
     * Build an informational HTML report entry for a reused venue, escaping its display name.
     * @param string $name Existing venue name.
     * @return string HTML report entry.
     */
    private function existingMessage(string $name): string
    {
        return '<span style="color:orange">Using existing playground data: </span><strong>'
            . $this->escape($name) . '</strong><br />';
    }

    /**
     * Escape venue report values for HTML output using UTF-8 and both quote types.
     * @param string $value Raw report value.
     * @return string HTML-escaped value.
     */
    private function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
    }
}
