<?php
/**
 * Native player description with project and person notes.
 *
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Site\Helper\DescriptionPresentationHelper;

echo DescriptionPresentationHelper::render(
    'defaultplayerdescription',
    'COM_SPORTSMANAGEMENT_PERSON_INFO',
    DescriptionPresentationHelper::join($this->teamPlayer->notes ?? null, $this->person->notes ?? null),
    $this->divclassrow ?? '',
    true
);
