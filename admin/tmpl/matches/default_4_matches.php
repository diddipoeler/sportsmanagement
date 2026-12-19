<?php
/** 
 * SportsManagement ein Programm zur Verwaltung für alle Sportarten
 * @version    5.6.0
 * @package    Sportsmanagement
 * @subpackage matches
 * @file       defaul_matches.php
 * @author     diddipoeler, stony, svdoldie und donclumsy (diddipoeler@gmx.de)
 * @copyright  Copyright: © 2013-2023 Fussball in Europa http://fussballineuropa.de/ All rights reserved.
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 *
 * https://cdnjs.com/libraries/tempusdominus-bootstrap-4
 * https://momentjs.com/docs/#/displaying/format/
 */
defined('_JEXEC') or die('Restricted access');
use Diddipoeler\Component\SportsManagement\Administrator\Helper\SportsManagementHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Uri\Uri;

$lang = Factory::getApplication()->getLanguage();
$currentLanguage = substr($lang->getTag(), 0, 2);

$colspan = ($this->projectws->allow_add_time) ? 20 : 19;

if ($this->templateConfig == null)
{
	$this->templateConfig = array('show_number' => 1,
		'show_ad_incl' => 1,
		'show_id' => 1,
		'show_change_round' => 1,
		'show_playground' => 1,
		'show_attendance' => 1,
		'show_result_type' => 1,
		'show_article' => 1,
		'show_events' => 1,
				      'show_referee' => 1,
		'show_statistics' => 1);
}
if ($this->templateConfig['show_referee'] == 0) $colspan--;
if ($this->templateConfig['show_change_round'] == 0) $colspan--;
if ($this->templateConfig['show_playground'] == 0) $colspan--;
if ($this->templateConfig['show_attendance'] == 0) $colspan--;
if ($this->templateConfig['show_result_type'] == 0) $colspan--;
if ($this->templateConfig['show_id'] == 0) $colspan--;
if ($this->templateConfig['show_article'] == 0) $colspan--;
if ($this->templateConfig['show_events'] == 0) $colspan--;
if ($this->templateConfig['show_statistics'] == 0) $colspan--;
if ($this->templateConfig['show_ad_incl'] == 0) $colspan--;
if ($this->templateConfig['show_number'] == 0) $colspan--;

?>
<!-- <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/twitter-bootstrap/4.5.2/css/bootstrap.min.css" integrity="sha512-MoRNloxbStBcD8z3M/2BmnT+rg4IsMxPkXaGh2zD6LGNNFE80W3onsAhRcMAMrSoyWL9xD7Ert0men7vR8LUZg==" crossorigin="anonymous" /> -->
<link rel="stylesheet" href="https://netdna.bootstrapcdn.com/font-awesome/4.7.0/css/font-awesome.css" />
<!-- <link rel="stylesheet" href="https://netdna.bootstrapcdn.com/font-awesome/4.7.0/css/font-awesome.min.css"> -->
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/tempusdominus-bootstrap-4/5.39.0/css/tempusdominus-bootstrap-4.css" crossorigin="anonymous" />
<!-- <script src="https://cdnjs.cloudflare.com/ajax/libs/moment.js/2.22.2/moment-with-locales.min.js"></script> -->
  
  
<script src="https://cdnjs.cloudflare.com/ajax/libs/popper.js/1.16.1/umd/popper.min.js" integrity="sha512-ubuT8Z88WxezgSqf3RLuNi5lmjstiJcyezx34yIU2gAHonIi27Na7atqzUZCOoY4CExaoFumzOsFQ2Ch+I/HCw==" crossorigin="anonymous"></script>
<!-- <script src="https://cdnjs.cloudflare.com/ajax/libs/twitter-bootstrap/4.5.2/js/bootstrap.min.js" integrity="sha512-M5KW3ztuIICmVIhjSqXe01oV2bpe248gOxqmlcYrEzAvws7Pw3z6BK0iGbrwvdrUQUhi3eXgtxp5I8PDo9YfjQ==" crossorigin="anonymous"></script> -->
<script src="https://cdnjs.cloudflare.com/ajax/libs/moment.js/2.29.0/moment-with-locales.min.js" integrity="sha512-EATaemfsDRVs6gs1pHbvhc6+rKFGv8+w4Wnxk4LmkC0fzdVoyWb+Xtexfrszd1YuUMBEhucNuorkf8LpFBhj6w==" crossorigin="anonymous"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/moment-timezone/0.5.31/moment-timezone-with-data-10-year-range.min.js" integrity="sha512-Rb9RCtecTEK3SdnnQhrZx4GM1ascb2CNHybgugRDTriP/b1As79OemxeIT5qs6RMJ/fCpeJrDjtpASh7I7EKMQ==" crossorigin="anonymous"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/tempusdominus-bootstrap-4/5.39.0/js/tempusdominus-bootstrap-4.js" crossorigin="anonymous"></script>
  
<style>
    fieldset input,
    fieldset textarea,
    fieldset select,
    fieldset img,
    fieldset button {
        float: none;
        margin: 5px 5px 5px 0;
        width: auto;
    }
