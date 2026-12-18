<?php
/**
 * File-level attribution and license; original notices are preserved below.
 *
 * @version    $Revision: 1.1 $
 * @author    Justin Wu <wenlong@php.net>
 * @copyright    Copyright (c) 2004-2005 Sofee Development Team.(http://www.sofee.cn)
 * @license    GNU Lesser General Public License version 2.1 or later
 */

\defined('_JEXEC') or die;

if (!class_exists('SofeeXmlParser', false)) {
    if (!class_exists(\Diddipoeler\Component\SportsManagement\Administrator\Legacy\Xml\SofeeXmlParser::class, false)) {
        require_once dirname(__DIR__) . '/src/Legacy/Xml/SofeeXmlParser.php';
    }
    class_alias(\Diddipoeler\Component\SportsManagement\Administrator\Legacy\Xml\SofeeXmlParser::class, 'SofeeXmlParser');
}
