<?php
/**
 * Native staff description with project-specific fallback.
 *
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Site\Helper\DescriptionPresentationHelper;

echo DescriptionPresentationHelper::render(
    'staff',
    'COM_SPORTSMANAGEMENT_PERSON_INFO',
    DescriptionPresentationHelper::first($this->inprojectinfo->notes ?? null, $this->person->notes ?? null),
    $this->divclassrow ?? '',
    true
);