</style>
<div id="editcell">
    <?php
    $projectWidePresence = in_array($this->state->get('filter.match_number_presence', ''), ['filled', 'empty'], true)
        || in_array($this->state->get('filter.match_date_presence', ''), ['filled', 'empty'], true);
    ?>
    <legend><?php echo $projectWidePresence
        ? Text::_('COM_SPORTSMANAGEMENT_XML_ALL_PROJECT_ROUNDS_LAYOUT_TITLE') . ' – ' . $this->escape((string) $this->projectws->name)
        : Text::sprintf('COM_SPORTSMANAGEMENT_ADMIN_MATCHES_TITLE2', '<i>' . $this->escape((string) $this->roundws->name) . '</i>', '<i>' . $this->escape((string) $this->projectws->name) . '</i>'); ?></legend>

	<?php echo $this->loadTemplate('teamselect'); ?>
	<?php echo $this->loadTemplate('roundselect'); ?>

    <!-- Start games list -->
    <form action="<?php echo $this->request_url; ?>" method="post" id='adminForm' name='adminForm'>
        <?php require __DIR__ . '/default_presence_filters.php'; ?>
        <?php require __DIR__ . '/default_limit.php'; ?>
	    <div class="table-responsive">
        <table class="<?php echo $this->table_data_class; ?>">
            <thead>
            <tr>
				<?php if ($this->templateConfig['show_number'] == 1) { ?>
    	            <th><?php echo count($this->matches) . '/' . $this->pagination->total; ?></th>
				<?php } ?>
                <th>
                    <?php echo HTMLHelper::_('grid.checkall'); ?>
                </th>
                <!--	<th width="20" > </th> -->
				<?php
				if (ComponentHelper::getParams($this->option)->get('cfg_be_extension_single_match', 0))
				{
					?>
                    <th><?php echo Text::_('COM_SPORTSMANAGEMENT_ADMIN_MATCHES_SINGLE_MATCH'); ?></th>
					<?php
				}
				?>
                <th>
					<?php echo HTMLHelper::_('grid.sort', 'COM_SPORTSMANAGEMENT_ADMIN_MATCHES_MATCHNR', 'mc.match_number', $this->sortDirection, $this->sortColumn); ?>
                </th>
                <th>
					<?php echo HTMLHelper::_('grid.sort', 'COM_SPORTSMANAGEMENT_ADMIN_MATCHES_DATE', 'mc.match_date', $this->sortDirection, $this->sortColumn); ?>
                </th>
                <th><?php echo Text::_('COM_SPORTSMANAGEMENT_ADMIN_MATCHES_TIME'); ?></th>
				<?php if ($this->templateConfig['show_playground'] == 1) { ?>
					<th><?php echo Text::_('COM_SPORTSMANAGEMENT_ADMIN_MATCH_F_MD_VENUE'); ?></th>
				<?php } ?>
				<?php if ($this->templateConfig['show_attendance'] == 1) { ?>
					<th><?php echo Text::_('COM_SPORTSMANAGEMENT_ADMIN_MATCH_F_MD_ATT'); ?></th>
				<?php } ?>
				<?php
				if ($this->projectws->project_type == 'DIVISIONS_LEAGUE')
				{
					$colspan++;
					?>
                    <th>
						<?php
						echo HTMLHelper::_('grid.sort', 'COM_SPORTSMANAGEMENT_ADMIN_MATCHES_DIVISION', 'divhome.id', $this->sortDirection, $this->sortColumn);
						echo '<br>' . HTMLHelper::_('select.genericlist',
								$this->lists['divisions'],
								'filter_division',
								'class="inputbox" size="1" onchange="this.form.submit()"',
								'value', 'text', $this->state->get('filter.division')
							);

						?>
                    </th>
					<?php
				}
				?>
				<?php if ($this->templateConfig['show_change_round'] == 1) { ?>
	                <th nowrap="nowrap"><?php echo Text::_('COM_SPORTSMANAGEMENT_ADMIN_MATCHES_CHANGE_ROUNDLIST'); ?></th>
				<?php } ?>
                <th><?php echo Text::_('COM_SPORTSMANAGEMENT_ADMIN_MATCHES_HOME_TEAM'); ?></th>
                <th><?php echo Text::_('COM_SPORTSMANAGEMENT_ADMIN_MATCHES_AWAY_TEAM'); ?></th>
                <th><?php echo Text::_('COM_SPORTSMANAGEMENT_ADMIN_MATCHES_RESULT'); ?></th>
				<?php
				if ($this->projectws->allow_add_time)
				{
					?>
                    <th style="text-align:center;  "><?php echo Text::_('COM_SPORTSMANAGEMENT_ADMIN_MATCHES_RESULT_TYPE'); ?></th>
					<?php
				}
				?>
				<?php if ($this->templateConfig['show_result_type'] == 1) { ?>
                	<th><?php echo Text::_('COM_SPORTSMANAGEMENT_ADMIN_MATCHES_RESULT_TYPE'); ?></th>
				<?php } ?>
				<?php if ($this->templateConfig['show_article'] == 1) { ?>
                	<th><?php echo Text::_('COM_SPORTSMANAGEMENT_ADMIN_MATCHES_RESULT_ARTICLE'); ?></th>
				<?php } ?>
				<?php if ($this->templateConfig['show_events'] == 1) { ?>
	                <th><?php echo Text::_('COM_SPORTSMANAGEMENT_ADMIN_MATCHES_EVENTS'); ?></th>
				<?php } ?>
				<?php if ($this->templateConfig['show_statistics'] == 1) { ?>
	                <th><?php echo Text::_('COM_SPORTSMANAGEMENT_ADMIN_MATCHES_STATISTICS'); ?></th>
				<?php } ?>
					<?php if ($this->templateConfig['show_referee'] == 1) { ?>
	                <th><?php echo Text::_('COM_SPORTSMANAGEMENT_ADMIN_MATCHES_REFEREE'); ?></th>
				<?php } ?>
					
                
		    
				<?php if ($this->templateConfig['show_ad_incl'] == 1) { ?>
					<th><?php echo Text::_('COM_SPORTSMANAGEMENT_ADMIN_MATCH_F_AD_INCL'); ?></th>
				<?php } ?>
                <th><?php echo Text::_('JSTATUS'); ?></th>
				<?php if ($this->templateConfig['show_id'] == 1) { ?>
                	<th><?php echo HTMLHelper::_('grid.sort', 'JGRID_HEADING_ID', 'mc.id', $this->sortDirection, $this->sortColumn); ?>
                    <br/>
                <?php
				echo Text::_('JGLOBAL_FIELD_MODIFIED_LABEL');
				?>
                </th>
				<?php } ?>
            </tr>
            </thead>

            <tfoot>
            <tr>
                <td colspan="<?php echo $colspan - 3; ?>"><?php echo $this->pagination->getPagesLinks(); ?></td>
                <td colspan="3"><?php echo $this->pagination->getResultsCounter(); ?></td>
            </tr>
            </tfoot>


            <tbody>
			<?php
			$k = 0;

			for ($i = 0, $n = count($this->matches); $i < $n; $i++)
			{
				$row        =& $this->matches[$i];
                // Match lists may have NULL or different home/away divisions.
                // Resolve one shared set of Joomla value/text team options for
                // both participants and team-based referees.
                $matchTeamOptions = $this->teamOptionsForMatch($row);
				$canEdit    = $this->user->authorise('core.edit', 'com_sportsmanagement');
				$canCheckin = $this->user->authorise('core.manage', 'com_checkin') || $row->checked_out == $this->user->get('id') || $row->checked_out == 0;
				$checked    = HTMLHelper::_('jgrid.checkedout', $i, $this->user->get('id'), $row->checked_out_time, 'matches.', $canCheckin);
				$canChange  = $this->user->authorise('core.edit.state', 'com_sportsmanagement.match.' . $row->id) && $canCheckin;

				list($date, $time) = explode(" ", $row->match_date);
				$time = date("%H:%i", strtotime($time));

				if ($date == '0000-00-00')
				{
					$date = '';
				}
				?>
                <tr class="<?php echo "row$k"; ?>">
					<?php
					if (($row->cancel) > 0)
					{
						$style = "text-align:center;  background-color: #FF9999;";
					}
					else
					{
						$style = "text-align:center; ";
					}
					?>
					<?php if ($this->templateConfig['show_number'] == 1) { ?>
						<td style="<?php echo $style; ?>">
							<?php
							echo $this->pagination->getRowOffset($i);
							?>
						</td>
					<?php } ?>
                    <td>
						<?php
						echo HTMLHelper::_('grid.id', $i, $row->id);
						?>
                        <!--	</td>  -->
                        <!--							<td class=""> -->

						<?php
						if ($row->checked_out)
							:
							?>
							<?php echo HTMLHelper::_('jgrid.checkedout', $i, $this->user->get('id'), $row->checked_out_time, 'matches.', $canCheckin); ?>
						<?php endif;

						if ($canEdit && !$row->checked_out)
							:
							?>

							<?PHP
							echo SportsManagementHelper::getBootstrapModalImage('matchdetails' . $row->id, Uri::root() . 'administrator/components/com_sportsmanagement/assets/images/edit.png', Text::_('COM_SPORTSMANAGEMENT_ADMIN_MATCHES_EDIT_DETAILS'), '20', Uri::base() . 'index.php?option=com_sportsmanagement&tmpl=component&view=match&layout=edit&id=' . $row->id, $this->modalwidth, $this->modalheight);
						endif;

						if (version_compare(JVERSION, '4.0.0', 'ge'))
						{
							$pcture_link   = 'index.php?option=com_media&tmpl=component&path=local-images:/com_sportsmanagement/database/matchreport/' . $row->id;
						}
						else
						{
							$pcture_link = 'index.php?option=com_sportsmanagement&view=imagelist&tmpl=component&asset=com_sportsmanagement&author=&folder=matchreport' .'&mid='. $row->id.'&pid='.$this->project_id;							
						}

						?>


						<?php
						echo SportsManagementHelper::getBootstrapModalImage('matchpicture' . $row->id, Uri::root() . 'administrator/components/com_sportsmanagement/assets/images/link.png', Text::_('COM_SPORTSMANAGEMENT_ADMIN_MATCHES_EDIT_MATCHPICTURE'), '20', Uri::base() . $pcture_link, $this->modalwidth, $this->modalheight);
						?>
                        <br />
<?php
/** Diddipoeler einzelsportart */
if ($this->projectws->project_art_id == 2)
{
$pcture_link = "index.php?option=com_sportsmanagement&view=jlextindividualsportes&tmpl=component&id=" . $row->id . "&team1=" . $row->projectteam1_id . "&team2=" . $row->projectteam2_id . "&rid=" . $row->round_id;
echo SportsManagementHelper::getBootstrapModalImage('einzelsportart' . $row->id, Uri::root() . 'administrator/components/com_sportsmanagement/assets/images/players_add.png', Text::_('COM_SPORTSMANAGEMENT_ADMIN_MATCHES_EDIT_SINGLE_SPORT'), '20', Uri::base() . $pcture_link, $this->modalwidth, $this->modalheight);

echo '<span class="jsm-single-match-count" data-match-id="' . (int) $row->id . '">('
    . (int) ($this->singleMatchCounts[(int) $row->id] ?? 0) . ')</span>';

$pcture_link = "index.php?option=com_sportsmanagement&view=jlextindividualsportes&generate=1&layout=generate&tmpl=component&id=" . $row->id . "&team1=" . $row->projectteam1_id . "&team2=" . $row->projectteam2_id . "&rid=" . $row->round_id;
echo SportsManagementHelper::getBootstrapModalImage('einzelsportartgenerate' . $row->id, Uri::root() . 'administrator/components/com_sportsmanagement/assets/images/info.png', Text::_('COM_SPORTSMANAGEMENT_ADMIN_MATCHES_GENERATE_TT_MATCHES'), '20', Uri::base() . $pcture_link, $this->modalwidth, $this->modalheight);

?>
<?php
}
?>


                    </td>

                    <td id="match_number_4" class="center">
                        <input onchange="document.getElementById('cb<?php echo $i; ?>').checked=true" type="text"
                               name="match_number<?php echo $row->id; ?>"
                               value="<?php echo $row->match_number; ?>" size="6" tabindex="1"
                               class="form-control form-control-inline"/>
                    </td>
					<td class="center" nowrap="nowrap" id="match_date_4">
						<?php

						/**
						 * das wurde beim kalender geändert
						 * $attribs = array(
						 * 'onChange' => "alert('it works')",
						 * "showTime" => 'false',
						 * "todayBtn" => 'true',
						 * "weekNumbers" => 'false',
						 * "fillTable" => 'true',
						 * "singleHeader" => 'false',
						 * );
						 * echo HTMLHelper::_('calendar', Factory::getDate()->format('Y-m-d'), 'date', 'date', '%Y-%m-%d', $attribs); ?>
						 */

$attribs['class'] = 'input-large';
$attribs['size'] = '10';
$attribs['maxlength'] = '10';
$attribs['onChange'] = "document.getElementById('cb" . $i . "').checked=true";
/*
						$attribs = array(
							'onChange' => "document.getElementById('cb" . $i . "').checked=true",
							'class' => 'center'
						);
                        */
  /*                      
						echo HTMLHelper::calendar(SportsManagementHelper::convertDate($date),
							'match_date' . $row->id,
							'match_date' . $row->id,
							'%d-%m-%Y',
							$attribs
						);
*/
						?>
                        
<div class="input-group date" id="datepicker<?php echo $row->id; ?>" data-target-input="nearest"  >
                    <input type="text" 
                    name="match_date<?php echo $row->id; ?>"
style="width: 120px;" 
                    data-toggle="datetimepicker"
                    class="form-control datetimepicker-input " data-target="#datepicker<?php echo $row->id; ?>" value="<?php echo SportsManagementHelper::convertDate($date); ?>"  />
<!--
                    <div class="input-group-append" data-target="#datepicker<?php echo $row->id; ?>" data-toggle="datetimepicker">
                       <div class="input-group-text" style="position:relative"><i class="fa fa-calendar"></i></div>
                    </div>
					 -->
</div>  


<script type="text/javascript">
            jQuery(function ($) {
                $('#datepicker<?php echo $row->id; ?>').datetimepicker(
                {
                    format: 'DD-MM-YYYY',
                    locale: <?php echo "'" . $currentLanguage . "'"; ?>
                }
                );
		$("#datepicker<?php echo $row->id; ?>").on("change.datetimepicker", ({date, oldDate}) => {
              console.log("New date", date);
              console.log("Old date", oldDate);
			  document.getElementById('cb<?php echo $i; ?>').checked=true
              //alert("Changed date")
      })    
            });
</script>    

                        
					</td>
                    <td class="left" nowrap="nowrap">
<!--
                        <input ondblclick="copyValue('match_time')"
                               onchange="document.getElementById('cb<?php echo $i; ?>').checked=true" type="text"
                               name="match_time<?php echo $row->id; ?>"
                               value="<?php echo $time; ?>" size="4" maxlength="5" tabindex="3"
                               class="form-control form-control-inline"/>
-->
                        
                        
<div class="input-group date" id="timepicker<?php echo $row->id; ?>" data-target-input="nearest">
                    <input type="text" 
                    name="match_time<?php echo $row->id; ?>"
data-toggle="datetimepicker"
                    ondblclick="copyValue('match_time')"
                    style="width: 80px;" 
                    class="form-control datetimepicker-input" data-target="#timepicker<?php echo $row->id; ?>" value="<?php echo $time; ?>"  />
					<!--
                    <div class="input-group-append" data-target="#timepicker<?php echo $row->id; ?>" data-toggle="datetimepicker">
                        <div class="input-group-text"><i class="fa fa-clock-o"></i></div>
                    </div>
					-->
</div>                                               
<script type="text/javascript">
            jQuery(function ($) {
                $('#timepicker<?php echo $row->id; ?>').datetimepicker(
                {
                    format: 'HH:mm',
                    locale: <?php echo "'" . $currentLanguage . "'"; ?>
                }
                );
		    
		$("#timepicker<?php echo $row->id; ?>").on("change.datetimepicker", ({date, oldDate}) => {
              console.log("New date", date);
              console.log("Old date", oldDate);
			  document.getElementById('cb<?php echo $i; ?>').checked=true
              //alert("Changed date")
      })    
            });
</script>                                               
						<a href="javascript:void(0)"
                           onclick="switchMenu('present<?php echo $row->id; ?>')">
							<?php 
							$imageTitle = Text::_('COM_SPORTSMANAGEMENT_ADMIN_MATCHES_PRESENT');
							$image_attributes['title'] = $imageTitle;                            
							echo HTMLHelper::_('image', 'administrator/components/com_sportsmanagement/assets/images/arrow_open.png', $imageTitle, $image_attributes);
							?>
                        </a><br/>
                        <span id="present<?php echo $row->id; ?>" style="display: none">
									<br/>
										<input ondblclick="copyValue('time_present')"
                                               onchange="document.getElementById('cb<?php echo $i; ?>').checked=true"
                                               type="text"
                                               name="time_present<?php echo $row->id; ?>"
                                               value="<?php echo $row->time_present; ?>" size="4" maxlength="5"
                                               tabindex="3" class="form-control form-control-inline"
                                               title="<?php echo Text::_('COM_SPORTSMANAGEMENT_ADMIN_MATCHES_PRESENT'); ?>"/>
                                               	<?php echo Text::_('COM_SPORTSMANAGEMENT_ADMIN_MATCHES_PRESENT_SHORT'); ?>
								</span>
                                
                    </td>
					<?php if ($this->templateConfig['show_playground'] == 1) { ?>
						<td id="playground" class="center">
							<?php 
							$append = '';
							$append .= ' onchange="document.getElementById(\'cb' . $i . '\').checked=true" ';
							echo HTMLHelper::_('select.genericlist', $this->playgrounds, 'playground_id' . $row->id,
								'class="form-control form-control-inline" size="1"' . $append, 'value', 'text', $row->playground_id 
							); ?>
						</td>
					<?php }
					else { ?>
						<input type='hidden' name='playground_id<?php echo $row->id; ?>' value='<?php echo $row->playground_id; ?>'/>
					<?php } ?>
					<?php if ($this->templateConfig['show_attendance'] == 1) { ?>
						<td id="crowd" class="center">
							<input onchange="document.getElementById('cb<?php echo $i; ?>').checked=true" type="text"
								name="crowd<?php echo $row->id; ?>"
								value="<?php echo $row->crowd; ?>" size="4" maxlength="5" tabindex="4"
								class="form-control form-control-inline"/>
						</td>
					<?php }
					else { ?>
						<input type='hidden' name='crowd<?php echo $row->id; ?>' value='<?php echo $row->crowd; ?>'/>
					<?php } ?>
					<?php
					if ($this->projectws->project_type == 'DIVISIONS_LEAGUE')
					{
						$append = '';
						$append .= ' onchange="document.getElementById(\'cb' . $i . '\').checked=true" ';
						?>
                        <td class="center">
							<?php
							echo HTMLHelper::_('select.genericlist', $this->lists['divisions'], 'division_id' . $row->id,
								'class="form-control form-control-inline" size="1"' . $append, 'value', 'text', $row->division_id
							);
							?>
							<?php
							// Echo $row->divhome;
							?>
                        </td>
						<?php
					}
					?>

					<?php
					$append = 'style="background-color:white"';
					$append .= ' onchange="document.getElementById(\'cb' . $i . '\').checked=true" ';
					?>
					<?php if ($this->templateConfig['show_change_round'] == 1) { ?>
						<td id="round_id" style="text-align:center; ">
							<?php
							echo HTMLHelper::_('select.genericlist', $this->lists['project_change_rounds'], 'round_id' . $row->id,
								'class="form-control form-control-inline" size="1"' . $append, 'value', 'text', $row->round_id
							);
							?>
						</td>
					<?php }
					else { ?>
						<input type='hidden' name='round_id<?php echo $row->id; ?>' value='<?php echo $row->round_id; ?>'/>
					<?php } ?>
                    <td id="projectteam1_id" class="right" nowrap="">
						<?php
						if ($row->homeplayers_count == 0 || $row->homestaff_count == 0)
						{
							$image = 'players_add.png';
						}
						else
						{
							$image = 'players_edit.png';
						}


						$append = 'style="background-color:white"';

						if ($row->projectteam1_id == 0)
						{
							$append = ' ';
						}

						$append .= ' onchange="document.getElementById(\'cb' . $i . '\').checked=true" ';
						echo HTMLHelper::_('select.genericlist', $matchTeamOptions, 'projectteam1_id' . $row->id,
							'class="form-control form-control-inline" size="1"' . $append, 'value', 'text', $row->projectteam1_id
						);
						?>
                        <br>
						<?php
						$pcture_link = 'index.php?option=com_sportsmanagement&tmpl=component&view=match&layout=editlineup&match_date=' . $date . '&id=' . $row->id . '&team=' . $row->projectteam1_id;
						echo SportsManagementHelper::getBootstrapModalImage('matchlineuphome' . $row->id, Uri::root() . 'administrator/components/com_sportsmanagement/assets/images/' . $image, Text::_('COM_SPORTSMANAGEMENT_ADMIN_MATCHES_EDIT_LINEUP_HOME'), '20', Uri::base() . $pcture_link, $this->modalwidth, $this->modalheight);
						$title = ' ' . Text::_('COM_SPORTSMANAGEMENT_F_PLAYERS') . ': ' . $row->homeplayers_count . ', ' .
							' ' . Text::_('COM_SPORTSMANAGEMENT_F_TEAM_STAFF') . ': ' . $row->homestaff_count . ' ';

						echo '<sub>' . $row->homeplayers_count . '</sub> ';

$image_attributes['title'] = $title;
echo HTMLHelper::_('image','administrator/components/com_sportsmanagement/assets/images/'.$image,Text::_('COM_SPORTSMANAGEMENT_ADMIN_MATCHES_EDIT_LINEUP_HOME'),$image_attributes);

						echo '<sub>' . $row->homestaff_count . '</sub> ';
						?>
                    </td>
                    <td id="projectteam2_id" class="left" nowrap="">
						<?php
						$append = 'style="background-color:white"';

						if ($row->projectteam2_id == 0)
						{
							$append = ' ';
						}

						$append .= ' onchange="document.getElementById(\'cb' . $i . '\').checked=true" ';
						echo HTMLHelper::_('select.genericlist', $matchTeamOptions, 'projectteam2_id' . $row->id,
							'class="form-control form-control-inline" size="1"' . $append, 'value', 'text', $row->projectteam2_id
						);
						?>
                        <br>
						<?php
						if ($row->awayplayers_count == 0 || $row->awaystaff_count == 0)
						{
							$image = 'players_add.png';
						}
						else
						{
							$image = 'players_edit.png';
						}

						$title = ' ' . Text::_('COM_SPORTSMANAGEMENT_F_PLAYERS') . ': ' . $row->awayplayers_count . ', ' .
							' ' . Text::_('COM_SPORTSMANAGEMENT_F_TEAM_STAFF') . ': ' . $row->awaystaff_count;

						echo '<sub>' . $row->awayplayers_count . '</sub> ';
$image_attributes['title'] = $title;                        
echo HTMLHelper::_('image','administrator/components/com_sportsmanagement/assets/images/'.$image,Text::_('COM_SPORTSMANAGEMENT_ADMIN_MATCHES_EDIT_LINEUP_AWAY'),$image_attributes);
						echo '<sub>' . $row->awaystaff_count . '</sub> ';

						?>
                        <!--    </a> -->
						<?php
						$pcture_link = 'index.php?option=com_sportsmanagement&tmpl=component&view=match&layout=editlineup&match_date=' . $date . '&id=' . $row->id . '&team=' . $row->projectteam2_id;
						echo SportsManagementHelper::getBootstrapModalImage('matchlineupaway' . $row->id, Uri::root() . 'administrator/components/com_sportsmanagement/assets/images/' . $image, Text::_('COM_SPORTSMANAGEMENT_ADMIN_MATCHES_EDIT_LINEUP_AWAY'), '20', Uri::base() . $pcture_link, $this->modalwidth, $this->modalheight);
						?>
                    </td>
                    <td class="left" nowrap="nowrap">
                        <input onchange="document.getElementById('cb<?php echo $i; ?>').checked=true" <?php if ($row->alt_decision == 1)
						{
							echo "class=\"subsequentdecision\" title=\"" . Text::_('COM_SPORTSMANAGEMENT_ADMIN_MATCHES_SUB_DECISION') . "\"";
						} ?>
                               type="text" name="team1_result<?php echo $row->id; ?>"
                               value="<?php echo $row->team1_result; ?>" size="2" tabindex="5"
                               class="form-control form-control-inline"/> :
                        <input onchange="document.getElementById('cb<?php echo $i; ?>').checked=true" <?php if ($row->alt_decision == 1)
						{
							echo "class=\"subsequentdecision\" title=\"" . Text::_('COM_SPORTSMANAGEMENT_ADMIN_MATCHES_SUB_DECISION') . "\"";
						} ?>
                               type="text" name="team2_result<?php echo $row->id; ?>"
                               value="<?php echo $row->team2_result; ?>" size="2" tabindex="5"
                               class="form-control form-control-inline"/>

						<?PHP
						if ($this->projectws->project_art_id == 2)
						{
							?>
                            <br/>MP
                            <input onchange="document.getElementById('cb<?php echo $i; ?>').checked=true" <?php if ($row->alt_decision == 1)
							{
								echo "class=\"subsequentdecision\" title=\"" . Text::_('COM_SPORTSMANAGEMENT_ADMIN_MATCHES_SUB_DECISION') . "\"";
							} ?>
                                   type="text" name="team1_single_matchpoint<?php echo $row->id; ?>"
                                   value="<?php echo $row->team1_single_matchpoint; ?>" size="2" tabindex="5"
                                   class="form-control form-control-inline"/> :
                            <input onchange="document.getElementById('cb<?php echo $i; ?>').checked=true" <?php if ($row->alt_decision == 1)
							{
								echo "class=\"subsequentdecision\" title=\"" . Text::_('COM_SPORTSMANAGEMENT_ADMIN_MATCHES_SUB_DECISION') . "\"";
							} ?>
                                   type="text" name="team2_single_matchpoint<?php echo $row->id; ?>"
                                   value="<?php echo $row->team2_single_matchpoint; ?>" size="2" tabindex="5"
                                   class="form-control form-control-inline"/>

                            <br/>MS
                            <input onchange="document.getElementById('cb<?php echo $i; ?>').checked=true" <?php if ($row->alt_decision == 1)
							{
								echo "class=\"subsequentdecision\" title=\"" . Text::_('COM_SPORTSMANAGEMENT_ADMIN_MATCHES_SUB_DECISION') . "\"";
							} ?>
                                   type="text" name="team1_single_sets<?php echo $row->id; ?>"
                                   value="<?php echo $row->team1_single_sets; ?>" size="2" tabindex="5"
                                   class="form-control form-control-inline"/> :
                            <input onchange="document.getElementById('cb<?php echo $i; ?>').checked=true" <?php if ($row->alt_decision == 1)
							{
								echo "class=\"subsequentdecision\" title=\"" . Text::_('COM_SPORTSMANAGEMENT_ADMIN_MATCHES_SUB_DECISION') . "\"";
							} ?>
                                   type="text" name="team2_single_sets<?php echo $row->id; ?>"
                                   value="<?php echo $row->team2_single_sets; ?>" size="2" tabindex="5"
                                   class="form-control form-control-inline"/>

                            <br/>MG
                            <input onchange="document.getElementById('cb<?php echo $i; ?>').checked=true" <?php if ($row->alt_decision == 1)
							{
								echo "class=\"subsequentdecision\" title=\"" . Text::_('COM_SPORTSMANAGEMENT_ADMIN_MATCHES_SUB_DECISION') . "\"";
							} ?>
                                   type="text" name="team1_single_games<?php echo $row->id; ?>"
                                   value="<?php echo $row->team1_single_games; ?>" size="2" tabindex="5"
                                   class="form-control form-control-inline"/> :
                            <input onchange="document.getElementById('cb<?php echo $i; ?>').checked=true" <?php if ($row->alt_decision == 1)
							{
								echo "class=\"subsequentdecision\" title=\"" . Text::_('COM_SPORTSMANAGEMENT_ADMIN_MATCHES_SUB_DECISION') . "\"";
							} ?>
                                   type="text" name="team2_single_games<?php echo $row->id; ?>"
                                   value="<?php echo $row->team2_single_games; ?>" size="2" tabindex="5"
                                   class="form-control form-control-inline"/>
							<?PHP
						}
						?>

                        <a href="javascript:void(0)"
                           onclick="switchMenu('part<?php echo $row->id; ?>')">
							<?php 
$imageTitle = Text::_('COM_SPORTSMANAGEMENT_ADMIN_MATCHES_PERIOD_SCORES');
$image_attributes['title'] = $imageTitle;                            
echo HTMLHelper::_('image','administrator/components/com_sportsmanagement/assets/images/arrow_open.png',$imageTitle,$image_attributes);
							?>
                        </a>

						<?PHP
						if ($row->alt_decision == 1)
						{
$imageTitle = Text::_('COM_SPORTSMANAGEMENT_ADMIN_MATCH_F_AD_SUB_DEC');
$image_attributes['title'] = $imageTitle;						  
echo HTMLHelper::_('image','administrator/components/com_sportsmanagement/assets/images/user_edit.png',$imageTitle,$image_attributes);
						}
						?>


                        <br/>
                        <span id="part<?php echo $row->id; ?>" style="display: none">
									<br/>
							<?php

							if ($this->projectws->use_legs)
							{
								$partresults1 = explode(";", $row->team1_result_split);
								$partresults2 = explode(";", $row->team2_result_split);

								for ($x = 0; $x < ($this->projectws->game_parts); $x++)
								{
									?>

                                    <input onchange="document.getElementById('cb<?php echo $i; ?>').checked=true"
                                           onchange="document.getElementById(\'cb'<?php echo $i; ?>'\').checked=true"
                                           type="text" style="font-size: 9px;"
                                           name="team1_result_split<?php echo $row->id; ?>[]"
                                           value="<?php echo (isset($partresults1[$x])) ? $partresults1[$x] : ''; ?>"
                                           size="2" tabindex="6" class="form-control form-control-inline"/> :
										<input onchange="document.getElementById('cb<?php echo $i; ?>').checked=true"
                                               onchange="document.getElementById(\'cb'<?php echo $i; ?>'\').checked=true"
                                               type="text" style="font-size: 9px;"
                                               name="team2_result_split<?php echo $row->id; ?>[]"
                                               value="<?php echo (isset($partresults2[$x])) ? $partresults2[$x] : ''; ?>"
                                               size="2" tabindex="6" class="form-control form-control-inline"/>
									<?php
									echo '&nbsp;&nbsp;' . ($x + 1) . ".<br />";
								}
							}
							else
							{
								$partresults1 = explode(";", $row->team1_result_split);
								$partresults2 = explode(";", $row->team2_result_split);

								for ($x = 0; $x < ($this->projectws->game_parts); $x++)
								{
									?>

                                    <input onchange="document.getElementById('cb<?php echo $i; ?>').checked=true"
                                           onchange="document.getElementById(\'cb'<?php echo $i; ?>'\').checked=true"
                                           type="text" style="font-size: 9px;"
                                           name="team1_result_split<?php echo $row->id; ?>[]"
                                           value="<?php echo (isset($partresults1[$x])) ? $partresults1[$x] : ''; ?>"
                                           size="2" tabindex="6" class="form-control form-control-inline"/> :
										<input onchange="document.getElementById('cb<?php echo $i; ?>').checked=true"
                                               onchange="document.getElementById(\'cb'<?php echo $i; ?>'\').checked=true"
                                               type="text" style="font-size: 9px;"
                                               name="team2_result_split<?php echo $row->id; ?>[]"
                                               value="<?php echo (isset($partresults2[$x])) ? $partresults2[$x] : ''; ?>"
                                               size="2" tabindex="6" class="form-control form-control-inline"/>
									<?php
									echo '&nbsp;&nbsp;' . ($x + 1) . ".<br />";
								}
							}


							if ($this->projectws->allow_add_time == 1)
							{
								?>

                                <input onchange="document.getElementById('cb<?php echo $i; ?>').checked=true"
                                       type="text" style="font-size: 9px;"
                                       name="team1_result_ot<?php echo $row->id; ?>"
                                       value="<?php echo (isset($row->team1_result_ot)) ? $row->team1_result_ot : ''; ?>"
                                       size="2" tabindex="7" class="form-control form-control-inline"/> :
						<input onchange="document.getElementById('cb<?php echo $i; ?>').checked=true" type="text"
                               style="font-size: 9px;"
                               name="team2_result_ot<?php echo $row->id; ?>"
                               value="<?php echo (isset($row->team2_result_ot)) ? $row->team2_result_ot : ''; ?>"
                               size="2" tabindex="7" class="form-control form-control-inline"/>
						<?php echo '&nbsp;&nbsp;OT:<br />'; ?>

						<input onchange="document.getElementById('cb<?php echo $i; ?>').checked=true" type="text"
                               style="font-size: 9px;"
                               name="team1_result_so<?php echo $row->id; ?>"
                               value="<?php echo (isset($row->team1_result_so)) ? $row->team1_result_so : ''; ?>"
                               size="2" tabindex="8" class="form-control form-control-inline"/> :
						<input onchange="document.getElementById('cb<?php echo $i; ?>').checked=true" type="text"
                               style="font-size: 9px;"
                               name="team2_result_so<?php echo $row->id; ?>"
                               value="<?php echo (isset($row->team2_result_so)) ? $row->team2_result_so : ''; ?>"
                               size="2" tabindex="8" class="form-control form-control-inline"/>
								<?php echo '&nbsp;&nbsp;SO:<br />'; ?>
								<?php
							}
							?>
								</span>
                    </td>
					<?php
					if ($this->projectws->allow_add_time)
					{
						?>
                        <td>
							<?php
							$appendselect = ' onchange="document.getElementById(\'cb' . $i . '\').checked=true" ';
							echo HTMLHelper::_('select.genericlist', $this->lists['match_result_type'],
								'match_result_type' . $row->id, 'class="form-control form-control-inline" size="1" ' . $appendselect, 'value', 'text',
								$row->match_result_type
							);
							?>
                        </td>
						<?php
					}
					?>

					<?php if ($this->templateConfig['show_result_type'] == 1) { ?>
						<td class="center">
							<?php
							if ($this->selectlist)
							{
								if (array_key_exists('result_type', $this->selectlist))
								{
									$appendselect = ' onchange="document.getElementById(\'cb' . $i . '\').checked=true" ';
									echo HTMLHelper::_('select.genericlist', $this->selectlist['result_type'],
										'result_type' . $row->id, 'class="form-control form-control-inline" size="1" ' . $appendselect, 'value', 'text',
										$row->result_type
									);
								}
								else
								{
									echo $row->result_type;
								}
							}
							else
							{
								echo $row->result_type;
							}
							?>

						</td>
					<?php }
					else { ?>
						<input type='hidden' name='result_type<?php echo $row->id; ?>' value='<?php echo $row->result_type; ?>'/>
					<?php } ?>
					<?php if ($this->templateConfig['show_article'] == 1) { ?>
						<td class="center">
							<?php

							$appendselect = 'style="background-color:white" onchange="document.getElementById(\'cb' . $i . '\').checked=true" ';
							echo HTMLHelper::_('select.genericlist', $this->lists['articles'],
								'content_id' . $row->id, 'class="form-control form-control-inline" size="1" ' . $appendselect, 'value', 'text',
								$row->content_id
							);


							?>
						</td>
					<?php }
					else { ?>
						<input type='hidden' name='content_id<?php echo $row->id; ?>' value='<?php echo $row->content_id; ?>'/>
					<?php } ?>
					<?php if ($this->templateConfig['show_events'] == 1) { ?>
						<td class="center">

							<?php
							echo SportsManagementHelper::getBootstrapModalImage('pressebericht' . $row->id, Uri::root() . 'administrator/components/com_sportsmanagement/assets/images/link.png', Text::_('COM_SPORTSMANAGEMENT_ADMIN_MATCHES_EDIT_PRESSEBERICHT'), '20', Uri::base() . 'index.php?option=com_sportsmanagement&tmpl=component&view=match&layout=pressebericht&id=' . $row->id, $this->modalwidth, $this->modalheight);
							echo SportsManagementHelper::getBootstrapModalImage('editevents' . $row->id, Uri::root() . 'administrator/components/com_sportsmanagement/assets/images/events.png', Text::_('COM_SPORTSMANAGEMENT_ADMIN_MATCHES_EDIT_EVENTS'), '20', Uri::base() . 'index.php?option=com_sportsmanagement&tmpl=component&view=match&layout=editevents&id=' . $row->id . '&useeventtime=' . (int) ($this->projectws->useeventtime ?? 0).'&doubleevents='.(int) ($this->projectws->double_events ?? 0), $this->modalwidth, $this->modalheight);
							echo SportsManagementHelper::getBootstrapModalImage('editeventsbb' . $row->id, Uri::root() . 'administrator/components/com_sportsmanagement/assets/images/teams.png', Text::_('COM_SPORTSMANAGEMENT_ADMIN_MATCHES_EDIT_SBBEVENTS'), '20', Uri::base() . 'index.php?option=com_sportsmanagement&tmpl=component&view=match&layout=editeventsbb&id=' . $row->id . '&useeventtime=' . (int) ($this->projectws->useeventtime ?? 0).'&doubleevents='.(int) ($this->projectws->double_events ?? 0), $this->modalwidth, $this->modalheight);

							?>

							<?php

							// End several events
							?>
						</td>
					<?php } ?>

					<?php if ($this->templateConfig['show_statistics'] == 1) { ?>
						<td class="center">
							<?php
							echo SportsManagementHelper::getBootstrapModalImage('editstats' . $row->id, Uri::root() . 'administrator/components/com_sportsmanagement/assets/images/calc16.png', Text::_('COM_SPORTSMANAGEMENT_ADMIN_MATCHES_EDIT_STATS'), '20', Uri::base() . 'index.php?option=com_sportsmanagement&tmpl=component&view=match&layout=editstats&id=' . $row->id, $this->modalwidth, $this->modalheight);

							// Start statistics:
							?>

						</td>
					<?php } ?>
						<?php if ($this->templateConfig['show_referee'] == 1) { ?>
                    <td class="center">
						<?php
						if ($this->projectws->teams_as_referees == 1)
						{
							$append = 'style="background-color:white"';

							if ($row->projectteam2_id == 0)
							{
								$append = ' ';
							}
	
							$append .= ' onchange="document.getElementById(\'cb' . $i . '\').checked=true" ';
							echo HTMLHelper::_('select.genericlist', $matchTeamOptions, 'referee_id' . $row->id,
								'class="form-control form-control-inline" size="1"' . $append, 'value', 'text', $row->referee_id
							);	
						}
						else
						{
							if ($row->referees_count == 0)
							{
								$image = 'players_add.png';
							}
							else
							{
								$image = 'icon-16-Referees.png';
							}
	
							echo SportsManagementHelper::getBootstrapModalImage('editreferees' . $row->id, Uri::root() . 'administrator/components/com_sportsmanagement/assets/images/' . $image, Text::_('COM_SPORTSMANAGEMENT_ADMIN_MATCHES_EDIT_REFEREES'), '20', Uri::base() . 'index.php?option=com_sportsmanagement&tmpl=component&view=match&layout=editreferees&id=' . $row->id, $this->modalwidth, $this->modalheight);
						}
												      }
						?>

                    </td>
					<?php if ($this->templateConfig['show_ad_incl'] == 1) { ?>
						<td style='text-align:center; '>
							<?php
							if ($row->count_result)
							{
								$imageTitle = Text::_('COM_SPORTSMANAGEMENT_ADMIN_PGAMES_PUBLISHED');
								$imageFile  = 'administrator/components/com_sportsmanagement/assets/images/ok.png';
							}
							else
							{
								$imageTitle = Text::_('COM_SPORTSMANAGEMENT_ADMIN_PGAMES_UNPUBLISHED');
								$imageFile  = 'administrator/components/com_sportsmanagement/assets/images/delete.png';
							}
	$image_attributes['title'] = $imageTitle;
	echo HTMLHelper::_('image', $imageFile, $imageTitle,$image_attributes);
							?>
						</td>
					<?php } ?>
                    <td class="center">
                        <div class="btn-group">
							<?php echo HTMLHelper::_('jgrid.published', $row->published, $i, 'matches.', $canChange, 'cb'); ?>
							<?php
							// Create dropdown items and render the dropdown list.
							if ($canChange)
							{
								HTMLHelper::_('actionsdropdown.' . ((int) $row->published === 2 ? 'un' : '') . 'archive', 'cb' . $i, 'matches');
								HTMLHelper::_('actionsdropdown.' . ((int) $row->published === -2 ? 'un' : '') . 'trash', 'cb' . $i, 'matches');
								echo HTMLHelper::_('actionsdropdown.render', $this->escape($row->id));
							}
							?>
                        </div>


                    </td>
					<?php if ($this->templateConfig['show_id'] == 1) { ?>
						<td class="center">
							<?php
							echo $row->id;
							?>
                            <br/>
<?php echo $row->modified; ?>
						</td>
					<?php } ?>
                </tr>
				<?php
				$k = 1 - $k;
			}
			?>
            </tbody>
        </table>
	    </div>
		<?php $dValue = $this->roundws->round_date_first . ' ' . $this->projectws->start_time; ?>

        <input type='hidden' name='match_date' value='<?php echo $dValue; ?>'/>
        <input type='hidden' name='use_legs' value='<?php echo $this->projectws->use_legs; ?>'/>
        <input type='hidden' name='calendar_id' value='<?php echo $this->projectws->gcalendar_id; ?>'/>
        <input type='hidden' name='boxchecked' value='0'/>
        <input type='hidden' name='search_mode' value='<?php echo $this->lists['search_mode']; ?>'/>
        <input type='hidden' name='filter_order' value='<?php echo $this->sortColumn; ?>'/>
        <input type='hidden' name='filter_order_Dir' value='<?php echo $this->sortDirection; ?>'/>
        <input type='hidden' name='rid' value='<?php echo $this->roundws->id; ?>'/>
        <input type='hidden' name='project_id' value='<?php echo (int) $this->project_id; ?>'/>
        <input type='hidden' name='pid' value='<?php echo (int) $this->project_id; ?>'/>
        <input type='hidden' name='projectteam' value='<?php echo (int) $this->projectteamsel; ?>'/>
        <input type='hidden' name='act' value=''/>
        <input type='hidden' name='task' value=''/>
		<?php echo HTMLHelper::_('form.token') . "\n"; ?>
    </form>
</div>
