<?php
/**
 * Native Joomla 5/6 administrator SportsManagement League edit view.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Administrator\View\League;

\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Administrator\Model\LeagueModel;
use Joomla\CMS\Application\AdministratorApplication;
use Joomla\CMS\Document\HtmlDocument;
use Joomla\CMS\Factory;
use Joomla\CMS\Form\Form;
use Joomla\CMS\Form\FormFactoryInterface;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Log\Log;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\CMS\Toolbar\ToolbarHelper;
use Joomla\Registry\Registry;

/** Native Joomla 5/6 administrator edit view for a league. */
final class HtmlView extends BaseHtmlView
{
    public $form;
    public $item;
    public $state;
    public array $logohistory = [];
    public array $extraFields = [];
    public ?Form $extended = null;
    public ?Form $extendeduser = null;
    public ?Form $logoHistoryForm = null;

    /**
     * Prepare and render the Joomla 5/6 administrator league editor.
     *
     * Loads the active league form and record, resets legacy placeholder
     * dates, populates request-scoped sports and age-group selectors, and
     * attaches logo history and optional extended forms. Registers editor
     * assets and toolbar actions before delegating to Joomla's HTML view.
     * Internal model errors are logged by count rather than exposed as SQL
     * statements or filesystem details in an administrator error page.
     *
     * @param mixed $tpl Optional Joomla layout template override.
     * @return void
     * @throws \RuntimeException When the league form or model fails to load.
     */
    public function display($tpl = null)
    {
        $app = self::administratorApplication();
        $app->getInput()->set('hidemainmenu', true);

        $model = $this->getModel();

        if (!$model instanceof LeagueModel) {
            throw new \RuntimeException('League view requires LeagueModel.', 500);
        }

        $this->form = $model->getForm();
        $this->item = $model->getItem();
        $this->state = $model->getState();

        if ($errors = $model->getErrors()) {
            // Model errors may include SQL or driver details: keep them private.
            Log::add(
                __METHOD__ . ': league model reported ' . count((array) $errors) . ' errors.',
                Log::ERROR,
                'com_sportsmanagement'
            );
            throw new \RuntimeException(Text::_('JERROR_AN_ERROR_HAS_OCCURRED'), 500);
        }

        if (!$this->form instanceof Form || !is_object($this->item)) {
            throw new \RuntimeException('League form could not be loaded.', 500);
        }

        $leagueId = (int) ($this->item->id ?? 0);

        foreach (['founded', 'dissolved'] as $field) {
            $value = trim((string) ($this->item->{$field} ?? ''));

            if ($leagueId <= 0 || $value === '0000-00-00') {
                $this->form->setValue($field, null, '');
                $this->item->{$field} = '';
            }
        }

        if ($leagueId <= 0) {
            $country = (string) $app->getUserState('com_sportsmanagement.leaguenation', '');

            if ($country !== '') {
                $this->form->setValue('country', null, $country);
            }
        }

        $this->form->setValue(
            'sports_type_id',
            'request',
            (int) ($this->item->sports_type_id ?? 0)
        );
        $this->form->setValue(
            'agegroup_id',
            'request',
            (int) ($this->item->agegroup_id ?? 0)
        );

        if ($leagueId > 0) {
            $this->logohistory = $model->getlogohistoryLeague($leagueId);
        }
        $this->extraFields = $model->getEditorExtraFields($leagueId, 'league');

        $this->extended = $this->loadExtendedForm(
            'extended',
            JPATH_ADMINISTRATOR . '/components/com_sportsmanagement/assets/extended/league.xml',
            (string) ($this->item->extended ?? '')
        );
        $this->extendeduser = $this->loadExtendedForm(
            'extendeduser',
            JPATH_ADMINISTRATOR . '/components/com_sportsmanagement/assets/extendeduser/league.xml',
            (string) ($this->item->extendeduser ?? '')
        );
        $this->logoHistoryForm = $this->loadLogoHistoryForm();

        if ($this->logoHistoryForm && !empty($this->item->picture)) {
            $this->logoHistoryForm->setValue('league_logo_history', null, (string) $this->item->picture);
        }

        $this->registerLeagueScript();

        $isNew = $leagueId <= 0;
        ToolbarHelper::title(
            Text::_($isNew ? 'COM_SPORTSMANAGEMENT_ADMIN_LEAGUE_ADD_NEW' : 'COM_SPORTSMANAGEMENT_ADMIN_LEAGUE_EDIT'),
            'league'
        );
        ToolbarHelper::apply('league.apply');
        ToolbarHelper::save('league.save');
        ToolbarHelper::save2new('league.save2new');
        ToolbarHelper::save2copy('league.save2copy');
        ToolbarHelper::cancel('league.cancel', $isNew ? 'JTOOLBAR_CANCEL' : 'JTOOLBAR_CLOSE');

        parent::display($tpl);
    }

