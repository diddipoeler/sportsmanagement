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

final class BirthdayCompatibilityHelper
{
    /**
     * Preserve the legacy static birthday helper API for older module layouts.
     * Normalises array parameters to Registry, obtains component settings and the site application, and delegates retrieval to the native Joomla helper.
     *
     * @param Registry|array $params Legacy module parameters.
     * @param DatabaseInterface|null $database Optional database override.
     * @return array Birthday records and presentation data.
     */
    public static function getData($params, ?DatabaseInterface $database = null): array
    {
        $registry = $params instanceof Registry ? $params : new Registry((array) $params);
        $app = self::siteApplication();

        if (!$app->isClient('site')) {
            throw new \RuntimeException('SportsManagement Birthday legacy facade requires the Joomla site application.', 500);
        }

        $database = self::joomlaDatabase($database);

        return (new BirthdayHelper())->getData(
            $registry,
            ComponentHelper::getParams('com_sportsmanagement'),
            $app,
            $database
        );
    }

    /**
     * Find the active Joomla site application through the component resolver.
     * Avoids deprecated global application lookups in Joomla 5/6 module execution.
     *
     * @return CMSApplicationInterface Current Joomla application.
     */
    private static function siteApplication(): CMSApplicationInterface
    {
        return SportsManagementSiteApplicationResolver::resolve();
    }

    /**
     * Obtain a database connection for the legacy static birthday facade.
     * Prefers an explicitly supplied connection and validates the container service before passing it to the native module implementation.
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
