<?php
/**
 * Native Joomla 5/6 project referee assignment editor.
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Administrator\View\Projectreferee;

\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Administrator\Helper\ExtendedFormHelper;
use Diddipoeler\Component\SportsManagement\Administrator\Model\ProjectrefereeModel;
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
    public ?object $project_person = null;
    public int $project_id = 0;
    public string $tmpl = '';

    /**
     * Prepare an existing referee assignment using its stored project and season-person IDs.
     * @param string|null $tpl Optional template suffix.
     * @return void
     */
    public function display($tpl = null)
    {
        $app = SportsManagementAdministratorApplicationResolver::resolve();
        $input = $app->getInput();
        $model = $this->getModel();
        if (!$model instanceof ProjectrefereeModel) {
            throw new \RuntimeException('Projectreferee model unavailable.', 500);
        }
        $this->item = $model->getItem();
        $this->state = $model->getState();
        $id = (int) ($this->item->id ?? 0);
        $context = $model->getEditorContext($id);
        if (!$context) {
            throw new \RuntimeException(Text::_('JGLOBAL_NO_MATCHING_RESULTS'), 404);
        }

        $this->project_person = $context;
        $this->project_id = (int) $context->project_id;
        $app->setUserState('com_sportsmanagement.pid', $this->project_id);
        $app->setUserState('com_sportsmanagement.persontype', (int) $context->persontype);
        $app->setUserState('com_sportsmanagement.season_id', (int) $context->season_id);
        $input->set('pid', $this->project_id);
        $input->set('hidemainmenu', true);
        $this->tmpl = (string) $input->getCmd('tmpl', '');
        $this->form = $model->getForm();
        if (!$this->form) {
            throw new \RuntimeException('Projectreferee form unavailable.', 500);
        }
        $this->form->setValue('project_id', null, $this->project_id);
        $this->form->setValue('person_id', null, (int) $context->season_person_id);
        $this->item->name = trim((string) ($context->lastname ?? '') . ' - ' . (string) ($context->firstname ?? ''), ' -');
        $this->extended = (new ExtendedFormHelper())->load('extended', 'projectreferee', (string) ($this->item->extended ?? ''));

        $this->setLayout('edit');
        ToolbarHelper::title(Text::_('COM_SPORTSMANAGEMENT_ADMIN_P_REF_EDIT'), 'projectreferee');
        if ($app->getIdentity()->authorise('core.edit', 'com_sportsmanagement')) {
            ToolbarHelper::apply('projectreferee.apply');
            ToolbarHelper::save('projectreferee.save');
        }
        ToolbarHelper::cancel('projectreferee.cancel', 'JTOOLBAR_CLOSE');
        parent::display($tpl);
    }
}
