<?php
/**
 * Native Joomla 5/6 LMO import administrator layout.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
defined('_JEXEC') or die('Restricted access');

use Joomla\CMS\Language\Text;
use Joomla\CMS\HTML\HTMLHelper;

?>
    <div id="editcell">
        <form enctype='multipart/form-data' action='<?php echo htmlspecialchars((string) $this->request_url, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?>' method='post' id='adminForm'>
            <table class='table'>
                <thead>
                <tr>
                    <th><?php echo Text::sprintf('COM_SPORTSMANAGEMENT_ADMIN_LMO_IMPORT_TABLE_TITLE_1', $this->config->get('upload_maxsize')); ?></th>
                </tr>
                </thead>
                <tfoot>
                <tr>
                    <td><?php
                        echo '<p>';
                        echo '<b>' . Text::_('COM_SPORTSMANAGEMENT_ADMIN_LMO_IMPORT_EXTENTION_INFO') . '</b>';
                        echo '</p>';
                        echo '<p>';
                        echo Text::_('COM_SPORTSMANAGEMENT_ADMIN_LMO_IMPORT_HINT1') . '<br>';
                        echo '</p>';
                        ?></td>
                </tr>
                </tfoot>
                <tbody>
                <tr>
                    <td>
                        <fieldset style='text-align: center; '>
                            <input class='input_box' id='import_package' name='import_package' type='file' size='57'/>
                            <input class='button' type='submit'
                                   value='<?php echo Text::_('COM_SPORTSMANAGEMENT_ADMIN_LMO_IMPORT_UPLOAD_BUTTON'); ?>'/>
                        </fieldset>
                    </td>
                </tr>
                <tr>
                    <td><?php echo $this->countries; ?>&nbsp;<?php echo $this->countryFlag; ?>
                        &nbsp;(<?php echo htmlspecialchars((string) $this->country, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?>)
                    </td>
                </tr>
                <tr>
                    <td><?php echo $this->agegroup; ?></td>
                </tr>
                <tr>
                    <td style='background-color:#EEEEEE'>
                        <select name='copyTemplate' id='copyTemplate' style="display:none">
                            <option value="0"
                                    selected><?php echo Text::_('COM_SPORTSMANAGEMENT_ADMIN_XML_IMPORT_TEMPLATES_USEOWN'); ?></option>
                            <?php
                            foreach ($this->templates AS $row)
                            {
                                echo '<option value="' . (int) $row->id . '">' . htmlspecialchars((string) $row->name, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . "</option>\n";
                            }
                            ?>
                        </select>
                    </td>
                </tr>
                </tbody>
            </table>
            <input type='hidden' name='sent' value='1'/>
            <input type='hidden' name='MAX_FILE_SIZE' value='<?php echo $this->config->get('upload_maxsize'); ?>'/>
            <input type='hidden' name='task' value='jlextlmoimports.save'/>
            <?php echo HTMLHelper::_('form.token') . "\n"; ?>
        </form>
    </div>
<?PHP

echo $this->loadTemplate('footer');
