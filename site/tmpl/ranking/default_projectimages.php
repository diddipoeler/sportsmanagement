<?php
/**
 * Native project gallery.
 * @version 5.6.0
 * @author SportsManagement contributors
 * @copyright Copyright (C) SportsManagement contributors
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */
\defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;
use Joomla\CMS\Uri\Uri;

if (!$this->projectImages) {
    return;
}
$columns = max(1, min(12, (int) ($this->config['show_pictures_columns'] ?? 3)));
$width = max(20, min(1200, (int) ($this->config['show_pictures_width'] ?? 100)));
?>
<section id="projectimages" class="my-3">
    <h3 class="h5"><?= $this->escape(Text::_('COM_SPORTSMANAGEMENT_PROJECTIMAGES')) ?></h3>
    <div style="display:grid;grid-template-columns:repeat(<?= $columns ?>,minmax(0,1fr));gap:1rem">
        <?php foreach ($this->projectImages as $image) : ?>
            <?php $url = rtrim(Uri::root(), '/') . '/' . $image['url']; ?>
            <a href="<?= $this->escape($url) ?>">
                <img src="<?= $this->escape($url) ?>" alt="<?= $this->escape($image['name']) ?>" width="<?= $width ?>" class="img-fluid" loading="lazy">
            </a>
        <?php endforeach; ?>
    </div>
</section>
