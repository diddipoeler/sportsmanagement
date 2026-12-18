<?php
/**
 * SportsManagement Joomla 5/6 file metadata.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

/**
 * SportsManagement legacy model compatibility classes.
 *
 * @package    Sportsmanagement
 * @subpackage libraries
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Site\Legacy;

\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Site\Service\SportsManagementDatabaseResolver;
use Joomla\CMS\Application\SiteApplication;
use Joomla\CMS\Factory;
use Joomla\CMS\Log\Log;
use Joomla\CMS\MVC\Model\AdminModel;
use Joomla\CMS\MVC\Model\BaseDatabaseModel;
use Joomla\CMS\MVC\Model\ListModel;
use Joomla\Database\DatabaseInterface;

/**
 * Legacy administrator-style model base retained for old SportsManagement models.
 */
class JSMModelSite extends AdminModel
{
    use JSMJoomlaServices;
    /**
     * Initialise the administrator-style legacy model and capture the frontend application, request input, component option and view.
     * @param array $config Joomla model configuration.
     */
    public function __construct($config = array())
    {
        parent::__construct($config);

        $app = self::joomlaSiteApplication();
        $this->jsmapp    = $app;
        $this->jsmjinput = $this->jsmapp->getInput();
        $this->jsmoption = $this->jsmjinput->getCmd('option');
        $this->jsmview   = $this->jsmjinput->getCmd('view');
    }

    /**
     * Provide the legacy form-loading compatibility hook. This base implementation intentionally does not construct or return a form.
     * @param array $data Form data.
     * @param bool $loadData Whether to load existing data.
     * @return void
     */
    public function getForm($data = array(), $loadData = true)
    {
    }
}
