<?php
/**
 * Native Joomla 5/6 administrator edit view for a project round.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Administrator\View\Round;

\defined('_JEXEC') or die;

use Joomla\CMS\Application\AdministratorApplication;
use Joomla\CMS\Factory;
use Diddipoeler\Component\SportsManagement\Administrator\Model\RoundModel;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\CMS\Toolbar\ToolbarHelper;

/** Native Joomla 5/6 administrator edit view for a project round. */
final class HtmlView extends BaseHtmlView
{
    public $form;
    public $item;
    public $state;
    public int $project_id = 0;
    public int $project_art_id = 0;
    public int $project = 0;

    /**
     * Render the native round editing form.
     * @param mixed $tpl Optional template suffix.
     * @return void
     */
    public function display($tpl = null)
    {
        $app = self::administratorApplication();
        $input = $app->getInput();
        $input->set('hidemainmenu', true);

        $model = $this->getModel();
        if (!$model instanceof RoundModel) {
            throw new \RuntimeException('Round view requires RoundModel.', 500);
        }
        $this->form = $model->getForm();
        $this->item = $model->getItem();
        $this->state = $model->getState();

        if ($errors = $model->getErrors()) {
            throw new \RuntimeException(implode("\n", $errors), 500);
        }

        if (!$this->form) {
            throw new \RuntimeException('Round form could not be loaded.', 500);
        }

        $this->project_id = (int) $app->getUserState(
            'com_sportsmanagement.pid',
            $input->getInt('pid', (int) ($this->item->project_id ?? 0))
        );
        $this->project_art_id = (int) $app->getUserState('com_sportsmanagement.project_art_id', 0);
        $this->project = $this->project_id;

        if ($this->project_id > 0) {
            $app->setUserState('com_sportsmanagement.pid', $this->project_id);
            $input->set('pid', $this->project_id);
            $this->form->setValue('project_id', null, $this->project_id);
        }

        $isNew = empty($this->item->id);
        $today = date('Y-m-d');

        if ($isNew) {
            $this->form->setValue('round_date_first', null, $today);
            $this->form->setValue('round_date_last', null, $today);
            $this->form->setValue('name', null, 'Spieltag');
            $this->form->setValue('roundcode', null, '1');
            // The schema uses nullable DATE columns; do not initialise
            // newly created round objects with legacy zero-date sentinels.
            $this->item->round_date_first = null;
            $this->item->round_date_last = null;
        } else {
            if ((string) ($this->item->round_date_first ?? '') === '0000-00-00') {
                $this->form->setValue('round_date_first', null, $today);
            }

            if ((string) ($this->item->round_date_last ?? '') === '0000-00-00') {
                $this->form->setValue('round_date_last', null, $today);
            }
        }

        ToolbarHelper::title(
            Text::_($isNew ? 'COM_SPORTSMANAGEMENT_ADMIN_ROUND_NEW' : 'COM_SPORTSMANAGEMENT_ADMIN_ROUND_EDIT'),
            'round'
        );
        ToolbarHelper::apply('round.apply');
        ToolbarHelper::save('round.save');
        ToolbarHelper::save2new('round.save2new');
        ToolbarHelper::save2copy('round.save2copy');
        ToolbarHelper::cancel('round.cancel', $isNew ? 'JTOOLBAR_CANCEL' : 'JTOOLBAR_CLOSE');

        parent::display($tpl);
    }

    /**
     * Resolve the administrator application for the round editor.
     * @return AdministratorApplication
     */
    private static function administratorApplication(): AdministratorApplication
    {
        /** @var AdministratorApplication $app */
        $app = Factory::getContainer()->get(AdministratorApplication::class);

        if (!$app->isClient('administrator')) {
            throw new \RuntimeException('SportsManagement round view requires the Joomla administrator application.', 500);
        }

        return $app;
    }
}
