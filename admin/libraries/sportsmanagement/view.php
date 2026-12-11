<?php
/**
 * Legacy SportsManagement administrator view compatibility base.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 * @package    SportsManagement
 * @subpackage libraries
 * @file       view.php
 */
defined('_JEXEC') or die();
use Joomla\CMS\Application\AdministratorApplication;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Layout\FileLayout;
use Joomla\CMS\Table\Table;
use Joomla\CMS\MVC\View\GenericDataException;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Factory;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Toolbar\ToolbarHelper;
use Joomla\CMS\Toolbar\Toolbar;
use Joomla\CMS\Uri\Uri;
use Joomla\CMS\Log\Log;
use Joomla\CMS\Form\Form;
use Joomla\CMS\MVC\Model\BaseDatabaseModel;
use sportsmanagementView as GlobalSportsmanagementView;

/** Joomla 5/6 administrator behaviors required by legacy views. */
// Use the owning component's helper path even before Joomla dispatches it.
HTMLHelper::addIncludePath(JPATH_ADMINISTRATOR . '/components/com_sportsmanagement/helpers/html');
//HTMLHelper::_('behavior.formvalidator');
//HTMLHelper::_('behavior.keepalive');
//HTMLHelper::_('jquery.framework');

//$app = Factory::getApplication();
//$document = $app->getDocument();
//$wa = $document->getWebAssetManager();

//$wa->useScript('core');
//$wa->useScript('form.validate');
//$wa->useScript('keepalive');
?>

<?PHP

/**
 * sportsmanagementView
 *
 * @package
 * @author    diddi
 * @copyright 2014
 * @version   5.6.0
 * @access    public
 */
class sportsmanagementView extends BaseHtmlView
{
	protected $icon = '';
	protected $title = '';
	protected $layout = '';
	protected $tmpl = '';
	protected $table_data_class = '';
	protected $table_data_div = '';
    public $itemname;
    
    /**
	 * A \JForm instance with filter fields.
	 *
	 * @var    \JForm
	 * @since  3.6.3
	 */
	public $filterForm;

	/**
	 * An array with active filters.
	 *
	 * @var    array
	 * @since  3.6.3
	 */
	public $activeFilters;
	
    /** https://cdnjs.com/libraries/bootstrap-fileinput */
	public $bootstrap_fileinput_version = '5.1.0';
    /** https://cdnjs.com/libraries/popper.js */
    public $bootstrap_fileinput_popperversion = '2.10.2';
    
	public $bootstrap_fileinput_bootstrapversion = '5.1.0';
	/** https://cdnjs.com/libraries/leaflet */
	public $leaflet_version = '1.7.1';
	public $leaflet_css_integrity = 'sha512-xodZBNTC5n17Xt2atTPuE1HxjVMSvLVW9ocqUKLsCC5CXdbqCmblAshOMAS6/keqq/sMZMZ19scR4PsZChSR7A==';
	public $leaflet_js_integrity = 'sha512-XQoYMqMTK8LvdxXYG3nZ448hOEQiglfqkJs1NOQV44cWnUrBc8PkAOcXy20w0vlaXaVUearIOBhiXZ5V3ynxwA==';

	
    /** @var    array    An array of tips */
	public $tips = array();
	/** @var    array    An array of warnings */
	public $warnings = array();
    /** @var    array    An array of notes */
	public $notes = array();


    public $jsmstartzeit = 0;
	public $jsmendzeit = 0;
	public $jsmseitenaufbau = 0;
	
