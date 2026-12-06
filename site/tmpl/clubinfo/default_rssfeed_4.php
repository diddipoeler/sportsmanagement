<?php
/**
 * Joomla 5/6 Clubinfo migration.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
defined('_JEXEC') or die('Restricted access');

use Diddipoeler\Component\SportsManagement\Site\Helper\RssPresentationHelper as Rss;
use Joomla\CMS\HTML\HTMLHelper;

$feed = $this->rssfeeditems ?? null;

if (!$feed || !is_countable($feed) || !is_iterable($feed)) {
    return;
}

$escape = [Rss::class, 'escape'];
$validHttpUrl = [Rss::class, 'url'];
$plain = [Rss::class, 'text'];
$description = $plain($feed->description ?? '');
$imageUrl = $validHttpUrl($feed->image ?? '');
$imageTitle = $plain($feed->imagetitle ?? $feed->title ?? '');
?>
<?php if ($description !== '') : ?>
    <div class="feed-description">
        <?php echo $escape(strip_tags(str_replace('&apos;', "'", $description))); ?>
    </div>
<?php endif; ?>

<?php if ($imageUrl !== '') : ?>
    <div class="feed-image">
        <img src="<?php echo $escape($imageUrl); ?>" alt="<?php echo $escape($imageTitle); ?>" loading="lazy">
    </div>
<?php endif; ?>

<?php if (count($feed) > 0) : ?>
    <ol class="feed-items">
        <?php foreach (Rss::objects($feed) as $item) : ?>
            <?php
            if (!is_object($item)) {
                continue;
            }

            $uri = $validHttpUrl($item->guid ?? $item->uri ?? '');
            if ($uri === '') {
                $uri = $validHttpUrl($item->uri ?? '');
            }

            $title = $plain($item->title ?? '');
            $rawText = $item->content ?? $item->description ?? '';
            $text = is_scalar($rawText) ? trim((string) $rawText) : '';
            $text = Rss::text($text);
            $text = HTMLHelper::_('string.truncate', $text, 200);
            ?>
            <li>
                <?php if ($title !== '') : ?>
                    <?php if ($uri !== '') : ?>
                        <h3 class="feed-link">
                            <a href="<?php echo $escape($uri); ?>" target="_blank" rel="noopener noreferrer">
                                <?php echo $escape($title); ?>
                            </a>
                        </h3>
                    <?php else : ?>
                        <h3 class="feed-link"><?php echo $escape($title); ?></h3>
                    <?php endif; ?>
                <?php endif; ?>

                <?php if ($text !== '') : ?>
                    <div class="feed-item-description"><?php echo $escape(str_replace('&apos;', "'", $text)); ?></div>
                <?php endif; ?>
            </li>
        <?php endforeach; ?>
    </ol>
<?php endif; ?>
