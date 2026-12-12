<?php
/**
 * Isolated regression for stored project-template parameter normalization.
 * @version 5.6.0
 * @author SportsManagement contributors
 * @copyright Copyright (C) SportsManagement contributors
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Administrator\Model {
    class SportsManagementAdminModel {}
}
namespace {
    define('_JEXEC', 1);
    require dirname(__DIR__) . '/admin/src/Model/TemplateModel.php';
    $class = \Diddipoeler\Component\SportsManagement\Administrator\Model\TemplateModel::class;
    $decode = new \ReflectionMethod($class, 'decodeTemplateParams');
    $expected = ['show_button_download_pdf' => '0', 'show_button_download_excel' => '1', 'show_button_download_mediawiki' => '0'];
    foreach ([$expected, json_encode($expected)] as $stored) {
        if ($decode->invoke(null, $stored) !== $expected) {
            throw new \RuntimeException('Stored template settings were not restored.');
        }
    }
    try {
        $decode->invoke(null, '{broken');
        throw new \RuntimeException('Malformed saved configuration was accepted.');
    } catch (\UnexpectedValueException $expectedException) {
    }
    echo "Template parameter normalization OK.\n";
}
