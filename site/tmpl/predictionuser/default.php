<?php
/**
 * Native read-only prediction member profile.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
\defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;
use Diddipoeler\Component\SportsManagement\Site\Helper\SiteRouteHelper;

$escape = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
<section class="<?= $escape($this->divclasscontainer) ?>" id="defaultpredictionuser">
    <h2><?= $escape($this->headertitle) ?></h2>
    <?php if ($this->canViewProfile) : ?>
        <?= $this->loadTemplate('info') ?>
        <?php if (!empty($this->config['show_flash_statistic_points'])) : ?>
            <?= $this->loadTemplate('pointsflashchart') ?>
        <?php endif; ?>
        <?php if (!empty($this->config['show_flash_statistic_ranks'])) : ?>
            <?= $this->loadTemplate('rankflashchart') ?>
        <?php endif; ?>
        <?php if ($this->showediticon) : ?>
            <a class="btn btn-outline-primary" href="<?= $escape(SiteRouteHelper::view('predictionuser', [
                'prediction_id' => $this->predictionGameID,
                'uid' => $this->memberID,
                'pj' => $this->projectID,
                'r' => $this->roundID,
                'cfg_which_database' => $this->databaseSelector,
                'layout' => 'edit',
            ])) ?>"><?= $escape(Text::_('JACTION_EDIT')) ?></a>
        <?php endif; ?>
    <?php else : ?>
        <p class="alert alert-info"><?= $escape(Text::_('COM_SPORTSMANAGEMENT_PRED_USERS_MEMBER_NO_PROFILE_SHOW')) ?></p>
    <?php endif; ?>
</section>
