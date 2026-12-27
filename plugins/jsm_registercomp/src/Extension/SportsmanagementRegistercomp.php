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
    private const REGISTRATION_SESSION_KEY = 'plg_system_jsm_registercomp.last_attempt';
    private const REGISTRATION_INTERVAL = 86400;
    private const REGISTRATION_TIMEOUT = 2;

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
            // Registration is an optional external disclosure, not a prerequisite
            // for opening the administrator component. Never infer consent.
            if ((int) $this->params->get('load_debug', 0) === 1) {
                $this->registerOncePerSession();
            }

            return;
        }

        if (!$app->isClient('site') || $this->isBrowserAllowed()) {
            return;
        }

        $app->redirect('https://www.google.com', 303);
    }

    /**
     * Submit only for an authenticated super administrator and at most once
     * per 24 hours in the current session, even when the endpoint fails.
     * @return void
     */
    private function registerOncePerSession(): void
    {
        try {
            $app = $this->getApplication();
            $identity = $app->getIdentity();

            if (!$identity || $identity->guest || !$identity->authorise('core.admin')) {
                return;
            }

            $session = $app->getSession();
            $now = time();
            $last = (int) $session->get(self::REGISTRATION_SESSION_KEY, 0);

            if ($last > 0 && $now >= $last && $now - $last < self::REGISTRATION_INTERVAL) {
                return;
            }

            // Record the attempt before making requests; a failed network
            // connection must not trigger more requests on the next page.
            $session->set(self::REGISTRATION_SESSION_KEY, $now);
            $this->registerInstallation();
        } catch (\Throwable) {
            // Registration and session failures must never block the backend.
        }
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
                    self::REGISTRATION_TIMEOUT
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
