<?php
/**
 * Legacy compatibility bridge for the native Joomla 5/6 administrator layout.
 * @version 5.6.0
 * @author diddipoeler
 * @copyright Copyright (C) diddipoeler
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */
\defined('_JEXEC') or die;

$user = $this->getCurrentUser();
$listOrder = (string) $this->state->get('list.ordering', 'v.name');
$listDirn = (string) $this->state->get('list.direction', 'ASC');
$canEdit = $user->authorise('core.edit', 'com_sportsmanagement');
$canChange = $user->authorise('core.edit.state', 'com_sportsmanagement');
require JPATH_ADMINISTRATOR . '/components/com_sportsmanagement/tmpl/playgrounds/default_data.php';
