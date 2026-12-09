<?php
/**
 * SportsManagement Joomla 5/6 file metadata.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

/**
 * Shared Joomla 5/6 Bootstrap 5 tab layout.
 */
\defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;

$view = (string) ($this->view ?? '');
$input = $this->input ?? $this->jinput ?? null;
if (is_object($input) && is_callable([$input, 'getCmd'])) {
    $view = $input->getCmd('view', $view);
}
$output = (array) ($this->output ?? []);
$tabs = [];

foreach ($output as $key => $templateData) {
    if ($view === 'player' && is_array($templateData)) {
        $template = $templateData['template'] ?? '';
        $label = $templateData['text'] ?? $key;
        if (!is_string($template) || (!is_string($label) && !is_int($label))) {
            continue;
        }
        $text = (string) $label;
    } elseif (is_string($templateData)) {
        $template = $templateData;
        $text = (string) $key;
    } else {
        continue;
    }

    if (!preg_match('/^[a-zA-Z0-9_]+$/D', $template)) {
        continue;
    }

    $tabs[] = [
        'template' => $template,
        'text' => $text,
        'id' => 'jsm-tab-' . substr(sha1($text . '|' . $template), 0, 12),
    ];
}
?>
<div class="<?php echo htmlspecialchars((string) ($this->divclassrow ?? 'row'), ENT_QUOTES, 'UTF-8'); ?>" id="show_tabs">
    <?php if ($tabs) : ?>
        <ul class="nav nav-tabs" id="jsm-view-tabs" role="tablist">
            <?php foreach ($tabs as $index => $tab) : ?>
                <li class="nav-item" role="presentation">
                    <button class="nav-link<?php echo $index === 0 ? ' active' : ''; ?>"
                            id="<?php echo htmlspecialchars($tab['id'], ENT_QUOTES, 'UTF-8'); ?>-tab"
                            data-bs-toggle="tab"
                            data-bs-target="#<?php echo htmlspecialchars($tab['id'], ENT_QUOTES, 'UTF-8'); ?>"
                            type="button"
                            role="tab"
                            aria-controls="<?php echo htmlspecialchars($tab['id'], ENT_QUOTES, 'UTF-8'); ?>"
                            aria-selected="<?php echo $index === 0 ? 'true' : 'false'; ?>">
                        <?php echo htmlspecialchars(Text::_($tab['text']), ENT_QUOTES, 'UTF-8'); ?>
                    </button>
                </li>
            <?php endforeach; ?>
        </ul>

        <div class="tab-content" id="jsm-view-tab-content">
            <?php foreach ($tabs as $index => $tab) : ?>
                <div class="tab-pane fade<?php echo $index === 0 ? ' show active' : ''; ?>"
                     id="<?php echo htmlspecialchars($tab['id'], ENT_QUOTES, 'UTF-8'); ?>"
                     role="tabpanel"
                     aria-labelledby="<?php echo htmlspecialchars($tab['id'], ENT_QUOTES, 'UTF-8'); ?>-tab"
                     tabindex="0">
                    <div class="<?php echo htmlspecialchars((string) ($this->divclasscontainer ?? 'container-fluid'), ENT_QUOTES, 'UTF-8'); ?>">
                        <div class="<?php echo htmlspecialchars((string) ($this->divclassrow ?? 'row'), ENT_QUOTES, 'UTF-8'); ?>">
                            <?php echo $this->loadTemplate($tab['template']); ?>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>
