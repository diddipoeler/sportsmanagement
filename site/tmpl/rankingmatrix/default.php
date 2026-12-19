<?php
/**
 * Native combined ranking and matrix layout.
 * @version 5.6.0
 * @author SportsManagement contributors
 * @copyright Copyright (C) SportsManagement contributors
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */
\defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;

use Joomla\CMS\Uri\Uri;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Session\Session;

if (!$this->project) {
    return;
}

$wikiApp = Factory::getApplication();
$wikiIdentity = $wikiApp->getIdentity();
$canPublishWiki = !empty($this->config['show_button_download_mediawiki'])
    && $wikiIdentity && !$wikiIdentity->guest
    && $wikiIdentity->authorise('core.edit', 'com_sportsmanagement');

$mediawikitable = array();
$mediawikitable[] = '{| class="wikitable sortable"';
$mediawikitable[] = '|+ '.$this->project->name;
$mediawikitable[] = '|-';
$mediawikitable[] = '! Platz !! Mannschaft !! gespielt !! gewonnen !! unentschieden !! verloren !! Tore !! Tordifferenz !! Punkte';

/** tabelle als mediawiki tabelle*/
foreach (($this->rankingPresentation['activeRanking'] ?? []) as $group => $cu_rk)
{

usort($cu_rk, function ($a, $b) {
    return $a->_finaltablerank <=> $b->_finaltablerank;
});

//Factory::getApplication()->enqueueMessage(__LINE__.' activeRanking: <pre>'.print_r($this->rankingPresentation['activeRanking'],true).'</pre>'   , 'message');
foreach ($cu_rk as $ptid => $team)
{
$color = '';

foreach (($this->rankingPresentation['colorsByDivision'][$group] ?? $this->rankingPresentation['colors'] ?? []) as $number => $rankingcolors)
{
if ( $team->_finaltablerank >= $rankingcolors['from'] && $team->_finaltablerank <= $rankingcolors['to']  )
{
$color = $rankingcolors['color'];
}
}


/**
Mit abweichendem Text: Wenn der Linktext anders heißen soll als die Zielseite, trennen Sie Ziel und Text mit einem senkrechten Strich (|).[[Hauptseite|Zurück zur Startseite]]
*/
$mediawikitable[] = '|-';
//$mediawikitable[] = '|'.$team->_finaltablerank.'||[['.$team->clubname.' |<span style="background-color: '.$color.';">'.$team->_name.'</span>]]||'.$team->_matches_finally.'||'.$team->_won_finally.'||'.$team->_draws_finally.'||'.$team->_lost_finally.'||'.$team->_homegoals_finally.':'.$team->_guestgoals_finally.'||'.$team->_diffgoals_finally.'||'.$team->_points_finally.':'.$team->_neg_points_finally;
$mediawikitable[] = '|'.$team->_finaltablerank.'||[['.$team->clubname.' |<span style="background-color: '.$color.';">'.$team->_name.'</span>]]||'.$team->cnt_matches.'||'.$team->cnt_won.'||'.$team->cnt_draw.'||'.$team->cnt_lost.'||'.$team->sum_team1_result.':'.$team->sum_team2_result.'||'.$team->diff_team_results.'||'.$team->sum_points.':'.$team->neg_points;    
}
}
//echo __LINE__.'<pre>'.print_r($this->currentRanking,true).'</pre>';

$mediawikitable[] = '|}';

$mediawikitable[] = '';
$mediawikitable[] = $this->project->projectinfo;
$mediawikitable[] = '';

/** matrix als mediawiki tabelle*/
$mediawikitable[] = '{| class="wikitable sortable"';
$mediawikitable[] = '|+ Matrix '.$this->project->name;
$mediawikitable[] = '|-';

$ausgabeteams = array();
$ausgabeteams[] = 'Team';
for($a=1; $a <= sizeof($this->teams); $a++)
{
$ausgabeteams[] = $a;
}
$mediawikitable[] = '|'.implode("||",$ausgabeteams);


$team_nummer_row = 1;
/** anfang reihe */
foreach ($this->teams as $team_row_id => $team_row)
{
$ausgabeergebnisse = array();
$mediawikitable[] = '|-';
$team_nummer_col = 1;
/** anfang spalte */
foreach ($this->teams as $team_col_id => $team_col)
{
//$ausgabeteams = array();
//$ausgabeteams[] = '|'.$team_row->name;

if ( $team_nummer_row == $team_nummer_col )
{
$ausgabeergebnisse[] = '---';
}
else
{
$Allresults = '';
$match_result = '';
/** anfang ergebnisse */
foreach ($this->results as $result)
{

if (($result->projectteam1_id == $team_row->projectteamid) && ($result->projectteam2_id == $team_col->projectteamid))
{
$match_result = $result->e1.'-'.$result->e2;
//$ausgabeergebnisse[] = $result->e1.'-'.$result->e2;

/** Don’t break, allow for multiple results */
if ($Allresults == '')
{
$Allresults = $match_result;
}
else
{
$Allresults .= '<br>' . $match_result;
}
}
}
$ausgabeergebnisse[] = $Allresults;
/** ende ergebnisse */
}
$team_nummer_col++;
}
/** ende spalte */
$mediawikitable[] = '|'.$team_row->name.'||'.implode("||",$ausgabeergebnisse);
$team_nummer_row++;
}
/** ende reihe */

$mediawikitable[] = '|}';

$mediawikitable[] = '';
$mediawikitable[] = '';

if ( $this->project->assoname )
  {
$mediawikitable[] = '[[Kategorie:Tabellen '.$this->project->assoname.']]';
  }
