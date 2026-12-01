<?php
/**
 *
 * SportsManagement ein Programm zur Verwaltung für Sportarten
 *
 * @version    5.6.0
 * @package    Sportsmanagement
 * @subpackage models
 * @file       jlxmlexports.php
 * @author     diddipoeler, stony, svdoldie und donclumsy (diddipoeler@gmx.de)
 * @copyright  Copyright: © 2013-2023 Fussball in Europa http://fussballineuropa.de/ All rights reserved.
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

\defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\MVC\Factory\MVCFactoryInterface;
use Joomla\CMS\MVC\Model\BaseDatabaseModel;
use Diddipoeler\Component\SportsManagement\Administrator\Model\XmlExportModelTrait;

/**
 * sportsmanagementModelJLXMLExports
 *
 * @package
 * @author    Dieter Plöger
 * @copyright 2016
 * @version   $Id$
 * @access    public
 */
class sportsmanagementModelJLXMLExports extends BaseDatabaseModel
{
	use XmlExportModelTrait;

	/**
	 * Initialise the historical MVC adapter with the selected database and request context.
	 * @param array $config Joomla model configuration.
	 * @param MVCFactoryInterface|null $factory Optional MVC factory.
	 *
	 * @return void
	 */
	public function __construct($config = [], ?MVCFactoryInterface $factory = null)
	{
		parent::__construct($config, $factory);

		$database = sportsmanagementHelper::getDBConnection();
		$this->setDatabase($database);
		$this->app = Factory::getApplication();
		$this->user = $this->app->getIdentity();
		$this->jinput = $this->app->getInput();
		$this->option = $this->jinput->getCmd('option', 'com_sportsmanagement');
		$this->jsmdb = $this->getDatabase();
		$this->query = $this->jsmdb->createQuery();
	}

	/**
	 * Preserve the historical public export entry point.
	 * @return mixed Result of the shared export operation.
	 */
	public function exportData()
	{
		return $this->exportSelectedProject();
	}
}
