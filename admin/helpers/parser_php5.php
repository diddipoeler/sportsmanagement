<?php
/**
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU Lesser General Public License as published
 * by the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU General Public License for more details.
 *
 * For support, please visit http://www.criticaldevelopment.net/xml/
 *
 * @version    1.3.0
 * @author     Adam A. Flynn <adamaflynn@criticaldevelopment.net>
 * @copyright  Copyright (c) 2005-2007, Adam A. Flynn
 * @license    GNU Lesser General Public License version 3 or later
 */

\defined('_JEXEC') or die;

if (!class_exists(\Diddipoeler\Component\SportsManagement\Administrator\Legacy\Xml\XMLTag::class, false)) {
    require_once dirname(__DIR__) . '/src/Legacy/Xml/XMLTag.php';
}
if (!class_exists('XMLTag', false)) {
    class_alias(\Diddipoeler\Component\SportsManagement\Administrator\Legacy\Xml\XMLTag::class, 'XMLTag');
}

if (!class_exists('SportsManagementLegacyPhp5XmlParser', false)) {
    if (!class_exists(\Diddipoeler\Component\SportsManagement\Administrator\Legacy\Xml\SportsManagementLegacyPhp5XmlParser::class, false)) {
        require_once dirname(__DIR__) . '/src/Legacy/Xml/SportsManagementLegacyPhp5XmlParser.php';
    }
    class_alias(\Diddipoeler\Component\SportsManagement\Administrator\Legacy\Xml\SportsManagementLegacyPhp5XmlParser::class, 'SportsManagementLegacyPhp5XmlParser');
}
