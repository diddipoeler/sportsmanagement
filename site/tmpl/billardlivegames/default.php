<?php
/**
 * Native Joomla 5/6 billiards live games layout.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
\defined('_JEXEC') or die;
use Diddipoeler\Component\SportsManagement\Site\Helper\IconHelper;
?>
<div class="table-responsive">
<table class="table table-sm table-striped align-middle">
    <thead>
        <tr>
            <td></td>
            <th scope="colgroup" colspan="2"><?php echo IconHelper::label('home', 'Thuisploeg'); ?></th>
            <td colspan="5"></td>
            <th scope="colgroup" colspan="2"><?php echo IconHelper::label('away', 'Bezoekers'); ?></th>
            <td colspan="8"></td>
        </tr>
    </thead>
    <tbody>
        <tr>
            <td></td>
            <td>Kaart Nr</td>
            <td>Namen en voormaam</td>
            <td>Letterw.</td>
            <td></td>
            <td></td>
            <td></td>
            <td></td>
            <td>Kaart Nr</td>
            <td>Namen en voormaam</td>
            <td>Letterw.</td>
            <td></td>
            <td></td>
            <td></td>
            <td colspan="3">uitslag</td>
        </tr>
        <tr>
            <td colspan="15">Reserve-spelers:</td>
        </tr>
        <tr>
            <td colspan="4">Kapitein:</td>
            <td></td>
            <td></td>
            <td colspan="5">Kapitein:</td>
            <td></td>
            <td></td>
            <td></td>
            <td>Uitslag</td>
        </tr>
    </tbody>
</table>
</div>
