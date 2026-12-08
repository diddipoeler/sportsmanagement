<?php
/**
 * Verify administrator extension access through the component MVC factory.
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Joomla\CMS\MVC\Factory {
    interface MVCFactoryServiceInterface {}
}
namespace Diddipoeler\Component\SportsManagement\Administrator\Service {
    final class SportsManagementAdministratorApplicationResolver {
        public static $app;
        /** Return the controlled administrator fixture for model creation. */
        public static function resolve() { return self::$app; }
    }
}
namespace {
    use Diddipoeler\Component\SportsManagement\Administrator\Helper\ExtensionHelper;
    use Diddipoeler\Component\SportsManagement\Administrator\Service\SportsManagementAdministratorApplicationResolver as Resolver;
    define('_JEXEC', 1);
    require dirname(__DIR__, 2) . '/admin/src/Helper/ExtensionHelper.php';
    $factory = new class implements \Joomla\CMS\MVC\Factory\MVCFactoryServiceInterface {
        public array $calls = [];
        /** Return the component's controlled model factory fixture. */
        public function getMVCFactory() { return $this; }
        /** Capture model names, clients and configuration without Joomla startup. */
        public function createModel($name, $client, $config) {
            $this->calls[] = [$name, $client, $config];
            return $name === 'Missing' ? null : (object) ['name' => $name];
        }
    };
    $app = new class {
        public bool $allowed = true;
        public $component;
        /** Return the current administrator identity for access checks. */
        public function getIdentity() { return $this; }
        /** Permit component management only when the fixture grants it. */
        public function authorise($action, $asset) { return $this->allowed && $action === 'core.manage' && $asset === 'com_sportsmanagement'; }
        /** Boot the intended JSM component rather than arbitrary extensions. */
        public function bootComponent($name) {
            if ($name !== 'com_sportsmanagement') { throw new LogicException('Wrong component.'); }
            return $this->component;
        }
    };
    $app->component = $factory;
    Resolver::$app = $app;
    if (ExtensionHelper::getModel('Project')->name !== 'Project'
        || ExtensionHelper::getModel('Round')->name !== 'Round'
        || ExtensionHelper::getModel('Rounds', 'Administrator', ['ignore_request' => false])->name !== 'Rounds'
        || ExtensionHelper::getModel('Matchreport', 'Site')->name !== 'Matchreport'
        || $factory->calls !== [
            ['Project', 'Administrator', ['ignore_request' => true]],
            ['Round', 'Administrator', ['ignore_request' => true]],
            ['Rounds', 'Administrator', ['ignore_request' => false]],
            ['Matchreport', 'Site', ['ignore_request' => true]],
        ]) { throw new RuntimeException('Unexpected MVC model resolution.'); }
    foreach ([['../Project', 'Administrator'], ['Project', 'Other'], ['', 'Site']] as [$name, $client]) {
        try { ExtensionHelper::getModel($name, $client); }
        catch (InvalidArgumentException) { continue; }
        throw new RuntimeException('Invalid model selector accepted.');
    }
    foreach (['Missing' => 404, 'Project' => 403] as $name => $code) {
        $app->allowed = $code !== 403;
        try { ExtensionHelper::getModel($name); }
        catch (RuntimeException $e) {
            if ($e->getCode() === $code) { continue; }
            throw $e;
        }
        throw new LogicException('Missing model or unauthorized access accepted.');
    }
    echo "Extension model access regression passed.\n";
}
