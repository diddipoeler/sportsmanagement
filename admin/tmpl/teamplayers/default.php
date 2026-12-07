<?php
/**
 * SportsManagement Joomla 5/6 file metadata.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

\defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Layout\LayoutHelper;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Uri\Uri;

$listOrder = (string) $this->state->get('list.ordering', 'ppl.lastname');
$listDirn = (string) $this->state->get('list.direction', 'ASC');
$queryContext = http_build_query(array_filter(
    $this->contextParams,
    static fn ($value): bool => (int) $value !== 0
));
$isPlayer = $this->personType === 1;
$user = Factory::getApplication()->getIdentity();

$renderOptions = static function (array $options, int $selected): string {
    $html = '<option value="0">'
        . htmlspecialchars(Text::_('COM_SPORTSMANAGEMENT_GLOBAL_SELECT_PLAYER_FUNCTION'), ENT_QUOTES, 'UTF-8')
        . '</option>';

    foreach ($options as $option) {
        $value = (int) $option->value;
        $html .= '<option value="' . $value . '"'
            . ($selected === $value ? ' selected' : '') . '>'
            . htmlspecialchars((string) $option->text, ENT_QUOTES, 'UTF-8')
            . '</option>';
    }

    return $html;
};
?>
<form action="<?php echo Route::_('index.php?option=com_sportsmanagement&view=teamplayers&' . $queryContext); ?>"
      method="post" name="adminForm" id="adminForm">
    <?php if ($this->filterForm) : ?>
        <?php echo LayoutHelper::render('joomla.searchtools.default', ['view' => $this]); ?>
    <?php endif; ?>

    <div class="alert alert-info py-2">
        <?php echo $this->escape((string) $this->project->name); ?> —
        <?php echo $this->escape((string) $this->teamContext->team_name); ?>
        <span class="ms-2 text-muted">
            <?php echo $isPlayer
                ? Text::_('COM_SPORTSMANAGEMENT_ADMIN_TPLAYERS_TITLE')
                : Text::_('COM_SPORTSMANAGEMENT_ADMIN_TSTAFFS_TITLE'); ?>
        </span>
    </div>

    <?php require __DIR__ . '/default_data.php'; ?>

    <?php if ($this->pagination) : ?>
        <?php echo $this->pagination->getListFooter(); ?>
    <?php endif; ?>

    <?php foreach ($this->contextParams as $name => $value) : ?>
        <input type="hidden" name="<?php echo $this->escape($name); ?>" value="<?php echo (int) $value; ?>">
    <?php endforeach; ?>
    <input type="hidden" name="task" value="">
    <input type="hidden" name="boxchecked" value="0">
    <input type="hidden" name="filter_order" value="<?php echo $this->escape($listOrder); ?>">
    <input type="hidden" name="filter_order_Dir" value="<?php echo $this->escape($listDirn); ?>">
    <?php echo HTMLHelper::_('form.token'); ?>
</form>

<?php echo $this->assignModal; ?>
<?php echo $this->assignClubModal; ?>
