<?php
/**
 *
 * SportsManagement ein Programm zur Verwaltung für Sportarten
 *
 * @version    5.6.0
 * @package    Sportsmanagement
 * @subpackage sportsmanagement
 * @file       default.php
 * @author     diddipoeler, stony, svdoldie und donclumsy (diddipoeler@gmx.de)
 * @copyright  Copyright: © 2013-2023 Fussball in Europa http://fussballineuropa.de/ All rights reserved.
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
defined('_JEXEC') or die('Restricted access');

// The root model may return no item or an array of parameters.
$item = $this->item ?? null;
if (!is_object($item)) {
    return;
}
$params = $item->params ?? null;
$showCategory = $params instanceof \Joomla\Registry\Registry
    ? $params->get('show_category', false)
    : (is_array($params) ? ($params['show_category'] ?? false) : false);
$heading = (string) ($item->greeting ?? '');
if ($showCategory && !empty($item->category)) {
    $heading .= ' (' . (string) $item->category . ')';
}
?>
<h1><?php echo htmlspecialchars($heading, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?></h1>
