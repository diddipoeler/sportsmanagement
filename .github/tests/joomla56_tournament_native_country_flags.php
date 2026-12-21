<?php
/**
 * Verify native tournament country flags use the model's database, not a global alias.
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
declare(strict_types=1);

namespace Joomla\Database {
    interface DatabaseInterface {}
    final class ParameterType { public const STRING = 'string'; }
}

namespace Joomla\CMS {
    final class Factory {
        public static \Joomla\Database\DatabaseInterface $database;
        public static int $calls = 0;

        /** Return the default connection only when a legacy caller requests it. */
        public static function getContainer(): object {
            ++self::$calls;
            return new class {
                /** Supply the fixture connection. */
                public function get(string $class): object {
                    if ($class !== \Joomla\Database\DatabaseInterface::class) {
                        throw new \RuntimeException('Unexpected Joomla service.');
                    }
                    return Factory::$database;
                }
            };
        }
    }
}

namespace Joomla\CMS\Uri {
    final class Uri {
        /** Return the test site root. */
        public static function base(): string { return 'https://sports.example/'; }
    }
}

namespace Diddipoeler\Component\SportsManagement\Site\Service {
    final class SportsManagementDatabaseResolver {
        /** Preserve the default connection in the isolated legacy lookup. */
        public static function resolve(\Joomla\Database\DatabaseInterface $fallback): \Joomla\Database\DatabaseInterface {
            return $fallback;
        }
    }
}

namespace Diddipoeler\Component\SportsManagement\Site\Model {
    class SportsManagementProjectModel {
        public \Joomla\Database\DatabaseInterface $fixtureDatabase;

        /** Return the model's explicitly selected database connection. */
        public function getDatabase(): \Joomla\Database\DatabaseInterface {
            return $this->fixtureDatabase;
        }
    }
}

namespace {
    use Diddipoeler\Component\SportsManagement\Site\Helper\CountriesHelper;
    use Diddipoeler\Component\SportsManagement\Site\Model\JltournamenttreeModel;
    use Diddipoeler\Component\SportsManagement\Site\Model\TournamentbracketModel;
    use Joomla\CMS\Factory;

    define('_JEXEC', 1);
    $root = dirname(__DIR__, 2);
    require $root . '/site/src/Helper/CountriesHelper.php';
    require $root . '/site/src/Model/JltournamenttreeModel.php';
    require $root . '/site/src/Model/TournamentbracketModel.php';

    /** Fluent SELECT fixture recording the exact bound country code. */
    final class FlagQuery {
        public string $code = '';

        /** Accept the selected ISO-2 column. */
        public function select(string $column): self { return $this; }
        /** Accept the country table identifier. */
        public function from(string $table): self { return $this; }
        /** Accept the bound ISO-3 predicate. */
        public function where(string $condition): self { return $this; }
        /** Record the normalized ISO-3 parameter. */
        public function bind(string $name, string $value, string $type): self {
            if ($name !== ':countryIso3' || $type !== 'string') {
                throw new \RuntimeException('Unexpected country parameter.');
            }
            $this->code = $value;
            return $this;
        }
    }

    /** In-memory database with independent country records and query counts. */
    final class FlagDatabase implements \Joomla\Database\DatabaseInterface {
        public int $queries = 0;
        private FlagQuery $query;

        /** Supply the fixture's country rows. */
        public function __construct(private array $rows) {}
        /** Create a fresh bound lookup query. */
        public function createQuery(): FlagQuery {
            ++$this->queries;
            return new FlagQuery();
        }
        /** Simulate quoting a database identifier. */
        public function quoteName(string $name): string { return $name; }
        /** Keep the prepared query for result lookup. */
        public function setQuery(FlagQuery $query): void { $this->query = $query; }
        /** Return the matching record from this connection only. */
        public function loadResult(): mixed { return $this->rows[$this->query->code] ?? null; }
    }

    /** Assert the selected country path or presentation result. */
    function flagCheck(bool $ok, string $message): void {
        if (!$ok) {
            throw new \RuntimeException($message);
        }
    }

    $default = new FlagDatabase(['DEU' => 'ZZ']);
    $selected = new FlagDatabase(['DEU' => 'DE', 'FRA' => 'FR', 'USA' => '../']);
    Factory::$database = $default;
    $path = 'images/com_sportsmanagement/database/flags/';
    set_error_handler(static function (int $severity, string $message): never {
        throw new \ErrorException($message, 0, $severity);
    });

    try {
        flagCheck(CountriesHelper::getIso3Flag('deu', $selected) === $path . 'de.png', 'Explicit country flag lookup selected the wrong database.');
        $queries = $selected->queries;
        foreach ([null, [], '', 'DEU!', 123] as $invalid) {
            flagCheck(CountriesHelper::getIso3Flag($invalid, $selected) === null, 'Malformed ISO code returned a flag.');
        }
        flagCheck($selected->queries === $queries, 'Invalid input triggered a country query.');
        flagCheck(CountriesHelper::getIso3Flag('USA', $selected) === null, 'Malformed stored ISO code returned a flag.');
        flagCheck(CountriesHelper::getIso3Flag('GBR', $selected) === null, 'Unknown ISO code returned a flag.');

        $tree = (new \ReflectionClass(JltournamenttreeModel::class))->newInstanceWithoutConstructor();
        $tree->fixtureDatabase = $selected;
        $method = new \ReflectionMethod($tree, 'formatBracketTeams');
        $item = (object) [
            'firstname' => 'Team A', 'secondname' => 'Team B',
            'firstcountry' => 'DEU', 'secondcountry' => null,
        ];
        $result = $method->invoke($tree, $item, 2);
        flagCheck(str_contains($result, 'https://sports.example/' . $path . 'de.png')
            && str_contains($result, 'name: "Team B", flag: ""'), 'Tournament tree flag paths were not normalized.');

        $bracket = (new \ReflectionClass(TournamentbracketModel::class))->newInstanceWithoutConstructor();
        $bracket->fixtureDatabase = $selected;
        $label = new \ReflectionMethod($bracket, 'buildTeamLabel');
        $valid = $label->invoke($bracket, (object) ['country' => 'FRA', 'name' => 'Team & B']);
        $invalid = $label->invoke($bracket, (object) ['country' => [], 'name' => 'Team C']);
        flagCheck(str_contains($valid, 'https://sports.example/' . $path . 'fr.png')
            && str_contains($valid, 'Team &amp; B'), 'Valid bracket flag or escaped team name changed.');
        flagCheck(!str_contains($invalid, '/flags/') && str_contains($invalid, 'Team C'), 'Invalid country produced a broken bracket image.');
        flagCheck(Factory::$calls === 0 && $default->queries === 0 && !class_exists('JSMCountries', false),
            'Native tournament rendering loaded a global country alias or default database.');

        flagCheck(CountriesHelper::getIso3Flag('DEU') === $path . 'zz.png' && $default->queries === 1,
            'Legacy single-argument country helper no longer uses the configured default.');
    } finally {
        restore_error_handler();
    }

    echo "Native tournament flag and database scope regressions passed.\n";
}
