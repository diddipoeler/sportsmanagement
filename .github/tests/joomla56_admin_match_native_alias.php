<?php
/**
 * Verify the historical Match entry, layout normalisation and protected editors.
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Joomla\CMS\MVC\View {
    // Test doubles model the small view surface before rendering or DB access.
    class HtmlView
    {
        private string $layout = 'edit';
        public function getLayout(): string { return $this->layout; }
        public function setLayout($layout): void { $this->layout = $layout; }
        public function getModel() { return null; }
        public function display($tpl = null) { throw new \RuntimeException('Unexpected rendering', 599); }
    }
}
namespace Joomla\CMS\Language {
    class Text
    {
        public static function _($message): string { return (string) $message; }
    }
}
namespace Diddipoeler\Component\SportsManagement\Administrator\Service {
    final class SportsManagementAdministratorApplicationResolver
    {
        public static bool $allowed = false;
        public static function resolve(): object
        {
            return new class {
                public function getInput(): object
                {
                    return new class {
                        public function set($name, $value): void {}
                    };
                }
                public function getIdentity(): object
                {
                    return new class {
                        public function authorise($action, $asset): bool
                        {
                            return SportsManagementAdministratorApplicationResolver::$allowed
                                && $action === 'core.edit' && $asset === 'com_sportsmanagement';
                        }
                    };
                }
            };
        }
    }
}
namespace {
    use Diddipoeler\Component\SportsManagement\Administrator\Service\SportsManagementAdministratorApplicationResolver as Application;
    use Diddipoeler\Component\SportsManagement\Administrator\View\Match\HtmlView;
    define('_JEXEC', 1);
    $root = dirname(__DIR__, 2);
    require $root . '/admin/views/match/view.html.php';
    require $root . '/admin/views/match/view.html.php';
    if ((new \ReflectionClass('sportsmanagementViewMatch'))->getName() !== HtmlView::class) {
        throw new \RuntimeException('Match alias is not the native class.');
    }
    foreach (['editevents', 'editeventsbb', 'editstats', 'editlineup', 'editreferees', 'pressebericht', 'readpressebericht'] as $layout) {
        $view = new \sportsmanagementViewMatch();
        $view->setLayout($layout . '_3');
        try {
            $view->display();
            throw new \RuntimeException('Unauthorized editor rendered.');
        } catch (\RuntimeException $exception) {
            if ($exception->getCode() !== 403 || $view->getLayout() !== $layout) {
                throw $exception;
            }
        }
    }
    Application::$allowed = true;
    foreach (['picture', 'savepressebericht'] as $layout) {
        $view = new HtmlView();
        $view->setLayout($layout . '_4');
        try {
            $view->display();
            throw new \RuntimeException('Controller-only action rendered.');
        } catch (\RuntimeException $exception) {
            if ($exception->getCode() !== 404 || $view->getLayout() !== $layout) {
                throw $exception;
            }
        }
    }
    echo "Match alias, historical layout names and editor permissions passed.\n";
}
