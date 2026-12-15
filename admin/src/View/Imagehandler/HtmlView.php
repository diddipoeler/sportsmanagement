<?php
/**
 * Native Joomla 5/6 administrator image selector and upload view.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Administrator\View\Imagehandler;

\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Administrator\Model\ImagehandlerModel;
use Joomla\CMS\Application\AdministratorApplication;
use Joomla\CMS\Factory;
use Diddipoeler\Component\SportsManagement\Site\Helper\ImageSelectHelper;
use Joomla\CMS\Client\ClientHelper;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\CMS\Uri\Uri;

/** Native Joomla 5/6 administrator image selector and upload view. */
final class HtmlView extends BaseHtmlView
{
    /** Joomla AbstractView declares this property without a type. */
    public $option = 'com_sportsmanagement';
    public string $request_url = '';
    public array $images = [];
    public string $type = '';
    public string $folder = '';
    public string $search = '';
    public $state;
    public $pageNav;
    public string $field = '';
    public string $fieldid = '';
    public $params;
    public $ftp = false;
    public int $menu = 0;
    public int $pid = 0;
    public int $mid = 0;
    public int $imagelist = 0;
    public object $_tmp_img;
    public string $bootstrap_fileinput_version = '5.1.0';
    public string $bootstrap_fileinput_popperversion = '2.10.2';
    public string $bootstrap_fileinput_bootstrapversion = '5.1.0';

    /**
     * Load the image selector helper and native model, dispatch upload and drag-and-drop layouts or prepare the searchable image list and pagination. Fall back to the upload layout when no images exist and no search is active, then render through Joomla.
     * @param string|null $tpl Optional template name.
     * @return void
     * @throws \RuntimeException If the image handler model is unavailable.
     */
    public function display($tpl = null)
    {
        $this->ensureImageSelectHelper();

        $app = self::administratorApplication();
        $input = $app->getInput();
        $model = $this->getModel();

        if (!$model instanceof ImagehandlerModel) {
            throw new \RuntimeException('ImagehandlerModel is unavailable.', 500);
        }

        $this->request_url = Uri::getInstance()->toString();
        $layout = strtolower((string) $this->getLayout());
        $data = $input->getArray();

        if (in_array($layout, ['upload', 'upload_3', 'upload_4'], true)) {
            $this->prepareUpload();
        } elseif (in_array($layout, ['uploaddraganddrop', 'uploaddraganddrop_3', 'uploaddraganddrop_4'], true)) {
            $this->type = (string) ($data['type'] ?? '');
            $this->folder = ImageSelectHelper::getFolder($this->type);
            $this->field = (string) ($data['field'] ?? '');
            $this->fieldid = (string) ($data['fieldid'] ?? '');
            $this->pid = max(0, (int) ($data['pid'] ?? 0));
            $this->mid = max(0, (int) ($data['mid'] ?? 0));
            $this->imagelist = !empty($data['imagelist']) ? 1 : 0;
            $this->setLayout('uploaddraganddrop');
        } else {
            if (in_array($layout, ['default_3', 'default_4'], true)) {
                $this->setLayout('default');
            }

            $this->type = (string) ($data['type'] ?? '');
            $this->folder = ImageSelectHelper::getFolder($this->type);
            $this->field = (string) ($data['field'] ?? '');
            $this->fieldid = (string) ($data['fieldid'] ?? '');
            $this->search = trim(mb_strtolower((string) $app->getUserStateFromRequest(
                'com_sportsmanagement.imageselect',
                'search',
                '',
                'string'
            )));

            $input->set('folder', $this->folder);
            $model->setState('folder', $this->folder);
            $model->setState('search', $this->search);

            $this->images = $model->getImages();
            $this->pageNav = $model->getPagination();
            $this->state = $model->getState();

            if (!$this->images && $this->search === '') {
                $app->enqueueMessage(Text::_('COM_SPORTSMANAGEMENT_ADMIN_IMAGEHANDLER_NO_IMAGES'), 'warning');
                $this->prepareUpload();
            }
        }

        parent::display($tpl);
    }

    /**
     * Select the image record at the supplied list index for template rendering, using an empty object when the index does not exist.
     * @param int $index Image list index.
     * @return void
     */
    public function setImage($index = 0): void
    {
        $this->_tmp_img = $this->images[(int) $index] ?? new \stdClass();
    }

    /**
     * Initialise upload configuration, requested image type and target field, FTP credential handling and the destination folder. Hide the main administrator menu and select the upload layout.
     * @return void
     */
    private function prepareUpload(): void
    {
        $input = self::administratorApplication()->getInput();
        $this->option = $input->getCmd('option', 'com_sportsmanagement');
        $this->type = $input->getCmd('type');

        $this->params = ComponentHelper::getParams($this->option);
        $this->ftp = ClientHelper::setCredentialsFromRequest('ftp');
        $this->folder = ImageSelectHelper::getFolder($this->type);
        $this->field = $input->getCmd('field');
        $this->fieldid = $input->getCmd('fieldid');
        $input->set('hidemainmenu', 1);
        $this->menu = 1;
        $this->setLayout('upload');
    }

    /**
     * Load the shared frontend image-selection helper from the installed component when it is not already available.
     * @return void
     * @throws \RuntimeException If the helper remains unavailable.
     */
    private function ensureImageSelectHelper(): void
    {
        if (class_exists(ImageSelectHelper::class)) {
            return;
        }

        $helperFile = JPATH_SITE . '/components/com_sportsmanagement/src/Helper/ImageSelectHelper.php';

        if (is_file($helperFile)) {
            require_once $helperFile;
        }

        if (!class_exists(ImageSelectHelper::class)) {
            throw new \RuntimeException('SportsManagement image select helper is unavailable.', 500);
        }
    }
    /**
     * Resolve the Joomla administrator application from the dependency injection container and verify that it belongs to the administrator client.
     * @return AdministratorApplication Active administrator application.
     * @throws \RuntimeException If the application client is invalid.
     */
    private static function administratorApplication(): AdministratorApplication
    {
        /** @var AdministratorApplication $app */
        $app = Factory::getContainer()->get(AdministratorApplication::class);

        if (!$app->isClient('administrator')) {
            throw new \RuntimeException('SportsManagement Imagehandler view requires the Joomla administrator application.', 500);
        }

        return $app;
    }

}
