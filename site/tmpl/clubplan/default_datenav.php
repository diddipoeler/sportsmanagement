<?php
/**
 * Native Joomla 5/6 club-plan date navigation.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Site\Helper\ModalImageHelper;
use Diddipoeler\Component\SportsManagement\Site\Helper\SportsManagementDateHelper;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\HTML\HTMLHelper;
use Diddipoeler\Component\SportsManagement\Site\Helper\IconHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Uri\Uri;

$dateformat = '%d-%m-%Y';
$componentParams = ComponentHelper::getParams('com_sportsmanagement');
$pictureServer = \defined('COM_SPORTSMANAGEMENT_PICTURE_SERVER')
    ? (string) COM_SPORTSMANAGEMENT_PICTURE_SERVER
    : Uri::root();
$useExternalPictureServer = $pictureServer !== ''
    && rtrim($pictureServer, '/') !== rtrim(Uri::root(), '/');
$pictureUrl = static function (string $picture) use ($pictureServer): string {
    $picture = trim($picture);

    if ($picture === '') {
        return '';
    }

    return preg_match('#^https?://#i', $picture)
        ? $picture
        : rtrim($pictureServer, '/') . '/' . ltrim($picture, '/');
};
?>
<div class="<?php echo $this->escape($this->divclassrow); ?>" id="clubplandatenav">
    <form name="adminForm" id="adminForm" method="post" data-jsm-clubplan-filters>
        <table class="table">
            <tr>
                <td>
                    <?php
                    echo HTMLHelper::_(
                        'select.genericlist',
                        $this->lists['fromteamart'],
                        'teamartsel',
                        'class="inputbox" size="1" data-jsm-clubplan-filter',
                        'value',
                        'text',
                        $this->teamartsel
                    );
                    ?>
                </td>
                <td>
                    <?php
                    echo HTMLHelper::_(
                        'select.genericlist',
                        $this->lists['fromteamseasons'],
                        'teamseasonssel',
                        'class="inputbox" size="1" data-jsm-clubplan-filter',
                        'value',
                        'text',
                        $this->teamseasonssel
                    );
                    ?>
                </td>
            </tr>
            <tr>
                <td data-jsm-clubplan-date>
                    <?php
                    echo HTMLHelper::calendar(
                        SportsManagementDateHelper::convertDate($this->startdate, 1),
                        'startdate',
                        'startdate',
                        $dateformat
                    );
                    ?>
                </td>
                <td data-jsm-clubplan-date>
                    <?php
                    echo HTMLHelper::calendar(
                        SportsManagementDateHelper::convertDate($this->enddate, 1),
                        'enddate',
                        'enddate',
                        $dateformat
                    );
                    ?>
                </td>
                <td>
                    <?php
                    echo HTMLHelper::_(
                        'select.genericlist',
                        $this->lists['type'],
                        'type',
                        'class="inputbox" size="1"',
                        'value',
                        'text',
                        $this->type
                    );
                    ?>
                </td>
                <td>
                    <button type="submit"
                            class="<?php echo $this->escape((string) ($this->config['button_style'] ?? 'btn')); ?>"
                            name="reload View"
                            value="<?php echo $this->escape(Text::_('COM_SPORTSMANAGEMENT_GLOBAL_FILTER')); ?>">
                        <?php echo IconHelper::label('filter', Text::_('COM_SPORTSMANAGEMENT_GLOBAL_FILTER')); ?>
                    </button>
                </td>
                <td>
                    <?php
                    if ($this->club) {
                        $picture = trim((string) ($this->club->logo_big ?? ''));
                        if (
                            $picture === ''
                            || (
                                !$useExternalPictureServer
                                && !preg_match('#^https?://#i', $picture)
                                && !is_file(JPATH_SITE . '/' . ltrim($picture, '/'))
                            )
                        ) {
                            $picture = trim((string) $componentParams->get('ph_logo_big', ''));
                        }

                        echo ModalImageHelper::render(
                            'clplan' . (int) $this->club->id,
                            $pictureUrl($picture),
                            (string) $this->club->name,
                            50,
                            '',
                            $this->modalwidth,
                            $this->modalheight,
                            (int) ($this->overallconfig['use_jquery_modal'] ?? 0)
                        );
                    }
                    ?>
                </td>
            </tr>
        </table>
        <?php echo HTMLHelper::_('form.token'); ?>
    </form>
</div>
