<?php
/**
 * Native Joomla 5/6 project media manager dialog.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
\defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;

if ((int) $id <= 0) {
    return;
}

$projectMediaUrl = 'index.php?option=com_media&view=media&path='
    . rawurlencode('local-images:/com_sportsmanagement/database/projectimages/' . (int) $id);
$projectMediaLabel = Text::_('COM_SPORTSMANAGEMENT_ADMIN_PROJECTS_PROJECTSPICTURE');
$projectMediaCloseLabel = Text::_('JCLOSE');
$projectMediaDialog = [
    'popupType' => 'iframe',
    'src' => Route::_($projectMediaUrl . '&tmpl=component', false),
    'textHeader' => $projectMediaLabel . ' – #' . (int) $id,
    'textClose' => $projectMediaCloseLabel,
    'width' => '95vw',
    'height' => '90vh',
    'popupButtons' => [
        [
            'label' => '',
            'ariaLabel' => $projectMediaCloseLabel,
            'className' => 'button-close btn-close',
            'location' => 'header',
            'data' => ['buttonClose' => '', 'dialogClose' => ''],
        ],
        [
            'label' => $projectMediaCloseLabel,
            'className' => 'btn btn-secondary',
            'data' => ['dialogClose' => ''],
        ],
    ],
];
?>
<div class="mt-1">
    <a class="btn btn-sm btn-outline-secondary" target="_blank" rel="noopener"
       aria-haspopup="dialog"
       href="<?php echo htmlspecialchars(Route::_($projectMediaUrl, false), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?>"
       data-joomla-dialog="<?php echo htmlspecialchars(json_encode($projectMediaDialog, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?>">
        <?php echo htmlspecialchars($projectMediaLabel, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?>
    </a>
</div>
