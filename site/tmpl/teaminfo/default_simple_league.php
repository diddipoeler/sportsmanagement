<?php
/**
 * SportsManagement Joomla 5/6 file metadata.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

/**
 * Joomla 5/6 Teaminfo simple-league history layout.
 */
defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Site\Helper\CountriesHelper;
use Diddipoeler\Component\SportsManagement\Site\Helper\ModalImageHelper;
use Diddipoeler\Component\SportsManagement\Site\Helper\SiteRouteHelper;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Factory; 

// Render team-specific information only with a valid team and project.
if (!is_object($this->team ?? null) || !is_object($this->project ?? null)) {
    return;
}

$escape = static fn (mixed $value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$databaseSelector = $this->input->getInt('cfg_which_database', 0);
$seasonId = $this->input->getInt('s', 0);
$modalMode = (int) ($this->overallconfig['use_jquery_modal'] ?? 0);
$componentParams = ComponentHelper::getParams('com_sportsmanagement');
$pictureBase = \defined('COM_SPORTSMANAGEMENT_PICTURE_SERVER')
    ? (string) COM_SPORTSMANAGEMENT_PICTURE_SERVER
    : '';
$imageUrl = static function (string $picture) use ($pictureBase): string {
    $picture = trim($picture);

    if ($picture === '' || preg_match('#^https?://#i', $picture)) {
        return $picture;
    }

    return rtrim($pictureBase, '/') . '/' . ltrim($picture, '/');
};

$this->notes = [Text::_('COM_SPORTSMANAGEMENT_TEAMINFO_SIMPLE_LEAGUE')];
echo $this->loadTemplate('jsm_notes');

$mediaWikiTable = [
    '{| class="wikitable sortable"',
    '|+ ' . (string) ($this->team->tname ?? ''),
    '|-',
    '! Saison !! Liga !! Platz !! gespielt !! g !! u !! v !! Tore !! Punkte',
];

foreach ((array) ($this->seasons ?? []) as $season) {
    if (!is_object($season) || ($season->project_type ?? '') !== 'SIMPLE_LEAGUE') {
        continue;
    }

    $mediaWikiTable[] = '|-';
    $mediaWikiTable[] = '|' . $season->season
        . '||' . '[[' . $season->projectname.'|'.$season->league . ']]'
        . '||' . $season->rank
        . '||' . $season->matches_finally
        . '||' . $season->won_finally
        . '||' . $season->draws_finally
        . '||' . $season->lost_finally
        . '||' . $season->homegoals_finally . '-' . $season->guestgoals_finally
        . '||' . $season->points_finally . ':' . $season->neg_points_finally;
}
$mediaWikiTable[] = '|}';
$mediaWikiContent = implode("\n", $mediaWikiTable);

$this->getDocument()->getWebAssetManager()->registerAndUseScript(
    'com_sportsmanagement.teaminfo-mediawiki',
    'components/com_sportsmanagement/assets/js/teaminfo-mediawiki.js',
    ['version' => 'auto'],
    ['defer' => true]
);


if(isset($_POST['insertwikipage'])) {
$apiUrl = $componentParams->get('mediawikilink');
$username = $componentParams->get('mediawikiusername');
$password = $componentParams->get('mediawikipassword');
//Factory::getApplication()->enqueueMessage(__LINE__.' mediawikilink: '.$apiUrl, 'message');

// 1. Variablen definieren
$pageTitle = $this->team->name;
$pageText = $mediaWikiContent;

/** cURL-Session */
$ch = curl_init();
curl_setopt($ch, CURLOPT_COOKIEJAR, '');
curl_setopt($ch, CURLOPT_COOKIEFILE, '');
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);

/** Login-Token holen */
curl_setopt($ch, CURLOPT_URL, $apiUrl . '?action=query&meta=tokens&type=login&format=json');
$response = json_decode(curl_exec($ch), true);
$loginToken = $response['query']['tokens']['logintoken'];
//Factory::getApplication()->enqueueMessage(__LINE__.' token: '.$loginToken, 'message');

/** Login */
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query([
    'action' => 'login',
    'lgname' => $username,
    'lgpassword' => $password,
    'lgtoken' => $loginToken,
    'format' => 'json'
]));
curl_setopt($ch, CURLOPT_URL, $apiUrl);
curl_exec($ch);

