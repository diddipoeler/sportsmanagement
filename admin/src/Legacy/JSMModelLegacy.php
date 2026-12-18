<?php
/**
 * SportsManagement ein Programm zur Verwaltung für alle Sportarten
 * @version    5.6.0
 * @package    Sportsmanagement
 * @subpackage libraries
 * @file       JSMModelLegacy.php
 * @author     diddipoeler, stony, svdoldie und donclumsy (diddipoeler@gmx.de)
 * @copyright  Copyright: © 2013-2023 Fussball in Europa http://fussballineuropa.de/ All rights reserved.
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Administrator\Legacy;

\defined('_JEXEC') or die;
use Joomla\CMS\Application\AdministratorApplication;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\MVC\Model\AdminModel;
use Joomla\CMS\MVC\Model\BaseDatabaseModel;
use Joomla\CMS\MVC\Model\ListModel;
use Joomla\CMS\Language\Text;
use Joomla\Registry\Registry;
use Joomla\CMS\Table\Table;
use Joomla\CMS\Filter\OutputFilter;
use Joomla\CMS\Filter\InputFilter;
use Joomla\CMS\Input\Input;
use Joomla\CMS\Log\Log;
use Diddipoeler\Component\SportsManagement\Administrator\Helper\RemoteImageDownloadHelper;
use Joomla\CMS\Helper\MediaHelper;
use Diddipoeler\Component\SportsManagement\Administrator\Helper\LegacyModelDatabaseHelper;
use Diddipoeler\Component\SportsManagement\Administrator\Helper\SportsManagementDateHelper;
use Diddipoeler\Component\SportsManagement\Administrator\Helper\ActionLogHelper;
use Diddipoeler\Component\SportsManagement\Administrator\Helper\ExtraFieldsSaveHelper;

use Exception;
use InvalidArgumentException;
use RuntimeException;
use stdClass;
use ImageSelectSM;
use sportsmanagementModeldatabasetool;

/**
 * JSMModelLegacy
 *
 * @package
 * @author    Dieter Plöger
 * @copyright 2016
 * @version   $Id$
 * @access    public
 */
class JSMModelLegacy extends BaseDatabaseModel
{
    // Untyped public properties preserve the legacy extension contract.
    /** Resolved SportsManagement database connection. */
    public $jsmdb;
    /** Primary query builder. */
    public $jsmquery;
    /** First auxiliary query builder. */
    public $jsmsubquery1;
    /** Second auxiliary query builder. */
    public $jsmsubquery2;
    /** Third auxiliary query builder. */
    public $jsmsubquery3;
    /** Active administrator application. */
    public $jsmapp;
    /** Administrator request input. */
    public $jsmjinput;
    /** Component option. */
    public $jsmoption;
    /** Active Joomla document. */
    public $jsmdocument;
    /** Current Joomla identity. */
    public $jsmuser;
    /** Selected record identifiers. */
    public $jsmpks;
    /** Submitted form values. */
    public $jsmpost;
    /** Legacy status message. */
    public $jsmmessage;
    /** Legacy status message severity. */
    public $jsmmessagetype;




    /**
     * Initialise a generic legacy administrator model with Joomla DI services.
     *
     * Restores query builders and administrator request state using the
     * validated native database connection instead of the unavailable
     * sportsmanagementHelper global class.
     *
     * @param array<string,mixed> $config Joomla legacy model settings.
     * @return void
     */
	public function __construct($config = array())
	{

		parent::__construct($config);
		$this->jsmdb = LegacyModelDatabaseHelper::resolve();
		$this->setDatabase($this->jsmdb);
		$this->jsmquery     = $this->jsmdb->createQuery();
		$this->jsmsubquery1 = $this->jsmdb->createQuery();
		$this->jsmsubquery2 = $this->jsmdb->createQuery();
		$this->jsmsubquery3 = $this->jsmdb->createQuery();

		// Reference the active Joomla application.
		$this->jsmapp = Factory::getContainer()->get(AdministratorApplication::class);

		// JInput object
		$this->jsmjinput      = $this->jsmapp->getInput();
		$this->jsmoption      = $this->jsmjinput->getCmd('option');
		$this->jsmdocument    = $this->jsmapp->getDocument();
		$this->jsmuser        = $this->jsmapp->getIdentity();
		$this->jsmpks         = $this->jsmjinput->get('cid', array(), 'array');
		$this->jsmpost        = $this->jsmjinput->post->getArray(array());
		$this->jsmmessage     = '';
		$this->jsmmessagetype = 'notice';

		/**
		 * abfrage nach backend und frontend
		 */
		/*
	   if ( $this->jsmapp->isClient('administrator') )
	   {

	   }
	   if( $this->jsmapp->isClient('site') )
	   {

	   }
		*/

	}









}
