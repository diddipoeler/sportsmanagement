<?php
/**
 * Native reusable ranking project information partial.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
\defined('_JEXEC') or die;

use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;

// Standalone ranking keeps its template setting. Combined layouts can explicitly
// pass their own menu setting and request a translated section heading.
$projectInfo = $this->project->projectinfo ?? null;
$projectInfoEnabled = $projectInfoEnabled ?? !empty($this->config['show_projectinfo']);
$projectInfoHeading = $projectInfoHeading ?? false;

if (!$projectInfoEnabled || !is_string($projectInfo) || trim($projectInfo) === '') {
    return;
}
?>
<section class="ranking-projectinfo card card-body my-3">
    <?php if ($projectInfoHeading) : ?>
        <h3 class="h5 mb-2"><?= htmlspecialchars(Text::_('COM_SPORTSMANAGEMENT_RANKING_PROJECTINFO'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></h3>
    <?php endif; ?>
    <?= HTMLHelper::_('content.prepare', $projectInfo) ?>
</section>
