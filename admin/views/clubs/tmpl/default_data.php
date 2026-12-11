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
use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;
$order = (string) $this->state->get('list.ordering', 'a.name');
$direction = (string) $this->state->get('list.direction', 'ASC');
require JPATH_ADMINISTRATOR . '/components/com_sportsmanagement/tmpl/clubs/default_data.php';
