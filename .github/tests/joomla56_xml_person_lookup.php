<?php
/**
 * Regression coverage for shared XML person identity lookup.
 *
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) 2026 SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
declare(strict_types=1);

namespace Joomla\Database {
    interface DatabaseInterface {}
    final class ParameterType {
        public const INTEGER = 'integer';
        public const STRING = 'string';
    }
}

namespace {
    use Diddipoeler\Component\SportsManagement\Administrator\Service\XmlPersonLookupService;
    use Joomla\Database\DatabaseInterface;
    use Joomla\Database\ParameterType;

    define('_JEXEC', 1);
    require dirname(__DIR__, 2) . '/admin/src/Service/XmlPersonLookupService.php';

    final class PersonLookupQuery {
        public array $fields = [];
        public string $table = '';
        public array $conditions = [];
        public array $bindings = [];

        /** Capture the requested identity columns without executing SQL. */
        public function select(array $fields): self {
            $this->fields = $fields;
            return $this;
        }

        /** Capture the source table to verify the lookup remains person-scoped. */
        public function from(string $table): self {
            $this->table = $table;
            return $this;
        }

        /** Record each SQL predicate separately from its parameter values. */
        public function where(string $condition): self {
            $this->conditions[] = $condition;
            return $this;
        }

        /** Retain the supplied parameter value and Joomla binding type. */
        public function bind(string $name, mixed $value, string $type): self {
            $this->bindings[$name] = [$value, $type];
            return $this;
        }
    }

    final class PersonLookupDatabase implements DatabaseInterface {
        public array $queries = [];
        public mixed $result = null;
        public ?\Throwable $failure = null;

        /** Create a fresh query so repeated lookups cannot share stale predicates. */
        public function createQuery(): PersonLookupQuery {
            return new PersonLookupQuery();
        }

        /** Return the fixture identifier unchanged for exact SQL assertions. */
        public function quoteName(string $name): string {
            return $name;
        }

        /** Record the query and its pagination limits for later verification. */
        public function setQuery(PersonLookupQuery $query, int $offset, int $limit): void {
            $this->queries[] = [$query, $offset, $limit];
        }

        /** Supply the configured identity or propagate a simulated database error. */
        public function loadObject(): mixed {
            if ($this->failure !== null) {
                throw $this->failure;
            }
            return $this->result;
        }
    }

    /** Assert a lookup invariant regardless of PHP assertion configuration. */
    function verifyLookup(bool $condition, string $message): void {
        if (!$condition) {
            throw new \RuntimeException($message);
        }
    }

    $db = new PersonLookupDatabase();
    $service = new XmlPersonLookupService($db);
    $db->result = (object) ['id' => 17, 'lastname' => "O'Connor", 'firstname' => 'Jörg',
        'nickname' => '', 'birthday' => '2000-02-29'];
    verifyLookup($service->findById(17) === $db->result, 'ID lookup lost identity fields');
    [$query, $offset, $limit] = $db->queries[0];
    verifyLookup($query->table === '#__sportsmanagement_person' && $query->fields ===
        ['id', 'lastname', 'firstname', 'nickname', 'birthday'], 'Identity projection changed');
    verifyLookup($query->conditions === ['id = :id'] && $query->bindings ===
        [':id' => [17, ParameterType::INTEGER]] && $offset === 0 && $limit === 1,
        'ID lookup lost integer binding or limit');

    $name = "O'Connor";
    $first = 'Jörg';
    $nickname = "A' --";
    $birthday = '2000-02-29';
    verifyLookup($service->findByIdentity($name, $first, $nickname, $birthday) === $db->result,
        'Identity lookup did not return selected record');
    [$query, $offset, $limit] = $db->queries[1];
    verifyLookup($query->conditions === ['lastname = :lastname', 'firstname = :firstname',
        'nickname = :nickname', 'birthday = :birthday'], 'Identity predicates changed');
    verifyLookup($query->bindings === [
        ':lastname' => [$name, ParameterType::STRING],
        ':firstname' => [$first, ParameterType::STRING],
        ':nickname' => [$nickname, ParameterType::STRING],
        ':birthday' => [$birthday, ParameterType::STRING],
    ] && $offset === 0 && $limit === 1, 'Identity values were not bound separately');

    foreach ([null, false] as $missing) {
        $db->result = $missing;
        verifyLookup($service->findById(17) === null, 'Missing ID was not normalised');
        verifyLookup($service->findByIdentity($name, $first, '', $birthday) === null,
            'Missing identity was not normalised');
    }
    $db->result = (object) ['id' => 17, 'lastname' => 'Changed'];
    verifyLookup($service->findById(17) === $db->result, 'Lookup reused stale identity');
    verifyLookup(count($db->queries) === 7, 'Repeated lookups unexpectedly cached database results');

    $db->failure = new \RuntimeException('Simulated read failure');
    try {
        $service->findById(17);
        throw new \LogicException('Database failure was swallowed');
    } catch (\RuntimeException $error) {
        verifyLookup($error === $db->failure, 'Original database failure was lost');
    }

    echo "XML person lookup regression: OK\n";
}
