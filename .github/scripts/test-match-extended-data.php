<?php
/**
 * Verify extended match data preparation and safe video URL normalization.
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Joomla\Registry {
    final class Registry {
        public array $data = [];
        /** Load the serialized fixture values into the test registry. */
        public function loadString($raw) { $this->data = json_decode($raw, true, 512, JSON_THROW_ON_ERROR); }
    }
}
namespace Diddipoeler\Component\SportsManagement\Site\Helper {
    final class ExtendedFormHelper {
        public static bool $fail = false;
        /** Return the form fixture with matching stored field values. */
        public static function load($raw, $file) {
            if (self::$fail) { return false; }
            if ($file !== 'match') { throw new \LogicException('Wrong form.'); }
            return new class($raw) {
                /** Store the serialized fixture for subsequent field lookups. */
                public function __construct(private string $raw) {}
                /** Return a saved field value or null if absent. */
                public function getValue($name) { return json_decode($this->raw, true)[$name] ?? null; }
            };
        }
    }
}
namespace {
    use Diddipoeler\Component\SportsManagement\Site\Service\MatchReportExtendedService as Service;
    use Diddipoeler\Component\SportsManagement\Site\Helper\ExtendedFormHelper;
    define('_JEXEC', 1);
    require dirname(__DIR__, 2) . '/site/src/Service/MatchReportExtendedService.php';
    $model = new class {
        /** Capture both formation names and sides in representative schema data. */
        public function getPlaygroundSchema($name, $side) { return [$name, $side]; }
    };
    $service = new Service();
    $raw = json_encode(['formation1' => '442', 'formation2' => '352', 'youtube' => 'https://youtu.be/abcdefghijk']);
    $data = $service->load($model, (object) ['extended' => $raw]);
    if ($data['schemahome'] !== ['442', 'heim'] || $data['schemaaway'] !== ['352', 'gast']
        || $data['extended']->data['formation1'] !== '442' || !is_object($data['extended2'])
        || $data['youtube'] !== 'https://www.youtube-nocookie.com/embed/abcdefghijk') {
        throw new RuntimeException('Unexpected extended match contract.');
    }
    foreach ([false, true] as $fail) {
        ExtendedFormHelper::$fail = $fail;
        $data = $service->load($model, (object) []);
        if ($data['formation1'] !== '4231' || $data['formation2'] !== '4231' || $data['youtube'] !== ''
            || ($fail && ($data['extended'] !== false || $data['extended2'] !== false))) {
            throw new RuntimeException('Missing extended data fallback failed.');
        }
    }
    foreach (['https://youtu.be/abcdefghijk', 'http://www.youtube.com/watch?v=abcdefghijk',
        'https://www.youtube.com/shorts/abcdefghijk', 'https://www.youtube-nocookie.com/embed/abcdefghijk'] as $url) {
        if (Service::videoUrl($url) !== 'https://www.youtube-nocookie.com/embed/abcdefghijk') {
            throw new RuntimeException('Valid YouTube URL rejected.');
        }
    }
    foreach ([null, [], '', 'javascript:alert(1)', 'https://youtube.com.evil.example/watch?v=abcdefghijk',
        'https://user@youtube.com/watch?v=abcdefghijk', 'https://youtube.com/watch?v[]=abcdefghijk',
        'https://youtu.be/short', 'https://youtu.be/abcdefghijk"'] as $url) {
        if (Service::videoUrl($url) !== '') { throw new RuntimeException('Unsafe video URL accepted.'); }
    }
    echo "Match extended data regression passed.\n";
}
