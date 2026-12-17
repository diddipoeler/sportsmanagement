<?php
/**
 * SportsManagement prediction routing compatibility helper for Joomla 5/6.
 *
 * @version    5.6.0
 * @package    Sportsmanagement
 * @subpackage helpers
 * @file       predictionroute.php
 * @author     diddipoeler, stony, svdoldie und donclumsy (diddipoeler@gmx.de)
 * @copyright  Copyright: © 2013-2023 Fussball in Europa http://fussballineuropa.de/ All rights reserved.
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Site\Helper;

\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Site\Helper\SiteRouteHelper;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Uri\Uri;

if (!class_exists(SiteRouteHelper::class)) {
    $nativeHelper = __DIR__ . '/SiteRouteHelper.php';

    if (is_file($nativeHelper)) {
        require_once $nativeHelper;
    }
}

if (!class_exists(SiteRouteHelper::class)) {
    throw new \RuntimeException('SportsManagement native SiteRouteHelper could not be loaded.', 500);
}

/**
 * Legacy class-name facade for prediction routes.
 *
 * Route generation is delegated to the native SiteRouteHelper so Joomla's
 * component router can resolve the matching menu item during preprocess().
 */
class PredictionRouteCompatibilityHelper
{
    /**
     * Build the Joomla route to a prediction game's results page.
     * Carries game, group, project, round and user identifiers to the native router and preserves the caller's optional URL fragment.
     *
     * @param int|string $predictionID Prediction game identifier.
     * @param int|string $roundID Optional round identifier.
     * @param int|string $projectID Optional project identifier.
     * @param int|string $userID Optional prediction user identifier.
     * @param string $anchor Optional fragment appended to the resolved URL.
     * @param int|string $groupID Optional prediction group identifier.
     * @param int $cfg_which_database Selected SportsManagement database.
     * @return string Routed prediction results URL.
     */
    public static function getPredictionResultsRoute(
        $predictionID,
        $roundID = 0,
        $projectID = 0,
        $userID = 0,
        $anchor = '',
        $groupID = 0,
        $cfg_which_database = 0
    ) {
        $url = SiteRouteHelper::view('predictionresults', [
            'cfg_which_database' => $cfg_which_database,
            'prediction_id' => $predictionID,
            'pggroup' => $groupID,
            'pj' => $projectID,
            'r' => $roundID !== '' ? $roundID : 0,
            'uid' => $userID,
        ]);

        return $url . self::fragment($anchor);
    }

    /**
     * Retain the historical query-string helper for third-party callers.
     *
     * Native route methods above intentionally do not force a menu item: Joomla's
     * component router is allowed to choose one that matches the target view.
     * Explicit or configured Itemid values are validated before encoding
     * to prevent array-to-integer warnings and malformed menu links.
     *
     * @param mixed $parts Legacy route query parameters.
     * @return string Query string ready for inclusion in a routed URL.
     */
    public static function buildQuery($parts): string
    {
        $parts = (array) $parts;
        $itemId = self::positiveMenuId($parts['Itemid'] ?? null);

        if ($itemId > 0) {
            $parts['Itemid'] = $itemId;
        } else {
            unset($parts['Itemid']);
            $defaultItemId = self::positiveMenuId(ComponentHelper::getParams('com_sportsmanagement')->get('default_itemid', 0));

            if ($defaultItemId > 0) {
                $parts['Itemid'] = $defaultItemId;
            }
        }

        return Uri::buildQuery($parts);
    }

    /**
     * Generate a prediction ranking URL using Joomla's native component router.
     * Preserves legacy league, group ranking, round and range filters without forcing a potentially incorrect menu item.
     *
     * @param int|string $predictionID Prediction game identifier.
     * @param int|string $projectID Optional related project.
     * @param int|string $roundID Optional round filter.
     * @param string $anchor Optional safe HTML fragment identifier.
     * @param int|string $groupID Optional prediction group.
     * @param int|string $groupRank Optional group ranking filter.
     * @param int|string $type Ranking display mode.
     * @param int|string $from Optional beginning of the ranking period.
     * @param int|string $to Optional end of the ranking period.
     * @param int $cfg_which_database Database selector.
     * @return string Routed prediction ranking URL.
     */
    public static function getPredictionRankingRoute(
        $predictionID,
        $projectID = 0,
        $roundID = 0,
        $anchor = '',
        $groupID = 0,
        $groupRank = 0,
        $type = 0,
        $from = 0,
        $to = 0,
        $cfg_which_database = 0
    ) {
        return SiteRouteHelper::view('predictionranking', [
            'cfg_which_database' => $cfg_which_database,
            'prediction_id' => $predictionID,
            'pggroup' => $groupID,
            'pj' => $projectID,
            'r' => $roundID,
            'pggrouprank' => $groupRank,
            'type' => $type,
            'from' => $from,
            'to' => $to,
        ]) . self::fragment($anchor);
    }

