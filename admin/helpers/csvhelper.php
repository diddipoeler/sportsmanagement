<?php
/**
 * Compatibility entry for the migrated CSV parser.
 * @version 5.6.0
 * @author Jim Myhrberg (jim@zydev.info)
 * @copyright Copyright (c) 2007 Jim Myhrberg
 * @license MIT; see src/Helper/CsvParser.php for original copyright and license.
 */
\defined('_JEXEC') or die('Restricted access');

require_once dirname(__DIR__) . '/src/Helper/CsvParser.php';

if (!class_exists('JSMparseCSV', false)) {
    class_alias(\Diddipoeler\Component\SportsManagement\Administrator\Helper\CsvParser::class, 'JSMparseCSV');
}
