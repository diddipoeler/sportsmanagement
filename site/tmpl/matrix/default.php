<?php
/**
 * Native Joomla 5/6 site results matrix, without legacy global factories.
 *
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) 2026 SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Site\Helper\IconHelper;
use Joomla\CMS\Language\Text;

if (!$this->project) {
    return;
}

$escapeMatrix = static fn (string $value): string =>
    htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

$matrixConfig = $this->matrixConfig ?? $this->config;
$projectName = $this->project->name ?? '';
$projectName = is_string($projectName) ? $projectName : '';
?>
<section class="<?= $escapeMatrix((string) $this->divclasscontainer) ?>" id="matrix" data-jsm-ranking data-export-filename="matrix">
    <?php if (!array_key_exists('show_sectionheader', $matrixConfig) || !empty($matrixConfig['show_sectionheader'])) : ?>
    <h2 class="h4"><?= IconHelper::label('matrix', Text::_('COM_SPORTSMANAGEMENT_MATRIX_PAGE_TITLE')) ?></h2>
    <?php if ($projectName !== '') : ?>
        <p class="text-muted"><?= $escapeMatrix($projectName) ?></p>
    <?php endif; ?>

    <?php endif; ?>

    <?php if ((!array_key_exists('show_matrix', $matrixConfig) || !empty($matrixConfig['show_matrix']))
        && $this->teams !== []) : ?>
        <div class="d-flex flex-wrap gap-2 mb-3 ranking-export-controls d-print-none">
            <?php foreach ([
                'pdf' => ['print', 'PDF'],
                'excel' => ['excel', 'Excel'],
                'mediawiki' => ['mediawiki', 'MediaWiki'],
            ] as $format => [$action, $label]) : ?>
                <?php if (!empty($matrixConfig['show_button_download_' . $format])) : ?>
                    <button type="button" class="btn btn-secondary" data-ranking-export="<?= $escapeMatrix($action) ?>">
                        <?= IconHelper::label($action, $label) ?>
                    </button>
                <?php endif; ?>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <?php
    $matrixMirror = !empty($matrixConfig['show_matrix_russia']) && !($this->divisionid === 0 && count($this->divisions) > 1);
    require __DIR__ . '/default_matrix.php';
    ?>

    <?php if (!empty($matrixConfig['show_help'])) : ?>
        <?php require __DIR__ . '/default_hint.php'; ?>
    <?php endif; ?>
</section>