    /**
     * Build the page URL for a prediction game's rules.
     * Passes only the prediction game and selected database to the Joomla component router.
     *
     * @param int|string $predictionID Prediction game identifier.
     * @param int $cfg_which_database Selected database.
     * @return string Routed prediction rules URL.
     */
    public static function getPredictionRulesRoute($predictionID, $cfg_which_database = 0)
    {
        return SiteRouteHelper::view('predictionrules', [
            'cfg_which_database' => $cfg_which_database,
            'prediction_id' => $predictionID,
        ]);
    }

    /**
     * Create the route to a member's prediction entry form.
     * Includes the game, round, group, project and user context in the canonical native predictionentry view.
     *
     * @param int|string $predictionID Prediction game identifier.
     * @param int|string $userID Optional prediction user.
     * @param int|string $roundID Optional round.
     * @param int|string $projectID Optional project.
     * @param string $anchor Optional safe HTML fragment identifier.
     * @param int|string $groupID Optional prediction group.
     * @param int $cfg_which_database Database selector.
     * @return string Routed entry form URL.
     */
    public static function getPredictionTippEntryRoute(
        $predictionID,
        $userID = 0,
        $roundID = 0,
        $projectID = 0,
        $anchor = '',
        $groupID = 0,
        $cfg_which_database = 0
    ) {
        return SiteRouteHelper::view('predictionentry', [
            'cfg_which_database' => $cfg_which_database,
            'prediction_id' => $predictionID,
            'pggroup' => $groupID,
            'pj' => $projectID,
            'r' => $roundID !== '' ? $roundID : 0,
            'uid' => $userID,
        ]) . self::fragment($anchor);
    }

    /**
     * Resolve a prediction member list or a member edit view.
     * The edit task selects predictionuser with its edit layout, while ordinary member requests select predictionusers.
     *
     * @param int|string $predictionID Prediction game identifier.
     * @param int|string $userID Optional member identifier.
     * @param string|int $task Legacy task; edit selects the edit layout.
     * @param int|string $projectID Optional project.
     * @param int|string $groupID Optional prediction group.
     * @param int|string $roundID Optional round.
     * @param int $cfg_which_database Database selector.
     * @return string Routed member page URL.
     */
    public static function getPredictionMemberRoute(
        $predictionID,
        $userID = 0,
        $task = 0,
        $projectID = 0,
        $groupID = 0,
        $roundID = 0,
        $cfg_which_database = 0
    ) {
        $isEdit = $task === 'edit';
        $parameters = [
            'cfg_which_database' => $cfg_which_database,
            'prediction_id' => $predictionID,
            'pggroup' => $groupID,
            'pj' => $projectID,
            'r' => $roundID !== '' ? $roundID : 0,
            'uid' => $userID,
        ];

        if ($isEdit) {
            $parameters['layout'] = 'edit';
        }

        return SiteRouteHelper::view($isEdit ? 'predictionuser' : 'predictionusers', $parameters);
    }
    /**
     * Validate a historical HTML fragment before appending it to a route.
     *
     * Allows bounded element IDs such as #ranking_1, but does not permit
     * query-string suffixes, whitespace or executable URI schemes in a
     * fragment supplied by a legacy caller or template override.
     *
     * @param mixed $anchor Optional legacy route anchor.
     * @return string Accepted #fragment or an empty string if malformed.
     */
    private static function fragment(mixed $anchor): string
    {
        return is_string($anchor)
            && strlen($anchor) <= 128
            && preg_match('/^#[A-Za-z0-9][A-Za-z0-9_.:-]*$/D', $anchor) === 1
                ? $anchor
                : '';
    }

    /**
     * Convert an Itemid selector to a positive menu ID without unsafe casts.
     *
     * Rejects arrays, booleans, floats, malformed values and integer overflow
     * so invalid selections can safely fall back to the configured menu item.
     *
     * @param mixed $candidate Explicit or default Joomla menu ID.
     * @return int Positive ID, or zero for an invalid/absent selection.
     */
    private static function positiveMenuId(mixed $candidate): int
    {
        if (is_int($candidate)) {
            return max(0, $candidate);
        }

        if (!is_string($candidate) || preg_match('/^[0-9]+$/D', trim($candidate)) !== 1) {
            return 0;
        }

        $digits = ltrim(trim($candidate), '0');
        $max = (string) PHP_INT_MAX;

        if ($digits === '' || strlen($digits) > strlen($max)
            || (strlen($digits) === strlen($max) && strcmp($digits, $max) > 0)) {
            return 0;
        }

        return (int) $digits;
    }
}