/** CSRF-Token holen */
curl_setopt($ch, CURLOPT_POST, false);
curl_setopt($ch, CURLOPT_URL, $apiUrl . '?action=query&meta=tokens&format=json');
$response = json_decode(curl_exec($ch), true);
$csrfToken = $response['query']['tokens']['csrftoken'];
//Factory::getApplication()->enqueueMessage(__LINE__.' csrftoken: '.$csrfToken, 'message');

// ZIEL: Wir suchen den Abschnitt mit diesem Namen
$targetSectionTitle = "Saisonstationen ".$this->team->tname;
$newSectionContent  = $pageText;

// 5. Schritt A: Abschnitte der Seite abfragen, um die Nummer (Index) zu finden
$wikiSectionQuery = [
    "action" => "parse",
    "page"   => $this->team->name,
    "prop"   => "sections",
    "format" => "json"
];
curl_setopt($ch, CURLOPT_URL, $apiUrl . "?" . http_build_query($wikiSectionQuery));
curl_setopt($ch, CURLOPT_POST, false);
$response = json_decode(curl_exec($ch), true);

//Factory::getApplication()->enqueueMessage(__LINE__.' response: <pre>'.print_r($response,true).'</pre>', 'message');

$sectionIndex = null;
if (isset($response['parse']['sections'])) {
    foreach ($response['parse']['sections'] as $sec) {
        // MediaWiki speichert den Namen oft bereinigt (line). Wir vergleichen ihn.
        if (trim($sec['line']) === trim($targetSectionTitle)) {
            $sectionIndex = $sec['index'];
            break;
        }
    }
}

//Factory::getApplication()->enqueueMessage(__LINE__.' sectionIndex: '.$sectionIndex, 'message');

// Prüfen, ob der Abschnitt gefunden wurde
if ($sectionIndex === null) {
Factory::getApplication()->enqueueMessage("Fehler: Ein Abschnitt mit dem Titel '$targetSectionTitle' wurde nicht gefunden.", 'error');
   // die("Fehler: Ein Abschnitt mit dem Titel '$targetSectionTitle' wurde nicht gefunden.");
}
  else
  {
// 5. Schritt B: Den gefundenen Abschnitt mit neuem Text überschreiben
$editParams = [
    "action"   => "edit",
    "title"    => $this->team->name,
    "section"  => $sectionIndex, // Der Index des gefundenen Abschnitts (z.B. "2")
    "text"     => "== " . $targetSectionTitle . " ==\n" . $newSectionContent, // Die Überschrift muss i.d.R. wieder mitgegeben werden, sonst verschwindet sie
    "summary"  => "Abschnitt '$targetSectionTitle' per API aktualisiert",
    "token"    => $csrfToken,
    "format"   => "json"
];

//Factory::getApplication()->enqueueMessage(__LINE__.' editParams <pre>'.print_r($editParams,true).'</pre>', 'message');

curl_setopt($ch, CURLOPT_URL, $apiUrl);
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($editParams));
$result = json_decode(curl_exec($ch), true);

// Ergebnis prüfen
if (isset($result['edit']['result']) && $result['edit']['result'] === 'Success') {
   // echo "Abschnitt erfolgreich ersetzt!";
  Factory::getApplication()->enqueueMessage("Abschnitt " . $targetSectionTitle . " erfolgreich ersetzt!", 'message');
} else {
    //echo "Fehler beim Ersetzen: " . print_r($result, true);
  Factory::getApplication()->enqueueMessage(__LINE__.' Fehler beim Ersetzen: <pre>'.print_r($result,true).'</pre>', 'error');
}

curl_close($ch);

  }

  }



//data-jsm-mediawiki-content=""
?>
    <form action="" method="post"> 
<button
    type="submit"
    name="insertwikipage"
    class="btn btn-outline-secondary mb-3"
    data-jsm-mediawiki
    
