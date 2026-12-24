<?php
/**
 * Legacy compatibility facade for the Joomla 5/6 birthday module helper.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Module\SportsManagementBirthday\Site\Helper;

\defined('_JEXEC') or die;

use Joomla\CMS\Factory;

use Diddipoeler\Component\SportsManagement\Site\Helper\PersonNameFormatter;
use Diddipoeler\Component\SportsManagement\Site\Helper\SiteRouteHelper;
use Diddipoeler\Component\SportsManagement\Site\Service\SportsManagementDatabaseResolver;
use Diddipoeler\Component\SportsManagement\Site\Service\SportsManagementSiteApplicationResolver;
use Diddipoeler\Module\SportsManagementBirthday\Site\Helper\BirthdayHelper;
use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\Database\DatabaseInterface;
use Joomla\Registry\Registry;

final class BirthdayDataCompatibilityHelper
{
    /**
     * Load birthday records with explicitly supplied Joomla dependencies.
     * Verifies that the caller uses the site application, resolves the database service and delegates filtering and formatting to the native helper.
     *
     * @param Registry $params Module configuration.
     * @param Registry $componentParams SportsManagement component configuration.
     * @param CMSApplicationInterface $app Current Joomla application.
     * @param DatabaseInterface|null $database Optional database override.
     * @return array Birthday records and presentation data.
     */
    public function getData(Registry $params, Registry $componentParams, CMSApplicationInterface $app, ?DatabaseInterface $database = null): array
    {
        if (!$app->isClient('site')) {
            throw new \RuntimeException('SportsManagement Birthday requires the Joomla site application.', 500);
        }

        $database = self::joomlaDatabase($database);

        return (new BirthdayHelper())->getData($params, $componentParams, $app, $database);
    }

    /**
     * Resolve the database service for the dependency-injected birthday data facade.
     * Uses the supplied database for testing or alternate connections; otherwise retrieves Joomla's typed database service and rejects an invalid service.
     *
     * @param DatabaseInterface|null $database Optional database instance.
     * @return DatabaseInterface Valid Joomla database connection.
     */
    private static function joomlaDatabase(?DatabaseInterface $database = null): DatabaseInterface
    {
        if ($database !== null) {
            return $database;
        }

        $database = Factory::getContainer()->get(DatabaseInterface::class);

        if (!$database instanceof DatabaseInterface) {
            throw new \RuntimeException('SportsManagement Birthday database service is unavailable.', 500);
        }

        return $database;
    }
}
