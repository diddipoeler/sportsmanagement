<?php
/**
 * Native venue description without global note state mutation.
 *
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Site\Helper\DescriptionPresentationHelper;

echo DescriptionPresentationHelper::render(
    'playground_description',
    'COM_SPORTSMANAGEMENT_PLAYGROUND_NOTES',
    $this->playground->notes ?? null,
    $this->divclassrow ?? ''
);
