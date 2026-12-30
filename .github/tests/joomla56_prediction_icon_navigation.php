<?php
/**
 * Isolated regression test for prediction header navigation and form controls.
 *
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
declare(strict_types=1);

namespace Joomla\CMS\Language {
    final class Text {
        public static function _(string $key): string { return $key . ' & text'; }
        public static function sprintf(string $key, string $value): string { return $key . ' ' . $value; }
    }
}

namespace Joomla\CMS\HTML {
    final class HTMLHelper {
        public static function _(string $key): string {
            if ($key !== 'form.token') { throw new \RuntimeException('Unexpected HTML helper.'); }
            return '<input type="hidden" name="fixture-token" value="1">';
        }
        public static function link(string $url, string $label, array $attributes = []): string {
            $escape = static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
            $html = '<a href="' . $escape($url) . '"';
            foreach ($attributes as $name => $value) {
                $html .= ' ' . $name . '="' . $escape($value) . '"';
            }
            return $html . '>' . $label . '</a>';
        }
    }
}

namespace Diddipoeler\Component\SportsManagement\Site\Helper {
    final class PredictionRouteHelper {
        public static array $calls = [];
        public static function __callStatic(string $name, array $arguments): string {
            self::$calls[] = [$name, $arguments];
            return '/index.php?view=' . $name . '&prediction_id=' . $arguments[0];
        }
    }
}

namespace {
    use Diddipoeler\Component\SportsManagement\Site\Helper\PredictionRouteHelper;

    define('_JEXEC', 1);
    $root = dirname(__DIR__, 2);
    require $root . '/site/src/Helper/IconHelper.php';

    final class PredictionHeaderFixture {
        public array $config = ['show_prediction_heading' => 1, 'show_prediction_button' => 1, 'show_pred_group_link' => 1];
        public object $predictionGame;
        public object $predictionMember;
        public bool $showediticon = true;
        public bool $allowedAdmin = true;
        public int $predictionGameID = 12;
        public int $predictionMemberID = 24;
        public int $projectID = 42;
        public int $predictionGroupID = 3;
        public int $roundID = 5;
        public int $databaseSelector = 1;
        public array $lists = [];

        public function __construct() {
            $this->predictionGame = (object) ['name' => '<script>alert(1)</script>'];
            $this->predictionMember = (object) ['id' => 24];
        }

        public function getName(): string { return 'predictionentry'; }

        public function render(string $path): string {
            ob_start();
            try {
                include $path;
                return (string) ob_get_clean();
            } catch (\Throwable $error) {
                ob_end_clean();
                throw $error;
            }
        }
    }

    $view = new PredictionHeaderFixture();
    $path = $root . '/site/tmpl/predictionheading/default_predictionheading.php';
    $html = $view->render($path);
    $expected = [
        ['member', [12, 24, 'edit', 42, 3, 5, 1]],
        ['entry', [12, 24, 42, 3, 5, 1]],
        ['member', [12, 24, null, 42, 3, 5, 1]],
        ['results', [12, 5, 42, 24, 3, 1]],
        ['ranking', [12, 42, 5, 3, 0, 0, 0, 0, 1]],
        ['ranking', [12, 42, 5, 3, 1, 0, 0, 0, 1]],
        ['rules', [12, 1]],
    ];
    if (PredictionRouteHelper::$calls !== $expected
        || substr_count($html, 'class="visually-hidden"') !== 7
        || !str_contains($html, '&amp; text')
        || !str_contains($html, '&lt;script&gt;')
        || str_contains($html, '<script>') || str_contains($html, '<img')
        || !str_contains($html, 'predictionentry.select')
        || !str_contains($html, 'fixture-token')) {
        throw new \RuntimeException('Prediction navigation routes, labels or form changed.');
    }

    $view->config['show_pred_group_link'] = 0;
    PredictionRouteHelper::$calls = [];
    $html = $view->render($path);
    if (count(PredictionRouteHelper::$calls) !== 6 || substr_count($html, 'class="visually-hidden"') !== 6) {
        throw new \RuntimeException('Prediction group link setting ignored.');
    }
    $view->config['show_prediction_heading'] = 0;
    if (trim($view->render($path)) !== '') {
        throw new \RuntimeException('Disabled prediction header rendered.');
    }
    echo "Prediction icon navigation and routed form passed.\n";
}
