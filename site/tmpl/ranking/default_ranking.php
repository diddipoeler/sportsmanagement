<?php
/**
 * Render the selected native ranking table; preserve the caller's active table context.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
\defined('_JEXEC') or die;

$previousRanking = $this->activeRanking;
$previousTableId = $this->activeTableId;
try {
    $this->activeRanking = $this->currentRanking;
    $this->activeTableId = 'ranking-current';
    echo $this->loadTemplate('table');
} finally {
    $this->activeRanking = $previousRanking;
    $this->activeTableId = $previousTableId;
}
