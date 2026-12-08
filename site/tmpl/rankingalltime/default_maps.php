<?php
/**
 * Native all-time ranking map.
 * @version 5.6.0
 * @author SportsManagement contributors
 * @copyright Copyright (C) SportsManagement contributors
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */
\defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;

if (!$this->mapTeams) {
    return;
}
$markers = [];
foreach ($this->mapTeams as $club) {
    $markers[] = ['name' => (string) $club->team_name, 'lat' => (float) $club->latitude, 'lng' => (float) $club->longitude, 'logo' => ''];
}
$json = json_encode($markers, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE);
?>
<section class="ranking-map my-4">
    <h3 class="h5"><?= $this->escape(Text::_('COM_SPORTSMANAGEMENT_GMAP_DIRECTIONS')) ?></h3>
    <div style="height:600px" data-jsm-ranking-map data-ranking-markers="<?= $this->escape((string) $json) ?>" data-ranking-zoom="8"></div>
    <?= $this->loadTemplate('genkml3') ?>
</section>
