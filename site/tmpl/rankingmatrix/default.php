<?php
/**
 * Native combined ranking and matrix layout.
 * @version 5.6.0
 * @author SportsManagement contributors
 * @copyright Copyright (C) SportsManagement contributors
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */
\defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;

if (!$this->project) {
    return;
}
$escape = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$sections = (int) $this->params->get('what_to_show_first', 0) === 1 ? ['matrix', 'ranking'] : ['ranking', 'matrix'];
?>
<div class="<?= $escape($this->divclasscontainer) ?>" id="rankingmatrix">
    <h1 class="h3"><?= $escape((string) $this->project->name) ?></h1>
    <?php foreach ($sections as $section) : ?>
        <section class="mb-4" id="rankingmatrix-<?= $section ?>">
            <?php if ($section === 'ranking') : ?>
                <h2 class="h4"><?= $escape(Text::_('COM_SPORTSMANAGEMENT_RANKING_PAGE_TITLE')) ?></h2>
            <?php endif; ?>
            <?= $this->loadTemplate($section) ?>
        </section>
    <?php endforeach; ?>
</div>
