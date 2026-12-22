<?php
/**
 * Native Joomla 5/6 scoresheet PDF response for historical HTML URLs.
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Site\View\Scoresheet;

\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Site\Model\ScoresheetModel;
use Diddipoeler\Component\SportsManagement\Site\Service\ScoresheetPdfService;
use Diddipoeler\Component\SportsManagement\Site\Service\SiteModelFactory;
use Diddipoeler\Component\SportsManagement\Site\Service\SportsManagementSiteApplicationResolver;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;

final class HtmlView extends BaseHtmlView
{
    /** Render the filled match form directly, without Joomla HTML or template chrome. */
    public function display($tpl = null)
    {
        $model = $this->getModel();

        if (!$model instanceof ScoresheetModel) {
            throw new \RuntimeException('Scoresheet model unavailable.', 500);
        }

        $app = SportsManagementSiteApplicationResolver::resolve();
        $input = $app->getInput();
        $selector = SiteModelFactory::requestDatabaseMode($app);
        $matches = $model->getMatch($input->getInt('mid', 0), $selector);

        if (!is_array($matches) || !is_object($matches[0] ?? null)) {
            throw new \RuntimeException(Text::_('JGLOBAL_NO_MATCHING_RESULTS'), 404);
        }

        $match = $matches[0];
        $home = $model->getTeamPlayer($match->team1_id, $match->season_id, $selector);
        $away = $model->getTeamPlayer($match->team2_id, $match->season_id, $selector);
        $body = ScoresheetPdfService::render($match, is_array($home) ? $home : [], is_array($away) ? $away : []);

        $app->setHeader('Content-Type', 'application/pdf', true);
        $app->setHeader('Content-Disposition', 'inline; filename="doc.pdf"', true);
        $app->setHeader('Cache-Control', 'private, no-store', true);
        $app->sendHeaders();
        echo $body;
        $app->close();
    }
}
