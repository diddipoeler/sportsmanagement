<?php
/**
 * Joomla 5/6 administrator model entry point for the historical ProfiLeague importer.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Administrator\Model;

\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Administrator\Legacy\LegacyBootstrap;
use Joomla\CMS\MVC\Factory\MVCFactoryInterface;

LegacyBootstrap::boot();

if (!class_exists('sportsmanagementModeljlextprofleagimport', false)) {
    $legacyModel = JPATH_ADMINISTRATOR . '/components/com_sportsmanagement/models/jlextprofleagimport.php';

    if (is_file($legacyModel)) {
        require_once $legacyModel;
    }
}

if (!class_exists('sportsmanagementModeljlextprofleagimport', false)) {
    throw new \RuntimeException('Legacy SportsManagement ProfiLeague import engine could not be loaded.', 500);
}

/** Native MVCFactory entry point for the ProfiLeague importer. */
final class JlextprofleagimportModel extends \sportsmanagementModeljlextprofleagimport
{
    /**
     * Initialise the legacy ProfiLeague import engine via native Joomla MVC.
     * Delegates to the modernised legacy constructor so both entry points
     * initialise the same database, query builder and request context.
     * @param array $config Joomla model configuration.
     * @param MVCFactoryInterface|null $factory Optional MVC factory.
     * @return void
     */
    public function __construct($config = [], ?MVCFactoryInterface $factory = null)
    {
        parent::__construct($config, $factory);
    }
}
