<?php
/**
 * Verify the native matches controller selects the write model.
 * @version 5.6.0
 * @author diddipoeler
 * @copyright Copyright (C) diddipoeler
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Administrator\Controller {
    /** Record MVC model requests without booting Joomla. */
    abstract class SportsManagementAdminController
    {
        /** Return the requested factory arguments for regression assertions.
         * @param string $name Model name.
         * @param string $prefix MVC client.
         * @param array $config Factory configuration.
         * @return array Requested factory arguments.
         */
        public function getModel($name = '', $prefix = '', $config = [])
        {
            return [$name, $prefix, $config];
        }
    }
}
namespace {
    define('_JEXEC', 1);
    require dirname(__DIR__, 2) . '/admin/src/Controller/MatchesController.php';
    $controller = new \Diddipoeler\Component\SportsManagement\Administrator\Controller\MatchesController();
    if ($controller->getModel() !== ['Match', 'Administrator', ['ignore_request' => true]]) {
        throw new \RuntimeException('Match write model not selected.');
    }
    if ($controller->getModel('Matches', 'Administrator', ['ignore_request' => false]) !== ['Matches', 'Administrator', ['ignore_request' => false]]) {
        throw new \RuntimeException('Explicit model selection not preserved.');
    }
    echo "Match controller model routing passed.\n";
}
