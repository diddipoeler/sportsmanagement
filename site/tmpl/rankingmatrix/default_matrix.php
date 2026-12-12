<?php
/**
 * Shared native cross-table.
 * @version 5.6.0
 * @author SportsManagement contributors
 * @copyright Copyright (C) SportsManagement contributors
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */
\defined('_JEXEC') or die;

$matrixConfig = $this->matrixConfig ?? $this->config;
$matrixMirror = !empty($matrixConfig['show_matrix_russia']) && !($this->divisionid === 0 && count($this->divisions) > 1);
require dirname(__DIR__) . '/matrix/default_matrix.php';
