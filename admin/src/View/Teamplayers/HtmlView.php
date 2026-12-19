<?php
/**
 * Native Joomla 5/6 administrator roster view for team players and staff.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Administrator\View\Teamplayers;

\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Administrator\Model\TeamplayersModel;
use Joomla\CMS\Application\AdministratorApplication;
use Joomla\CMS\Document\HtmlDocument;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Log\Log;
use Joomla\CMS\Layout\FileLayout;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Toolbar\ToolbarHelper;

/** Native Joomla 5/6 administrator roster view for team players and staff. */
final class HtmlView extends BaseHtmlView
{
    public array $items = [];
    public $pagination;
    public $state;
    public $filterForm;
    public array $activeFilters = [];
    public ?object $project = null;
    public ?object $teamContext = null;
    public array $positionOptions = [];
    public array $contextParams = [];
    public int $personType = 1;
    public int $modalwidth = 900;
    public int $modalheight = 600;
    public string $assignModal = '';
    public string $assignClubModal = '';

    /**
     * Load the roster and its project/season context, then render the list.
     * Report query failures without exposing SQL or connection details.
     * @param string|null $tpl Optional Joomla template suffix.
     * @return void
     */
    public function display($tpl = null)
    {
        $app = self::administratorApplication();
        $model = $this->getModel();

        if (!$model instanceof TeamplayersModel) {
            throw new \RuntimeException('TeamplayersModel is unavailable.', 500);
        }

        $this->items = $model->getItems() ?: [];
        $this->pagination = $model->getPagination();
        $this->state = $model->getState();
        $this->project = $model->getProjectContext();
        $this->teamContext = $model->getTeamContext();
        $this->positionOptions = $model->getProjectPositionOptions();
        $this->contextParams = $model->getContextParams();
        $this->personType = (int) $this->state->get('filter.persontype', 1);

        if (!$this->project || !$this->teamContext) {
            throw new \RuntimeException(Text::_('JERROR_AN_ERROR_HAS_OCCURRED'), 404);
        }

        if ($errors = $model->getErrors()) {
            Log::add(__METHOD__ . ': roster model reported ' . count((array) $errors) . ' error(s).', Log::ERROR, 'com_sportsmanagement');
            throw new \RuntimeException(Text::_('JERROR_AN_ERROR_HAS_OCCURRED'), 500);
        }

        try {
            $this->filterForm = $model->getFilterForm();
            $this->activeFilters = $model->getActiveFilters() ?: [];
        } catch (\Throwable $e) {
            $this->filterForm = null;
            $this->activeFilters = [];
            Log::add(__METHOD__ . ': filter form unavailable (' . get_class($e) . ').', Log::WARNING, 'com_sportsmanagement');
            $app->enqueueMessage(Text::_('JERROR_AN_ERROR_HAS_OCCURRED'), 'warning');
        }

        $params = ComponentHelper::getParams('com_sportsmanagement');
        $this->modalheight = (int) $params->get('modal_popup_height', 600);
        $this->modalwidth = (int) $params->get('modal_popup_width', 900);

        $document = $this->getDocument();

        if ($document instanceof HtmlDocument) {
            $document->getWebAssetManager()->useScript('multiselect');
        }
        $this->addToolbar();
        $this->prepareModals((bool) $params->get('assign_club_position_to_player', 0));

        parent::display($tpl);
    }

    /**
     * Resolve the Joomla administrator application from its service container.
     * @return AdministratorApplication Active backend application.
     */
    private static function administratorApplication(): AdministratorApplication
    {
        /** @var AdministratorApplication $app */
        $app = Factory::getContainer()->get(AdministratorApplication::class);

        if (!$app->isClient('administrator')) {
            throw new \RuntimeException('SportsManagement team players view requires the Joomla administrator application.', 500);
        }

        return $app;
    }

    /**
     * Register roster management and person assignment toolbar actions.
     * @return void
     */
    private function addToolbar(): void
    {
        $titleKey = $this->personType === 2
            ? 'COM_SPORTSMANAGEMENT_ADMIN_TSTAFFS_TITLE'
            : 'COM_SPORTSMANAGEMENT_ADMIN_TPLAYERS_TITLE';
        ToolbarHelper::title(
            Text::_($titleKey) . ' ' . (string) $this->teamContext->team_name,
            'users'
        );
        ToolbarHelper::back(
            'COM_SPORTSMANAGEMENT_ADMIN_TPLAYERS_BACK',
            Route::_(
                'index.php?option=com_sportsmanagement&view=projectteams&pid=' . (int) $this->project->id,
                false
            )
        );
        ToolbarHelper::apply(
            'teamplayers.saveshort',
            Text::_('COM_SPORTSMANAGEMENT_ADMIN_TPLAYERS_APPLY')
        );
        ToolbarHelper::publish('teamplayers.publish', 'JTOOLBAR_PUBLISH', true);
        ToolbarHelper::unpublish('teamplayers.unpublish', 'JTOOLBAR_UNPUBLISH', true);
        ToolbarHelper::archiveList('teamplayers.archive');
        ToolbarHelper::trash('teamplayers.trash');
        ToolbarHelper::deleteList('', 'teamplayers.delete');

        $toolbar = $this->getDocument()->getToolbar('toolbar');
        $toolbar->appendButton(
            'Custom',
            (new FileLayout(
                'assignpersons',
                JPATH_ADMINISTRATOR . '/components/com_sportsmanagement/layouts'
            ))->render(),
            'upload'
        );

        if ((bool) ComponentHelper::getParams('com_sportsmanagement')->get('assign_club_position_to_player', 0)) {
            $toolbar->appendButton(
                'Custom',
                (new FileLayout(
                    'assignpersonsclub',
                    JPATH_ADMINISTRATOR . '/components/com_sportsmanagement/layouts'
                ))->render(),
                'upload'
            );
        }

        ToolbarHelper::apply(
            'teamplayers.assignplayerscountry',
            Text::_('COM_SPORTSMANAGEMENT_ADMIN_TPLAYERS_ASSIGN_COUNTRY')
        );
    }

    /**
     * Prepare the project-scoped person and optional club assignment dialogs.
     * @param bool $includeClubModal Whether to include the club assignment dialog.
     * @return void
     */
    private function prepareModals(bool $includeClubModal): void
    {
        $baseQuery = [
            'option' => 'com_sportsmanagement',
            'view' => 'players',
            'tmpl' => 'component',
            'layout' => 'assignpersons',
            'type' => $this->personType === 2 ? 1 : 0,
            'pid' => (int) $this->project->id,
            'team_id' => (int) ($this->teamContext->team_id ?? 0),
            'persontype' => $this->personType,
            'season_id' => (int) ($this->project->season_id ?? 0),
            'whichview' => 'teamplayers',
        ];

        $this->assignModal = HTMLHelper::_('bootstrap.renderModal', 'collapseModalassignPersons', [
            'url' => 'index.php?' . http_build_query($baseQuery),
            'height' => $this->modalheight,
            'width' => $this->modalwidth,
            'modalWidth' => '70',
        ]);

        if (!$includeClubModal) {
            return;
        }

        $baseQuery['layout'] = 'assignpersonsclub';
        $baseQuery['assignclub'] = 1;
        $this->assignClubModal = HTMLHelper::_('bootstrap.renderModal', 'collapseModalassignPersonsClub', [
            'url' => 'index.php?' . http_build_query($baseQuery),
            'height' => $this->modalheight,
            'width' => $this->modalwidth,
            'modalWidth' => '70',
        ]);
    }
}
