<?php
/**
 * SportsManagement ein Programm zur Verwaltung für alle Sportarten
 * @version    1.0.05
 * @package    Sportsmanagement
 * @subpackage matchreport
 * @file       default_summary.php
 * @author     diddipoeler, stony, svdoldie und donclumsy (diddipoeler@gmx.de)
 * @copyright  Copyright: © 2013-2023 Fussball in Europa http://fussballineuropa.de/ All rights reserved.
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
defined('_JEXEC') or die('Restricted access');
use Diddipoeler\Component\SportsManagement\Site\Helper\MatchCommentsHelper;


// The native helper handles both preview and summary comment directives.
if (empty($this->match) || empty($this->team1) || empty($this->team2)) {
    return;
}
$comments = MatchCommentsHelper::render($this->match, $this->team1, $this->team2, $this->config, $this->project);
if ($comments === '') {
    return;
}
?>
<div class="<?php echo htmlspecialchars((string) ($this->divclassrow ?? 'row'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?> table-responsive" id="matchreport-comments">
    <?php echo $comments; ?>
</div>
