<?php
/**
 *
 * SportsManagement ein Programm zur Verwaltung für alle Sportarten
 *
 * @version    5.6.0
 * @package    Sportsmanagement
 * @subpackage sishandball
 * @file       default.php
 * @author     diddipoeler, stony, svdoldie und donclumsy (diddipoeler@gmx.de)
 * @copyright  Copyright: © 2013-2023 Fussball in Europa http://fussballineuropa.de/ All rights reserved.
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

defined('_JEXEC') or die('Restricted access');

use Diddipoeler\Component\SportsManagement\Site\Helper\IconHelper;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Uri\Uri;
use Diddipoeler\Component\SportsManagement\Site\Helper\SisPresentationHelper;

// Presentation assets are registered by the native view.
$lastmodify = $this->cacheTimestamp ?? null;
$updated = $lastmodify === null ? 'unbekannt' : date('d.m.Y H:i:s', $lastmodify);
$escape = [SisPresentationHelper::class, 'escape'];
$calendarEnd = SisPresentationHelper::yearEnd($this->params->get('sis_jahr'));
$today = new DateTimeImmutable('today');
$sourceUrl = (string) $this->paramscomponent->get('sis_xmllink', '');
$sourceParts = parse_url($sourceUrl);
$sourceLabel = is_array($sourceParts) ? (string) ($sourceParts['host'] ?? '') : '';
$sourceLink = $sourceLabel !== '' && in_array(strtolower($sourceParts['scheme'] ?? ''), ['http', 'https'], true)
    ? '<a href="' . $escape(strtolower($sourceParts['scheme']) . '://' . $sourceLabel) . '" target="_blank" rel="noopener noreferrer">' . $escape($sourceLabel) . '</a>'
    : 'SIS';

echo HTMLHelper::image('components/com_sportsmanagement/assets/images/sislogo.png', (string) $this->params->get('page_title', ''), ['title' => (string) $this->params->get('page_title', '')]);

// Anzeige Titel
if ($this->params->get('show_page_title', 1) && $this->params->get('page_title') != $this->article->title) : ?>
    <div class="componentheading<?php echo $this->escape($this->params->get('pageclass_sfx')); ?>">
		<?php echo $this->escape($this->params->get('page_title')); ?>
    </div>
<?php endif;
// Anzeige Titelend

//Anzeige tabelle
if ($this->tabelle)
{
	$colspan = 9;

	if ($this->params->get('sis_getxmldatei'))
	{

	}

	echo '<table id="sistabelle">';

	foreach ($this->tabelle->Spielklasse as $klasse)
	{
		echo '<tr>';
		echo '<th align="left" colspan="' . $colspan . '">';
		echo $escape($klasse->Name);
		if ($this->params->get('sis_ueberschrift'))
		{
			echo ' ' . $escape($this->params->get('sis_ueberschrift'));
		}
		echo '</th>';
		echo '</tr>';
	}


	echo '<tr class="sisdesc">';
	echo '<td style="text-align:left;">Platz</td>';
	echo '<td style="text-align:left;">Mannschaft</td>';
	echo '<td style="text-align:center;">Spiele</td>';
	echo '<td style="text-align:center;">G</td>';
	echo '<td style="text-align:center;">U</td>';
	echo '<td style="text-align:center;">V</td>';
	echo '<td style="text-align:center;">Tore</td>';
	echo '<td style="text-align:center;">D</td>';
	echo '<td style="text-align:center;">Punkte</td>';
	echo '</tr>';

	$i = 1;
	foreach ($this->tabelle->Platzierung as $platz)
	{
		if ($this->params->get('sis_clubnummer') === (string) $platz->Verein || $this->params->get('sis_clubnummer1') === (string) $platz->Verein)
		{
			echo '<tr class="team">';
		}
        elseif ($i % 2 != 0)
		{
			echo '<tr class="odd">';
		}
		else
		{
			echo '<tr class="even">';
		}

		echo '<td>';
		echo $escape($platz->Nr);
		echo '</td>';
		echo '<td>';
		echo $escape($platz->Name);
		echo '</td>';
		echo '<td align="center">';
		echo $escape($platz->Spiele) . '/' . $escape($platz->SpieleInsgesamt);
		echo '</td>';
		echo '<td align="center">';
		echo $escape($platz->Gewonnen);
		echo '</td>';
		echo '<td align="center">';
		echo $escape($platz->Unentschieden);
		echo '</td>';
		echo '<td align="center">';
		echo $escape($platz->Verloren);
		echo '</td>';
		echo '<td align="center">';
		echo $escape($platz->TorePlus) . ':' . $escape($platz->ToreMinus);
		echo '</td>';

		echo '<td align="center">';
		echo $escape($platz->D);
		echo '</td>';
		echo '<td align="center">';
		echo $escape($platz->PunktePlus) . ':' . $escape($platz->PunkteMinus);
		echo '</td>';

		echo '</tr>';
		$i++;
	}
	echo '<tr>';
	echo '<td class="small" colspan="' . $colspan . '">';
	echo '© ' . $sourceLink . ' - Letzte Aktualisierung: ' . $escape($updated);
	echo "</td>";
	echo "</tr>";
	echo '</table>';
	//echo xshv2Footer();

}

//Anzeige spielplan
if ($this->spielplan)
{
	if ($this->params->get('sis_art') == "x")
	{
		// Keep Joomla's configured timezone unchanged.
		//Ablauftest
		/*$heutetest="10.10.2011";
		$heutetest_f = explode('.', $heutetest);
		$heute = mktime(0, 0, 0, $heutetest_f[1], $heutetest_f[0], $heutetest_f[2]);*/
		//Ablauftest end
		$heute      = $today;
		$futuredate = $calendarEnd;
		$zaehler    = 1;
		$colspan    = 9;

		$wtag = Array(
			"Mon" => "Mo.",
			"Tue" => "Di.",
			"Wed" => "Mi.",
			"Thu" => "Do.",
			"Fri" => "Fr.",
			"Sat" => "Sa.",
			"Sun" => "So."
		);

		$monat = Array(
			"Jan" => "Jänner",
			"Feb" => "Februar",
			"Mar" => "März",
			"Apr" => "April",
			"May" => "Mai",
			"Jun" => "Juni",
			"Jul" => "Juli",
			"Aug" => "August",
			"Sep" => "September",
			"Oct" => "Oktober",
			"Nov" => "November",
			"Dec" => "Dezember"
		);


		if ($this->params->get('sis_getxmldatei'))
		{

		}


		if ($this->params->get('sis_ueberschrift'))
		{
			echo '<div class="ueberschrift">';
			echo $escape($this->params->get('sis_ueberschrift'));
			echo '</div>';
		}

		if ($this->params->get('sis_getliganummer'))
		{
			echo '<div class="liganame">';
			echo 'Liganame: ';
			echo $escape($this->spielplan->Spielklasse->Name);
			echo '</div>';
		}

		foreach ($this->spielplan->Spiel as $spiel)
		{

			if ((string) $spiel->Mannschaft1 === $this->params->get('sis_clubnummer') || (string) $spiel->Mannschaft2 === $this->params->get('sis_clubnummer') || (string) $spiel->Mannschaft1 === $this->params->get('sis_clubnummer1') || (string) $spiel->Mannschaft2 === $this->params->get('sis_clubnummer1'))
			{
				$matchDate = SisPresentationHelper::date((string) $spiel->Datum);
                if ($matchDate === null) { continue; }
                $wtagsp = $wtag[$matchDate->format('D')];
				$monatsp = $monat[$matchDate->format('M')];
				$sdatum = $matchDate;
				//echo 'Datum: '.$sdatum.' - heute: '.$heute;
				if ($futuredate !== null && $heute <= $sdatum && $sdatum < $futuredate)
				{
					echo '<span class="contentheading">' . $escape($spiel->LigaName) . ' ';
					echo ((string) $spiel->Mannschaft1 === $this->params->get('sis_clubnummer') || (string) $spiel->Mannschaft1 === $this->params->get('sis_clubnummer1')) ? '' . $escape($spiel->Heim) . ' ' : '' . $escape($spiel->Gast) . ' ';
					echo 'Spiel: ' . $wtagsp . ', ' . $escape($spiel->Datum) . '</span><br><br>';
					echo '<span class="contentpaneopen"><b>Termin:</b> ' . $wtagsp . ', ' . $matchDate->format('j.') . ' ' . $monatsp . ' ' . $matchDate->format('Y') . ' <br />';
					echo '<b>Zeit:</b> ' . SisPresentationHelper::time((string) $spiel->vonUhrzeit) . ' Uhr <br />';
					echo '<b>Mannschaften:</b> ' . $escape($spiel->Heim) . ' - ' . $escape($spiel->Gast) . ' <br />';
					echo '<b>Spielort:</b> ' . $escape($spiel->HallenName) . SisPresentationHelper::mapLink((string) $spiel->HallenStrasse, (string) $spiel->HallenOrt) . '<br />';
					echo SisPresentationHelper::link($this->params->get('sis_link1'), $this->params->get('sis_link1name'));
					echo ($this->params->get('sis_link1') && $this->params->get('sis_link2')) ? ' | ' : '';
					echo SisPresentationHelper::link($this->params->get('sis_link2'), $this->params->get('sis_link2name'));
					echo ($this->params->get('sis_link2') && $this->params->get('sis_linkhilfeics') || $this->params->get('sis_link1') && $this->params->get('sis_linkhilfeics')) ? ' | ' : '';
					echo SisPresentationHelper::calendarLink(Uri::root(), $this->params->get('sis_ics_dir'), $this->params->get('sis_ics_vereinsnameshort'), $this->params->get('sis_ics'));
					echo SisPresentationHelper::link($this->params->get('sis_linkhilfeics'), 'Hilfe');
					echo '</span><span class="article_seperator">&nbsp;</span><br><br>';
				}
			}

		}

		echo '<div class="small">';
		echo '© ' . $sourceLink . ' - Letzte Aktualisierung: ' . $escape($updated);
		echo "</div>";
		//echo '</table>';
		//echo xshv2Footer();

	}
	else
	{

		// Keep Joomla's configured timezone unchanged.

		$wtag = Array(
			"Mon" => "Mo.",
			"Tue" => "Di.",
			"Wed" => "Mi.",
			"Thu" => "Do.",
			"Fri" => "Fr.",
			"Sat" => "Sa.",
			"Sun" => "So."
		);


		$zaehler = 1;

		if ($this->params->get('sis_art') == "1a")
		{
			if ($this->params->get('sis_getschiedsrichter') && !$this->params->get('sis_getspielort') || !$this->params->get('sis_getschiedsrichter') && $this->params->get('sis_getspielort'))
			{
				$colspan = 6;
			}
            elseif ($this->params->get('sis_getschiedsrichter') && $this->params->get('sis_getspielort'))
			{
				$colspan = 7;
			}
			else
			{
				$colspan = 5;
			}
		}
		else
		{
			if ($this->params->get('sis_getschiedsrichter') && !$this->params->get('sis_getspielort') || !$this->params->get('sis_getschiedsrichter') && $this->params->get('sis_getspielort'))
			{
				$colspan = 8;
			}
            elseif ($this->params->get('sis_getschiedsrichter') && $this->params->get('sis_getspielort'))
			{
				$colspan = 9;
			}
			else
			{
				$colspan = 7;
			}
		}

		if ($this->params->get('sis_getxmldatei'))
		{

		}

		if ($this->params->get('sis_ueberschrift'))
		{
			echo '<div class="ueberschrift">';
			echo $escape($this->params->get('sis_ueberschrift'));
			echo '</div>';
		}

		if ($this->params->get('sis_getliganummer'))
		{
			echo '<div class="liganame">';
			echo 'Liganame: ' . $escape($this->spielplan->Spielklasse->Name);
			echo '</div>';
		}

		echo '<table id="table_spielplan">';

		echo '<tr>';
		echo '<th style="text-align:left;">' . IconHelper::label('calendar', 'Datum') . '</th>';
		echo '<th style="text-align:left;">' . IconHelper::label('clock', 'Zeit') . '</th>';
		echo '<th style="text-align:right;">' . IconHelper::label('home', 'Heim') . '</th>';
		echo '<th style="text-align:center;"> : </th>';
		echo '<th style="text-align:left;">' . IconHelper::label('away', 'Gast') . '</th>';
		if ($this->params->get('sis_art') != "1a")
		{
			echo '<th style="text-align:center;">' . IconHelper::label('results', 'Ergebnis') . '</th>';
			echo '<th style="text-align:center;">' . IconHelper::label('total', 'Punkte') . '</th>';
		}
		if ($this->params->get('sis_getschiedsrichter'))
		{
			echo '<th style="text-align:left;">' . IconHelper::label('referee', 'Schiedsrichter') . '</th>';
		}
		if ($this->params->get('sis_getspielort'))
		{
			echo '<th style="text-align:left;">' . IconHelper::label('address', 'Halle') . '</th>';
		}
		echo '</tr>';

		$heute = $today;
		if ($this->params->get('sis_art') == "1a")
		{
			$futuredate = $calendarEnd;
		}
		foreach ($this->spielplan->Spiel as $spielplan)
		{
			//foreach ($this->spielplan as $spielplan) {
			//$row_color = ($zaehler % 2) ? 'odd' : 'even';
			if ($this->params->get('sis_clubnummer') === (string) $spielplan->Mannschaft1 || $this->params->get('sis_clubnummer1') === (string) $spielplan->Mannschaft2 || $this->params->get('sis_clubnummer1') === (string) $spielplan->Mannschaft1 || $this->params->get('sis_clubnummer') === (string) $spielplan->Mannschaft2)
			{
				$row_color = "team";
			}
            elseif ($zaehler % 2 != 0)
			{
				$row_color = "odd";
			}
			else
			{
				$row_color = "even";
			}

			if ($this->params->get('sis_art') == "1a")
			{
				$matchDate = SisPresentationHelper::date((string) $spielplan->Datum);
                if ($matchDate === null) { continue; }
                $wtagsp = $wtag[$matchDate->format('D')];
				// No month label is used in this table layout.
				$sdatum = $matchDate;
				if ($futuredate !== null && $heute <= $sdatum && $sdatum < $futuredate)
				{
					echo '<tr class="' . $row_color . '">';
					echo '<td>';
					echo $escape($spielplan->Datum) . ' (' . ($wtag[SisPresentationHelper::date((string) $spielplan->Datum)?->format('D') ?? ''] ?? '') . ')';
					echo '</td>';
					echo '<td>';
					echo SisPresentationHelper::time((string) $spielplan->vonUhrzeit) . ' Uhr';
					echo '</td>';
					echo '<td align="right">';
					echo $escape($spielplan->Heim);
					echo '</td>';
					echo '<td align="center"> : </td>';
					echo '<td align="left">';
					echo $escape($spielplan->Gast);
					echo '</td>';
					if ($this->params->get('sis_getschiedsrichter'))
					{
						echo '<td>' . $escape($spielplan->GespannName) . '</td>';
					}
					if ($this->params->get('sis_getspielort'))
					{
						echo '<td>' . $escape($spielplan->HallenName) . '<br>' . $escape($spielplan->HallenStrasse) . ', ' . $escape($spielplan->HallenOrt);

						echo SisPresentationHelper::mapLink((string) $spielplan->HallenStrasse, (string) $spielplan->HallenOrt);
						echo '</td>';
					}
					echo '</tr>';
					$zaehler++;
				}
			}
			else
			{
				echo '<tr class="' . $row_color . '">';
				echo '<td>';
				echo $escape($spielplan->Datum) . ' (' . ($wtag[SisPresentationHelper::date((string) $spielplan->Datum)?->format('D') ?? ''] ?? '') . ')';
				echo '</td>';
				echo '<td>';
				echo SisPresentationHelper::time((string) $spielplan->vonUhrzeit) . ' Uhr';
				echo '</td>';
				echo '<td align="right">';
				echo $escape($spielplan->Heim);
				echo '</td>';
				echo '<td align="center"> : </td>';
				echo '<td align="left">';
				echo $escape($spielplan->Gast);
				echo '</td>';
				echo '<td align="center">';
				echo $escape($spielplan->Tore1) . ':' . $escape($spielplan->Tore2);
				echo '</td>';
				echo '<td align="center">';
				echo $escape($spielplan->Punkte1) . ':' . $escape($spielplan->Punkte2);
				echo '</td>';
				if ($this->params->get('sis_getschiedsrichter'))
				{
					echo '<td>' . $escape($spielplan->GespannName) . '</td>';
				}
				if ($this->params->get('sis_getspielort'))
				{
					echo '<td>' . $escape($spielplan->HallenName) . '<br>' . $escape($spielplan->HallenStrasse) . ', ' . $escape($spielplan->HallenOrt);

					echo SisPresentationHelper::mapLink((string) $spielplan->HallenStrasse, (string) $spielplan->HallenOrt);
					echo '</td>';
				}
				echo '</tr>';
				$zaehler++;
			} //end else 1a
		}

		//}


		echo '<tr class="small">';
		echo '<td colspan="' . $colspan . '">© ' . $sourceLink . ' - Letzte Aktualisierung: ' . $escape($updated) . '</td>';
		echo "</tr>";
		echo '</table>';
		//echo xshv2Footer();

	}
}


