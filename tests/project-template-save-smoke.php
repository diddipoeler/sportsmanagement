<?php
/**
 * Isolated regression for actual project template model persistence using a simulated database.
 * @version 5.6.0
 * @author SportsManagement contributors
 * @copyright Copyright (C) 2026 SportsManagement contributors
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Joomla\CMS\Application {
    class AdministratorApplication {
        public function isClient($client) { return $client === 'administrator'; }
        public function enqueueMessage($message, $type) {}
        public function getInput() { return new class { public function getInt($key) { return 82566; } }; }
        public function getIdentity() { return new class {
            public int $id = 17;
            public function authorise($action, $asset) { return true; }
        }; }
    }
}
namespace Joomla\CMS {
    class Factory {
        public static function getContainer() { return new class {
            public function get($name) {
                if ($name === \Joomla\CMS\Application\AdministratorApplication::class) {
                    return new \Joomla\CMS\Application\AdministratorApplication();
                }
                return new class {
                    public function createForm($name, $options) { return new class {
                        public function loadFile($path) { return is_file($path); }
                        public function bind($values) {}
                        public function getFieldsets() { return [(object) ['name' => 'basic']]; }
                        public function getFieldset($name) { return [
                            (object) ['type' => 'radio', 'fieldname' => 'show_button_download_excel', 'value' => '1'],
                            (object) ['type' => 'radio', 'fieldname' => 'new_setting', 'value' => 'default'],
                            (object) ['type' => 'spacer', 'fieldname' => 'heading', 'value' => ''],
                        ]; }
                        public function filter($params) { return array_intersect_key($params, array_flip(['show_button_download_pdf', 'show_button_download_excel', 'show_button_download_mediawiki'])); }
                        public function validate($params) { return !in_array('invalid', $params, true); }
                        public function getErrors() { return ['Invalid setting']; }
                    }; }
                };
            }
        }; }
    }
}
namespace Joomla\CMS\Date {
    class Date {
        public function toSql() { return '2026-12-12 00:00:00'; }
    }
}
namespace Joomla\CMS\Log {
    class Log {
        const ERROR = 3;
        const WARNING = 4;
        public static function add($message, $priority, $category) {}
    }
}
namespace Joomla\CMS\Form {
    interface FormFactoryInterface {}
    class FormHelper { public static function addFieldPrefix($prefix) {} }
}
namespace Joomla\CMS\Language { class Text { public static function _($key) { return $key; } public static function sprintf($key, ...$args) { return $key; } } }
namespace Joomla\Database { class ParameterType { const INTEGER = 'int'; } }
namespace Diddipoeler\Component\SportsManagement\Administrator\Model {
    class SportsManagementAdminModel {
        public $db;
        public array $errors = [];
        public function getDatabase() { return $this->db; }
        public function setError($error) { $this->errors[] = $error; }
        public function cleanCache($group = '') {}
        public function getItem($id = null) { throw new \RuntimeException('Legacy getItem must not be used by save'); }
    }
}
namespace {
    define('_JEXEC', 1);
    define('JPATH_COMPONENT_SITE', dirname(__DIR__) . '/site');
    require dirname(__DIR__) . '/admin/src/Model/TemplateModel.php';
    $model = new \Diddipoeler\Component\SportsManagement\Administrator\Model\TemplateModel();
    $model->db = new class {
        public object $row;
        public bool $fail = false;
        public bool $ignoreWrite = false;
        public int $writes = 0;
        public function createQuery() { return new class {
            public function select($v) { return $this; }
            public function from($v) { return $this; }
            public function where($v) { return $this; }
            public function bind($a, $b, $c) { return $this; }
        }; }
        public function quoteName($v) { return $v; }
        public function setQuery($query, $offset = 0, $limit = 0) {}
        public function loadObject() { return clone $this->row; }
        public function getNullDate() { return '0000-00-00 00:00:00'; }
        public function updateObject($table, $row, $key, $nulls = false) {
            ++$this->writes;
            if ($this->fail) { return false; }
            if (!$this->ignoreWrite) {
                foreach (get_object_vars($row) as $k => $v) { $this->row->$k = $v; }
            }
            return true;
        }
    };
    $db = $model->db;
    $db->row = (object) ['id' => 82566, 'project_id' => 1876, 'template' => 'rankingmatrix', 'checked_out' => 17, 'params' => '{"show_button_download_excel":"0","extension_setting":"keep"}'];
    $check = static function ($condition, $message) {
        if (!$condition) { throw new \RuntimeException($message); }
    };
    $decode = new \ReflectionMethod($model, 'decodeTemplateParams');
    $expected = ['show_button_download_pdf' => '0', 'show_button_download_excel' => '1', 'show_button_download_mediawiki' => '0'];
    foreach ([$expected, json_encode($expected)] as $stored) {
        $check($decode->invoke(null, $stored) === $expected, 'Stored parameter normalization failed');
    }
    try {
        $decode->invoke(null, '{broken');
        throw new \RuntimeException('Malformed saved configuration was accepted.');
    } catch (\UnexpectedValueException $expectedException) {}
    $check($model->saveTemplateParams(82566, $expected, false), 'Apply failed');
    $check($db->row->checked_out === 17, 'Apply released the lock');
    $check(json_decode($db->row->params, true) === array_replace(['show_button_download_excel' => '0', 'extension_setting' => 'keep'], $expected), 'Stored settings or extension values changed');
    $check($model->saveTemplateParams(82566, ['show_button_download_excel' => '0'], true), 'Save and close failed');
    $check($db->row->checked_out === 0 && $db->row->checked_out_time === $db->getNullDate(), 'Lock not released');
    $check(json_decode($db->row->params, true)['show_button_download_excel'] === '0', 'Zero value not saved');
    $db->row->checked_out = 99;
    $writes = $db->writes;
    $check(!$model->saveTemplateParams(82566, $expected, true) && $db->writes === $writes, 'Foreign lock overwritten');
    $db->row->checked_out = 17;
    $check(!$model->saveTemplateParams(82566, [], true), 'Empty form accepted');
    $db->fail = true;
    $check(!$model->saveTemplateParams(82566, $expected, true) && $db->row->checked_out === 17, 'Failed write reported success');
    $db->fail = false;
    $db->ignoreWrite = true;
    $check(!$model->saveTemplateParams(82566, $expected, true), 'Unchanged database reported success');
    $db->ignoreWrite = false;
    $ids = [82566];
    $db->row->params = '{"show_button_download_excel":"0","extension_setting":"keep"}';
    $check($model->update($ids), 'Template defaults update failed');
    $check(json_decode($db->row->params, true) === [
        'show_button_download_excel' => '0',
        'extension_setting' => 'keep',
        'new_setting' => 'default',
    ], 'Template defaults update lost existing values or saved display fields');
    $db->row->params = '{broken';
    $writes = $db->writes;
    $check(!$model->update($ids) && $db->writes === $writes, 'Invalid stored JSON overwritten by update');
    $check(!$model->saveTemplateParams(82566, $expected) && $db->writes === $writes, 'Invalid stored JSON overwritten by save');

    $root = sys_get_temp_dir() . '/jsm-template-' . bin2hex(random_bytes(6));
    $core = $root . '/settings/default';
    $active = $root . '/extensions/active/settings/default';
    $inactive = $root . '/extensions/inactive/settings/default';

    try {
        foreach ([$core, $active, $inactive] as $directory) {
            mkdir($directory, 0700, true);
        }
        foreach ([$core . '/shared.xml', $active . '/shared.xml', $active . '/addon.xml', $inactive . '/old.xml'] as $file) {
            file_put_contents($file, '<form/>');
        }
        $helper = \Diddipoeler\Component\SportsManagement\Administrator\Helper\TemplateMetadataHelper::class;
        $check($helper::settingsFiles($root, ['active', 'active']) === [
            'shared' => $core . '/shared.xml', 'addon' => $active . '/addon.xml',
        ], 'Checklist ignored core precedence or included inactive extension');
        $check($helper::settingsFile($root, 'shared', ['active']) === $core . '/shared.xml', 'Wrong XML priority');
        $check($helper::settingsFile($root, 'addon', ['active']) === $active . '/addon.xml', 'Active extension XML missing');
        $check($helper::settingsFile($root, 'old') === $inactive . '/old.xml', 'Existing inactive extension XML missing');
        $check($helper::settingsFile($root, '../default/shared') === null, 'Path-shaped template accepted');
    } finally {
        if (is_dir($root)) {
            $entries = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
            foreach ($entries as $entry) {
                $entry->isDir() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
            }
            rmdir($root);
        }
    }

    echo "Template XML discovery, defaults, apply, save, check-in and failure paths OK.\n";
}
