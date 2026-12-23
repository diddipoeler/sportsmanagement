<?php
/**
 * Native Joomla 5/6 frontend SportsManagement Editclub view.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Site\View\Editclub;

\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Site\Helper\ExtendedFormHelper;
use Diddipoeler\Component\SportsManagement\Site\Model\EditclubModel;
use Diddipoeler\Component\SportsManagement\Site\Service\FrontendEntityEditContext;
use Diddipoeler\Component\SportsManagement\Site\View\SportsManagementHtmlView;
use Joomla\CMS\Document\HtmlDocument;
use Joomla\CMS\Form\Form;

/** Joomla 5/6 frontend view for club editing. */
final class HtmlView extends SportsManagementHtmlView
{
    public object $item;
    public Form|false $form;
    public Form|false $extended = false;
    public array $lists = [];
    public int $cfg_which_media_tool = 0;
    public int $projectId = 0;
    public int $clubId = 0;

    /**
     * Prepare and render the frontend club editing form.
     *
     * Require the native club model, load and validate the Joomla form,
     * normalise historic date and team-merge fields, resolve extended
     * form data and request context, and enable validation and geocoding
     * scripts using Joomla's WebAssetManager before rendering.
     *
     * @param string|null $tpl Optional Joomla layout template suffix.
     * @return void The parent view outputs the club editor.
     * @throws \RuntimeException When the club model or form is unavailable.
     */
    public function display($tpl = null)
    {
        FrontendEntityEditContext::assertAccess($this->app, true);
        $model = $this->getModel();

        if (!$model instanceof EditclubModel) {
            throw new \RuntimeException('EditclubModel is unavailable.', 500);
        }

        $this->item = $model->getData();
        $this->form = $model->getForm();

        if (!$this->form) {
            throw new \RuntimeException('Editclub form is unavailable.', 500);
        }

        $this->normaliseDates();
        $this->item->merge_teams = explode(',', (string) ($this->item->merge_teams ?? ''));
        $this->extended = ExtendedFormHelper::load((string) ($this->item->extended ?? ''), 'club');
        $this->cfg_which_media_tool = (int) $this->params->get('cfg_which_media_tool', 0);
        $this->projectId = FrontendEntityEditContext::positiveId($this->input->get('p', 0, 'raw'));
        $this->clubId = FrontendEntityEditContext::positiveId($this->input->get('cid', (int) ($this->item->id ?? 0), 'raw'));

        $document = $this->getDocument();

        if ($document instanceof HtmlDocument) {
            $webAssetManager = $document->getWebAssetManager();
            $webAssetManager->useScript('form.validate');
            // Multiple edit forms or layout overrides may share an asset
            // registry. Register only missing scripts and activate both.
            foreach ([
                'com_sportsmanagement.editclub' => 'editclub.js',
                'com_sportsmanagement.editclub-geocode' => 'editgeocode.js',
            ] as $assetName => $filename) {
                if (!$webAssetManager->assetExists('script', $assetName)) {
                    $webAssetManager->registerScript(
                        $assetName,
                        'components/com_sportsmanagement/assets/js/' . $filename,
                        ['version' => 'auto'],
                        ['defer' => true],
                        ['core']
                    );
                }

                $webAssetManager->useScript($assetName);
            }
        }

        parent::display($tpl);
    }

    /**
     * Normalise the club foundation and dissolution dates in the edit form.
     *
     * Convert legacy zero dates on existing clubs into empty form values,
     * and clear both date fields for newly created clubs. This prevents
     * invalid MySQL zero dates from appearing in Joomla date controls.
     *
     * @return void The loaded club record and form values are updated.
     */
    private function normaliseDates(): void
    {
        if ((int) ($this->item->id ?? 0) > 0) {
            if (($this->item->founded ?? '') === '0000-00-00') {
                $this->item->founded = '';
                $this->form->setValue('founded', null, '');
            }

            if (($this->item->dissolved ?? '') === '0000-00-00') {
                $this->item->dissolved = '';
                $this->form->setValue('dissolved', null, '');
            }

            return;
        }

        $this->form->setValue('founded', null, '');
        $this->form->setValue('dissolved', null, '');
    }
}
