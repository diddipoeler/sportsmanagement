<?php
/**
 * SportsManagement Joomla 5/6 file metadata.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

/**
 * SportsManagement legacy model compatibility classes.
 *
 * @package    Sportsmanagement
 * @subpackage libraries
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Site\Legacy;

\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Site\Service\SportsManagementDatabaseResolver;
use Joomla\CMS\Application\SiteApplication;
use Joomla\CMS\Factory;
use Joomla\CMS\Log\Log;
use Joomla\CMS\MVC\Model\AdminModel;
use Joomla\CMS\MVC\Model\BaseDatabaseModel;
use Joomla\CMS\MVC\Model\ListModel;
use Joomla\Database\DatabaseInterface;

trait JSMJoomlaServices
{
    /** @var SiteApplication|null Active frontend application. */
    public $jsmapp = null;

    /** @var mixed Legacy Joomla request input. */
    public $jsmjinput = null;

    /** @var string|null Requested component option. */
    public $jsmoption = null;

    /** @var string|null Requested frontend view. */
    public $jsmview = null;

    /**
     * Resolve the Joomla frontend application service from the dependency injection container for the legacy model bases.
     * @return SiteApplication Joomla site application.
     */
    private static function joomlaSiteApplication(): SiteApplication
    {
        /** @var SiteApplication $application */
        $application = Factory::getContainer()->get(SiteApplication::class);

        return $application;
    }

    /**
     * Resolve the Joomla database service from the dependency injection container for legacy database selection.
     * @return DatabaseInterface Joomla database connection.
     */
    private static function joomlaDatabase(): DatabaseInterface
    {
        /** @var DatabaseInterface $database */
        $database = Factory::getContainer()->get(DatabaseInterface::class);

        return $database;
    }
    /**
     * Resolve the database for legacy frontend models through the shared selector policy.
     * Only the integer 1 or a bounded decimal string representing 1 selects
     * the external database. Other input retains the Joomla database.
     *
     * @param object $input Joomla request input.
     * @return DatabaseInterface Selected database connection.
     */
    private static function resolveLegacyDatabase($input): DatabaseInterface
    {
        $raw = $input->get('cfg_which_database', 0, 'raw');
        $selector = $raw === 1 || (is_string($raw) && strlen($raw) <= 64
            && preg_match('/^0*1$/D', $raw) === 1) ? 1 : 0;

        return SportsManagementDatabaseResolver::resolve(self::joomlaDatabase(), $selector);
    }

}
