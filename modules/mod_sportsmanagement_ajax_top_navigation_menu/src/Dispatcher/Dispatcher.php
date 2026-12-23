<?php
/**
 * Joomla 5/6 dispatcher for the SportsManagement AJAX top navigation module.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Module\SportsManagementAjaxTopNavigationMenu\Site\Dispatcher;

\defined('_JEXEC') or die;

use Joomla\CMS\Dispatcher\AbstractModuleDispatcher;
use Joomla\CMS\Document\HtmlDocument;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Helper\HelperFactoryAwareInterface;
use Joomla\CMS\Helper\HelperFactoryAwareTrait;

final class Dispatcher extends AbstractModuleDispatcher implements HelperFactoryAwareInterface
{
    use HelperFactoryAwareTrait;

    /**
     * Prepare the navigation module's data and JavaScript configuration.
     *
     * Validates the stored layout and merges helper data without replacing
     * Joomla's existing framework context or previous layout extensions.
     * Only new keys from the navigation helper enter the template variables;
     * a later helper update cannot accidentally replace an existing key.
     * Reuses Bootstrap and native assets, with separate client options
     * for each instance of the module on the same document.
     *
     * Data-service failures are logged without private diagnostics and
     * cause only this module to be skipped.
     * @return array|false Module layout variables, or false if skipped.
     * @throws \RuntimeException If invoked outside the Joomla site client.
     */
    protected function getLayoutData(): array|false
    {
        $data = parent::getLayoutData();

        if ($data === false) {
            return false;
        }

        $app = $this->getApplication();

        if (!$app->isClient('site')) {
            throw new \RuntimeException('SportsManagement AJAX Top Navigation requires the Joomla site application.', 500);
        }

        $language = $app->getLanguage();
        $tag = $language->getTag();
        // Support both globally installed and module-local language files.
        $language->load('mod_sportsmanagement_ajax_top_navigation_menu', JPATH_SITE, $tag, true)
            || $language->load('mod_sportsmanagement_ajax_top_navigation_menu', JPATH_SITE . '/modules/mod_sportsmanagement_ajax_top_navigation_menu', $tag, true);
        $language->load('com_sportsmanagement', JPATH_ADMINISTRATOR, $tag, true);
        $language->load('com_sportsmanagement', JPATH_SITE, $tag, true);
        $language->load('com_sportsmanagement_countries', JPATH_ADMINISTRATOR, $tag, true);

        $rawLayout = $data['params']->get('layout', 'default');
        $requestedLayout = is_string($rawLayout) ? trim($rawLayout) : 'default';
        if ($requestedLayout === '' || $requestedLayout === '_:native' || $requestedLayout === 'native'
            || !preg_match('/^(?:[A-Za-z0-9_-]+|[A-Za-z0-9_-]+:[A-Za-z0-9_-]+)$/D', $requestedLayout)
        ) {
            $requestedLayout = 'default';
        }

        try {
            $payload = $this->getHelperFactory()
                ->getHelper('AjaxTopNavigationHelper')
                ->getData($data['params'], $data['module'], $app);
        } catch (\Throwable $exception) {
            \Joomla\CMS\Log\Log::add(
                __METHOD__ . ' failed (' . get_class($exception) . ').',
                \Joomla\CMS\Log\Log::ERROR,
                'com_sportsmanagement'
            );

            // Skip the failed module without presenting incomplete data.
            return false;
        }

        // Only merge data supplied as an array, without replacing Joomla context.
        $payload = is_array($payload) ? $payload : [];
        unset($payload['module'], $payload['params'], $payload['layout']);

        foreach ($payload as $key => $value) {
            if (!array_key_exists($key, $data)) {
                $data[$key] = $value;
            }
        }

        $data['legacyLayout'] = $requestedLayout;
        $data['params']->set('layout', 'native');

        $document = $app->getDocument();
        // Joomla's web assets and script options are only available in HTML documents.
        if ($document instanceof HtmlDocument) {
            $this->useNavigationAssets($document, (bool) $data['params']->get('searchable_selects', 0));

            // Joomla's script options expect an array; do not forward malformed helper data.
            $clientConfig = $data['clientConfig'] ?? [];
            $document->addScriptOptions(
                'mod_sportsmanagement_ajax_top_navigation_menu.' . max(0, (int) ($data['module']->id ?? 0)),
                is_array($clientConfig) ? $clientConfig : []
            );
        }

        return $data;
    }
    /**
     * Enable AJAX navigation Bootstrap tabs, searchable selectors, styles and native script.
     *
     * Reuse Joomla's shared HTML WebAssetManager across module instances
     * without repeating registrations. Preserve the original asset sources,
     * cache options, deferred attributes and required dependencies.
     *
     * @param HtmlDocument $document Current Joomla site HTML response.
     * @param bool $searchableSelects Whether Joomla searchable fields are enabled.
     * @return void
     */
    private function useNavigationAssets(HtmlDocument $document, bool $searchableSelects): void
    {
        $assets = $document->getWebAssetManager();
        $assets->useScript('bootstrap.tab');
        if ($searchableSelects) {
            Text::script('JGLOBAL_SELECT_NO_RESULTS_MATCH');
            Text::script('JGLOBAL_SELECT_PRESS_TO_SELECT');
            $assets->usePreset('choicesjs')->useScript('webcomponent.field-fancy-select');
        }
        $style = 'mod_sportsmanagement_ajax_top_navigation_menu';
        if (!$assets->assetExists('style', $style)) {
            $assets->registerStyle($style,
                'modules/mod_sportsmanagement_ajax_top_navigation_menu/css/mod_sportsmanagement_ajax_top_navigation_menu.css', ['version' => 'auto']
            );
        }
        $assets->useStyle($style);
        $tabs = 'mod_sportsmanagement_ajax_top_navigation_menu.tabs';
        if (!$assets->assetExists('style', $tabs)) {
            $assets->registerStyle($tabs,
                'modules/mod_sportsmanagement_ajax_top_navigation_menu/css/mod_sportsmanagement_ajax_top_navigation_tabs_sliders.css', ['version' => 'auto']
            );
        }
        $assets->useStyle($tabs);
        $native = 'mod_sportsmanagement_ajax_top_navigation_menu.native';
        if (!$assets->assetExists('script', $native)) {
            $assets->registerScript($native,
                'modules/mod_sportsmanagement_ajax_top_navigation_menu/js/native.js', ['version' => 'auto'], ['defer' => true], ['core']
            );
        }
        $assets->useScript($native);
    }


}
