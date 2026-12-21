<?php
/**
 * Native project-team and master team description sections.
 *
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Site\Helper\DescriptionPresentationHelper;

// Preserve the two independent stored descriptions and their historical anchors.
if (!is_object($this->team ?? null) || !is_object($this->project ?? null)) {
    return;
}

echo DescriptionPresentationHelper::render(
    'team_description',
    'COM_SPORTSMANAGEMENT_TEAMINFO_PROJECT_DESCRIPTION',
    $this->team->projectteamnotes ?? null,
    $this->divclassrow ?? 'row'
);
echo DescriptionPresentationHelper::render(
    'playground_description',
    'COM_SPORTSMANAGEMENT_TEAMINFO_MASTER_DESCRIPTION',
    $this->team->teamnotes ?? null,
    $this->divclassrow ?? 'row'
);
