<?php
/**
 * Namespaced compatibility library for Joomla 5 and 6.
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Site\Legacy;

\defined('_JEXEC') or die;

use Joomla\CMS\MVC\Controller\AdminController;

/**
 * JSMControllerAdmin
 *
 * @package
 * @author    Dieter Plöger
 * @copyright 2017
 * @version   $Id$
 * @access    public
 */
class SiteControllerCompatibility extends AdminController
{
	/**
	 * Legacy input alias retained for child controllers while avoiding a
	 * PHP 8.2 dynamic-property deprecation.
	 *
	 * @var object
	 */
	public $jinput;

	/**
	 * Initialize the legacy site controller using Joomla's MVC base and retain
	 * the request input alias expected by existing child controllers.
	 *
	 * @param array $config An optional associative array of configuration settings.
	 *
	 * @throws Exception
	 * @since 1.6
	 */
	public function __construct($config = array())
	{
		parent::__construct($config);

		$this->app    = $this->getApplication();
		$this->jinput = $this->app->getInput();
		$this->option = $this->jinput->getCmd('option', 'com_sportsmanagement');
	}

	/**
	 * Redirect the legacy frontend cancellation action to the component close view.
	 * This action preserves the existing redirect and does not modify records.
	 *
	 * @param mixed $key Optional legacy record key; unused by this redirect.
	 *
	 * @return void
	 */
	public function cancel($key = null)
	{
		$this->setRedirect('index.php?option=com_sportsmanagement&view=close&tmpl=component');
	}
}