//if (preg_match("/gelsenkirchen/i", $this->project->league_name)) {
//$mediawikitable[] = '[[Kategorie:Tabellen Gelsenkirchen]]';
//}

$mediawikitable[] = '[[Kategorie:Tabellen '.$this->project->league_name.']]';
$mediawikitable[] = '[[Kategorie:Tabellen Saison '.$this->project->season_name.']]';
$mediawikitext = implode(",",$mediawikitable);

if ($wikiApp->getInput()->post->get('insertwikipage', null, 'raw') !== null) {
if (!$canPublishWiki || !Session::checkToken('post')) {
    throw new \RuntimeException(Text::_('JERROR_ALERTNOAUTHOR'), 403);
}
$params = ComponentHelper::getParams('com_sportsmanagement');
$apiUrl = $params->get('mediawikilink');
$username = $params->get('mediawikiusername');
$password = $params->get('mediawikipassword');      
            //echo "This is Button1 that is selected";
//Factory::getApplication()->enqueueMessage('mediawikilink: '.$apiUrl, 'message');

if ( $apiUrl && $username && $password )
{
// 1. Variablen definieren
$pageTitle = $this->project->name;
//$pageText = implode('<br>',$mediawikitable);
$pageText = '';
foreach ( $mediawikitable as $key => $value ) {
    $pageText .= "$value\n";
}

//$apiUrl = $wikiUrl;
//$username = 'BotBenutzer';
//$password = 'Passwort';
//$pageTitle = 'FC Beispielstadt';
//$pageText = 'Dies wurde automatisch per PHP erstellt.';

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

/** Seite erstellen */
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query([
    'action' => 'edit',
    'title' => $pageTitle,
    'text' => $pageText,
    'token' => $csrfToken,
    'format' => 'json'
]));
curl_setopt($ch, CURLOPT_URL, $apiUrl);

$result = curl_exec($ch);
//echo $result;
//Factory::getApplication()->enqueueMessage('edit result: <pre>'.print_r($result,true).'</pre>', 'message');
$result = json_decode($result, true);
if (
    isset($result['edit']['result']) &&
    $result['edit']['result'] === 'Success'
) {
//    echo "Seite erfolgreich gespeichert\n";
//    echo "Page ID: " . $result['edit']['pageid'] . "\n";
//    echo "Revision: " . $result['edit']['newrevid'] . "\n";
    Factory::getApplication()->enqueueMessage(__LINE__.' Seite erfolgreich gespeichert ', 'message');
    Factory::getApplication()->enqueueMessage(__LINE__.' Page ID: '.$result['edit']['pageid'], 'message');
    Factory::getApplication()->enqueueMessage(__LINE__.' Revision: '.$result['edit']['newrevid'], 'message');

} else {
    //echo "Unbekannter Fehler\n";
//    print_r($result);
    Factory::getApplication()->enqueueMessage(Text::_('JERROR_AN_ERROR_HAS_OCCURRED'), 'error');
}

curl_close($ch);
}

}





if (!$this->project) {
    return;
}
$escape = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$sections = (int) $this->params->get('what_to_show_first', 0) === 1 ? ['matrix', 'ranking'] : ['ranking', 'matrix'];
if (($this->rankingPresentation['hasRounds'] ?? true) === false) {
    $sections = ['ranking'];
}
?>

<form action="" method="post">
<?php

/** mediawiki download */
if ($canPublishWiki)
{
?>
<?php echo HTMLHelper::_('form.token'); ?>
<button type="submit" name="insertwikipage" value="1"><?php echo HTMLHelper::_('image', 'media/com_sportsmanagement/jl_images/mediawiki.png', Text::_('COM_SPORTSMANAGEMENT_FES_OVERALL_PARAM_LABEL_SHOW_BUTTON_DOWNLOAD_MEDIAWIKI'), array('width' => 40) );?>  Mediawiki</button>
<?php
}


?>
</form>





<div class="<?= $escape($this->divclasscontainer) ?>" id="rankingmatrix" data-jsm-ranking>
    <h1 class="h3"><?= $escape((string) $this->project->name) ?></h1>
    <?= $this->loadTemplate('projectnavigation') ?>
    <?php if (!empty($this->config['show_button_download_pdf']) || !empty($this->config['show_button_download_excel']) || !empty($this->config['show_button_download_mediawiki'])) : ?>
        <div class="d-flex flex-wrap gap-2 mb-3 ranking-export-controls">
            <?php if (!empty($this->config['show_button_download_pdf'])) : ?>
                <button type="button" class="btn btn-secondary" data-ranking-export="print">PDF / <?= $escape(Text::_('JGLOBAL_PRINT')) ?></button>
            <?php endif; ?>
            <?php if (!empty($this->config['show_button_download_excel'])) : ?>
                <button type="button" class="btn btn-secondary" data-ranking-export="excel">Excel</button>
            <?php endif; ?>
            <?php if (!empty($this->config['show_button_download_mediawiki'])) : ?>
                <button type="button" class="btn btn-secondary" data-ranking-export="mediawiki">MediaWiki</button>
            <?php endif; ?>
        </div>
    <?php endif; ?>
    <?php foreach ($sections as $section) : ?>
        <section class="mb-4" id="rankingmatrix-<?= $section ?>">
            <?php if ($section === 'ranking') : ?>
                <h2 class="h4"><?= $escape(Text::_('COM_SPORTSMANAGEMENT_RANKING_PAGE_TITLE')) ?></h2>
            <?php endif; ?>
            <?= $this->loadTemplate($section) ?>
        </section>
    <?php endforeach; ?>
</div>
