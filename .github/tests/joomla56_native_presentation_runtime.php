<?php
/**
 * Regressions for native frontend diagnostics and administrator statistic parameters.
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
declare(strict_types=1);

namespace Joomla\CMS\Application {
    interface CMSApplicationInterface {}
}
namespace Joomla\Database {
    interface DatabaseInterface {}
}
namespace Joomla\CMS\Component {
    class ComponentHelper
    {
        public static bool $debug = false;

        /** Return the configuration without a legacy component bootstrap. */
        public static function getParams(string $option): object
        {
            return new class {
                /** Read the requested component parameter. */
                public function get(string $key, mixed $default = null): mixed
                {
                    return $key === 'show_debug_info' ? ComponentHelper::$debug : $default;
                }
            };
        }
    }
}
namespace Joomla\CMS {
    class Factory
    {
        /** Expose the local fixture database but no administrator application. */
        public static function getContainer(): object
        {
            return new class {
                /** Reject service lookups unrelated to the frontend database. */
                public function get(string $name): object
                {
                    if ($name !== \Joomla\Database\DatabaseInterface::class) {
                        throw new \RuntimeException('Unexpected service lookup: ' . $name);
                    }
                    return new \PresentationDatabase();
                }
            };
        }
    }
}
namespace Diddipoeler\Component\SportsManagement\Site\Service {
    class SportsManagementSiteApplicationResolver
    {
        /** Supply only the site request needed by the native presentation helper. */
        public static function resolve(): \Joomla\CMS\Application\CMSApplicationInterface
        {
            return new class implements \Joomla\CMS\Application\CMSApplicationInterface {
                /** Return a frontend request with a selected project. */
                public function getInput(): object
                {
                    return new class {
                        /** Return the raw request default. */
                        public function get(string $key, mixed $default, string $filter): mixed
                        {
                            return $default;
                        }
                        /** Return the seeded project ID and all other defaults. */
                        public function getInt(string $key, int $default = 0): int
                        {
                            return $key === 'p' ? 37 : $default;
                        }
                    };
                }
            };
        }
    }
}
namespace Joomla\CMS\MVC\View {
    class HtmlView {}
}
namespace Joomla\Registry {
    class Registry
    {
        private array $data = [];

        /** Store supplied decoded parameter values. */
        public function loadArray(array $data): void { $this->data = $data; }

        /** Simulate the legacy registry format reader. */
        public function loadString(string $data): void { $this->data = parse_ini_string($data) ?: []; }

        /** Expose the values that the form would receive. */
        public function toArray(): array { return $this->data; }
    }
}
namespace {
    use Diddipoeler\Component\SportsManagement\Administrator\Helper\SportsManagementHelper;
    use Diddipoeler\Component\SportsManagement\Administrator\View\Statistic\HtmlView as StatisticView;
    use Diddipoeler\Component\SportsManagement\Site\Helper\HtmlPresentationHelper;
    use Joomla\CMS\Component\ComponentHelper;
    use Joomla\Registry\Registry;

    define('_JEXEC', 1);
    // Warnings, including undefined variables and array-to-string casts, are test failures.
    set_error_handler(static function (int $severity, string $message, string $file, int $line): never {
        throw new ErrorException($message, 0, $severity, $file, $line);
    });

    final class PresentationQuery
    {
        public string $table = '';

        /** Record the table selected by the native matchday title query. */
        public function __call(string $method, array $arguments): self
        {
            if ($method === 'from') {
                $this->table = $arguments[0];
            }
            return $this;
        }
    }

    final class PresentationDatabase implements \Joomla\Database\DatabaseInterface
    {
        public static bool $roundExists = true;
        private PresentationQuery $query;

        /** Provide the fluent query recorder expected by the native helper. */
        public function createQuery(): PresentationQuery { return new PresentationQuery(); }

        /** Retain the query for the requested fixture read. */
        public function setQuery(PresentationQuery $query): void { $this->query = $query; }

        /** Return a project or round and support a stale round selection. */
        public function loadObject(): ?object
        {
            if ($this->query->table === '#__sportsmanagement_round') {
                return self::$roundExists ? (object) ['id' => 82, 'name' => 'Round 82'] : null;
            }
            return (object) ['id' => 37, 'project_slug' => '37:fixture'];
        }
    }

    $root = dirname(__DIR__, 2);
    require $root . '/admin/src/Helper/SportsManagementHelper.php';
    require $root . '/site/src/Service/SiteModelFactory.php';
    require $root . '/site/src/Helper/HtmlPresentationHelper.php';
    require $root . '/admin/src/View/Statistic/HtmlView.php';

    if (defined('COM_SPORTSMANAGEMENT_SHOW_DEBUG_INFO') || class_exists('sportsmanagementHelper', false)) {
        throw new RuntimeException('Fixture must run without the legacy bootstrap.');
    }

    $config = ['type_section_heading' => 1, 'show_rounds_dates' => 0];
    foreach ([false, true] as $debug) {
        ComponentHelper::$debug = $debug;
        SportsManagementHelper::$_success_text = [];
        ob_start();
        HtmlPresentationHelper::showMatchdaysTitle('Results', 82, $config);
        $rendered = ob_get_clean();
        $messages = SportsManagementHelper::$_success_text[HtmlPresentationHelper::class] ?? [];
        if ($rendered !== 'Results - Round 82'
            || count($messages) !== (int) $debug
            || ($debug && $messages[0]->text !== 'Project 37, round 82')) {
            throw new RuntimeException('Native matchday title or optional debug collection failed.');
        }
    }

    PresentationDatabase::$roundExists = false;
    ob_start();
    HtmlPresentationHelper::showMatchdaysTitle('Results', 99, $config);
    if (ob_get_clean() !== 'Results - ') {
        throw new RuntimeException('Stale round must not raise a null-property warning.');
    }

    $decode = new ReflectionMethod(StatisticView::class, 'decodeStatisticParameters');
    $saved = ['mode' => '2', 'label' => 'Example'];
    $registry = new Registry();
    $registry->loadArray($saved);
    foreach ([$saved, json_encode($saved), "mode=2\nlabel=Example", $registry] as $value) {
        $result = $decode->invoke(null, $value);
        if ($result->toArray() !== $saved || $result === $registry) {
            throw new RuntimeException('Statistic parameter format was not retained.');
        }
    }
    if ($decode->invoke(null, '')->toArray() !== []) {
        throw new RuntimeException('Empty statistic parameters must remain empty.');
    }

    echo "Native presentation, debug and statistic parameter regressions passed.\n";
}