    /**
     * Enable native validation and the league editor's JavaScript asset.
     *
     * Only HTML documents receive assets. Multiple editor instances may
     * share a document, so the script is registered once with its Joomla core
     * and form validation dependencies, then activated for each render.
     *
     * @return void
     */
    private function registerLeagueScript(): void
    {
        $document = $this->getDocument();

        if (!$document instanceof HtmlDocument) {
            return;
        }

        $assets = $document->getWebAssetManager();
        $assets->useScript('form.validate');

        $assetName = 'com_sportsmanagement.admin.league';

        if (!$assets->assetExists('script', $assetName)) {
            $assets->registerScript(
                $assetName,
                'administrator/components/com_sportsmanagement/assets/js/league.js',
                ['version' => 'auto'],
                ['defer' => true],
                ['core', 'form.validate']
            );
        }

        $assets->useScript($assetName);
    }

    /**
     * Load one optional league-specific extended configuration form.
     *
     * Checks the XML definition, parses previously saved Registry values and
     * binds them through Joomla's FormFactoryInterface. When malformed XML
     * or stored data triggers an exception, logs only the exception class,
     * displays a generic warning and keeps the main league editor usable.
     *
     * @param string $group Extended configuration group identifier.
     * @param string $path Installed XML form definition path.
     * @param string $stored Saved JSON or Registry configuration.
     * @return Form|null Bound extended form or null when unavailable.
     */
    private function loadExtendedForm(string $group, string $path, string $stored): ?Form
    {
        if (!is_file($path)) {
            return null;
        }

        try {
            $registry = new Registry();

            if ($stored !== '') {
                $registry->loadString($stored);
            }

            $form = $this->createForm(
                'com_sportsmanagement.league.' . $group,
                ['control' => $group]
            );

            if (!$form->loadFile($path, false, '/config')) {
                return null;
            }

            $form->bind($registry);

            return $form;
        } catch (\Throwable $e) {
            Log::add(
                __METHOD__ . ': optional league form unavailable (' . get_class($e) . ').',
                Log::WARNING,
                'com_sportsmanagement'
            );
            self::administratorApplication()->enqueueMessage(
                Text::_('JERROR_AN_ERROR_HAS_OCCURRED'),
                'warning'
            );

            return null;
        }
    }

    /**
     * Load the optional league logo-history form from the administrator.
     *
     * Creates a Joomla form only when the packaged XML exists, and returns
     * null after an isolated error instead of exposing internal exception
     * messages to administrators.
     *
     * @return Form|null Logo-history form, if safely constructed.
     */
    private function loadLogoHistoryForm(): ?Form
    {
        $path = JPATH_ADMINISTRATOR . '/components/com_sportsmanagement/forms/leaguelogohistory.xml';

        if (!is_file($path)) {
            return null;
        }

        try {
            $form = $this->createForm(
                'com_sportsmanagement.leaguelogohistory',
                ['control' => '']
            );

            return $form->loadFile($path, false) ? $form : null;
        } catch (\Throwable $e) {
            Log::add(
                __METHOD__ . ': optional league form unavailable (' . get_class($e) . ').',
                Log::WARNING,
                'com_sportsmanagement'
            );
            self::administratorApplication()->enqueueMessage(
                Text::_('JERROR_AN_ERROR_HAS_OCCURRED'),
                'warning'
            );

            return null;
        }
    }

    /**
     * Resolve and validate Joomla's active administrator application.
     *
     * Retrieves the typed AdministratorApplication from the service
     * container and prevents league editing under other Joomla clients.
     *
     * @return AdministratorApplication Active Joomla administrator client.
     * @throws \RuntimeException When called outside the backend.
     */
    private static function administratorApplication(): AdministratorApplication
    {
        /** @var AdministratorApplication $app */
        $app = Factory::getContainer()->get(AdministratorApplication::class);

        if (!$app->isClient('administrator')) {
            throw new \RuntimeException('SportsManagement league view requires the Joomla administrator application.', 500);
        }

        return $app;
    }

    /**
     * Create a new league-related form using Joomla's injected form factory.
     *
     * The shared form factory preserves core Joomla 5/6 form events and
     * service configuration for extended league and logo-history forms.
     *
     * @param string $name Unique Joomla form identifier.
     * @param array $options Creation options including the control group.
     * @return Form Form instance ready to load its XML definition.
     */
    private function createForm(string $name, array $options): Form
    {
        return Factory::getContainer()
            ->get(FormFactoryInterface::class)
            ->createForm($name, $options);
    }
}
