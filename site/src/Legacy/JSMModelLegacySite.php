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

/**
 * Legacy database-model base.
 *
 * The custom SportsManagement MVCFactory can still rebind a model after
 * construction. Initial construction now follows the same resolver path too,
 * so direct legacy instantiation no longer depends on getDBConnection().
 */
class JSMModelLegacySite extends BaseDatabaseModel
{
    use JSMJoomlaServices;

    /** @var DatabaseInterface|null Resolved SportsManagement connection. */
    public $jsmdb = null;

    /** @var mixed Reusable query builder for legacy database consumers. */
    public $jsmquery = null;

    /**
     * Initialise the legacy database model with the frontend request context and selected database, allocate a query builder and register the message-queue and database loggers.
     * @param array $config Joomla model configuration.
     */
    public function __construct($config = array())
    {
        parent::__construct($config);

        $app = self::joomlaSiteApplication();
        $this->jsmapp    = $app;
        $this->jsmjinput = $this->jsmapp->getInput();
        $this->jsmoption = $this->jsmjinput->getCmd('option');
        $this->jsmview   = $this->jsmjinput->getCmd('view');

        $this->jsmdb = $this->resolveDatabase();
        $this->setDatabase($this->jsmdb);
        $this->jsmquery = $this->jsmdb->createQuery();

        Log::addLogger(array('logger' => 'messagequeue'), Log::ALL, array('jsmerror'));
        Log::addLogger(
            array('logger' => 'database', 'db_table' => '#__sportsmanagement_log_entries'),
            Log::ALL,
            array('dblog')
        );
        Log::addLogger(
            array('logger' => 'database', 'db_table' => '#__sportsmanagement_log_entries'),
            Log::ALL,
            array('dbperformance')
        );
    }

    /**
     * Resolve the selected SportsManagement database using the raw legacy request selector and the shared database resolver. Malformed values do not force external storage.
     * @return DatabaseInterface Selected database connection.
     */
    private function resolveDatabase(): DatabaseInterface
    {
        return self::resolveLegacyDatabase($this->jsmjinput);
    }
}
