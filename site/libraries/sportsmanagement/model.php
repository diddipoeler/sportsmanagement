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

/**
 * Legacy administrator-style model base retained for old SportsManagement models.
 */
class JSMModelSite extends AdminModel
{
    use JSMJoomlaServices;
    /**
     * Initialise the administrator-style legacy model and capture the frontend application, request input, component option and view.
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
    }

    /**
     * Provide the legacy form-loading compatibility hook. This base implementation intentionally does not construct or return a form.
     * @param array $data Form data.
     * @param bool $loadData Whether to load existing data.
     * @return void
     */
    public function getForm($data = array(), $loadData = true)
    {
    }
}

/**
 * Legacy list-model base.
 *
 * Database selection is deliberately routed through the same resolver used by
 * the namespaced Joomla 5/6 models. This preserves the historical external-DB
 * selector without loading sportsmanagementHelper or using deprecated setDbo().
 */
class JSMModelListSite extends ListModel
{
    use JSMJoomlaServices;

    /** @var DatabaseInterface|null Resolved SportsManagement connection. */
    public $jsmdb = null;

    /** @var mixed Main query builder retained for legacy consumers. */
    public $jsmquery = null;

    /** @var mixed First reusable subquery builder. */
    public $jsmsubquery1 = null;

    /** @var mixed Second reusable subquery builder. */
    public $jsmsubquery2 = null;

    /** @var mixed Third reusable subquery builder. */
    public $jsmsubquery3 = null;

    /**
     * Initialise the legacy list model, capture the request context, resolve and bind the selected SportsManagement database and allocate its reusable query builders.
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
        $this->jsmquery     = $this->jsmdb->createQuery();
        $this->jsmsubquery1 = $this->jsmdb->createQuery();
        $this->jsmsubquery2 = $this->jsmdb->createQuery();
        $this->jsmsubquery3 = $this->jsmdb->createQuery();
    }

    /**
     * Select the primary or external SportsManagement database according to a strictly validated raw request selector and delegate connection resolution to the shared database resolver.
     * @return DatabaseInterface Selected database connection.
     */
    private function resolveDatabase(): DatabaseInterface
    {
        return self::resolveLegacyDatabase($this->jsmjinput);
    }
}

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
