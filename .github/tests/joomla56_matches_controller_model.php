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
        public $app;
        public bool $allowed = true;
        public int $deletions = 0;
        public string $redirect = '';

        /** Simulate the write permission and POST token gate. */
        protected function assertWritePermission(string $action = 'core.edit'): void
        {
            if (!$this->allowed || $action !== 'core.delete') {
                throw new \RuntimeException('Denied', 403);
            }
        }

        /** Record delegation to the native parent deletion workflow. */
        public function delete()
        {
            ++$this->deletions;
        }

        /** Capture the post-action redirect for assertions. */
        public function setRedirect($url, $msg = null, $type = null)
        {
            $this->redirect = $url;
        }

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
namespace Joomla\CMS\Router {
    class Route
    {
        /** Return the URL unchanged in this isolated test. */
        public static function _($url, $xhtml = true)
        {
            return $url;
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
    $controller->app = new class {
        /** Supply project and round context from the request. */
        public function getInput()
        {
            return new class {
                /** Return a known request ID or its fallback. */
                public function getInt($key, $default = 0)
                {
                    return ['pid' => 42, 'rid' => 17][$key] ?? $default;
                }
            };
        }
        /** Supply a fallback for missing saved state. */
        public function getUserState($key, $default = null)
        {
            return $default;
        }
    };
    $controller->allowed = false;
    try {
        $controller->delete();
        throw new \LogicException('Unauthorised deletion did not fail.');
    } catch (\RuntimeException $error) {
        if ($error->getCode() !== 403) {
            throw $error;
        }
    }
    if ($controller->deletions !== 0) {
        throw new \RuntimeException('Deletion reached the parent despite denied permission.');
    }
    $controller->allowed = true;
    $controller->delete();
    if ($controller->deletions !== 1 || $controller->redirect !== 'index.php?option=com_sportsmanagement&view=matches&pid=42&rid=17') {
        throw new \RuntimeException('Deletion delegation or context redirect failed.');
    }
    echo "Match controller routing, deletion guard and redirect passed.\n";
}
