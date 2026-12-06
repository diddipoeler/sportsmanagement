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
echo '<script>var ' . $collection . '=' . json_encode($lookup($this->{$collection} ?? [], $fields), $flags) . ';';
if ($collection === 'teams') {
    echo 'var clubs=' . json_encode($lookup($this->clubs ?? [], ['clubname' => 'text']), $flags) . ';';
}
echo '</script>';

$tableTitle .= " ($this->recordID)";
?>
<script><!--

    //club_id
    function insertClub(dClubID) {
        if (typeof (dClubID) == 'undefined') {
            myClubID = this.document.selectorForm.clubID.value;
        } else {
            myClubID = dClubID;
        }
        opener.document.forms['adminForm'].dbClubID_<?php echo $this->recordID; ?>.disabled = false;
        opener.document.forms['adminForm'].dbClubID_<?php echo $this->recordID; ?>.value = myClubID;
        opener.document.forms['adminForm'].clubID_<?php echo $this->recordID; ?>.disabled = true;
        opener.document.getElementById('tetd<?php echo $this->recordID; ?>').style.backgroundColor = 'orange';
        opener.document.getElementById('cltd<?php echo $this->recordID; ?>').style.backgroundColor = 'lightgreen';
        opener.focus();
        window.close();
        return false;
    }

    function insertPerson() {
        myPersonID = this.document.selectorForm.personID.value;
        opener.document.forms['adminForm'].choosePerson_<?php echo $this->recordID; ?>.checked = true;
        opener.document.forms['adminForm'].choosePerson_<?php echo $this->recordID; ?>.disabled = false;
        opener.document.forms['adminForm'].dbPersonID_<?php echo $this->recordID; ?>.value = myPersonID;
        opener.document.forms['adminForm'].dbPersonLastname_<?php echo $this->recordID; ?>.value = String(persons[myPersonID].lastname);
        opener.document.forms['adminForm'].dbPersonFirstname_<?php echo $this->recordID; ?>.value = String(persons[myPersonID].firstname);
        opener.document.forms['adminForm'].dbPersonNickname_<?php echo $this->recordID; ?>.value = String(persons[myPersonID].nickname);
        opener.document.forms['adminForm'].dbPersonBirthday_<?php echo $this->recordID; ?>.value = persons[myPersonID].birthday;
        opener.document.getElementById('prtd<?php echo $this->recordID; ?>').style.backgroundColor = 'lightgreen';
        opener.focus();
        window.close();
        return false;
    }

    function insertPlayground() {
        myPlaygroundID = this.document.selectorForm.playgroundID.value;
        opener.document.forms['adminForm'].choosePlayground_<?php echo $this->recordID; ?>.checked = true;
        opener.document.forms['adminForm'].choosePlayground_<?php echo $this->recordID; ?>.disabled = false;
        opener.document.forms['adminForm'].dbPlaygroundID_<?php echo $this->recordID; ?>.value = myPlaygroundID;
        opener.document.forms['adminForm'].dbPlaygroundID_<?php echo $this->recordID; ?>.disabled = false;
        opener.document.forms['adminForm'].dbPlaygroundClubID_<?php echo $this->recordID; ?>.disabled = false;
        opener.document.forms['adminForm'].playgroundName_<?php echo $this->recordID; ?>.value = String(playgrounds[myPlaygroundID].name);
        opener.document.forms['adminForm'].playgroundName_<?php echo $this->recordID; ?>.disabled = false;
        opener.document.forms['adminForm'].playgroundShortname_<?php echo $this->recordID; ?>.value = String(playgrounds[myPlaygroundID].short_name);
        opener.document.forms['adminForm'].playgroundShortname_<?php echo $this->recordID; ?>.disabled = false;
        opener.document.forms['adminForm'].dbPlaygroundName_<?php echo $this->recordID; ?>.value = String(playgrounds[myPlaygroundID].name);
        opener.document.forms['adminForm'].dbPaygroundShortname_<?php echo $this->recordID; ?>.value = String(playgrounds[myPlaygroundID].short_name);
        opener.document.getElementById('pltd<?php echo $this->recordID; ?>').style.backgroundColor = 'lightgreen';
        opener.focus();
        window.close();
        return false;
    }

    function insertEvent() {
        myEventID = this.document.selectorForm.eventID.value;
        opener.document.forms['adminForm'].chooseEvent_<?php echo $this->recordID; ?>.checked = true;
        opener.document.forms['adminForm'].chooseEvent_<?php echo $this->recordID; ?>.disabled = false;
        opener.document.forms['adminForm'].dbEventID_<?php echo $this->recordID; ?>.value = myEventID;
        opener.document.forms['adminForm'].dbEventName_<?php echo $this->recordID; ?>.value = String(events[myEventID].name);
        opener.document.getElementById('evtd<?php echo $this->recordID; ?>').style.backgroundColor = 'lightgreen';
        opener.focus();
        window.close();
        return false;
    }

    function insertPosition() {
        myPositionID = this.document.selectorForm.positionID.value;
        opener.document.forms['adminForm'].choosePosition_<?php echo $this->recordID; ?>.checked = true;
        opener.document.forms['adminForm'].choosePosition_<?php echo $this->recordID; ?>.disabled = false;
        opener.document.forms['adminForm'].dbPositionID_<?php echo $this->recordID; ?>.value = myPositionID;
        opener.document.forms['adminForm'].dbPositionName_<?php echo $this->recordID; ?>.value = String(positions[myPositionID].name);
        opener.document.getElementById('potd<?php echo $this->recordID; ?>').style.backgroundColor = 'lightgreen';
        opener.focus();
        window.close();
        return false;
    }

    function insertParentPosition() {
        myParentPositionID = this.document.selectorForm.parentPositionID.value;
        opener.document.forms['adminForm'].chooseParentPosition_<?php echo $this->recordID; ?>.checked = true;
        opener.document.forms['adminForm'].chooseParentPosition_<?php echo $this->recordID; ?>.disabled = false;
        opener.document.forms['adminForm'].dbParentPositionID_<?php echo $this->recordID; ?>.value = myParentPositionID;
        opener.document.forms['adminForm'].dbParentPositionName_<?php echo $this->recordID; ?>.value = String(parentpositions[myParentPositionID].name);
        opener.document.getElementById('pptd<?php echo $this->recordID; ?>').style.backgroundColor = 'lightgreen';
        opener.focus();
        window.close();
        return false;
    }

    function insertStatistic() {
        myStatisticID = this.document.selectorForm.statisticID.value;
        opener.document.forms['adminForm'].chooseStatistic_<?php echo $this->recordID; ?>.checked = true;
        opener.document.forms['adminForm'].chooseStatistic_<?php echo $this->recordID; ?>.disabled = false;
        opener.document.forms['adminForm'].dbStatisticID_<?php echo $this->recordID; ?>.value = myStatisticID;
        opener.document.forms['adminForm'].dbStatisticName_<?php echo $this->recordID; ?>.value = String(statistics[myStatisticID].name);
        opener.document.getElementById('sttd<?php echo $this->recordID; ?>').style.backgroundColor = 'lightgreen';
        opener.focus();
        window.close();
        return false;
    }

    function fillDescription() {
		<?php
		switch ($this->selectType)
		{
		case '10':
		?>
        ImportClub = opener.document.forms['adminForm'].impClubName_<?php echo $this->recordID; ?>.value;
        ImportCountry = opener.document.forms['adminForm'].impClubCountry_<?php echo $this->recordID; ?>.value;
        description = ImportClub;
        if (ImportCountry.length > 0) {
            description += " (" + ImportCountry + ")";
        }
        document.getElementById("description").textContent = description;
		<?php
		break;
		case '9':
		?>
        ImportClub = opener.document.forms['adminForm'].impClubName_<?php echo $this->recordID; ?>.value;
        ImportCountry = opener.document.forms['adminForm'].impClubCountry_<?php echo $this->recordID; ?>.value;
        ImportTeam = opener.document.forms['adminForm'].impTeamName_<?php echo $this->recordID; ?>.value;
        description = ImportClub;
        if (ImportCountry.length > 0) {
            description += " (" + ImportCountry + ")";
        }
        description += " - " + ImportTeam;
        document.getElementById("description").textContent = description;
		<?php
		break;
		}
		?>
    }

    //--></script>
