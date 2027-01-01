<?php
/**
 * RSS/Atom feed of a club's match plan.
 *
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) 2026 SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Site\View\Clubplan;

\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Site\Model\ClubplanModel;
use Diddipoeler\Component\SportsManagement\Site\Helper\MatchFeedHelper;
use Joomla\CMS\Document\Feed\FeedItem;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\View\AbstractView;

/** Feed counterpart of the club plan page, so its RSS link resolves. */
final class FeedView extends AbstractView
{
    /**
     * Add one feed item per fixture of the club plan.
     *
     * @param   string|null  $tpl  Unused, feeds have no layout.
     *
     * @return  void
     * @throws  \RuntimeException  If neither club nor project is selected.
     */
    public function display($tpl = null): void
    {
        /** @var ClubplanModel $model */
        $model = $this->getModel();
        $club = $model instanceof ClubplanModel ? $model->getClub() : null;

        // Without a selection the query would return every match of the installation.
        if (!$model instanceof ClubplanModel || (!$club && (ClubplanModel::$clubid > 0 || ClubplanModel::$project_id <= 0))) {
            throw new \RuntimeException(Text::_('JGLOBAL_RESOURCE_NOT_FOUND'), 404);
        }

        $document = $this->getDocument();
        $document->setTitle(trim(Text::_('COM_SPORTSMANAGEMENT_CLUBPLAN_TITLE') . ': ' . (string) ($club->name ?? ''), ': '));
        $timezone = (string) Factory::getApplication()->get('offset', 'UTC');

        foreach ($model->getAllMatches('ASC', 0) as $match) {
            $item = new FeedItem();
            $item->title = (string) ($match->tname1 ?? '') . ' - ' . (string) ($match->tname2 ?? '');

            if (($match->team1_result ?? null) !== null && ($match->team2_result ?? null) !== null) {
                $item->title .= ' ' . (float) $match->team1_result . ':' . (float) $match->team2_result;
            }

            $item->link = MatchFeedHelper::resultsLink((int) ($match->project_id ?? 0),
                (int) ($match->roundid ?? 0), (int) ($match->division_id ?? 0), ClubplanModel::$cfg_which_database);
            $item->description = htmlspecialchars(
                implode(', ', array_filter([(string) ($match->project_name ?? ''), (string) ($match->pl_name ?? '')])),
                ENT_QUOTES,
                'UTF-8'
            );

            $date = MatchFeedHelper::date((string) ($match->match_date ?? ''), $timezone);
            if ($date !== null) {
                $item->date = $date;
            }

            $item->guid = $item->link . '#match-' . (int) ($match->id ?? 0);

            $document->addItem($item);
        }
    }
}
