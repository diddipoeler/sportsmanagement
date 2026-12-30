<?php
/**
 * Native Joomla 5/6 teams tree layout.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
defined('_JEXEC') or die('Restricted access');

use Diddipoeler\Component\SportsManagement\Site\Helper\IconHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\HTML\HTMLHelper;

?>
<div class="<?php echo $this->divclasscontainer; ?>" id="teamstree">
	<?php
	if ($this->familyteamstree)
	{
		$class_collapse = 'collapse show';
	}
	else
	{
		$class_collapse = 'collapse';
	}

	foreach ($this->familyteamstree as $rowclub => $rowvalue)
	{
		?>
        <a href="#fusion<?php echo $rowclub; ?>" class="btn btn-outline-primary w-100" data-bs-toggle="collapse" aria-expanded="<?php echo $class_collapse === 'collapse show' ? 'true' : 'false'; ?>" aria-controls="fusion<?php echo (int) $rowclub; ?>">
            <strong>
                <?php echo IconHelper::icon('club'); ?>
				<?php echo Text::_($this->familyclub[$rowclub]->name); ?>
            </strong>
        </a>
        <div id="fusion<?php echo $rowclub; ?>" class="<?PHP echo $class_collapse; ?>">
            <div class="tree">

                <ul>
                    <li>
						<?php
						if (!$this->config['show_bootstrap_tree'])
						{
							?>
                            <span><?php echo IconHelper::icon('folder'); ?> aktueller Verein</span>
							<?php
						}
						$color = array_key_exists($rowclub, $this->findclub) ? 'lawngreen' : '';
						?>
                        <span style="background-color:<?php echo $color; ?>;">
                                <a href="<?php echo $this->familyclub[$rowclub]->clublink; ?>"><?PHP echo HTMLHelper::image($this->familyclub[$rowclub]->logo_big, $this->familyclub[$rowclub]->club_name, array('width' => '30')) . ' ' . $this->familyclub[$rowclub]->club_name; ?></a>
                                </span>
						<?php
						echo $rowvalue;
						?>
                    </li>
                </ul>
            </div>
        </div>
		<?php
	}
	?>
</div>
