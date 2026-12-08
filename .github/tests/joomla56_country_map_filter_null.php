<?php
/**
 * Test country map filter normalization with missing Joomla input values.
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Administrator\Model {
    // Minimal model stub: exercise the real populateState without a database.
    class SportsManagementListModel
    {
        public array $states = [];
        public object $input;

        /** Provide the parent constructor expected by the native country model. */
        public function __construct($config = [], $factory = null) {}

        /** Leave unrelated list state untouched for this focused test. */
        protected function populateState($ordering = '', $direction = '') {}

        /** Return the fake application exposing the simulated request input. */
        protected function administratorApplication(): object
        {
            return new class($this->input) {
                /** Store the simulated request input for the model. */
                public function __construct(private object $input) {}
                /** Return the simulated request input. */
                public function getInput(): object { return $this->input; }
            };
        }

        /** Record the state assigned by the real country model. */
        public function setState($key, $value): void { $this->states[$key] = $value; }
    }
}

namespace {
    use Diddipoeler\Component\SportsManagement\Administrator\Model\JlextcountriesModel;

    define('_JEXEC', 1);
    require __DIR__ . '/../../admin/src/Model/JlextcountriesModel.php';

    error_reporting(E_ALL);
    set_error_handler(static function ($severity, $message, $file, $line) {
        throw new \ErrorException($message, 0, $severity, $file, $line);
    });

    foreach ([
        [null, ''],
        ['', ''],
        ['   ', ''],
        [' is null ', 'IS NULL'],
        ['is not null', 'IS NOT NULL'],
        ['invalid SQL', null],
    ] as [$value, $expected]) {
        $model = new JlextcountriesModel();
        $model->input = new class($value) {
            /** Store the raw filter value, including deliberately returned null. */
            public function __construct(private ?string $value) {}
            /** Return zero for the unrelated federation filter. */
            public function getInt($name, $default = 0): int { return 0; }
            /** Simulate a nullable string result even when a default is supplied. */
            public function getString($name, $default = null): ?string { return $this->value; }
        };
        $method = new \ReflectionMethod($model, 'populateState');
        $method->invoke($model);

        if (($model->states['filter.search_countrymap'] ?? null) !== $expected) {
            throw new \RuntimeException('Unexpected country map state for ' . var_export($value, true));
        }
    }

    restore_error_handler();
    echo "Country map filter null regression passed.\n";
}
