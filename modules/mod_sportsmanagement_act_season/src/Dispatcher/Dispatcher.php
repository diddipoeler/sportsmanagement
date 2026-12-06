<?php
/**
 * Joomla 5/6 dispatcher for mod_sportsmanagement_act_season.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Module\SportsManagementActSeason\Site\Dispatcher;

\defined('_JEXEC') or die;

use Joomla\CMS\Factory;

use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Dispatcher\AbstractModuleDispatcher;
use Joomla\CMS\Helper\HelperFactoryAwareInterface;
use Joomla\CMS\Helper\HelperFactoryAwareTrait;
use Joomla\Database\DatabaseInterface;

final class Dispatcher extends AbstractModuleDispatcher implements HelperFactoryAwareInterface
{
    use HelperFactoryAwareTrait;

    /**
     * Collect the current season's project, federation and country entries.
     *
     * Reads the component's current-season configuration, loads the module
     * helper and normalises absent result lists for the frontend template.
     * Optional service-resolution or helper failures are isolated from the
     * surrounding page and logged without private driver diagnostics.
     *
     * @return array|false Layout data or false if rendering is skipped.
     * @throws \RuntimeException If the application is not the Joomla site client.
     */
    protected function getLayoutData(): array|false
    {
        $data = parent::getLayoutData();

        if ($data === false) {
            return false;
        }

        $app = $this->getApplication();

        if (!$app->isClient('site')) {
            throw new \RuntimeException('SportsManagement Act Season requires the Joomla site application.', 500);
        }

        $language = $app->getLanguage();
        $tag = $language->getTag();

        // Support both globally installed and module-local language files.
        $language->load('mod_sportsmanagement_act_season', JPATH_SITE, $tag, true)
            || $language->load('mod_sportsmanagement_act_season', JPATH_SITE . '/modules/mod_sportsmanagement_act_season', $tag, true);
        $language->load('com_sportsmanagement', JPATH_ADMINISTRATOR, $tag, true);
        $language->load('com_sportsmanagement', JPATH_SITE, $tag, true);
        $language->load('com_sportsmanagement_countries', JPATH_ADMINISTRATOR, $tag, true);

        $componentParams = ComponentHelper::getParams('com_sportsmanagement');
        // The module manifest has no current_season field; use the component setting.
        $seasonIds = $componentParams->get('current_season', []);
        try {
            $database = $this->joomlaDatabase();
            $result = $this->getHelperFactory()
                ->getHelper('ActSeasonHelper')
                ->getData($seasonIds, $componentParams, $app, $database);
        } catch (\Throwable $e) {
            \Joomla\CMS\Log\Log::add(__METHOD__ . ' failed (' . get_class($e) . ').', \Joomla\CMS\Log\Log::ERROR, 'com_sportsmanagement');
            $result = [];
        }

        $result = is_array($result) ? $result : [];

        $data['list'] = is_array($result['list'] ?? null) ? $result['list'] : [];
        $data['federations'] = is_array($result['federations'] ?? null) ? $result['federations'] : [];
        $data['countriesByFederation'] = is_array($result['countriesByFederation'] ?? null) ? $result['countriesByFederation'] : [];

        return $data;
    }

    /**
     * Resolve the Joomla database dependency for the Act Season helper.
     *
     * Uses the dependency injection container and verifies that the resolved
     * service implements DatabaseInterface before any queries are performed.
     * Wraps container lookup failures without losing their original cause.
     *
     * @return DatabaseInterface Valid database connection for module queries.
     * @throws \RuntimeException When no compatible database service exists.
     */
    private function joomlaDatabase(): DatabaseInterface
    {
        try {
            $database = Factory::getContainer()->get(DatabaseInterface::class);
        } catch (\Throwable $exception) {
            throw new \RuntimeException('SportsManagement Act Season database service could not be resolved.', 500, $exception);
        }

        if (!$database instanceof DatabaseInterface) {
            throw new \RuntimeException('SportsManagement Act Season database service is unavailable.', 500);
        }

        return $database;
    }
}