//Anzeige statistik
if ($this->statistik)
{
	$colspan = 5;

	if ($this->params->get('sis_getxmldatei'))
	{
	}

	echo '<table id="sistabelle">';

	foreach ($this->statistik->Spielklasse as $klasse)
	{
		echo '<tr>';
		echo '<th align="left" colspan="' . $colspan . '">';
		echo $escape($klasse->Name);
		if ($this->params->get('sis_ueberschrift'))
		{
			echo ' ' . $escape($this->params->get('sis_ueberschrift'));
		}
		echo '</th>';
		echo '</tr>';
	}


	echo '<tr class="sisdesc">';
	echo '<td>Name</td>';
	echo '<td align="center">Tore</td>';
	echo '<td align="center">7m -/+</td>';
	echo '<td align="center">Spiele</td>';
	echo '<td>Mannschaft</td>';
	echo '</tr>';

	$i = 1;
	foreach ($this->statistik->Spieler as $spl)
    {
        if ($this->params->get('sis_art') !== '12a' && $this->params->get('sis_clubnummer') !== (string) $spl->Mannschaft) { continue; }
		if ($i % 2 != 0)
		{
			echo '<tr class="odd">';
		}
		else
		{
			echo '<tr class="even">';
		}
		if ($this->params->get('sis_art') == "12a")
		{
			echo '<td>';
			echo $escape($spl->Name);
			echo '</td>';
			echo '<td align="center">';
			echo $escape($spl->AnzTore);
			echo '</td>';
			echo '<td align="center">';
			echo $escape($spl->SiebenMeterVersuche) . '/' . $escape($spl->SiebenMeterGetroffen);
			echo '</td>';
			echo '<td align="center">';
			echo $escape($spl->AnzahlSpiele);
			echo '</td>';
			echo '<td>';
			echo $escape($spl->MannschaftsName);
			echo '</td>';
			echo '</tr>';
			$i++;
		}
		else
		{
			if ($this->params->get('sis_clubnummer') === (string) $spl->Mannschaft)
			{
				echo '<td>';
				echo $escape($spl->Name);
				echo '</td>';
				echo '<td align="center">';
				echo $escape($spl->AnzTore);
				echo '</td>';
				echo '<td align="center">';
				echo $escape($spl->SiebenMeterVersuche) . '/' . $escape($spl->SiebenMeterGetroffen);
				echo '</td>';
				echo '<td align="center">';
				echo $escape($spl->AnzahlSpiele);
				echo '</td>';
				echo '<td>';
				echo $escape($spl->MannschaftsName);
				echo '</td>';
				echo '</tr>';
				$i++;
			}
		}
	}
	echo '<tr>';
	echo '<td class="small" colspan="' . $colspan . '">';
	echo '© ' . $sourceLink . ' - Letzte Aktualisierung: ' . $escape($updated);
	echo "</td>";
	echo "</tr>";
	echo '</table>';
	//echo xshv2Footer();

}

?>
