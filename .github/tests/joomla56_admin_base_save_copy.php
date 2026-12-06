<?php
/**
 * Verify the native administrator base model never updates a failed copy source.
 *
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) 2026 SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
declare(strict_types=1);

namespace Joomla\Database {
    interface DatabaseInterface {}
}

namespace Joomla\CMS\Language {
    final class Text {
        /** Return the translation key so assertions remain language-independent. */
        public static function _(string $key): string { return $key; }
    }
}

namespace Joomla\CMS\Log {
    final class Log {
        public const ERROR = 3;
        public static array $entries = [];
        public static bool $fail = false;

        /** Capture safe log entries or simulate an unavailable logger. */
        public static function add(string $message, int $level, string $category): void {
            if (self::$fail) {
                throw new \RuntimeException('Logger unavailable');
            }
            self::$entries[] = [$message, $level, $category];
        }
    }
}

namespace Joomla\CMS\Helper {
    final class MediaHelper {
        /** Simulate the removal of Joomla media field metadata. */
        public static function getCleanMediaFieldValue(string $value): string {
            return explode('#', $value, 2)[0];
        }
    }
}

namespace Joomla\CMS\Filter {
    final class OutputFilter {
        /** Produce a predictable alias for the copy name fixture. */
        public static function stringURLSafe(string $value): string {
            return strtolower(str_replace(' ', '-', $value));
        }
    }
}

namespace Joomla\CMS\Application {
    class AdministratorApplication {
        /** Store the simulated administrator input. */
        public function __construct(private object $input) {}

        /** Provide the request used by the base model. */
        public function getInput(): object { return $this->input; }

        /** Provide a logged-in administrator identity. */
        public function getIdentity(): object { return (object) ['id' => 7]; }
    }
}

namespace Joomla\CMS\MVC\Model {
    class AdminModel {
        public array $saved = [];
        public array $errors = [];
        public object $table;
        public int $tableRequests = 0;
        public mixed $savedId = 99;

        /** Accept optional Joomla model dependencies. */
        public function __construct($config = [], $factory = null, $formFactory = null) {}

        /** Return the fixture database with the configured null date. */
        protected function getDatabase(): object {
            return new class {
                /** Return a database null date for the audit metadata. */
                public function getNullDate(): string { return '0000-00-00 00:00:00'; }
            };
        }

        /** Observe calls to the native parent persistence method. */
        public function save($data) {
            $this->saved[] = $data;
            return true;
        }

        /** Record a model error without triggering a real Joomla application. */
        public function setError($error): void { $this->errors[] = $error; }

        /** Return the configured copy-source table. */
        public function getTable() {
            ++$this->tableRequests;
            return $this->table;
        }

        /** Supply the model name used by the state lookup. */
        public function getName(): string { return 'fixture'; }

        /** Supply the ID assigned by the parent save implementation. */
        public function getState($key = null, $default = null): mixed {
            return $key === 'fixture.id' ? $this->savedId : ($key === 'fixture.new' ? true : $default);
        }
    }
}

namespace Diddipoeler\Component\SportsManagement\Administrator\Service {
    final class SportsManagementAdministratorApplicationResolver {
        public static \Joomla\CMS\Application\AdministratorApplication $app;

        /** Return the administrator fixture without a global Joomla bootstrap. */
        public static function resolve(): \Joomla\CMS\Application\AdministratorApplication {
            return self::$app;
        }
    }
}

namespace {
    use Diddipoeler\Component\SportsManagement\Administrator\Model\SportsManagementAdminModel;
    use Diddipoeler\Component\SportsManagement\Administrator\Service\SportsManagementAdministratorApplicationResolver;
    use Joomla\CMS\Application\AdministratorApplication;

    define('_JEXEC', 1);
    require dirname(__DIR__, 2) . '/admin/src/Model/SportsManagementAdminModel.php';

    final class CopyTestModel extends SportsManagementAdminModel {
        public array $post = [];
        public bool $failPreparation = false;
        public bool $failRelated = false;
        public array $relatedCalls = [];

        /** Exercise the real optional media field preparation or a failed hook. */
        protected function prepareSportsManagementData(array $data): array {
            if ($this->failPreparation) {
                throw new \RuntimeException('private preparation details');
            }
            return $this->prepareOptionalPicture($data, $this->post);
        }

        /** Record related-save calls and simulate a failure after the main write. */
        protected function afterSportsManagementSave(array $data, int $id, bool $isNew): void {
            $this->relatedCalls[] = [$id, $isNew, $data['id']];
            if ($this->failRelated) {
                throw new \RuntimeException('private related save details');
            }
        }
    }

    final class CopyTestInput {
        public mixed $task = 'fixture.save2copy';
        public mixed $id = 0;
        public array $values = [];

        /** Return the requested Joomla task or its optional default. */
        public function getCmd(string $key, mixed $default = null): mixed {
            return $key === 'task' ? $this->task : $default;
        }

        /** Return the raw copy-source ID without coercion. */
        public function get(string $key, mixed $default = null, string $filter = 'cmd'): mixed {
            if ($key !== 'id' || $filter !== 'raw') {
                throw new \RuntimeException('Unexpected copy-source input access');
            }
            return $this->id;
        }

