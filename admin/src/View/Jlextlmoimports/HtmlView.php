<?php
/**
 * Native Joomla 5/6 administrator LMO import view.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Administrator\View\Jlextlmoimports;

\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Administrator\Model\AgegroupsModel;
use Diddipoeler\Component\SportsManagement\Administrator\Model\JlxmlimportModel;
use Diddipoeler\Component\SportsManagement\Administrator\Service\AdministratorModelFactory;

use Diddipoeler\Component\SportsManagement\Administrator\Helper\CountryOptionsHelper;
use Joomla\CMS\Application\AdministratorApplication;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\CMS\Toolbar\ToolbarHelper;
use Joomla\CMS\Uri\Uri;
use Joomla\Database\DatabaseInterface;
use Joomla\Registry\Registry;

/** Native Joomla 5/6 LMO import administrator view. */
final class HtmlView extends BaseHtmlView
{
    public ?Registry $config = null;
    public string $country = '';
    public string $countries = '';
    public string $countryFlag = '';
    public string $agegroup = '';
    public array $templates = [];
    public string $request_url = '';

    /**
     * Initialise Joomla's view and register the shared administrator layouts.
     * @param array $config Joomla view configuration.
     */
    public function __construct($config = [])
    {
        parent::__construct($config);
        $this->addTemplatePath(JPATH_ADMINISTRATOR . '/components/com_sportsmanagement/tmpl/footer');
        $this->addTemplatePath(JPATH_ADMINISTRATOR . '/components/com_sportsmanagement/tmpl/listheader');
    }

    /**
     * Prepare the import form and toolbar before rendering its selected layout.
     * @param string|null $tpl Optional template name.
     * @return void
     */
    public function display($tpl = null)
    {
        $this->init();
        $this->addToolbar();

        parent::display($tpl);
    }

    /**
     * Load country, age-group and project-template options for the LMO import form.
     * @return void
     */
    public function init(): void
    {
        $app = self::administratorApplication();
        $language = $app->getLanguage();
        $db = Factory::getContainer()->get(DatabaseInterface::class);

        $this->config = ComponentHelper::getParams('com_media');
        $this->request_url = Uri::getInstance()->toString();

        $languageParts = explode('-', $language->getTag());
        $this->country = CountryOptionsHelper::iso2To3($db, (string) ($languageParts[1] ?? 'DE'));
        $this->countries = HTMLHelper::_(
            'select.genericlist',
            CountryOptionsHelper::getOptions($db),
            'country',
            'class="form-select" size="1"',
            'value',
            'text',
            $this->country
        );
        $this->countryFlag = CountryOptionsHelper::getFlag($db, $this->country);

        $agegroupOptions = [
            HTMLHelper::_('select.option', '0', Text::_('COM_SPORTSMANAGEMENT_ADMIN_PROJECTS_AGEGROUP')),
        ];

        $agegroupsModel = AdministratorModelFactory::create($app, AgegroupsModel::class);
        $agegroupOptions = array_merge($agegroupOptions, $agegroupsModel->getAgeGroups('', false));

        $this->agegroup = HTMLHelper::_(
            'select.genericlist',
            $agegroupOptions,
            'agegroup',
            'class="form-select" size="1"',
            'value',
            'text',
            0
        );

        $xmlImportModel = AdministratorModelFactory::create($app, JlxmlimportModel::class);
        $this->templates = $xmlImportModel->getTemplateList() ?: [];
    }

    /**
     * Register navigation and expose preferences only to component administrators.
     * @return void
     */
    protected function addToolbar(): void
    {
        ToolbarHelper::back('JPREV', 'index.php?option=com_sportsmanagement&view=extensions');
        ToolbarHelper::divider();

        if (self::administratorApplication()->getIdentity()->authorise('core.admin', 'com_sportsmanagement')) {
            ToolbarHelper::preferences('com_sportsmanagement');
        }
    }
    /**
     * Resolve the administrator application from Joomla's container and verify its client.
     * @return AdministratorApplication Active backend application.
     * @throws \RuntimeException If the active client is not the administrator.
     */
    private static function administratorApplication(): AdministratorApplication
    {
        /** @var AdministratorApplication $app */
        $app = Factory::getContainer()->get(AdministratorApplication::class);

        if (!$app->isClient('administrator')) {
            throw new \RuntimeException('SportsManagement LMO imports view requires the Joomla administrator application.', 500);
        }

        return $app;
    }

}
