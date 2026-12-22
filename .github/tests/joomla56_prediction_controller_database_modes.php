<?php
/**
 * Verify the native prediction controller routes use unfiltered database modes.
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
declare(strict_types=1);

namespace Joomla\CMS\Session {
    class Session {
        public static function checkToken(string $method = 'post'): bool { return $method === 'post'; }
    }
}
namespace Joomla\CMS\Language {
    class Text {
        public static function _(string $key): string { return $key; }
    }
}
namespace Joomla\CMS\MVC\Controller {
    class BaseController {
        public string $redirect = '';
        public function __construct(protected object $input, private object $fixtureModel) {}
        public function getModel(string $name = ''): object { return $this->fixtureModel; }
        public function setRedirect(string $url, string $message = '', string $type = 'message'): void {
            $this->redirect = $url;
        }
    }
}
namespace Diddipoeler\Component\SportsManagement\Site\Helper {
    class SiteRouteHelper {
        public static function view(string $view, array $parameters): string {
            return $view . '?' . http_build_query($parameters);
        }
    }
}
namespace Diddipoeler\Component\SportsManagement\Site\Model {
    class PredictionRouteFixture {
        public function getPredictionGameId(): int { return 7; }
        public function getProjectId(): int { return 9; }
        public function getGroupId(): int { return 2; }
        public function getRoundId(): int { return 3; }
        public function getSelectedMemberNumericId(): int { return 5; }
        public function getPredictionMemberId(): int { return 5; }
        public function getEditableMember(): object { return (object) ['id' => 5]; }
        public function canEditMember(object $member): bool { return $member->id === 5; }
        public function getResultsConfig(): array { return []; }
        public function getSelectedRoundId(array $config): int { return 3; }
        public function getGroupRanking(): int { return 0; }
        public function getRankingType(): int { return 0; }
        public function getFromRoundId(): int { return 1; }
        public function getToRoundId(): int { return 4; }
    }
    class PredictionuserModel extends PredictionRouteFixture {}
    class PredictionusersModel extends PredictionRouteFixture {}
    class PredictionmemberModel extends PredictionRouteFixture {}
    class PredictionentryModel extends PredictionRouteFixture {}
    class PredictionresultsModel extends PredictionRouteFixture {}
    class PredictionrankingModel extends PredictionRouteFixture {}
}
namespace {
    define('_JEXEC', 1);
    $root = dirname(__DIR__, 2);
    require $root . '/site/src/Service/SiteModelFactory.php';
    require $root . '/site/src/Helper/PredictionRouteHelper.php';

    $input = new class {
        public mixed $rawMode = 0;
        public object $post;
        public function __construct() {
            $this->post = new class {
                public function get(string $key, mixed $default, string $filter): mixed { return $default; }
            };
        }
        public function get(string $key, mixed $default, string $filter): mixed {
            if ($key !== 'cfg_which_database' || $filter !== 'raw') {
                throw new \RuntimeException('Expected an unfiltered prediction database selection.');
            }
            return $this->rawMode;
        }
        public function getInt(string $key, int $default = 0): int {
            throw new \RuntimeException('Prediction route attempted integer-filtered input.');
        }
    };

    foreach ([
        ['Predictionuser', 'Predictionuser', 'cancel'],
        ['Predictionusers', 'Predictionusers', 'select'],
        ['Predictionusers', 'Predictionmember', 'cancel'],
        ['Predictionentry', 'Predictionentry', 'selectprojectround'],
        ['Predictionresults', 'Predictionresults', 'selectprojectround'],
        ['Predictionranking', 'Predictionranking', 'selectprojectround'],
    ] as [$controller, $model, $action]) {
        require_once $root . '/site/src/Controller/' . $controller . 'Controller.php';
        $controllerClass = 'Diddipoeler\\Component\\SportsManagement\\Site\\Controller\\' . $controller . 'Controller';
        $modelClass = 'Diddipoeler\\Component\\SportsManagement\\Site\\Model\\' . $model . 'Model';
        $handler = new $controllerClass($input, new $modelClass());

        foreach ([[0, 0], [1, 1], ['0001', 1], ['1junk', 0], [2, 0], [true, 0],
                  [['1'], 0], [1.0, 0], [null, 0], [str_repeat('0', 65) . '1', 0]] as [$raw, $expected]) {
            $input->rawMode = $raw;
            $handler->$action();
            parse_str(explode('?', $handler->redirect, 2)[1] ?? '', $route);
            if (($route['cfg_which_database'] ?? null) !== (string) $expected
                || ($route['prediction_id'] ?? null) !== '7' || ($route['pj'] ?? null) !== '9') {
                throw new \RuntimeException('Prediction action lost its validated route context: ' . $controller);
            }
        }
    }
    echo "Joomla 5/6 prediction controller raw database routes passed.\n";
}
