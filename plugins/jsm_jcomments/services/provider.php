<?php
/**
 * Joomla 5/6 dependency injection provider for jsm_jcomments.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
\defined('_JEXEC') or die;

use Diddipoeler\Plugin\Content\SportsmanagementComments\Extension\SportsmanagementComments;
use Joomla\CMS\Extension\PluginInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\DI\Container;
use Joomla\DI\ServiceProviderInterface;
use Joomla\Event\DispatcherInterface;

// Support plugin boot before a newly installed namespace is available.
if (!class_exists(SportsmanagementComments::class)) {
    require_once dirname(__DIR__) . '/src/Extension/SportsmanagementComments.php';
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
            static function (Container $container): PluginInterface {
                $plugin = new SportsmanagementComments(
                    $container->get(DispatcherInterface::class),
                    (array) PluginHelper::getPlugin('content', 'sportsmanagement_comments')
                );
                $plugin->setApplication(Factory::getApplication());

                return $plugin;
            }
        );
    }
};
