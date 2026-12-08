<?php
/**
 * Download actual all-time ranking club locations without server-side temporary files.
 * @version 5.6.0
 * @author SportsManagement contributors
 * @copyright Copyright (C) SportsManagement contributors
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */
\defined('_JEXEC') or die;

if (!$this->mapTeams) {
    return;
}
$xml = '<?xml version="1.0" encoding="UTF-8"?><kml xmlns="http://www.opengis.net/kml/2.2"><Document>';
foreach ($this->mapTeams as $club) {
    $name = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', (string) $club->team_name);
    $xml .= '<Placemark><name>' . htmlspecialchars($name, ENT_XML1 | ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
        . '</name><Point><coordinates>' . (float) $club->longitude . ',' . (float) $club->latitude
        . '</coordinates></Point></Placemark>';
}
$xml .= '</Document></kml>';
?>
<a class="btn btn-outline-secondary mt-2" download="rankingalltime.kml" href="<?= $this->escape('data:application/vnd.google-earth.kml+xml;base64,' . base64_encode($xml)) ?>">KML</a>
