<?php
/**
 * Joomla 5/6 dispatcher for mod_sportsmanagement_navigation_menu.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Module\SportsManagementNavigationMenu\Site\Dispatcher;

\defined('_JEXEC') or die;

use Joomla\CMS\Dispatcher\AbstractModuleDispatcher;
use Joomla\CMS\Document\HtmlDocument;
use Joomla\CMS\Helper\HelperFactoryAwareInterface;
use Joomla\CMS\Helper\HelperFactoryAwareTrait;
use Joomla\CMS\Factory;
use Joomla\CMS\Log\Log;
use Joomla\CMS\Language\Text;
use Joomla\Database\DatabaseInterface;

final class Dispatcher extends AbstractModuleDispatcher implements HelperFactoryAwareInterface
{
    use HelperFactoryAwareTrait;

    /**
     * Build the navigation menu context for Joomla's site module renderer.
     *
     * Loads component translations, queries native navigation data and
     * reuses CSS and deferred scripts. Only the expected navigation
     * template variables are copied into the Joomla module context, so
     * unexpected helper keys cannot overwrite framework-owned values.
     * Invalid module database selections stop navigation link rendering.
     * Optional helper failures skip this module and are logged by exception
     * type only, without exposing database details to site visitors.
     *
     * @return array|false Layout variables, or false if Joomla skips rendering.
     * @throws \RuntimeException When called outside the site or without a database.
     */
    protected function getLayoutData(): array|false
    {
        $data = parent::getLayoutData();

        if ($data === false) {
            return false;
        }

        $app = $this->getApplication();

        if (!$app->isClient('site')) {
            throw new \RuntimeException('SportsManagement Navigation Menu requires the Joomla site application.', 500);
        }

        $language = $app->getLanguage();
        $tag = $language->getTag();

        // Support both globally installed and module-local language files.
        $language->load('mod_sportsmanagement_navigation_menu', JPATH_SITE, $tag, true)
            || $language->load('mod_sportsmanagement_navigation_menu', JPATH_SITE . '/modules/mod_sportsmanagement_navigation_menu', $tag, true);
        $language->load('com_sportsmanagement', JPATH_ADMINISTRATOR, $tag, true);
        $language->load('com_sportsmanagement', JPATH_SITE, $tag, true);
        $language->load('com_sportsmanagement_countries', JPATH_ADMINISTRATOR, $tag, true);

        try {
            $joomlaDatabase = $this->joomlaDatabase();
            $payload = $this->getHelperFactory()
                ->getHelper('NativeNavigationMenuHelper')
                ->getData($data['params'], $app, $joomlaDatabase);
        } catch (\Throwable $exception) {
            // Optional navigation data may depend on remote databases. Avoid
            // bringing down the complete site or exposing private credentials.
            Log::add(
                'SportsManagement Navigation Menu unavailable (' . get_class($exception) . ').',
                Log::ERROR,
                'com_sportsmanagement'
            );

            return false;
        }

        $payload = is_array($payload) ? $payload : [];

        if ($payload === []) {
            // Invalid database configuration must not render with missing
            // navigation selectors or an unintentionally chosen database.
            return false;
        }

        // Copy only the template contract, keeping all framework-owned
        // context variables immutable even if the helper changes later.
        foreach ([
            'helper', 'seasonselect', 'leagueselect', 'projectselect',
            'divisionselect', 'teamselect', 'defaultview', 'defaultitemid',
        ] as $key) {
            if (array_key_exists($key, $payload)) {
                $data[$key] = $payload[$key];
            }
        }

        $document = $app->getDocument();

        if ($document instanceof HtmlDocument) {
            $this->useMenuAssets($document);
        }

        return $data;
    }

    /**
     * Resolve the Joomla database service required by the Navigation Menu helper.
     *
     * Reads the database dependency from Joomla's service container and
     * checks its interface before passing it to the module's query methods.
     *
     * @return DatabaseInterface Connection for module data queries.
     * @throws \RuntimeException If no compatible database service exists.
     */
    private function joomlaDatabase(): DatabaseInterface
    {
        $database = Factory::getContainer()->get(DatabaseInterface::class);

        if (!$database instanceof DatabaseInterface) {
            throw new \RuntimeException('SportsManagement database service is unavailable.', 500);
        }

        return $database;
    }
    /**
     * Activate Navigation Menu CSS, searchable selectors and its deferred native script.
     *
     * Reuse Joomla's shared HTML WebAssetManager across module instances
     * without repeating registrations. Preserve the original asset sources,
     * cache options, deferred attributes and required dependencies.
     *
     * @param HtmlDocument $document Current Joomla site HTML response.
     * @return void
     */
    private function useMenuAssets(HtmlDocument $document): void
    {
        $assets = $document->getWebAssetManager();
        Text::script('JGLOBAL_SELECT_NO_RESULTS_MATCH');
        Text::script('JGLOBAL_SELECT_PRESS_TO_SELECT');
        $assets->usePreset('choicesjs')->useScript('webcomponent.field-fancy-select');
        $name = 'mod_sportsmanagement_navigation_menu';
        if (!$assets->assetExists('style', $name)) {
            $assets->registerStyle($name,
                'modules/mod_sportsmanagement_navigation_menu/css/mod_sportsmanagement_navigation_menu.css', ['version' => 'auto']
            );
        }
        $assets->useStyle($name);
        if (!$assets->assetExists('script', $name)) {
            $assets->registerScript($name,
                'modules/mod_sportsmanagement_navigation_menu/js/mod_sportsmanagement_navigation_menu.js', ['version' => 'auto'], ['defer' => true], []
            );
        }
        $assets->useScript($name);
    }


}
