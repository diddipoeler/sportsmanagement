<?php
/**
 * Native Joomla 5/6 clubs list table partial.
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
\defined('_JEXEC') or die;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Uri\Uri;

// Prefer the smallest existing local crest; never display a standard placeholder.
$clubLogo = static function (object $club): string {
    $root = realpath(JPATH_ROOT);
    if ($root === false) {
        return '';
    }
    foreach (['logo_small', 'logo_middle', 'logo_big'] as $field) {
        $path = ltrim(trim((string) ($club->$field ?? '')), '/');
        if ($path === '' || stripos($path, 'placeholder') !== false
            || !preg_match('~^[^:\\\\?#\x00-\x1f]+\.(?:png|jpe?g|gif|webp|svg|avif|ico)$~iD', $path)) {
            continue;
        }
        $file = realpath($root . DIRECTORY_SEPARATOR . $path);
        if ($file !== false && str_starts_with($file, $root . DIRECTORY_SEPARATOR) && is_file($file)) {
            return Uri::root() . implode('/', array_map('rawurlencode', explode('/', $path)));
        }
    }
    return '';
};
?>
<div class="table-responsive">
                    <table class="table table-striped table-hover mb-0">
                        <thead>
                            <tr>
                                <th class="w-1 text-center"><?php echo HTMLHelper::_('grid.checkall'); ?></th>
                                <th><?php echo Text::_('JGLOBAL_TITLE'); ?></th>
                                <th><?php echo Text::_('COM_SPORTSMANAGEMENT_ADMIN_CLUB_COUNTRY'); ?></th>
                                <th><?php echo Text::_('JGLOBAL_FIELD_LOCATION_LABEL'); ?></th>
                                <th><?php echo Text::_('JSTATUS'); ?></th>
                                <th><?php echo Text::_('JGLOBAL_FIELD_ID_LABEL'); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php if (!$this->items) : ?>
                            <tr><td colspan="6" class="text-center py-4"><?php echo Text::_('JGLOBAL_NO_MATCHING_RESULTS'); ?></td></tr>
                        <?php else : ?>
                            <?php foreach ($this->items as $i => $item) : ?>
                                <tr>
                                    <td class="text-center"><?php echo HTMLHelper::_('grid.id', $i, (int) $item->id); ?></td>
                                    <td>
                                        <?php $logoUrl = $clubLogo($item); ?>
                                        <div class="d-flex align-items-center gap-2">
                                            <?php if ($logoUrl !== '') : ?>
                                                <img src="<?php echo htmlspecialchars($logoUrl, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?>"
                                                     alt="<?php echo htmlspecialchars(Text::_('COM_SPORTSMANAGEMENT_ADMIN_CLUBS_CREST'), ENT_QUOTES, 'UTF-8'); ?>"
                                                     width="32" height="32" loading="lazy" decoding="async" style="object-fit: contain;">
                                            <?php else : ?>
                                                <span class="text-muted small" title="<?php echo htmlspecialchars(Text::_('COM_SPORTSMANAGEMENT_ADMIN_CLUBS_NO_CREST'), ENT_QUOTES, 'UTF-8'); ?>">
                                                    <span class="icon-image" aria-hidden="true"></span>
                                                    <?php echo Text::_('COM_SPORTSMANAGEMENT_ADMIN_CLUBS_NO_CREST'); ?>
                                                </span>
                                            <?php endif; ?>
                                            <a href="<?php echo Route::_('index.php?option=com_sportsmanagement&task=club.edit&id=' . (int) $item->id); ?>">
                                                <?php echo htmlspecialchars((string) $item->name, ENT_QUOTES, 'UTF-8'); ?>
                                            </a>
                                        </div>
                                        <?php if (!empty($item->unique_id)) : ?>
                                            <div class="small text-muted"><?php echo htmlspecialchars((string) $item->unique_id, ENT_QUOTES, 'UTF-8'); ?></div>
                                        <?php endif; ?>
                                        <?php $clubTeams = $this->teamsByClub[(int) $item->id] ?? []; ?>
                                        <?php if ($clubTeams) : ?>
                                            <div class="mt-2">
                                                <select class="form-select form-select-sm"
                                                        id="club-teams-<?php echo (int) $item->id; ?>"
                                                        aria-label="<?php echo htmlspecialchars(Text::_('COM_SPORTSMANAGEMENT_ADMIN_TEAMS_TITLE') . ': ' . (string) $item->name, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?>">
                                                    <option value=""><?php echo htmlspecialchars(Text::_('COM_SPORTSMANAGEMENT_ADMIN_TEAMS_TITLE'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?> (<?php echo count($clubTeams); ?>)</option>
                                                    <?php foreach ($clubTeams as $team) : ?>
                                                        <option value="<?php echo (int) $team->id; ?>"><?php echo htmlspecialchars((string) $team->name, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?> (ID: <?php echo (int) $team->id; ?>)</option>
                                                    <?php endforeach; ?>
                                                </select>
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                    <td><?php echo ($this->countryPresentation[strtoupper(trim((string) ($item->country ?? '')))] ?? htmlspecialchars((string) ($item->country ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')); ?></td>
                                    <td><?php echo htmlspecialchars(trim((string) $item->zipcode . ' ' . (string) $item->location), ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td>
                                        <?php if ((int) $item->published === 1) : ?>
                                            <span class="badge bg-success"><?php echo Text::_('JPUBLISHED'); ?></span>
                                        <?php else : ?>
                                            <span class="badge bg-secondary"><?php echo Text::_('JUNPUBLISHED'); ?></span>
                                        <?php endif; ?>
                                    </td>
                                    <td><?php echo (int) $item->id; ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                        </tbody>
                    </table>
                </div>
