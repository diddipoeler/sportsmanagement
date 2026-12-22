<?php
/**
 * Joomla 5/6 application and database services for shared statistic calculations.
 *
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Administrator\Statistic;

\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Administrator\Helper\SportsManagementDatabaseResolver as AdministratorDatabaseResolver;
use Diddipoeler\Component\SportsManagement\Site\Service\SportsManagementDatabaseResolver as SiteDatabaseResolver;
use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\Factory;
use Joomla\Database\DatabaseInterface;

final class StatisticRuntime
{
    /**
     * Resolve the actual active web application, since statistics run in both clients.
     * @return CMSApplicationInterface Valid site or administrator application.
     */
    public static function application(): CMSApplicationInterface
    {
        $app = Factory::getApplication();
        if (!$app instanceof CMSApplicationInterface || (!$app->isClient('site') && !$app->isClient('administrator'))) {
            throw new \RuntimeException('SportsManagement statistics require a Joomla web application.', 500);
        }

        return $app;
    }

    /**
     * Resolve the authorised database for callers without an explicitly injected connection.
     * Site requests retain their explicit database selection; administrator compatibility
     * calls retain the component setting. Both use the public Joomla service container.
     * @return DatabaseInterface Authorised database connection.
     */
    public static function database(): DatabaseInterface
    {
        $app = self::application();
        $primary = Factory::getContainer()->get(DatabaseInterface::class);

        if ($app->isClient('site')) {
            $raw = $app->getInput()->get('cfg_which_database', 0, 'raw');
            $mode = $raw === 1 || (is_string($raw) && strlen($raw) <= 64 && preg_match('/^0*1$/D', $raw) === 1) ? 1 : 0;
            return SiteDatabaseResolver::resolve($primary, $mode);
        }

        return (new AdministratorDatabaseResolver())->resolve(0, $primary);
    }
}
