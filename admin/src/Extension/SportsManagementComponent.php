<?php
/**
 * @package     SportsManagement
 * @subpackage  com_sportsmanagement
 *
 * Joomla 5/6 migration scaffold.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Diddipoeler\Component\SportsManagement\Administrator\Extension;

defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Administrator\Helper\ExtensionLanguageHelper;
use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\Component\Router\RouterInterface;
use Joomla\CMS\Component\Router\RouterServiceInterface;
use Joomla\CMS\Component\Router\RouterServiceTrait;
use Joomla\CMS\Extension\BootableExtensionInterface;
use Joomla\CMS\Extension\MVCComponent;
use Joomla\CMS\Factory;
use Joomla\CMS\HTML\HTMLRegistryAwareTrait;
use Joomla\CMS\Menu\AbstractMenu;
use Psr\Container\ContainerInterface;

/**
 * Component extension class for the Joomla 5/6 architecture.
 *
 * This class is introduced before the modern dispatcher is activated so that
 * the existing SportsManagement entry points can continue to run while the MVC
 * classes are migrated incrementally.
 */
final class SportsManagementComponent extends MVCComponent implements RouterServiceInterface, BootableExtensionInterface
{
    use HTMLRegistryAwareTrait;
    use RouterServiceTrait {
        createRouter as private createFactoryRouter;
    }

    /**
     * Retrieve the currently active Joomla application from the framework.
     *
     * The component uses this application when bootstrapping language files,
     * regardless of whether the request belongs to site or administrator.
     *
     * @return CMSApplicationInterface Current Joomla application.
     */
    private static function joomlaApplication(): CMSApplicationInterface
    {
        return Factory::getApplication();
    }

    /**
     * Initialise component translations for site and administrator requests.
     *
     * Skips translation loading when Joomla has not initialised its language.
     * Loads shared translations from both clients in precedence order and
     * the country language file. For administrator views it also validates
     * the requested view and loads matching extension languages only from
     * component-owned directories to avoid unsafe filesystem paths.
     *
     * @param ContainerInterface $container Joomla dependency injection container.
     * @return void
     * @throws \InvalidArgumentException When the administrator view is invalid.
     */
    public function boot(ContainerInterface $container): void
    {
        $app = self::joomlaApplication();
        $language = $app->getLanguage();

        // Joomla may boot extensions before the application language has
        // been initialised (for example during installation or early events).
        // Do not initialise a replacement language or alter the active locale.
        if ($language === null) {
            return;
        }

        $tag = $language->getTag();

        // Load both component language files. The active client is loaded last so
        // client-specific translations win while shared historical keys remain available.
        $basePaths = $app->isClient('administrator')
            ? [JPATH_SITE, JPATH_ADMINISTRATOR]
            : [JPATH_ADMINISTRATOR, JPATH_SITE];

        foreach ($basePaths as $basePath) {
            // Load the bundled component translations before the global language copy.
            // Older installations may still have an incomplete global language file.
            $language->load('com_sportsmanagement', $basePath . '/components/com_sportsmanagement', $tag, true);
            $language->load('com_sportsmanagement', $basePath, $tag, true);
        }

        $language->load(
            'com_sportsmanagement_countries',
            JPATH_ADMINISTRATOR,
            $tag,
            true
        );

        if ($app->isClient('administrator')) {
            $view = $app->getInput()->getCmd('view', '');

            // A malformed view request must not reach the extension language resolver.
            if (!is_string($view)) {
                throw new \InvalidArgumentException('Invalid SportsManagement administrator view.', 400);
            }

            // Reject filtered view names instead of resolving a different extension.
            $rawView = $app->getInput()->get('view', '', 'raw');

            if (!is_string($rawView) || ($rawView !== '' && (
                strtolower($rawView) !== strtolower($view)
                || trim($rawView) !== $rawView
            ))) {
                throw new \InvalidArgumentException('Invalid SportsManagement administrator view.', 400);
            }

            foreach (ExtensionLanguageHelper::forView(strtolower($view)) as $extensionName) {
                // Extension language directories must remain inside the component.
                if (!is_string($extensionName) || !preg_match('/^[A-Za-z0-9_-]+$/D', $extensionName)) {
                    continue;
                }

                $basePath = JPATH_SITE
                    . '/components/com_sportsmanagement/extensions/'
                    . $extensionName
                    . '/admin';

                if (is_dir($basePath)) {
                    $language->load(
                        'com_sportsmanagement_' . $extensionName,
                        $basePath,
                        $tag,
                        true
                    );
                }
            }
        }
    }

    /**
     * Construct the frontend router appropriate for the Joomla version.
     *
     * Joomla 5 requests retain the installed compatibility router when it is
     * available, preserving historic URLs. Joomla 6 and installations without
     * the compatibility router use the framework RouterFactory implementation.
     *
     * @param CMSApplicationInterface $application Request application.
     * @param AbstractMenu $menu Active menu for link resolution.
     * @return RouterInterface Component frontend router.
     */
    public function createRouter(CMSApplicationInterface $application, AbstractMenu $menu): RouterInterface
    {
        if (version_compare(JVERSION, '6.0.0', 'lt')) {
            $routerFile = JPATH_SITE . '/components/com_sportsmanagement/router.php';

            if (is_file($routerFile)) {
                require_once $routerFile;
            }

            if (class_exists('SportsmanagementRouter', false)) {
                return new \SportsmanagementRouter($application, $menu);
            }
        }

        return $this->createFactoryRouter($application, $menu);
    }
}
