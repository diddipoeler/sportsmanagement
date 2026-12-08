<?php
/**
 * SportsManagement Joomla 5/6 native implementation.
 * @version 5.6.0
 * @author SportsManagement contributors
 * @copyright Copyright (C) SportsManagement contributors
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Site\View\Ical;

\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Site\Helper\FixtureCalendarHelper;
use Diddipoeler\Component\SportsManagement\Site\Model\IcalModel;
use Diddipoeler\Component\SportsManagement\Site\Service\SportsManagementSiteApplicationResolver;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\CMS\Uri\Uri;

/** Native fixture calendar download for historical HTML-format URLs. */
final class HtmlView extends BaseHtmlView
{
    /** Serve the published project fixture calendar directly without appending an HTML page. */
    public function display($tpl = null)
    {
        $model = $this->getModel();
        if (!$model instanceof IcalModel) {
            throw new \RuntimeException('iCalendar model unavailable.', 500);
        }
        $app = SportsManagementSiteApplicationResolver::resolve();
        $input = $app->getInput();
        $project = $model->getProject();
        if (!$project || (int) ($project->published ?? 0) !== 1) {
            throw new \RuntimeException('Project unavailable.', 404);
        }
        $selector = $input->get('cfg_which_database', 0, 'raw');
        $matches = $model->getResultsPlan($input->get('p', 0, 'raw'), $input->get('tid', 0, 'raw'),
            $input->get('division', 0, 'raw'), $input->get('playground', 0, 'raw'), 'ASC', $selector);
        if ($matches === false) {
            throw new \RuntimeException('Calendar unavailable.', 500);
        }
        $body = FixtureCalendarHelper::render($matches, $project, Uri::root() . ':' . (int) $selector . ':' . (int) $project->id, time());
        $app->setHeader('Content-Type', 'text/calendar; charset=utf-8', true);
        $app->setHeader('Content-Disposition', 'attachment; filename="sportsmanagement.ics"', true);
        $app->setHeader('Cache-Control', 'private, no-store', true);
        $app->sendHeaders();
        echo $body;
        $app->close();
    }
}
