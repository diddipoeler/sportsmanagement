<?php
/**
 * Native Joomla 5/6 administrator SportsManagement list view.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Administrator\View\Sportsmanagements;

\defined('_JEXEC') or die;

use Joomla\CMS\Application\AdministratorApplication;
use Joomla\CMS\Document\HtmlDocument;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\CMS\Toolbar\ToolbarHelper;
use Joomla\CMS\Uri\Uri;

/** Native Joomla 5/6 administrator list view for SportsManagement sample records. */
final class HtmlView extends BaseHtmlView
{
    public array $items = [];
    public $pagination;
    public $state;
    public bool $canEdit = false;

    public function display($tpl = null)
    {
        $model = $this->getModel();
        if (!$model instanceof \Diddipoeler\Component\SportsManagement\Administrator\Model\SportsmanagementsModel) {
            throw new \RuntimeException('Sportsmanagements view requires SportsmanagementsModel.', 500);
        }

        $this->items = $model->getItems() ?: [];
        $this->pagination = $model->getPagination();
        $this->state = $model->getState();

        if ($errors = $model->getErrors()) {
            throw new \RuntimeException(implode("\n", $errors), 500);
        }

        $this->addToolbar($model->hasSampleTable());

        parent::display($tpl);
    }

    protected function addToolbar(bool $sampleTableAvailable = true): void
    {
        $identity = self::administratorApplication()->getIdentity();
        $canCreate = $sampleTableAvailable && $identity->authorise('core.create', 'com_sportsmanagement');
        $this->canEdit = $sampleTableAvailable && $identity->authorise('core.edit', 'com_sportsmanagement');
        $canDelete = $sampleTableAvailable && $identity->authorise('core.delete', 'com_sportsmanagement');
        $canAdmin = $identity->authorise('core.admin', 'com_sportsmanagement');

        $document = $this->getDocument();

        if ($document instanceof HtmlDocument) {
            $document->getWebAssetManager()->registerAndUseStyle(
                'com_sportsmanagement.admin.user-icons',
                Uri::root(true) . '/administrator/components/com_sportsmanagement/assets/css/jlextusericons.css',
                ['version' => 'auto']
            );
        }

        ToolbarHelper::title(Text::_('COM_SPORTSMANAGEMENT_MANAGER'), 'sportsmanagement');

        if ($canCreate) {
            ToolbarHelper::addNew('sportsmanagement.add');
        }

        if ($this->canEdit) {
            ToolbarHelper::editList('sportsmanagement.edit');
        }

        if ($canDelete) {
            ToolbarHelper::deleteList('', 'sportsmanagements.delete');
        }

        if ($canAdmin) {
            ToolbarHelper::preferences('com_sportsmanagement');
        }
    }

    private static function administratorApplication(): AdministratorApplication
    {
        /** @var AdministratorApplication $app */
        $app = Factory::getContainer()->get(AdministratorApplication::class);

        if (!$app->isClient('administrator')) {
            throw new \RuntimeException('SportsManagement list view requires the Joomla administrator application.', 500);
        }

        return $app;
    }
}
