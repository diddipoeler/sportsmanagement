Sports-Management
================

Die neue Sports-Management Komponente für Joomla 3 / 4 / 5 ![Joomla 3.8](https://github.com/diddipoeler/sportsmanagement/blob/master/media/com_sportsmanagement/jl_images/Compat_icon_3_8_long.png) ![Joomla 4](https://github.com/diddipoeler/sportsmanagement/blob/master/media/com_sportsmanagement/jl_images/Compat_icon_4_0_long.png) 
![Joomla 5](https://github.com/diddipoeler/sportsmanagement/blob/master/media/com_sportsmanagement/jl_images/Compat_icon_5_0_long.png) 
Auch im Extension zu finden: https://extensions.joomla.org/extension/sports-management/



![co2](https://github.com/diddipoeler/sportsmanagement/blob/master/media/com_sportsmanagement/jl_images/baumblatt.png) CO2-neutral seit 2016.

## Installation unter Joomla 5 und 6 (Entwicklungsbranch)

Fertige Installationspakete werden unter **[GitHub Releases – SportsManagement](https://github.com/diddipoeler/sportsmanagement/releases)** angeboten. Eine veröffentlichte Joomla-5/6-Entwicklungsversion auswählen und unter **Assets** die benötigten ZIP-Dateien herunterladen.

| Installationspaket | Inhalt |
| --- | --- |
| `com_sportsmanagement-component-only-joomla5-6.zip` | Hauptkomponente mit SQL, Backend, Frontend, Medien und Plugins |
| `pkg_sportsmanagement_modules-joomla5-6.zip` | Optionales Joomla-Paket mit 29 Website-Modulen und einem Administrator-Modul |
| `split-packages.sha256` | SHA-256-Prüfsummen für beide Pakete |
| `com_sportsmanagement-joomla5-6.zip` | Bisheriges Komplettpaket als Übergangsvariante |

Zuerst die Komponente installieren, anschließend bei Bedarf das Modulpaket. Beide Pakete sollten aus derselben Veröffentlichung stammen. Die getrennten Pakete werden zunächst als Entwicklungsversionen getestet; eine Freigabe erfolgt nach Prüfung der Installation und Aktualisierung. GitHubs automatisch erzeugte Source-code-Archive sind keine empfohlenen Installationspakete.

Alternativ können angemeldete GitHub-Benutzer die ZIPs aus einem erfolgreichen Lauf unter [GitHub Actions – Joomla 5/6 installation package](https://github.com/diddipoeler/sportsmanagement/actions/workflows/joomla56-installation-package.yml) herunterladen. **Das äußere Artefakt-ZIP entpacken**, dann nur die enthaltene Joomla-ZIP installieren.

Weitere Hinweise: [Getrennte Installationspakete und Aktualisierungen](docs/joomla56-split-installation.md).

Das getrennte Komponentenpaket ist derzeit rund 44 MiB groß, das Modulpaket rund 3 MiB. Für den Paketdatei-Upload müssen PHPs `upload_max_filesize` und `post_max_size` sowie das HTTP-Request-Limit des Webservers ausreichend groß sein. Beispielwerte: `upload_max_filesize=128M`, `post_max_size=160M`, `memory_limit=512M`. Maßgeblich sind die tatsächlich für Joomla wirksamen Serverwerte; auch freier Speicherplatz und Schreibrechte des konfigurierten temporären Verzeichnisses sind erforderlich.

Alternativ das innere Komponenten-ZIP serverseitig entpacken und über **Aus Verzeichnis installieren** das Verzeichnis mit der Hauptmanifestdatei auswählen. Vor Aktualisierungen Dateien und SQL-Datenbank sichern; die bestehende Komponente nicht deinstallieren.

Bei einem Installationsfehler bitte Joomla-Version, PHP-Version, verwendeten Paketnamen und die vollständige Meldungsfolge angeben. Ein erfolgreicher ZIP-Build ersetzt keinen Installationstest in Joomla.

Das Team
================
* Entwickler: diddipoeler
* Entwicklungsunterstützung: jst71, appukonrad, tdittmann, llambion, ortwin20000 
* Language manager & Wiki: stony
* Übersetzer: sk-plehanovec, teddy
* Tester: svdoldie,Stefan Kemner
* Designer: donclumsy

Übersetzungen
================
Alle Übersetzungen in andere Sprachen werden nur hier https://www.transifex.com/jsm/sportsmanagement/
vorgenommen und in die Komponente eingepflegt.

Erweiterungen
================
Google APIs Client Library for PHP https://github.com/googleapis/google-api-php-client
The Tempus Dominus project https://cdnjs.com/libraries/tempusdominus-bootstrap-4

# (WIP) JComments 4.0

![](https://img.shields.io/github/stars/exstreme/Jcomments-4.svg) ![](https://img.shields.io/github/forks/exstreme/Jcomments-4.svg) ![](https://img.shields.io/github/tag/exstreme/Jcomments-4.svg) ![](https://img.shields.io/github/release/exstreme/Jcomments-4.svg) ![](https://img.shields.io/github/issues/exstreme/Jcomments-4.svg)

Adapting the component to work with Joomla 4.

## Quick Start

Download <a href="https://github.com/exstreme/Jcomments-4/releases/latest" target="_blank">latest version</a> of package

## Migration from Jcomments 3
- make backup
- uninstall Jcomments 3 (your comments will be saved in the database)
- install Jcomments 4 and run database repair (if need)

## Modules

Available modules can be downloaded <a href="https://github.com/exstreme/Jcomments-4/tree/master/build/modules" target="_blank">here</a>.

## Plugins

Available plugins can be downloaded <a href="https://github.com/exstreme/Jcomments-4/tree/master/build/plugins" target="_blank">here</a>.


## Länderflaggen mit Karte ?

Länderflaggen gibt es <a href="https://commons.wikimedia.org/wiki/Flag_map_of_the_world" target="_blank">hier</a>.

Import functions ?
---------------------
* Joomleague
* LMO (Ligamanager-Online)
* Professional League
* DFB-Net
* SIS 

Extensions ?
---------------------
* ISHD XML-Import
* integriertes Tippspiel

Änderungen
---------------------
*   06-12-2026: **4.25.00** Entwicklungsversion für Joomla 5 und 6 mit getrennten Installationspaketen (Freigabetests erforderlich)
*   02-02-2025: **4.24.00** Kleine Korrekturen
*   02-02-2025: **4.23.00** Kleine Korrekturen
*   31-10-2024: **4.22.00** Neue Sportart Golfbillard
*   23-03-2024: **4.21.00** 2 neue Tabellen
*   11-03-2024: **4.20.00** 2 neue Tabellen
*   08-03-2024: **4.19.00** Teamname historisch
*   20-01-2024: **4.18.00** Anpassungen Joomla 4
*   02-05-2023: **4.17.00** Neue Felder für Einzelsportart Tischtennis
*   17-04-2023: **4.16.00** Neue Felder für Einzelsportart Tischtennis
*   16-04-2023: **4.15.00** Neue Felder für Einzelsportart Tischtennis
*   10-04-2023: **4.14.00** Neue Felder für Einzelsportart
*   03-04-2023: **4.13.00** Anpassungen Joomla 4
*   27-03-2023: **4.12.00** Anpassungen Joomla 4
*   07-01-2023: **4.11.00** Neue Felder flag_maps
*   26-11-2022: **4.10.00** Jcomments 4
*   19-06-2022: **4.00.00** Anpassungen Joomla 4
*   10-04-2022: **3.16.00** Anpassungen Dart
*   30-03-2022: **3.15.00** Anpassungen Joomla 4
*   30-03-2022: **3.14.00** Anpassungen Joomla 4
*   30-03-2022: **3.13.00** Anpassungen Joomla 4
*   10-01-2022: **3.12.00** Korrektur der Installation
*   09-01-2022: **3.11.00** Anpassungen
*   09-01-2022: **3.10.00** Anpassungen Joomla 4, richtige Anzeige der letzten Spiele in den Gruppen
*   19-11-2021: **3.9.20** Anpassungen Joomla 4
*   13-11-2021: **3.9.10** Meister im Project nutzen
*   11-11-2021: **3.9.00** Anpassungen Joomla 4
*   19-10-2021: **3.8.87** Anpassungen JSM Installation
*   17-10-2021: **3.8.86** Anpassungen #1269
*   11-10-2021: **3.8.85** Anpassungen Joomla 4
*   29-07-2021: **3.8.84** Anpassungen Joomla 4
*   25-04-2021: **3.8.83** Anpassungen Joomla 4
*   30-03-2021: **3.8.82** Anpassungen Joomla 4
*   17-03-2021: **3.8.81** Neue Felder für Kleinkaliber Schützenvereine
*   12-03-2021: **3.8.80** Neue Felder für Kleinkaliber Schützenvereine
*   12-03-2021: **3.8.70** Neue Felder für Kleinkaliber Schützenvereine
*   10-03-2021: **3.8.60** Neue Felder für Kleinkaliber Schützenvereine
*   03-03-2021: **3.8.50** Anpassungen Joomla 4
*   15-02-2021: **3.8.40** Historische Namen einer Mannschaft hinterlegen
*   01-01-2021: **3.8.30** Alle Meister einer Liga, Tippspiel:4 Halbfinalisten tippbar mit konfigurierbare Punkte
*   06-10-2020: **3.8.20** Sportart Wasserball hinzugefügt
*   03-10-2020: **3.8.10** Neue Felder Countries
*   12-09-2020: **3.8.00** Neue Felder Spielstätte, Personen und Vereine
*   29-08-2020: **3.7.10** Altergruppe/Passnummer in der Stammdatenliste ein/ausblenden
*   27-08-2020: **3.7.00** Joomla 3 Drag & Drop Sortierung im Backend
*   03-05-2020: **3.6.00** Neue Felder Projekt und Projektteam
*   03-05-2020: **3.5.00** Neue Felder Verein und Liga
*   20-04-2020: **3.4.00** Erweiterung Tippspieltabellen
*   25-12-2019: **3.3.00** Anpassungen Joomla 4
*   20-12-2019: **3.2.00** Turnierbaum automatisch erstellen
*   14-12-2019: **3.1.00** JED ready Korrektur
*   14-12-2019: **3.0.00** JED ready
*   17-11-2019: **2.4.00** Datenbankanpassungen Joomla 4
*   07-11-2019: **2.3.00** Datenbankanpassungen Joomla 4
*   06-11-2019: **2.2.00** Anpassungen Joomla 4
*   06-11-2019: **2.1.00** Anpassungen Joomla 4
*   04-10-2019: **2.0.00** OpenCage Geocoder
*   05-08-2019: **1.0.75** Google Kalender Joomla 4
*   27-06-2019: **1.0.74** Neues Feld bei der Sportart (Zeiteingabe bei den Ereignissen)
*   02-06-2019: **1.0.73** Link zu Google-Map in der Übersicht der Teams zum Projekt, Anzeige Vereinskürzel in Tabelle
*   24-03-2019: **1.0.72** Transifex Implementierung
*   17-03-2019: **1.0.71** Start Google Kalender
*   22-02-2019: **1.0.70** Codebereinigungen
*   02-02-2019: **1.0.69** Drag & Drop Bilderupload
*   26-12-2018: **1.0.68** Leaflet Route bei der Ansicht Sportplätze
*   01-11-2018: **1.0.67** Leaflet Implementierung (GoogleMap alternative)
*   15-09-2018: **1.0.66** Korrektur Modul Teamstatistik Counter
*   31-08-2018: **1.0.65** Neues Modul Eventsranking, Teamstatistik Counter, Installation f. Joomla 4
*   06-07-2018: **1.0.64** Joomla Fehlerhandling mit Tabellenauswertung vorbereitet
*   05-04-2018: **1.0.63** JCE MediaBox for Joomla! 3
*   30-03-2018: **1.0.62** Neues Datenbankfeld zur Turnierdarstellung
*   10-03-2018: **1.0.61** Start der offiziellen Komponente
*   20-02-2018: **1.0.60** Neue Felder bei den Personen und Mannschaften hizugefügt.
*   08-11-2017: **1.0.59** Neue Felder bei den Ligen und Mannschaften hizugefügt.
*   13-01-2017: **1.0.58** Entfernung von doppelten Funktionen. Verbesserte Datenbankabfragen.
*   21-11-2016: **1.0.57** In den Gruppen eines Projektes können jetzt auch die Tabellenplätze dargestellt werden. In der Spielerhistorie kann jetzt das Teambild eingeblendet werden.
