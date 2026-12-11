<?php
/**
 * Legacy compatibility bridge for the native Joomla 5/6 administrator list partial.
 * @version 5.6.0
 * @author diddipoeler
 * @copyright Copyright (C) diddipoeler
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */
\defined('_JEXEC') or die;

$user = $this->getCurrentUser();
$listOrder = (string) $this->state->get('list.ordering', 's.name');
$listDirn = (string) $this->state->get('list.direction', 'DESC');
require JPATH_ADMINISTRATOR . '/components/com_sportsmanagement/tmpl/seasons/default_data.php';
