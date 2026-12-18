<?php
/**
 * Namespaced compatibility library for Joomla 5 and 6.
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Administrator\Legacy;

\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Administrator\Controller\SportsManagementAdminController;

if (!class_exists(SportsManagementAdminController::class)) {
    require_once dirname(__DIR__) . '/Controller/SportsManagementAdminController.php';
}

class AdministratorControllerCompatibility extends SportsManagementAdminController
{
    /** @var int */
    public $team_club_id = 0;

    /** @var object|null */
    public $jsmapp;

    /** @var object|null */
    public $jsmjinput;

    /** @var string */
    public $jsmoption = 'com_sportsmanagement';

    /**
     * Initialize the native administrator controller and expose the legacy
     * application, input and component aliases used by existing subclasses.
     *
     * @param array $config Joomla MVC controller configuration.
     */
    public function __construct($config = [])
    {
        parent::__construct($config);
        $this->jsmapp = $this->app;
        $this->jsmjinput = $this->input;
        $this->jsmoption = $this->input->getCmd('option', 'com_sportsmanagement');
    }
}
