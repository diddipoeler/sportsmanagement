<?php
/**
 * SportsManagement legacy comments compatibility bridge for Joomla 5/6.
 *
 * @version    5.6.0
 * @author     diddipoeler, stony, svdoldie und donclumsy (diddipoeler@gmx.de)
 * @copyright  Copyright: © 2013-2023 Fussball in Europa http://fussballineuropa.de/ All rights reserved.
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
\defined('_JEXEC') or die;

require_once dirname(__DIR__) . '/src/Helper/LegacyCommentsFacade.php';

foreach ([
    'sportsmanagementModelComments' => \Diddipoeler\Component\SportsManagement\Site\Helper\LegacyCommentsFacade::class,
    'sportsmanagementModelCommentsKunena' => \Diddipoeler\Component\SportsManagement\Site\Helper\LegacyCommentsKunena::class,
    'sportsmanagementModelCommentsJSMJComments' => \Diddipoeler\Component\SportsManagement\Site\Helper\LegacyCommentsJComments::class,
] as $legacy => $native) {
    if (!class_exists($legacy, false)) {
        class_alias($native, $legacy);
    }
}
