<?php
/**
 * Native Joomla 5/6 administrator SportsManagement edit view.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Administrator\View\Sportsmanagement;

\defined('_JEXEC') or die;

use Joomla\CMS\Application\AdministratorApplication;
use Joomla\CMS\Document\HtmlDocument;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\CMS\Toolbar\ToolbarHelper;

/** Native Joomla 5/6 administrator edit view for the SportsManagement sample record. */
final class HtmlView extends BaseHtmlView
{
    public $form;
    public $item;
    public $state;

    /**
     * Render the SportsManagement editing screen in the Joomla backend.
     *
     * Hide the main menu during editing, load form/item/state from the MVC
     * model, reject model errors, verify the form is available and register
     * the toolbar before delegating to the inherited Joomla view.
     *
     * @param string|null $tpl Optional edit layout suffix.
     * @return void Joomla's parent view outputs the edit form.
     * @throws \RuntimeException When required form data is unavailable.
     */
    public function display($tpl = null)
    {
        $app = self::administratorApplication();
        $app->getInput()->set('hidemainmenu', true);

        $model = $this->getModel();
        if (!$model instanceof \Diddipoeler\Component\SportsManagement\Administrator\Model\SportsmanagementModel) {
            throw new \RuntimeException('Sportsmanagement view requires SportsmanagementModel.', 500);
        }

        $this->form = $model->getForm();
        $this->item = $model->getItem();
        $this->state = $model->getState();

        if ($errors = $model->getErrors()) {
            throw new \RuntimeException(implode("\n", $errors), 500);
        }

        if (!$this->form) {
            throw new \RuntimeException('SportsManagement form could not be loaded.', 500);
        }

        $this->addToolbar();

        parent::display($tpl);
    }

    /**
     * Build a permission-aware toolbar for an editable SportsManagement item.
     *
     * Check create and edit permissions for the selected record, attach
     * component styling through Joomla's WebAssetManager, and show only
     * permitted save/copy commands together with the cancel action.
     *
     * @return void The administrator toolbar and stylesheet are configured.
     */
    protected function addToolbar(): void
    {
        $app = self::administratorApplication();
        $identity = $app->getIdentity();
        $itemId = (int) ($this->item->id ?? 0);
        $isNew = $itemId === 0;
        $asset = $isNew ? 'com_sportsmanagement' : 'com_sportsmanagement.message.' . $itemId;
        $canCreate = $identity->authorise('core.create', 'com_sportsmanagement');
        $canEdit = $identity->authorise('core.edit', $asset)
            || $identity->authorise('core.edit', 'com_sportsmanagement');

        $document = $this->getDocument();

        if ($document instanceof HtmlDocument) {
            $document->getWebAssetManager()->registerAndUseStyle(
                'com_sportsmanagement.admin.user-icons',
                'administrator/components/com_sportsmanagement/assets/css/jlextusericons.css',
                ['version' => 'auto']
            );
        }

        ToolbarHelper::title(
            Text::_($isNew ? 'COM_SPORTSMANAGEMENT__NEW' : 'COM_SPORTSMANAGEMENT__EDIT'),
            'sportsmanagement'
        );

        if (($isNew && $canCreate) || (!$isNew && $canEdit)) {
            ToolbarHelper::apply('sportsmanagement.apply');
            ToolbarHelper::save('sportsmanagement.save');
        }

        if ($canCreate) {
            ToolbarHelper::save2new('sportsmanagement.save2new');

            if (!$isNew) {
                ToolbarHelper::save2copy('sportsmanagement.save2copy');
            }
        }

        ToolbarHelper::cancel(
            'sportsmanagement.cancel',
            $isNew ? 'JTOOLBAR_CANCEL' : 'JTOOLBAR_CLOSE'
        );
    }
    /**
     * Obtain the active Joomla administrator application.
     *
     * Load AdministratorApplication from the dependency injection container
     * and reject frontend execution to protect backend view state and actions.
     *
     * @return AdministratorApplication Validated Joomla backend application.
     * @throws \RuntimeException If the active client is not administrator.
     */
    private static function administratorApplication(): AdministratorApplication
    {
        /** @var AdministratorApplication $app */
        $app = Factory::getContainer()->get(AdministratorApplication::class);

        if (!$app->isClient('administrator')) {
            throw new \RuntimeException('SportsManagement administrator edit view requires the Joomla administrator application.', 500);
        }

        return $app;
    }

}
