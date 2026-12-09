<?php
/**
 * SportsManagement ein Programm zur Verwaltung für alle Sportarten
 * @version    5.6.0
 * @package    Sportsmanagement
 * @subpackage matchreport
 * @file       default_result.php
 * @author     diddipoeler, stony, svdoldie und donclumsy (diddipoeler@gmx.de)
 * @copyright  Copyright: © 2013-2023 Fussball in Europa http://fussballineuropa.de/ All rights reserved.
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
defined('_JEXEC') or die('Restricted access');
use Joomla\CMS\Language\Text;
use Joomla\CMS\Component\ComponentHelper;
use Diddipoeler\Component\SportsManagement\Site\Helper\ModalImageHelper;
use Diddipoeler\Component\SportsManagement\Site\Service\MatchPictureResolver;

$escape = static fn ($value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$placeholder = (string) ComponentHelper::getParams('com_sportsmanagement')->get('ph_team', '');

?>
<!-- START: game result -->
<div class="<?php echo $this->divclassrow; ?> " id="matchreport-result">
    <table class="table">
		<?php
		if ($this->config['show_team_logo'])
		{
			?>
            <tr>
                <td class="teamlogo">
					<?php
					// Dynamic object property string
					$pic = (string) ($this->config['show_picture'] ?? 'picture');

					$picture = MatchPictureResolver::choose(JPATH_SITE, $this->team1->{$pic} ?? '', '', $placeholder);

					?>

					<?PHP
					echo ModalImageHelper::render(
						'team2mare' . $this->team1->id,
						$picture,
						$this->team1->name,
						(int) ($this->config['team_picture_height'] ?? 50),
						'',
						$this->modalwidth,
						$this->modalheight,
						(int) ($this->overallconfig['use_jquery_modal'] ?? 0)
					);

					?>

                </td>
                <td>
                </td>
                <td>
                </td>
                <td>
                </td>
                <td class="teamlogo">
					<?php
					$picture = MatchPictureResolver::choose(JPATH_SITE, $this->team2->{$pic} ?? '', '', $placeholder);

					echo ModalImageHelper::render(
						'team2mare' . $this->team2->id,
						$picture,
						$this->team2->name,
						(int) ($this->config['team_picture_height'] ?? 50),
						'',
						$this->modalwidth,
						$this->modalheight,
						(int) ($this->overallconfig['use_jquery_modal'] ?? 0)
					);

					?>


                </td>
            </tr>

			<?php
		} // End team logo
		?>

        <tr>
            <td class="team">
				<?php
				if ($this->config['names'] == "short_name")
				{
					echo $escape($this->team1->short_name ?? $this->team1->name ?? '');
				}


				if ($this->config['names'] == "middle_name")
				{
					echo $escape($this->team1->middle_name ?? $this->team1->name ?? '');
				}


				if ($this->config['names'] == "name")
				{
					echo $escape($this->team1->name ?? $this->team1->name ?? '');
				}
				?>
            </td>
            <td class="resulthome">
				<?php echo $this->showMatchresult(($this->match->alt_decision ?? 0), 1); ?>
            </td>
            <td>
				<?php echo Text::_('COM_SPORTSMANAGEMENT_MATCHREPORT_VS') ?>
            </td>
            <td class="resultaway">
				<?php echo $this->showMatchresult(($this->match->alt_decision ?? 0), 2); ?>
            </td>
            <td class="team">
				<?php
				if ($this->config['names'] == "short_name")
				{
					echo $escape($this->team2->short_name ?? $this->team2->name ?? '');
				}


				if ($this->config['names'] == "middle_name")
				{
					echo $escape($this->team2->middle_name ?? $this->team2->name ?? '');
				}


				if ($this->config['names'] == "name")
				{
					echo $escape($this->team2->name ?? $this->team2->name ?? '');
				}
				?>
            </td>
        </tr>
		<?php
		if ($this->config['show_period_result'])
		{
			if ($this->showLegresult())
			{
				?>
                <tr>
                    <td>
                    </td>
                    <td class="legshome">
						<?php echo $this->showLegresult(1); ?>
                    </td>
                    <td>
						<?php echo Text::_('COM_SPORTSMANAGEMENT_MATCHREPORT_VS') ?>
                    </td>
                    <td class="legsaway">
						<?php echo $this->showLegresult(2); ?>
                    </td>
                    <td>
                    </td>
                </tr>
				<?php
			}
		}

		/**
		 * legs anzeigen
		 */
		if ($this->match->team1_legs)
		{
			?>
            <tr>
                <td>
                </td>
                <td class="legshome">
					<?php echo $this->match->team1_legs; ?>
                </td>
                <td>
					<?php echo Text::_('COM_SPORTSMANAGEMENT_MATCHREPORT_VS') ?>
                </td>
                <td class="legsaway">
					<?php echo $this->match->team2_legs; ?>
                </td>
                <td>
                </td>
            </tr>
			<?php
		}

		/**
		 * details anzeigen
		 */
		if ($this->match->match_result_detail)
		{
			?>
            <tr>
                <td colspan="5" class="match_result_detail">
					<?php echo $this->match->match_result_detail; ?>
                </td>
            </tr>
			<?php
		}
		?>

    </table>

	<?php
	if ($this->match->cancel > 0)
	{
		?>
        <table class="table">
            <tr>
                <td class="result">
					<?php echo $escape($this->match->cancel_reason ?? ''); ?>
                </td>
            </tr>
        </table>
		<?php
	}
	else
	{
		?>
        <table class="table">


			<?php

			if ($this->config['show_overtime_result'])
			{
				if ($this->showOvertimeResult())
				{
					?>
                    <tr>
                        <td class="legs" colspan="2">
							<?php echo Text::_('COM_SPORTSMANAGEMENT_MATCHREPORT_OVERTIME');
							echo " " . $this->showOvertimeresult(); ?>
                        </td>
                    </tr>
					<?php
				}
			}

			if ($this->config['show_shotout_result'])
			{
				if ($this->showShotoutResult())
				{
					?>
                    <tr>
                        <td class="legs" colspan="2">
							<?php echo Text::_('COM_SPORTSMANAGEMENT_MATCHREPORT_SHOOTOUT');
							echo " " . $this->showShotoutResult(); ?>
                        </td>
                    </tr>
					<?php
				}
			}

			?>
        </table>
		<?php
	}

	if ($this->config['show_timeline'] && $this->config['show_timeline_under_results'])
	{
		if ( $this->config['show_which_timeline'] )
		{
		echo $this->loadTemplate('timeline_graph');
		}
		else
		{
		echo $this->loadTemplate('timeline');
		}
	}
	?>

    <!-- START of decision info -->
	<?php
	if ($this->match->decision_info != '')
	{
		?>
        <table class="table">
            <tr>
                <td>
                    <i><?php echo $escape($this->match->decision_info ?? ''); ?></i>
                </td>
            </tr>
        </table>

		<?php
	}
	?>
    <!-- END of decision info -->
</div>
<!-- END: game result -->
