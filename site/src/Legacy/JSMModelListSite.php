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
