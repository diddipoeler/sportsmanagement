<?php
/**
 * SportsManagement Joomla 5/6 file metadata.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

/** Joomla 5/6 individual-sport pairing generator. */
defined('_JEXEC') or die('Restricted access');

use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Uri\Uri;

// This layout is rendered directly rather than as a child of default.php.
$this->getDocument()->getWebAssetManager()->registerAndUseScript(
    'com_sportsmanagement.individualsport-admin',
    Uri::root(true) . '/administrator/components/com_sportsmanagement/assets/js/individualsport-admin.js',
    [], ['defer' => true], ['core']
);

$homeById = [];
foreach ($this->homeplayers as $player) {
    $homeById[(int) $player->season_team_person_id] = $player;
}

$awayById = [];
foreach ($this->awayplayers as $player) {
    $awayById[(int) $player->season_team_person_id] = $player;
}
?>
<?php if ($this->debug) : ?>
    <details>
        <summary>Individual match generator debug</summary>
        <pre><?php echo htmlspecialchars(print_r([
            'homeplayers' => $this->homeplayers,
            'awayplayers' => $this->awayplayers,
            'show_matches' => $this->show_matches,
        ], true), ENT_QUOTES, 'UTF-8'); ?></pre>
    </details>
<?php endif; ?>

<div class="table-responsive" id="editcell">
    <form action="<?php echo htmlspecialchars($this->request_url, ENT_QUOTES, 'UTF-8'); ?>" method="post" name="adminForm" id="adminForm">
        <fieldset>
            <div class="fltlft">
                <button type="button" class="btn btn-success" data-jsm-action="submit-task" data-task="jlextindividualsportes.generatematchsingles" <?php echo $this->canSetup ? '' : 'disabled'; ?>>
                    <?php echo Text::_('JAPPLY'); ?>
                </button>
            </div>
        </fieldset>

        <table class="table">
            <tbody>
                <?php foreach ($this->show_matches as $item) : ?>
                    <?php
                    $homeId = (int) $item->teamplayer1_id;
                    $awayId = (int) $item->teamplayer2_id;
                    $home = $homeById[$homeId] ?? null;
                    $away = $awayById[$awayId] ?? null;
                    if (!$home || !$away || $homeId <= 0 || $awayId <= 0 || $homeId === $awayId) {
                        continue;
                    }
                    $matchType = ($item->teamplayer1_position === 'Double' || $item->teamplayer2_position === 'Double') ? 'DOUBLE' : 'SINGLE';
                    ?>
                    <tr>
                        <td>
                            <input type="hidden" name="match_type[]" value="<?php echo $matchType; ?>">
                            <?php echo $this->escape($item->teamplayer1_position); ?>
                        </td>
                        <td><?php echo $this->escape($item->teamplayer2_position); ?></td>
                        <?php if ($home) : ?>
                            <td>
                                <input type="hidden" name="teamplayer1_id[]" value="<?php echo $homeId; ?>">
                                <?php echo $this->escape($home->lastname); ?>
                            </td>
                            <td><?php echo $this->escape($home->firstname); ?></td>
                        <?php endif; ?>
                        <?php if ($away) : ?>
                            <td>
                                <input type="hidden" name="teamplayer2_id[]" value="<?php echo $awayId; ?>">
                                <?php echo $this->escape($away->lastname); ?>
                            </td>
                            <td><?php echo $this->escape($away->firstname); ?></td>
                        <?php endif; ?>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>

        <input type="hidden" name="project_id" value="<?php echo $this->pid; ?>">
        <input type="hidden" name="cfg_which_database" value="<?php echo $this->databaseSelector; ?>">
        <input type="hidden" name="match_id" value="<?php echo $this->id; ?>">
        <input type="hidden" name="projectteam1_id" value="<?php echo $this->projectteam1_id; ?>">
        <input type="hidden" name="projectteam2_id" value="<?php echo $this->projectteam2_id; ?>">
        <input type="hidden" name="round_id" value="<?php echo $this->rid; ?>">
        <input type="hidden" name="task" value="" id="task">
        <?php echo HTMLHelper::_('form.token') . "\n"; ?>
    </form>
</div>
