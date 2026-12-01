<?php
/**
 * Native Joomla 5/6 frontend model entry point for SportsManagement XML exports.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Site\Model;

\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Site\Service\SportsManagementDatabaseResolver;
use Diddipoeler\Component\SportsManagement\Site\Service\SportsManagementSiteApplicationResolver;
use Joomla\CMS\Application\CMSApplicationInterface;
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
 * Site MVCFactory adapter for the historical XML export collectors.
 *
 * This keeps the existing frontend export URL functional while the shared
 * export engine is moved out of the administrator legacy model incrementally.
 */
class JlxmlexportsModel extends \sportsmanagementModelJLXMLExports
{
    public $app;
    public $user;
    public $jinput;
    public string $option = 'com_sportsmanagement';
    public DatabaseInterface $jsmdb;
    public $query;

    /**
     * Resolve the active Joomla frontend application for XML exports.
     *
     * Use the component's site application resolver rather than accessing
     * legacy global application methods while preparing export requests.
     *
     * @return CMSApplicationInterface Current frontend application.
     */
    private static function siteApplication(): CMSApplicationInterface
    {
        return SportsManagementSiteApplicationResolver::resolve();
    }

    /**
     * Initialise the legacy-compatible XML export model through Joomla MVC.
     *
     * Set up the configured Joomla model, capture the site identity and
     * request input, resolve the selected SportsManagement database and
     * create a query builder for the historical XML export engine.
     *
     * @param array $config MVC model configuration.
     * @param MVCFactoryInterface|null $factory Joomla MVC factory if supplied.
     * @return void
     */
    public function __construct($config = [], ?MVCFactoryInterface $factory = null)
    {
        BaseDatabaseModel::__construct($config, $factory);

        $this->app = self::siteApplication();
        $this->user = $this->app->getIdentity();
        $this->jinput = $this->app->getInput();
        $this->option = $this->jinput->getCmd('option', 'com_sportsmanagement');
        $this->jsmdb = SportsManagementDatabaseResolver::resolve(
            $this->getDatabase(),
            max(0, $this->jinput->getInt('cfg_which_database', 0))
        );
        $this->setDatabase($this->jsmdb);
        $this->query = $this->jsmdb->createQuery();
    }

    /**
     * Expose the selected database to legacy XML export collectors.
     *
     * Preserve the historical getDbo() contract for the parent exporter
     * while using the native Joomla DatabaseInterface implementation.
     *
     * @return DatabaseInterface Configured SportsManagement database.
     */
    public function getDbo(): DatabaseInterface
    {
        return $this->jsmdb;
    }

    /**
     * Export the selected project through the legacy XML export engine.
     *
     * Map the frontend project's p request parameter to the older pid
     * parameter when necessary, then delegate actual export collection
     * to the inherited model for backward-compatible result formatting.
     *
     * @return mixed Data or export result produced by the parent model.
     */
    public function exportData()
    {
        if ($this->jinput->getInt('pid', 0) <= 0) {
            $projectId = $this->jinput->getInt('p', 0);

            if ($projectId > 0) {
                $this->jinput->set('pid', $projectId);
            }
        }

        return parent::exportData();
    }

}
