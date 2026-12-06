<?php
/**
 * Joomla 5/6 service provider for the registration system plugin.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
\defined('_JEXEC') or die;

use Diddipoeler\Plugin\System\SportsmanagementRegistercomp\Extension\SportsmanagementRegistercomp;
use Joomla\CMS\Extension\PluginInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\DI\Container;
use Joomla\DI\ServiceProviderInterface;
use Joomla\Event\DispatcherInterface;

// The namespace cache may not yet include a freshly installed plugin.
if (!class_exists(SportsmanagementRegistercomp::class)) {
    require_once dirname(__DIR__) . '/src/Extension/SportsmanagementRegistercomp.php';
}

return new class () implements ServiceProviderInterface
{
    /**
     * Register the plugin factory in Joomla's dependency injection container.
     * The factory binds the event dispatcher, plugin configuration and active application.
     *
     * @param Container $container Joomla extension service container.
     * @return void
     */
    public function register(Container $container): void
    {
        $container->set(
            PluginInterface::class,
            static function (Container $container): PluginInterface {
                $plugin = new SportsmanagementRegistercomp(
                    $container->get(DispatcherInterface::class),
                    (array) PluginHelper::getPlugin('system', 'jsm_registercomp')
                );
                $plugin->setApplication(Factory::getApplication());

                return $plugin;
            }
        );
    }
};
