<?php
/**
 * SportsManagement ein Programm zur Verwaltung für alle Sportarten
 * @version    5.6.0
 * @package    Sportsmanagement
 * @subpackage matchreport
 * @file       view.html.php
 * @author     diddipoeler, stony, svdoldie und donclumsy (diddipoeler@gmx.de)
 * @copyright  Copyright: © 2013-2023 Fussball in Europa http://fussballineuropa.de/ All rights reserved.
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
\defined('_JEXEC') or die;

use Joomla\CMS\Document\HtmlDocument;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Uri\Uri;

/**
 * sportsmanagementViewMatchReport
 *
 * @package
 * @author
 * @copyright diddi
 * @version   2014
 * @access    public
 */
class sportsmanagementViewMatchReport extends sportsmanagementView
{
    use \Diddipoeler\Component\SportsManagement\Site\View\Matchreport\MatchReportPresentationTrait;

    /**
     * sportsmanagementViewMatchReport::init()
     *
     * @return void
     */
    public function init()
    {
        $this->playgroundheight = 0;

        $matchId = $this->jinput->getInt('mid', 0);
        $project = $this->model->getProject();

        if ($project) {
            $this->project = $project;
        }

        $data = (new \Diddipoeler\Component\SportsManagement\Site\Service\MatchReportDataService())->load(
            $this->model, $matchId, is_object($project) ? $project : null, $this->config
        );
        foreach ($data as $property => $value) {
            $this->{$property} = $value;
        }
        if (!$this->match || !$project) {
            $this->document->setTitle(Text::_('COM_SPORTSMANAGEMENT_MATCHREPORT_PAGE_TITLE'));
            return;
        }

        $this->extended = sportsmanagementHelper::getExtended((string) ($this->match->extended ?? ''), 'match', 'ini', true);
        $this->extended2 = sportsmanagementHelper::getExtended((string) ($this->match->extended ?? ''), 'match');
        $this->formation1 = $this->extended2 ? $this->extended2->getValue('formation1') : null;
        $this->formation2 = $this->extended2 ? $this->extended2->getValue('formation2') : null;
        $this->youtube = $this->extended2 ? $this->extended2->getValue('youtube') : null;

        if (!$this->formation1) {
            $this->formation1 = '4231';
        }

        if (!$this->formation2) {
            $this->formation2 = '4231';
        }

        $this->schemahome = $this->model->getPlaygroundSchema($this->formation1, 'heim');
        $this->schemaaway = $this->model->getPlaygroundSchema($this->formation2, 'gast');

        if (!empty($this->config['show_pictures'])) {
            $folder = 'matchreport/' . $this->match->id;
            $images = $this->model->getMatchPictures($folder);

            if ($images) {
                $this->matchimages = $images;
            }
        }

        /** Set page title */
        $pageTitle = Text::_('COM_SPORTSMANAGEMENT_MATCHREPORT_PAGE_TITLE');

        if ($this->team1 && $this->team2) {
            $pageTitle .= ': ' . $this->team1->name . ' ' . Text::_('COM_SPORTSMANAGEMENT_NEXTMATCH_VS') . ' ' . $this->team2->name;
        }

        $this->document->setTitle($pageTitle);
        $view = $this->jinput->getCmd('view', 'matchreport');
        if ($this->document instanceof HtmlDocument) {
            $this->document->getWebAssetManager()->registerAndUseStyle(
                'com_sportsmanagement.' . $view,
                'components/' . $this->option . '/assets/css/' . $view . '.css',
                ['version' => 'auto']
            );
        }
    }

}
