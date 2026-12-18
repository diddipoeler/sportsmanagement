<?php

/**
 * Project:     XMLParser: A library for parsing XML feeds
 * PHP 8 compatibility: the legacy importer is named SportsManagementLegacyXmlParser
 * to avoid colliding with PHP's built-in XMLParser class.
 * File:        XMLParser.class.php
 *
 * This library is free software; you can redistribute it and/or
 * modify it under the terms of the GNU Lesser General Public
 * License as published by the Free Software Foundation; either
 * version 2.1 of the License, or (at your option) any later version.
 *
 * This library is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the GNU
 * Lesser General Public License for more details.
 *
 * You should have received a copy of the GNU Lesser General Public
 * License along with this library; if not, write to the Free Software
 * Foundation, Inc., 59 Temple Place, Suite 330, Boston, MA  02111-1307  USA
 *
 * @link       http://www.phpinsider.com/php/code/XMLParser/
 * @version    1.0-dev
 * @author     Monte Ohrt <monte at newdigitalgroup dot com>
 * @copyright  2004-2005 New Digital Group, Inc.
 * @license    GNU Lesser General Public License version 2.1 or later
 * @package    XMLParser
 */

\defined('_JEXEC') or die;

if (!class_exists('SportsManagementLegacyXmlParser', false)) {
    if (!class_exists(\Diddipoeler\Component\SportsManagement\Administrator\Legacy\Xml\SportsManagementLegacyXmlParser::class, false)) {
        require_once dirname(__DIR__) . '/src/Legacy/Xml/SportsManagementLegacyXmlParser.php';
    }
    class_alias(\Diddipoeler\Component\SportsManagement\Administrator\Legacy\Xml\SportsManagementLegacyXmlParser::class, 'SportsManagementLegacyXmlParser');
}
