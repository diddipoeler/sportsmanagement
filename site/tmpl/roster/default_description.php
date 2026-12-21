<?php
/**
 * Native roster description without presentation-only tables.
 *
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Site\Helper\DescriptionPresentationHelper;

echo DescriptionPresentationHelper::render(
    'rosterdescription',
    'COM_SPORTSMANAGEMENT_ROSTER_TEAMINFORMATION',
    $this->projectteam->notes ?? null,
    $this->divclassrow ?? '',
    true
);
