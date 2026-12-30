<?php
/**
 * Native Joomla 5/6 frontend SportsManagement SIS handball view.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Site\View\Sishandball;

\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Site\Model\SishandballModel;
use Diddipoeler\Component\SportsManagement\Site\Service\SportsManagementSiteApplicationResolver;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Document\HtmlDocument;
use Joomla\CMS\Uri\Uri;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;

/** Native Joomla 5/6 frontend SIS handball view. */
final class HtmlView extends BaseHtmlView
{
    public $sis_getxmldatei = 0;
    public $sis_getschiedsrichter = 1;
    public $sis_getspielort = 1;
    public $linkresults = '';
    public $params;
    public $paramscomponent;
    public $sis_art = '';
    public $vereinsnummer = '';
    public $liganummer = '';
    public $tabelle = null;
    public $spielplan = null;
    public $statistik = null;
    public $article;
    public ?int $cacheTimestamp = null;

    /**
     * Prepare and render the configured SIS handball XML display.
     *
     * Resolves the Joomla site and component settings, validates the
     * native SishandballModel, builds the remote results URL and loads
     * league tables, fixture lists or statistics for the selected view.
     *
     * @param string|null $tpl Optional Joomla layout name.
     * @return void
     * @throws \RuntimeException If the SIS model is unavailable.
     */
    public function display($tpl = null): void
    {
        $app = SportsManagementSiteApplicationResolver::resolve();
        $params = $app->getParams();
        $paramsComponent = ComponentHelper::getParams('com_sportsmanagement');
        $model = $this->getModel();

        if (!$model instanceof SishandballModel) {
            throw new \RuntimeException('Sishandball view requires SishandballModel.', 500);
        }

        $xmlBaseUrl = (string) $paramsComponent->get('sis_xmllink', '');
        $clubNumber = (string) $paramsComponent->get('sis_meinevereinsnummer', '');
        $clubPassword = (string) $paramsComponent->get('sis_meinvereinspasswort', '');
        $leagueNumber = (string) $params->get('sis_liganummer', '');
        $requestedSisType = (string) $params->get('sis_art', '4');
        $sisType = in_array($requestedSisType, ['x', '1a'], true) ? '1' : $requestedSisType;

        $linkResults = $model->getLink(
            $clubNumber,
            $clubPassword,
            $leagueNumber,
            $sisType,
            $xmlBaseUrl
        );

        $this->sis_getxmldatei = (int) $params->get('sis_getxmldatei', 0);
        $this->sis_getschiedsrichter = (int) $params->get('sis_getschiedsrichter', 1);
        $this->sis_getspielort = (int) $params->get('sis_getspielort', 1);
        // The request URL contains the SIS password and must stay server-side.
        $this->linkresults = '';
        $this->params = $params;
        $this->paramscomponent = $paramsComponent;
        $this->sis_art = $sisType;
        $this->vereinsnummer = $clubNumber;
        $this->liganummer = $leagueNumber;
        $this->article = (object) ['title' => ''];

        if (in_array($sisType, ['4', '6', '7'], true)) {
            $this->tabelle = $model->getTabelle($linkResults, $leagueNumber, $sisType);
        }

        if (in_array($sisType, ['1', '2', '3', '10', '11'], true)) {
            $this->spielplan = $model->getSpielplan($linkResults, $leagueNumber, $sisType);
        }

        if (in_array($sisType, ['12', '12a'], true)) {
            $this->statistik = $model->getStatistik($linkResults, $leagueNumber);
        }

        $this->cacheTimestamp = $model->getCacheTimestamp();
        $document = $this->getDocument();
        if ($document instanceof HtmlDocument) {
            $document->getWebAssetManager()->useStyle('fontawesome');
            $document->getWebAssetManager()->registerAndUseStyle(
                'com_sportsmanagement.sis',
                Uri::root(true) . '/components/com_sportsmanagement/assets/css/sis.css'
            );
        }

        parent::display($tpl);
    }
}