>
    <?php echo HTMLHelper::_('image', 'media/com_sportsmanagement/jl_images/mediawiki.png', Text::_('COM_SPORTSMANAGEMENT_FES_OVERALL_PARAM_LABEL_SHOW_BUTTON_DOWNLOAD_MEDIAWIKI'), ['width' => 40]); ?>
    Mediawiki
</button>
</form> 

<div class="table-responsive">
    <table class="<?php echo $escape($this->config['table_class']); ?> align-middle">
        <thead>
            <tr>
                <th scope="col"><?php echo Text::_('COM_SPORTSMANAGEMENT_TEAMINFO_SEASON'); ?></th>
                <th scope="col"><?php echo Text::_('COM_SPORTSMANAGEMENT_TEAMINFO_LEAGUE'); ?></th>
                <th scope="col"><?php echo Text::_('COM_SPORTSMANAGEMENT_TEAMINFO_PLAYERS_PICTURE'); ?></th>
                <?php if (($this->project->project_type ?? '') === 'DIVISIONS_LEAGUE') : ?>
                    <th scope="col"><?php echo Text::_('COM_SPORTSMANAGEMENT_TEAMINFO_DIVISION'); ?></th>
                <?php endif; ?>
                <th scope="col"><?php echo Text::_('COM_SPORTSMANAGEMENT_TEAMINFO_RANK'); ?></th>
                <th scope="col"><?php echo Text::_('COM_SPORTSMANAGEMENT_TEAMINFO_TOTAL_GAMES'); ?></th>
                <th scope="col"><?php echo Text::_('COM_SPORTSMANAGEMENT_TEAMINFO_TOTAL_POINTS'); ?></th>
                <th scope="col"><?php echo Text::_('COM_SPORTSMANAGEMENT_TEAMINFO_TOTAL_WDL'); ?></th>
                <th scope="col"><?php echo Text::_('COM_SPORTSMANAGEMENT_TEAMINFO_TOTAL_GOALS'); ?></th>
                <th scope="col"><?php echo Text::_('COM_SPORTSMANAGEMENT_TEAMINFO_TOTAL_PLAYERS'); ?></th>
                <?php if (!empty($this->config['show_teams_roster_mean_age'])) : ?>
                    <th scope="col"><?php echo Text::_('COM_SPORTSMANAGEMENT_TEAMINFO_TOTAL_PLAYERS_MEAN_AGE'); ?></th>
                <?php endif; ?>
                <?php if (!empty($this->config['show_teams_roster_market_value'])) : ?>
                    <th scope="col"><?php echo Text::_('COM_SPORTSMANAGEMENT_EURO_MARKET_VALUE'); ?></th>
                <?php endif; ?>
            </tr>
        </thead>
        <tbody>
            <?php foreach ((array) ($this->seasons ?? []) as $season) : ?>
                <?php if (!is_object($season) || ($season->project_type ?? '') !== 'SIMPLE_LEAGUE') : ?>
                    <?php continue; ?>
                <?php endif; ?>
                <?php
                $commonRoute = [
                    'cfg_which_database' => $databaseSelector,
                    's' => $seasonId,
                    'p' => $season->project_slug,
                ];
                $rankingLink = SiteRouteHelper::view('ranking', $commonRoute + [
                    'type' => 0,
                    'r' => $season->round_slug,
                    'from' => 0,
                    'to' => 0,
                    'division' => $season->division_slug,
                ]);
                $resultsLink = SiteRouteHelper::view('results', $commonRoute + [
                    'r' => $season->round_slug,
                    'division' => $season->division_slug,
                    'mode' => '',
                    'order' => '',
                    'layout' => '',
                ]);
                $teamplanLink = SiteRouteHelper::view('teamplan', $commonRoute + [
                    'tid' => $this->team->slug,
                    'division' => $season->division_slug,
                    'mode' => 0,
                    'ptid' => $season->ptid,
                ]);
                $teamstatsLink = SiteRouteHelper::view('teamstats', $commonRoute + [
                    'tid' => $this->team->slug,
                ]);
                $playersLink = SiteRouteHelper::view('roster', $commonRoute + [
                    'tid' => $season->team_slug,
                    'ptid' => $season->ptid,
                ]);

                $historyPicture = trim((string) ($season->season_picture ?? ''));
                if ($historyPicture === '') {
                    $historyPicture = trim((string) $componentParams->get('ph_team', ''));
                }
                $historyPicture = $imageUrl($historyPicture);
                ?>
                <tr>
                    <td><?php echo $escape($season->season); ?></td>
                    <td><?php echo CountriesHelper::getCountryFlag($season->leaguecountry); ?> <?php echo $escape($season->league); ?></td>
                    <td>
                        <?php if (!empty($this->config['show_team_hist_picture'])) : ?>
                            <?php
                            echo ModalImageHelper::render(
                                'teaminfohistory' . (int) $season->ptid . '-' . (int) $season->projectid,
                                $historyPicture,
                                (string) ($this->team->name ?? $this->team->tname ?? ''),
                                50,
                                '',
                                $this->modalwidth,
                                $this->modalheight,
                                $modalMode
                            );
                            ?>
                        <?php else : ?>
                            <?php
                            echo ModalImageHelper::render(
                                'teaminfohistory' . (int) $season->ptid . '-' . (int) $season->projectid,
                                'media/com_sportsmanagement/jl_images/icon_copyright_2.png',
                                (string) ($this->team->name ?? $this->team->tname ?? ''),
                                50,
                                '',
                                $this->modalwidth,
                                $this->modalheight,
                                $modalMode
                            );
                            ?>
                        <?php endif; ?>

                        <?php if ($this->showediticon) : ?>
                            <?php
                            $editLink = 'index.php?option=com_sportsmanagement&tmpl=component&view=editprojectteam&ptid=' . (int) $season->ptid
                                . '&tid=' . (int) $this->teamid
                                . '&p=' . (int) $season->projectid;
                            echo ModalImageHelper::render(
                                'teamedit' . (int) $season->ptid,
                                'administrator/components/com_sportsmanagement/assets/images/teams.png',
                                Text::_('COM_SPORTSMANAGEMENT_ADMIN_TEAMINFO_EDIT_DETAILS'),
                                20,
                                $editLink,
                                $this->modalwidth,
                                $this->modalheight,
                                $modalMode
                            );
                            ?>
                        <?php endif; ?>
                    </td>
                    <?php if (($this->project->project_type ?? '') === 'DIVISIONS_LEAGUE') : ?>
                        <td><?php echo $escape($season->division_name); ?></td>
                    <?php endif; ?>
                    <td><?php echo !empty($this->config['show_teams_ranking_link']) ? HTMLHelper::link($rankingLink, $escape($season->rank)) : $escape($season->rank); ?></td>
                    <td><?php echo $escape($season->games); ?></td>
                    <td><?php echo !empty($this->config['show_teams_results_link']) ? HTMLHelper::link($resultsLink, $escape($season->points)) : $escape($season->points); ?></td>
                    <td><?php echo !empty($this->config['show_teams_teamplan_link']) ? HTMLHelper::link($teamplanLink, $escape($season->series)) : $escape($season->series); ?></td>
                    <td><?php echo !empty($this->config['show_teams_teamstats_link']) ? HTMLHelper::link($teamstatsLink, $escape($season->goals)) : $escape($season->goals); ?></td>
                    <td><?php echo !empty($this->config['show_teams_roster_link']) ? HTMLHelper::link($playersLink, $escape($season->playercnt)) : $escape($season->playercnt); ?></td>
                    <?php if (!empty($this->config['show_teams_roster_mean_age'])) : ?>
                        <td class="text-end"><?php echo HTMLHelper::link($playersLink, $escape($season->playermeanage)); ?></td>
                    <?php endif; ?>
                    <?php if (!empty($this->config['show_teams_roster_market_value'])) : ?>
                        <td class="text-end"><?php echo HTMLHelper::link($playersLink, $escape(number_format((float) $season->market_value, 0, ',', '.'))); ?></td>
                    <?php endif; ?>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>
