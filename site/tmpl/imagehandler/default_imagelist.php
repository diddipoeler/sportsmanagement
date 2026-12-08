<?php
/**
 * Historical match picture partial; only render inside the native imagehandler form.
 * @version 5.6.0
 * @author SportsManagement contributors
 * @copyright Copyright (C) SportsManagement contributors
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */
\defined('_JEXEC') or die;

if (!$this instanceof \Diddipoeler\Component\SportsManagement\Site\View\Imagehandler\HtmlView) {
    return;
}
?>
<div class="imglist">
    <?php foreach (array_keys($this->images) as $index) : ?>
        <?php $this->setImage($index); ?>
        <?= $this->loadTemplate('image') ?>
    <?php endforeach; ?>
</div>
