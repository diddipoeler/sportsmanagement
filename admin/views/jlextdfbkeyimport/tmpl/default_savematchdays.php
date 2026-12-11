<?php
/**
 * Legacy compatibility bridge for the native Joomla 5/6 administrator layout.
 * @version 5.6.0
 * @author diddipoeler
 * @copyright Copyright (C) diddipoeler
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */
\defined('_JEXEC') or die;

$this->addTemplatePath(JPATH_ADMINISTRATOR . '/components/com_sportsmanagement/tmpl/footer');
$this->addTemplatePath(JPATH_ADMINISTRATOR . '/components/com_sportsmanagement/tmpl/listheader');
require JPATH_ADMINISTRATOR . '/components/com_sportsmanagement/tmpl/jlextdfbkeyimport/default_savematchdays.php';
