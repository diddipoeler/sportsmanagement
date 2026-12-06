<?php
/**
 * SportsManagement registration and browser policy system plugin.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Plugin\System\SportsmanagementRegistercomp\Extension;

\defined('_JEXEC') or die;

use Joomla\CMS\Event\Application\AfterRouteEvent;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\CMS\Uri\Uri;
use Joomla\Event\SubscriberInterface;
use Joomla\Http\HttpFactory;

/**
 * Joomla 5/6 system plugin for SportsManagement registration and browser policy.
 */
final class SportsmanagementRegistercomp extends CMSPlugin implements SubscriberInterface
{
    protected $autoloadLanguage = true;

    private const REGISTRATION_ENDPOINT = 'https://www.fussballineuropa.de/diddipoeler/jsmpaket.php';

    /**
     * Return the Joomla application event handled by this plugin.
     *
     * @return array<string, string> Event-to-method mapping.
     */
    public static function getSubscribedEvents(): array
    {
        return [
            'onAfterRoute' => 'onAfterRoute',
        ];
    }

    /**
     * Apply the configured registration and browser policy only to SportsManagement requests.
     *
     * @param AfterRouteEvent $event Joomla routing event.
     * @return void
     */
    public function onAfterRoute(AfterRouteEvent $event): void
    {
        $app = $this->getApplication();

        if ($app->getInput()->getCmd('option') !== 'com_sportsmanagement') {
            return;
        }

        if ($app->isClient('administrator')) {
            if ((int) $this->params->get('load_debug', 1) === 1) {
                $this->registerInstallation();
            }

            return;
        }

        if (!$app->isClient('site') || $this->isBrowserAllowed()) {
            return;
        }

        $app->redirect('https://www.google.com', 303);
    }

    /**
     * Submit the configured installation information to the registration endpoint.
     * Individual HTTP request failures do not interrupt the component.
     *
     * @return void
     */
    private function registerInstallation(): void
    {
        $app = $this->getApplication();
        $siteName = (string) $app->get('sitename', '');
        $http = (new HttpFactory())->getHttp();

        foreach ([
            ['homepage' => Uri::base(), 'isadmin' => 1],
            ['homepage' => Uri::root(), 'isadmin' => 0],
        ] as $installation) {
            try {
                $http->post(
                    self::REGISTRATION_ENDPOINT,
                    [
                        'homepage' => $installation['homepage'],
                        'notes' => '',
                        'homepagename' => $siteName,
                        'isadmin' => $installation['isadmin'],
                    ],
                    [],
                    10
                );
            } catch (\Throwable) {
                // Registration must never prevent SportsManagement from loading.
            }
        }
    }

    /**
     * Determine the configured browser policy from the request user agent.
     * Missing configuration retains the manifest defaults.
     *
     * @return bool Whether the identified browser is allowed.
     */
    private function isBrowserAllowed(): bool
    {
        $userAgent = (string) ($_SERVER['HTTP_USER_AGENT'] ?? '');

        $parameter = match (true) {
            str_contains($userAgent, 'Firefox') => 'load_firefox',
            str_contains($userAgent, 'Edg') => 'load_edge',
            str_contains($userAgent, 'OPR') => 'load_opera',
            default => 'load_chrome',
        };

        // Joomla does not necessarily persist manifest field defaults into an
        // already installed plugin's params registry. Match the XML defaults
        // here so an empty/migrated params object never blocks the frontend and
        // redirects every SportsManagement request to Google.
        return (int) $this->params->get($parameter, 1) === 1;
    }
}
