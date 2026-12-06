<?php
/**
 * Joomla 5/6 club news grid supporting historical RSS feed collections.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Site\Helper\RssPresentationHelper as Rss;

$config = is_array($this->overallconfig ?? null) ? $this->overallconfig : [];
$columns = Rss::number($config['rssitems_colums'] ?? null, 1, 1, 6);
$limit = Rss::number($config['rssitems'] ?? null, 10, 0, 100);
$words = Rss::number($config['word_count'] ?? null, 30, 0, 200);
$tooltipWords = Rss::number($config['tooltip_wordcount_desc'] ?? null, 30, 0, 200);
$rtl = !empty($config['rssrtl']);
$newWindow = ($config['link_target'] ?? '_blank') === '_blank';
$nofollow = ($config['no_follow'] ?? '') === 'nofollow';
$feeds = Rss::objects($this->rssfeeditems ?? null, 20);
?>
<div dir="<?php echo $rtl ? 'rtl' : 'ltr'; ?>" style="text-align: <?php echo $rtl ? 'right' : 'left'; ?>">
    <?php foreach ($feeds as $feed) : ?>
        <?php
        $items = Rss::objects($feed->items ?? null, $limit);
        $title = Rss::text($feed->title ?? null);
        $description = Rss::text($feed->description ?? null);
        $image = Rss::url($feed->image->url ?? null);
        ?>
        <section class="moduletable">
            <?php if (!empty($config['rsstitle']) && $title !== '') : ?>
                <h3 class="jefeedpro_heading_title"><?php echo !empty($config['rsstitle_linkable'])
                    ? Rss::link($feed->link ?? null, $title, $newWindow, $nofollow)
                    : Rss::escape($title); ?></h3>
            <?php endif; ?>
            <?php if (!empty($config['rssdesc'])) : ?>
                <div class="jefeedpro_heading_desc"><?php echo Rss::escape($description); ?></div>
                <?php if (!empty($config['rssimage']) && $image !== '') : ?>
                    <img class="jefeedpro_heading_image" src="<?php echo Rss::escape($image); ?>"
                         alt="<?php echo Rss::escape(Rss::text($feed->image->title ?? null)); ?>" loading="lazy">
                <?php endif; ?>
            <?php endif; ?>
            <?php if ($items !== []) : ?>
                <table class="jefeedpro table">
                    <tbody>
                    <?php foreach (array_chunk($items, $columns) as $index => $row) : ?>
                        <tr class="row<?php echo !empty($config['rssrow_alternate']) ? $index % 2 : 0; ?>">
                            <?php foreach ($row as $item) : ?>
                                <?php
                                $itemTitle = Rss::field($item, 'get_title', 'title');
                                $itemUrl = Rss::field($item, 'get_link', 'uri');
                                $rawDescription = Rss::field($item, 'get_description', 'description');
                                $tooltip = !empty($config['rss_enable_tooltip']) && empty($config['rssitemdesc'])
                                    ? Rss::description($rawDescription, $tooltipWords) : '';
                                ?>
                                <td class="item" style="width: <?php echo (int) floor(100 / $columns); ?>%">
                                    <span<?php if ($tooltip !== '') : ?> title="<?php echo Rss::escape($tooltip); ?>"<?php endif; ?>>
                                        <?php echo Rss::link($itemUrl, $itemTitle, $newWindow, $nofollow); ?>
                                    </span>
                                    <?php if (!empty($config['rssitemdesc'])) : ?>
                                        <div><?php echo Rss::escape(Rss::description($rawDescription, $words)); ?></div>
                                    <?php endif; ?>
                                </td>
                            <?php endforeach; ?>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </section>
    <?php endforeach; ?>
</div>
