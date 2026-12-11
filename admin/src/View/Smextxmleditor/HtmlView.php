<?php
/**
 * Native Joomla 5/6 administrator editor view for extended XML/PHP files.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Administrator\View\Smextxmleditor;

\defined('_JEXEC') or die;

use Joomla\CMS\Application\AdministratorApplication;
use Joomla\CMS\Factory;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\CMS\Toolbar\ToolbarHelper;

/** Native Joomla 5/6 administrator editor view for extended XML/PHP files. */
final class HtmlView extends BaseHtmlView
{
    public $form;
    public $source;
    public $state;
    public string $file_name = '';

    public function display($tpl = null): void
    {
        $app = self::administratorApplication();
        $app->getInput()->set('hidemainmenu', true);

        $this->file_name = $app->getInput()->getString('file_name');
        $model = $this->getModel();
        if (!$model instanceof \Diddipoeler\Component\SportsManagement\Administrator\Model\SmextxmleditorModel) {
            throw new \RuntimeException('Smextxmleditor view requires SmextxmleditorModel.', 500);
        }

        $this->form = $model->getForm();
        $this->source = $model->getSource();
        $this->state = $model->getState();

        if ($errors = $model->getErrors()) {
            throw new \RuntimeException(implode("\n", $errors), 500);
        }

        if (!$this->form) {
            throw new \RuntimeException('Extended source form could not be loaded.', 500);
        }

        if ($this->file_name === '' && !empty($this->source->filename)) {
            $this->file_name = (string) $this->source->filename;
        }

        ToolbarHelper::title($this->file_name, 'xml-edit');
        ToolbarHelper::apply('smextxmleditor.apply');
        ToolbarHelper::save('smextxmleditor.save');
        ToolbarHelper::cancel('smextxmleditor.cancel', 'JTOOLBAR_CLOSE');

        parent::display($tpl);
    }

    private static function administratorApplication(): AdministratorApplication
    {
        /** @var AdministratorApplication $app */
        $app = Factory::getContainer()->get(AdministratorApplication::class);

        if (!$app->isClient('administrator')) {
            throw new \RuntimeException('SportsManagement extended XML editor requires the Joomla administrator application.', 500);
        }

        return $app;
    }
}
