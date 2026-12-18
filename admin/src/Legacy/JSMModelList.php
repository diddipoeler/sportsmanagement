<?php
/**
 * SportsManagement ein Programm zur Verwaltung für alle Sportarten
 * @version    5.6.0
 * @package    Sportsmanagement
 * @subpackage libraries
 * @file       JSMModelList.php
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
 * JSMModelList
 *
 * @package
 * @author    Dieter Plöger
 * @copyright 2016
 * @version   $Id$
 * @access    public
 */
class JSMModelList extends ListModel
{
    // Untyped public properties preserve the legacy extension contract.
    /** Active administrator application. */
    public $jsmapp;
    /** Administrator request input. */
    public $jsmjinput;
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
    /** Current project selection. */
    public $project_id;




    /**
     * Initialise a legacy administrator list model using the native DB bridge.
     *
     * Resolves the authorised SportsManagement connection, prepares query
     * builders, retains the administrator's project filters and document
     * context and registers the historic list error logging category.
     *
     * @param array<string,mixed> $config Joomla list model configuration.
     * @return void
     */
	public function __construct($config = array())
	{
		$this->jsmapp = Factory::getContainer()->get(AdministratorApplication::class);
		$this->jsmjinput = $this->jsmapp->getInput();
		parent::__construct($config);
		$this->jsmdb = LegacyModelDatabaseHelper::resolve();
		$this->setDatabase($this->jsmdb);
		$this->jsmquery     = $this->jsmdb->createQuery();
		$this->jsmsubquery1 = $this->jsmdb->createQuery();
		$this->jsmsubquery2 = $this->jsmdb->createQuery();
		$this->jsmsubquery3 = $this->jsmdb->createQuery();

		$this->jsmoption      = $this->jsmjinput->getCmd('option');
		$this->jsmdocument    = $this->jsmapp->getDocument();
		$this->jsmuser        = $this->jsmapp->getIdentity();
		$this->jsmpks         = $this->jsmjinput->get('cid', array(), 'array');
		$this->jsmpost        = $this->jsmjinput->post->getArray(array());
		$this->jsmmessage     = '';
		$this->jsmmessagetype = 'notice';
		$this->project_id     = $this->jsmjinput->getInt('pid', 0);

		if (!$this->project_id)
		{
			$this->project_id = filter_var($this->jsmapp->getUserState("$this->jsmoption.pid", 0), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 0;
		}

		$this->project_id = max(0, $this->project_id);
		$this->jsmjinput->set('pid', $this->project_id);
		$this->jsmapp->setUserState("$this->jsmoption.pid", $this->project_id);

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
		/**
		 * alle fehlermeldungen online ausgeben
		 * mit der kategorie: jsmerror
		 */
		Log::addLogger(array('logger' => 'messagequeue'), Log::ALL, array('jsmerror'));

if ( $this->jsmapp->getConfig()->get('debug') )
{
Log::add(Text::_(__METHOD__ . ' ' . __LINE__ . ' layout ' . $this->jsmjinput->getCmd('layout', '')), Log::NOTICE, 'jsmerror');
}

	}






}
