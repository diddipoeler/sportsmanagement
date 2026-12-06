<?php
/**
 * SportsManagement ein Programm zur Verwaltung für alle Sportarten
 * @version    5.6.0
 * @package    Sportsmanagement
 * @subpackage libraries
 * @file       model.php
 * @author     diddipoeler, stony, svdoldie und donclumsy (diddipoeler@gmx.de)
 * @copyright  Copyright: © 2013-2023 Fussball in Europa http://fussballineuropa.de/ All rights reserved.
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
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
use Joomla\CMS\Http\HttpFactory;
use Joomla\CMS\Helper\MediaHelper;
use Diddipoeler\Component\SportsManagement\Administrator\Helper\LegacyModelDatabaseHelper;
use Diddipoeler\Component\SportsManagement\Administrator\Helper\SportsManagementDateHelper;
use Diddipoeler\Component\SportsManagement\Administrator\Helper\ActionLogHelper;
use Diddipoeler\Component\SportsManagement\Administrator\Helper\ExtraFieldsSaveHelper;

/**
 * JSMModelAdmin
 *
 * @package
 * @author    Dieter Plöger
 * @copyright 2016
 * @version   $Id$
 * @access    public
 */
class JSMModelAdmin extends AdminModel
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
    /** Current view name. */
    public $jsmview;
    /** Active Joomla document. */
    public $jsmdocument;
    /** Current Joomla identity. */
    public $jsmuser;
    /** Current Joomla date. */
    public $jsmdate;
    /** Legacy status message. */
    public $jsmmessage;
    /** Legacy status message severity. */
    public $jsmmessagetype;
    /** Joomla application configuration. */
    public $joomlaconfig;
    /** Current project selection. */
    public $project_id;


 /** @var    array    An array of tips */
	static $_tips = array();
	/** @var    array    An array of warnings */
	static $_warnings = array();
    /** @var    array    An array of notes */
	static $_notes = array();
	
	 /**
     * Retrieve accumulated informational tips for the current model request.
     *
     * @return array Collected tips.
     */
    public static function getTips()
	{
		return self::$_tips;
	}
    
    /**
     * Retrieve accumulated warning messages for the current model request.
     *
     * @return array Collected warnings.
     */
    public static function getWarnings()
	{
		return self::$_warnings;
	}
    
    /**
     * Retrieve accumulated notes for the current model request.
     *
     * @return array Collected notes.
     */
    public static function getNotes()
	{
		return self::$_notes;
	}
	
	/**
     * Append an informational tip to the model's request-local message list.
     * 
     * @param mixed $tip
     * @return void
     */
    public static function setTip($tip)
	{
		self::$_tips[] = $tip;
	}
    
    /**
     * Append a warning to the model's request-local message list.
     * 
     * @param mixed $warning
     * @return void
     */
    public static function setWarning($warning)
	{
		self::$_warnings[] = $warning;
	}
    /**
     * Append a note to the model's request-local message list.
     * 
     * @param mixed $note
     * @return void
     */
    public static function setNote($note)
	{
		self::$_notes[] = $note;
	}
    
    /**
     * Initialise a legacy administrator form model with native Joomla 5/6 services.
     *
     * Resolves the selected SportsManagement database through the Joomla
     * service container and its validated external-connection selector,
     * prepares the historical query builders, and restores administrator
     * input, project, document and user state for legacy save operations.
     *
     * @param array<string,mixed> $config Joomla MVC model options.
     * @return void
     */
	public function __construct($config = array())
	{

		parent::__construct($config);
		$this->jsmdb = LegacyModelDatabaseHelper::resolve();
		$this->setDatabase($this->jsmdb);
		$this->jsmquery       = $this->jsmdb->createQuery();
		$this->jsmsubquery1   = $this->jsmdb->createQuery();
		$this->jsmsubquery2   = $this->jsmdb->createQuery();
		$this->jsmsubquery3   = $this->jsmdb->createQuery();
		$this->jsmapp         = Factory::getContainer()->get(AdministratorApplication::class);
		$this->jsmjinput      = $this->jsmapp->getInput();
		$this->jsmoption      = $this->jsmjinput->getCmd('option');
		$this->jsmview        = $this->jsmjinput->getCmd('view');
		$this->jsmdocument    = $this->jsmapp->getDocument();
		$this->jsmuser        = $this->jsmapp->getIdentity();
		$this->jsmdate        = Factory::getDate();
		$this->jsmmessage     = '';
		$this->jsmmessagetype = 'notice';
        $this->joomlaconfig = $this->jsmapp->getConfig();

		$this->project_id = $this->jsmjinput->getInt('pid', 0);

		if (!$this->project_id)
		{
			$post = $this->jsmjinput->post->getArray();

			if (isset($post['pid']))
			{
				$this->project_id = $this->jsmjinput->post->getInt('pid', 0);
			}

			if (!$this->project_id)
			{
				$this->project_id = filter_var($this->jsmapp->getUserState("$this->jsmoption.pid", 0), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 0;
			}
		}

		$this->project_id = max(0, $this->project_id);
		$this->jsmjinput->set('pid', $this->project_id);
		$this->jsmapp->setUserState("$this->jsmoption.pid", $this->project_id);

		/**
		 * abfrage nach backend und frontend
		 */
		if ($this->jsmapp->isClient('administrator'))
		{
		}

		if ($this->jsmapp->isClient('site'))
		{
		}
		
if ( $this->jsmapp->getConfig()->get('debug') )
{  
Log::add(Text::_(__METHOD__ . ' ' . __LINE__ . ' layout ' . $this->jsmjinput->getCmd('layout', '')), Log::NOTICE, 'jsmerror');
}		
		
	}
    
    


	/**
	 * Method to save the form data.
	 *
	 * @param   array    The form data.
	 *
	 * @return boolean    True on success.
	 * @since  1.6
	 */
	public function save($data)
	{
		$post          = $this->jsmjinput->post->getArray();
		$address_parts = array();
		$person_double = array();
		$parentsave    = true;
        
        $config = $this->jsmapp->getConfig();

if ( $config->get('debug') )
{
		$this->jsmapp->enqueueMessage(Text::_(__METHOD__.' '.__LINE__.' task '.$this->jsmjinput->get('task')), '');
}

//$this->jsmapp->enqueueMessage(Text::_(__METHOD__.' '.__LINE__.' post <pre>'.print_r($post,true).'</pre>'  ), '');      
//$this->jsmapp->enqueueMessage(Text::_(__METHOD__.' '.__LINE__.' data <pre>'.print_r($data,true).'</pre>'  ), '');      

		$input_options = InputFilter::getInstance(
			array(
				'img', 'p', 'a', 'u', 'i', 'b', 'strong', 'span', 'div', 'ul', 'li', 'ol', 'h1', 'h2', 'h3', 'h4', 'h5',
				'table', 'tr', 'td', 'th', 'tbody', 'theader', 'tfooter', 'br'
			),
			array(
				'src', 'width', 'height', 'alt', 'style', 'href', 'rel', 'target', 'align', 'valign', 'border', 'cellpading',
				'cellspacing', 'title', 'id', 'class'
			)
		);

		$formInput = $this->jsmjinput->get('jform', array(), 'array');
		$postData = new Input(is_array($formInput) ? $formInput : [], array('filter' => $input_options));

		if (array_key_exists('notes', $data))
		{
			$html          = $postData->get('notes', '', 'raw');
			$data['notes'] = $html;
		}
        
        if (array_key_exists('preview', $data))
		{
			$html          = $postData->get('preview', '', 'raw');
			$data['preview'] = $html;
		}
        
        if (array_key_exists('summary', $data))
		{
			$html          = $postData->get('summary', '', 'raw');
			$data['summary'] = $html;
		}

		if (isset($post['extended']) && is_array($post['extended']))
		{
			/** Convert the extended field to a string. */
			$parameter = new Registry;
			$parameter->loadArray($post['extended']);
			$data['extended'] = (string) $parameter;
		}

		if (isset($post['extendeduser']) && is_array($post['extendeduser']))
		{
			/** Convert the extended field to a string. */
			$parameter = new Registry;
			$parameter->loadArray($post['extendeduser']);
			$data['extendeduser'] = (string) $parameter;
		}

		/** Set the values */
		$data['modified']         = $this->jsmdate->toSql();
		$data['modified_by']      = $this->jsmuser->get('id');
		$data['checked_out']      = 0;
		$data['checked_out_time'] = $this->jsmdb->getNullDate();

		/** differenzierung zwischen den views */
		switch ($this->jsmview)
		{
		  case 'jlextcountry':
          if ( $data['countrymap_mapdata'] == '' )
				{
					$data['countrymap_mapdata'] = NULL;
				}
                if ( $data['countrymap_mapinfo'] == '' )
				{
					$data['countrymap_mapinfo'] = NULL;
				}
          break;
			/** gruppen */
			case 'division':
				if (!$data['id'])
				{
					$data['project_id'] = $this->project_id;
				}

				if (isset($post['extended']) && is_array($post['extended']))
				{
					$parameter = new Registry;
					$parameter->loadArray($post['extended']);
					$data['rankingparams'] = (string) $parameter;
				}

				break;
			/** runde */
			case 'round':
			if ($data['round_date_first'] != '00-00-0000' && $data['round_date_first'] != '')
			{
			$data['round_date_first'] = SportsManagementDateHelper::convertDate($data['round_date_first'], 0);
			}

			if ($data['round_date_last'] != '00-00-0000' && $data['round_date_last'] != '')
			{
			$data['round_date_last'] = SportsManagementDateHelper::convertDate($data['round_date_last'], 0);
			}
			if ( !$data['name'] )
			{
			$data['name'] = Text::_('COM_SPORTSMANAGEMENT_GLOBAL_SELECT_VALUE_MATCHES');
			$data['alias'] = OutputFilter::stringURLSafe($data['name']);
			}
			break;
			/** runden */
			case 'rounds':
				$data['round_date_first'] = SportsManagementDateHelper::convertDate($data['round_date_first'], 0) ? SportsManagementDateHelper::convertDate($data['round_date_first'], 0) : '0000-00-00';
				$data['round_date_last']  = SportsManagementDateHelper::convertDate($data['round_date_last'], 0) ? SportsManagementDateHelper::convertDate($data['round_date_last'], 0) : $data['round_date_first'] ;

				if (!isset($data['id']))
				{
					$data['id']         = 0;
					$data['project_id'] = $post['pid'];
					$data['roundcode']  = $post['next_roundcode'];
					$data['name'] = Text::_('COM_SPORTSMANAGEMENT_GLOBAL_SELECT_VALUE_MATCHES');
					$data['alias'] = OutputFilter::stringURLSafe($data['name']);
				}
				break;
			/** projektteam */
			case 'projectteam':

                if (!empty($data['link_teampicture_big']) && is_string($data['link_teampicture_big']))
                {
                    $filepath = $this->saveRemoteImage(
                        $data['link_teampicture_big'],
                        'images/com_sportsmanagement/database/projectteams/',
                        (string) ($data['id'] ?? '')
                    );
                    if ($filepath === null)
                    {
                        return false;
                    }
                    $data['picture'] = $filepath;
                    if (!is_array($post['copy_jform'] ?? null))
                    {
                        $post['copy_jform'] = [];
                    }
                    $post['copy_jform']['picture'] = $filepath;
                }

				if (array_key_exists('copy_jform', $post))
				{
                    foreach (['picture', 'logo_big', 'trikot_home', 'trikot_away'] as $field)
                    {
                        if (isset($post['copy_jform'][$field]))
                        {
                            $data[$field] = $post['copy_jform'][$field];
                        }
                    }
				}

				if (!empty($data['picture']))
				{
					$data['picture'] = MediaHelper::getCleanMediaFieldValue($data['picture']);
				}
                
                if (!empty($data['logo_big']))
				{
					$data['logo_big'] = MediaHelper::getCleanMediaFieldValue($data['logo_big']);
				}

				if (!empty($data['trikot_home']))
				{
					$data['trikot_home'] = MediaHelper::getCleanMediaFieldValue($data['trikot_home']);
				}

				if (!empty($data['trikot_away']))
				{
					$data['trikot_away'] = MediaHelper::getCleanMediaFieldValue($data['trikot_away']);
				}

				if (!empty($post['delete']) || !empty($post['tdids']) || !empty($post['add_trainingData']))
				{
					// Use the persisted project-team relation, not the submitted season-team ID.
					$projectTeamId = $this->positiveTrainingId($data['id'] ?? null);
					$query = $this->jsmdb->createQuery()
						->select($this->jsmdb->quoteName('st.team_id'))
						->from($this->jsmdb->quoteName('#__sportsmanagement_project_team', 'pt'))
						->join('INNER', $this->jsmdb->quoteName('#__sportsmanagement_season_team_id', 'st')
							. ' ON ' . $this->jsmdb->quoteName('st.id') . ' = ' . $this->jsmdb->quoteName('pt.team_id'))
						->where($this->jsmdb->quoteName('pt.id') . ' = :projectTeamId')
						->bind(':projectTeamId', $projectTeamId, \Joomla\Database\ParameterType::INTEGER);
					$this->jsmdb->setQuery($query);
					$teamId = $this->positiveTrainingId($this->jsmdb->loadResult());
					if (!$this->saveLegacyTrainingData($post, $teamId))
					{
						return false;
					}
				}

				/**
				 * das mannschaftsfoto wird zusätzlich abgespeichert,
				 * damit man die historischen kader sieht
				 */
				$object = new stdClass;
				$object->id          = (int) $post['jform']['team_id'];
				$object->picture     = $data['picture'];
                $object->logo_big     = $data['logo_big'];
				$object->modified    = $this->jsmdate->toSql();
				$object->modified_by = $this->jsmuser->get('id');
				$result = $this->jsmdb->updateObject('#__sportsmanagement_season_team_id', $object, 'id');


// Fields to update.
$fields = array(
    $this->jsmdb->quoteName('picture') . ' = ' . $this->jsmdb->quote($data['picture']),
);
// Conditions for which records should be updated.
$conditions = array(
    $this->jsmdb->quoteName('team_id') . ' = ' . (int) $post['jform']['team_id']
);
$this->jsmquery->clear(); 
$this->jsmquery->update($this->jsmdb->quoteName('#__sportsmanagement_project_team'))->set($fields)->where($conditions);
$this->jsmdb->setQuery($this->jsmquery);
$result = $this->jsmdb->execute();

				break;
			/** liga */
			case 'league':
				if (array_key_exists('copy_jform', $post))
				{
					$data['picture'] = $post['copy_jform']['picture'];
				}

				if (!empty($data['picture']))
				{
					$data['picture'] = MediaHelper::getCleanMediaFieldValue($data['picture']);
				}
				
                if ( !$data['founded'] )
                {
                    $data['founded'] = '0000-00-00';
                }
                if ( !$data['dissolved'] )
                {
                    $data['dissolved'] = '0000-00-00';
                }

				$data['sports_type_id'] = $data['request']['sports_type_id'];
				$data['agegroup_id']    = $data['request']['agegroup_id'];
				if ($data['founded'] != '0000-00-00' && $data['founded'] != '')
				{
					$data['founded'] = SportsManagementDateHelper::convertDate($data['founded'], 0);
				}
				if ($data['dissolved'] != '0000-00-00' && $data['dissolved'] != '')
				{
					$data['dissolved'] = SportsManagementDateHelper::convertDate($data['dissolved'], 0);
				}
                
/** historische logos */
foreach (is_array($post['season_history'] ?? null) ? $post['season_history'] : [] as $key => $value) if ($value)
{
$profile             = new stdClass;
$profile->league_id = $data['id'];
$profile->season_id       = $value;
$profile->logo_big   = $post['league_logo_history'];
$profile->modified         = $this->jsmdate->toSql();
$profile->modified_by      = $this->jsmuser->get('id');
try{
$insertresult = $this->jsmdb->insertObject('#__sportsmanagement_league_logos', $profile);    
}
catch (Exception $e)
{
//$this->jsmapp->enqueueMessage(Text::sprintf('COM_SPORTSMANAGEMENT_DATABASE_ERROR_FUNCTION_FAILED', $e->getCode(), $e->getMessage()), 'notice');
//$this->jsmapp->enqueueMessage(Text::sprintf('COM_SPORTSMANAGEMENT_FILE_ERROR_FUNCTION_FAILED', __FILE__, __LINE__), 'notice');
//return false;
}	
}
                
				break;
			case 'teamplayer':
                if (array_key_exists('copy_jform', $post))
				{
					$data['picture'] = $post['copy_jform']['picture'];
				}

				if (!empty($data['picture']))
				{
					$data['picture'] = MediaHelper::getCleanMediaFieldValue($data['picture']);
				}

                if ($data['contract_from'] == '')
				{
					$data['contract_from'] = '0000-00-00';
				}

				if ($data['contract_to'] == '')
				{
					$data['contract_to'] = '0000-00-00';
				}
                
                if ($data['contract_from'] != '0000-00-00' && $data['contract_from'] != '')
				{
					$data['contract_from'] = SportsManagementDateHelper::convertDate($data['contract_from'], 0);
				}
                
                if ($data['contract_to'] != '0000-00-00' && $data['contract_to'] != '')
				{
					$data['contract_to'] = SportsManagementDateHelper::convertDate($data['contract_to'], 0);
				}
                
                break;
			/** person */
			case 'player':
				if ($data['height'] == '')
				{
					$data['height'] = null;
				}

				if ($data['weight'] == '')
				{
					$data['weight'] = null;
				}

				if ($data['contact_id'] == '')
				{
					$data['contact_id'] = null;
				}

				if ($data['birthday'] == '')
				{
					$data['birthday'] = '0000-00-00';
				}

				if ($data['deathday'] == '')
				{
					$data['deathday'] = '0000-00-00';
				}

				if ($data['injury_date_start'] == '')
				{
					$data['injury_date_start'] = '0000-00-00';
				}

				if ($data['injury_date_end'] == '')
				{
					$data['injury_date_end'] = '0000-00-00';
				}

				if ($data['susp_date_start'] == '')
				{
					$data['susp_date_start'] = '0000-00-00';
				}

				if ($data['susp_date_end'] == '')
				{
					$data['susp_date_end'] = '0000-00-00';
				}

				if ($data['away_date_start'] == '')
				{
					$data['away_date_start'] = '0000-00-00';
				}

				if ($data['away_date_end'] == '')
				{
					$data['away_date_end'] = '0000-00-00';
				}

				$data['person_art']     = $data['request']['person_art'];
				$data['person_id1']     = $data['request']['person_id1'];
				$data['person_id2']     = $data['request']['person_id2'];
				$data['sports_type_id'] = $data['request']['sports_type_id'];
				$data['position_id']    = $data['request']['position_id'];
				$data['agegroup_id']    = $data['request']['agegroup_id'];

				if (array_key_exists('copy_jform', $post))
				{
					$data['picture'] = $post['copy_jform']['picture'];
				}

				if (!empty($data['picture']))
				{
					$data['picture'] = MediaHelper::getCleanMediaFieldValue($data['picture']);
				}

				switch ($data['person_art'])
				{
					case 1:
						break;
					case 2:
						if ($data['person_id1'] && $data['person_id2'])
						{
							$person_1 = $data['person_id1'];
							$person_2 = $data['person_id2'];
                            $this->jsmquery->clear(); 
                            $this->jsmquery->select('firstname,lastname');
                            $this->jsmquery->from('#__sportsmanagement_person');
                            $this->jsmquery->where('id = ' . (int) $person_1);
                            
                            try
		{
			$this->jsmdb->setQuery($this->jsmquery );
			$row = $this->jsmdb->loadObject();
            $person_double[] = $row->firstname . ' ' . $row->lastname;
		}
		catch (Exception $e)
		{
			$this->jsmapp->enqueueMessage(Text::sprintf('COM_SPORTSMANAGEMENT_DATABASE_ERROR_FUNCTION_FAILED', $e->getCode(), $e->getMessage()), 'error');
			$this->jsmapp->enqueueMessage(Text::sprintf('COM_SPORTSMANAGEMENT_FILE_ERROR_FUNCTION_FAILED', __FILE__, __LINE__), 'error');
		
		}
        $this->jsmquery->clear(); 
                            $this->jsmquery->select('firstname,lastname');
                            $this->jsmquery->from('#__sportsmanagement_person');
                            $this->jsmquery->where('id = ' . (int) $person_2);
                            
                            try
		{
			$this->jsmdb->setQuery($this->jsmquery );
			$row = $this->jsmdb->loadObject();
            $person_double[] = $row->firstname . ' ' . $row->lastname;
		}
		catch (Exception $e)
		{
			$this->jsmapp->enqueueMessage(Text::sprintf('COM_SPORTSMANAGEMENT_DATABASE_ERROR_FUNCTION_FAILED', $e->getCode(), $e->getMessage()), 'error');
			$this->jsmapp->enqueueMessage(Text::sprintf('COM_SPORTSMANAGEMENT_FILE_ERROR_FUNCTION_FAILED', __FILE__, __LINE__), 'error');
		
		}
        
        
$this->jsmquery->clear(); 
$this->jsmquery->select('name');
$this->jsmquery->from('#__sportsmanagement_sports_type');
$this->jsmquery->where('id = ' . (int) $data['sports_type_id']);
$this->jsmdb->setQuery($this->jsmquery );        
$row_sports_type = $this->jsmdb->loadResult();        

switch ( $row_sports_type )
{
    case 'COM_SPORTSMANAGEMENT_ST_TABLETENNIS';
    /** vor- und nachname nicht setzen*/
    break;
    default:
	$data['lastname']  = implode(" - ", $person_double);
	$data['firstname'] = '';
    break;
    
}        
        

						}
						break;
				}

				/** hat der user die bildfelder geleert, werden die standards gesichert. */
				if (empty($data['picture']))
				{
					switch ($data['gender'])
					{
						case 0:
							$data['picture'] = ComponentHelper::getParams($this->jsmoption)->get('ph_player', '');
							break;
						case 1:
							$data['picture'] = ComponentHelper::getParams($this->jsmoption)->get('ph_player_men_small', '');
							break;
						case 2:
							$data['picture'] = ComponentHelper::getParams($this->jsmoption)->get('ph_player_woman_small', '');
							break;
					}
				}

				if (!empty($data['picture']))
				{
					$data['picture'] = MediaHelper::getCleanMediaFieldValue($data['picture']);
				}

				if ($data['birthday'] != '0000-00-00' && $data['birthday'] != '')
				{
					$data['birthday'] = SportsManagementDateHelper::convertDate($data['birthday'], 0);
				}

				if ($data['deathday'] != '0000-00-00' && $data['deathday'] != '')
				{
					$data['deathday'] = SportsManagementDateHelper::convertDate($data['deathday'], 0);
				}

				if ($data['injury_date_start'] != '0000-00-00' && $data['injury_date_start'] != '')
				{
					$data['injury_date_start'] = SportsManagementDateHelper::convertDate($data['injury_date_start'], 0);
				}

				if ($data['injury_date_end'] != '0000-00-00' && $data['injury_date_end'] != '')
				{
					$data['injury_date_end'] = SportsManagementDateHelper::convertDate($data['injury_date_end'], 0);
				}

				if ($data['susp_date_start'] != '0000-00-00' && $data['susp_date_start'] != '')
				{
					$data['susp_date_start'] = SportsManagementDateHelper::convertDate($data['susp_date_start'], 0);
				}

				if ($data['susp_date_end'] != '0000-00-00' && $data['susp_date_end'] != '')
				{
					$data['susp_date_end'] = SportsManagementDateHelper::convertDate($data['susp_date_end'], 0);
				}

				if ($data['away_date_start'] != '0000-00-00' && $data['away_date_start'] != '')
				{
					$data['away_date_start'] = SportsManagementDateHelper::convertDate($data['away_date_start'], 0);
				}

				if ($data['away_date_end'] != '0000-00-00' && $data['away_date_end'] != '')
				{
					$data['away_date_end'] = SportsManagementDateHelper::convertDate($data['away_date_end'], 0);
				}
				break;
			/** template */
			case 'template':
				if (isset($post['params']['colors_ranking']) && is_array($post['params']['colors_ranking']))
				{
					$colors = array();

					foreach ($post['params']['colors_ranking'] as $key => $value)
					{
						if (!empty($value['von']))
						{
							$colors[] = implode(",", $value);
						}
					}

					$post['params']['colors'] = implode(";", $colors);
				}
				break;
			/** verein */
			case 'club':

                if (!empty($data['link_logo_big']) && is_string($data['link_logo_big']))
                {
                    $url = $data['link_logo_big'];
                    $filename = basename((string) parse_url($url, PHP_URL_PATH));
                    $filepath = $this->saveRemoteImage($url, 'images/com_sportsmanagement/database/clubs/large/', $filename);
                    if ($filepath === null)
                    {
                        return false;
                    }
                    $data['logo_big'] = $filepath;
                    if (!is_array($post['copy_jform'] ?? null))
                    {
                        $post['copy_jform'] = [];
                    }
                    $post['copy_jform']['logo_big'] = $filepath;
                }


				/** gibt es vereinsnamen zum ändern ? */
				if (isset($post['team_id']) && is_array($post['team_id']))
				{
					foreach ($post['team_id'] as $key => $value)
					{
						$team_id   = $post['team_id'][$key];
						$team_name = $post['team_value_id'][$key];
						$short_name = $post['team_short_name'][$key];
						$club_id = $post['club_value_id'][$key];

						$object = new stdClass;
						$object->id    = $team_id;
						$object->name  = $team_name;
						$object->short_name  = $short_name;
						$object->club_id    = $club_id;
						$object->alias = OutputFilter::stringURLSafe($team_name);
						$result = $this->jsmdb->updateObject('#__sportsmanagement_team', $object, 'id');
					}
				}

				/** hat der user die bildfelder geleert, werden die standards gesichert. */
				if (array_key_exists('copy_jform', $post))
				{
					$data['logo_big']    = $post['copy_jform']['logo_big'];
					$data['logo_middle'] = $post['copy_jform']['logo_middle'];
					$data['logo_small']  = $post['copy_jform']['logo_small'];
					$data['trikot_home'] = $post['copy_jform']['trikot_home'];
					$data['trikot_away'] = $post['copy_jform']['trikot_away'];
				}

				if (empty($data['logo_big']))
				{
					$data['logo_big'] = ComponentHelper::getParams($option)->get('ph_logo_big', '');
				}
				else
				{
					$data['logo_big'] = MediaHelper::getCleanMediaFieldValue($data['logo_big']);
				}

				if (empty($data['logo_middle']))
				{
					$data['logo_middle'] = ComponentHelper::getParams($option)->get('ph_logo_medium', '');
				}
				else
				{
					$data['logo_middle'] = MediaHelper::getCleanMediaFieldValue($data['logo_middle']);
				}

				if (empty($data['logo_small']))
				{
					$data['logo_small'] = ComponentHelper::getParams($option)->get('ph_logo_small', '');
				}
				else
				{
					$data['logo_small'] = MediaHelper::getCleanMediaFieldValue($data['logo_small']);
				}

				if (!empty($data['trikot_home']))
				{
					$data['trikot_home'] = MediaHelper::getCleanMediaFieldValue($data['trikot_home']);
				}

				if (!empty($data['trikot_away']))
				{
					$data['trikot_away'] = MediaHelper::getCleanMediaFieldValue($data['trikot_away']);
				}

				/** wurden jahre mitgegeben ? */
				if ($data['founded'] != '0000-00-00' && $data['founded'] != '')
				{
					$data['founded'] = SportsManagementDateHelper::convertDate($data['founded'], 0);
				}

				if ($data['dissolved'] != '0000-00-00' && $data['dissolved'] != '')
				{
					$data['dissolved'] = SportsManagementDateHelper::convertDate($data['dissolved'], 0);
				}

				if ($data['founded'] == '0000-00-00' || $data['founded'] == '')
				{
					$data['founded'] = '0000-00-00';
				}

				if ($data['founded'] != '0000-00-00' && $data['founded'] != '')
				{
					$data['founded_year']      = date('Y', strtotime($data['founded']));
					$data['founded_timestamp'] = SportsManagementDateHelper::getTimestamp($data['founded']);
				}
				else
				{
					$data['founded_year'] = $data['founded_year'];
				}

				if ($data['dissolved'] == '0000-00-00' || $data['dissolved'] == '')
				{
					$data['dissolved'] = '0000-00-00';
				}

				if ($data['dissolved'] != '0000-00-00' && $data['dissolved'] != '')
				{
					$data['dissolved_year']      = date('Y', strtotime($data['dissolved']));
					$data['dissolved_timestamp'] = SportsManagementDateHelper::getTimestamp($data['dissolved']);
				}
				else
				{
					$data['dissolved_year'] = $data['dissolved_year'];
				}
				
				if ( !$data['founded_year'] )
            {
            $data['founded_year'] = 'kein';
            }

/** historische logos */
foreach (is_array($post['season_history'] ?? null) ? $post['season_history'] : [] as $key => $value) if ($value)
{
$profile             = new stdClass;
$profile->club_id = $data['id'];
$profile->season_id       = $value;
$profile->logo_big   = $post['logo_big_history'];
$profile->modified         = $this->jsmdate->toSql();
$profile->modified_by      = $this->jsmuser->get('id');
try{
$insertresult = $this->jsmdb->insertObject('#__sportsmanagement_club_logos', $profile);    
}
catch (Exception $e)
{
//$this->jsmapp->enqueueMessage(Text::sprintf('COM_SPORTSMANAGEMENT_DATABASE_ERROR_FUNCTION_FAILED', $e->getCode(), $e->getMessage()), 'notice');
//$this->jsmapp->enqueueMessage(Text::sprintf('COM_SPORTSMANAGEMENT_FILE_ERROR_FUNCTION_FAILED', __FILE__, __LINE__), 'notice');
//return false;
}	
}


			
				break;
                case 'jlextfederation':
                /** wurden jahre mitgegeben ? */
				if ($data['founded'] != '0000-00-00' && $data['founded'] != '')
				{
					$data['founded'] = SportsManagementDateHelper::convertDate($data['founded'], 0);
				}

				if ($data['dissolved'] != '0000-00-00' && $data['dissolved'] != '')
				{
					$data['dissolved'] = SportsManagementDateHelper::convertDate($data['dissolved'], 0);
				}

				if ($data['founded'] == '0000-00-00' || $data['founded'] == '')
				{
					$data['founded'] = '0000-00-00';
				}

				if ($data['founded'] != '0000-00-00' && $data['founded'] != '')
				{
					$data['founded_year']      = date('Y', strtotime($data['founded']));
					$data['founded_timestamp'] = SportsManagementDateHelper::getTimestamp($data['founded']);
				}
				else
				{
					$data['founded_year'] = $data['founded_year'];
				}

				if ($data['dissolved'] == '0000-00-00' || $data['dissolved'] == '')
				{
					$data['dissolved'] = '0000-00-00';
				}

				if ($data['dissolved'] != '0000-00-00' && $data['dissolved'] != '')
				{
					$data['dissolved_year']      = date('Y', strtotime($data['dissolved']));
					$data['dissolved_timestamp'] = SportsManagementDateHelper::getTimestamp($data['dissolved']);
				}
				else
				{
					$data['dissolved_year'] = $data['dissolved_year'];
				}
				
				if ( !$data['founded_year'] )
            {
            $data['founded_year'] = 'kein';
            }
                
                break;
                
                case 'jlextassociation':
                /** wurden jahre mitgegeben ? */
				if ($data['founded'] != '0000-00-00' && $data['founded'] != '')
				{
					$data['founded'] = SportsManagementDateHelper::convertDate($data['founded'], 0);
				}

				if ($data['dissolved'] != '0000-00-00' && $data['dissolved'] != '')
				{
					$data['dissolved'] = SportsManagementDateHelper::convertDate($data['dissolved'], 0);
				}

				if ($data['founded'] == '0000-00-00' || $data['founded'] == '')
				{
					$data['founded'] = '0000-00-00';
				}

				if ($data['founded'] != '0000-00-00' && $data['founded'] != '')
				{
					$data['founded_year']      = date('Y', strtotime($data['founded']));
					$data['founded_timestamp'] = SportsManagementDateHelper::getTimestamp($data['founded']);
				}
				else
				{
					$data['founded_year'] = $data['founded_year'];
				}

				if ($data['dissolved'] == '0000-00-00' || $data['dissolved'] == '')
				{
					$data['dissolved'] = '0000-00-00';
				}

				if ($data['dissolved'] != '0000-00-00' && $data['dissolved'] != '')
				{
					$data['dissolved_year']      = date('Y', strtotime($data['dissolved']));
					$data['dissolved_timestamp'] = SportsManagementDateHelper::getTimestamp($data['dissolved']);
				}
				else
				{
					$data['dissolved_year'] = $data['dissolved_year'];
				}
				
				if ( !$data['founded_year'] )
            {
            $data['founded_year'] = 'kein';
            }
                
                break;
			/** mannschaft */
			case 'team':
				if (array_key_exists('copy_jform', $post))
				{
					$data['picture'] = $post['copy_jform']['picture'];
				}
				if (!empty($data['picture']))
				{
					$data['picture'] = MediaHelper::getCleanMediaFieldValue($data['picture']);
				}

				if (!$this->saveLegacyTrainingData($post, $this->positiveTrainingId($data['id'] ?? null)))
				{
					return false;
				}
				break;

			/** playground */
			case 'playground':
				if (array_key_exists('copy_jform', $post))
				{
					$data['picture'] = $post['copy_jform']['picture'];
				}

				if (!empty($data['picture']))
				{
					$data['picture'] = MediaHelper::getCleanMediaFieldValue($data['picture']);
				}

				if ($data['max_visitors'] == '')
				{
					$data['max_visitors'] = 0;
				}
                
                /** informationen zum playground */
			//$this->jsmapp->enqueueMessage(Text::_(__METHOD__.' '.__LINE__.' post <pre>'.print_r($post,true).'</pre>'  ), '');
                foreach ( $post['date_von'] as $key => $value )
                {
                $profile             = new stdClass;
				$profile->playground_id = $data['id'];
				$profile->date_von       = SportsManagementDateHelper::convertDate($post['date_von'][$key], 0) ;
				$profile->date_bis      = SportsManagementDateHelper::convertDate($post['date_bis'][$key], 0) ;
				$profile->name_visitors  = $post['name_visitors'][$key];
				$profile->notes  = $post['notes'][$key];
				$profile->max_visitors   = $post['max_visitors'][$key];
                $profile->max_visitors_int   = $post['max_visitors_int'][$key];
                $profile->timestamp_von = SportsManagementDateHelper::getTimestamp($profile->date_von);
                $profile->timestamp_bis = SportsManagementDateHelper::getTimestamp($profile->date_bis);
                $profile->modified         = $this->jsmdate->toSql();
		        $profile->modified_by      = $this->jsmuser->get('id');
				$insertresult = $this->jsmdb->insertObject('#__sportsmanagement_playground_details', $profile);    
                }
                if ($post['change_id'])
				{
            foreach ( $post['change_id'] as $key => $value )
                {
              $profile             = new stdClass;
              $profile->id = $post['change_id'][$value];
				$profile->playground_id = $post['change_playground_id'][$value];;
				$profile->date_von       = SportsManagementDateHelper::convertDate($post['change_date_von'][$value], 0) ;
				$profile->date_bis      = SportsManagementDateHelper::convertDate($post['change_date_bis'][$value], 0) ;
				$profile->name_visitors  = $post['change_name_visitors'][$value];
				$profile->notes  = $post['change_notes'][$value];
				$profile->max_visitors   = $post['change_max_visitors'][$value] ? $post['change_max_visitors'][$value] : 0;
                $profile->max_visitors_int   = $post['change_max_visitors_int'][$value] ? $post['change_max_visitors_int'][$value] : 0;
                $profile->timestamp_von = SportsManagementDateHelper::getTimestamp($profile->date_von);
                $profile->timestamp_bis = SportsManagementDateHelper::getTimestamp($profile->date_bis);
                $profile->modified         = $this->jsmdate->toSql();
		        $profile->modified_by      = $this->jsmuser->get('id');
$result = $this->jsmdb->updateObject('#__sportsmanagement_playground_details', $profile, 'id');
/**			
			try{
              $result = $this->jsmdb->updateObject('#__sportsmanagement_playground_details', $profile, 'id');
			}
catch (Exception $e)
{
Factory::getApplication()->enqueueMessage(__METHOD__ . ' ' . __LINE__ . Text::_($e->getMessage()), 'Error');
Factory::getApplication()->enqueueMessage(__METHOD__ . ' ' . __LINE__.' profile <br><pre>'.print_r($profile,true).'</pre>'),'error');        
} 
*/
				
            }
            
            }
                
/** historische logos */
foreach (is_array($post['season_history'] ?? null) ? $post['season_history'] : [] as $key => $value) if ($value)
{
$profile             = new stdClass;
$profile->playground_id = $data['id'];
$profile->season_id       = $value;
$profile->logo_big   = $post['playground_logo_history'];
$profile->modified         = $this->jsmdate->toSql();
$profile->modified_by      = $this->jsmuser->get('id');
try{
$insertresult = $this->jsmdb->insertObject('#__sportsmanagement_playground_logos', $profile);    
}
catch (Exception $e)
{
//$this->jsmapp->enqueueMessage(Text::sprintf('COM_SPORTSMANAGEMENT_DATABASE_ERROR_FUNCTION_FAILED', $e->getCode(), $e->getMessage()), 'notice');
//$this->jsmapp->enqueueMessage(Text::sprintf('COM_SPORTSMANAGEMENT_FILE_ERROR_FUNCTION_FAILED', __FILE__, __LINE__), 'notice');
//return false;
}	
}
                
				break;

			/** projekt */
			case 'project':
				if (array_key_exists('copy_jform', $post))
				{
					$data['picture'] = $post['copy_jform']['picture'];
				}

				if (!empty($data['picture']))
				{
					$data['picture'] = MediaHelper::getCleanMediaFieldValue($data['picture']);
				}

				if ( $data['category_id'] == '' )
				{
				$data['category_id']  = 0;	
				}

				if ($data['start_date'] != '00-00-0000' && $data['start_date'] != '')
			{
			$data['start_date'] = SportsManagementDateHelper::convertDate($data['start_date'], 0);
			}

$data['start_date'] = !$data['start_date'] ? '0000-00-00' : $data['start_date'];				
				
				$data['sports_type_id']     = $data['request']['sports_type_id'];
				$data['agegroup_id']        = $data['request']['agegroup_id'];
				$data['modified_timestamp'] = SportsManagementDateHelper::getTimestamp($data['modified']);

				if (!$post['jform']['fav_team'])
				{
					$data['fav_team'] = '';
				}
				else
				{
					$data['fav_team'] = implode(',', $post['jform']['fav_team']);
				}
				break;
			/** tippspiel */
			case 'predictiongame':
				$data['alias'] = OutputFilter::stringURLSafe($data['name']);

				if (isset($data['notify_to']))
				{
				}
				else
				{
					$data['notify_to'] = '-';
				}
				break;
			default:
				break;
		}

		if (isset($post['params']) && is_array($post['params']))
		{
			/** Convert the params field to a string. */
			$paramsString   = json_encode($post['params']);
			$data['params'] = $paramsString;
		}

		/** Alter the title for Save as Copy */
		if ($this->jsmjinput->get('task') == 'save2copy')
		{
			$orig_table = $this->getTable();
			$orig_table->load((int) $this->jsmjinput->getInt('id'));
			$data['id'] = 0;
			/** differenzierung zwischen den views */
			switch ($this->jsmview)
			{
				/** template */
				case 'template':
					$data['project_id'] = $this->jsmapp->getUserState("$this->jsmoption.pid", '0');
					$data['title']      = $post['title'];
					$data['template']   = $post['template'];
					break;
				/** projekt */
				case 'project':
					$data['current_round'] = 0;
					$project_old           = (int) $this->jsmjinput->getInt('id');
					break;
				default:
					break;
			}

			if ($data['name'] == $orig_table->name)
			{
				$data['name']  .= ' ' . Text::_('JGLOBAL_COPY');
				
				switch ($this->jsmview)
		{
					case 'rosterposition':
				break;
						default:
						$data['alias'] = OutputFilter::stringURLSafe($data['name']);
					break;
				}
				
				
			}
		}

		/**
		 * zuerst sichern, damit wir bei einer neuanlage die id haben
		 */
		try
		{
			$parentsave = parent::save($data);
			$table      = $this->getTable();

			foreach ($table->getErrors() as $error)
			{
				$this->jsmapp->enqueueMessage(Text::_(__METHOD__ . ' ' . __LINE__ . ' ' . $error), 'error');
			}
		}
		catch (Exception $e)
		{
			$this->jsmapp->enqueueMessage(Text::_(__METHOD__ . ' ' . __LINE__ . ' ' . $e->getMessage()), 'error');
			$this->jsmapp->enqueueMessage(Text::_(__METHOD__ . ' ' . __LINE__ . ' ' . $e->getCode()), 'error');
			$parentsave = false;
		}

if ( $config->get('debug') )
{
$this->jsmapp->enqueueMessage(Text::_(__METHOD__.' '.__LINE__.' data <pre>'.print_r($data,true).'</pre>'), '');    
$this->jsmapp->enqueueMessage(Text::_(__METHOD__.' '.__LINE__.' post <pre>'.print_r($post,true).'</pre>'), '');
$this->jsmapp->enqueueMessage(Text::_(__METHOD__.' '.__LINE__.' parentsave '.$parentsave), '');
$this->jsmapp->enqueueMessage(Text::_(__METHOD__.' '.__LINE__.' getState id '.$this->getState($this->getName().'.id') ), '');
$this->jsmapp->enqueueMessage(Text::_(__METHOD__.' '.__LINE__.' jsmjinput id '.$this->jsmjinput->getInt('id') ), '');
}
        
		if ($parentsave)
		{
			$id         = (int) $this->getState($this->getName() . '.id');
			$isNew      = $this->getState($this->getName() . '.new');
			$data['id'] = $id;
			$this->jsmapp->setUserState("$this->jsmoption.club_id", $id);
			$this->jsmapp->setUserState("$this->jsmoption.person_id", $id);
			$this->jsmapp->setUserState("$this->jsmoption.insert_project_id", $id);
			$this->jsmjinput->set('insert_id', $id);
			$this->jsmjinput->set('person_id', $id);
			$this->jsmjinput->set('insert_project_id', $id);

            // Action logging must not prevent an otherwise successful
            // administrator match/club save when the extension is unavailable.
            if (is_object($this->jsmuser)) {
                try {
                    ActionLogHelper::record(
                        $this->jsmuser,
                        $data,
                        (bool) $isNew,
                        (string) $this->jsmview
                    );
                } catch (\Throwable $error) {
                    Log::add(
                        __METHOD__ . ': action log unavailable (' . get_class($error) . ').',
                        Log::WARNING,
                        'com_sportsmanagement'
                    );
                }
            }
			
			if ($isNew)
			{
				/** Here you can do other tasks with your newly saved record... */
				$this->jsmapp->enqueueMessage(Text::plural(strtoupper($this->jsmoption) . '_N_ITEMS_CREATED', $id), '');

				if ($this->jsmjinput->get('task') == 'save2copy')
				{
				/** differenzierung zwischen den views */
				switch ($this->jsmview)
				{
				case 'project':
				if ( $data["project_type"] == 'DIVISIONS_LEAGUE' )
				{
				$this->jsmquery->clear();
				$this->jsmquery->select('*');
				$this->jsmquery->from('#__sportsmanagement_division');
				$this->jsmquery->where('project_id =' . $project_old);
				$this->jsmdb->setQuery($this->jsmquery);
				$result = $this->jsmdb->loadObjectList();

				foreach ($result as $field)
				{
				$profile             = new stdClass;
				$profile->project_id = $id;
				$profile->name       = $field->name;
				$profile->alias      = $field->alias;
				$profile->shortname  = $field->shortname;
				$profile->published  = $field->published;
				$profile->ordering   = $field->ordering;
				$insertresult = $this->jsmdb->insertObject('#__sportsmanagement_division', $profile);
				}
				}
				break;
				default:
				break;
				}
			}
			}

			/** differenzierung zwischen den views */
			switch ($this->jsmview)
			{
				/** person */
				case 'player':
					if (isset($data['season_ids']) && is_array($data['season_ids']))
					{
						$message       = '';
						$delete_season = array();

						if ( $config->get('debug') )
						{
						$this->jsmapp->enqueueMessage(Text::_(__METHOD__.' '.__LINE__.' post season_person_club_id<pre>'.print_r($post['season_person_club_id'],true).'</pre>'), '');
						$this->jsmapp->enqueueMessage(Text::_(__METHOD__.' '.__LINE__.' post season_person_position_id<pre>'.print_r($post['season_person_position_id'],true).'</pre>'), '');
						}	

						$options = array();
						$query = $this->jsmdb->createQuery();

						$query->select('id AS value, name AS text');
						$query->from('#__sportsmanagement_season');
						$query->order('name DESC');
						$this->jsmdb->setQuery($query);
						$options = $this->jsmdb->loadObjectList();

						foreach ($data['season_ids'] as $key => $value)
						{
							$club_id = 0;
							$position_id = 0;    
					  
							if ( ComponentHelper::getParams('com_sportsmanagement')->get('assign_club_position_to_player', 0) )
							{	
								foreach($options as $entry => $saison)
								{
									if ($value == $saison->value)
									{
										$club_id = $post['season_person_club_id'][$entry] ? $post['season_person_club_id'][$entry] : 0;						
										$position_id = $post['season_person_position_id'][$entry] ? $post['season_person_position_id'][$entry] : 0;												
										break;
									}
								}						
							}
	
							$this->jsmquery->clear();
							$this->jsmquery->select('spi.id,s.name');
							$this->jsmquery->from('#__sportsmanagement_season_person_id as spi');
							$this->jsmquery->join('INNER', '#__sportsmanagement_season AS s ON s.id = spi.season_id ');
							$this->jsmquery->where('spi.person_id =' . $data['id']);
							$this->jsmquery->where('spi.season_id =' . $value);
							$this->jsmdb->setQuery($this->jsmquery);
							$res = $this->jsmdb->loadObject();
							$delete_season[] = $value;

							if (!$res)
							{
								$this->jsmquery->clear();
								$columns = array('person_id', 'season_id','position_id','club_id', 'modified', 'modified_by');
								$values = array($data['id'], $value,$position_id,$club_id, $this->jsmdb->Quote('' . $data['modified'] . ''), $data['modified_by']);
								$this->jsmquery
									->insert($this->jsmdb->quoteName('#__sportsmanagement_season_person_id'))
									->columns($this->jsmdb->quoteName($columns))
									->values(implode(',', $values));
								$this->jsmdb->setQuery($this->jsmquery);

								try
								{
									sportsmanagementModeldatabasetool::runJoomlaQuery();
								}
								catch (Exception $e)
								{
								}

								$message .= 'Saisonzuordnung : ' . $res->name . ' angelegt.<br>';
							}
							else
							{
								$message .= 'Saisonzuordnung : ' . $res->name . ' schon vorhanden.<br>';
                                
                                $rowupdate = new stdClass;
                                $rowupdate->id = $res->id;
                                $rowupdate->club_id = $club_id;
				$rowupdate->position_id = $position_id;
                                $result_update = $this->jsmdb->updateObject('#__sportsmanagement_season_person_id', $rowupdate, 'id', true);
                                
                                
                                
							}
						}

						$this->jsmquery->clear();
						$this->jsmquery->delete()->from('#__sportsmanagement_season_person_id')->where('season_id NOT IN (' . implode(",", $delete_season) . ') AND person_id = ' . $data['id']);
						$this->jsmdb->setQuery($this->jsmquery);
						$result = $this->jsmdb->execute();

						$this->jsmapp->enqueueMessage($message, 'message');
					}

					/** -------extra fields----------- */
					(new ExtraFieldsSaveHelper())->save($post, (int) $data['id'], $this->jsmdb);

					break;
				/** position */
				case 'position':
					/** ereignisse der positionen speichern	 */
					if (isset($post['position_eventslist']) && is_array($post['position_eventslist']))
					{
						if ($data['id'])
						{
							$mdl = $this->jsmapp->bootComponent('com_sportsmanagement')->getMVCFactory()
                                ->createModel('Positioneventtype', 'Administrator', ['ignore_request' => true]);
                            if (!$mdl instanceof \Diddipoeler\Component\SportsManagement\Administrator\Model\PositioneventtypeModel) {
                                $this->setError(Text::_('JLIB_APPLICATION_ERROR_SAVE_FAILED'));
                                return false;
                            }
                            $mdl->useResolvedDatabase($this->jsmdb);
                            if (!$mdl->store($post, $data['id'])) {
                                $this->setError(Text::_('JLIB_APPLICATION_ERROR_SAVE_FAILED'));
                                return false;
                            }
						}
					}

					/** statistiken der positionen speichern */
					if (isset($post['position_statistic']) && is_array($post['position_statistic']))
					{
						if ($data['id'])
						{
							$mdl = $this->jsmapp->bootComponent('com_sportsmanagement')->getMVCFactory()
                                ->createModel('Positionstatistic', 'Administrator', ['ignore_request' => true]);
                            if (!$mdl instanceof \Diddipoeler\Component\SportsManagement\Administrator\Model\PositionstatisticModel) {
                                $this->setError(Text::_('JLIB_APPLICATION_ERROR_SAVE_FAILED'));
                                return false;
                            }
                            $mdl->useResolvedDatabase($this->jsmdb);
                            if (!$mdl->store($post, $data['id'])) {
                                $this->setError(Text::_('JLIB_APPLICATION_ERROR_SAVE_FAILED'));
                                return false;
                            }
						}
					}
					break;
				/** verein */
				case 'club':
					(new ExtraFieldsSaveHelper())->save($post, (int) $data['id'], $this->jsmdb);
					$this->jsmapp->setUserState("$this->jsmoption.club_id", $data['id']);
					break;
                    /** liga */
				case 'league':
					(new ExtraFieldsSaveHelper())->save($post, (int) $data['id'], $this->jsmdb);
					break;
				/** projekt */
				case 'project':
					(new ExtraFieldsSaveHelper())->save($post, (int) $data['id'], $this->jsmdb);
					break;
				/** mannschaft */
				case 'team':
					$delete_season = array();

					if (isset($data['season_ids']) && is_array($data['season_ids']))
					{
						foreach ($data['season_ids'] as $key => $value)
						{
							$this->jsmquery->clear();
							$this->jsmquery->select('id');
							$this->jsmquery->from('#__sportsmanagement_season_team_id');
							$this->jsmquery->where('team_id =' . $data['id']);
							$this->jsmquery->where('season_id =' . $value);
							$this->jsmdb->setQuery($this->jsmquery);
							$result          = $this->jsmdb->loadResult();
							$delete_season[] = $value;

							if (!$result)
							{
								$this->jsmquery->clear();
								$modified    = $this->jsmdate->toSql();
								$modified_by = $this->jsmuser->get('id');
								$columns     = array('team_id', 'season_id', 'modified', 'modified_by');
								$values = array($data['id'], $value, $this->jsmdb->Quote('' . $modified . ''), $modified_by);
								$this->jsmquery
									->insert($this->jsmdb->quoteName('#__sportsmanagement_season_team_id'))
									->columns($this->jsmdb->quoteName($columns))
									->values(implode(',', $values));
								$this->jsmdb->setQuery($this->jsmquery);

								if (!sportsmanagementModeldatabasetool::runJoomlaQuery())
								{
								}
							}
                            else
                            {
                            $teamname = $data['teamvalue'][$value];
                            $season_teamname = $data['season_teamname'][$value];   
                            $object = new stdClass;
				$object->id          = $result;
                $object->teamname          = $teamname;
                $object->season_teamname          = $season_teamname;
                
				$object->modified    = $this->jsmdate->toSql();
				$object->modified_by = $this->jsmuser->get('id');
				$resultupdate = $this->jsmdb->updateObject('#__sportsmanagement_season_team_id', $object, 'id');  
                                
                            }
						}

						$this->jsmquery->clear();
						$this->jsmquery->delete()->from('#__sportsmanagement_season_team_id')->where('season_id NOT IN (' . implode(",", $delete_season) . ') AND team_id = ' . $data['id']);
						$this->jsmdb->setQuery($this->jsmquery);
						$result = $this->jsmdb->execute();
					}

					(new ExtraFieldsSaveHelper())->save($post, (int) $data['id'], $this->jsmdb);
					$this->jsmapp->setUserState("$this->jsmoption.team_id", $data['id']);
					break;
				default:
					break;
			}

			return true;
		}
		else
		{
			$id = $this->jsmjinput->getInt('id');
			$this->jsmapp->setUserState("$this->jsmoption.club_id", $id);
			$this->jsmapp->setUserState("$this->jsmoption.person_id", $id);
			$this->jsmjinput->set('insert_id', $id);
			$this->jsmjinput->set('person_id', $id);
			return false;
		}
	}

    /**
     * Resolve a native administrator table for a legacy model.
     *
     * Maps historical aliases to their native table names, preserves the
     * resolved SportsManagement database without invoking its resolver again,
     * and keeps the legacy factory only
     * for third-party prefixes or tables without a native implementation.
     *
     * @param string $type Requested table type; defaults to the model name.
     * @param string $prefix Historical table class prefix.
     * @param array $config Additional table factory configuration.
     * @return mixed Native or legacy table, or false if unavailable.
     */
    public function getTable($type = '', $prefix = 'sportsmanagementTable', $config = array())
    {
        $type = $type === '' ? $this->getName() : $type;

        if (!is_string($type) || strlen($type) > 128 || preg_match('/^[A-Za-z][A-Za-z0-9_]*$/D', $type) !== 1) {
            throw new \InvalidArgumentException('Invalid SportsManagement table name.');
        }

        if (strcasecmp((string) $prefix, 'sportsmanagementTable') === 0) {
            $nativeType = match (strtolower($type)) {
                'player' => 'Person',
                'jsmgcalendarimport' => 'Jsmgcalendar',
                'matchsingle' => 'MatchSingle',
                'teamtrainingdata' => 'TeamTrainingData',
                default => ucfirst(strtolower($type)),
            };
            $nativeClass = 'Diddipoeler\\Component\\SportsManagement\\Administrator\\Table\\' . $nativeType . 'Table';

            if (is_subclass_of($nativeClass, Table::class)) {
                // The model constructor has already selected the component database.
                return new $nativeClass($this->jsmdb, true);
            }
        }

        // Retain compatibility for non-database placeholders and external tables.
        $config['dbo'] = $this->jsmdb;
        return Table::getInstance($type, $prefix, $config);
    }

	/**
	 * Method to get the record form.
	 *
	 * @param   array    $data      Data for the form.
	 * @param   boolean  $loadData  True if the form is to load its own data (default case), false if not.
	 *
	 * @return mixed    A JForm object on success, false on failure
	 * @since  1.6
	 */
	public function getForm($data = array(), $loadData = true)
	{
		$cfg_which_media_tool = ComponentHelper::getParams($this->jsmoption)->get('cfg_which_media_tool', 0);
		$show_team_community  = ComponentHelper::getParams($this->jsmoption)->get('show_team_community', 0);
		$cfg_use_plz_table    = ComponentHelper::getParams($this->jsmoption)->get('cfg_use_plz_table', 0);

		// Get the form.
		$form = $this->loadForm('com_sportsmanagement.' . $this->getName(), $this->getName(), array('control' => 'jform', 'load_data' => $loadData));

		if (empty($form))
		{
			return false;
		}

		$joomladirectory = '';

		if ($cfg_which_media_tool == 'media')
		{
			/** welche joomla version ? */
			if (version_compare(substr(JVERSION, 0, 3), '4.0', 'ge'))
			{
				$joomladirectory = 'local-0:/';
			}
		}

		$prefix = $this->jsmapp->getCfg('dbprefix');

		switch ($this->getName())
		{
			case 'position':
				$form->setFieldAttribute('picture', 'type', $cfg_which_media_tool);
				$this->jsmquery->clear();
				$this->jsmquery->select('*');
				$this->jsmquery->from('information_schema.columns');
				$this->jsmquery->where("TABLE_NAME LIKE '" . $prefix . "sportsmanagement_position' ");
				$this->jsmdb->setQuery($this->jsmquery);
				$result = $this->jsmdb->loadObjectList();

				foreach ($result as $field)
				{
					switch ($field->DATA_TYPE)
					{
						case 'varchar':
							$form->setFieldAttribute($field->COLUMN_NAME, 'size', $field->CHARACTER_MAXIMUM_LENGTH);
							break;
					}
				}
				break;
			case 'statistic':
				$form->setFieldAttribute('icon', 'default', ComponentHelper::getParams($this->jsmoption)->get('ph_icon', ''));
				$form->setFieldAttribute('icon', 'directory', $joomladirectory . 'com_sportsmanagement/database/statistics');
				$form->setFieldAttribute('icon', 'type', $cfg_which_media_tool);
				$this->jsmquery->clear();
				$this->jsmquery->select('*');
				$this->jsmquery->from('information_schema.columns');
				$this->jsmquery->where("TABLE_NAME LIKE '" . $prefix . "sportsmanagement_statistic' ");
				$this->jsmdb->setQuery($this->jsmquery);
				$result = $this->jsmdb->loadObjectList();

				foreach ($result as $field)
				{
					switch ($field->DATA_TYPE)
					{
						case 'varchar':
							$form->setFieldAttribute($field->COLUMN_NAME, 'size', $field->CHARACTER_MAXIMUM_LENGTH);
							break;
					}
				}
				break;
			case 'projectreferee':
				$form->setFieldAttribute('picture', 'type', $cfg_which_media_tool);
				break;
			case 'division':
				$form->setFieldAttribute('picture', 'default', ComponentHelper::getParams($this->jsmoption)->get('ph_icon', ''));
				$form->setFieldAttribute('picture', 'directory', $joomladirectory . 'com_sportsmanagement/database/divisions');
				$form->setFieldAttribute('picture', 'type', $cfg_which_media_tool);
				break;
			case 'teamplayer':
				$form->setFieldAttribute('picture', 'default', ComponentHelper::getParams($this->jsmoption)->get('ph_player', ''));
				$form->setFieldAttribute('picture', 'directory', $joomladirectory . 'com_sportsmanagement/database/teamplayers');
				$form->setFieldAttribute('picture', 'type', $cfg_which_media_tool);
				break;
			case 'smquote':
				$form->setFieldAttribute('picture', 'default', ComponentHelper::getParams($this->jsmoption)->get('ph_logo_big', ''));
				$form->setFieldAttribute('picture', 'directory', $joomladirectory . 'com_sportsmanagement/database/persons');
				$form->setFieldAttribute('picture', 'type', $cfg_which_media_tool);
				break;
			case 'jlextfederation':
				$form->setFieldAttribute('assocflag', 'type', $cfg_which_media_tool);
                $form->setFieldAttribute('assocflag', 'default', 'images/com_sportsmanagement/database/flags_associations/placeholder_flags.png' );
                
				$form->setFieldAttribute('picture', 'type', $cfg_which_media_tool);
                $form->setFieldAttribute('picture', 'default', 'images/com_sportsmanagement/database/associations/placeholder_wappen_50.png' );
                
                $form->setFieldAttribute('flag_maps', 'type', $cfg_which_media_tool);
                $form->setFieldAttribute('flag_maps', 'default', 'images/com_sportsmanagement/database/flag_maps/placeholder_wappen_50.png' );

				$this->jsmquery->clear();
				$this->jsmquery->select('*');
				$this->jsmquery->from('information_schema.columns');
				$this->jsmquery->where("TABLE_NAME LIKE '" . $prefix . "sportsmanagement_federations' ");
				$this->jsmdb->setQuery($this->jsmquery);
				$result = $this->jsmdb->loadObjectList();

				foreach ($result as $field)
				{
					switch ($field->DATA_TYPE)
					{
						case 'varchar':
							$form->setFieldAttribute($field->COLUMN_NAME, 'size', $field->CHARACTER_MAXIMUM_LENGTH);
							break;
					}
				}
				break;
			case 'jlextcountry':
				$form->setFieldAttribute('picture', 'default', ComponentHelper::getParams($this->jsmoption)->get('ph_flags', ''));
				$form->setFieldAttribute('picture', 'directory', $joomladirectory . 'com_sportsmanagement/database/flags');
				$form->setFieldAttribute('picture', 'type', $cfg_which_media_tool);
                
                $form->setFieldAttribute('flag_maps', 'type', $cfg_which_media_tool);
                $form->setFieldAttribute('flag_maps', 'default', 'images/com_sportsmanagement/database/flag_maps/placeholder_wappen_50.png' );

				$this->jsmquery->clear();
				$this->jsmquery->select('*');
				$this->jsmquery->from('information_schema.columns');
				$this->jsmquery->where("TABLE_NAME LIKE '" . $prefix . "sportsmanagement_countries' ");

				try
				{
					$this->jsmdb->setQuery($this->jsmquery);
					$result = $this->jsmdb->loadObjectList();

					foreach ($result as $field)
					{
						switch ($field->DATA_TYPE)
						{
							case 'varchar':
								$form->setFieldAttribute($field->COLUMN_NAME, 'size', $field->CHARACTER_MAXIMUM_LENGTH);
								break;
						}
					}
				}
				catch (Exception $e)
				{
					//    // catch any database errors.
					//    $db->transactionRollback();
					//    JErrorPage::render($e);
				}

				break;
			case 'jlextassociation':
				$form->setFieldAttribute('assocflag', 'type', $cfg_which_media_tool);
                $form->setFieldAttribute('assocflag', 'default', 'images/com_sportsmanagement/database/flags_associations/placeholder_flags.png' );
                
				$form->setFieldAttribute('picture', 'type', $cfg_which_media_tool);
                $form->setFieldAttribute('picture', 'default', 'images/com_sportsmanagement/database/associations/placeholder_wappen_50.png' );
                
                $form->setFieldAttribute('flag_maps', 'type', $cfg_which_media_tool);
                $form->setFieldAttribute('flag_maps', 'default', 'images/com_sportsmanagement/database/flag_maps/placeholder_wappen_50.png' );

				$this->jsmquery->clear();
				$this->jsmquery->select('*');
				$this->jsmquery->from('information_schema.columns');
				$this->jsmquery->where("TABLE_NAME LIKE '" . $prefix . "sportsmanagement_jlextassociation' ");
				$this->jsmdb->setQuery($this->jsmquery);
				$result = $this->jsmdb->loadObjectList();

				foreach ($result as $field)
				{
					switch ($field->DATA_TYPE)
					{
						case 'varchar':
							$form->setFieldAttribute($field->COLUMN_NAME, 'size', $field->CHARACTER_MAXIMUM_LENGTH);
							break;
					}
				}
				break;
                
                
			case 'eventtype':
				$form->setFieldAttribute('icon', 'default', ComponentHelper::getParams($this->jsmoption)->get('ph_icon', ''));
				$form->setFieldAttribute('icon', 'directory', $joomladirectory . 'com_sportsmanagement/database/events');
				$form->setFieldAttribute('icon', 'type', $cfg_which_media_tool);

				$this->jsmquery->clear();
				$this->jsmquery->select('*');
				$this->jsmquery->from('information_schema.columns');
				$this->jsmquery->where("TABLE_NAME LIKE '" . $prefix . "sportsmanagement_eventtype' ");

				$this->jsmdb->setQuery($this->jsmquery);

				$result = $this->jsmdb->loadObjectList();

				foreach ($result as $field)
				{
					switch ($field->DATA_TYPE)
					{
						case 'varchar':
							$form->setFieldAttribute($field->COLUMN_NAME, 'size', $field->CHARACTER_MAXIMUM_LENGTH);
							break;
					}
				}
				break;
			case 'round':
				$form->setFieldAttribute('picture', 'default', ComponentHelper::getParams($this->jsmoption)->get('ph_team', ''));
				$form->setFieldAttribute('picture', 'directory', $joomladirectory . 'com_sportsmanagement/database/rounds');
				$form->setFieldAttribute('picture', 'type', $cfg_which_media_tool);
				break;
			case 'project':
				$sports_type_id = $form->getValue('sports_type_id');
				$this->jsmquery->clear();
				$this->jsmquery->select('name');
				$this->jsmquery->from('#__sportsmanagement_sports_type');
				$this->jsmquery->where('id = ' . (int) $sports_type_id);
				$this->jsmdb->setQuery($this->jsmquery);
				$result = $this->jsmdb->loadResult();

				switch (ComponentHelper::getParams($this->jsmoption)->get('which_article_component'))
				{
					case 'com_content':
						$form->setFieldAttribute('category_id', 'type', 'category');
						$form->setFieldAttribute('category_id', 'extension', 'com_content');
						break;
					case 'com_k2':
						$form->setFieldAttribute('category_id', 'type', 'categorylistk2');

						break;
				}
				$form->setFieldAttribute('picture', 'type', $cfg_which_media_tool);
				break;
			case 'projectteam':
				$form->setFieldAttribute('picture', 'type', $cfg_which_media_tool);
                $form->setFieldAttribute('logo_big', 'type', $cfg_which_media_tool);
				$form->setFieldAttribute('trikot_home', 'type', $cfg_which_media_tool);
				$form->setFieldAttribute('trikot_away', 'type', $cfg_which_media_tool);
				break;
			case 'club':
				$row = $this->getTable();
				$row->load((int) $form->getValue('id'));
				$country = $row->country;

				/**
				 * soll die postleitzahlendatentabelle genutzt werden ?
				 */
				if ($cfg_use_plz_table)
				{
					/**
					 * wenn es aber zu dem land keine einträge
					 * in der plz tabelle gibt, dann die normale
					 * eingabe dem user anbieten
					 */
					$this->jsmquery->clear();
					$this->jsmquery->select('count(*) as anzahl');
					$this->jsmquery->from('#__sportsmanagement_countries_plz as a');
					$this->jsmquery->join('INNER', '#__sportsmanagement_countries AS c ON c.alpha2 = a.country_code');
					$this->jsmquery->where('c.alpha3 LIKE ' . $this->jsmdb->Quote('' . $country . ''));
					$this->jsmdb->setQuery($this->jsmquery);
					$result = $this->jsmdb->loadResult();

					if ($result)
					{
						$form->setFieldAttribute('zipcode', 'type', 'dependsql', 'request');
						$form->setFieldAttribute('zipcode', 'size', '10', 'request');
						$form->setFieldAttribute('location', 'type', 'dependsql', 'request');
						$form->setFieldAttribute('location', 'size', '10', 'request');
					}
				}

				if (!$show_team_community)
				{
					$form->setFieldAttribute('merge_teams', 'type', 'hidden');
				}
				
				$form->setFieldAttribute('logo_small', 'type', $cfg_which_media_tool);
				$form->setFieldAttribute('logo_middle', 'type', $cfg_which_media_tool);
				$form->setFieldAttribute('logo_big', 'type', $cfg_which_media_tool);
				$form->setFieldAttribute('trikot_home', 'type', $cfg_which_media_tool);
				$form->setFieldAttribute('trikot_away', 'type', $cfg_which_media_tool);

				$this->jsmquery->clear();
				$this->jsmquery->select('*');
				$this->jsmquery->from('information_schema.columns');
				$this->jsmquery->where("TABLE_NAME LIKE '" . $prefix . "sportsmanagement_club' ");

				$this->jsmdb->setQuery($this->jsmquery);

				$result = $this->jsmdb->loadObjectList();

				foreach ($result as $field)
				{
					switch ($field->COLUMN_NAME)
					{
						case 'country':
						case 'merge_teams':
							break;
						default:
							switch ($field->DATA_TYPE)
							{
								case 'varchar':
									$form->setFieldAttribute($field->COLUMN_NAME, 'size', $field->CHARACTER_MAXIMUM_LENGTH);
									break;
							}
							break;
					}
				}
				break;
			case 'team':
				if (!$show_team_community)
				{
					$form->setFieldAttribute('merge_clubs', 'type', 'hidden');
				}
				$form->setFieldAttribute('picture', 'type', $cfg_which_media_tool);

				$this->jsmquery->clear();
				$this->jsmquery->select('*');
				$this->jsmquery->from('information_schema.columns');
				$this->jsmquery->where("TABLE_NAME LIKE '" . $prefix . "sportsmanagement_team' ");
				$this->jsmdb->setQuery($this->jsmquery);
				$result = $this->jsmdb->loadObjectList();

				foreach ($result as $field)
				{
					switch ($field->COLUMN_NAME)
					{
						case 'country':
						case 'merge_clubs':
							break;
						default:
							switch ($field->DATA_TYPE)
							{
								case 'varchar':
									$form->setFieldAttribute($field->COLUMN_NAME, 'size', $field->CHARACTER_MAXIMUM_LENGTH);
									break;
							}
							break;
					}
				}

				break;
			case 'sportstype':
				$form->setFieldAttribute('icon', 'type', $cfg_which_media_tool);

				$this->jsmquery->clear();
				$this->jsmquery->select('*');
				$this->jsmquery->from('information_schema.columns');
				$this->jsmquery->where("TABLE_NAME LIKE '" . $prefix . "sportsmanagement_sports_type' ");

				$this->jsmdb->setQuery($this->jsmquery);

				$result = $this->jsmdb->loadObjectList();

				foreach ($result as $field)
				{
					switch ($field->DATA_TYPE)
					{
						case 'varchar':
							$form->setFieldAttribute($field->COLUMN_NAME, 'size', $field->CHARACTER_MAXIMUM_LENGTH);
							break;
					}
				}

				break;

			case 'playground':
				$form->setFieldAttribute('picture', 'type', $cfg_which_media_tool);

				$this->jsmquery->clear();
				$this->jsmquery->select('*');
				$this->jsmquery->from('information_schema.columns');
				$this->jsmquery->where("TABLE_NAME LIKE '" . $prefix . "sportsmanagement_playground' ");

				$this->jsmdb->setQuery($this->jsmquery);

				$result = $this->jsmdb->loadObjectList();

				foreach ($result as $field)
				{
					switch ($field->DATA_TYPE)
					{
						case 'varchar':
					//	$form->setFieldAttribute($field->COLUMN_NAME, 'size', $field->CHARACTER_MAXIMUM_LENGTH);
						break;
					}
				}
				break;
			case 'agegroup':
				$form->setFieldAttribute('picture', 'type', $cfg_which_media_tool);
				break;
			case 'league':
				$form->setFieldAttribute('picture', 'type', $cfg_which_media_tool);
				break;
			case 'predictionproject':
				if (version_compare(substr(JVERSION, 0, 3), '4.0', 'ge'))
				{
					$form->setFieldAttribute('champ', 'type', 'radio');
					$form->setFieldAttribute('champ', 'class', 'switcher');
					$form->setFieldAttribute('joker', 'type', 'radio');
					$form->setFieldAttribute('joker', 'class', 'switcher');
				}

				break;
			case 'player':
				switch ($form->getValue('person_art'))
				{
					case 1:
						//            $form->setFieldAttribute('person_id1', 'type', 'hidden');
						//            $form->setFieldAttribute('person_id2', 'type', 'hidden');
						break;
					case 2:
						//            $form->setFieldAttribute('person_id1', 'type', 'personlist');
						//            $form->setFieldAttribute('person_id2', 'type', 'personlist');
						break;
				}

				//        $form->setFieldAttribute('picture', 'default', ComponentHelper::getParams($this->jsmoption)->get('ph_player_men_small',''));
				//        $form->setFieldAttribute('picture', 'directory', 'com_sportsmanagement/database/persons');
				$form->setFieldAttribute('picture', 'type', $cfg_which_media_tool);

				if (version_compare(substr(JVERSION, 0, 3), '4.0', 'ge'))
				{
					$form->setFieldAttribute('injury', 'type', 'radio');
					$form->setFieldAttribute('injury', 'class', 'switcher');
					$form->setFieldAttribute('suspension', 'type', 'radio');
					$form->setFieldAttribute('suspension', 'class', 'switcher');
					$form->setFieldAttribute('away', 'type', 'radio');
					$form->setFieldAttribute('away', 'class', 'switcher');
				}

				$this->jsmquery->clear();
				$this->jsmquery->select('*');
				$this->jsmquery->from('information_schema.columns');
				$this->jsmquery->where("TABLE_NAME LIKE '" . $prefix . "sportsmanagement_person' ");

				$this->jsmdb->setQuery($this->jsmquery);

				$result = $this->jsmdb->loadObjectList();

				foreach ($result as $field)
				{
					switch ($field->DATA_TYPE)
					{
						case 'varchar':
					//	$form->setFieldAttribute($field->COLUMN_NAME, 'size', $field->CHARACTER_MAXIMUM_LENGTH);
						break;
					}
				}

				break;
		}

		return $form;
	}

	/**
	 * Method to get the script that have to be included on the form
	 *
	 * @return string    Script files
	 */
	public function getScript()
	{
		return 'administrator/components/com_sportsmanagement/models/forms/sportsmanagement.js';
	}

	/**
	 * Method to save item order
	 *
	 * @access public
	 * @return boolean    True on success
	 * @since  1.5
	 */
	function saveorder($pks = null, $order = null)
	{

		$row = $this->getTable();

		// Update ordering values
		for ($i = 0; $i < count($pks); $i++)
		{
			$row->load((int) $pks[$i]);
			$row->ordering = $pks[$i];

			if ($row->ordering != $order[$i])
			{
				switch ($this->getName())
				{
					case 'season':
						$row->ordering = substr($row->name, 0, 4);
						break;
						case 'division':
						$row->ordering = $order[$i];
						break;
					default:
						if ( $order[$i] )
						{
						$row->ordering = $order[$i];
						}
						break;
				}

				$row->modified    = $this->jsmdate->toSql();
				$row->modified_by = $this->jsmuser->get('id');

				if (!$row->store())
				{
					Log::add(__METHOD__ . ': table store failed.', Log::ERROR, 'com_sportsmanagement');

					return Text::_('JGLOBAL_SAVE_SORT_NO');
				}
			}
			else
			{
				switch ($this->getName())
				{
					case 'season':
						$row->ordering    = substr($row->name, 0, 4);
						$row->modified    = $this->jsmdate->toSql();
						$row->modified_by = $this->jsmuser->get('id');

						if (!$row->store())
						{
							Log::add(__METHOD__ . ': table store failed.', Log::ERROR, 'com_sportsmanagement');

							return Text::_('JGLOBAL_SAVE_SORT_NO');
						}
						break;
				}
			}
		}

		return Text::_('JGLOBAL_SAVE_SORT_YES');
	}

    /**
     * Retrieve a remote raster image once and store it only after validation.
     * Rejects unsupported schemes, embedded credentials and non-image responses.
     * Uses the existing Joomla HTTP client and image filename sanitiser.
     * A failed transfer does not change the stored image reference.
     *
     * @param string $url Remote image URL.
     * @param string $directory Component-owned relative image directory.
     * @param string $filename Suggested local filename.
     * @return string|null Stored relative path, or null on failure.
     */
    private function saveRemoteImage(string $url, string $directory, string $filename): ?string
    {
        try
        {
            $parts = parse_url($url);
            if (!filter_var($url, FILTER_VALIDATE_URL) || !is_array($parts)
                || !in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)
                || empty($parts['host']) || isset($parts['user']) || isset($parts['pass'])
                || $filename === '')
            {
                throw new \RuntimeException('Invalid remote image URL or filename.');
            }

            $response = HttpFactory::getHttp(new Registry(), ['curl', 'stream'])->get($url, [], 15);
            $content = $response->body ?? null;
            if ((int) $response->code !== 200 || !is_string($content)
                || $content === '' || strlen($content) > 10 * 1024 * 1024)
            {
                throw new \RuntimeException('Remote image transfer failed or exceeded the size limit.');
            }

            $image = @getimagesizefromstring($content);
            $extensions = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_GIF => 'gif', IMAGETYPE_WEBP => 'webp'];
            $extension = $extensions[$image[2] ?? 0] ?? null;
            if ($extension === null)
            {
                throw new \RuntimeException('Unsupported remote image format.');
            }

            $filename = ImageSelectSM::sanitize($directory, pathinfo($filename, PATHINFO_FILENAME) . '.' . $extension);
            if (!is_string($filename) || $filename === '' || basename($filename) !== $filename)
            {
                throw new \RuntimeException('Invalid local image filename.');
            }

            $relative = $directory . $filename;
            $target = JPATH_ROOT . '/' . $relative;
            if (file_exists($target) || is_link($target))
            {
                throw new \RuntimeException('Remote image target already exists.');
            }
            if (file_put_contents($target, $content, LOCK_EX) !== strlen($content))
            {
                throw new \RuntimeException('Could not write remote image.');
            }
            return $relative;
        }
        catch (\Throwable $exception)
        {
            $this->jsmapp->enqueueMessage('SportsManagement: remote image could not be saved.', 'warning');
            return null;
        }
    }

    /**
     * Validate a persisted team or project-team identifier without coercion.
     * Accepts positive decimal IDs including zero-padded legacy strings.
     * @param mixed $value Raw identifier.
     * @return int Positive identifier or zero on invalid input.
     */
    private function positiveTrainingId(mixed $value): int
    {
        if (is_string($value) && strlen($value) <= 64 && preg_match('/^[0-9]+$/D', $value) === 1) {
            $value = ltrim($value, '0');
        } elseif (!is_int($value)) {
            return 0;
        }

        $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        return $id === false ? 0 : $id;
    }

    /**
     * Delegate legacy training edits to the native Joomla administrator model.
     * Requires a persisted owning team and uses the same database connection
     * as the legacy caller. Propagates rejected operations to the save caller.
     * @param array $post Submitted training controls.
     * @param int $teamId Persisted owning team identifier.
     * @return bool Whether all requested training operations succeeded.
     */
    private function saveLegacyTrainingData(array $post, int $teamId): bool
    {
        if (empty($post['delete']) && empty($post['tdids']) && empty($post['add_trainingData'])) {
            return true;
        }

        if ($teamId <= 0) {
            $this->setError(Text::_('JERROR_ALERTNOAUTHOR'));
            return false;
        }

        try {
            $model = $this->jsmapp->bootComponent('com_sportsmanagement')
                ->getMVCFactory()->createModel('Team', 'Administrator', ['ignore_request' => true]);
            if (!$model instanceof \Diddipoeler\Component\SportsManagement\Administrator\Model\TeamModel) {
                throw new \RuntimeException('Native team model unavailable.');
            }
            $model->useResolvedDatabase($this->jsmdb);

            if (!empty($post['delete']) && (!is_array($post['delete'])
                || !$model->DeleteTrainigData(reset($post['delete']), $teamId))) {
                throw new \RuntimeException('Training deletion rejected.');
            }
            if (!empty($post['tdids']) && !$model->UpdateTrainigData($post, $teamId)) {
                throw new \RuntimeException('Training update rejected.');
            }
            if (!empty($post['add_trainingData']) && !$model->addNewTrainigData($teamId)) {
                throw new \RuntimeException('Training creation rejected.');
            }
            return true;
        } catch (\Throwable $error) {
            $this->setError(Text::_('JLIB_APPLICATION_ERROR_SAVE_FAILED'));
            return false;
        }
    }

	/**
	 * Method to get the data that should be injected in the form.
	 *
	 * @return mixed    The data for the form.
	 * @since  1.6
	 */
	protected function loadFormData()
	{
		// Check the session for previously entered form data.
		$data = $this->jsmapp->getUserState('com_sportsmanagement.edit.' . $this->getName() . '.data', array());

		if (empty($data))
		{
			$data = $this->getItem();
		}

		switch ($this->getName())
		{
			case 'league':
				if (!$data->middle_name)
				{
					$data->middle_name = $data->name;
				}

				if (!$data->short_name)
				{
					$data->short_name = $data->name;
				}
				break;
		}

		return $data;
	}

	/**
	 * Check component-level Joomla edit permission for legacy model callers.
     * Rejects unauthenticated users and does not consult unrelated message assets.
	 *
	 * @param   array   $data  An array of input data.
	 * @param   string  $key   The name of the key for the primary key.
	 *
	 * @return boolean
	 * @since  1.6
	 */
	protected function allowEdit($data = array(), $key = 'id')
	{
        $identity = $this->jsmapp->getIdentity();
        return $identity !== null && (int) $identity->id > 0
            && $identity->authorise('core.edit', 'com_sportsmanagement');
	}

}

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


