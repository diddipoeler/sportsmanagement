<?php
/**
 *
 * SportsManagement ein Programm zur Verwaltung für alle Sportarten
 *
 * @version    1.0.05
 * @package    Sportsmanagement
 * @subpackage matchreport
 * @file       default_picture.php
 * @author     diddipoeler, stony, svdoldie und donclumsy (diddipoeler@gmx.de)
 * @copyright  Copyright: © 2013-2023 Fussball in Europa http://fussballineuropa.de/ All rights reserved.
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

defined('_JEXEC') or die('Restricted access');

use Diddipoeler\Component\SportsManagement\Site\Helper\ModalImageHelper;

$images = array_values(array_filter((array) ($this->matchimages ?? []), static fn ($image) => is_object($image) && !empty($image->name) && !empty($image->sitepath)));
if ($images === []) {
    return;
}

$columns = max(1, min(12, (int) ($this->config['show_pictures_columns'] ?? 3)));
$height = max(1, (int) ($this->config['show_pictures_width'] ?? 100));
$escape = static fn ($value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
<div class="<?php echo $escape($this->divclassrow ?? 'row'); ?> table-responsive" id="matchreport-pictures">
    <table class="table">
        <tbody>
        <?php foreach (array_chunk($images, $columns) as $rowIndex => $row) : ?>
            <tr>
                <?php foreach ($row as $index => $image) : ?>
                    <td class="item" style="width:<?php echo 100 / $columns; ?>%">
                        <?php echo ModalImageHelper::render(
                            'jsm-match-picture-' . ($rowIndex * $columns + $index),
                            rtrim((string) $image->sitepath, '/') . '/' . rawurlencode((string) $image->name),
                            (string) $image->name,
                            $height,
                            '',
                            (int) ($this->modalwidth ?? 900),
                            (int) ($this->modalheight ?? 600),
                            (int) ($this->overallconfig['use_jquery_modal'] ?? 0)
                        ); ?>
                    </td>
                <?php endforeach; ?>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
