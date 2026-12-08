<?php
/**
 * Native Joomla 5/6 administrator team-person assignment editor.
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Administrator\View\Teamplayer;

\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Administrator\Helper\ExtendedFormHelper;
use Diddipoeler\Component\SportsManagement\Administrator\Model\TeamplayerModel;
use Diddipoeler\Component\SportsManagement\Administrator\Service\SportsManagementAdministratorApplicationResolver;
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
    public ?object $project_person = null;
    public int $persontype = 1;
    public int $project_id = 0;
    public int $team_id = 0;
    public int $project_team_id = 0;
    public int $season_id = 0;
    public int $season_team_id = 0;
    public string $tmpl = '';

    /** Prepare the roster assignment form, preserve its context and render the native editor. */
    public function display($tpl = null)
    {
        $app = SportsManagementAdministratorApplicationResolver::resolve();
        $model = $this->getModel();
        if (!$model instanceof TeamplayerModel) {
            throw new \RuntimeException('Teamplayer model unavailable.', 500);
        }
        $this->form = $model->getForm();
        $this->item = $model->getItem();
        $this->state = $model->getState();
        if (!$this->form || !$this->item) {
            throw new \RuntimeException('Teamplayer form unavailable.', 500);
        }
        $app->getInput()->set('hidemainmenu', true);
        $this->tmpl = (string) $app->getInput()->getCmd('tmpl', '');

        $input = $app->getInput();
        $this->persontype = $input->getInt('persontype')
            ?: (int) $app->getUserState('com_sportsmanagement' . '.persontype', 1);
        $this->project_id = $input->getInt('pid')
            ?: (int) $app->getUserState('com_sportsmanagement' . '.pid', 0);
        $this->team_id = $input->getInt('team_id')
            ?: (int) $app->getUserState('com_sportsmanagement' . '.team_id', 0);
        $this->project_team_id = $input->getInt('project_team_id')
            ?: (int) $app->getUserState('com_sportsmanagement' . '.project_team_id', 0);
        $this->season_id = $input->getInt('season_id')
            ?: (int) $app->getUserState('com_sportsmanagement' . '.season_id', 0);
        $this->season_team_id = $input->getInt('season_team_id')
            ?: (int) $app->getUserState('com_sportsmanagement' . '.season_team_id', 0);

        foreach ([
            'pid' => $this->project_id,
            'team_id' => $this->team_id,
            'project_team_id' => $this->project_team_id,
            'season_id' => $this->season_id,
            'season_team_id' => $this->season_team_id,
            'persontype' => $this->persontype,
        ] as $key => $value) {
            if ($value > 0) {
                $app->setUserState('com_sportsmanagement' . '.' . $key, $value);
            }
        }

        $this->project = $model->getProject($this->project_id);
        $personId = (int) ($this->item->person_id ?? $input->getInt('person_id'));
        $this->project_person = $model->getPerson($personId);

        if (!$this->project_person) {
            throw new \RuntimeException(Text::_('JGLOBAL_NO_MATCHING_RESULTS'), 404);
        }

        $this->item->name = trim(
            (string) ($this->project_person->lastname ?? '') . ' - ' . (string) ($this->project_person->firstname ?? ''),
            ' -'
        );

        $this->form->setValue('person_id', null, $personId);
        $this->form->setValue('projectteam_id', null, $this->project_team_id);
        $this->form->setValue('position_id', null, (int) ($this->project_person->position_id ?? 0));
        $this->form->setValue('persontype', null, $this->persontype);

        foreach ([
            'injury', 'injury_date', 'injury_end', 'injury_detail', 'injury_date_start', 'injury_date_end',
            'suspension', 'suspension_date', 'suspension_end', 'suspension_detail', 'susp_date_start', 'susp_date_end',
            'away', 'away_date', 'away_end', 'away_detail', 'away_date_start', 'away_date_end',
        ] as $field) {
            $value = $this->project_person->{$field} ?? null;
            if ($value === '0000-00-00') {
                $value = '';
            }
            $this->form->setValue($field, null, $value);
        }

        foreach (['contract_from', 'contract_to'] as $field) {
            if (($this->item->{$field} ?? '') === '0000-00-00') {
                $this->item->{$field} = '';
                $this->form->setValue($field, null, '');
            }
        }

        if (!(int) $this->form->getValue('project_position_id')) {
            foreach ($model->getProjectPositions($this->project_id, $this->persontype) as $position) {
                if ((int) $position->position_id === (int) ($this->project_person->position_id ?? 0)) {
                    $this->form->setValue('project_position_id', null, (int) $position->value);
                    break;
                }
            }
        }

        $this->extended = (new ExtendedFormHelper())->load('extended', 'teamplayer', (string) ($this->item->extended ?? ''));

        $this->setLayout('edit');
        $isNew = empty($this->item->id);
        $staff = $this->persontype === 2;
        $title = $staff
            ? ($isNew ? Text::_('COM_SPORTSMANAGEMENT_ADMIN_TEAMSTAFF_NEW') : Text::sprintf('COM_SPORTSMANAGEMENT_ADMIN_TEAMSTAFF_EDIT', $this->item->name))
            : ($isNew ? Text::_('COM_SPORTSMANAGEMENT_ADMIN_TEAMPLAYER_NEW') : Text::sprintf('COM_SPORTSMANAGEMENT_ADMIN_TEAMPLAYER_EDIT', $this->item->name));
        ToolbarHelper::title($title, 'teamplayer');
        if ($app->getIdentity()->authorise($isNew ? 'core.create' : 'core.edit', 'com_sportsmanagement')) {
            ToolbarHelper::apply('teamplayer.apply');
            ToolbarHelper::save('teamplayer.save');
        }
        ToolbarHelper::cancel('teamplayer.cancel', $isNew ? 'JTOOLBAR_CANCEL' : 'JTOOLBAR_CLOSE');
        parent::display($tpl);
    }
}
