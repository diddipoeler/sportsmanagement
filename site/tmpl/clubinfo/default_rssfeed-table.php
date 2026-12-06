<?php
/**
 * Joomla 5/6 club news table for historical aggregated RSS records.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Site\Helper\RssPresentationHelper as Rss;
use Joomla\CMS\Language\Text;

$feeds = Rss::objects($this->rssfeedoutput ?? null);
$preText = Rss::text($this->feedsBlockPreText ?? null);
$postText = Rss::text($this->feedsBlockPostText ?? null);
$postUrl = Rss::url($this->feedsBlockPostLinkURL ?? null);
?>
<div class="no-column">
    <div class="contentpaneopen">
        <div class="contentheading"><?php echo Text::_('COM_SPORTSMANAGEMENT_CLUBINFO_RSS_FEEDS'); ?></div>
    </div>
    <div class="srfrContainer <?php echo Rss::escape($moduleclass_sfx ?? ''); ?>">
        <?php if ($preText !== '') : ?>
            <p class="srfrPreText"><?php echo Rss::escape($preText); ?></p>
        <?php endif; ?>
        <?php if ($feeds !== []) : ?>
            <table class="srfrList table">
                <tbody>
                <?php foreach (array_chunk($feeds, 2) as $row) : ?>
                    <tr>
                        <?php foreach ($row as $index => $feed) : ?>
                            <?php
                            $link = Rss::url($feed->itemLink ?? null);
                            $image = Rss::url($feed->feedImageSrc ?? null);
                            $title = Rss::text($feed->itemTitle ?? null);
                            ?>
                            <td class="srfrRow<?php echo $index; ?>">
                                <?php if (!empty($this->feedItemTitle)) : ?>
                                    <h3><?php echo Rss::link($link, $title); ?></h3>
                                <?php endif; ?>
                                <?php if (!empty($this->feedTitle)) : ?>
                                    <span class="srfrFeedSource"><?php echo Rss::link($feed->siteURL ?? null, $feed->feedTitle ?? null); ?></span>
                                <?php endif; ?>
                                <?php if (!empty($this->feedItemDate)) : ?>
                                    <span class="srfrFeedItemDate"><?php echo Rss::escape(Rss::text($feed->itemDate ?? null)); ?></span>
                                <?php endif; ?>
                                <?php if (!empty($this->feedItemDescription) || $image !== '') : ?>
                                    <p>
                                        <?php if ($image !== '') : ?>
                                            <?php if ($link !== '') : ?><a href="<?php echo Rss::escape($link); ?>" target="_blank" rel="noopener noreferrer"><?php endif; ?>
                                            <img class="srfrImage" src="<?php echo Rss::escape($image); ?>" alt="<?php echo Rss::escape($title); ?>" loading="lazy">
                                            <?php if ($link !== '') : ?></a><?php endif; ?>
                                        <?php endif; ?>
                                        <?php if (!empty($this->feedItemDescription)) : ?>
                                            <?php echo Rss::escape(Rss::text($feed->itemDescription ?? null)); ?>
                                        <?php endif; ?>
                                    </p>
                                <?php endif; ?>
                                <?php if (!empty($this->feedItemReadMore) && $link !== '') : ?>
                                    <span class="srfrReadMore"><?php echo Rss::link($link, Text::_('MOD_JW_SRFR_READ_MORE')); ?></span>
                                <?php endif; ?>
                                <span class="clr"></span>
                            </td>
                        <?php endforeach; ?>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
        <?php if ($postText !== '') : ?>
            <p class="srfrPostText"><?php echo Rss::escape($postText); ?></p>
        <?php endif; ?>
        <?php if (!empty($this->feedsBlockPostLink) && $postUrl !== '') : ?>
            <p class="srfrPostTextLink"><?php echo Rss::link($postUrl, $this->feedsBlockPostLinkTitle ?? null, false); ?></p>
        <?php endif; ?>
    </div>
    <div class="clr"></div>
</div>
