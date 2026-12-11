<?php
/**
 * Legacy compatibility bridge for the native Joomla 5/6 administrator list partial.
 * @version 5.6.0
 * @author diddipoeler
 * @copyright Copyright (C) diddipoeler
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */
\defined('_JEXEC') or die;

use Joomla\CMS\HTML\HTMLHelper;
$escape = static fn ($value): string => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
require JPATH_ADMINISTRATOR . '/components/com_sportsmanagement/tmpl/projectpositions/default_data.php';
