<?php
/**
 * Native Joomla 5/6 model entry point for SportsManagement XML exports.
 *
 * The native model uses the shared XML export trait and injected database.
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

/** Native MVC model for project XML exports using the shared export trait. */
class JlxmlexportsModel extends BaseDatabaseModel
{
    use XmlExportModelTrait;
    /** @var object Joomla administrator application used by legacy collectors. */
    public $app;

    /** @var object|null Current Joomla identity used to build the export path. */
    public $user;

    /** @var object Joomla input object used by the legacy export routines. */
    public $jinput;

    /** Keep the inherited Joomla BaseDatabaseModel property untyped. */
    public $option = 'com_sportsmanagement';

    public DatabaseInterface $jsmdb;

    /** @var object Joomla database query used by the inherited collectors. */
    public $query;

    /**
     * Initialise the native Joomla administrator XML export model.
     *
     * Resolve the administrator application, request and identity and bind
     * the component-selected database connection for the native export service.
     *
     * @param array $config Joomla MVC model configuration.
     * @param MVCFactoryInterface|null $factory Optional MVC factory.
     * @return void
     */
    public function __construct($config = [], ?MVCFactoryInterface $factory = null)
    {
        parent::__construct($config, $factory);
        $this->exportMetadataDatabase = $this->getDatabase();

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
     * then delegate data generation to the shared native export operations.
     *
     * @return mixed Export result from the shared operations.
     * @throws \RuntimeException If the user lacks export permission.
     */
    public function exportData()
    {
        $identity = $this->app->getIdentity();

        if ($identity === null || !$identity->authorise('core.manage', 'com_sportsmanagement')) {
            throw new \RuntimeException('Not authorized to export SportsManagement data.', 403);
        }

        return $this->exportSelectedProject();
    }

    /**
     * Return the selected database for shared XML export operations.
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
