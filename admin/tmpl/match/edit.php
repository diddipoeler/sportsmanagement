<?php
/**
 * Native Joomla 5/6 administrator layout for editing a match.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
\defined('_JEXEC') or die;

use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;

HTMLHelper::_('behavior.formvalidator');
HTMLHelper::_('behavior.keepalive');

require __DIR__ . '/edit_context.php';

$modalTask = $this->tmpl === 'component' ? 'match.cancelmodal' : 'match.cancel';
?>
<form
    action="<?php echo Route::_($action); ?>"
    method="post"
    name="adminForm"
    id="match-form"
    class="form-validate"
    data-match-edit-form
>
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
        <h2 class="h4 mb-0">
            <?php echo Text::sprintf(
                'COM_SPORTSMANAGEMENT_ADMIN_MATCH_F_TITLE',
                $escape($this->match->hometeam ?? ''),
                $escape($this->match->awayteam ?? '')
            ); ?>
        </h2>
        <div class="btn-group" role="group">
            <button type="button" class="btn btn-success" data-match-submit-task="match.apply">
                <?php echo Text::_('JAPPLY'); ?>
            </button>
            <button type="button" class="btn btn-primary" data-match-submit-task="match.save">
                <?php echo Text::_('JSAVE'); ?>
            </button>
            <button type="button" class="btn btn-secondary" data-match-submit-task="<?php echo $escape($modalTask); ?>">
                <?php echo Text::_('JCANCEL'); ?>
            </button>
        </div>
    </div>

    <?php echo HTMLHelper::_('uitab.startTabSet', 'jsm-match-tabs', [
        'active' => 'jsm-match-preview',
        'recall' => true,
        'breakpoint' => 768,
    ]); ?>

    <?php echo HTMLHelper::_('uitab.addTab', 'jsm-match-tabs', 'jsm-match-preview', Text::_('COM_SPORTSMANAGEMENT_TABS_MATCHPREVIEW')); ?>
    <?php require __DIR__ . '/edit_matchpreview.php'; ?>
    <?php echo HTMLHelper::_('uitab.endTab'); ?>

    <?php echo HTMLHelper::_('uitab.addTab', 'jsm-match-tabs', 'jsm-match-details', Text::_('COM_SPORTSMANAGEMENT_TABS_MATCHDETAILS')); ?>
    <?php require __DIR__ . '/edit_matchdetails.php'; ?>
    <?php require __DIR__ . '/edit_altdecision.php'; ?>
    <?php echo HTMLHelper::_('uitab.endTab'); ?>

    <?php echo HTMLHelper::_('uitab.addTab', 'jsm-match-tabs', 'jsm-match-score', Text::_('COM_SPORTSMANAGEMENT_TABS_SCOREDETAILS')); ?>
    <?php require __DIR__ . '/edit_scoredetails.php'; ?>
    <?php echo HTMLHelper::_('uitab.endTab'); ?>

    <?php echo HTMLHelper::_('uitab.addTab', 'jsm-match-tabs', 'jsm-match-report', Text::_('COM_SPORTSMANAGEMENT_TABS_MATCHREPORT')); ?>
    <?php require __DIR__ . '/edit_matchreport.php'; ?>
    <?php echo HTMLHelper::_('uitab.endTab'); ?>

    <?php echo HTMLHelper::_('uitab.addTab', 'jsm-match-tabs', 'jsm-match-relation', Text::_('COM_SPORTSMANAGEMENT_TABS_MATCHRELATION')); ?>
    <?php require __DIR__ . '/edit_matchrelation.php'; ?>
    <?php echo HTMLHelper::_('uitab.endTab'); ?>

    <?php echo HTMLHelper::_('uitab.addTab', 'jsm-match-tabs', 'jsm-match-extended', Text::_('COM_SPORTSMANAGEMENT_TABS_EXTENDED')); ?>
    <?php require __DIR__ . '/edit_extended.php'; ?>
    <?php echo HTMLHelper::_('uitab.endTab'); ?>

    <?php echo HTMLHelper::_('uitab.endTabSet'); ?>

    <?php echo $this->form->getInput('id'); ?>
    <?php echo $this->form->getInput('checked_out'); ?>
    <?php echo $this->form->getInput('checked_out_time'); ?>
    <input type="hidden" name="task" value="">
    <?php echo HTMLHelper::_('form.token'); ?>
</form>

<script>
document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('form[data-match-edit-form]').forEach((form) => {
        form.querySelectorAll('[data-match-submit-task]').forEach((button) => {
            button.addEventListener('click', () => {
                const task = button.dataset.matchSubmitTask || '';

                if (task && window.Joomla && typeof window.Joomla.submitform === 'function') {
                    window.Joomla.submitform(task, form);
                }
            });
        });
    });
});
</script>
