<?php
/**
 * Native Joomla 5/6 administrator SportsManagement Template edit view.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Administrator\View\Template;

\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Administrator\Model\TemplateModel;
use Joomla\CMS\Application\AdministratorApplication;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\CMS\Toolbar\ToolbarHelper;

/** Native Joomla 5/6 administrator edit view for project template settings. */
final class HtmlView extends BaseHtmlView
{
    public $form;
    public $item;
    public $state;
    public $project;
    public int $project_id = 0;
    public int $teamscount = 0;
    public string $templatename = '';
    public array $lists = [];

    /** Render the selected project template settings and toolbar. */
    public function display($tpl = null)
    {
        $app = self::administratorApplication();
        $app->getInput()->set('hidemainmenu', true);

        $model = $this->getModel();
        if (!$model instanceof TemplateModel) {
            throw new \RuntimeException('Template view requires TemplateModel.', 500);
        }

        $this->form = $model->getForm();
        $this->item = $model->getTemplateRecord($app->getInput()->getInt('id'));
        $this->state = $model->getState();

        if ($errors = $model->getErrors()) {
            throw new \RuntimeException(implode("\n", $errors), 500);
        }

        if (!$this->form || !$this->item) {
            throw new \RuntimeException('Template settings could not be loaded.', 500);
        }

        $this->project_id = (int) ($this->item->project_id ?? 0);
        if ($this->project_id <= 0) {
            $this->project_id = $app->getInput()->getInt('pid', (int) $app->getUserState('com_sportsmanagement.pid', 0));
        }

        if ($this->project_id > 0) {
            $app->setUserState('com_sportsmanagement.pid', $this->project_id);
        }

        $this->project = $model->getProject($this->project_id);

        if (!$this->project) {
            throw new \RuntimeException(Text::_('JLIB_APPLICATION_ERROR_COMPONENT_NOT_FOUND'), 404);
        }

        $this->templatename = (string) $this->form->getName();
        $this->prepareRankingForm($model);
        $this->buildTemplateSelector($model);

        $language = $app->getLanguage();
        $language->load('com_contact', JPATH_ADMINISTRATOR, 'en-GB', true);
        $language->load('com_contact', JPATH_ADMINISTRATOR, $language->getDefault(), true);
        $language->load('com_contact', JPATH_ADMINISTRATOR, null, true);

        ToolbarHelper::title(
            Text::sprintf('COM_SPORTSMANAGEMENT_ADMIN_TEMPLATE_EDIT', Text::_((string) ($this->item->title ?? ''))),
            'copy'
        );
        ToolbarHelper::apply('template.apply');
        ToolbarHelper::save('template.save');
        ToolbarHelper::cancel('template.cancel', 'JTOOLBAR_CLOSE');

        parent::display($tpl);
    }

    /** Populate the ranking color controls from the stored settings. */
    private function prepareRankingForm(TemplateModel $model): void
    {
        if ($this->templatename !== 'ranking') {
            return;
        }

        $this->teamscount = $model->getProjectTeamsCount($this->project_id);
        $this->form->setFieldAttribute('colors_ranking', 'rankingteams', $this->teamscount);
        $this->form->setFieldAttribute('colors', 'type', 'hidden');

        $colors = (string) $this->form->getValue('colors', null, '');
        $colorsRanking = $this->form->getValue('colors_ranking', null, []);
        $colorsRanking = is_array($colorsRanking) ? $colorsRanking : [];
        $count = 1;

        foreach (explode(';', $colors) as $value) {
            if ($value === '') {
                continue;
            }

            $parts = explode(',', $value);
            if (count($parts) <= 1) {
                continue;
            }

            $colorsRanking[$count] = array_replace(
                ['von' => '', 'bis' => '', 'color' => '', 'text' => ''],
                $colorsRanking[$count] ?? []
            );
            [
                $colorsRanking[$count]['von'],
                $colorsRanking[$count]['bis'],
                $colorsRanking[$count]['color'],
                $colorsRanking[$count]['text'],
            ] = array_pad($parts, 4, '');
            ++$count;
        }

        if (ComponentHelper::getParams('com_sportsmanagement')->get('show_debug_info_backend')) {
            self::administratorApplication()->enqueueMessage(
                __METHOD__ . ' colors_ranking entries: ' . count($colorsRanking),
                'notice'
            );
        }

        $this->form->setValue('colors_ranking', null, $colorsRanking);
    }

    /** Build the project and master template navigation selector. */
    private function buildTemplateSelector(TemplateModel $model): void
    {
        $masterId = !empty($this->project->master_template) ? (int) $this->project->master_template : -1;
        $templates = $model->getAllTemplatesList($this->project_id, $masterId);
        $this->lists['templates'] = HTMLHelper::_(
            'select.genericlist',
            $templates,
            'new_id',
            'class="form-select" onchange="Joomla.submitbutton(\'templates.changetemplate\')"',
            'value',
            'text',
            (int) ($this->item->id ?? 0)
        );
    }
    /** Resolve the active administrator application and validate its client. */
    private static function administratorApplication(): AdministratorApplication
    {
        /** @var AdministratorApplication $app */
        $app = Factory::getContainer()->get(AdministratorApplication::class);

        if (!$app->isClient('administrator')) {
            throw new \RuntimeException('SportsManagement template view requires the Joomla administrator application.', 500);
        }

        return $app;
    }

}
