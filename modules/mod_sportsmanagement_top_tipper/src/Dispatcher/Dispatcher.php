<?php
/**
 * Joomla 5/6 dispatcher for the SportsManagement Top Tipper module.
 *
 * @version    5.6.0
 * @author     diddipoeler, stony, svdoldie und donclumsy (diddipoeler@gmx.de)
 * @copyright  Copyright: © 2013-2023 Fussball in Europa http://fussballineuropa.de/ All rights reserved.
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Module\SportsManagementTopTipper\Site\Dispatcher;

\defined('_JEXEC') or die;

use Joomla\CMS\Dispatcher\AbstractModuleDispatcher;
use Joomla\CMS\Document\HtmlDocument;
use Joomla\CMS\Helper\HelperFactoryAwareInterface;
use Joomla\CMS\Helper\HelperFactoryAwareTrait;

final class Dispatcher extends AbstractModuleDispatcher implements HelperFactoryAwareInterface
{
    use HelperFactoryAwareTrait;

    /**
     * Build the Top Tipper template context for the site application.
     *
     * Load translations, register the stylesheet, and merge prediction
     * ranking data with the Joomla module context. Only the documented
     * template variables are copied from helper output, keeping all Joomla
     * framework-owned layout variables intact.
     *
     * Database and helper failures are logged without private diagnostics
     * and skip this module instead of interrupting the surrounding page.
     * @return array|false Layout data, or false if rendering is skipped.
     * @throws \RuntimeException If invoked outside the Joomla site client.
     */
    protected function getLayoutData(): array|false
    {
        $data = parent::getLayoutData();

        if ($data === false) {
            return false;
        }

        $app = $this->getApplication();

        if (!$app->isClient('site')) {
            throw new \RuntimeException('SportsManagement Top Tipper requires the Joomla site application.', 500);
        }

        $language = $app->getLanguage();
        $tag = $language->getTag();

        // Joomla installations may keep module translations locally or globally.
        $language->load('mod_sportsmanagement_top_tipper', JPATH_SITE, $tag, true)
            || $language->load('mod_sportsmanagement_top_tipper', JPATH_SITE . '/modules/mod_sportsmanagement_top_tipper', $tag, true);
        $language->load('com_sportsmanagement', JPATH_ADMINISTRATOR, $tag, true);
        $language->load('com_sportsmanagement', JPATH_SITE, $tag, true);
        $language->load('com_sportsmanagement_countries', JPATH_ADMINISTRATOR, $tag, true);

        $document = $app->getDocument();

        if ($document instanceof HtmlDocument) {
            // Reuse a single stylesheet registration across module instances.
            $assets = $document->getWebAssetManager();

            if (!$assets->assetExists('style', 'mod_sportsmanagement_top_tipper')) {
                $assets->registerStyle(
                    'mod_sportsmanagement_top_tipper',
                    'modules/mod_sportsmanagement_top_tipper/css/mod_sportsmanagement_top_tipper.css',
                    ['version' => 'auto']
                );
            }

            $assets->useStyle('mod_sportsmanagement_top_tipper');
        }

        try {
            $helper = $this->getHelperFactory()->getHelper('TopTipperHelper');

            $payload = $helper->getData($data['params'], $data['module'], $app);
        } catch (\Throwable $exception) {
            \Joomla\CMS\Log\Log::add(
                __METHOD__ . ' failed (' . get_class($exception) . ').',
                \Joomla\CMS\Log\Log::ERROR,
                'com_sportsmanagement'
            );

            // Do not display misleading empty statistics after a query failure.
            return false;
        }

        // Some legacy helpers return no data; only arrays may be merged.
        $payload = is_array($payload) ? $payload : [];

        // Expose only the keys supplied by TopTipperHelper::getData().
        // Prevent helper output from overriding Joomla framework context.
        foreach ([
            'predictionGame', 'predictionProjects', 'predictionProject',
            'projectId', 'roundId', 'fromRound', 'toRound', 'roundOptions',
            'rankingType', 'rankingRows', 'currentMemberId', 'topTipperConfig',
            'databaseSelector', 'rankingUrl', 'resultsUrl', 'typeOptions',
        ] as $key) {
            if (array_key_exists($key, $payload)) {
                $data[$key] = $payload[$key];
            }
        }

        return $data;
    }
}
