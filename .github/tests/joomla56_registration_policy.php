<?php
/** Exercise optional registration without making network requests. */
declare(strict_types=1);
namespace Joomla\CMS\Event\Application { class AfterRouteEvent {} }
namespace Joomla\Event { interface SubscriberInterface {} }
namespace Joomla\CMS\Plugin {
    class CMSPlugin {
        protected $params;
        public function __construct(private $app, array $params = []) {
            $this->params = new class($params) {
                public function __construct(private array $values) {}
                public function get($key, $default = null) { return $this->values[$key] ?? $default; }
            };
        }
        public function getApplication() { return $this->app; }
    }
}
namespace Joomla\CMS\Uri {
    class Uri {
        public static function base(): string { return 'https://example.invalid/administrator/'; }
        public static function root(): string { return 'https://example.invalid/'; }
    }
}
namespace Joomla\Http {
    class HttpFactory {
        public static array $calls = [];
        public static bool $fail = false;
        public function getHttp(): self { return $this; }
        public function post($url, $data, $headers, $timeout): void {
            self::$calls[] = [$url, $data, $timeout];
            if (self::$fail) { throw new \RuntimeException('simulated unavailable endpoint'); }
        }
    }
}
namespace {
    use Diddipoeler\Plugin\System\SportsmanagementRegistercomp\Extension\SportsmanagementRegistercomp;
    use Joomla\CMS\Event\Application\AfterRouteEvent;
    use Joomla\Http\HttpFactory;
    define('_JEXEC', 1);
    require ($argv[1] ?? dirname(__DIR__, 2) . '/plugins/jsm_registercomp/src/Extension/SportsmanagementRegistercomp.php');
    final class FakeSession {
        public array $values = [];
        public function get($key, $default = null) { return $this->values[$key] ?? $default; }
        public function set($key, $value): void { $this->values[$key] = $value; }
    }
    final class FakeApp {
        public string $option = 'com_sportsmanagement';
        public string $client = 'administrator';
        public bool $guest = false;
        public bool $admin = true;
        public array $redirects = [];
        public FakeSession $session;
        public function __construct() { $this->session = new FakeSession(); }
        public function getInput(): self { return $this; }
        public function getCmd($key): string { return $this->option; }
        public function isClient($client): bool { return $this->client === $client; }
        public function getIdentity(): self { return $this; }
        public function authorise($action): bool { return $action === 'core.admin' && $this->admin; }
        public function getSession(): FakeSession { return $this->session; }
        public function get($key, $default = null): string { return 'CI test site'; }
        public function redirect($url, $status): void { $this->redirects[] = [$url, $status]; }
    }
    function check(bool $condition, string $message): void {
        if (!$condition) { throw new \RuntimeException($message); }
    }
    function route(FakeApp $app, array $params = []): void {
        (new SportsmanagementRegistercomp($app, $params))->onAfterRoute(new AfterRouteEvent());
    }
    $enabled = ['load_debug' => 1];
    $app = new FakeApp();
    route($app); route($app, ['load_debug' => 0]);
    check(HttpFactory::$calls === [], 'registration must be explicitly opted in');
    $app->guest = true; route($app, $enabled); $app->guest = false;
    $app->admin = false; route($app, $enabled); $app->admin = true;
    $app->option = 'com_content'; route($app, $enabled); $app->option = 'com_sportsmanagement';
    check(HttpFactory::$calls === [], 'only authenticated super administrators in JSM may register');
    $app->client = 'site'; route($app, $enabled);
    check(HttpFactory::$calls === [] && $app->redirects === [], 'default frontend policy must allow users without registration');
    $_SERVER['HTTP_USER_AGENT'] = 'Firefox'; route($app, ['load_firefox' => 0]);
    check(count($app->redirects) === 1, 'configured browser policy was changed');
    $app->client = 'administrator';
    HttpFactory::$fail = true;
    route($app, $enabled); route($app, $enabled);
    check(count(HttpFactory::$calls) === 2, 'repeat page must not retry failed registration');
    foreach (HttpFactory::$calls as [$url, $data, $timeout]) {
        check($url === 'https://www.fussballineuropa.de/diddipoeler/jsmpaket.php' && $timeout === 2, 'unexpected endpoint or timeout');
        check($data['homepagename'] === 'CI test site', 'registration data contract changed');
    }
    $app->session->set('plg_system_jsm_registercomp.last_attempt', time() - 86401);
    HttpFactory::$fail = false;
    route($app, $enabled); route($app, $enabled);
    check(count(HttpFactory::$calls) === 4, 'expired session attempt must be retried exactly once');
    echo "Verified opt-in registration, administrator ACL, session throttling, bounded timeout, failure handling and browser policy.\n";
}
