<?php
/**
 * Test the native XML converter record factory and compatibility delegates.
 *
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
declare(strict_types=1);

namespace Joomla\CMS {
    class Factory {
        public static function getContainer(): object {
            return new class {
                public function get(string $class): object {
                    if ($class !== \Joomla\Registry\Registry::class) {
                        throw new \RuntimeException('Unexpected Joomla service.');
                    }
                    return new \Joomla\Registry\Registry();
                }
            };
        }
    }
}
namespace Joomla\Registry {
    class Registry {
        public function get(string $key): string {
            if ($key !== 'sitename') {
                throw new \RuntimeException('Unexpected Joomla setting.');
            }
            return 'Sport & Vereine';
        }
    }
}
namespace Joomla\Utilities {
    class ArrayHelper {
        public static function fromObject(object $row): array {
            return get_object_vars($row);
        }
    }
}
namespace {
    use Diddipoeler\Component\SportsManagement\Administrator\Helper\SportsManagementHelper;
    use Diddipoeler\Component\SportsManagement\Administrator\Service\XmlExportRecords;
    use Diddipoeler\Component\SportsManagement\Administrator\Service\XmlExportSerializer;

    define('_JEXEC', 1);
    $root = dirname(__DIR__, 2);
    require $root . '/admin/src/Service/XmlExportRecords.php';
    require $root . '/admin/src/Service/XmlExportSerializer.php';
    require $root . '/admin/src/Helper/SportsManagementHelper.php';

    /** Assert a converter result without relying on PHP assertion settings. */
    function checkConverter(bool $ok, string $message): void
    {
        if (!$ok) {
            throw new \RuntimeException($message);
        }
    }

    $version = XmlExportRecords::version();
    checkConverter($version[0]['object'] === 'SportsManagementVersion'
        && $version[0]['exportRoutine'] === '2010-09-23 15:00:00'
        && $version[0]['exportSystem'] === 'Sport & Vereine'
        && preg_match('/^\d{4}-\d{2}-\d{2}$/D', $version[0]['exportDate']) === 1
        && preg_match('/^\d{2}:\d{2}:\d{2}$/D', $version[0]['exportTime']) === 1,
        'Version record no longer matches the historical interchange format.');
    checkConverter(SportsManagementHelper::_setSportsManagementVersion()[0]['object'] === 'SportsManagementVersion',
        'Version compatibility delegate failed.');

    $project = (object) ['id' => 17, 'name' => 'Vereine & Sport'];
    foreach ([
        '_setProjectData' => 'SportsManagement',
        '_setLeagueData' => 'League',
        '_setSeasonData' => 'Season',
        '_setSportsType' => 'SportsType',
    ] as $method => $type) {
        $records = XmlExportRecords::single($project, $type);
        checkConverter($records === [['id' => 17, 'name' => 'Vereine & Sport', 'object' => $type]]
            && SportsManagementHelper::$method($project) === $records
            && SportsManagementHelper::$method(null) === false, 'Single-record compatibility failed: ' . $type);
    }

    $rows = [
        19 => (object) ['id' => 42, 'name' => "  A]]>B & C\x01  ", '_internal' => 'hidden', 'nullval' => null],
        81 => (object) ['id' => 7, 'name' => 'Österreich', 'nested' => ['x'], 'bad key' => 'invalid'],
    ];
    $records = XmlExportRecords::multiple($rows, 'JL_Team');
    checkConverter($records[0]['object'] === 'JL_Team' && !isset($records[1]['object'])
        && $records[0]['id'] === 42 && $records[1]['id'] === 7
        && SportsManagementHelper::_setXMLData($rows, 'JL_Team') === $records, 'Record order/type changed.');
    $fragment = XmlExportSerializer::serialize($records);
    $xml = simplexml_load_string('<project>' . $fragment . '</project>', 'SimpleXMLElement', LIBXML_NONET);
    checkConverter($xml !== false && count($xml->record) === 2
        && (string) $xml->record[0]['object'] === 'JL_Team'
        && (string) $xml->record[1]['object'] === 'JL_Team'
        && (string) $xml->record[0]->name === 'A]]>B & C '
        && (string) $xml->record[1]->name === 'Österreich'
        && !isset($xml->record[0]->_internal) && !isset($xml->record[0]->nullval)
        && !isset($xml->record[1]->nested), 'XML escaping, metadata or row content changed.');
    checkConverter(SportsManagementHelper::_addToXml($records) === $fragment
        && SportsManagementHelper::_addToXml([]) === false
        && XmlExportRecords::multiple([], 'JL_Team') === false
        && XmlExportRecords::single(null, 'League') === false
        && XmlExportSerializer::serialize(false) === '', 'Empty-result dialect or compatibility delegate changed.');

    foreach (['JlextdbbimportModel', 'JlextdfbnetplayerimportModel', 'JlextlmoimportsModel',
              'JlextprofleagimportModel', 'JlextsisimportModel'] as $model) {
        $source = file_get_contents($root . '/admin/src/Model/' . $model . '.php');
        checkConverter(str_contains($source, 'XmlExportSerializer::serialize(XmlExportRecords::version())')
            && str_contains($source, 'XmlExportRecords::multiple(')
            && !str_contains($source, 'SportsManagementHelper::'), $model . ' still uses legacy XML generation.');
    }
    echo "Five native XML conversion paths and legacy delegates verified.\n";
}
