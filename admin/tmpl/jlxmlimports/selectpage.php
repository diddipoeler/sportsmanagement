<?php
/** SportsManagement ein Programm zur Verwaltung für alle Sportarten
 * @version    1.0.05
 * @package    Sportsmanagement
 * @subpackage jlxmlimports
 * @file       selectpage.php
 * @author     diddipoeler, stony, svdoldie und donclumsy (diddipoeler@gmx.de)
 * @copyright  Copyright: © 2013-2023 Fussball in Europa http://fussballineuropa.de/ All rights reserved.
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

defined('_JEXEC') or die('Restricted access');

use Joomla\CMS\Language\Text;
use Joomla\CMS\HTML\HTMLHelper;

// Serialize reference data as JSON rather than concatenating executable code.
$selectionType = (string) $this->selectType;
$definitions = [
    '10' => ['clubs', 'Select Club to assign', ['name' => 'text', 'country' => 'country']],
    '9' => ['clubsteams', 'Select Club&Team to assign', ['name' => 'text', 'clubname' => 'club_name', 'clubid' => 'club_id', 'country' => 'country', 'teamname' => 'team_name']],
    '8' => ['statistics', 'Select statistic to assign', ['name' => 'text']],
    '7' => ['parentpositions', 'Select parentposition to assign', ['name' => 'text']],
    '6' => ['positions', 'Select position to assign', ['name' => 'text']],
    '5' => ['events', 'Select event to assign', ['name' => 'text']],
    '4' => ['playgrounds', 'Select playground to assign', ['name' => 'text', 'short_name' => 'short_name']],
    '3' => ['persons', 'Select person to assign', ['lastname' => 'lastname', 'firstname' => 'firstname', 'nickname' => 'nickname', 'birthday' => 'birthday']],
    '2' => ['clubs', 'Select club to assign', ['clubname' => 'text']],
    '1' => ['teams', 'Select team to assign', ['middle_name' => 'middle_name', 'short_name' => 'short_name', 'teamname' => 'name', 'clubID' => 'club_id']],
];
[$collection, $title, $fields] = $definitions[$selectionType] ?? $definitions['1'];
$tableTitle = Text::_($title);

/**
 * Convert selected reference rows to a JSON-safe lookup keyed by numeric ID.
 * @param mixed $rows Reference list from the native administrator model.
 * @param array $fields Output keys mapped to source properties.
 * @return object Lookup object, including when no valid rows exist.
 */
$lookup = static function (mixed $rows, array $fields): object {
    $result = [];
    foreach (is_iterable($rows) ? $rows : [] as $row) {
        if (!is_object($row) || !isset($row->value) || !is_scalar($row->value)
            || !preg_match('/^[1-9][0-9]*$/D', (string) $row->value)) {
            continue;
        }
        $entry = ['value' => (string) $row->value];
        foreach ($fields as $key => $property) {
            $value = $row->{$property} ?? '';
            $entry[$key] = is_scalar($value) ? (string) $value : '';
        }
        $result[(string) $row->value] = $entry;
    }
    return (object) $result;
};
$flags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR;
$payload = ['type' => $selectionType, 'record' => (string) $this->recordID,
    'rows' => $lookup($this->{$collection} ?? [], $fields)];
echo '<script type="application/json" id="jsm-xml-selector-data">' . json_encode($payload, $flags) . '</script>';

$tableTitle .= " ($this->recordID)";
?>
<form action='<?php echo htmlspecialchars((string) $this->request_url, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?>' method='post'
      name='selectorForm' id='jsm-xml-selector'>
    <fieldset class='actions'>
        <legend>
			<?php echo htmlspecialchars($tableTitle, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?>
        </legend>
        <p id='description'></p>
        <?php echo $this->lists[$collection] ?? ''; ?>
    </fieldset>
</form>