	/**
	 * Prepare the administrator view, register shared assets and configure
	 * navigation before handing rendering to the Joomla HTML view.
	 *
	 * @param mixed $tpl Optional template name.
	 * @return void
	 */
	public function display($tpl = null)
	{
		/**
		 * alle fehlermeldungen online ausgeben
		 * mit der kategorie: jsmerror
		 */
		Log::addLogger(array('logger' => 'messagequeue'), Log::ALL, array('jsmerror'));
		/**
		 * fehlermeldungen datenbankabfragen
		 */
		Log::addLogger(array('logger' => 'database', 'db_table' => '#__sportsmanagement_log_entries'), Log::ALL, array('dblog'));
		/**
		 * laufzeit datenbankabfragen
		 */
		Log::addLogger(array('logger' => 'database', 'db_table' => '#__sportsmanagement_log_entries'), Log::ALL, array('dbperformance'));

		$this->app       = Factory::getContainer()->get(AdministratorApplication::class);
		$this->starttime = microtime();

		/**
		 * Check for errors.
		 */
		/*
        if (count($this->errors = $this->get('Errors')))
        {
         $this->app->enqueueMessage(implode("\n",$this->errors));
         return false;
        }
        */
		$this->layout = $this->getLayout();
		$this->uri = Uri::getInstance();

		/** alles aufrufen was für die views benötigt wird */
		$this->document = $this->getDocument();
		$wa = $this->document->getWebAssetManager();

		$this->useScriptAsset(
			$wa,
			'com_sportsmanagement.legacy.joomla-functions',
			Uri::root() . 'administrator/components/com_sportsmanagement/assets/js/joomla4functions.js',
			array('core')
		);
		$this->useStyleAsset($wa, 'com_sportsmanagement.legacy.extended', Uri::root() . 'administrator/components/com_sportsmanagement/assets/css/extended-1.1.css');
		$this->useStyleAsset($wa, 'com_sportsmanagement.legacy.extended4', Uri::root() . 'administrator/components/com_sportsmanagement/assets/css/extended_4.css');
		$this->useStyleAsset($wa, 'com_sportsmanagement.legacy.stylebox', Uri::root() . 'administrator/components/com_sportsmanagement/assets/css/stylebox.css');
		$this->useStyleAsset($wa, 'com_sportsmanagement.legacy.stylebox4', Uri::root() . 'administrator/components/com_sportsmanagement/assets/css/stylebox_4.css');

/**
* https://codepen.io/johnbocook/pen/vZoZpK
 * https://cdnjs.com/libraries/select2
 */
/** neu für die options mit suche*/
$this->useScriptAsset(
    $wa,
    'com_sportsmanagement.legacy.select2-cdn',
    'https://cdnjs.cloudflare.com/ajax/libs/select2/4.0.13/js/select2.min.js',
    array('jquery')
);
$wa->addInlineScript(
'
$(document).ready(function() {
    var $progControl = $(".progControlSelect2").select2({
       // placeholder: "Neue Mannschaft",
      //maximumSelectionLength: 2
    });
    $(".AGSPlan").on("click", function() {
        $progControl.val(["aa", "ac", "ae"]).trigger("change");
    });
    $(".TradPlan").on("click", function() {
        $progControl.val(["aa", "ab", "af"]).trigger("change");
    });
    $(".RegStudent").on("click", function() {
        $progControl.val(["ag", "ah", "ai", "aj"]).trigger("change");
    });
    $(".Other").on("click", function() {
        $progControl.val(["ak"]).trigger("change");
    });
    $(".clearSelect2").on("click", function() {
        $progControl.val(null).trigger("change");
    });

   

    alertify.defaults = {
        glossary: {
            title: "Nothing to see here...",
            ok: "I AM a silly guy"
        },
        theme: {
            input: "ajs-input",
            ok: "ajs-ok",
            cancel: "ajs-cancel"
        }
    };

    //Disable select open on option remove
    $("select").on("select2:unselect", function (evt) {
        if (!evt.params.originalEvent) {
            return;
        }
        evt.params.originalEvent.stopPropagation();
    });


});

',
    array(),
    array(),
    array('com_sportsmanagement.legacy.select2-cdn')
);

$this->useStyleAsset($wa, 'com_sportsmanagement.legacy.select2-cdn', 'https://cdnjs.cloudflare.com/ajax/libs/select2/4.0.13/css/select2.min.css');
$this->useStyleAsset($wa, 'com_sportsmanagement.legacy.alertify', '//cdn.jsdelivr.net/alertifyjs/1.10.0/css/alertify.min.css');
$this->useStyleAsset($wa, 'com_sportsmanagement.legacy.alertify-default', '//cdn.jsdelivr.net/alertifyjs/1.10.0/css/themes/default.min.css');
$this->useStyleAsset($wa, 'com_sportsmanagement.legacy.alertify-semantic', '//cdn.jsdelivr.net/alertifyjs/1.10.0/css/themes/semantic.min.css');
$this->useStyleAsset($wa, 'com_sportsmanagement.legacy.alertify-bootstrap', '//cdn.jsdelivr.net/alertifyjs/1.10.0/css/themes/bootstrap.min.css');
$wa->addInlineStyle(
			'
.container {
    //font-size: 20px;
    //width: 1000px;
}
.title {
    font-size: 16px;
    background: black;
    width: 100%;
    margin: 0;
    padding: 8px;
    color: white;
    text-align: center;
}
.content {
    padding-top: 20px;
}
.full {
    text-align: center;
}
.bg {
    padding: 15px;
    background: #bfe6e4;
}
input[type="button"] {
    display: block;
    width: 200px;
    margin-bottom: 4px;
    cursor: pointer;
}
.btn-success {
    color: #fff;
    background-color: #246b24;
    border-color: #1e5f1e;
}

.btn.btn-default.btn-sm.Other {
    border: 1px solid #292b2c;
    border: 1px solid rgba(0, 0, 0, 0.17);
    background: #464646;
    color: white;
}
.btn.btn-default.btn-sm.Other:hover {
    background: #333333;
}
input.clearSelect2, input.Submit {
    margin-top: 15px;
    width: 99px;
    display: inline-block;
}
.clearSelect2 {
    background: red;
}
.progControlSelect2 {
    width: 350px;
}
.select2-container--default .select2-selection--multiple .select2-selection__choice {
    border-radius: 0;
}
.purple {
    color: #980798;
}
.select2-selection__choice__remove {
    color: #5a5a5a !important;
    position: relative;
    top: -1px;
    font-size: 13px;
}
.ajs-button {
    cursor: pointer;
}
@media (min-width: 576px)
_grid.scss:24
.container {
    width: 100%;
    max-width: 100%;
}
'
		);
?>        
   
        
<?php        
// css parameter of formbehavior2::select2
// for details http://ivaynberg.github.io/select2/		
$wa->addInlineStyle(
			'
img.sportsmanagement-img-preview {
  width: auto;
  height: 50px;
}			
			
img.item {
    padding-right: 10px;
    vertical-align: middle;
}
img.car {
    height: 25px;
}'
		);		
		
	$this->useScriptAsset(
		$wa,
		'com_sportsmanagement.legacy.sm-functions',
		Uri::root() . '/components/com_sportsmanagement/assets/js/sm_functions.js',
		array('core')
	);
	$this->jinput         = $this->app->getInput();
	$this->option         = $this->jinput->getCmd('option');
    $this->return         = $this->jinput->getCmd('return');
	$this->format         = $this->jinput->getCmd('format');
	$this->view           = $this->jinput->getCmd('view', 'cpanel');
	$this->tmpl           = $this->jinput->getCmd('tmpl', '');
	$this->modalheight    = ComponentHelper::getParams($this->jinput->getCmd('option'))->get('modal_popup_height', 600);
	$this->modalwidth     = ComponentHelper::getParams($this->jinput->getCmd('option'))->get('modal_popup_width', 900);
	$this->project_id     = $this->jinput->get('pid');
    $this->_persontype     = $this->jinput->get('persontype');
	$this->jsmmessage     = '';
	$this->jsmmessagetype = 'notice';
	
	$mdlProject               = BaseDatabaseModel::getInstance('Project', 'sportsmanagementModel');
	$this->templateConfig = $mdlProject->getTemplateConfig($this->project_id, 'backend_' . $this->getName());
		
		
		switch ($this->view)
		{
			case 'smquotetxt':
            case 'installhelper':
				break;
			default:
				$this->state          = $this->get('State');
				break;
		}
	
    $this->dragable_group = '';
		$this->sortColumn = '';
		$this->sortDirection = '';
        $this->ordering = true;
        if ( $this->state )
        {
        try{
        $this->sortColumn = $this->escape($this->state->get('list.ordering'));
        $this->sortDirection  = $this->escape($this->state->get('list.direction'));
		 }
catch (Exception $e)
{
//Log::add(Text::_(__METHOD__ . ' ' . __LINE__ . ' ' . $e->getCode()), Log::ERROR, 'jsmerror');
//Log::add(Text::_(__METHOD__ . ' ' . __LINE__ . ' ' . $e->getMessage()), Log::ERROR, 'jsmerror');
}
}

/** soll der link zur bewertung der komponente angezeigt werden ? */		
if (ComponentHelper::getParams($this->option)->get('show_jed_link'))
{
Log::add(Text::_('COM_SPORTSMANAGEMENT_SETTINGS_SHOW_JED_LINK_TEXT'), Log::NOTICE, 'jsmerror');
$this->app->enqueueMessage(Text::_('COM_SPORTSMANAGEMENT_SETTINGS_SHOW_JED_LINK_TEXT'), 'Notice');	
}		
		
		
		
if (preg_match("/ordering/i", $this->sortColumn)) {
   $this->saveOrderButton = false;
} else {
   $this->saveOrderButton = true;
}
        //$this->saveOrder = $this->sortColumn == 'a.ordering';
        
/*
		if (isset($this->state))
		{
			$this->sortDirection = $this->state->get('list.direction');
			$this->sortColumn    = $this->state->get('list.ordering');
            //$this->saveOrder = $this->sortColumn == 'ordering';
            $this->saveOrder = true;
            //$ordering   = ($this->sortColumn == 'ordering');
            $this->ordering = true;
		}
*/
		if (ComponentHelper::getParams($this->option)->get('cfg_which_database'))
		{
			$this->jsmmessage = 'Sie haben Zugriff auf die externe Datenbank';
		}

		if (!$this->project_id)
		{
			$this->project_id = $this->app->getUserState("$this->option.pid", '0');
		}

		$this->user        = $this->app->getIdentity();
		$this->request_url = $this->uri->toString();

		switch ($this->view)
		{
			case 'predictions':
			case 'extensions':
			break;
			default:
			$this->model = $this->getModel();
			break;
		}
        
        switch ($this->view)
		{
			case 'seasons':
            case 'leagues':
            case 'sportstypes':
            case 'jlextfederations':
            case 'jlextcountries':
            case 'jlextassociations':
            case 'positions':
            case 'eventtypes':
            case 'agegroups':

            case 'clubs':
            case 'teams':
            case 'players':
            case 'playgrounds':
            case 'rosterpositions':

            case 'predictiongames':
			case 'predictiontemplates':
			case 'predictiongroups':
			case 'predictionmembers':
            case 'extrafields':
            case 'clubnames':

            case 'templates':

case 'divisions':
case 'projectreferees':
case 'projectteams':				
case 'rounds':
case 'teamplayers':
            
            $this->filterForm    = $this->model->getFilterForm();
            $this->activeFilters = $this->model->getActiveFilters();

$wa->addInlineScript(
"
$('.js-stools-btn-clear').addClass('disabled');
$(document).on('click','.js-stools-btn-filter', function(){
console.log('hallo filter options');
    //your code here
$('.js-stools-container-filters').toggleClass('js-stools-container-filters-visible');
 });

 $(document).on('click','.js-stools-btn-clear', function(){
console.log('hallo zurücksetzen');
    //your code here

//$('.js-stools-container-filters').removeClass('js-stools-container-filters-visible');
//this.form.submit();
Joomla.resetFilters(this);
 });
",
array(),
array(),
array('jquery', 'core')
);
                    
                    
if ( $this->activeFilters )
{
$wa->addInlineScript(
						"
$('.js-stools-btn-clear').removeClass('disabled');						
						",
                        array(),
                        array(),
                        array('jquery')
                    );

}                    
            
			break;
		}
        

		/** bei der einzelverarbeitung */
		if ($this->layout == 'edit'
			|| $this->layout == 'edit_3'
			|| $this->layout == 'edit_4'
		)
		{
			switch ($this->view)
			{
				case 'match':
				case 'predictionproject':

					// Case 'jsmgcalendar':
					break;
				default:
					$this->addTemplatePath(JPATH_ADMINISTRATOR . '/components/com_sportsmanagement/tmpl/fieldsets');

					/** Get the Data */
					$this->form   = $this->get('Form');
					$this->item   = $this->get('Item');
					$this->script = $this->get('Script');

					$wa->addInlineScript(
						"
	Joomla.submitbutton = function(task)
	{
		if (task == '" . $this->view . ".cancel' || document.formvalidator.isValid(document.getElementById('adminForm')))
		{
			Joomla.submitform(task, document.getElementById('adminForm'));
		}
	};

",
                        array(),
                        array(),
                        array('core')
					);

					break;
			}
			
/** hier wird der name für den button des bilderuploads gesetzt */			
switch ($this->view)
{
case 'club':
case 'playground':
case 'league':
case 'person':
case 'position':
case 'agegroup':
case 'sportstype':		
case 'eventtype':
case 'project':		
case 'jlextassociation':			
$this->app->setUserState('com_sportsmanagement.itemname', Text::_($this->item->name) );
break;
case 'teamplayer':
case 'projectreferee':
$mdlPerson = BaseDatabaseModel::getInstance("player", "sportsmanagementModel");
$project_person = $mdlPerson->getPerson($this->item->person_id);
$this->app->setUserState('com_sportsmanagement.itemname', $project_person->lastname . ' - ' . $project_person->firstname);
break;
case 'player':
$this->app->setUserState('com_sportsmanagement.itemname', $this->item->lastname.' '.$this->item->firstname);
break;
case 'smquote':
$this->app->setUserState('com_sportsmanagement.itemname', $this->item->author);		
break;

case 'projectteam':
$team_id = $this->item->team_id;
$season_team = Table::getInstance('seasonteam', 'sportsmanagementTable');
$season_team->load($team_id);
$mdlTeam = BaseDatabaseModel::getInstance('Team', 'sportsmanagementModel');
$this->project_team = $mdlTeam->getTeam($season_team->team_id, 0);
$this->app->setUserState('com_sportsmanagement.itemname', $this->project_team->name);

break;		
}
            
            
            
            
		}

		/** in der listansicht */
		else
		{
			if ($this->format != 'json')
			{
				/** dadurch werden die spaltenbreiten optimiert */
				$this->useStyleAsset($wa, 'com_sportsmanagement.legacy.form-control', Uri::root() . 'administrator/components/com_sportsmanagement/assets/css/form_control.css');
			}

			switch ($this->view)
			{
				case 'predictions':
				case 'extensions':
				case 'jlxmlexports':
				case 'treeto':
				case 'jlextdfbkeyimport':
				case 'transifex':
                case 'imagelist':
				break;
				default:
				$this->items      = $this->get('Items');
				$this->total      = $this->get('Total');
				$this->pagination = $this->get('Pagination');
				break;
			}

			$this->user        = $this->app->getIdentity();
			$this->config      = Factory::getContainer()->get('config');
			$this->request_url = $this->uri->toString();
		}

		if (ComponentHelper::getParams($this->option)->get('show_debug_info_backend'))
		{
		}

		// Only these two migrated forms bypass the shared legacy edit layout.
        if (in_array($this->view, ['teamplayer', 'projectreferee'], true)
            && in_array($this->getLayout(), ['edit', 'edit_4'], true)
            && is_file(JPATH_ADMINISTRATOR . '/components/com_sportsmanagement/tmpl/' . $this->view . '/edit.php')) {
            $this->addTemplatePath(JPATH_ADMINISTRATOR . '/components/com_sportsmanagement/tmpl/' . $this->view);
            $this->setLayout('edit');
        } else {
            $this->setLayout($this->getLayout() . '_4');
        }
		$this->table_data_class = 'table table-striped';
		$this->table_data_div   = '</div>';

		$this->init();
		$this->addToolbar();

		// Hier wird gesteuert, welcher menüeintrag aktiv ist.
		switch ($this->view)
		{
			case 'projects':
			case 'projectteams':
			case 'rounds':
			case 'teamplayers':
			case 'templates':
			case 'projectreferees':
			case 'projectpositions':
			case 'treetos':
			case 'divisions':
			case 'githubinstall':
				sportsmanagementHelper::addSubmenu('projects');
				break;
			case 'predictions':
			case 'predictiongames':
			case 'predictiongroups':
			case 'predictionmembers':
			case 'predictiontemplates':
			case 'predictionrounds':
				sportsmanagementHelper::addSubmenu('predictions');
				break;
			case 'currentseasons':
				sportsmanagementHelper::addSubmenu('currentseasons');
				break;
			case 'jsmgcalendars':
				sportsmanagementHelper::addSubmenu('googlecalendar');
				break;
			case 'extensions':
				sportsmanagementHelper::addSubmenu('extensions');
				break;
			case 'specialextensions':
				sportsmanagementHelper::addSubmenu('specialextensions');
				break;
			default:
				sportsmanagementHelper::addSubmenu('cpanel');
				break;
		}

		parent::display($tpl);
	}

