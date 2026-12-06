<?php
/**
 * SportsManagement Joomla 5/6 file metadata.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

defined('_JEXEC') or die;

use Diddipoeler\Plugin\Finder\Sportsmanagement\Extension\Sportsmanagement;
use Joomla\CMS\Extension\PluginInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\Database\DatabaseInterface;
use Joomla\DI\Container;
use Joomla\DI\ServiceProviderInterface;
use Joomla\Event\DispatcherInterface;

// Support plugin boot before a newly installed namespace is available.
if (!class_exists(Sportsmanagement::class)) {
    require_once dirname(__DIR__) . '/src/Extension/Sportsmanagement.php';
}

return new class () implements ServiceProviderInterface
{
    /**
     * Bind the plugin factory to the Joomla extension container, preserving
     * the configured plugin parameters and runtime service dependencies.
     *
     * @param Container $container Joomla dependency injection container.
     * @return void
     */
    public function register(Container $container): void
    {
        $container->set(
            PluginInterface::class,
            static function (Container $container): Sportsmanagement {
                $plugin = new Sportsmanagement(
                    $container->get(DispatcherInterface::class),
                    (array) PluginHelper::getPlugin('finder', 'jsm_search')
                );
                $plugin->setApplication(Factory::getApplication());
                $plugin->setDatabase($container->get(DatabaseInterface::class));

                return $plugin;
            }
        );
    }
};
