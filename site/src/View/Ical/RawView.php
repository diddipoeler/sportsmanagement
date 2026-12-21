<?php
/**
 * SportsManagement Joomla 5/6 file metadata.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Diddipoeler\Component\SportsManagement\Site\View\Ical;

\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Site\Model\EventModel;
use Diddipoeler\Component\SportsManagement\Site\Service\SiteModelFactory;
use Diddipoeler\Component\SportsManagement\Site\Service\SportsManagementSiteApplicationResolver;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;

/**
 * Native Joomla 5/6 raw view for one authorised calendar event.
 *
 * Keeps the historical EventModel data contract while using Joomla's
 * native component MVC factory rather than manually constructing its model.
 */
final class RawView extends BaseHtmlView
{
    public ?array $event = null;

    /**
     * Render an individual Google Calendar event via the Joomla 5/6 raw view.
     *
     * The iCal event endpoint historically uses EventModel rather than the
     * fixture-oriented IcalModel. Resolve the native model using Joomla's
     * component factory and validated request database mode, then attach it
     * to the raw view and expose its authorised event data to the layout.
     * A missing model or database service fails before rendering.
     *
     * @param string|null $tpl Optional raw layout template suffix.
     * @return void
     * @throws \RuntimeException When Joomla's database service is invalid.
     */
    public function display($tpl = null)
    {
        $model = SiteModelFactory::create(
            SportsManagementSiteApplicationResolver::resolve(),
            EventModel::class
        );
        $this->setModel($model, true);
        $this->event = $model->getGCalendar();

        parent::display($tpl);
    }
}
