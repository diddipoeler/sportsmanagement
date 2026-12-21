<?php
/**
 * Native Joomla 5/6 press report input validation.
 * @version 5.6.0
 * @author diddipoeler
 * @copyright Copyright (C) diddipoeler
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Administrator\Service;

\defined('_JEXEC') or die;

final class PressReportImportService
{
    public const MAX_BYTES = 52428800;

    /** Create the import model using the native match model's resolved connection. */
    public static function importModel(\Diddipoeler\Component\SportsManagement\Administrator\Model\MatchModel $matchModel): object
    {
        return new \Diddipoeler\Component\SportsManagement\Administrator\Model\PressReportModel($matchModel);
    }

    /**
     * Preserve the historical import entry point using the native match model.
     * @return \Diddipoeler\Component\SportsManagement\Administrator\Model\PressReportModel Native report adapter.
     */
    public static function legacyImportModel(): object
    {
        $match = AdministratorModelFactory::create(
            SportsManagementAdministratorApplicationResolver::resolve(),
            \Diddipoeler\Component\SportsManagement\Administrator\Model\MatchModel::class
        );
        return self::importModel($match);
    }

    /**
     * Validate the size and text content of a report file.
     * @param string $path Report path.
     * @param int $maxBytes Maximum accepted size in bytes.
     * @return bool
     */
    public static function isValidFile(string $path, int $maxBytes = self::MAX_BYTES): bool
    {
        if (!is_file($path) || is_link($path) || !is_readable($path)) {
            return false;
        }
        $size = filesize($path);
        if ($size === false || $size <= 0 || $size > min($maxBytes, self::MAX_BYTES)) {
            return false;
        }
        $handle = @fopen($path, 'rb');
        if ($handle === false) {
            return false;
        }
        try {
            $sample = fread($handle, min(8192, $size));
            return is_string($sample) && $sample !== '' && !str_contains($sample, "\0");
        } finally {
            fclose($handle);
        }
    }

    /**
     * Resolve the stored report path for a positive fixture identifier.
     * @param int $matchId Fixture identifier.
     * @return string
     */
    public static function reportPath(int $matchId): string
    {
        if ($matchId <= 0) {
            throw new \InvalidArgumentException('Invalid fixture identifier.', 400);
        }
        return JPATH_SITE . '/media/com_sportsmanagement/pressebericht/' . $matchId . '.jlg';
    }

    /**
     * Read the existing JLG format through an injected parser.
     * Keep parser construction outside this service during the legacy transition.
     * @param int $matchId Fixture identifier.
     * @param object $parser CSV parser providing auto() and data.
     * @return object
     */
    public static function read(int $matchId, object $parser): object
    {
        $path = self::reportPath($matchId);
        if (!self::isValidFile($path)) {
            throw new \RuntimeException('Press report file is missing or invalid.', 404);
        }
        $parser->auto($path);
        if (!isset($parser->data[0]) || !is_array($parser->data[0])
            || !isset($parser->data[0]['Spielberichtsnummer'])
            || !is_string($parser->data[0]['Spielberichtsnummer'])) {
            throw new \UnexpectedValueException('Press report does not contain a valid fixture number.', 400);
        }
        return $parser;
    }

    /**
     * Prepare the report preview using the existing import model contract.
     * Return null when the fixture number or parsed roster is rejected.
     * @param object $model Report import model.
     * @param int $projectId Persisted fixture project.
     * @return array|null Preview presentation data.
     */
    public static function preparePreview(object $model, int $projectId): ?array
    {
        if ($projectId <= 0) {
            return null;
        }

        $csv = $model->getPressebericht();
        if (!$model->getPresseberichtMatchnumber($csv)
            || $model->getPresseberichtReadPlayers($csv) !== true) {
            return null;
        }

        return [
            'csv' => $csv,
            'matchnumber' => true,
            'csvreferees' => (array) $model->csv_referee,
            'csvplayers' => (array) $model->csv_player,
            'csvinout' => (array) $model->csv_in_out,
            'csvcards' => (array) $model->csv_cards,
            'csvstaff' => (array) $model->csv_staff,
            'projectteamid' => (int) $model->projectteamid,
            'lists' => self::previewLists(
                fn (int $type) => $model->getProjectPositionsOptions(0, $type, $projectId),
                (array) $model->getEventsOptions($projectId)
            ),
        ];
    }

    /**
     * Build the shared preview select options without depending on a legacy view.
     * @param callable $positions Loads position options for a person type.
     * @param array $events Project event options.
     * @return array
     */
    public static function previewLists(callable $positions, array $events): array
    {
        $lists = [];
        foreach ([3 => 'referee_project_position_id', 1 => 'player_project_position_id',
            2 => 'staff_project_position_id'] as $type => $key) {
            $options = [\Joomla\CMS\HTML\HTMLHelper::_('select.option', 0,
                \Joomla\CMS\Language\Text::_('COM_SPORTSMANAGEMENT_GLOBAL_SELECT_POSITION'))];
            foreach ($positions($type) ?: [] as $position) {
                $option = clone $position;
                $option->text = \Joomla\CMS\Language\Text::_((string) $option->text);
                $options[] = $option;
            }
            $lists[$key] = $options;
        }
        $lists['player_inout_project_position_id'] = $lists['player_project_position_id'];
        $lists['events'] = array_merge([
            \Joomla\CMS\HTML\HTMLHelper::_('select.option', 0,
                \Joomla\CMS\Language\Text::_('COM_SPORTSMANAGEMENT_ADMIN_XML_IMPORT_SELECT_EVENT')),
        ], $events);
        $lists['startaufstellung'] = [
            \Joomla\CMS\HTML\HTMLHelper::_('select.option', 0, \Joomla\CMS\Language\Text::_('JNO')),
            \Joomla\CMS\HTML\HTMLHelper::_('select.option', 1, \Joomla\CMS\Language\Text::_('JYES')),
        ];
        return $lists;
    }

    /**
     * Compare a persisted fixture number with the report number.
     * @param string $expected Persisted fixture number.
     * @param string $reportNumber Report fixture number, optionally with suffix.
     * @return bool
     */
    public static function matchesNumber(string $expected, string $reportNumber): bool
    {
        $expected = trim($expected);
        $actual = trim(explode('.', $reportNumber, 2)[0]);
        if ($expected === '' || $actual === '') {
            return false;
        }
        // Historical numeric match numbers may differ only by leading zeroes.
        if (ctype_digit($expected) && ctype_digit($actual)) {
            return ltrim($expected, '0') === ltrim($actual, '0');
        }
        return $expected === $actual;
    }
}
