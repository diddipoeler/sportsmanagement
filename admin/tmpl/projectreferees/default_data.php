<?php
/**
 * Native Joomla 5/6 project referees data layout.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
defined('_JEXEC') or die('Restricted access');

use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Session\Session;
use Joomla\CMS\Uri\Uri;
use Joomla\CMS\Component\ComponentHelper;

$escape = static fn ($value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$placeholder = (string) ComponentHelper::getParams('com_sportsmanagement')->get('ph_player', '');

$this->saveOrder = $this->sortColumn === 'pref.ordering';
$saveOrderingUrl = '';

if ($this->saveOrder && !empty($this->items) && $this->user->authorise('core.edit.state', 'com_sportsmanagement')) {
    $saveOrderingUrl = 'index.php?option=com_sportsmanagement&task=' . $this->view
        . '.saveOrderAjax&tmpl=component&' . Session::getFormToken() . '=1';
    HTMLHelper::_('draggablelist.draggable');
}
?>
<legend>
    <?php echo Text::sprintf('COM_SPORTSMANAGEMENT_ADMIN_PREF_TITLE2', '<i>' . htmlspecialchars((string) ($this->project->name ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</i>'); ?>
</legend>

<div class="table-responsive" id="editcell">
    <table class="<?php echo $this->table_data_class; ?>" id="<?php echo $this->view; ?>list">
        <thead>
        <tr>
            <th width="5"><?php echo Text::_('COM_SPORTSMANAGEMENT_GLOBAL_NUM'); ?></th>
            <th width="20"><?php echo HTMLHelper::_('grid.checkall'); ?></th>
            <th width="20">&nbsp;</th>
            <th><?php echo HTMLHelper::_('grid.sort', 'COM_SPORTSMANAGEMENT_ADMIN_PREF_NAME', 'p.lastname', $this->sortDirection, $this->sortColumn); ?></th>
            <th width="20"><?php echo Text::_('COM_SPORTSMANAGEMENT_ADMIN_PREF_PID'); ?></th>
            <th><?php echo Text::_('COM_SPORTSMANAGEMENT_ADMIN_PREF_IMAGE'); ?></th>
            <th><?php echo HTMLHelper::_('grid.sort', Text::_('COM_SPORTSMANAGEMENT_ADMIN_PREF_POS'), 'pref.project_position_id', $this->sortDirection, $this->sortColumn); ?></th>
            <th><?php echo HTMLHelper::_('grid.sort', 'JSTATUS', 'pref.published', $this->sortDirection, $this->sortColumn); ?></th>
            <th width="10%">
                <?php
                echo HTMLHelper::_('grid.sort', Text::_('JGRID_HEADING_ORDERING'), 'pref.ordering', $this->sortDirection, $this->sortColumn);
                if ($this->saveOrder && $this->user->authorise('core.edit.state', 'com_sportsmanagement')) {
                    echo '<button type="button" class="btn btn-sm btn-secondary" onclick="Joomla.submitbutton(\'projectreferees.saveorder\')">'
                        . $escape(Text::_('JSAVE')) . '</button>';
                }
                ?>
            </th>
            <th width="5%"><?php echo HTMLHelper::_('grid.sort', 'JGRID_HEADING_ID', 'p.id', $this->sortDirection, $this->sortColumn); ?></th>
        </tr>
        </thead>
        <tfoot>
        <tr>
            <td colspan="7"><?php echo $this->pagination->getListFooter(); ?></td>
            <td colspan="3"><?php echo $this->pagination->getResultsCounter(); ?></td>
        </tr>
        </tfoot>
        <tbody<?php if ($saveOrderingUrl !== '') : ?> class="js-draggable" data-url="<?php echo $saveOrderingUrl; ?>" data-direction="<?php echo strtolower($this->sortDirection); ?>"<?php endif; ?>>
        <?php foreach ($this->items as $this->count_i => $this->item) : ?>
            <?php
            $this->dragable_group = 'data-dragable-group="none"';
            $link = Route::_(
                'index.php?option=com_sportsmanagement&task=projectreferee.edit&id=' . (int) $this->item->id
                . '&pid=' . (int) $this->item->project_id
                . '&person_id=' . (int) $this->item->person_id
            );
            $canEdit = $this->user->authorise('core.edit', 'com_sportsmanagement');
            $userId = (int) $this->user->get('id');
            $canCheckin = $this->user->authorise('core.manage', 'com_checkin')
                || (int) $this->item->checked_out === $userId
                || (int) $this->item->checked_out === 0;
            $canChange = $this->user->authorise(
                'core.edit.state',
                'com_sportsmanagement.projectreferee.' . (int) $this->item->id
            ) && $canCheckin;
            $inputappend = '';
            ?>
            <tr class="row<?php echo $this->count_i % 2; ?>" <?php echo $this->dragable_group; ?>>
                <td class="center"><?php echo $this->pagination->getRowOffset($this->count_i); ?></td>
                <td class="center"><?php echo HTMLHelper::_('grid.id', $this->count_i, $this->item->id); ?></td>
                <td class="center">
                    <?php if ($this->item->checked_out) : ?>
                        <?php echo HTMLHelper::_('jgrid.checkedout', $this->count_i, $userId, $this->item->checked_out_time, 'projectreferees.', $canCheckin); ?>
                    <?php endif; ?>
                    <?php if ($canEdit && $canCheckin) : ?>
                        <a href="<?php echo $link; ?>">
                            <?php
                            $imageTitle = Text::_('COM_SPORTSMANAGEMENT_ADMIN_PREF_EDIT_DETAILS');
                            $imageAttributes = ['title' => $imageTitle];
                            echo HTMLHelper::_(
                                'image',
                                'administrator/components/com_sportsmanagement/assets/images/edit.png',
                                $imageTitle,
                                $imageAttributes
                            );
                            ?>
                        </a>
                    <?php endif; ?>
                </td>
                <td>
                    <?php echo $escape(trim((string) ($this->item->lastname ?? '') . ', ' . (string) ($this->item->firstname ?? ''), ', ')); ?>
                    <?php if (!empty($this->item->country)) : ?>
                        <?php $countryCode = strtoupper(trim((string) $this->item->country)); ?>
                        <div class="small text-muted"><?php echo $this->countryPresentation[$countryCode]
                            ?? htmlspecialchars((string) $this->item->country, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?></div>
                    <?php endif; ?>
                </td>
                <td class="center"><?php echo (int) $this->item->person_id; ?></td>
                <td class="center">
                    <?php
                    if (empty($this->item->picture)) {
                        $imageTitle = Text::_('COM_SPORTSMANAGEMENT_ADMIN_PREF_NO_IMAGE');
                        echo HTMLHelper::_(
                            'image',
                            'administrator/components/com_sportsmanagement/assets/images/delete.png',
                            $imageTitle,
                            ['title' => $imageTitle]
                        );
                    } elseif ($this->item->picture === $placeholder) {
                        $imageTitle = Text::_('COM_SPORTSMANAGEMENT_ADMIN_PREF_DEFAULT_IMAGE');
                        echo HTMLHelper::_(
                            'image',
                            'administrator/components/com_sportsmanagement/assets/images/information.png',
                            $imageTitle,
                            ['title' => $imageTitle]
                        );
                    } else {
                        $playerName = trim((string) ($this->item->firstname ?? '') . ' ' . (string) ($this->item->lastname ?? ''));
                        $picture = (string) $this->item->picture;
                        $parts = parse_url($picture);
                        $valid = $parts !== false && !preg_match('/[\x00-\x20\x7f]/', $picture) && !str_contains($picture, chr(92));
                        if ($valid && isset($parts['scheme'])) {
                            $valid = in_array(strtolower($parts['scheme']), ['http', 'https'], true)
                                && !empty($parts['host']) && !isset($parts['user']) && !isset($parts['pass']);
                        } elseif ($valid) {
                            $valid = !str_starts_with($picture, '/') && !preg_match('~(?:^|/)\.\.(?:/|$)~', rawurldecode($picture))
                                && !isset($parts['query']) && !isset($parts['fragment']);
                            $picture = Uri::root() . $picture;
                        }
                        if ($valid) {
                            $modalId = 'jsm-referee-picture-' . (int) $this->item->id;
                            echo '<button type="button" class="btn btn-link p-0" data-bs-toggle="modal" data-bs-target="#' . $modalId . '">'
                                . '<img src="' . $escape($picture) . '" height="20" alt="' . $escape($playerName) . '"></button>';
                            echo HTMLHelper::_('bootstrap.renderModal', $modalId, ['title' => $escape($playerName)],
                                '<img class="img-fluid" src="' . $escape($picture) . '" alt="' . $escape($playerName) . '">');
                        }
                    }
                    ?>
                </td>
                <td class="center">
                    <?php
                    $selectedValue = (int) $this->item->project_position_id;
                    $append = $selectedValue === 0 ? ' style="background-color:#FFCCCC"' : '';

                    if ($append !== '') :
                    ?>
                        <script>document.getElementById('cb<?php echo $this->count_i; ?>').checked = true;</script>
                    <?php endif; ?>
                    <?php
                    echo HTMLHelper::_(
                        'select.genericlist',
                        $this->lists['project_position_id'],
                        'project_position_id' . (int) $this->item->id,
                        $inputappend . 'class="inputbox" size="1" onchange="document.getElementById(\'cb' . $this->count_i . '\').checked=true"' . $append,
                        'value',
                        'text',
                        $selectedValue
                    );
                    ?>
                </td>
                <td class="center">
                    <div class="btn-group">
                        <?php echo HTMLHelper::_('jgrid.published', $this->item->published, $this->count_i, 'projectreferees.', $canChange, 'cb'); ?>
                        <?php
                        if ($canChange) {
                            HTMLHelper::_('actionsdropdown.' . ((int) $this->item->published === 2 ? 'un' : '') . 'archive', 'cb' . $this->count_i, 'projectreferees');
                            HTMLHelper::_('actionsdropdown.' . ((int) $this->item->published === -2 ? 'un' : '') . 'trash', 'cb' . $this->count_i, 'projectreferees');
                            echo HTMLHelper::_('actionsdropdown.render', $this->escape($this->item->lastname));
                        }
                        ?>
                    </div>
                </td>
                <td class="order">
                    <input type="text" name="order[]" class="form-control form-control-sm text-center"
                        value="<?php echo (int) $this->item->ordering; ?>"
                        <?php echo $this->saveOrder && $canChange ? '' : 'disabled'; ?>>
                </td>
                <td class="center"><?php echo (int) $this->item->id; ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
