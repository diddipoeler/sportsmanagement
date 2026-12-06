<?php
/**
 * Regression test for missing project and division input in the DFB key view.
 *
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) 2026 SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
declare(strict_types=1);

namespace Joomla\CMS\Application {
    final class AdministratorApplication {
        public string $redirectUrl = '';
        /** Return the request fixture with omitted optional parameters. */
        public function getInput(): object {
            return new class {
                /** Emulate Joomla integer input and its optional default. */
                public function getInt(string $key, ?int $default = null): ?int {
                    return $default;
                }
            };
        }
        /** Supply a selected project from the administrator session. */
        public function getUserState(string $key, mixed $default = null): mixed {
            return $key === 'com_sportsmanagement.pid' ? 42 : $default;
        }
        /** Identify this fixture as the administrator client. */
        public function isClient(string $client): bool { return $client === 'administrator'; }
        /** Record the division-selection redirect without sending headers. */
        public function redirect(string $url): void { $this->redirectUrl = $url; }
    }
}
namespace Joomla\CMS {
    final class Factory {
        /** Provide the fixture application through a minimal container. */
        public static function getContainer(): object {
            return new class {
                /** Resolve the configured administrator application. */
                public function get(string $class): object { return $GLOBALS['dfbViewApp']; }
            };
        }
    }
}
namespace Joomla\CMS\Uri {
    final class Uri {
        /** Supply a request URL fixture. */
        public static function getInstance(): self { return new self(); }
        /** Return the fixture URL as a string. */
        public function toString(): string { return 'https://example.invalid/administrator/'; }
    }
}
namespace Joomla\CMS\MVC\View {
    class HtmlView {
        /** Return the initial import layout. */
        public function getLayout(): string { return 'default'; }
        /** Accept the normalised layout without rendering templates. */
        public function setLayout($layout): void {}
        /** Supply the fixture model. */
        public function getModel(): object {
            return new \Diddipoeler\Component\SportsManagement\Administrator\Model\JlextdfbkeyimportModel();
        }
    }
}
namespace Diddipoeler\Component\SportsManagement\Administrator\Model {
    final class JlextdfbkeyimportModel {
        /** Provide a project that requires division selection. */
        public function getProjectType(int $id): string {
            if ($id !== 42) {
                throw new \RuntimeException('Stored project ID was not preserved.');
            }
            return 'DIVISIONS_LEAGUE';
        }
    }
}
namespace {
    define('_JEXEC', 1);
    require dirname(__DIR__, 2) . '/admin/src/View/Jlextdfbkeyimport/HtmlView.php';
    $GLOBALS['dfbViewApp'] = new \Joomla\CMS\Application\AdministratorApplication();
    $reflection = new ReflectionClass(\Diddipoeler\Component\SportsManagement\Administrator\View\Jlextdfbkeyimport\HtmlView::class);
    $view = $reflection->newInstanceWithoutConstructor();

    if ($view->display() !== false || $view->division_id !== 0 || $view->project_id !== 42
        || !str_contains($GLOBALS['dfbViewApp']->redirectUrl, 'layout=default_getdivision&pid=42')) {
        throw new RuntimeException('Missing division must redirect to division selection.');
    }
    echo "DFB key view missing division regression: OK\n";
}
