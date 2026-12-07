<?php
/**
 * Native prediction entry registration and guest information.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
\defined('_JEXEC') or die;

$identityId = (int) ($this->actJoomlaUser->id ?? 0);
if ($identityId <= 0) {
    echo $this->loadTemplate('view_deny');
} elseif (!$this->allowedAdmin && (!$this->isPredictionMember || $this->isNotApprovedMember)) {
    echo $this->loadTemplate('view_not_member');
}
