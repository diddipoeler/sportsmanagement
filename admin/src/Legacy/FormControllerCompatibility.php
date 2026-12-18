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

use Diddipoeler\Component\SportsManagement\Administrator\Controller\SportsManagementFormController;

if (!class_exists(SportsManagementFormController::class)) {
    require_once dirname(__DIR__) . '/Controller/SportsManagementFormController.php';
}

class FormControllerCompatibility extends SportsManagementFormController
{
    /** @var object|null */
    public $jsmdb;

    /** @var object|null */
    public $jsmapp;

    /** @var object|null */
    public $jsmjinput;

    /** @var string */
    public $jsmoption = 'com_sportsmanagement';

    /** @var object|null */
    public $jsmdocument;

    /** @var object|null */
    public $jsmuser;

    /** @var object|null */
    public $jsmdate;

    /** @var int */
    public $team_club_id = 0;

    /** @var int */
    public $club_id = 0;

    /** @var int */
    public $person_id = 0;

    /** @var int */
    public $team_id = 0;

    /** @var int */
    public $insert_id = 0;
}