        /** Record the newly saved record identifier. */
        public function set(string $key, mixed $value): void { $this->values[$key] = $value; }
    }

    final class CopyTestTable {
        public string $name = 'Original';
        public array $loads = [];
        public bool $exists = true;
        public bool $fails = false;

        /** Load the requested fixture or simulate a missing row or driver error. */
        public function load(int $id): bool {
            $this->loads[] = $id;
            if ($this->fails) {
                throw new \RuntimeException('private driver details');
            }
            return $this->exists;
        }
    }

    /** Create a fresh model and input pair with no previous save attempts. */
    function copyFixture(): array {
        $input = new CopyTestInput();
        SportsManagementAdministratorApplicationResolver::$app = new AdministratorApplication($input);
        $model = new CopyTestModel();
        $model->table = new CopyTestTable();
        return [$model, $input];
    }

    /** Fail explicitly if a copy test expectation does not hold. */
    function copyAssert(bool $condition, string $message): void {
        if (!$condition) {
            throw new \RuntimeException($message);
        }
    }

    foreach ([true, false, -1, 1.0, [], ['5'], new \stdClass(), '', '5junk', ' 5', PHP_INT_MAX . '0'] as $bad) {
        [$model, $input] = copyFixture();
        copyAssert(!$model->save(['id' => $bad, 'name' => 'Original']), 'Malformed source ID accepted');
        copyAssert($model->saved === [] && $model->tableRequests === 0, 'Invalid source reached table or persistence');
    }

    foreach ([false, true] as $driverFailure) {
        [$model, $input] = copyFixture();
        $model->table->exists = false;
        $model->table->fails = $driverFailure;
        copyAssert(!$model->save(['id' => 5, 'name' => 'Original']), 'Failed source lookup accepted');
        copyAssert($model->saved === [] && $model->table->loads === [5], 'Failed source reached persistence');
        copyAssert($model->errors === ['JLIB_APPLICATION_ERROR_SAVE_FAILED'], 'Unexpected or private save error');
    }

    [$model, $input] = copyFixture();
    copyAssert(!$model->save(['id' => 5, 'name' => ['invalid']]), 'Structured name accepted');
    copyAssert($model->saved === [], 'Malformed name reached persistence');

    [$model, $input] = copyFixture();
    copyAssert($model->save(['id' => '0005', 'name' => 'Original', 'alias' => 'original']), 'Valid copy rejected');
    copyAssert($model->table->loads === [5] && count($model->saved) === 1, 'Valid copy source not loaded');
    $saved = $model->saved[0];
    copyAssert($saved['id'] === 0 && $saved['name'] === 'Original JGLOBAL_COPY'
        && $saved['alias'] === 'original-jglobal_copy' && $input->values['insert_id'] === 99,
        'Valid copy did not receive a new ID and name');

    [$model, $input] = copyFixture();
    $input->id = '0005';
    copyAssert($model->save(['name' => 'New name']), 'Request-source copy rejected');
    copyAssert($model->table->loads === [5] && $model->saved[0]['id'] === 0
        && $model->saved[0]['name'] === 'New name', 'Copy source fallback or custom name lost');

    [$model, $input] = copyFixture();
    copyAssert($model->save(['id' => 0, 'name' => 'New dependent row']), 'Explicit new record rejected');
    copyAssert($model->tableRequests === 0 && $model->saved[0]['id'] === 0, 'New record incorrectly loaded source');

    [$model, $input] = copyFixture();
    $input->task = null;
    copyAssert($model->save(['id' => 5, 'name' => 'Original']), 'Ordinary save without task rejected');
    copyAssert($model->tableRequests === 0 && $model->saved[0]['id'] === 5, 'Ordinary save converted to copy');

    // Ordinary saves must validate explicitly submitted primary keys too.
    foreach ([true, false, -1, 1.0, [], ['5'], new \stdClass(), '5junk', ' 5',
        '5.0', '1e2', PHP_INT_MAX . '0'] as $bad) {
        [$model, $input] = copyFixture();
        $input->task = 'fixture.save';
        copyAssert(!$model->save(['id' => $bad, 'name' => 'Original']), 'Malformed ordinary save ID accepted');
        copyAssert($model->saved === [] && $model->tableRequests === 0, 'Invalid ordinary ID reached persistence');
    }

    foreach ([[0, 0], ['0', 0], ['', 0], ['0005', 5], [5, 5], [null, null]] as [$raw, $expected]) {
        [$model, $input] = copyFixture();
        $input->task = 'fixture.apply';
        copyAssert($model->save(['id' => $raw, 'name' => 'Original']), 'Valid ordinary save rejected');
        copyAssert(count($model->saved) === 1 && $model->saved[0]['id'] === $expected,
            'Valid ordinary save ID not preserved or normalised');
    }

    [$model, $input] = copyFixture();
    $input->task = 'fixture.save';
    copyAssert($model->save(['name' => 'State-selected record']), 'Absent explicit ID rejected');
    copyAssert(!array_key_exists('id', $model->saved[0]), 'Absent ID no longer uses Joomla state');

