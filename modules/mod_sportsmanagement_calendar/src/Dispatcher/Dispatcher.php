<?php
/**
 * Joomla 5/6 dispatcher for the SportsManagement calendar module.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Module\SportsManagementCalendar\Site\Dispatcher;

\defined('_JEXEC') or die;

use Joomla\CMS\Dispatcher\AbstractModuleDispatcher;
use Joomla\CMS\Helper\HelperFactoryAwareInterface;
use Joomla\CMS\Helper\HelperFactoryAwareTrait;

final class Dispatcher extends AbstractModuleDispatcher implements HelperFactoryAwareInterface
{
    use HelperFactoryAwareTrait;

    /**
     * Build the frontend calendar template context.
     *
     * Converts historic layout selections to their supported Joomla 5/6
     * equivalent and merges helper data without replacing framework-owned
     * context. Unknown layout names are rejected before Joomla resolves a
     * non-existent template file.
     *
     * Data-service failures are logged without private diagnostics and
     * cause only this module to be skipped.
     * @return array|false Module layout variables, or false when skipped.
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
            throw new \RuntimeException('SportsManagement Calendar requires the Joomla site application.', 500);
        }

        $language = $app->getLanguage();
        $tag = $language->getTag();

        // Support both globally installed and module-local language files.
        $language->load('mod_sportsmanagement_calendar', JPATH_SITE, $tag, true)
            || $language->load('mod_sportsmanagement_calendar', JPATH_SITE . '/modules/mod_sportsmanagement_calendar', $tag, true);
        $language->load('com_sportsmanagement', JPATH_ADMINISTRATOR, $tag, true);
        $language->load('com_sportsmanagement', JPATH_SITE, $tag, true);
        $language->load('com_sportsmanagement_countries', JPATH_ADMINISTRATOR, $tag, true);

        $rawLayout = $data['params']->get(
            'which_layout',
            $data['params']->get('layout', 'default_jsm')
        );
        $requestedLayout = is_string($rawLayout) && in_array($rawLayout, [
            'default',
            'default_jsm',
            'default_bootstrap',
            'default_zabuto',
            'default_arrobefr',
            'default_tuicalendar',
        ], true) ? $rawLayout : 'default_jsm';

        // The historical Arrobe and TOAST UI layouts depended on legacy jQuery/
        // Bootstrap 4/TUI runtimes. Keep their stored parameter values working,
        // but render them through the native Joomla 5/6 calendar runtime.
        $layout = match ($requestedLayout) {
            'default_arrobefr', 'default_tuicalendar' => 'default_jsm',
            default => $requestedLayout,
        };

        $data['params']->set('which_layout', $layout);
        $data['params']->set('layout', $layout);

        try {
            $helper = $this->getHelperFactory()->getHelper('CalendarHelper');

            $payload = $helper->getData($data['params'], $data['module'], $app);

            if (!is_array($payload)) {
                throw new \RuntimeException('SportsManagement Calendar helper must return layout data as an array.', 500);
            }
        } catch (\Throwable $exception) {
            \Joomla\CMS\Log\Log::add(
                __METHOD__ . ' failed (' . get_class($exception) . ').',
                \Joomla\CMS\Log\Log::ERROR,
                'com_sportsmanagement'
            );

            // Skip the failed module without presenting incomplete data.
            return false;
        }

        // Helper output may add view variables, but must not replace Joomla's
        // module, params, layout, application, input or template context.
        unset($payload['module'], $payload['params'], $payload['layout']);

        return $data + $payload;
    }
}
