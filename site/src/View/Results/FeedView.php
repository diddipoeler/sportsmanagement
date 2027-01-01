<?php
/**
 * RSS/Atom feed of the current round of a project.
 *
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) 2026 SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Site\View\Results;

\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Site\Model\ResultsModel;
use Joomla\CMS\Document\Feed\FeedItem;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\View\AbstractView;
use Joomla\CMS\Router\Route;

/** Feed counterpart of the results page, so its RSS link resolves. */
final class FeedView extends AbstractView
{
    /**
     * Add one feed item per fixture shown on the results page.
     *
     * @param   string|null  $tpl  Unused, feeds have no layout.
     *
     * @return  void
     * @throws  \RuntimeException  If the project does not exist.
     */
    public function display($tpl = null): void
    {
        /** @var ResultsModel $model */
        $model = $this->getModel();
        $project = $model instanceof ResultsModel ? $model->getProject() : null;

        if (!$project) {
            throw new \RuntimeException(Text::_('JGLOBAL_RESOURCE_NOT_FOUND'), 404);
        }

        $document = $this->getDocument();
        $document->setTitle(Text::_('COM_SPORTSMANAGEMENT_RESULTS_PAGE_TITLE') . ': ' . (string) $project->name);
        $document->link = Route::_('index.php?option=com_sportsmanagement&view=results&p=' . (int) $project->id);

        $teams = $model->getProjectTeamsIndexed(0);
        $timezone = new \DateTimeZone(Factory::getApplication()->get('offset', 'UTC'));

        foreach ((array) $model->getData() as $match) {
            $home = (string) ($teams[(int) ($match->projectteam1_id ?? 0)]->name ?? '');
            $away = (string) ($teams[(int) ($match->projectteam2_id ?? 0)]->name ?? '');

            if ($home === '' && $away === '') {
                continue;
            }

            $item = new FeedItem();
            $item->title = $home . ' - ' . $away;

            if (($match->team1_result ?? null) !== null && ($match->team2_result ?? null) !== null) {
                $item->title .= ' ' . (float) $match->team1_result . ':' . (float) $match->team2_result;
            }

            $item->link = $document->link;
            $item->description = htmlspecialchars($item->title, ENT_QUOTES, 'UTF-8');

            $date = (string) ($match->match_date ?? '');

            if ($date !== '' && !str_starts_with($date, '0000')) {
                // match_date holds local time; feeds expect an absolute point in time.
                $item->date = (new \DateTimeImmutable($date, $timezone))->format(DATE_RFC2822);
            }

            // Two fixtures may share title and link; readers tell them apart by the identifier.
            $item->guid = $document->link . '#match-' . (int) ($match->id ?? 0);

            $document->addItem($item);
        }
    }
}