    // Reject invalid picture values before the parent model can write.
    foreach ([[], ['invalid'], new \stdClass(), false, true, 42, 1.5] as $bad) {
        foreach ([false, true] as $copyPicture) {
            [$model, $input] = copyFixture();
            $input->task = 'fixture.save';
            $data = ['id' => 5, 'picture' => 'images/original.png'];
            if ($copyPicture) {
                $model->post = ['copy_jform' => ['picture' => $bad]];
            } else {
                $data['picture'] = $bad;
            }
            copyAssert(!$model->save($data), 'Malformed picture accepted');
            copyAssert($model->saved === [] && $model->errors === ['JLIB_APPLICATION_ERROR_SAVE_FAILED'],
                'Invalid picture reached persistence or leaked error');
        }
    }

    foreach ([
        [[], [], []],
        [['picture' => null], [], ['picture' => null]],
        [['picture' => ''], [], ['picture' => '']],
        [['picture' => 'images/team.png#joomlaImage'], [], ['picture' => 'images/team.png']],
        [['picture' => 'images/team.png'], ['copy_jform' => ['picture' => 'images/new.png#meta']], ['picture' => 'images/new.png']],
        [['picture' => 'images/team.png'], ['copy_jform' => ['picture' => '']], ['picture' => '']],
        [['picture' => 'images/team.png'], ['copy_jform' => 'invalid'], ['picture' => 'images/team.png']],
    ] as [$data, $post, $expected]) {
        [$model, $input] = copyFixture();
        $input->task = 'fixture.save';
        $model->post = $post;
        copyAssert($model->save(['id' => 5] + $data), 'Valid picture rejected');
        $saved = $model->saved[0];
        copyAssert(array_intersect_key($saved, ['picture' => true]) === $expected, 'Picture preparation changed valid field');
    }

    foreach ([false, true] as $loggerFailure) {
        [$model, $input] = copyFixture();
        $input->task = 'fixture.save';
        $model->failPreparation = true;
        \Joomla\CMS\Log\Log::$fail = $loggerFailure;
        copyAssert(!$model->save(['id' => 5]), 'Preparation exception was accepted');
        copyAssert($model->saved === [] && $model->errors === ['JLIB_APPLICATION_ERROR_SAVE_FAILED'],
            'Preparation exception reached persistence or leaked details');
    }
    \Joomla\CMS\Log\Log::$fail = false;
    copyAssert(count(\Joomla\CMS\Log\Log::$entries) === 15, 'Preparation failures were not logged');
    foreach (\Joomla\CMS\Log\Log::$entries as [$message, $level, $category]) {
        copyAssert(!str_contains($message, 'private ') && $level === \Joomla\CMS\Log\Log::ERROR
            && $category === 'com_sportsmanagement', 'Unsafe preparation log');
    }

    // A successful parent save with an invalid ID must never reach related writes.
    foreach ([null, false, true, 0, '0', -1, [], ['99'], '99junk', PHP_INT_MAX . '0'] as $bad) {
        [$model, $input] = copyFixture();
        $input->task = 'fixture.save';
        $input->values['insert_id'] = 123;
        $model->savedId = $bad;
        copyAssert(!$model->save(['id' => 0]), 'Invalid returned record ID accepted');
        copyAssert(count($model->saved) === 1 && $model->relatedCalls === []
            && $input->values['insert_id'] === 0, 'Invalid returned ID reached related persistence');
        copyAssert($model->errors === ['COM_SPORTSMANAGEMENT_ADMIN_SAVE_RESULT_ID_INVALID'],
            'Unknown saved ID was not reported accurately');
    }

    foreach ([false, true] as $loggerFailure) {
        [$model, $input] = copyFixture();
        $input->task = 'fixture.save';
        $model->failRelated = true;
        $model->savedId = '00099';
        \Joomla\CMS\Log\Log::$fail = $loggerFailure;
        copyAssert(!$model->save(['id' => 0]), 'Related-save failure reported as success');
        copyAssert(count($model->saved) === 1 && $model->relatedCalls === [[99, true, 99]]
            && $input->values['insert_id'] === 99, 'Main record ID lost after related-save failure');
        copyAssert($model->errors === ['COM_SPORTSMANAGEMENT_ADMIN_SAVE_RELATED_FAILED'],
            'Related-save error was not safely distinguished from primary failure');
    }

    \Joomla\CMS\Log\Log::$fail = false;
    [$model, $input] = copyFixture();
    $input->task = 'fixture.apply';
    $model->savedId = '00099';
    copyAssert($model->save(['id' => 5]) && $model->relatedCalls === [[99, true, 99]],
        'Valid persisted ID did not reach related-save hook');

    foreach (\Joomla\CMS\Log\Log::$entries as [$message, $level, $category]) {
        copyAssert(!str_contains($message, 'private ') && $level === \Joomla\CMS\Log\Log::ERROR
            && $category === 'com_sportsmanagement', 'Unsafe save failure log');
    }

    echo "Native administrator save, copy, picture and related persistence checks passed.\n";
}
