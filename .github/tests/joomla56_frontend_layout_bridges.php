<?php
/**
 * Verify single-source Joomla 5/6 frontend layout compatibility and native teamplan context.
 *
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
declare(strict_types=1);

$root = dirname(__DIR__, 2);
$count = 0;
$nestedCount = 0;
$historical = glob($root . '/site/views/*/tmpl/*.php');
$nested = glob($root . '/site/src/View/*/tmpl/*.php');
foreach (array_merge($historical, $nested) as $old) {
    $view = strtolower(basename(dirname($old, 2)));
    $relative = 'tmpl/' . $view . '/' . basename($old);
    $native = $root . '/site/' . $relative;
    if (!is_file($native)) {
        throw new RuntimeException('Missing native target: ' . $relative);
    }

    $code = '';
    foreach (token_get_all(file_get_contents($old)) as $token) {
        if (is_array($token)) {
            if (!in_array($token[0], [T_OPEN_TAG, T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
                $code .= $token[1];
            }
        } else {
            $code .= $token;
        }
    }

    $expected = "\\defined('_JEXEC')ordie;requireJPATH_SITE.'/components/com_sportsmanagement/"
        . $relative . "';";
    if ($code !== $expected) {
        throw new RuntimeException('Duplicate implementation or wrong compatibility path: ' . $old);
    }
    if (!str_contains(file_get_contents($native), '_JEXEC')) {
        throw new RuntimeException('Native target is missing the Joomla guard: ' . $native);
    }
    if (str_contains($old, '/site/src/View/')) {
        ++$nestedCount;
    } else {
        ++$count;
    }
}
if ($nestedCount !== 11) {
    throw new RuntimeException('Unexpected duplicate prediction layout inventory: ' . $nestedCount);
}
if ($count !== 216) {
    throw new RuntimeException('Unexpected legacy frontend layout inventory: ' . $count);
}

foreach (['default_plan.php', 'default_plan_sorted_by_date.php'] as $name) {
    $source = file_get_contents($root . '/site/tmpl/teamplan/' . $name);
    foreach (['$this->matchEvents[(int) $match->id]', '$this->matchSubstitutions[(int) $match->id]',
        '$this->databaseSelector', '$this->teamId', '$this->seasonId', 'TeamLogoHelper::renderVariant',
        'data-jsm-teamplan-toggle', 'data-jsm-teamplan-target', 'aria-expanded'] as $required) {
        if (!str_contains($source, $required)) {
            throw new RuntimeException($name . ' missing native context: ' . $required);
        }
    }
    foreach (['Factory::getApplication', 'sportsmanagementModelProject::', 'sportsmanagementModelComments::',
        'javascript:void(0)', 'switchMenu('] as $legacy) {
        if (str_contains($source, $legacy)) {
            throw new RuntimeException($name . ' uses legacy runtime: ' . $legacy);
        }
    }
    if ($name === 'default_plan.php' && !str_contains($source, 'MatchCommentsHelper::render')) {
        throw new RuntimeException('Missing optional native comments adapter.');
    }
}

foreach (['default_googlemap.php', 'default_sectionheader.php'] as $name) {
    $source = file_get_contents($root . '/site/tmpl/globalviews/' . $name);
    if (!str_contains($source, '$this->app ?? SportsManagementSiteApplicationResolver::resolve()')
        || str_contains($source, 'Factory::getApplication()')) {
        throw new RuntimeException($name . ' must use the native application context.');
    }
}
foreach (['default_jsm_tips.php', 'default_jsm_warnings.php'] as $name) {
    if (str_contains(file_get_contents($root . '/site/tmpl/globalviews/' . $name), 'JVERSION')) {
        throw new RuntimeException($name . ' retains an obsolete Joomla version branch.');
    }
}
// Invoke the protected partial directly with an anonymous or unauthorized fixture.
define('_JEXEC', 1);
$fixture = new class {
    public object $actJoomlaUser;
    public bool $canEnterTips = false;
    public function render(string $path): string
    {
        ob_start();
        require $path;
        return ob_get_clean();
    }
};
$entry = $root . '/site/tmpl/predictionentry/default_view_tippentry_do.php';
foreach ([[0, true], [23, false]] as [$id, $allowed]) {
    $fixture->actJoomlaUser = (object) ['id' => $id];
    $fixture->canEnterTips = $allowed;
    if ($fixture->render($entry) !== '') {
        throw new RuntimeException('An unauthorized prediction entry rendered its form.');
    }
}
echo "All {$count} legacy frontend PHP layouts and {$nestedCount} nested prediction layouts delegate to native implementations; native presentation contracts OK.\n";
