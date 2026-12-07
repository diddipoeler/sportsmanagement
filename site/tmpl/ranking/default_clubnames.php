<?php
/**
 * Native ranking club abbreviation glossary.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
\defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;

$escape = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
<section id="projectclubnames" class="my-3">
    <details>
        <summary><?= $escape(Text::_('COM_SPORTSMANAGEMENT_RANKING_CLUBNAMES')) ?></summary>
        <?php if (empty($this->clubnames)) : ?>
            <p><?= $escape(Text::_('COM_SPORTSMANAGEMENT_NO_RANKING_CLUBNAMES')) ?></p>
        <?php else : ?>
            <div class="table-responsive">
                <table class="table table-striped">
                    <tbody>
                    <?php foreach ($this->clubnames as $row) : ?>
                        <tr>
                            <th scope="row"><?= $escape((string) ($row->name ?? '')) ?></th>
                            <td><?= $escape((string) ($row->name_long ?? '')) ?></td>
                            <td><?= $escape((string) ($row->country ?? '')) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </details>
</section>
