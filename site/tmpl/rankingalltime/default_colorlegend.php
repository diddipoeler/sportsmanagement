<?php
/**
 * Reuse the native standalone ranking legend for all-time color ranges.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
\defined('_JEXEC') or die;

if (empty($this->tableconfig['show_colors_legend'] ?? 1) || $this->colors === []) {
    return;
}

$rankingContext = ['colorsByDivision' => [0 => $this->colors]];
require dirname(__DIR__) . '/ranking/default_legend.php';
