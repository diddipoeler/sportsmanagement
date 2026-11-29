<?php
/**
 * Joomla 5/6 administrator model entry point for the historical DBB importer.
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

if (!class_exists('sportsmanagementModeljlextdbbimport', false)) {
    $legacyModel = JPATH_ADMINISTRATOR . '/components/com_sportsmanagement/models/jlextdbbimport.php';

    if (is_file($legacyModel)) {
        require_once $legacyModel;
    }
}

if (!class_exists('sportsmanagementModeljlextdbbimport', false)) {
    throw new \RuntimeException('Legacy SportsManagement DBB import engine could not be loaded.', 500);
}

/**
 * Native MVCFactory entry point for the DBB importer.
 *
 * Forward the native Joomla constructor configuration to the legacy engine.
 */
final class JlextdbbimportModel extends \sportsmanagementModeljlextdbbimport
{
    /**
     * Adapt the Joomla 5/6 MVC factory to the legacy DBB import engine.
     *
     * Forward Joomla model configuration and the optional MVC factory to
     * the modernised legacy importer constructor, preserving MVC setup.
     *
     * @param array $config Joomla MVC model configuration supplied by the factory.
     * @param MVCFactoryInterface|null $factory Optional native Joomla MVC factory.
     * @return void
     */
    public function __construct($config = [], ?MVCFactoryInterface $factory = null)
    {
        parent::__construct($config, $factory);
    }
}
