<?php
/**
 * Joomla 5/6 legacy-compatible administrator match report layout.
 *
 * SportsManagement ein Programm zur Verwaltung für Sportarten
 *
 * @version    5.6.0
 * @package    Sportsmanagement
 * @subpackage match
 * @file       readpressebericht.php
 * @author     diddipoeler, stony, svdoldie und donclumsy (diddipoeler@gmx.de)
 * @copyright  Copyright: © 2013-2023 Fussball in Europa http://fussballineuropa.de/ All rights reserved.
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

defined('_JEXEC') or die('Restricted access');

use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Diddipoeler\Component\SportsManagement\Administrator\Service\SportsManagementAdministratorApplicationResolver;

if (empty($this->matchnumber) || empty($this->projectteamid)) {
    echo '<div class="alert alert-warning">' . Text::_('JGLOBAL_NO_MATCHING_RESULTS') . '</div>';
    return;
}
{
$lfdnummer = 0;
?>
<div class="container">
    <form action="<?php echo htmlspecialchars((string) ($this->request_url ?? ''), ENT_QUOTES, 'UTF-8'); ?>" method="post" id="adminForm" name="adminForm">

        <h2>Schiedsrichter</h2>
        <table id="csvreferees" class="table table-hover table-responsive" width="" border="" cellspacing=""
               cellpadding="" bgcolor="">
            <thead>
            <tr>
                <th class="">Schiedsrichter Position</th>
                <th class="">Vorname</th>
                <th class="">Nachname</th>
                <th class="">In der Datenbank?</th>
                <th class="">Projekt zugeordnet?</th>
                <th class="">Projektposition</th>
            </tr>
            </thead>
            <tbody>
			<?php foreach ($this->csvreferees as $value)
				:
				?>
                <tr>
                    <td>
						<?php echo htmlspecialchars((string) ($value->csv_position ?? ''), ENT_QUOTES, 'UTF-8'); ?>
                        <input type='hidden' name='referee[<?php echo $lfdnummer; ?>]'
                               value='<?php echo htmlspecialchars((string) ($value->csv_position ?? ''), ENT_QUOTES, 'UTF-8'); ?>'/>
                        <input type='hidden' name='refereepersonid[<?php echo $lfdnummer; ?>]'
                               value='<?php echo htmlspecialchars((string) ($value->person_id ?? ''), ENT_QUOTES, 'UTF-8'); ?>'/>
                        <input type='hidden' name='refereeprojectrefereeid[<?php echo $lfdnummer; ?>]'
                               value='<?php echo htmlspecialchars((string) ($value->project_referee_id ?? ''), ENT_QUOTES, 'UTF-8'); ?>'/>
                    </td>
                    <td>
						<?php echo htmlspecialchars((string) ($value->firstname ?? ''), ENT_QUOTES, 'UTF-8'); ?>
                        <input type='hidden' name='refereefirstname[<?php echo $lfdnummer; ?>]'
                               value='<?php echo htmlspecialchars((string) ($value->firstname ?? ''), ENT_QUOTES, 'UTF-8'); ?>'/>
                    </td>
                    <td>
						<?php echo htmlspecialchars((string) ($value->lastname ?? ''), ENT_QUOTES, 'UTF-8'); ?>
                        <input type='hidden' name='refereelastname[<?php echo $lfdnummer; ?>]'
                               value='<?php echo htmlspecialchars((string) ($value->lastname ?? ''), ENT_QUOTES, 'UTF-8'); ?>'/>
                    </td>
                    <td>
						<?php
						if ($value->person_id)
						{
							echo HTMLHelper::_('image', 'administrator/components/com_sportsmanagement/assets/images/ok.png', '', 'title= "' . '' . '"');
						}
						else
						{
							echo HTMLHelper::_('image', 'administrator/components/com_sportsmanagement/assets/images/error.png', '', 'title= "' . '' . '"');
						}
						?>
                    </td>
                    <td>
						<?php
						if ($value->project_referee_id)
						{
							echo HTMLHelper::_('image', 'administrator/components/com_sportsmanagement/assets/images/ok.png', '', 'title= "' . '' . '"');
						}
						else
						{
							echo HTMLHelper::_('image', 'administrator/components/com_sportsmanagement/assets/images/error.png', '', 'title= "' . '' . '"');
						}
						?>
                    </td>
                    <td>
						<?php
						$selectedvalue = 0;

						if ($value->project_position_id != 0)
						{
							$selectedvalue = $value->project_position_id;
						}

						echo HTMLHelper::_('select.genericlist', $this->lists['referee_project_position_id'], 'referee_project_position_id[' . $lfdnummer . ']', 'class="inputbox" size="1" ', 'value', 'text', $selectedvalue);
						?>
                    </td>
                </tr>
				<?php
				$lfdnummer++;
			endforeach;
			?>
            </tbody>
        </table>

        <h2>Spieler</h2>
        <table id="csvplayers" class="table table-hover table-responsive" width="" border="" cellspacing=""
               cellpadding="" bgcolor="">
            <thead>
            <tr>
                <th class="">Spielnummer</th>
                <th class="">Vorname</th>
                <th class="">Nachname</th>
                <th class="">In der Datenbank?</th>
                <th class="">Projektteam zugeordnet?</th>
                <th class="">Projektposition</th>
                <th class="">Startaufstellung</th>
            </tr>
            </thead>
            <tbody>
			<?php foreach ($this->csvplayers as $value)
				:
				?>
                <tr>
                    <td><?php echo htmlspecialchars((string) ($value->nummer ?? ''), ENT_QUOTES, 'UTF-8'); ?>
                        <input type='hidden' name='csvname[<?php echo $lfdnummer; ?>]'
                               value='<?php echo htmlspecialchars((string) ($value->name ?? ''), ENT_QUOTES, 'UTF-8'); ?>'/>
                        <input type='hidden' name='player[<?php echo $lfdnummer; ?>]'
                               value='<?php echo htmlspecialchars((string) ($value->nummer ?? ''), ENT_QUOTES, 'UTF-8'); ?>'/>
                        <input type='hidden' name='playerpersonid[<?php echo $lfdnummer; ?>]'
                               value='<?php echo htmlspecialchars((string) ($value->person_id ?? ''), ENT_QUOTES, 'UTF-8'); ?>'/>
                        <input type='hidden' name='playerprojectpersonid[<?php echo $lfdnummer; ?>]'
                               value='<?php echo htmlspecialchars((string) ($value->project_person_id ?? ''), ENT_QUOTES, 'UTF-8'); ?>'/>
                        <input type='hidden' name='playerprojectpositionid[<?php echo $lfdnummer; ?>]'
                               value='<?php echo htmlspecialchars((string) ($value->project_position_id ?? ''), ENT_QUOTES, 'UTF-8'); ?>'/>
                        <input type='hidden' name='playerhinweis[<?php echo $lfdnummer; ?>]'
                               value='<?php echo htmlspecialchars((string) ($value->hinweis ?? ''), ENT_QUOTES, 'UTF-8'); ?>'/>
                    </td>
                    <td><?php echo htmlspecialchars((string) ($value->firstname ?? ''), ENT_QUOTES, 'UTF-8'); ?>
                        <input type='hidden' name='playerfirstname[<?php echo $lfdnummer; ?>]'
                               value='<?php echo htmlspecialchars((string) ($value->firstname ?? ''), ENT_QUOTES, 'UTF-8'); ?>'/>
                    </td>
                    <td><?php echo htmlspecialchars((string) ($value->lastname ?? ''), ENT_QUOTES, 'UTF-8'); ?>
                        <input type='hidden' name='playerlastname[<?php echo $lfdnummer; ?>]'
                               value='<?php echo htmlspecialchars((string) ($value->lastname ?? ''), ENT_QUOTES, 'UTF-8'); ?>'/>
                    </td>
                    <td>
						<?php
						if ($value->person_id)
						{
							echo HTMLHelper::_('image', 'administrator/components/com_sportsmanagement/assets/images/ok.png', '', 'title= "' . '' . '"');
						}
						else
						{
							echo HTMLHelper::_('image', 'administrator/components/com_sportsmanagement/assets/images/error.png', '', 'title= "' . '' . '"');
						}
						?>
                    </td>
                    <td>
						<?PHP
						if ($value->project_person_id)
						{
							echo HTMLHelper::_('image', 'administrator/components/com_sportsmanagement/assets/images/ok.png', '', 'title= "' . '' . '"');
						}
						else
						{
							echo HTMLHelper::_('image', 'administrator/components/com_sportsmanagement/assets/images/error.png', '', 'title= "' . '' . '"');
						}
						?>
                    </td>
                    <td>
						<?php
						$selectedvalue = 0;

						if ($value->project_position_id != 0)
						{
							$selectedvalue = $value->project_position_id;
						}

						echo HTMLHelper::_('select.genericlist', $this->lists['player_project_position_id'], 'player_project_position_id[' . $lfdnummer . ']', 'class="inputbox" size="1" ', 'value', 'text', $selectedvalue);
						?>
                    </td>
                    <td>
						<?php
						echo HTMLHelper::_('select.genericlist', $this->lists['startaufstellung'], 'startaufstellung[' . $lfdnummer . ']', 'class="inputbox" size="1" ', 'value', 'text', $value->startaufstellung);
						?>
                    </td>
                </tr>
				<?php $lfdnummer++;
			endforeach; ?>
            </tbody>
        </table>

        <h2>Mitarbeiterstab</h2>
        <table id="csvstaff" class="table table-hover table-responsive" width="" border="" cellspacing="" cellpadding=""
               bgcolor="">
            <thead>
            <tr>
                <th class="">Staff Position</th>
                <th class="">Vorname</th>
                <th class="">Nachname</th>
                <th class="">In der Datenbank ?</th>
                <th class="">Projektteam zugeordnet ?</th>
                <th class="">Projektposition</th>
            </tr>
            </thead>
            <tbody>

			<?php foreach ($this->csvstaff as $value)
				:
				?>
                <tr>
                    <td>
						<?php echo htmlspecialchars((string) ($value->position ?? ''), ENT_QUOTES, 'UTF-8'); ?>
                        <input type='hidden' name='staffprojectpersonid[<?php echo $lfdnummer; ?>]'
                               value='<?php echo htmlspecialchars((string) ($value->project_person_id ?? ''), ENT_QUOTES, 'UTF-8'); ?>'/>
                        <input type='hidden' name='staffprojectpositionid[<?php echo $lfdnummer; ?>]'
                               value='<?php echo htmlspecialchars((string) ($value->project_position_id ?? ''), ENT_QUOTES, 'UTF-8'); ?>'/>
                    </td>
                    <td>
						<?php echo htmlspecialchars((string) ($value->firstname ?? ''), ENT_QUOTES, 'UTF-8'); ?>
                        <input type='hidden' name='stafffirstname[<?php echo $lfdnummer; ?>]'
                               value='<?php echo htmlspecialchars((string) ($value->firstname ?? ''), ENT_QUOTES, 'UTF-8'); ?>'/>
                    </td>
                    <td>
						<?php echo htmlspecialchars((string) ($value->lastname ?? ''), ENT_QUOTES, 'UTF-8'); ?>
                        <input type='hidden' name='stafflastname[<?php echo $lfdnummer; ?>]'
                               value='<?php echo htmlspecialchars((string) ($value->lastname ?? ''), ENT_QUOTES, 'UTF-8'); ?>'/>
                    </td>
                    <td>
						<?php
						if ($value->person_id)
						{
							echo HTMLHelper::_('image', 'administrator/components/com_sportsmanagement/assets/images/ok.png', '', 'title= "' . '' . '"');
						}
						else
						{
							echo HTMLHelper::_('image', 'administrator/components/com_sportsmanagement/assets/images/error.png', '', 'title= "' . '' . '"');
						}
						?>
                    </td>
                    <td>
						<?PHP
						if ($value->project_person_id)
						{
							echo HTMLHelper::_('image', 'administrator/components/com_sportsmanagement/assets/images/ok.png', '', 'title= "' . '' . '"');
						}
						else
						{
							echo HTMLHelper::_('image', 'administrator/components/com_sportsmanagement/assets/images/error.png', '', 'title= "' . '' . '"');
						}
						?>
                    </td>
                    <td>
						<?php
						$selectedvalue = 0;

						if ($value->project_position_id != 0)
						{
							$selectedvalue = $value->project_position_id;
						}

						echo HTMLHelper::_('select.genericlist', $this->lists['staff_project_position_id'], 'staff_project_position_id[' . $lfdnummer . ']', 'class="inputbox" size="1" ', 'value', 'text', $selectedvalue);
						?>
                    </td>
                </tr>
				<?php $lfdnummer++;
			endforeach; ?>
            </tbody>
        </table>

        <h2>Auswechslungen</h2>
        <table id="csvinout" class="table table-hover table-responsive" width="" border="" cellspacing="" cellpadding=""
               bgcolor="">
            <thead>
            <tr>
                <th class="">Spieler</th>
                <th class="">Minute</th>
                <th class="">Rückennummer</th>
                <th class="">für Nummer</th>
                <th class="">für Spieler</th>
                <th class="">Projektposition</th>
            </tr>
            </thead>
            <tbody>
			<?php foreach ($this->csvinout as $value)
				:
				?>
                <tr>
                    <td><?php echo htmlspecialchars((string) ($value->spieler ?? ''), ENT_QUOTES, 'UTF-8'); ?></td>
                    <td><?php echo htmlspecialchars((string) ($value->in_out_time ?? ''), ENT_QUOTES, 'UTF-8'); ?></td>
                    <td><?php echo htmlspecialchars((string) ($value->in ?? ''), ENT_QUOTES, 'UTF-8'); ?></td>
                    <td><?php echo htmlspecialchars((string) ($value->out ?? ''), ENT_QUOTES, 'UTF-8'); ?></td>
                    <td><?php echo htmlspecialchars((string) ($value->spielerout ?? ''), ENT_QUOTES, 'UTF-8'); ?></td>
                    <td>
						<?php
						$selectedvalue = 0;
						echo HTMLHelper::_('select.genericlist', $this->lists['player_inout_project_position_id'], 'player_inout_project_position_id[' . (int) $value->in . ']', 'class="inputbox" size="1" ', 'value', 'text', $selectedvalue);
						?>
                    </td>
                </tr>
			<?php endforeach; ?>
            </tbody>
        </table>

        <h2>Karten</h2>
        <table id="csvcards" class="table table-hover table-responsive" width="" border="" cellspacing="" cellpadding=""
               bgcolor="">
            <thead>
            <tr>
                <th class="">Spieler</th>
                <th class="">Minute</th>
                <th class="">Karte</th>
                <th class="">Rückennummer</th>
                <th class="">Grund</th>
                <th class="">Event</th>
            </tr>
            </thead>
            <tbody>
			<?php foreach ($this->csvcards as $value)
			:
			?>
            <tr>
                <td><?php echo htmlspecialchars((string) ($value->spieler ?? ''), ENT_QUOTES, 'UTF-8'); ?></td>
                <td><?php echo htmlspecialchars((string) ($value->event_time ?? ''), ENT_QUOTES, 'UTF-8'); ?></td>
                <td><?php echo htmlspecialchars(Text::_((string) ($value->event_name ?? '')), ENT_QUOTES, 'UTF-8'); ?></td>
                <td><?php echo htmlspecialchars((string) ($value->spielernummer ?? ''), ENT_QUOTES, 'UTF-8'); ?></td>
                <td><?php echo htmlspecialchars((string) ($value->notice ?? ''), ENT_QUOTES, 'UTF-8'); ?></td>
                <td>
					<?php
					$selectedvalue = 0;

					if ($value->event_type_id != 0)
					{
						$selectedvalue = $value->event_type_id;
					}

					echo HTMLHelper::_('select.genericlist', $this->lists['events'], 'project_events_id[' . (int) $value->project_person_id . ']', 'class="inputbox" size="1" ', 'value', 'text', $selectedvalue);
					?>
                </td>
				<?php endforeach; ?>
            </tbody>
        </table>

		<?PHP
		}

		?>
        <input type='submit' class="btn btn-primary"
               value='<?php echo Text::_('COM_SPORTSMANAGEMENT_ADMIN_MATCH_SAVE_PRESSEBERICHT'); ?>' onclick=''/>
        <input type="hidden" name="layout" value="savepressebericht"/>
        <input type="hidden" name="view" value="match"/>
        <input type="hidden" name="tmpl" value="component"/>
        <input type="hidden" name="match_id"
               value="<?php echo SportsManagementAdministratorApplicationResolver::resolve()->getInput()->getInt('match_id', 0); ?>"/>
        <input type="hidden" name="season_id" value="<?php echo (int) $this->projectws->season_id; ?>"/>
        <input type="hidden" name="fav_team" value="<?php echo (int) $this->projectws->fav_team; ?>"/>
        <input type="hidden" name="projectteamid" value="<?php echo (int) $this->projectteamid; ?>"/>
        <?php echo HTMLHelper::_('form.token'); ?>
    </form>
</div>
