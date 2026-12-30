<?php
/**
 * Joomla 5/6 site list view for playgrounds.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Site\View\Allplaygrounds;

\defined('_JEXEC') or die;

use Joomla\CMS\Document\HtmlDocument;
use Diddipoeler\Component\SportsManagement\Site\Helper\CountryPresentationHelper;
use Diddipoeler\Component\SportsManagement\Site\Model\AllplaygroundsModel;
use Diddipoeler\Component\SportsManagement\Site\View\SportsManagementHtmlView;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;

final class HtmlView extends SportsManagementHtmlView
{
    public $state = null;
    public array $items = [];
    public $pagination = null;
    public string $tableclass = 'table';
    public int $use_jquery_modal = 2;
    public string $filter = '';
    public object $form;
    public string $sortDirection = 'ASC';
    public string $sortColumn = 'v.name';
    public array $lists = [];
    public string $divclasscontainer = 'container-fluid';
    public string $divclassrow = 'row';
    public int $modalheight = 600;
    public int $modalwidth = 900;

    /**
     * Initialise the playground list view with shared component templates.
     *
     * Calls the Joomla parent view constructor and registers the
     * SportsManagement global layouts for legacy listing markup.
     *
     * @param array $config Joomla view configuration.
     */
    public function __construct($config = [])
    {
        parent::__construct($config);
        $this->addTemplatePath(JPATH_SITE . '/components/com_sportsmanagement/tmpl/globalviews');
    }

    /**
     * Prepare and render the frontend playground directory.
     *
     * Validates the native AllplaygroundsModel, loads filtered list items,
     * pagination, country selection and sort state, sanitises the
     * table CSS class and sets the translated browser page title.
     *
     * @param string|null $tpl Optional Joomla layout name.
     * @return mixed Parent Joomla view render result.
     * @throws \RuntimeException If the expected model is unavailable.
     */
    public function display($tpl = null)
    {
        $iconDocument = $this->getDocument();
        if ($iconDocument instanceof HtmlDocument) {
            $iconDocument->getWebAssetManager()->useStyle('fontawesome');
        }

        $model = $this->getModel();

        if (!$model instanceof AllplaygroundsModel) {
            throw new \RuntimeException('Allplaygrounds view requires AllplaygroundsModel.', 500);
        }

        $tableClass = trim($this->input->getString('table_class', 'table'));
        $this->tableclass = preg_replace('/[^A-Za-z0-9_\- ]/', '', $tableClass) ?: 'table';
        $this->use_jquery_modal = $this->input->getInt('use_jquery_modal', 2);
        $this->modalheight = (int) $this->params->get('modal_popup_height', 600);
        $this->modalwidth = (int) $this->params->get('modal_popup_width', 900);

        $this->state = $model->getState();
        $this->items = $model->getItems() ?: [];
        $this->pagination = $model->getPagination();
        $this->filter = (string) $this->state->get('filter.search', '');
        $this->sortDirection = (string) $this->state->get('filter_order_Dir', 'ASC');
        $this->sortColumn = (string) $this->state->get('filter_order', 'v.name');
        $this->lists = $this->buildFilterLists($model);
        $this->form = (object) ['limitField' => $this->pagination->getLimitBox()];

        $this->getDocument()->setTitle(Text::_('COM_SPORTSMANAGEMENT_ALLPLAYGROUNDS_PAGE_TITLE'));

        parent::display($tpl);
    }

    /**
     * Build the country filter options for the playground directory.
     *
     * Fetches country choices from the selected component database
     * and returns both the option collection and Joomla select markup
     * for the existing frontend filtering template.
     *
     * @param AllplaygroundsModel $model Native directory model.
     * @return array Country filter options and rendered select control.
     */
    private function buildFilterLists(AllplaygroundsModel $model): array
    {
        $options = [
            HTMLHelper::_('select.option', '0', Text::_('COM_SPORTSMANAGEMENT_GLOBAL_SELECT_COUNTRY')),
            ...CountryPresentationHelper::options($model->getSportsManagementDatabase()),
        ];

        return [
            'nation' => $options,
            'nation2' => HTMLHelper::_(
                'select.genericlist',
                $options,
                'filter_search_nation',
                'class="inputbox" style="width:140px;" onchange="this.form.submit();"',
                'value',
                'text',
                $this->state->get('filter.search_nation')
            ),
        ];
    }
}