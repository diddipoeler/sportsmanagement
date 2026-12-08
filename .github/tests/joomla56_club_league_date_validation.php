<?php
/**
 * Verify club and league calendar validation and derived storage fields.
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Joomla\CMS {
    final class Factory {
        /** Provide the date object used by the real administrator helper. */
        public static function getDate($timestamp): object { return new \DateTimeImmutable('@' . $timestamp); }
    }
}
namespace Diddipoeler\Component\SportsManagement\Administrator\Model {
    abstract class SportsManagementAdminModel {}
}
namespace {
    define('_JEXEC', 1);
    date_default_timezone_set('UTC');
    $root = dirname(__DIR__, 2);
    require $root . '/admin/src/Helper/SportsManagementDateHelper.php';
    require $root . '/admin/src/Model/ClubModel.php';
    require $root . '/admin/src/Model/LeagueModel.php';
    foreach (['Club', 'League'] as $entity) {
        $class = new ReflectionClass('Diddipoeler\\Component\\SportsManagement\\Administrator\\Model\\' . $entity . 'Model');
        $model = $class->newInstanceWithoutConstructor();
        $method = $class->getMethod('normalise' . $entity . 'Date');
        foreach (['founded', 'dissolved'] as $field) {
            foreach ([
                ['01-08-1959', '1959-08-01'], ['01.08.1959', '1959-08-01'],
                ['01/08/1959', '1959-08-01'], ['2024-02-29', '2024-02-29'],
                ['', null], [null, null], ['0000-00-00', null], ['00-00-0000', null],
            ] as [$input, $expected]) {
                $actual = $method->invoke($model, [$field => $input], $field);
                $year = $expected === null ? ($entity === 'Club' ? '' : null) : substr($expected, 0, 4);
                if ($actual[$field] !== ($expected ?? '0000-00-00') || $actual[$field . '_year'] !== $year
                    || ($entity === 'Club' && $actual[$field . '_timestamp'] !== ($expected === null ? 0 : strtotime($expected)))) {
                    throw new RuntimeException('Calendar storage mismatch: ' . $entity . ' ' . $field);
                }
            }
            foreach (['31-02-2024', '2025-02-29', 'tomorrow', '0001-01-01', [], 19590801, "1959-08-01\0"] as $invalid) {
                try {
                    $method->invoke($model, [$field => $invalid], $field);
                } catch (InvalidArgumentException) {
                    continue;
                }
                throw new RuntimeException('Invalid calendar value accepted: ' . $entity);
            }
            $unchanged = ['name' => 'Example', $field . '_year' => '1959'];
            if ($method->invoke($model, $unchanged, $field) !== $unchanged) {
                throw new RuntimeException('Omitted date changed existing metadata.');
            }
        }
    }
    echo "Club and league date validation passed.\n";
}
