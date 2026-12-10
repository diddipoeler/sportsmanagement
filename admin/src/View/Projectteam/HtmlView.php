<?php
/**
 * Native Joomla 5/6 administrator project-team editor.
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Administrator\View\Projectteam;

\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Administrator\Helper\ExtendedFormHelper;
use Diddipoeler\Component\SportsManagement\Administrator\Model\ProjectteamModel;
use Diddipoeler\Component\SportsManagement\Administrator\Model\TeamModel;
use Diddipoeler\Component\SportsManagement\Administrator\Service\SportsManagementAdministratorApplicationResolver;
use Diddipoeler\Component\SportsManagement\Administrator\Table\SeasonteamTable;
use Joomla\CMS\Form\Form;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\CMS\Toolbar\ToolbarHelper;

final class HtmlView extends BaseHtmlView
{
    public $form;
    public $item;
    public $state;
    public ?Form $extended = null;
    public ?object $project = null;
    public ?object $project_team = null;
    public array $trainingData = [];
    public int $season_id = 0;
    public string $view = 'projectteam';

    /** Load the persisted project-team context and render its native edit form. */
    public function display($tpl = null)
    {
        $app = SportsManagementAdministratorApplicationResolver::resolve();
        $model = $this->getModel();
        if (!$model instanceof ProjectteamModel) {
            throw new \RuntimeException('Projectteam model unavailable.', 500);
        }
        $this->item = $model->getItem();
        $this->state = $model->getState();
        $this->form = $model->getForm();
        if (!$this->form || empty($this->item->id) || empty($this->item->project_id) || empty($this->item->team_id)) {
            throw new \RuntimeException(Text::_('JGLOBAL_NO_MATCHING_RESULTS'), 404);
        }

        $projectId = (int) $this->item->project_id;
        $seasonTeamId = (int) $this->item->team_id;
        $db = $model->getDatabase();
        $seasonTeam = new SeasonteamTable($db);
        if (!$seasonTeam->load($seasonTeamId) || empty($seasonTeam->team_id)) {
            throw new \RuntimeException(Text::_('JGLOBAL_NO_MATCHING_RESULTS'), 404);
        }
        $factory = $app->bootComponent('com_sportsmanagement')->getMVCFactory();
        $teamModel = $factory->createModel('Team', 'Administrator', ['ignore_request' => true]);
        if (!$teamModel instanceof TeamModel) {
            throw new \RuntimeException('Team model unavailable.', 500);
        }
        $teamModel->useResolvedDatabase($db);
        $this->project_team = $teamModel->getTeam((int) $seasonTeam->team_id, 0) ?: null;
        if (!$this->project_team) {
            throw new \RuntimeException(Text::_('JGLOBAL_NO_MATCHING_RESULTS'), 404);
        }
        $this->season_id = (int) ($seasonTeam->season_id ?? 0);
        $this->trainingData = $teamModel->getTrainigData(0, (int) $this->item->id) ?: [];
        $this->item->name = (string) ($this->project_team->name ?? '');
        if (!empty($seasonTeam->logo_big)) {
            $this->form->setValue('logo_big', null, $seasonTeam->logo_big);
        }
        if (empty($this->item->standard_playground)) {
            $this->form->setValue('standard_playground', null,
                (int) ($this->project_team->standard_playground ?? 0) ?: $model->getProjectTeamPlayground($seasonTeamId));
        }
        $this->extended = (new ExtendedFormHelper())->load('extended', 'projectteam', (string) ($this->item->extended ?? ''));
        $app->getInput()->set('hidemainmenu', true);
        $app->getInput()->set('pid', $projectId);
        $app->setUserState('com_sportsmanagement.pid', $projectId);
        $app->setUserState('com_sportsmanagement.season_id', $this->season_id);
        $this->setLayout('edit');
        $this->addTemplatePath(JPATH_ADMINISTRATOR . '/components/com_sportsmanagement/tmpl/footer');
        ToolbarHelper::title(Text::_('COM_SPORTSMANAGEMENT_ADMIN_PROJECTTEAM_EDIT') . ' ' . htmlspecialchars($this->item->name, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'), 'projectteam');
        if ($app->getIdentity()?->authorise('core.edit', 'com_sportsmanagement')) {
            ToolbarHelper::apply('projectteam.apply');
            ToolbarHelper::save('projectteam.save');
        }
        ToolbarHelper::cancel('projectteam.cancel', 'JTOOLBAR_CLOSE');
        parent::display($tpl);
    }
}