	/**
	 * Register and use a script through Joomla's WebAssetManager.
	 *
	 * @param   object  $wa            WebAssetManager instance.
	 * @param   string  $name          Asset name.
	 * @param   string  $uri           Asset URI.
	 * @param   array   $dependencies  Asset dependencies.
	 *
	 * @return void
	 */
	private function useScriptAsset($wa, string $name, string $uri, array $dependencies = array()): void
	{
		if (!$wa->assetExists('script', $name))
		{
			$wa->registerScript($name, $uri, array(), array(), $dependencies);
		}

		$wa->useScript($name);
	}

	/**
	 * Register and use a stylesheet through Joomla's WebAssetManager.
	 *
	 * @param   object  $wa            WebAssetManager instance.
	 * @param   string  $name          Asset name.
	 * @param   string  $uri           Asset URI.
	 * @param   array   $dependencies  Asset dependencies.
	 *
	 * @return void
	 */
	private function useStyleAsset($wa, string $name, string $uri, array $dependencies = array()): void
	{
		if (!$wa->assetExists('style', $name))
		{
			$wa->registerStyle($name, $uri, array(), array(), $dependencies);
		}

		$wa->useStyle($name);
	}

	/**
	 * Provide an optional initialization hook for administrator subclasses.
	 * The base implementation intentionally performs no additional work.
	 *
	 * @return void
	 */
	protected function init()
	{
	}