<form action='<?php echo htmlspecialchars((string) $this->request_url, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?>' method='post'
      name='selectorForm'>
    <fieldset class='actions'>
        <legend>
			<?php echo htmlspecialchars($tableTitle, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?>
        </legend>
        <p id='description'></p>
		<?php
		switch ($this->selectType)
		{
			case '10':
				{
					echo "<script type='text/javascript'>fillDescription();</script>";
					echo $this->lists['clubs'];
				}
				break;

			case '9':
				{
					echo "<script type='text/javascript'>fillDescription();</script>";
					echo $this->lists['clubsteams'];
				}
				break;

			case '8':
				{
					echo $this->lists['statistics'];
				}
				break;

			case '7':
				{
					echo $this->lists['parentpositions'];
				}
				break;

			case '6':
				{
					echo $this->lists['positions'];
				}
				break;

			case '5':
				{
					echo $this->lists['events'];
				}
				break;

			case '4':
				{
					echo $this->lists['playgrounds'];
				}
				break;

			case '3':
				{
					echo $this->lists['persons'];
				}
				break;

			case '2':
				{
					echo $this->lists['clubs'];
				}
				break;

			case '1':
			default:
				{
					echo $this->lists['teams'];
				}
				break;
		}
		?>
    </fieldset>
</form>
