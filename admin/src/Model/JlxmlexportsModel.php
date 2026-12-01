<?php
/**
 * Native Joomla 5/6 model entry point for SportsManagement XML exports.
 *
 * The export data collectors still live in the legacy model for now. This
 * class lets Joomla's MVCFactory resolve the model natively and replaces the
 * legacy constructor bootstrap with Joomla 5/6 application/database APIs.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Administrator\Model;

\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Administrator\Service\SportsManagementAdministratorApplicationResolver;
use Joomla\CMS\MVC\Factory\MVCFactoryInterface;
use Joomla\CMS\MVC\Model\BaseDatabaseModel;
use Joomla\Database\DatabaseInterface;

if (!class_exists('sportsmanagementHelper', false)) {
    require_once JPATH_ADMINISTRATOR . '/components/com_sportsmanagement/helpers/sportsmanagement.php';
}

if (!class_exists('sportsmanagementModelJLXMLExports', false)) {
    require_once JPATH_ADMINISTRATOR . '/components/com_sportsmanagement/models/jlxmlexports.php';
}

/**
 * Joomla 5/6 MVCFactory model for the historical JL XML exporter.
 *
 * The inherited export routines are migrated incrementally. Keeping them
 * behind this native entry point removes the legacy model loader dependency
 * from the administrator controller immediately.
 */
class JlxmlexportsModel extends \sportsmanagementModelJLXMLExports
{
    /** @var object Joomla administrator application used by legacy collectors. */
    public $app;

    /** @var object|null Current Joomla identity used to build the export path. */
    public $user;

    /** @var object Joomla input object used by the legacy export routines. */
    public $jinput;

    public string $option = 'com_sportsmanagement';

    public DatabaseInterface $jsmdb;

    /** @var object Joomla database query used by the inherited collectors. */
    public $query;

    /**
     * Initialise the native Joomla administrator XML export model.
     *
     * Bypass the legacy constructor and initialise Joomla's database model
     * directly. Resolve the administrator application, request and identity,
     * bind the component-selected connection and prepare the database query
     * builder used by the inherited historical export collectors.
     *
     * @param array $config Joomla MVC model configuration.
     * @param MVCFactoryInterface|null $factory Optional MVC factory.
     * @return void
     */
    public function __construct($config = [], ?MVCFactoryInterface $factory = null)
    {
        // Deliberately bypass the legacy model constructor because its bootstrap
        // still depends on legacy identity, input and database access patterns.
        BaseDatabaseModel::__construct($config, $factory);

        $this->app = SportsManagementAdministratorApplicationResolver::resolve();
        $this->user = $this->app->getIdentity();
        $this->jinput = $this->app->getInput();
        $this->option = $this->jinput->getCmd('option', 'com_sportsmanagement');
        $this->jsmdb = \sportsmanagementHelper::getDBConnection();
        $this->setDatabase($this->jsmdb);
        $this->query = $this->jsmdb->createQuery();
    }

    /**
     * Export administrator-selected SportsManagement data.
     *
     * Require component management permission even when the exporter is
     * called directly without going through the administrator controller,
     * then delegate data generation to the inherited XML collector.
     *
     * @return mixed Export result from the legacy XML collector.
     * @throws \RuntimeException If the user lacks export permission.
     */
    public function exportData()
    {
        $identity = $this->app->getIdentity();

        if ($identity === null || !$identity->authorise('core.manage', 'com_sportsmanagement')) {
            throw new \RuntimeException('Not authorized to export SportsManagement data.', 403);
        }

        return parent::exportData();
    }

    /**
     * Return the selected database for inherited legacy XML collectors.
     *
     * Preserve the historical getDbo() method while exposing Joomla's
     * native DatabaseInterface already resolved during model construction.
     *
     * @return DatabaseInterface SportsManagement export database connection.
     */
    public function getDbo(): DatabaseInterface
    {
        return $this->jsmdb;
    }

}
