<?php
/**
 * Native match report view prepared for controlled Joomla 5/6 migration.
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Site\View\Matchreport;

\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Site\Model\MatchreportModel;
use Diddipoeler\Component\SportsManagement\Site\Service\MatchReportDataService;
use Diddipoeler\Component\SportsManagement\Site\Service\MatchReportExtendedService;
use Diddipoeler\Component\SportsManagement\Site\View\SportsManagementProjectHtmlView;
use Joomla\CMS\Document\HtmlDocument;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Uri\Uri;

final class HtmlView extends SportsManagementProjectHtmlView
{
    use MatchReportPresentationTrait;

    public ?MatchreportModel $model = null;
    public $jinput;
    public ?object $match = null;
    public ?object $team1 = null;
    public ?object $team2 = null;
    public ?object $team1_club = null;
    public ?object $team2_club = null;
    public ?object $round = null;
    public ?object $playground = null;
    public ?object $match_article = null;
    public array $matchsingle = [];
    public array $matchplayerpositions = [];
    public array $matchplayers = [];
    public array $matchstaffpositions = [];
    public array $matchstaffs = [];
    public array $matchrefereepositions = [];
    public array $matchreferees = [];
    public array $matchcommentary = [];
    public array $substitutes = [];
    public array $eventtypes = [];
    public array $matchevents = [];
    public array $stats = [];
    public array $playerstats = [];
    public array $staffstats = [];
    public array $schemahome = [];
    public array $schemaaway = [];
    public array $output = [];
    public ?array $matchimages = null;
    public string $newmatchtext = '';
    public string $oldmatchtext = '';
    public string $formation1 = '4231';
    public string $formation2 = '4231';
    public string $youtube = '';
    public object|false $extended = false;
    public object|false $extended2 = false;
    public int $playgroundheight = 0;

    /**
     * Prepare the native view using the shared report services and existing layouts.
     * Retain a temporary input alias for templates not yet fully migrated.
     */
    protected function prepareView(): void
    {
        $model = $this->getModel();
        if (!$model instanceof MatchreportModel) {
            throw new \RuntimeException('Matchreport view requires MatchreportModel.', 500);
        }
        $this->model = $model;
        $this->jinput = $this->input;
        $data = (new MatchReportDataService())->load(
            $model, $model->getMatchId(), $this->project, $this->config
        );
        foreach ($data as $property => $value) {
            $this->{$property} = $value;
        }

        $title = Text::_('COM_SPORTSMANAGEMENT_MATCHREPORT_PAGE_TITLE');
        if ($this->match && $this->project) {
            foreach ((new MatchReportExtendedService())->load($model, $this->match) as $property => $value) {
                $this->{$property} = $value;
            }
            if (!empty($this->config['show_pictures'])) {
                $pictures = $model->getMatchPictures('matchreport/' . (int) $this->match->id);
                $this->matchimages = $pictures ?: null;
            }
            if ($this->team1 && $this->team2) {
                $title .= ': ' . (string) ($this->team1->name ?? '') . ' '
                    . Text::_('COM_SPORTSMANAGEMENT_NEXTMATCH_VS') . ' '
                    . (string) ($this->team2->name ?? '');
            }
        }
        $this->headertitle = $title;
        $document = $this->getDocument();
        if ($document instanceof HtmlDocument) {
            $document->getWebAssetManager()->useStyle('fontawesome');
        }
        $document->setTitle($title);
        if ($document instanceof HtmlDocument) {
            $document->getWebAssetManager()->registerAndUseStyle(
                'com_sportsmanagement.matchreport',
                Uri::root(true) . '/components/com_sportsmanagement/assets/css/matchreport.css',
                ['version' => 'auto']
            );
        }
    }
}
