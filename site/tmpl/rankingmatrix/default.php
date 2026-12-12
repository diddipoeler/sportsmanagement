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
<div class="<?= $escape($this->divclasscontainer) ?>" id="rankingmatrix" data-jsm-ranking>
    <h1 class="h3"><?= $escape((string) $this->project->name) ?></h1>
    <?php if (!empty($this->config['show_button_download_pdf']) || !empty($this->config['show_button_download_excel']) || !empty($this->config['show_button_download_mediawiki'])) : ?>
        <div class="d-flex flex-wrap gap-2 mb-3 ranking-export-controls">
            <?php if (!empty($this->config['show_button_download_pdf'])) : ?>
                <button type="button" class="btn btn-secondary" data-ranking-export="print">PDF / <?= $escape(Text::_('JGLOBAL_PRINT')) ?></button>
            <?php endif; ?>
            <?php if (!empty($this->config['show_button_download_excel'])) : ?>
                <button type="button" class="btn btn-secondary" data-ranking-export="excel">Excel</button>
            <?php endif; ?>
            <?php if (!empty($this->config['show_button_download_mediawiki'])) : ?>
                <button type="button" class="btn btn-secondary" data-ranking-export="mediawiki">MediaWiki</button>
            <?php endif; ?>
        </div>
    <?php endif; ?>
    <?php foreach ($sections as $section) : ?>
        <section class="mb-4" id="rankingmatrix-<?= $section ?>">
            <?php if ($section === 'ranking') : ?>
                <h2 class="h4"><?= $escape(Text::_('COM_SPORTSMANAGEMENT_RANKING_PAGE_TITLE')) ?></h2>
            <?php endif; ?>
            <?= $this->loadTemplate($section) ?>
        </section>
    <?php endforeach; ?>
</div>
