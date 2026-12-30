<?php
/**
 * SportsManagement ein Programm zur Verwaltung für alle Sportarten
 * @version    5.6.0
 * @package    Sportsmanagement
 * @subpackage matchreport
 * @file       default_details.php
 * @author     diddipoeler, stony, svdoldie und donclumsy (diddipoeler@gmx.de)
 * @copyright  Copyright: © 2013-2023 Fussball in Europa http://fussballineuropa.de/ All rights reserved.
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
defined('_JEXEC') or die('Restricted access');
use Diddipoeler\Component\SportsManagement\Site\Helper\SiteRouteHelper;
use Diddipoeler\Component\SportsManagement\Site\Helper\MatchTimeHelper;
use Diddipoeler\Component\SportsManagement\Site\Helper\ModalImageHelper;
use Diddipoeler\Component\SportsManagement\Site\Service\MatchNameFormatter;
use Diddipoeler\Component\SportsManagement\Site\Helper\IconHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\HTML\HTMLHelper;

$escape = static fn ($value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$input = $this->input ?? $this->jinput;
$routeContext = ['cfg_which_database' => $input->getInt('cfg_which_database', 0), 's' => $input->getInt('s', 0), 'p' => $this->project->slug ?? $this->project->id];

?>
<!-- Details-->
<h2>
	<?php
	echo Text::_('COM_SPORTSMANAGEMENT_MATCHREPORT_DETAILS');
	?>
</h2>
<div class="<?php echo $this->divclassrow; ?>" id="matchreport-details">
    <!-- Prev Match-->
	<?php
	if ($this->match->old_match_id > 0)
	{
		?>
        <address>
            <strong><?php echo IconHelper::label('previous', Text::_('COM_SPORTSMANAGEMENT_MATCHREPORT_OLD_MATCH')); ?></strong>
			<?php echo HTMLHelper::link(SiteRouteHelper::view('nextmatch', $routeContext + ['mid' => $this->match->old_match_id]), $escape($this->oldmatchtext)); ?>
        </address>
		<?php
	}
	?>
    <!-- Next Match-->
	<?php
	if ($this->match->new_match_id > 0)
	{
		?>
        <address>
            <strong><?php echo IconHelper::label('next', Text::_('COM_SPORTSMANAGEMENT_MATCHREPORT_NEW_MATCH')); ?></strong>
			<?php echo HTMLHelper::link(SiteRouteHelper::view('nextmatch', $routeContext + ['mid' => $this->match->new_match_id]), $escape($this->newmatchtext)); ?>
        </address>
		<?php
	}
	?>
    <!-- Date -->
	<?php
	$matchDate = (string) ($this->match->match_date ?? '');

	if ($this->config['show_match_date'])
	{
		if ($matchDate !== '' && !str_starts_with($matchDate, '0000-00-00'))
		{
			?>
            <div class="row">
<!-- <div class="col-xs-<?php echo $this->config['extended_cols']; ?> col-sm-<?php echo $this->config['extended_cols']; ?> col-md-<?php echo $this->config['extended_cols']; ?> col-lg-<?php echo $this->config['extended_cols']; ?>"> -->
                    <div class="col-xs-<?php echo $this->config['extended_description_cols']; ?> col-sm-<?php echo $this->config['extended_description_cols']; ?> col-md-<?php echo $this->config['extended_description_cols']; ?> col-lg-<?php echo $this->config['extended_description_cols']; ?>">

                        <strong><?php echo IconHelper::label('calendar', Text::_('COM_SPORTSMANAGEMENT_MATCHREPORT_DATE')); ?></strong>
                    </div>
                    <div class="col-xs-<?php echo $this->config['extended_description_cols']; ?> col-sm-<?php echo $this->config['extended_description_cols']; ?> col-md-<?php echo $this->config['extended_description_cols']; ?> col-lg-<?php echo $this->config['extended_description_cols']; ?>">

						<?php echo HTMLHelper::date($this->match->match_date, Text::_('COM_SPORTSMANAGEMENT_MATCHREPORT_GAMES_DATE')); ?>
                    </div>
<!--                </div> --->
            </div>
			<?php
		}
		else
		{
			?>
            <div class="row">
                <!-- <div class="col-xs-<?php echo $this->config['extended_cols']; ?> col-sm-<?php echo $this->config['extended_cols']; ?> col-md-<?php echo $this->config['extended_cols']; ?> col-lg-<?php echo $this->config['extended_cols']; ?>"> -->
                    <div class="col-xs-<?php echo $this->config['extended_description_cols']; ?> col-sm-<?php echo $this->config['extended_description_cols']; ?> col-md-<?php echo $this->config['extended_description_cols']; ?> col-lg-<?php echo $this->config['extended_description_cols']; ?>">
                        <strong><?php echo IconHelper::label('calendar', Text::_('COM_SPORTSMANAGEMENT_MATCHREPORT_DATE')); ?></strong>
                    </div>
                    <div class="col-xs-<?php echo $this->config['extended_value_cols']; ?> col-sm-<?php echo $this->config['extended_value_cols']; ?> col-md-<?php echo $this->config['extended_value_cols']; ?> col-lg-<?php echo $this->config['extended_value_cols']; ?>">
						<?php echo ''; ?>
                    </div>
              <!--  </div> -->
            </div>
			<?php
		}
	}
	?>

    <!-- Time -->
	<?php
	if ($this->config['show_match_time'])
	{
		if ($matchDate !== '' && !str_starts_with($matchDate, '0000-00-00'))
		{
			?>
            <div class="row">
                <!-- <div class="col-xs-<?php echo $this->config['extended_cols']; ?> col-sm-<?php echo $this->config['extended_cols']; ?> col-md-<?php echo $this->config['extended_cols']; ?> col-lg-<?php echo $this->config['extended_cols']; ?>"> -->
                    <div class="col-xs-<?php echo $this->config['extended_description_cols']; ?> col-sm-<?php echo $this->config['extended_description_cols']; ?> col-md-<?php echo $this->config['extended_description_cols']; ?> col-lg-<?php echo $this->config['extended_description_cols']; ?>">
                        <strong><?php echo IconHelper::label('clock', Text::_('COM_SPORTSMANAGEMENT_MATCHREPORT_TIME')); ?></strong>
                    </div>
                    <div class="col-xs-<?php echo $this->config['extended_value_cols']; ?> col-sm-<?php echo $this->config['extended_value_cols']; ?> col-md-<?php echo $this->config['extended_value_cols']; ?> col-lg-<?php echo $this->config['extended_value_cols']; ?>">

						<?php echo MatchTimeHelper::format($this->match, $this->config, $this->overallconfig, $this->project); ?>
                    </div>
                <!-- </div> -->
            </div>
			<?php
		}
		else
		{
			?>
            <div class="row">
<!--                <div class="col-xs-<?php echo $this->config['extended_cols']; ?> col-sm-<?php echo $this->config['extended_cols']; ?> col-md-<?php echo $this->config['extended_cols']; ?> col-lg-<?php echo $this->config['extended_cols']; ?>"> -->
                    <div class="col-xs-<?php echo $this->config['extended_description_cols']; ?> col-sm-<?php echo $this->config['extended_description_cols']; ?> col-md-<?php echo $this->config['extended_description_cols']; ?> col-lg-<?php echo $this->config['extended_description_cols']; ?>">
                        <strong><?php echo IconHelper::label('clock', Text::_('COM_SPORTSMANAGEMENT_MATCHREPORT_TIME')); ?></strong>
                    </div>
                    <div class="col-xs-<?php echo $this->config['extended_value_cols']; ?> col-sm-<?php echo $this->config['extended_value_cols']; ?> col-md-<?php echo $this->config['extended_value_cols']; ?> col-lg-<?php echo $this->config['extended_value_cols']; ?>">
						<?php echo ''; ?>
                    </div> 
    <!--            </div> -->
            </div>
			<?php
		}
		?>

        <!-- present -->
		<?php if ($this->match->time_present > 0)
		:
		?>
        <div class="row">
            <!-- <div class="col-xs-<?php echo $this->config['extended_cols']; ?> col-sm-<?php echo $this->config['extended_cols']; ?> col-md-<?php echo $this->config['extended_cols']; ?> col-lg-<?php echo $this->config['extended_cols']; ?>"> -->
                <div class="col-xs-<?php echo $this->config['extended_description_cols']; ?> col-sm-<?php echo $this->config['extended_description_cols']; ?> col-md-<?php echo $this->config['extended_description_cols']; ?> col-lg-<?php echo $this->config['extended_description_cols']; ?>">
                    <strong><?php echo IconHelper::label('clock', Text::_('COM_SPORTSMANAGEMENT_MATCHREPORT_PRESENT')); ?></strong>
                </div>
                <div class="col-xs-<?php echo $this->config['extended_value_cols']; ?> col-sm-<?php echo $this->config['extended_value_cols']; ?> col-md-<?php echo $this->config['extended_value_cols']; ?> col-lg-<?php echo $this->config['extended_value_cols']; ?>">


					<?php echo $this->match->time_present; ?>
                </div>
            <!-- </div> -->
        </div>
	<?php endif;
	}
	?>

    <!-- match number -->
	<?php
	if ($this->config['show_match_number'])
	{
		if ($this->match->match_number > 0)
			:
			?>
            <div class="row">
                <!-- <div class="col-xs-<?php echo $this->config['extended_cols']; ?> col-sm-<?php echo $this->config['extended_cols']; ?> col-md-<?php echo $this->config['extended_cols']; ?> col-lg-<?php echo $this->config['extended_cols']; ?>"> -->
                    <div class="col-xs-<?php echo $this->config['extended_description_cols']; ?> col-sm-<?php echo $this->config['extended_description_cols']; ?> col-md-<?php echo $this->config['extended_description_cols']; ?> col-lg-<?php echo $this->config['extended_description_cols']; ?>">
                        <strong><?php echo Text::_('COM_SPORTSMANAGEMENT_MATCHREPORT_NUMBER'); ?></strong>
                    </div>
                    <div class="col-xs-<?php echo $this->config['extended_value_cols']; ?> col-sm-<?php echo $this->config['extended_value_cols']; ?> col-md-<?php echo $this->config['extended_value_cols']; ?> col-lg-<?php echo $this->config['extended_value_cols']; ?>">
						<?php echo $this->match->match_number; ?>
                    </div>
                <!-- </div> -->
            </div>

		<?php endif;
	}
	?>
    <!-- playground -->
	<?php
	if ($this->config['show_match_playground'])
	{
		if ($this->match->playground_id > 0)
			:
			?>
			<?php
			$routeparameter                       = array();
			$routeparameter['cfg_which_database'] = $input->getInt('cfg_which_database', 0);
			$routeparameter['s']                  = $input->getInt('s', 0);
			$routeparameter['p']                  = $this->project->slug;
			$routeparameter['pgid']               = $this->match->playground_slug;
			$playground_link                      = SiteRouteHelper::view('playground', $routeparameter);

			?>
            <div class="row">
                <!-- <div class="col-xs-<?php echo $this->config['extended_cols']; ?> col-sm-<?php echo $this->config['extended_cols']; ?> col-md-<?php echo $this->config['extended_cols']; ?> col-lg-<?php echo $this->config['extended_cols']; ?>"> -->
                    <div class="col-xs-<?php echo $this->config['extended_description_cols']; ?> col-sm-<?php echo $this->config['extended_description_cols']; ?> col-md-<?php echo $this->config['extended_description_cols']; ?> col-lg-<?php echo $this->config['extended_description_cols']; ?>">
                        <strong><?php echo IconHelper::label('address', Text::_('COM_SPORTSMANAGEMENT_MATCHREPORT_PLAYGROUND')); ?></strong>
                    </div>
                    <div class="col-xs-<?php echo $this->config['extended_value_cols']; ?> col-sm-<?php echo $this->config['extended_value_cols']; ?> col-md-<?php echo $this->config['extended_value_cols']; ?> col-lg-<?php echo $this->config['extended_value_cols']; ?>">
						<?php
						if (isset($this->playground->name))
						{
							echo HTMLHelper::link($playground_link, $escape($this->playground->name));
						}
						else
						{
							echo Text::_('COM_SPORTSMANAGEMENT_NEXTMATCH_PLAYGROUND_NO_ASSIGN');
						}


						if ($this->config["show_playground_picture"])
						{
							echo ModalImageHelper::render(
								'matchpg' . $this->match->playground_id,
								(string) ($this->match->playground_picture ?? ''),
								(string) ($this->match->playground_name ?? ''),
								(int) ($this->config['playground_picture_width'] ?? 50),
								'',
								$this->modalwidth,
								$this->modalheight,
								(int) ($this->overallconfig['use_jquery_modal'] ?? 0)
							);
						}
						?>
                    </div>
                <!-- </div> -->
            </div>

		<?php endif;
	}
	?>
    <!-- referees -->
	<?php
	if ($this->config['show_match_referees'])
	{
		if ($this->matchreferees)
		{
			?>
            <div class="row">
                <!-- <div class="col-xs-<?php echo $this->config['extended_cols']; ?> col-sm-<?php echo $this->config['extended_cols']; ?> col-md-<?php echo $this->config['extended_cols']; ?> col-lg-<?php echo $this->config['extended_cols']; ?>"> -->
                    <div class="col-xs-<?php echo $this->config['extended_description_cols']; ?> col-sm-<?php echo $this->config['extended_description_cols']; ?> col-md-<?php echo $this->config['extended_description_cols']; ?> col-lg-<?php echo $this->config['extended_description_cols']; ?>">
                        <strong><?php echo IconHelper::label('referee', Text::_('COM_SPORTSMANAGEMENT_MATCHREPORT_REFEREE')); ?></strong>
                    </div>
                    <div class="col-xs-<?php echo $this->config['extended_value_cols']; ?> col-sm-<?php echo $this->config['extended_value_cols']; ?> col-md-<?php echo $this->config['extended_value_cols']; ?> col-lg-<?php echo $this->config['extended_value_cols']; ?>">
						<?php

						$first = true;

						foreach ($this->matchreferees as $referee)
							:
							$routeparameter                       = array();
							$routeparameter['cfg_which_database'] = $input->getInt('cfg_which_database', 0);
							$routeparameter['s']                  = $input->getInt('s', 0);
							$routeparameter['p']                  = $this->project->slug;
							$routeparameter['pid']                = $referee->person_slug;
							$referee_link                         = SiteRouteHelper::view('referee', $routeparameter);

							if (!$first)
							{
								echo '<br> ';
							}

							$referee_name = MatchNameFormatter::html(null, $referee->firstname ?? '', $referee->nickname ?? '', $referee->lastname ?? '', $this->config['name_format'] ?? 0);
							$link         = HTMLHelper::link($referee_link, $referee_name);

							if ($this->config["show_referee_position"] == 1)
							{
								$link .= ' (' . $escape(Text::_((string) ($referee->position_name ?? ''))) . ')';
							}

							echo $link;
							$first = false;

							if ($this->config["show_referee_picture"])
							{
								echo ModalImageHelper::render(
									'matchreferee' . $referee->id,
									(string) ($referee->picture ?? ''),
									html_entity_decode(strip_tags($referee_name), ENT_QUOTES, 'UTF-8'),
									(int) ($this->config['referee_picture_width'] ?? 50),
									'',
									$this->modalwidth,
									$this->modalheight,
									(int) ($this->overallconfig['use_jquery_modal'] ?? 0)
								);
							}
						endforeach;

						?>
                    </div>
                <!-- </div> -->
            </div>

			<?php
		}
	}
	?>
    <!-- crowd -->
	<?php
	if ($this->config['show_match_crowd'])
	{
		if ($this->match->crowd > 0)
			:
			?>
            <div class="row">
                <!-- <div class="col-xs-<?php echo $this->config['extended_cols']; ?> col-sm-<?php echo $this->config['extended_cols']; ?> col-md-<?php echo $this->config['extended_cols']; ?> col-lg-<?php echo $this->config['extended_cols']; ?>"> -->
                    <div class="col-xs-<?php echo $this->config['extended_description_cols']; ?> col-sm-<?php echo $this->config['extended_description_cols']; ?> col-md-<?php echo $this->config['extended_description_cols']; ?> col-lg-<?php echo $this->config['extended_description_cols']; ?>">
                        <strong><?php echo IconHelper::label('team', Text::_('COM_SPORTSMANAGEMENT_MATCHREPORT_ATTENDANCES')) . ':'; ?></strong>
                    </div>
                    <div class="col-xs-<?php echo $this->config['extended_value_cols']; ?> col-sm-<?php echo $this->config['extended_value_cols']; ?> col-md-<?php echo $this->config['extended_value_cols']; ?> col-lg-<?php echo $this->config['extended_value_cols']; ?>">
						<?php echo number_format($this->match->crowd, 0, ',', '.'); ?>
                    </div>
                <!-- </div> -->
            </div>

		<?php endif;
	}
	?>

</div>
<br/>