	/**
	 * Configure administrator toolbar and sidebar actions for the active view.
	 * Uses the component permission helper to determine available actions.
	 *
	 * @return void
	 */
	protected function addToolbar()
	{
		$canDo = sportsmanagementHelper::getActions();
        $myoptions = array();

		JHtmlSidebar::setAction('index.php?option=com_sportsmanagement');

		switch ($this->view)
		{
			//case 'projects':
			//case 'players':
			case 'predictiongames':
			case 'predictionrounds':
			//case 'jlextfederations':
			//case 'jlextassociations':
			//case 'jlextcountries':
			//case 'agegroups':
			//case 'eventtypes':
			//case 'leagues':
			//case 'seasons':
			case 'sportstypes':
			//case 'positions':
			case 'clubnames':
			//case 'clubs':
			//case 'teams':
			//case 'playgrounds':
			//case 'rounds':
			//case 'divisions':
			case 'extrafields':
			//case 'teamplayers':
				JHtmlSidebar::addFilter(
					Text::_('JOPTION_SELECT_PUBLISHED'),
					'filter_state',
					HTMLHelper::_('select.options', HTMLHelper::_('jgrid.publishedOptions'), 'value', 'text', $this->state->get('filter.state'), true)
				);
				break;
			case 'clubs':
				/*
				JHtmlSidebar::addFilter(
					Text::_('JOPTION_SELECT_PUBLISHED'),
					'filter_state',
					HTMLHelper::_('select.options', HTMLHelper::_('jgrid.publishedOptions'), 'value', 'text', $this->state->get('filter.state'), true)
				);
*/
//				$myoptions[] = HTMLHelper::_('select.option', '1', Text::_('JNO'));
//				$myoptions[] = HTMLHelper::_('select.option', '2', Text::_('JYES'));
//				JHtmlSidebar::addFilter(
//					Text::_('COM_SPORTSMANAGEMENT_GLOBAL_SELECT_GEO_DATEN'),
//					'filter_geo_daten',
//					HTMLHelper::_('select.options', $myoptions, 'value', 'text', $this->state->get('filter.geo_daten'), true)
//				);
                    
//                    unset($myoptions);
//                    $myoptions[] = HTMLHelper::_('select.option', '0', Text::_('JNO'));
//				$myoptions[] = HTMLHelper::_('select.option', '1', Text::_('JYES'));
//				JHtmlSidebar::addFilter(
//					Text::_('COM_SPORTSMANAGEMENT_GLOBAL_SELECT_STANDARD_PICTURE'),
//					'filter_standard_picture',
//					HTMLHelper::_('select.options', $myoptions, 'value', 'text', $this->state->get('filter.standard_picture'), true)
//				);

//				if (isset($this->search_nation) && is_array($this->association))
//				{
//					JHtmlSidebar::addFilter(
//						Text::_('COM_SPORTSMANAGEMENT_GLOBAL_SELECT_ASSOCIATION'),
//						'filter_association',
//						HTMLHelper::_('select.options', $this->association, 'value', 'text', $this->state->get('filter.association'), true)
//					);
//				}

				break;
			case 'smquotes':
				/*
				JHtmlSidebar::addFilter(
					Text::_('JOPTION_SELECT_PUBLISHED'),
					'filter_state',
					HTMLHelper::_('select.options', HTMLHelper::_('jgrid.publishedOptions'), 'value', 'text', $this->state->get('filter.state'), true)
				);
				*/
				/*
				JHtmlSidebar::addFilter(
					Text::_('JOPTION_SELECT_CATEGORY'),
					'filter_category_id',
					HTMLHelper::_('select.options', HTMLHelper::_('category.options', 'com_sportsmanagement'), 'value', 'text', $this->state->get('filter.category_id'))
				);
				*/
				break;
		}
/*
		if (isset($this->search_nation))
		{
			JHtmlSidebar::addFilter(
				Text::_('COM_SPORTSMANAGEMENT_GLOBAL_SELECT_COUNTRY'),
				'filter_search_nation',
				HTMLHelper::_('select.options', $this->search_nation, 'value', 'text', $this->state->get('filter.search_nation'), true)
			);
			
		}
            */
        switch ($this->view)
		{
		 case 'clubs':
				if (isset($this->search_nation) && is_array($this->association))
				{
					JHtmlSidebar::addFilter(
						Text::_('COM_SPORTSMANAGEMENT_GLOBAL_SELECT_ASSOCIATION'),
						'filter_association',
						HTMLHelper::_('select.options', $this->association, 'value', 'text', $this->state->get('filter.association'), true)
					);
				}             
         break;
         }



		if (isset($this->unique_id))
		{
			JHtmlSidebar::addFilter(
				Text::_('COM_SPORTSMANAGEMENT_GLOBAL_SELECT_UNIQUE_ID'),
				'filter_unique_id',
				HTMLHelper::_('select.options', $this->unique_id, 'value', 'text', $this->state->get('filter.unique_id'), true)
			);
		}

		if (isset($this->userfields))
		{
			JHtmlSidebar::addFilter(
				Text::_('COM_SPORTSMANAGEMENT_ADMIN_PROJECTS_USERFIELD_FILTER'),
				'filter_userfields',
				HTMLHelper::_('select.options', $this->userfields, 'id', 'name', $this->state->get('filter.userfields'), true)
			);
		}


		if (isset($this->season))
		{
		 /*
         
         $append = '';
         $opt = sportsmanagementHelper::formatselect2output($this->season,'season','season' );
         HTMLHelper::_('formbehavior2.select2', '.season', $opt);
         echo HTMLHelper::_(
			'select.genericlist', $this->season, 'filter_season',
			'style="width:225px;" class="season" size="1"' . $append, 'id', 'name', $this->state->get('filter.season') 
		);
        */
        
//			JHtmlSidebar::addFilter(
//				Text::_('COM_SPORTSMANAGEMENT_ADMIN_PROJECTS_SEASON_FILTER'),
//				'filter_season',
//				HTMLHelper::_('select.options', $this->season, 'id', 'name', $this->state->get('filter.season'), true)
//			);
            
		}

		if (isset($this->prediction_ids))
		{
			JHtmlSidebar::addFilter(
				Text::_('COM_SPORTSMANAGEMENT_GLOBAL_SELECT_PRED_GAME'),
				'filter_prediction_id',
				HTMLHelper::_('select.options', $this->prediction_ids, 'value', 'text', $this->state->get('filter.prediction_id'), true)
			);
		}

		if (isset($this->project_position_id))
		{
			JHtmlSidebar::addFilter(
				Text::_('COM_SPORTSMANAGEMENT_D_MENU_POSITIONS'),
				'filter_project_position_id',
				HTMLHelper::_('select.options', $this->project_position_id, 'value', 'text', $this->state->get('filter.project_position_id'), true)
			);
		}
/*
		if (isset($this->search_agegroup))
		{
			JHtmlSidebar::addFilter(
				Text::_('COM_SPORTSMANAGEMENT_ADMIN_PROJECTS_AGEGROUP_FILTER'),
				'filter_search_agegroup',
				HTMLHelper::_('select.options', $this->search_agegroup, 'value', 'text', $this->state->get('filter.search_agegroup'), true)
			);
		}
		*/

		if ($this->layout == 'edit'
			|| $this->layout == 'edit_3'
			|| $this->layout == 'edit_4'
		)
		{
			$isNew = $this->item->id == 0;
			$canDo = sportsmanagementHelper::getActions($this->item->id);

			if (empty($this->title))
			{
				if ($isNew)
				{
					$this->title = 'COM_SPORTSMANAGEMENT_ADMIN_' . strtoupper($this->getName()) . '_NEW';
				}
				else
				{
					$this->title = 'COM_SPORTSMANAGEMENT_ADMIN_' . strtoupper($this->getName()) . '_EDIT';
				}
			}

			/** Built the actions for new and existing records.*/
			/** Projectteam */
			$search_tmpl_array = array('projectteam' => null, 'treetonode' => null);

			if ($isNew)
			{
				if ($canDo->get('core.create'))
				{
					$toolbarButtons[] = array('save', $this->view . '.save');
					$toolbarButtons[] = array('apply', $this->view . '.apply');

					if (!array_key_exists($this->view, $search_tmpl_array))
					{
						$toolbarButtons[] = array('save2new', $this->view . '.save2new');
					}
				}

				ToolbarHelper::cancel($this->view . '.cancel', 'JTOOLBAR_CANCEL');
			}
			else
			{
				if ($canDo->get('core.edit'))
				{
					$toolbarButtons[] = array('save', $this->view . '.save');
					$toolbarButtons[] = array('apply', $this->view . '.apply');

					// We can save this record, but check the create permission to see if we can return to make a new one.
					if ($canDo->get('core.create') && !array_key_exists($this->view, $search_tmpl_array))
					{
						$toolbarButtons[] = array('save2new', $this->view . '.save2new');
					}
				}

				if ($canDo->get('core.create') && !array_key_exists($this->view, $search_tmpl_array))
				{
					$toolbarButtons[] = array('save2copy', $this->view . '.save2copy');
				}

				ToolbarHelper::cancel($this->view . '.cancel', 'JTOOLBAR_CLOSE');
			}

			ToolbarHelper::saveGroup(
				$toolbarButtons,
				'btn-success'
			);
		}
		else
		{
			if (empty($this->title))
			{
				$this->title = 'COM_SPORTSMANAGEMENT_ADMIN_' . strtoupper($this->getName());
			}
		}

		if (empty($this->icon))
		{
			$this->icon = strtolower($this->getName());
		}

		$document = $this->getDocument();
		$toolbarWa = $document->getWebAssetManager();
		$this->useStyleAsset($toolbarWa, 'com_sportsmanagement.legacy.jlextusericons4', Uri::root() . 'administrator/components/com_sportsmanagement/assets/css/jlextusericons4.css');
		$this->useStyleAsset($toolbarWa, 'com_sportsmanagement.legacy.flag-icon', Uri::root() . 'components/com_sportsmanagement/libraries/flag-icon/css/flag-icon.css');

		if ($this->layout == 'edit'
			|| $this->layout == 'edit_3'
			|| $this->layout == 'edit_4'
		)
		{
			if ($isNew)
			{
				ToolbarHelper::title(Text::_($this->title), $this->icon);
			}
			else
			{
				ToolbarHelper::title(sprintf(Text::_($this->title), $this->item->name), $this->icon);
			}
		}
		else
		{
			ToolbarHelper::title(Text::_($this->title));

			/**
			 * zwischen den views unterscheiden
			 */
			switch ($this->view)
			{
				case 'joomleagueimports':
				case 'githubinstall':
				case 'extensions':
				case 'projectteams':
				case 'cpanel':
				case 'jlxmlimports':
				case 'jlextlmoimports':
				case 'projectpositions':
				case 'predictionmembers':
				case 'templates':
				case 'predictiongroups':
				case 'predictionrounds':
				case 'jlextdfbkeyimport':
				case 'transifex':
				case 'predictions':
				case 'specialextensions':
				case 'jlxmlexports':
				case 'treetonodes':
				case 'treetos':
				case 'treetomatchs':
				case 'smextxmleditors':
				case 'smextxmleditor':
					case 'jsmopenligadb':
                case 'smimageimports':
					case 'smquotestxt':
                    case 'installhelper':
				break;
				default:
					/**
					 * es gibt nur noch die ablage in den papierkorb
					 * dadurch sind wir in der lage, fehlerhaft gelöschte einträge
					 * wieder herzustellen um eine fehlerursache besser zu finden
					 */
					if ($canDo->get('core.delete'))
					{
						ToolbarHelper::deleteList('', $this->view . '.delete');
						ToolbarHelper::trash($this->view . '.trash');
					}

					ToolbarHelper::checkin($this->view . '.checkin');
					break;
			}
		}

		$cfg_help_server = ComponentHelper::getParams($this->option)->get('cfg_help_server', '');
		$layout          = $this->jinput->get('layout');
		$view            = ucfirst(strtolower($this->view));
		$layout          = ucfirst(strtolower($layout)); //remove strtolower(): Passing null to parameter #1 ($string) of type string is deprecated 

		if ($canDo->get('core.admin'))
		{
			ToolbarHelper::preferences('com_sportsmanagement');
			ToolbarHelper::help('JHELP_COMPONENTS_SPORTSMANAGEMENT_CPANEL', false, $cfg_help_server . 'SM-Backend:' . $view);
			ToolbarHelper::divider();
		}
        
        switch ($this->view)
		{
		case 'rosterpositions':
        $title  = Text::_('JTOOLBAR_BATCH');
		$layout = new FileLayout('rosterpositions', JPATH_ROOT . '/components/com_sportsmanagement/layouts');
		$html   = $layout->render();
		Toolbar::getInstance('toolbar')->appendButton('Custom', $html, 'batch');
        $modal_params           = array();
        $modal_params['title']  = Text::_('JLIB_HTML_BEHAVIOR_UPLOADER_CURRENT_TITLE');
		$modal_params['url']    = 'index.php?option=com_sportsmanagement&view=imagelist&author=&fieldid=&tmpl=component&imagelist=1&asset=com_sportsmanagement&folder=rosterground&type=rosterground';
		$modal_params['height'] = $this->modalheight;
		$modal_params['width']  = $this->modalwidth;
		echo HTMLHelper::_('bootstrap.renderModal', 'rosterpositions', $modal_params);
		break;
        }

		/** test */
		$title  = Text::_('JTOOLBAR_BATCH');
		$layout = new FileLayout('newissue', JPATH_ROOT . '/components/com_sportsmanagement/layouts');
		$html   = $layout->render();
		Toolbar::getInstance('toolbar')->appendButton('Custom', $html, 'batch');

		$modal_params           = array();
        $modal_params['title']  = Text::_('COM_SPORTSMANAGEMENT_ADMIN_GITHUB_ADD_ISSUE');
		$modal_params['url']    = 'index.php?option=com_sportsmanagement&view=github&layout=addissue&tmpl=component&issuelayout=' . $this->layout . '&issueview=' . $this->view;
		$modal_params['height'] = $this->modalheight;
		$modal_params['width']  = $this->modalwidth;
		echo HTMLHelper::_('bootstrap.renderModal', 'newissue', $modal_params);

	}
}
