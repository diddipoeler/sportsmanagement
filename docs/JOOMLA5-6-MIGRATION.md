# Joomla 5/6 migration

This branch modernises SportsManagement for Joomla 5.4 and Joomla 6 while keeping the existing data model and upgrade path intact.

## Strukturstand am 18. Dezember 2026

Die automatische Bestandsaufnahme (`.github/scripts/audit-joomla56-structure.py`) prüft das vollständige Standard-Installationsarchiv. Fehlende native MVC- und View-Formatpfade, falsche PSR-4-Namespaces oder Klassen, erneut eingeführte historische MVC-Klassen und Legacy-View-Implementierungen führen jetzt zu einem Fehler im Paketworkflow. Verbleibende Kompatibilitäts-Weiterleitungen bleiben ausdrücklich erlaubt. Die Strukturprüfung ist kein vollständiger Funktionstest.

| Bereich | Historische PHP-Einstiege mit entsprechendem nativen Pfad |
| --- | ---: |
| Backend-Layouts (`admin/views/*/tmpl` → `admin/tmpl`) | 268 / 268 |
| Frontend-Layouts (`site/views/*/tmpl` → `site/tmpl`) | 314 / 314 |
| Backend-View-Formatdateien | 111 / 111 |
| Frontend-View-Formatdateien | 34 / 34 |
| Backend-Controller-Einstiege mit nativem Ziel | 107 / 107 |
| Backend-Model-Einstiege mit nativem Ziel | 124 / 124 |
| Backend-Tabellen-Einstiege mit nativem Ziel | 65 / 65 |
| Frontend-Controller-Einstiege mit nativem Ziel | 18 / 18 |
| Frontend-Model-Einstiege mit nativem Ziel (inkl. Pagination) | 65 / 65 |
| Joomla-Module (29 Site, 1 Administrator) mit Namespace, src, services und Provider | 30 / 30 |
| Joomla-Plugins mit Namespace, src, services und Provider | 8 / 8 |

Die 13 nicht gleichnamig vorhandenen Frontend-Nicht-PHP-Dateien umfassen sechs historische XML-Menüdefinitionen, fünf Indexdateien und zwei Textdateien. Separate Community-Builder-Zusatzplugins (`plugins_cb`) sind nicht Teil der Prüfung der acht Joomla-Plugins.

**Alle 379 erfassten historischen MVC-Einstiege und alle View-Formatpfade haben ein natives Ziel:** In der Komponente gibt es keine verbliebenen `src/View/*/LegacyView.php`-Implementierungen. Globalviews/HTML besitzt einen nativen gemeinsamen Sublayout-Kontext; es ist keine eigenständige öffentliche Seite. Die Backend-Spielbearbeitung Match verwendet auch über den historischen Einstieg die native HtmlView. Schreibende Pressebericht-Bestätigungen und Bildnavigation erfolgen ausschließlich über die abgesicherten Controller-Aufgaben, nicht über direkte Alt-View-Layouts. Historische Klassennamen bleiben über Weiterleitungen erreichbar; individuelle Aufrufe alter Init-Methoden und Template-Overrides müssen ggf. angepasst werden. Ical/RAW bleibt separat. Ranking-PDF setzt weiterhin einen verfügbaren Joomla-PDF-Renderer voraus. Die vollständige Laufzeitmatrix des Commits [`60e51a94ff`](https://github.com/diddipoeler/sportsmanagement/commit/60e51a94ffbf8055bb2fa5c71e92662fe0cea99f) ist erfolgreich: Joomla 5 und 6 mit Standard- und getrennten Paketen (Neuinstallation und Upgrade, 8/8), reduzierten Paketen (4/4) sowie erneuter Freigabeprüfung (8/8). Die Release-Pipeline hat den Entwicklungs-Releaseentwurf mit den geprüften ZIP-Prüfsummen erstellt. Eine öffentliche produktive Freigabe oder Aktivierung der Updatefeeds wurde damit nicht durchgeführt. Von 62 gestarteten Workflows waren 59 erfolgreich, zwei ältere Prüfvorgaben waren nicht mehr mit den bereits abgesicherten Implementierungen vereinbar und ein Workflow wurde übersprungen; die korrigierten Prüfvorgaben wurden anschließend im Commit [`5fd1a14d89`](https://github.com/diddipoeler/sportsmanagement/commit/5fd1a14d894a99654c490f16e2286bc7e2fad1f7) bestätigt (32 erfolgreiche Workflows, kein fehlgeschlagener, ein übersprungener Workflow).

**Nicht vollständig abgeschlossen:** Statische Tippspiellogik, Kompatibilitäts-Helper und Legacy-Fallbacks der MVC-Factory sind noch nicht vollständig abgelöst. Die vorhandenen neuen Pfade sind kein Nachweis identischer Funktionalität, insbesondere bei Spielbearbeitung, Exporten, Tippspielen und individuellen Overrides.

Nächste Prioritäten: verbleibende Legacy-interne Aufrufe und statische Tippspiellogik schrittweise ablösen, Funktionsregressionen in weniger häufig genutzten Ansichten und individuellen Overrides prüfen und die erfolgreiche Installationsmatrix bei Änderungen erhalten. Die vollständige Strukturabdeckung erlaubt es nicht, bestehende Kompatibilitätsklassen oder kundenspezifische Dateien ohne Prüfung zu entfernen.

## Native Tippspiel-MVC-Factory, Selektoren und Datenbankwechsel (21. Dezember 2026)

- Die historische statische Klasse `PredictionModel` erstellt `PredictionentryModel` nur noch über die native MVCFactory des installierten Joomla-Komponentenservices. Ein fehlender oder falscher Modelltyp führt zu einem kontrollierten Fehler, nicht zu einer direkten Konstruktion mit manuell eingebundenen Modellklassen. Die alten öffentlichen Klassennamen bleiben als Kompatibilitäts-API bestehen.
- Die Tippabgabe, Ergebnisse, Rangliste, Profilansicht und Profilbearbeitung nutzen dieselben zustandslosen ID-, Listen- und Teamzuordnungsregeln im `PredictionScoringService`. Joomla-ID:alias, führende Nullen und gültige numerische IDs bleiben verwendbar. Teilzahlen, Boolean, Fließkommazahlen und ungültige verschachtelte Werte werden nicht zu IDs umgedeutet; nur die Ergebnis-Konfiguration unterstützt weiterhin verschachtelte ID-Listen.
- Native und historische Modelle lesen die betreffenden Request-IDs ungefiltert und validieren sie vor Verwendung. Direkte Datenbankwechsel stellen die ursprünglich ausgewählten Projekt-, Mitglieds- und Runden-IDs wieder her und verwerfen abgeleitete Caches. Zwei historische Fehlerpfade zeigen nur die allgemeine Joomla-Fehlermeldung; im Log stehen Methoden- und Fehlerklassennamen ohne private SQL-Details.
- Die Tests prüfen auch die native Factory (einschließlich fehlerhafter oder fehlender Rückgabe), die Kompatibilitätsaliase, die Selektoren und Datenbankwechsel unter PHP 8.3–8.5. Die bisherigen Kompatibilitätswege bleiben installiert; vollständige Funktionstests aller Zusatz-Erweiterungen und Overrides bleiben erforderlich.

## Native Tippspiel-Bonuspunkte und Kontextwechsel (20. Dezember 2026)

- Die native Tippspielrangliste verwendet die bereits geladene, veröffentlichte Projektkonfiguration für Meister- und Final-four-Punkte statt zwei zusätzlicher Datenbankabfragen je Teilnehmer. Native und historische statische Aufrufer teilen die Bonus-Auswertung im zustandslosen `PredictionScoringService`; der historische Einzelauswahl-Rückgabevertrag bleibt erhalten.
- Gespeicherte Team-IDs werden ohne Teilkonvertierung gelesen. Die native Rangliste berücksichtigt nur projektzugehörige Mannschaften, höchstens vier verschiedene Final-four-Tipps und keine doppelten Bonuspunkte. Vier unterschiedliche, gültige Ergebnis-IDs sind Voraussetzung für eine Final-four-Wertung. Mannschaftsdaten werden je Modellkontext wiederverwendet.
- Explizite Spiel-, Projekt-, Runden- und Datenbankwechsel setzen abgeleitete Rundenbereiche, Eingabe-, Ranglisten-, Ergebnis- und Punkte-Caches zurück. Die vorhandenen historischen Klassennamen bleiben kompatibel.
- Die erweiterten isolierten Regressionen prüfen gültige/ungültige Boni, Projektgrenzen, Abfragewiederverwendung und Kontextwechsel; die PHP-Matrix umfasst 8.3, 8.4 und 8.5. Die Ausführung der CI und die Darstellung in einer echten Joomla-5/6-Installation sind separat nachzuweisen. Historisch fehlerhafte gespeicherte Tipps können nach dieser Validierung weniger Bonuspunkte erhalten.

## Native ewige Tabelle (20. Dezember 2026)

- Die ewige Tabelle nutzt die gemeinsame HTML-Ausgabe für Mannschaftsaktionen, Logos, Legendenfarben und Trendanzeigen. Rangfarben gelten für echte Tabellenplätze, auch bei einer geänderten Anzeigesortierung. Die Optionen für Rangzelle oder ganze Zeile und für sichtbare Vorjahresplatzierungen bleiben erhalten.
- Die Links übernehmen Datenbank, Projekt, Projektmannschaft und Saison aus dem zugehörigen Datensatz; die Projektliste verwendet native Details-Elemente. Die historische Layoutstruktur leitet weiterhin an die nativen Dateien weiter. Die Punkteaggregation bleibt unverändert.
- Berechnete Ränge werden unabhängig von der angeklickten Spalten-Sortierung vergeben. Die neue PHP-Regression prüft Rangstabilität, Farbmodus, Tabellenkopf/-körper, Links, Legende und die gemeinsame Akkumulatorprüfung. Alte Drittanbieter-Overrides und die Darstellung in einer echten Joomla-Installation bleiben separat zu prüfen.
- Der allgemeine Administrator-Vertrag prüft die fünf historischen Tabellen-Einstiege mit dem gemeinsamen Alias-Validator statt direkte `class_alias`-Aufrufe in jeder Datei zu verlangen.

## Native Listenfilter für Altersgruppen, Sportarten, Ereignisse, Positionen und Statistiken (20. Dezember 2026)

- Die fünf Backend-Listen verwenden Joomla-Suchwerkzeuge, namespaced Formularfelder und gemeinsame Filter-/Sortierlogik im Service `AdministratorListFilterState`. Explizite native Filter (einschließlich leerer Werte und Status 0) haben Vorrang. Alte Formularparameter bleiben für individuelle Erweiterungen lesbar; die Statistikliste unterstützt weiterhin `filter_published`.
- Die gewünschte Sortierung bleibt auch bei gleichzeitig übermittelten historischen Sortierfeldern erhalten. Änderungen historischer Filter setzen die Joomla-Paginierung (`limitstart`) zurück; alle aktiven Filter sind Bestandteil des jeweiligen Listen-Cache-Schlüssels.
- Die Statistikliste verwendet ein natives XML-Filterformular. Ihr öffentlicher Listeneintrag für den Sportartenselektor bleibt für Overrides erhalten; die frühere manuell erzeugte Filterleiste ist im Standardlayout abgelöst.
- Die bestehende Altersgruppenliste ist lesend; der XML-Import erfolgt ausdrücklich über den autorisierten Controller. Die PHPDoc-Beschreibungen und die Prüfungen historischer Model-/View-Aliase wurden auf die zentralen Weiterleitungen abgestimmt.
- Die erweiterte Regression deckt fünf Model-Filter, Sortierpriorität, Cache-Identität, Paginierung und Formular-/Spaltenzuordnung ab. Ein vollständiger Browser-Funktionstest mit vorhandenen Joomla-Daten und benutzerdefinierten Overrides bleibt offen.

## Gemeinsame Listenfilter für zehn Backend-Bereiche (20. Dezember 2026)

- Ligen, Spielstätten, alternative Vereinsnamen, Zusatzfelder und Kaderpositionen verwenden ebenfalls den namespaced Service `AdministratorListFilterState`. Native Filterwerte und Sortierung haben Vorrang vor den historischen Request-Aliasen; alte Links und explizite Filterparameter bleiben lesbar.
- Die Joomla-XML-Sortierfelder enthalten beide Sortierrichtungen aller anklickbaren Tabellenspalten. Die alten versteckten Sortierfelder entfallen aus den Standardlayouts; die native Multiselect-Ressource wird über den WebAssetManager geladen. Abhängige Länder-/Verbandsoptionen der Ligen behalten ihre gemeinsamen Sitzungsschlüssel.
- Der gemeinsame Regressionstest prüft nun zehn Models und die zugehörigen Filterformulare, insbesondere Status 0, Filter-Reset, Sortierpriorität, Cache-Identität, Paginierung und abhängige Ligafilter. Die Länder-Anzeige-Regressionsprüfung verwendet weiterhin das Produktionslayout.
- Die früheren Alias-Prüfungen für Vereinsnamen und Zusatzfelder sowie der Statistik-View-Vertrag wurden an die bereits native MVC-Struktur angepasst. Ein vollständiger Browser-Test mit echten Bestandsdaten und individuellen Overrides bleibt erforderlich.

## Native Tippspiel-Navigation und Profilansichten (20. Dezember 2026)

- Die Standardansichten, Kopfzeile und Rangliste rufen die namespaced `PredictionRouteHelper`, `PersonProfileRouteHelper` und `CountryPresentationHelper` direkt auf. Regeln, Tippabgabe, Ergebnisse, Rangliste, Gruppenranking, Mitgliedsprofil und Bearbeitung behalten die jeweils relevanten Spiel-/Projekt-/Spieltag-/Gruppen- und Datenbankparameter. Die CBE-Profilroute verwendet die numerische Mitglieds-ID.
- Die Mitgliedsauswahl, Projektfilterung und Anmeldung zum Tippspiel übermitteln den Datenbankselektor explizit; die Mitgliedsauswahl übermittelt nicht zwei unterschiedliche `uid`-Felder. Die vorhandenen gleichnamigen Kompatibilitätslayouts sind synchronisiert.
- Fremde private Ranglistenprofile erhalten das Platzhalterbild statt des persönlichen Avatars; private Profilmethoden erzeugen keine externen Profillinks. Die bestehenden historischen Helper-Aliase und der Loader bleiben für individuelle Overrides erhalten. Die Joomla-Contacts- und CBE-Zielkomponenten werden nicht verändert.
- Der PHP-8.3/8.4-Regressionstest prüft native URLs, Kopfzeile und Ranglistenlayout ohne globale Helper-Aliase, die Profil-/Bildgrenzen, Flaggen-Delegation und Formularparameter. Ein echter Browser- und CBE-Integrationstest bleibt separat erforderlich. Der vorherige Commit [`bfc212c136`](https://github.com/diddipoeler/sportsmanagement/commit/bfc212c136163664f9a4ecab4f2fad66314d0694) wurde durch 52 erfolgreiche Workflows einschließlich Tippspieltest, Installationspaket und Joomla-5/6-Laufzeitmatrix bestätigt; ein Workflow wurde übersprungen.

## Native Tippspiel-Tippergebnisse, Auswahl und Kontext (19. Dezember 2026)

- Die historische Ergebnismail `PredictionModel::sendMemberTipResults()` behält ihre öffentliche Signatur, verwendet jedoch die native Entry-Abfrage und den namespaced `PredictionResultReceiptService`. Es gibt keine internen Aufrufe der nicht mehr vorhandenen statischen Entry-Methoden. Die Mail erhält ausschließlich die explizit gewählte Spiel-/Projekt-/Spieltag-/Mitgliedszuordnung; ein Ausweichziel sowie fremde oder blockierte Konten werden nicht akzeptiert. Der Ergebnisbericht enthält Datum, Mannschaften, Ergebnis, Tipp, Punkte, optional freigegebene Tendenzen und Hilfetext; dynamische HTML-Werte werden maskiert. Die moderne Bestätigung beim Tippspeichern bleibt unverändert. Kein Eingriff in Tabellen oder Bewertungsregeln.
- Die native Spieltagsauswahl nutzt die gemeinsame projektgebundene Leseoperation, behält numerische Formularwerte und liefert bei aktivierter, aber leerer oder ungültiger Einschränkung keine Spieltage. Die Entry-Konfigurations-, Mitglieds- und Projektcaches werden bei expliziten Kontextwechseln zurückgesetzt.
- Die Fixture-Abfrage verwendet separate Platzhalter für die Projektbedingung in JOIN und WHERE; die Tendenzabfrage ist zusätzlich projektgebunden. Der fehlerhafte englische Platzhalter der Mailbestätigung wurde korrigiert.
- Der PHP-8.3/8.4-Regressionstest prüft Auswahl, Cache-Wechsel, Mailziel und Autorisierung, Query-Bindings, Tendenzen sowie den HTML-Bericht. Eine echte SMTP-Sendung und die Browserdarstellung in einem Joomla-System sind nicht Teil dieses isolierten Tests.

## Projektbilder im nativen Mediendialog (19. Dezember 2026)

- Die Backend-Projektübersicht öffnet den Joomla-Medienmanager mit `joomla.dialog-autocreate` und dem nativen Joomla-Dialog (iframe). Der Projektordner bleibt auf die jeweilige Projekt-ID bezogen. `tmpl=component` zeigt den Medienmanager mit seiner kompakten Werkzeugleiste ohne die übrige Administrator-Navigation.
- Schließen über das X, den sichtbaren Button „Schließen“ oder Escape. Die Projektliste bleibt ohne Neuladen im Hintergrund erhalten, einschließlich Filter und nicht gespeicherter Eingaben. Ohne JavaScript führt der normale Link weiterhin in einem separaten Tab zum vollständigen Medienmanager. Die Rechte für Medienoperationen werden weiterhin von Joomla geprüft.
- Keine Änderung am Joomla-Kern. Regressionstest für beide URLs, die nativen Schließen-Aktionen und den Fallback: `.github/tests/joomla56_project_media_dialog.php`. Ein interaktiver Test in installierten Joomla-Systemen bleibt zusätzlich erforderlich.

## Gemeinsame native Spieltagsabfragen (18. Dezember 2026)

- Projekt-, Ranking-, Results- und Resultsranking-Datenmodelle delegieren ihre öffentlichen Spieltagsoptionen an eine gemeinsame projektgebundene PHP-Methode. Rückgabefelder und die Option ohne URL-Slug bleiben kompatibel.
- Fehlende Aliase erzeugen eine reine numerische Spieltags-ID. Auch der historische Round-Reader und die aktuelle Spieltagsauflösung verwenden dieses Format. `ProjectModel::getCurrentRoundData()` übernimmt das bereits aufgelöste Ergebnis ohne eine zusätzliche SQL-Abfrage.
- Ranking-Datenbankfehler zeigen im Frontend nur einen allgemeinen Fehlertext und protokollieren den Exception-Typ statt SQL-Details.
- Die PHP-8.3/8.4-Regressionsprüfungen decken die vier öffentlichen Modellmethoden, Projektscope, optionale Slugs, aliaslose Imports, den entfallenen zusätzlichen Datenbankzugriff und die öffentliche Fehlerbehandlung ab. Die reale Joomla-Installationsmatrix des Commits [`2ac8b6c667`](https://github.com/diddipoeler/sportsmanagement/commit/2ac8b6c6678a581a4dde4039e3a75a3bffbbf30a) ist erfolgreich (8/8 Neuinstallationen und Upgrades, Standard- und getrennte Pakete). Die neuen Spieltagsregressionen sowie der Paketworkflow sind ebenfalls erfolgreich. Ein älterer Action-Logs-Test suchte noch im historischen Helper statt im nativen `admin/src/Helper/SportsManagementHelper.php`. Die Prüfvorgabe und beide betroffenen Workflow-Pfadfilter wurden korrigiert; zusätzlich wird die Identität des historischen Klassenalias mit der nativen Klasse geprüft. Die erneute Kompatibilitätsprüfung des Commits [`74e4983e76`](https://github.com/diddipoeler/sportsmanagement/commit/74e4983e769fe3c9f44637a525b962d4d504be46) war erfolgreich.

## Native Tippspiel-Spieltag- und Projektauswahl (19. Dezember 2026)

- Native und historische Spieltagsoptionen verwenden dieselbe projektgebundene Leseoperation, die das bisherige `value`/`text`-Format und die ID-Sortierung erhält. Leere Auswahlfilter bedeuten alle Spieltage; nichtleere ausschließlich ungültige Filter führen zu einer leeren Ergebnisliste. Die alte statische Eigenschaft enthält nur das letzte Ergebnis und wird nicht mehr als projektübergreifender Cache verwendet.
- Slugs der Spieltagsoptionen, des aktuellen Spieltags, des Tippspiels und der historischen Projektauswahl werden ohne `CONCAT_WS` in PHP erstellt. Fehlende Aliase erzeugen eine reine ID. Die aktuelle Runde muss dem ausgewählten Projekt gehören, andernfalls wird ausschließlich die erste Runde dieses Projekts gesucht. Die Existenzprüfung verwendet die ID statt des möglicherweise nullwertigen oder leeren Spieltagscodes.
- Eine neue isolierte Regression im bestehenden PHP-8.3/8.4-Tippspiel-Workflow prüft das gemeinsame Rückgabeformat, Datenbank-/Projektwechsel der historischen API, Filter, Sortierung, projektfremde Rundenzuordnungen und aliaslose Routen. Es wurden keine Bewertungsregeln oder Tabellen geändert. Die vollständige GitHub-Prüfung des Commits [`1ab86487bc`](https://github.com/diddipoeler/sportsmanagement/commit/1ab86487bc0784185f52e8b4ae7e35c851f9ebd0) ist erfolgreich: 49 erfolgreiche Workflows einschliesslich Joomla-Installationsmatrix und Paketen; ein Workflow wurde übersprungen.

## Native Tippspiel-Mitglieder-, Mannschafts- und Ranglistenabfragen (19. Dezember 2026)

- Alle verbleibenden SQL-`CONCAT_WS`-Ausdrücke in den nativen Tippspielmodellen wurden durch PHP-Routenreferenzen ersetzt. Die öffentlich verwendeten Felder `pmID`, `joomuserID`, `project_slug` und `team_slug` bleiben erhalten; fehlende Aliase erzeugen reine IDs, fehlende LEFT-JOIN-Ziele keine erfundenen Links. Temporäre Query-Spalten werden nicht veröffentlicht.
- Ranking- und Ergebnis-Modell teilen eine gebundene Abfrage für das veröffentlichte Projekt des ausgewählten Tippspiels inklusive der Startdatum-Korrektur und denselben projektgebundenen aktuellen Spieltag mit lokaler Fallback-Runde. Die numerische Rückgabe bleibt erhalten. Der doppelte Fallback im Ergebnis-Modell entfällt.
- Die isolierten PHP-8.3/8.4-Regressionsprüfungen decken beide öffentlichen Modellpfade, Mitglieder ohne Joomla-Konto, Mannschaften, fehlende Projektzuordnungen und aliaslose Routen ab. Die neuen Laufzeittests stehen noch aus; Datenbankschema und Tippbewertung bleiben unverändert.

## Divisionen im Backend: natives Löschen (19. Dezember 2026)

- Die native Liste registriert den Joomla-Löschen-Button für `divisions.delete` mit Auswahlpflicht und Bestätigungsdialog ausschließlich bei `core.delete`, gültigem Projekt und außerhalb der Massenerfassung. Controller und Model prüfen die Berechtigung, der Controller verlangt einen POST-Token und der Redirect behält den Projektscope.
- Die native Löschoperation prüft alle ausgewählten IDs vor dem ersten Löschvorgang auf Projektzugehörigkeit und Verweise durch Unterdivisionen, Spiele, Projektteams, zusätzliche Mannschaftszuordnungen und Turnierbäume. Verknüpfte Divisionen werden nicht automatisch kaskadiert entfernt. Die zugehörigen Fehlermeldungen sind auf Deutsch und Englisch vorhanden.
- Eine Regression prüft Toolbar, Berechtigungen, Token, Projektscope, Verknüpfungen und die Delegation an Joomla; PHP-8.3/8.4-Ausführung steht aus. Die ältere Tippspiel-Strukturprüfung verwendet ebenfalls die bereits vorhandenen zentralen Alias-Prüfungen anstelle historischer direkter Klassendeklarationen.

## Backend-Teamplayers: PDO-Fehler HY093 (19. Dezember 2026)

- Die gemeldete View-Zeile 67 gibt Fehler aus dem Listenmodell weiter. Die native Kaderliste erzeugt jetzt eine vollständig eigenständige Abfrage mit typisierten IDs und über den Datenbanktreiber gequoteten Suchmustern. Joomla kann die SELECT- und ORDER-Bestandteile für die Zählabfrage austauschen, ohne PDO-Bindings zu verlieren. Die LIKE-Sonderzeichen bleiben maskiert.
- Suchbegriff, Status, Projekt, Mannschaft, Saison und Personentyp sind Teil des Listencache-Schlüssels; Projekt-/Teamkontext wird bei einem Wechsel neu aufgelöst. Die Ansicht zeigt keine unverarbeiteten SQL- oder Verbindungsfehler an. Keine Änderung der Datenbanktabellen.
- Ein isolierter Test führt die tatsächliche Abfrage des Models mit echtem MySQL-PDO gegen MariaDB aus, einschließlich Count-Clone, Pagination, Spielern/Betreuern, Suche mit Sonderzeichen und Filterwechsel; GitHub-Ergebnis steht noch aus. Der Divisions-Löschtest des vorherigen Commits war erfolgreich. Zwei ältere Dokumentationsprüfungen und der historische Divisions-Alias-Check werden durch PHPDoc und den gemeinsamen Alias-Validator korrigiert.

## Backend Matches – projektweite Anwesenheitsfilter

- Beide Auswahlfelder (Spielnummer und Spieldatum, gefüllt/nicht gefüllt) durchsuchen bei aktivem Filter alle Spieltage des gewählten Projekts. Ohne Anwesenheitsfilter gilt wieder der gemerkte Spieltag. Mannschaft, Spielklasse, Suche und Veröffentlichungsstatus bleiben als weitere Filter gültig.
- Fehlende Spieldaten umfassen NULL, leere historische Werte und das alte Nulldatum. Die SQL-Abfrage vermeidet ungültige DATETIME-Literale.
- Beide Backend-Matches-Layouts zeigen den projektweiten Geltungsbereich an, behalten die Projektauswahl/Mannschaft bei der Formularübertragung und verwenden eine stabile Zweitsortierung für gleiche Spieldaten oder Spielnummern.
- Der native PDO-/MariaDB-Test prüft beide Filter einzeln und kombiniert, Projektgrenzen, Zusatzfilter, Sortierung, Gesamtzahlen und Seitenwechsel. Eine vollständige Joomla-Installation bleibt zusätzlich zu testen.

## Native Joomla-MVC-Auflösung und Layout-Kompatibilität

- `SportsManagementMVCFactory` prüft Namen, Client-Präfixe und Ausgabeformate vor dem nativen und historischen Klassenlookup. Strukturierte, überlange und pfadartige Werte führen zu keinem Bootstrap. Gültige native Namen gehen weiterhin zuerst an Joomla.
- Die alte fest kodierte Liste dreier Frontend-Views entfällt: Ein im Standardpaket vorhandenes natives HTML-Layout hat beim kompatiblen View-Retry Vorrang. Explizite Template-Pfade, noch nicht migrierte benutzerdefinierte Layouts, Nicht-HTML-Formate und externe Erweiterungsverzeichnisse bleiben kompatibel.
- Controller-, Model- und View-Altloader starten ihre jeweiligen Bootstraps erst für eine geprüfte Brücke bzw. eine vorhandene Datei. Die zentrale Liste der geprüften Site-Controller dient zugleich dem Lookup. Die Extension-Suche bevorzugt den nativen PSR-4-Helper und behält die historische Alias-Option bei.
- Ein dedizierter PHP-8.3/8.4-Test prüft nativen Vorrang, Legacy-Ausweichpfade, explizite Overrides, Erweiterungen, ungültige MVC-Eingaben und die bestehende Datenbank-Injektion. Die Tippspiel-Punkteregression und das Joomla-Paket des vorherigen Commits `4c70c73f57` waren erfolgreich. Die veraltete feste Mindestzahl von Anwendungsresolver-Aufrufen im Kompatibilitätsworkflow 693 wird durch die Prüfung der weiterhin benötigten Resolver-Aufrufe ersetzt.

## Native Tippspiel-Punkteberechnung und Ranglisten

- Der gemeinsame zustandslose Dienst `PredictionScoringService` enthält die bisherigen nativen Standard-/Toto-Punktregeln, Joker- und Spieltagsbewertungen sowie die Ranglistensortierung. Der historische Klassenalias delegiert ebenfalls dorthin; die öffentlichen Methoden bleiben bestehen. Die Tippanzahl-Sortierung des historischen Vergleichers berücksichtigt nun tatsächlich die Zahl der Tipps statt sie durch den Namensvergleich zu überschreiben.
- Native Lese-Modelle laden veröffentlichte Spieltagsbewertungen über eine gemeinsame Methode und halten sie instanzbezogen nach Spiel-ID und Datenbankverbindung vor. Die historische Punkteberechnung verwendet keine globale, spielübergreifende Bewertungsmatrix mehr.
- Rankings und Ergebnisse laden ausgewählte Mitgliedertipps in begrenzten, projekt- und tippspielgebundenen Abfrageblöcken (maximal 500 Mitglieder). Mitglieder ohne Benutzerzuordnung lösen keine unbeschränkte Abfrage aus. Unvollständige Tipps bzw. Ergebnisse erhalten in der Rangliste keine fiktiven 0:0-Punkte.
- Die PHP-8.3/8.4-Regression prüft die Bewertungskategorien, Joker, Toto, fehlende Tipps, Spiel-/Datenbankwechsel, Gleichstand und Mitgliederscope. Die MariaDB-Regressionsprüfungen für den vorherigen Matches-/Kader-Commit `9b3138a447`, der RandomPlayer-Test und der Installationspaket-Workflow waren erfolgreich.

## Native Zuordnungslisten und Paginierung

- Der Teamplayers-PDO-Regressionstest mit MariaDB bestätigt die SQL-Abfrage einschließlich Suche, Paginierung und Gesamtzahl.
- `PlayersModel` und `TeamsModel` verwenden korrelierte `EXISTS`-/`NOT EXISTS`-Abfragen für Personen-, Vereins-, Saison- und Mannschaftszuordnungen. Mehrere Zuordnungen erzeugen keine mehrfachen Listeneinträge, und historische NULL-IDs blockieren die Auswahl nicht.
- Personen- und Projektmannschaftslisten trennen Ergebnis- und Gesamtzahl-Caches nach Zuordnungskontext und Filtern. Der PDO-Test wurde entsprechend erweitert; die vollständige Joomla-Laufzeitprüfung bleibt separat erforderlich.

## Migration strategy

The migration remains incremental. The Joomla 5/6 component namespace, service provider and namespaced dispatchers are already active. `SportsManagementMVCFactory` resolves native MVC implementations first and retains controlled legacy fallbacks for operations not yet migrated; the site and administrator entry points remain compatibility bridges during this transition.

### Phase 1 – architecture scaffold

- [x] Create the `joomla5-6` branch from `master`.
- [x] Add a namespaced component extension class under `admin/src/Extension`.
- [x] Add the Joomla service-provider scaffold under `admin/services`.
- [x] Register the component namespace and the native `src`/`services` folders in the manifest.
- [x] Add namespaced Site and Administrator `DisplayController` classes.
- [x] Introduce a native-first MVC factory, extension boot logic and the legacy controller bridges.
- [ ] Finish isolating the remaining legacy operations in reusable services and models.

### Phase 2 – MVC migration

- [x] Establish native controller paths for all audited entry points in `Diddipoeler\\Component\\SportsManagement\\{Site|Administrator}\\Controller`.
- [x] Establish native model paths for all audited entry points.
- [ ] Replace remaining internal static `getInstance()` patterns with the component MVC factory where practical.
- [x] Establish all audited Joomla 5/6 native view format and template paths (feature parity is a separate task).
- [x] Establish namespaced table classes for all audited table entry points.
- [ ] Replace manual `JLoader::import()` dependencies with namespace autoloading.

### Phase 3 – compatibility cleanup

- [ ] Remove Joomla 1.5/1.6/1.7/2.5/3 compatibility branches.
- [ ] Replace remaining legacy aliases and removed APIs with Joomla CMS namespaced APIs.
- [ ] Review HTML helpers, form behaviours, routing, ACL, sessions, database queries and web assets for Joomla 5/6 compatibility.
- [ ] Review PHP 8.2+ deprecations and runtime warnings.

### Phase 4 – extensions and packaging

- [x] Validate reinstall and upgrade from the pinned 4.24.03 baseline using the preserved-data fixture on Joomla 5 and 6.
- [x] Establish namespace, source files and service providers for all 30 audited Joomla modules.
- [x] Establish namespace, source files and service providers for all 8 audited Joomla plugins (not the separate Community Builder extensions).
- [ ] Validate update-server metadata.
- [x] Produce tested development installer ZIPs and a draft release for Joomla 5 and 6.
- [ ] Approve a production versioned release and activate its update feeds.

## Active dispatcher and compatibility boundary

`sportsmanagement.xml` installs the component namespace and `admin/services`. Joomla boots `admin/services/provider.php` and the native component extension. The native-first MVC factory and the site/administrator `DisplayController` implementations are already in use. Legacy controller, model and view fallbacks remain deliberately available for workflows that have not yet been migrated; do not remove them without migrating and testing their callers.

## Administrator: safe manual Landesverbände import and editing (16 November 2026)

- The administrator list's manual **Import** task no longer executes the
  destructive `DELETE country NOT IN (...)` routine. It delegates to
  `ConfiguredAssociationInstaller::installMissing()` like the component
  options and upgrade paths, adding only wholly missing selected-country
  association groups. Existing rows and unselected countries are unchanged.
  German/English messages report the number of newly installed associations
  and any selected countries without bundled XML. Database exceptions are
  logged privately; the administrator sees only a generic warning.
- `JlextassociationsController::import()` requires a valid Joomla POST token
  and component `core.create` permission before any import. Its redirect to
  the native administrator association list is unchanged.
- The `AssociationslistField` in `admin/forms/jlextassociation.xml` now
  offers a named parent-association selector **when creating a new record**:
  previously ID 0 produced only an empty dropdown. With no selected country
  yet, existing parent candidates are prefixed with ISO-3 country codes;
  on submitted country selection, the corresponding country's tree is shown.
  There is an explicit **no parent association** option (ID 0).
- When editing, the chooser omits the association itself and its descendant
  subtree. `JlextassociationTable::check()` independently verifies the
  entire ancestor chain during save, rejecting foreign-country parents,
  missing records, self-links, circular relationships and invalid IDs. A
  private warning is logged if the database check itself fails. This server
  validation remains mandatory even if client form options are manipulated.
- `.github/tests/joomla56_association_manual_import.php` checks the safe
  manual importer, CSRF and ACL boundaries, missing XML and private errors.
  `.github/tests/joomla56_association_edit_parent.php` checks new/edit form
  candidates, country-scoped selections, self/descendant exclusion, invalid
  or cyclic parent chains and safe error handling. The dedicated workflow
  runs both test suites and audits PHPDoc on PHP 8.2, 8.3 and 8.4.

**On-site integration outstanding:** Check the actual Joomla 5.4/6 backend
new/edit association form and manual Import action on a test installation
with country hierarchies, including the external-database setting where used.

## Administrator: country filter in Landesverbände (16 November 2026)

- Fixed the native `Jlextassociations` administrator list layout, which had
  rendered the country filter as a bare `<input type="text">` rather than an
  ISO-alpha-3 country dropdown. The filter now renders escaped country
  selections with a retained current selection and an explicit reset.
- The native `admin/forms/filter_jlextassociations.xml` now exists in the
  Joomla 5/6 form search path, with the namespaced Country field and the
  `search_nation` filter expected by the list model.
- `JlextassociationsModel::getCountryOptions()` merges translated names from
  `CountryOptionsHelper::getOptions()` with valid country codes actually
  stored in `#__sportsmanagement_associations`. The latter remain filterable
  even when `#__sportsmanagement_countries` is incomplete or unavailable.
  Options are deduplicated, sorted, validated, HTML-escaped and logged safely.
- The native view supplies those options to the list template; no extra SQL
  writes or page-load bootstrapping are performed. The existing association
  query continues to use a bound country filter.
- The adjacent **parent association** filter was also still a bare numeric
  input labelled Federation, despite the list query filtering
  `#__sportsmanagement_associations.parent_id`. It is now a dropdown of
  actual association parents referenced by child rows. Choices are limited
  to the selected ISO-3 country and labelled with the country code when no
  country is selected. Invalid and cross-country relationships are excluded.
- Changing the country explicitly clears the dependent parent-association
  selection; the reset action clears both nested Joomla filters and legacy
  flat filter values. The native XML schema uses the namespaced Association
  field in place of the previous number field. The existing regression tests
  now cover real parent/child choices, country-dependent values, malformed
  relationships, escaped selection labels and private SQL error handling.
- `.github/tests/joomla56_association_country_filter.php` checks country
  lookup, fallback when country master data is missing, invalid codes, private
  SQL errors, native form resolution, selected-value rendering, HTML escaping
  and clear-filter behavior. A dedicated PHP 8.2/8.3/8.4 CI workflow tests
  the fix and audits named function descriptions.

**Manual Joomla validation still required:** verify the dropdown on a live
Joomla 5.4 and Joomla 6 backend with real associated country records, filter
changes and the reset action.

## Administrator: import selected country associations (16 November 2026)

- The component configuration's `cfg_country_associations` country
  multi-select now installs missing Landesverbände from the packaged
  `admin/helpers/xml_files/associations_<ISO3>.xml` sources. The repository
  bundles per-country association data for 23 country codes. The new native
  service `admin/src/Service/ConfiguredAssociationInstaller.php` checks each
  selected country independently and inserts records only when that country
  has **no associations** in `#__sportsmanagement_associations`.
- Unlike the older database maintenance task
  `DatabasetoolModel::checkAssociations()`, the automatic importer
  never deletes associations from deselected countries, never updates existing
  association records, and never overwrites administrator edits. The native
  `JlextassociationsModel::checkAssociations()` manual list import now uses
  the same non-destructive service.
- The importer checks strict three-letter country codes before filesystem
  access, accepts older comma-delimited configuration values, parses only
  bundled XML with `LIBXML_NONET`, and validates country and hierarchy
  references **before** database insertion. It preserves association names,
  aliases, website, images, flags and parent/child relations. Forward parent
  references (present in France) are ordered before insertion. Duplicate
  association names (present in German and other country XML) reuse the first
  row to respect the database's unique `(name,country)` index.
- The existing enabled `jsm_sportbootstrap` extension plugin runs this
  installation independently of sport and quote selections after an authorised
  SportsManagement `com_config.component` save, using freshly saved options.
  Installer `script.joomla56.php` also reconciles selections saved before
  the plugin existed during install/update postflight. Nothing was added to
  read-only dashboard requests.
- German/English success messages report the number of new associations and
  countries; selections for which no packaged XML exists receive a translated
  warning listing the country codes. SQL and XML exceptions are logged
  privately with generic user-facing warnings.
- `.github/tests/joomla56_configured_sports_options.php` tests real packaged
  German and French hierarchies, duplicate names, pre-existing Austrian data,
  missing/invalid XML and country choices, legacy CSV settings, ACL and event
  boundaries, option resaves, upgrades and private SQL failures. The existing
  PHP 8.2/8.3/8.4 workflow lints the service and enforces descriptive method
  PHPDoc plus required first-party PHP metadata tags.

**Remaining integration check:** After updating on a real Joomla 5.4 or 6
installation, verify selected countries in the administrator association list,
including hierarchy and images. The existing MyISAM table cannot roll back a
mid-import database failure; because the automatic importer deliberately skips
countries containing user data, an incomplete failed import may require manual
repair before retrying.

## Administrator: install selected quote collections (16 November 2026)

- SportsManagement options store the five selectable quote collections under
  `cfg_quotes`: `player,1`, `staff,2`, `functionaries,3`, `reporter,4` and
  `others,5`. Each collection has a trusted bundled source at
  `admin/helpers/xml_files/quote_<type>.xml` (1,772 original quotations in
  total across the five sources).
- The new `admin/src/Service/ConfiguredQuoteInstaller.php` imports only
  collections selected in saved options and with **zero** records of the
  matching `daily_number` in `#__sportsmanagement_rquote`. It preserves
  existing records, copies quote text, author, notes and category number,
  checks XML category consistency before insertion, and never uses raw
  option values as filesystem paths or SQL fragments.
- The existing `jsm_sportbootstrap` extension plugin now also handles quote
  installation after authorised `com_config.component` saves, using the
  newly persisted extension parameters. Its quote handling is independent
  of the sport-type selection and does not require a sport to be selected.
  Quote and sport failures are logged privately and reported generically.
- The component installer also calls `installConfiguredQuotes()` during
  installation/update, so **previously saved quote selections** work without
  manually resaving the configuration. The administrator dashboard remains
  read-only. The plugin now explicitly boots the component during quote-only
  saves so that the native administrator service namespace is available.
- The German and English plugin translations report the number of imported
  quotes and collections. The existing PHP 8.2/8.3/8.4 configured-options
  workflow now covers real packaged XML imports, existing-quote preservation,
  malformed settings, XML category mismatch, duplicate prevention, event
  permissions, installation upgrades and private SQL error handling.

**Still required:** Verify the result on actual Joomla 5.4 and Joomla 6
installations, including an upgrade with preselected `cfg_quotes` and the
administrator quotes list and random-quotes frontend module.

## Administrator: install sports selected in component options (16 November 2026)

- The component's multiple-choice `cfg_sport_types` setting now drives an
  idempotent backend sport installation. The installer uses exact option labels
  from `admin/config.xml` and checks old generated language-key variants to
  avoid duplicate sports, including the historical fistball spelling.
- A bundled Joomla `extension` plugin (`jsm_sportbootstrap`) subscribes to
  `onExtensionAfterSave` for `com_config.component`. It operates only on the
  SportsManagement extension, requires a logged-in component administrator and
  reads the newly saved `#__extensions.params` through the event's subject
  instead of potentially stale `ComponentHelper::getParams()` values.
- Missing sport rows are inserted into `#__sportsmanagement_sports_type`.
  When `install_standard_position` is selected, bundled XML structures are
  passed to the existing native database-tool model for standard positions
  and match events. Four configurable sports without bundled XML still receive
  their base sport records, rather than failing installation.
- The component installer installs and enables this companion plugin on
  installation/update, and postflight also reconciles sport selections which
  were saved **before** the listener existed. No database mutations were added
  to the read-only administrator control panel.
- Malformed, unknown and nested option values are ignored; existing rows are
  retained. Failed SQL writes are logged privately and produce only generic
  Joomla warnings in the backend.
- `.github/tests/joomla56_configured_sports_options.php` exercises option
  whitelisting, missing rows, idempotency, previous naming, missing XML,
  XML default seeding, permissions, unrelated events, old saved settings at
  upgrade, packaging/enablement and error privacy. The workflow
  `.github/workflows/joomla56-configured-sports-options.yml` runs these
  regressions on PHP 8.2, 8.3 and 8.4 and audits the required PHP headers.
  All named methods in `script.joomla56.php` now have descriptive PHPDoc.

**Runtime validation outstanding:** test an actual option save and upgrade on
installed Joomla 5.4 and Joomla 6, including the sport-type list, event and
position views. CI mocks and PHP syntax checks are not full CMS integration
tests.

## Results, quick-add and legacy documentation hardening (16 November 2026)

- **Site:** Descriptive PHPDoc was added to the native results data reader and
  presentation helper, the legacy results round/match adapters, and the complete
  `ResultsLegacyHtmlCompatibility` facade. Existing public method signatures and
  template override compatibility remain unchanged.
- **Administrator:** The quick-add model, statistics view and transactional
  individual-match writer now have detailed descriptions of their database
  selection, pagination, write boundaries, score aggregation and event updates.
  Previously annotation-only descriptions in the individual-match service were
  expanded to explain their behaviour.
- **Modules:** All five missing named-function descriptions in the bundled
  FullCalendar PHP event utility were supplied. The module function inventory
  now reports no undocumented named functions.
- **Error privacy:** The native results reader and administrator quick-add model
  log database exception details privately and display a generic translated
  Joomla error instead of exposing SQL diagnostics to visitors or administrators.
  A standalone PHP regression exercises results notification, quick-add search,
  and quick-add insertion failure paths.
- **Checks:** The function-docs inventory workflow now requires descriptive
  PHPDoc for the nine modified PHP sources and executes the new error-privacy
  test. The repository-wide four-tag PHP metadata audit remains active.

The 16 November 2026 function inventory reports **516** undocumented named
functions in `site`, **903** in `admin`, and **0** in `modules` (**1,419**
total), down from 1,481 in the previous inventory. These numbers reflect
attached PHPDoc blocks, not complete Joomla 5/6 runtime validation.

The component migration remains incomplete; notably, remaining legacy
controllers, model integrations, installer and update workflows still require
real Joomla 5.4 and Joomla 6 installation and browser smoke tests.

## PHPDoc and security progress (8 November 2026)

- All 29 frontend module service providers and the administrator quick-icon provider now document `register()` and its Joomla dependency-injection purpose.
- Missing method PHPDoc was added to the frontend router, image handler, database resolver, Inline-Hockey API client, match mutation and next-match ranking services, together with administrator extension, GitHub, installer and image-handler views/controllers.
- Frontend and administrator image-handler scripts now JSON-encode callback strings and errors with HTML-safe flags. The administrator image actions also reject missing or guest identities before checking permissions.
- The existing file-header audit checks `@version`, `@author`, `@copyright` and `@license` in first-party PHP files. The selected function-PHPDoc gate now includes the newly documented classes and module providers. Bundled vendor code retains its upstream attribution.

**Remaining work:** finish native MVC conversion and legacy API cleanup, audit outstanding function documentation using `.github/tests/joomla56_function_docs_inventory.php`, validate modules and installer on real Joomla 5.4 and Joomla 6 environments, and complete packaging and update tests.

## Follow-up: native JSON feed, quote files and training data (8 November 2026)

- The site JSON feed resolves its application through the Joomla 5/6 site resolver, requires the native JsonfeedModel, and selects the compact layout only for `compact=1`. Both JSON templates no longer call the static Joomla application factory.
- The administrator quote-file picker lists only readable, regular TXT files that satisfy the frontend module reader's basename contract; symlinks, scripts, and unsafe filenames are excluded.
- Training data creation messages use the actual number of created records (one) instead of a database record ID.
- Added named-function documentation and targeted regression tests for JSON view dispatch and quote-source filtering.

## Native frontend documentation follow-up (8 November 2026)

Added detailed function-level PHPDoc to the Joomla 5/6 UEFA coefficient and project referee read models and tournament-node view. These classes retain their existing read-only query and template behaviour; the selected-function PHPDoc CI gate now covers all named methods in the updated files.

## Administrator match commentary read error handling (8 November 2026)

`admin/src/Model/MatchcommentaryModel.php` now documents its scoped chronological read query and sends database exception details to Joomla's private log rather than into the model's public error list. A generic translated error is retained for the view. The standalone `joomla56_admin_match_commentary_privacy.php` test checks empty IDs, the bound match identifier, successful reads and confidential query failures on PHP 8.3/8.4.

## Season relation ACL and prediction group save semantics (8 November 2026)

Administrator Seasonteam, Seasonperson and Seasonteamperson form models now require an authenticated identity and delegate record editing decisions to Joomla's native parent AdminModel. Their historical lookups against `com_sportsmanagement.message.<id>` referenced unrelated ACL assets and could override Joomla's intended permission result. Creation notifications for Predictiongroup use the number of inserted records (one) instead of the generated database ID. `joomla56_admin_season_relation_acl.php` covers no identity, denied/granted native ACL and translated notification count.

The historical Sportsmanagement sample-record model is different: its legacy table genuinely defines `com_sportsmanagement.message.<id>` as the record ACL asset. This model retains that legitimate per-record permission but now rejects missing administrator identities safely. Its core-database table selection remains unchanged.

## Native calendar event-ID safety and database failure handling (8 November 2026)

The site Google Calendar reader now checks actual ASCII control characters in remote event IDs without rejecting ordinary IDs containing `x`. Failure to prepare or execute the authorised calendar SQL query is logged only inside Joomla, returning no calendar data rather than crashing public event views. Every named method in `GoogleCalendarReadService` now has descriptive PHPDoc, and the selected-function audit includes the service.

## Frontend calendar event request and view guards (8 November 2026)

The native EventModel rejects array/object/numeric, oversized and ASCII-control-character event IDs before creating the Google Calendar read service. Event HtmlView now validates its EventModel before attempting to render the event title. The new `joomla56_event_mvc_request_validation.php` regression test covers malformed requests, missing models, valid event titles and missing-event layout fallback on PHP 8.3/8.4.

## Administrator sports-type and extension-list compatibility (8 November 2026)

The Sportstype administrator form now normalises invalid legacy media-field configuration to Joomla's media field instead of casting arrays or loading malformed field types. Optional database column-size hints remain nonfatal; the single-row sports-type lookup logs SQL exceptions privately with a generic administrator error. The filesystem-backed SpecialextensionsModel now excludes symlinked extension directories and has complete function PHPDoc. Regression tests and a PHP 8.3/8.4 workflow cover form-field validation, SQL error privacy, file enumeration and the empty list query.

## Training-data assignment ACL follow-up (8 November 2026)

The administrator `TrainingsdataModel` now requires an authenticated identity and delegates editing rights to Joomla's parent form-model ACL instead of consulting the unrelated legacy `com_sportsmanagement.message.<id>` asset. The season-relation ACL regression now includes training assignments, including missing identities, denied permissions and permitted edits.

## Event-type form field migration follow-up (8 November 2026)

`admin/src/Model/EventtypeModel.php` now validates the configurable Joomla media-field type before setting the event icon edit field. Invalid PHP arrays, objects, numeric identifiers and unsafe field names revert to Joomla's media field. Non-string default icon configuration is ignored without an array-to-string warning. The existing event-types MVC workflow now runs `joomla56_admin_eventtype_media_config.php` and checks the model's detailed PHPDoc.

## Joomla root and JSON frontend view error isolation (8 November 2026)

Root and JSON HTML views now use `SportsManagementViewErrorReporter`: private model errors are written to Joomla's component log, and a translated generic runtime error is raised to the visitor rather than exposing database connection details or returning a silent false page. The native JSON stylesheet still loads for healthy forms. The PHP 8.3/8.4 standalone `joomla56_site_view_error_privacy.php` regression covers private error logging, public exceptions and successful view rendering.

## Native XML/PHP extended file editor listing (8 November 2026)

`SmextxmleditorsModel` now lists only readable regular XML/PHP files with safe basenames from its expected administrator extended assets folder. Symlinks, traversal-style names and missing folders are excluded. The associated native view requires `SmextxmleditorsModel` and privately logs any model errors instead of exposing SQL messages in public/admin error pages. `joomla56_admin_extended_editor_files.php` tests file enumeration, view dispatch, log privacy and toolbar behaviour on PHP 8.3/8.4.

## Site, administrator and GCalendar input boundary follow-up (10 November 2026)

- The native frontend `ResultsController` only forwards safe, bounded Joomla layout identifiers in result-edit redirects. Invalid names, path separators, control characters and oversized values fall back to the results form layout; valid custom names remain supported.
- The administrator `GithubController` now refuses GitHub issue creation for absent or guest identities even if an unexpected ACL implementation grants `core.manage`. POST CSRF validation and existing administrator redirects remain intact.
- The GCalendar module's native helper validates the legacy site timezone/offset before creating Joomla date labels. Non-string values, malformed timezone names, NUL/control characters and excessively long settings fall back to UTC without PHP 8 warnings.
- Regression coverage was extended for frontend redirects and module timezone options, with a new isolated GitHub issue identity/CSRF test. `.github/workflows/joomla5-6-site-admin-module-input-guards.yml` lints the changed PHP, checks all four file-header tags, runs the tests on PHP 8.2/8.3/8.4 and enforces selected-method PHPDoc. The administrator GitHub issue controller is now included in that PHPDoc gate.

This is a verified, incremental compatibility batch, not a claim that all legacy site, administrator and module files have been converted. The full function-documentation inventory remains report-only until its remaining gaps are addressed, and installation/functional testing on real Joomla 5.4 and Joomla 6 sites is still required.

## Site result writes, administrator GitHub installer and calendar module (10 November 2026)

- **Site / compact result editor:** `site/src/Model/ResultsEditModel.php` now caps direct model requests at 500 selected matches and validates every edited match payload before the first database mutation. Nested values, malformed split scores and oversized split arrays are rejected rather than being converted to unintended strings or persisted. Valid partial match edits continue to use the existing result and authorization services.
- **Administrator / update helper:** The native GitHub installation controller requires an authenticated administrator identity (not a guest, even when a legacy authorization implementation grants access). It passes only bounded string update URLs to the native model. The model resets stale archive state, records extraction exceptions in Joomla's private log with generic administrator feedback, and refuses symlinked extracted update directories.
- **Site modules / calendar:** `mod_sportsmanagement_calendar` now defaults malformed legacy layout values and site timezones safely, validates the timezone consistently for calendar grid/event generation, avoids non-string custom-prefix casts, and excludes non-scalar date values without PHP 8 conversion warnings.
- **Regression coverage:** `.github/tests/joomla56_results_write_integrity.php`, `joomla56_admin_githubinstaller_guards.php` and `joomla56_calendar_module_input_guards.php` verify rejection without mutations, guest/CSRF safety, non-disclosure of archive diagnostics and malformed calendar settings. The new `.github/workflows/joomla5-6-site-admin-calendar-legacy-inputs.yml` exercises these cases and PHP syntax on PHP 8.2, 8.3 and 8.4.
- **Documentation:** Existing function PHPDocs were expanded for changed behavior, and the new result-form and timezone validators have detailed purpose, parameter and return-value descriptions. Selected-method PHPDoc CI coverage now includes the modified result edit and installer classes. Every changed first-party PHP file retains `@version`, `@author`, `@copyright` and `@license`.

**Validation scope:** Regression and static checks pass for this batch. They are not replacements for upgrade, installation and end-to-end use-case tests on real Joomla 5.4 and Joomla 6 instances. The full PHPDoc inventory remains report-only for untouched legacy files.

## JSON calendar feed and random quotes compatibility follow-up (10 November 2026)

- **Site:** The native `JsonfeedModel` treats an explicitly submitted `gcids` selection as authoritative. Missing `gcids` still supports the older `gcid` request parameter; an invalid/empty/malformed explicit `gcids` value now returns an empty feed rather than silently selecting a different calendar. Existing access restrictions and 50-calendar bounds remain in place.
- **Administrator:** The native `SmquotestxtModel` continues to list and naturally sort only readable, basename-safe packaged quote text files. If the quote module folder is removed or inaccessible while Joomla builds an edit form, the `DirectoryIterator` exception is caught and the optional selector is returned as an empty list. Symlinks remain excluded.
- **Modules:** The namespaced `RquotesHelper` now validates the Joomla site timezone before calculating daily, weekly, monthly and yearly rotation. Valid IANA regions and numerical timezone offsets remain supported; malformed arrays, objects, control characters, overlong values and invalid timezone names fall back to UTC without emitting PHP 8 type warnings.
- **Tests and CI:** New standalone tests `.github/tests/joomla56_jsonfeed_selector_precedence.php` and `.github/tests/joomla56_admin_rquotes_module_compat.php` validate these behaviours. The `joomla5-6-jsonfeed-rquotes-compat.yml` workflow runs them alongside the existing JSON selector and quote file/configuration tests under PHP 8.2, 8.3 and 8.4. It also verifies PHP syntax, required `@version`, `@author`, `@copyright`, `@license` file tags and selected named-function PHPDocs. `JsonfeedModel` was added to the PHPDoc gate.

This is an incremental migration batch. Remaining legacy MVC classes and unmodified files still require their own review, and end-to-end installation testing on actual Joomla 5.4 and Joomla 6 sites is not covered by these isolated tests.

## Native navigation route and menu-field follow-up (10 November 2026)

- **Site route boundary:** `site/src/Helper/SiteRouteHelper.php` validates an explicit `view` value in both `view()` and generic `query()` calls. Only a bounded Joomla view identifier can be routed for `com_sportsmanagement`; arrays, booleans, path separators, fragments and empty view names are rejected with `InvalidArgumentException`. Joomla `Itemid` normalization and forced component/view authority are preserved.
- **Administrator navigation selector:** `admin/src/Field/JsmmenuitemsField.php` retains historical stored menu values and localized labels while documenting their handling through Joomla's native ListField API. Options without a corresponding native frontend view remain listed for existing module settings, but should not be routed to nonexistent views.
- **Navigation module:** `modules/mod_sportsmanagement_navigation_menu/src/Helper/NativeNavigationMenuHelper.php` adds native Joomla 5/6 routes for `allprojectrounds`, `jlxmlexports`, `leaguechampionoverview`, `rosteralltime`, `statsrankingteams`, `teams`, and `teamstree`. Roster links still require a selected team. Module/database, season, round and division selectors are bounded; invalid or corrupt `cfg_which_database` values do not silently choose a different database.
- **Not yet migrated:** `jltournamenttree` is a historical module option with an existing native model but no equivalent `site/src/View/Jltournamenttree` entry. The menu helper intentionally continues to omit that link instead of guessing a replacement; the correct native view/layout must be completed separately. The existing results/matrix legacy options also require a dedicated routing review.
- **Tests and CI:** `.github/tests/joomla56_native_navigation_route_contract.php` exercises the actual administrator form field, module link generation and site router with Joomla service stubs, including invalid parameters and missing team/project state. `.github/workflows/joomla5-6-native-navigation-routes.yml` runs it with the existing unknown-view regression on PHP 8.2, 8.3 and 8.4, lints modified PHP files, checks all four required file-header tags and runs selected-function PHPDoc coverage for the changed classes.

These changes are isolated routing regressions, not end-to-end installation or upgrade tests on Joomla 5.4 and Joomla 6 sites. Unmigrated legacy view/template bridges remain on the broader migration checklist.

## Native jltournamenttree site view and navigation follow-up (10 November 2026)

- **Native site MVC:** `site/src/View/Jltournamenttree/HtmlView.php` now supplies the missing namespaced frontend view for the historical `view=jltournamenttree` URL, matching the existing `JltournamenttreeModel`. The native dispatcher can select the Joomla 5/6 view without falling back to the global legacy view. The view accepts only a selected tournament/division-league project and clamps configured bracket dimensions, fonts and CSS colors before rendering.
- **Structured presentation:** `site/src/Helper/TournamentTreePayload.php` converts the existing model's bracket objects to bounded, JSON-ready initial team pairs, ordered round labels and integer-only scores. `site/tmpl/jltournamenttree/default.php` outputs escaped headings and safe non-executable JSON, not raw SQL-derived JavaScript fragments. The new read-only `site/assets/js/sportsmanagement-tournament-tree.js` renderer uses jQuery Bracket through Joomla's Web Asset Manager, inserts labels as text, and has a scoped stylesheet. The component manifest already packages the `site/src`, `site/tmpl` and `site/assets` directories.
- **Model and diagnostics:** The old `JltournamenttreeModel` methods now have detailed PHPDocs. Its compatibility score fragment accepts only bounded nonnegative integers/null; database exceptions are logged privately with generic frontend error feedback. Previously verbose debug output (team names and score arrays) is replaced with non-sensitive counts in Joomla's log.
- **Admin and modules:** The existing `jltournamenttree` option in `admin/src/Field/JsmmenuitemsField.php` now resolves through `NativeNavigationMenuHelper::getLink()` to the restored native frontend view, preserving stored module choices without sending users to an unrelated view.
- **Coverage:** `.github/tests/joomla56_tournament_tree_payload.php` and `.github/tests/joomla56_tournament_tree_native_view.php` exercise JSON escaping, safe scores, private diagnostics, native view preparation, rendered HTML, asset registration and invalid configuration. The earlier native-navigation route regression now includes the restored tournament destination. `.github/workflows/joomla5-6-native-tournament-tree.yml` runs these tests, PHP syntax, JavaScript syntax, all four PHP file-header tags and selected named-function PHPDocs under PHP 8.2, 8.3 and 8.4.

**Remaining:** The legacy tournament files remain for compatibility and template overrides; this batch does not promise feature-for-feature visual equivalence or end-to-end behaviour in Joomla 5.4/6 installations. Related legacy results/matrix display paths and other unported views still require dedicated migrations and real Joomla browser tests.

## Native matrix display, SQL scoping and navigation configuration (10 November 2026)

- **Site / matrix MVC:** `MatrixModel` now limits requested round metadata to the selected project, rejects match-result requests for a different project ID and applies the requested division (or immediate child) as a real SQL filter instead of a non-filtering LEFT JOIN. Matrix query failures go to Joomla's private error log with generic frontend feedback.
- **Site / native HTML:** `site/tmpl/matrix/default.php` replaces the historical matrix default that depended on removed `Factory::getApplication()` and concatenated unescaped HTML. The native `Matrix/HtmlView.php` no longer prioritizes the old default template. The new `MatrixPresentationHelper.php` validates and indexes project-team IDs, normalizes scores/decision results and preserves up to 20 fixtures per team pair as plain text. All team names, project labels, division labels and generated URLs are HTML-escaped in the native matrix. Optional roster links, matrix visibility, help text and division sections are supported. Stored team-name selectors are restricted to known public fields.
- **Current presentation limits:** The new default matrix displays a responsive plain-text cross-table; legacy per-match icons, Russian matrix formatting, rich result links, specialized export buttons and custom historical overrides have not yet been migrated with full feature parity. Existing old templates remain available on disk for explicit compatibility work, but are no longer used for the native matrix default.
- **Administrator / module:** The native `JsmmenuitemsField` keeps Joomla XML-defined options and labels, skipping duplicate bundled options. The navigation module checks the raw `cfg_which_database` URL parameter before routing, and uses its validated stored database selector only if the request parameter is absent. Corrupt arrays, strings and booleans are no longer silently converted by `getInt()` into another database connection.
- **Tests:** `.github/tests/joomla56_matrix_native_template.php` covers encoded names, links, division grouping, multi-match scores, decision and cancellation handling; `joomla56_matrix_project_scope.php` checks bound SQL identifiers, real division filters and private diagnostics. `.github/tests/joomla56_native_navigation_route_contract.php` now tests malformed raw URL selectors. `joomla56_admin_navigation_options.php` covers XML option precedence. The native matrix and navigation workflows lint PHP, verify all four PHP file tags, check named-function PHPDocs and run on PHP 8.2, 8.3 and 8.4.

End-to-end Joomla 5.4/6 installation, browser rendering and data-migration tests remain necessary. Additional results-ranking and results-matrix legacy combinations still require dedicated Joomla MVC migration.

## Native combined resultsmatrix frontend view (10 November 2026)

- **Site model:** `site/src/Model/ResultsmatrixModel.php` delegates read-only fixtures and team/division lists to the already scoped native `MatrixModel`. Missing project selections short-circuit before any queries. Result rows and the cross-table use the same bounded project/round/division database selection.
- **Site view and templates:** `site/src/View/Resultsmatrix/HtmlView.php` and `site/tmpl/resultsmatrix/default.php` replace the previously missing native combined view. Results are normalized by `MatrixPresentationHelper::fixtures()` with bounded decimal scores, and rendered in `site/tmpl/resultsmatrix/default_results.php`. The combined page reuses the existing native escaped `site/tmpl/matrix/default.php`, not the older global resultsmatrix/matrix scripts. Both sections remain visible via accessible heading links, ordered by the saved `what_to_show_first` menu option, without legacy jQuery tabs.
- **Menu/module compatibility:** The original `resultsmatrix` menu XML metadata is retained under `site/tmpl/resultsmatrix/default.xml`; old component navigation options continue to use `view=resultsmatrix` and are now backed by the new namespaced view. Existing navigation contract tests cover this view.
- **Tests:** `.github/tests/joomla56_resultsmatrix_combined_data.php` verifies missing-project guards, project/division delegation and safe score normalization. `.github/tests/joomla56_resultsmatrix_native_view.php` renders both real layouts and checks HTML escaping, saved panel ordering, missing projects and incorrect model injection. the extended `.github/workflows/joomla5-6-native-matrix.yml` runs both under PHP 8.2, 8.3 and 8.4 with existing matrix regressions, syntax checks, required file tags and selected function-level PHPDocs.

**Known limitations:** This is a safe read-only combined fixture list and cross-table. It does not yet reproduce legacy maps, live ticker controls, event icons, interactive tabs or full rich results formatting. The separate `resultsranking` view and installation/browser tests on actual Joomla 5/6 installations remain pending.

## Native combined resultsranking site view (10 November 2026)

- **Native Joomla MVC:** `site/src/View/Resultsranking/HtmlView.php` now supplies the missing namespaced `view=resultsranking` frontend presentation using the existing `ResultsrankingModel`. The matching native project/view dispatcher route and administrator/module menu option remain unchanged. The view opts out of historical presentation globals, jQuery tabs and JCE MediaBox.
- **Project-scoped sporting calculation:** `ResultsrankingModel::getCombinedData()` shares a validated project and project-owned round selection between `RankingModel` + `RankingCalculationAdapter` and the native `MatrixModel`. It rejects missing/foreign projects before loading matches or rankings, and falls back to an available project round if the supplied round belongs to another project. The adapter retains the legacy sport-specific ranking engine; this batch does not attempt to reimplement competition scoring rules.
- **Safe table output:** `site/src/Helper/CombinedRankingPresentationHelper.php` converts the adapter's current table into bounded display rows (division, rank, team, played, wins, draws, losses, points); unrecognized or nonnumeric statistic fields are replaced with dashes. The native `site/tmpl/resultsranking/default.php` and `default_ranking.php` display the table with escaped labels, while `default_results.php` reuses the native escaped `resultsmatrix` fixture sublayout. Both sections appear as accessible HTML, with the saved `what_to_show_first` order honored.
- **Menu metadata:** `site/tmpl/resultsranking/default.xml` preserves the old Joomla menu definition and its database, season, project, division and round selectors. The native navigation regression includes the restored `resultsranking` route.
- **Regression/CI:** `.github/tests/joomla56_resultsranking_model_contract.php` checks foreign-project short-circuiting, allowed-round fallback, database/division selectors, calculated standings and malicious score handling. `.github/tests/joomla56_resultsranking_native_view.php` renders both real native templates with escaped team/project/round labels, checks stored section order and verifies missing/wrong-model handling. `.github/workflows/joomla5-6-native-resultsranking.yml` runs PHP 8.2, 8.3 and 8.4 syntax/metadata checks, model and view contracts and selected function PHPDoc tests.

**Pending:** The separate native combined resultsranking table is intentionally read-only. Legacy interactive table variants, map integration, export controls, per-event icons and full display parity need later Joomla browser tests and dedicated migrations. The sport-specific ranking adapter still uses a historical calculation engine and requires real-world fixture coverage.

## Native resultsrankingmatrix triple frontend (10 November 2026)

- **Joomla 5/6 MVC:** `site/src/Model/ResultsrankingmatrixModel.php` extends the native `ResultsrankingModel` and `site/src/View/Resultsrankingmatrix/HtmlView.php` supplies the previously absent namespaced frontend view for the existing `view=resultsrankingmatrix` navigation target. This view is read-only and does not initialise global legacy presentation helpers, obsolete tab JavaScript or media lightboxes. The underlying ranking calculation still delegates to the historical sport-specific engine via `RankingCalculationAdapter`.
- **Single, consistent dataset:** `ResultsrankingModel::getCombinedData()` now also returns the project-scoped native `teams` and `results` records already fetched for its fixture list. The triple model reuses them for the matrix instead of fetching matches again. Both the ranking and the matrix use a round ID verified against the current project's round list; a selected positive division is checked against published divisions returned by the project-scoped `MatrixModel::getDivisions()` before the ranking calculation, rejecting unrelated division selectors rather than allowing them to reach the adapter.
- **Native layouts and menu:** `site/tmpl/resultsrankingmatrix/default.php` renders all three HTML sections with links to their section anchors. `default_ranking.php`, `default_results.php` and `default_matrix.php` reuse the existing escaped Joomla ranking, fixtures and cross-table templates through constant component-relative paths. The new `default.xml` offers database/season/project/division/round choices and a three-choice `what_to_show_first` list: 0 ranking first, 1 results first, 2 matrix first. Existing navigation links to `resultsrankingmatrix` now have an actual native Joomla View/Model/Template target.
- **Regression coverage:** `.github/tests/joomla56_resultsrankingmatrix_model_contract.php` checks project/round/division validation, score handling, the shared query count and published-division metadata. `.github/tests/joomla56_resultsrankingmatrix_native_view.php` renders all real native PHP templates and tests escaped project/team/round labels, link encoding, all three menu orders, missing-project guards, wrong-model rejection and XML menu layout structure. The existing `joomla56_resultsranking_model_contract.php` now also prevents calculating standings for foreign division IDs. The navigation contract and selected named-function PHPDoc inventory include this route and model/view.
- **CI verification:** `.github/workflows/joomla5-6-native-resultsrankingmatrix.yml` passed on PHP 8.2, 8.3 and 8.4 (GitHub Actions run 42896153562). The existing native resultsranking workflow passed after the shared model adjustment (run 42896115755). Native navigation routing (run 42896115391), function PHPDocs (run 42896115042) and global PHP metadata audit (run 42896153435) also passed for the corresponding code.

**Not yet validated:** End-to-end installation/browser operation with Joomla 5.4/6, rich interactive three-view tabs, enhanced match report/event icons, full sport-specific legacy table variations, map/export functionality and historical template override parity. The native resultsrankingmatrix layout provides secure, accessible read-only results, standings and matrix; it does not claim complete legacy visual or functional parity.

## Native UEFA five-year coefficient presentation (10 November 2026)

- **Site frontend:** Added `site/tmpl/uefawertung/default.php` for the existing namespaced `Uefawertung/HtmlView.php`. The previously selected historical view template relied on `sportsmanagementHelper`, `sportsmanagementHelperHtml`, `JSMCountries`, an obsolete image/modal popup and old global template-path registration. The new Joomla 5/6 layout renders an accessible responsive country/season/total table using only plain data, a native year-select and HTML-escaped strings. It preserves the view's active menu title and URL.
- **Menu layout:** `site/tmpl/uefawertung/default.xml` provides the native Joomla menu item definition and retains the historic `coefficientyear` field. The isolated view regression also verifies the XML field when DOMDocument is available.
- **Year selection:** `Uefawertung/HtmlView.php` now validates the selected season against the native model's available seasons before requesting coefficient points. Invalid, malformed or unrelated season selectors produce an empty dataset instead of being forwarded to SQL. Year labels/IDs are bounded and escaped in the view. The original `UefawertungModel` continues to provide aggregated five-season totals and private exception logging.
- **Security and limits:** Country labels, numeric coefficient cells, season headings, menu titles and URLs are encoded for HTML. A maximum of 150 offered coefficient years and 300 displayed country rows bounds response size. Historical flag icons and modal images remain intentionally omitted until migrated to native media helpers. The read-only table does not claim complete visual parity with the old layout.
- **Tests:** `.github/tests/joomla56_uefa_native_view.php` exercises the real native template with malicious country/year/menu strings, valid and invalid season choices and an incompatible MVC model. `.github/tests/joomla56_site_uefa_error_privacy.php` continues verifying that database SQL details remain private. The new `.github/workflows/joomla5-6-native-uefa-table.yml` runs file lint and four header tags, both regression scripts and selected function PHPDoc checks across PHP 8.2, 8.3 and 8.4.

Actual installation/browser compatibility with Joomla 5.4 and 6, migration of remaining ranking-all-time/tournament-bracket layouts and historical presentation overrides remain pending.

## Read-only frontend project selection and administrator write guards (14 November 2026)

- The native frontend project model now checks the selected project when resolving divisions and descendants. Invalid or foreign-project division roots cannot influence the team list. Favourite-team IDs are parsed strictly rather than partially cast from malformed database values.
- Resolving the effective frontend round no longer updates `current_round` during an anonymous page view. Automatic round selection remains available as display data; persistent updates belong to an explicit, authorised administrator operation and should be tested separately before final release.
- The administrator Project model now checks component permissions for direct calls to quick save, league-champion toggles, project copying, deletion and dependent-record cleanup. Bulk project IDs are validated without partially converting untrusted strings or arrays.
- Independent PHP 8.3/8.4 regressions cover project ownership, read-only round reads and direct administrator write denial. Additional integration tests on real Joomla 5 and Joomla 6 installations are still required.

## Further native frontend and backend hardening (14 November 2026)

- The native iCalendar model now binds project, team, division and playground selectors. It constrains season-team joins to the requested project and season, and constructs route slugs and display times in PHP without MySQL-specific CONCAT_WS or DATE_FORMAT calls. Its exception logs contain only the exception class, not private SQL or database credentials.
- The native site ImagehandlerModel now documents all named methods and restricts the selected files to supported images located within the canonical component media root. File and directory symlinks cannot escape this root. Invalid folder selections fail closed instead of showing the media-root listing.
- The administrator Projects list model now turns failed season/league lookups into a generic Joomla model error and a sanitized class-only log message, preserving private database diagnostics.
- Isolated regressions cover these changes under PHP 8.3 and PHP 8.4. They do **not** replace installation, web server, upgrade or actual Joomla UI integration tests, which are still outstanding.

## Round reader, backend image model and module privacy (14 November 2026)

- The native `ProjectRoundReader` now computes selected rounds without persisting administrator-managed project state during frontend reads. The legacy `persist` argument remains accepted but does not enable writes. MySQL-only `INTERVAL`/`CONCAT_WS` expressions were replaced with bound UTC cutoff parameters and PHP slug generation.
- Administrator image-field assignments now validate component edit permission, record IDs and local image filenames. Image browsing resolves real directory and file paths, preventing symlink escapes, and model exceptions are not reflected in user responses or logs.
- The UEFA coefficient and TrainingsData module helpers now log only database exception classes. UEFA database selectors are validated before a resolver call, eliminating malformed-selector fallbacks to unintended data sources.
- Regression checks cover these changes on PHP 8.3 and 8.4; installed Joomla integration checks and release migration work remain outstanding.

## Native dispatchers and repeatable calendar assets (14 November 2026)

- The site and administrator component dispatchers now document each named routing method with its task, input constraints, return value and migration fallback behaviour. Their file headers retain `@version`, `@author`, `@copyright` and `@license`.
- The native GCalendar module dispatcher registers CSS/JavaScript assets only if absent from the Joomla WebAssetManager registry, then activates them for every rendered calendar instance. The module-specific script options remain keyed to the Joomla module ID.
- The all-PHP-metadata workflow now runs the named-function PHPDoc gate and PHP syntax lint on the two component dispatchers and GCalendar dispatcher, plus a standalone multi-instance asset reuse regression. Full Joomla 5.4 and Joomla 6 installation/browser tests are still pending.

## Administrator MVC factory PHPDoc and extension-name type safety (14 November 2026)

- All fifteen methods of the native-first administrator `SportsManagementMVCFactory` now describe their purpose, routing constraints, parameters and return values, including its retained site/admin legacy controller, model, view and template lookup paths.
- The legacy extension directory list rejects non-string values before regular-expression validation. Invalid array/object records no longer trigger PHP 8 warnings or conversion errors when resolving administrator MVC fallbacks.
- A framework-independent regression exercises the extension list with valid and malformed registry values. The all-PHP-metadata workflow also performs syntax lint and the descriptive PHPDoc audit on the MVC factory; installed Joomla integration checks remain outstanding.

## Site SEF router method documentation (14 November 2026)

- The modern site router now documents its constructor and all named helper methods, including menu candidate selection, allowed route views, positional parameters and scalar input handling. Its existing Joomla 5/6 URL-building behavior remains unchanged.
- The migration metadata workflow checks the router's descriptive function PHPDoc and PHP syntax. Existing SEF route regression workflows remain in place; installed Joomla/browser testing is still outstanding.

## Administrator League image selector: missing document (14 November 2026)

- The shared `ImageSelectHelper` previously resolved a separate `SiteApplication` even when an administrator field was rendered. The backend application could therefore receive a null document from that unrelated frontend instance, leading to `method_exists(): Argument #1 must be object|string, null given` when a league form used the image selector.
- The helper now uses the actual Joomla 5/6 running application (`Factory::getApplication()`), restricted to site and administrator clients. Inline image-select JavaScript is registered only when an HTML document exists; missing or non-HTML documents no longer cause a fatal exception. Frontend modal paths still point into the administrator image handler, while backend modal paths use the active backend base URL.
- The helper and both native/compatibility administrator fields now have descriptive method PHPDoc and retain the required four file header tags. A standalone test covers null documents, active administrator documents, both field classes, frontend upload URLs and unsupported clients. The all-PHP-metadata workflow runs it with lint and PHPDoc checks. Installation tests on Joomla 5 and Joomla 6 remain required.

### Image selector CI follow-up (14 November 2026)

- Reattached descriptive PHPDoc immediately before the JavaScript builder method and kept a distinct PHPDoc on the shared current-application resolver. The old helper migration gate now permits the Joomla 5/6-supported `Factory::getApplication()` specifically for this cross-client image selector, while keeping its original guard for client-specific helpers.
- The Clubicons website-link security test now recognises the typed `is_string($website)` validation call already used by the native module. No Clubicons production logic was changed.

## Shared image selector and multi-instance Ranking stylesheet (14 November 2026)

- The administrator's historical `ImageselectField.php` now loads the canonical `ImageSelectField.php` instead of declaring a second PHP class that differs only by case. Both legacy entry points can be loaded together without class redeclaration errors, and copied/original image fields retain their submit names.
- The shared site image folder helper now rejects non-string, non-integer, empty, traversal, malformed and oversized legacy event folder names before building upload/delete directory paths. Explicitly mapped league, team and club folders retain their original paths; safe unknown event folders continue to resolve below `events/`.
- The native Ranking module activates its stylesheet on every render but registers it only once per Joomla WebAssetManager document, preventing duplicate asset declarations when two Ranking modules appear on the same page. A dedicated PHP regression covers two registrations, and the existing image selector regression now tests both case variants in one process plus malformed folder types.
- New CI assertions lint the changed PHP files and verify descriptive PHPDoc; Joomla 5/6 installation and browser integration testing remain pending.

## Native administrator League editor privacy and script reuse (14 November 2026)

- The native administrator league edit view now documents all six named methods, including load/bind behavior, optional forms, asset registration and application resolution. Joomla form factory failures and model error strings can include SQL statements; these are no longer exposed in backend alerts or unhandled model exceptions. Logs retain exception classes or model error counts only, while the UI displays a generic translated warning.
- League editor JavaScript is registered only once per HTML document, retaining its `core` and `form.validate` dependencies for repeated editor renders.
- A PHP 8.3 CI regression covers optional forms that throw SQL-bearing exceptions, model error redaction, and two script activations on the same Joomla document. Full installed Joomla UI testing is still pending.

### CI follow-up: League and Ranking view contracts (14 November 2026)

- The isolated League view test now uses the untyped return signature of the Joomla-compatible base view stub, avoiding a PHP method-declaration mismatch unrelated to the production code. The older League workflow now checks WebAssetManager `assetExists`, `registerScript` and `useScript` instead of the removed `registerAndUseScript` call.
- A historical Ranking workflow had an incorrectly escaped PHP namespace grep that could never match the actual single-backslash `use` statement. It now verifies the real namespace spelling.

## Backend Matches: ProjectModel protected container fix (14 November 2026)

- The Matches administrator view uses the project model to read the selected project's metadata and `backend_matches` template settings. In `admin/src/Model/ProjectModel.php`, the static database resolver previously called `self::backendApplication()->getContainer()` (line 907), which invokes Joomla's protected `CMSApplication::getContainer()` and causes a fatal error. The model now obtains `DatabaseInterface` from the public Joomla `Factory::getContainer()`, validates its type and preserves the SportsManagement database-selector behavior.
- The application-container CI scan now also rejects calls via `self::backendApplication()` and similar static resolver patterns. A standalone PHP test exercises the public database lookup, a Matches-style `getProject()` call, the league/season selector and invalid container services; it is integrated into the all-PHP-metadata workflow with PHP lint and function PHPDoc validation.
- No database migrations are required for this correction. Validation on an installed Joomla 5 or Joomla 6 administrator remains necessary.

### Updated legacy CI contracts for ProjectModel database resolution

Three older Joomla 5/6 workflow gates (project/playground models batch 32; compatibility batches 680 and 665) still required the now-removed protected `backendApplication()->getContainer()` call or banned every `Factory::` use. Their checks have been updated to require exactly one public `Factory::getContainer()->get(DatabaseInterface::class)` access, continue rejecting deprecated `Factory::getApplication()`, and explicitly forbid the protected application container call. Unrelated project, Ical, module and playground checks remain intact.

## Native backend Matches: repeatable assets and safe diagnostics (14 November 2026)

The administrator Matches view now registers its fixed form CSS and matches.js only when absent from the shared HTML WebAssetManager; it activates both on every render and skips non-HTML documents. The original core JavaScript dependency is preserved. The Matches view no longer exposes raw model errors, which may contain internal SQL or database details: it logs only their count and displays Joomla's generic translated message. All nine named view methods now have descriptive PHPDoc. A PHP regression tests two renders, missing/non-HTML documents and SQL-bearing error records, and the all-PHP-metadata workflow runs that test and PHP lint/PHPDoc checks.
\n## Club history, administrator action logs and module navigation (14 November 2026)\n\n- **Site:** The native ClubHistoryPresentationHelper now has detailed PHPDoc on all seven named methods, including return contracts and recursion safeguards. Successor histories place nested predecessor lists inside the associated parent list item, rather than after a closed list item; link labels remain HTML-escaped.\n- **Administrator:** ActionLogHelper now validates complete positive entity and actor IDs before recording Joomla action logs. Malformed imported arrays, booleans, partially numeric identifiers and integer overflow are rejected rather than being partially cast and attributed to another record or user. Positive decimal strings, including leading zeros, are supported. Both named methods are documented.\n- **Modules:** The native Navigation Menu helper validates the stored start view and Joomla Itemid before exporting template data. Invalid arrays, paths and partial numbers fall back to safe defaults; saved native view names and legitimate zero-padded menu IDs continue to work. Both new normalisers include descriptive PHPDoc.\n- **Regressions:** The framework-independent `.github/tests/joomla56_club_history_log_navigation_regression.php` exercises nested club markup and cyclic relations, valid and invalid action-log IDs, and navigation parameter normalisation. The all-PHP-metadata workflow lints the touched PHP and runs the named-function documentation audit. Installed Joomla 5.4/6 integration tests remain outstanding.\n\n## Native match events, extra-field copy paths and New Project log privacy (14 November 2026)\n\n- **Site:** The MatchEventPresentationHelper now documents all ten methods with purpose, input and output contracts. The public render boundary drops non-object match events, event types and substitutions before typed callbacks and rendering; missing project-team IDs no longer absorb events stored against team zero. Existing event labels and person-name escaping remain intact.\n- **Administrator:** The ExtraFieldsSaveHelper increments only existing, completely decimal save-as-copy counters within PHP's integer range. Missing, malformed and overflowing counters are left unchanged; literal zero directories, empty segments and trailing slashes are preserved. The copy-path method has expanded descriptive PHPDoc.\n- **Modules:** The New Project article writer no longer logs raw Joomla content-model exception messages, which can include SQL queries, paths or credentials. Its dedicated logging method records only the exception class and validated project ID, while retaining the generic AJAX error contract and detailed PHPDoc.\n- **Tests:** `.github/tests/joomla56_site_admin_module_event_paths_logs.php` covers malformed event lists, zero team IDs, valid/invalid copy counters and SQL-bearing exception privacy, and is integrated with PHP lint and named-method documentation checks in the all-PHP-metadata workflow. Complete Joomla 5.4/6 installation and browser validation remains necessary.\n\n### CI compatibility contract follow-up (14 November 2026)\n\n- The Club controller now reads posted club data via `getApplication()->getInput()`, avoiding its legacy `$this->input` property.\n- Four older GitHub Actions contracts were realigned with the already-active Joomla 5/6 implementation: they permit preserved contributor attribution, validate the New Project database selector without collapsing valid nonzero selections, require Joomla 5.4-compatible `createQuery()`, and test the Nominatim/HTTP image helper separation from ClubModel. The club view selector check also recognises the actual multiline `HTMLHelper::_('select.genericlist')` usage.\n- The extra-field error fixture now rejects SQL error details and credentials in application logs while checking that error classes are retained; its previous requirement to log a database password conflicted with the production privacy guard.\n- These changes correct stale CI expectations rather than removing the functional PHP lint and regression checks.\n
## Published project navigation, installer error privacy and Count Record (14 November 2026)

- **Site:** ProjectNavigationHelper now limits previous/next routes to published projects in the same league and rejects oversized project names. The existing parameterized name/ID ordering and platform-neutral ID:alias slugs remain intact.
- **Administrator:** GithubinstallModel handles thrown downloader failures as well as extraction failures, resets stale extraction state, logs only exception classes and displays generic Joomla messages instead of exposing internal archive URLs, tokens or paths. The existing controller CSRF and administrator rights checks are preserved.
- **Modules:** CountRekordHelper now distinguishes true zero match counts from null, false, malformed and overflowing COUNT(*) results. Unavailable counts suppress module output and emit sanitized diagnostics rather than incorrectly reporting target completion.
- **Regressions:** Added \`.github/tests/joomla56_project_navigation_visible_count.php\` and expanded GitHub installer tests for credential-bearing exceptions. The all-PHP-metadata workflow lints the changes and checks descriptive PHPDoc. Real Joomla 5.4 and Joomla 6 installation/browser verification is still pending.

## Extended site form paths, administrator image import and training rows (14 November 2026)

- **Site:** The frontend ExtendedFormHelper now verifies that the resolved XML path stays inside the component's real extended-form asset directory, rejecting external symlink targets as the existing administrator helper already does. The extended-form fixture covers this case.
- **Administrator:** The SmimageimportsController now rejects absent Joomla identities before ACL checks and never echoes raw model error text to administrators. SmimageimportModel validates and deduplicates at most 100 positive selected picture IDs without nested-value integer coercion; runtime failures are reported using a generic translated error and sanitized exception-class server logging. Repeated PHPDoc blocks have been consolidated into detailed descriptions.
- **Modules:** TrainingsDataHelper now filters non-object query rows, replaces nested place/note values with empty text, and defaults malformed numeric training times/weekdays to zero before rendering. The existing PHP 8.3/8.4 regression test exercises these cases.
- **Follow-up:** Native Joomla 5.4/6 installation/browser validation and a wider migration audit remain outstanding.

### Administrator image-import input/runtime regression (14 November 2026)

The image-import model now rejects nested, non-scalar and oversized picture names, folder names, destination directories and archive filename parameters without PHP 8 array-to-string warnings. A framework-free regression fixture covers administrator CSRF and permission checks, strict selection IDs, malformed POST fields, sanitized network exceptions and safe controller messages. The all-PHP-metadata GitHub Actions gate runs the fixture, PHP lint and named-function documentation checks.

## Backend match date save: missing global sportsmanagementHelper (14 November 2026)

A real administrator save attempted to instantiate the legacy `JSMModelAdmin` and failed at `admin/libraries/sportsmanagement/model.php:122` because `sportsmanagementHelper::getDBConnection()` was not loaded. All three legacy base model constructors now use the namespaced `LegacyModelDatabaseHelper`, which obtains Joomla's default database via DI and retains the verified external database selector. The legacy base save code uses the native date, action-log and extra-field helpers instead of the removed global class. The historical `admin/models/match.php` routes its match dates, timestamps and project-timezone conversion through `SportsManagementDateHelper`, so ordinary saves and quick-date edits no longer depend on that global class. An isolated regression instantiates all legacy model variants and the legacy match model without defining `sportsmanagementHelper`; it verifies date conversion and the configured database selector. Complete Joomla 5.4/6 installed-browser validation is still necessary.

### Legacy match PHP file-header and compatibility gate correction (14 November 2026)

The canonical PHP opening tag in `admin/libraries/sportsmanagement/model.php` was corrected from uppercase `<?PHP` to `<?php` for the strict file-level PHPDoc validator. Older compatibility workflows are being updated to reflect the already-migrated Joomla administrator identity, component database resolver and current PHP date-save paths, including robust shell quoting. The isolated legacy model/date runtime test remains in GitHub Actions.

## Backend round matches: missing Mannschaft selector options (14 November 2026)

When games have missing division assignments or are played across divisions,
`default_4_matches.php` previously requested an absent `teams_` array key,
while the native Matches view had built `teams_0` (or another division key).
All three selectors (home team, away team and team referee) now use the
same `HtmlView::teamOptionsForMatch()` resolver as the view's list builder.
The view always provides `teams_0` with the complete set of project teams;
division-specific lists are used only when both sides share a valid division.
Missing, incomplete or malformed division lists fall back to full project
teams, preserving team labels and previously selected project-team IDs.

The existing Matches view regression now exercises NULL division IDs, matches
across divisions, shared divisions, missing list keys and malformed options.
The central PHP metadata workflow lints the legacy template and runs the
regression alongside the Matches asset/privacy tests. A real installed Joomla
administrator round-list smoke test remains outstanding.

## Club editing: invalid SportsManagement image folder type (14 November 2026)

The club edit form could throw `Invalid SportsManagement image folder type` from `ImageSelectHelper::legacyEventFolder()` because `ClubModel::getForm()` dynamically changed Joomla media inputs to the SportsManagement `imageselect` field without setting `targetfolder`. The field then passed an empty type into the strictly validated folder mapper. Each club logo and home/away kit field now receives an explicit command-safe folder alias plus its existing media directory, in both `admin/forms/club.xml` and the native `ClubModel`. The dedicated `clubkits_home`/`clubkits_away` aliases map to the actual `clubs/trikot_home` and `clubs/trikot_away` directories; older `clubs_trikot_home`/`clubs_trikot_away` mappings are retained for legacy callers. Existing folder traversal and malformed input rejection stays in place. CI tests both the administrator form under `imageselect` and `media` options and actual backend upload/browse links.

## Administrator player and league image folder selection (14 November 2026)

The player edit model switched picture fields to the configured imageselect field without setting targetfolder; absent media configuration also produced a field type of "0". PlayerModel and its XML now use targetfolder="persons" while preserving the native Joomla Media directory and placeholder, and unknown/blank tool settings safely fall back to Joomla's "media" field. The league picture form now explicitly declares targetfolder="leagues" for custom selectors. A self-contained PHP 8 regression checks both configured media modes, absent/malformed settings, form-load failure, and both XML files; it runs in the all-PHP-metadata workflow.

## Team, playground and club image field configuration fallbacks (14 November 2026)

The team, playground and club editor models now whitelist only the two supported Joomla component image field types ("media" and "imageselect") and fall back to native Media when a saved setting is empty, "0" or unrecognised. The forms retain the existing validated image-handler target folders (teams, playgrounds and the club-specific folders). A new isolated PHP regression tests the team and playground form settings across both valid and multiple invalid modes, checks their XML folder aliases and exercises form-load failure; the existing club form test also now covers invalid settings. The all-PHP-metadata gate lints and runs these tests.


## Match report layout consolidation (20 December 2026)

All 27 historical PHP layouts in `site/views/matchreport/tmpl/` now delegate to their single native implementation in `site/tmpl/matchreport/`. The existing legacy HTML view alias and layout names stay available. Native event tabs use the Joomla Bootstrap 5 tab asset with the correct initial active panel and keyboard-accessible buttons; the ticker and substitutions share a stable, local sorting service that does not change match event objects. Timeline events use direct anchors rather than a global inline JavaScript function. The playground animation loads through Joomla's Web Asset Manager, is scoped to the current lineup, respects reduced motion and retains visible players without JavaScript. Match statistics reuse the native view's request context. CI lints both layout directories and tests ordering, layout delegation, anchors and animation. The optional timeline graph and external/template overrides still require separate runtime review; structural migration does not imply complete functional testing.


## Administrator Projects: permanent delete and transactional cleanup (20 December 2026)

- The native Projects list now exposes a permanent `projects.delete` action, separately from the trash action. It uses Joomla's toolbar confirmation and list selection and is visible only to a signed-in user with component `core.delete` permission.
- The controller verifies the POST token and authenticated identity, then validates and deduplicates positive posted project IDs before delegating to Joomla's existing list delete operation. The model rejects malformed selections, unavailable projects and records checked out by another administrator. Existing dependent-data cleanup and Joomla's event-aware project deletion share a single transaction on the resolved database; failures roll back for transactional tables and no longer return SQL details. The selected project context is cleared only after a successful deletion of that project. The historical standalone cleanup entry point remains available.
- The Projects workflow now tests the toolbar, forged requests, permission and selection checks, native delegation, successful cleanup and failed/vetoed/partial deletion on PHP 8.3, 8.4 and 8.5. Real deletion on a Joomla installation and historical nontransactional database engines remain outside this isolated fixture.
- Follow-up to the previous match report batch: the dedicated match report workflow and real installation smoke test passed, while seven metadata gates and the focused rendering fixture failed. The new event ordering service now supplies all required attribution tags, and the isolated template smoke fixture supplies the native view's application property instead of a legacy Factory shim.


## Competition layout consolidation (20 December 2026)

- The ten views `results`, `ranking`, `matrix`, `rankingalltime`, `rankingmatrix`, `eventsranking`, `statsranking`, `statsrankingteams`, `resultsranking` and `resultsmatrix` now have one native implementation per historical PHP layout. 55 additional entry points under `site/views/*/tmpl/` became guarded, direct `require` bridges to `site/tmpl/`; 9 already used that structure. The new regression validates all 64 entries and lints the historical and native directories.
- Results editor interactions are now loaded through the HTML view's Joomla Web Asset Manager for edit layouts only. The scoped script selects an edited match, safely skips disabled rows and keeps the select-all checkbox (including its indeterminate state) synchronized. No inline script is required.
- The combined ranking/matrix layout uses the injected site application and prepares MediaWiki publication data only after a permitted POST request with a valid token. Ordinary page views no longer format that unused export. Both ranking views reuse an existing registered export script rather than replacing it.
- The standalone PHP and JavaScript regressions cover all bridges, normal ranking/matrix rendering without the export dataset, denied wiki publication, and multi-form result selection. The configured MediaWiki network publication itself, historical display-style visual parity and custom template overrides still require separate installation testing. The layout consolidation does not remove sport-specific ranking engines or claim complete Joomla 5.4/6 functional parity.


## Frontend PHP layout single-source consolidation (20 December 2026)

- The remaining 57 historical frontend PHP layout entry points now contain only a Joomla guard and direct delegation to their native counterpart. All 314 historical `site/views/*/tmpl/*.php` files use a single native implementation in `site/tmpl/`, including shared layouts, predictions, teamplan, tournament and exports. The existing names remain available for compatibility; no files or menu descriptors were deleted.
- Both historical Teamplan display styles now use the native view's validated team, season and database context, prepared match events/substitutions, shared logo and optional comments helpers, and the existing delegated accessible event toggle instead of legacy global model calls. Shared map and section headers use the site application context; the tips and warnings no longer branch for pre-Joomla-4 icon styles.
- The new PHP 8.3/8.4/8.5 workflow verifies every historical PHP entry point, lints the native and compatibility layouts, and guards those presentation contracts. This is path and source consolidation, not a feature-parity assertion: some native prediction, map, extended-data and tournament layouts are more compact than their historical implementations. Custom overrides, external maps, comments integrations and all display configurations still require runtime verification. Six XML-only historic menus remain a separate compatibility decision.

Follow-up: the full layout bridge matrix passed on PHP 8.3, 8.4 and 8.5. Eight older checks still inspected implementation details in compatibility files. Their assertions now follow the native implementation, including image POST/CSRF checks. The already-modernized assignment popup and tip/warning layouts were moved into their native paths to preserve their asset, markup and escaping behavior. A direct prediction entry partial is now guarded by the authenticated identity and the native view's membership authorization, with an isolated negative-render regression.


## Administrator layout compatibility consolidation (20 December 2026)

- All 268 historical administrator PHP layouts now contain only the Joomla guard and direct delegation to a native layout. 42 entry points were simplified; one existing explicit alias for the distinct historical match-details subform continues to point to `admin/tmpl/match/edit_matchdetails_legacy.php` instead of silently substituting the newer full-editor fieldset. The other 267 use their same-name counterpart. No historical PHP files were removed.
- Native list partials initialize their own missing state/user/sorting/permission context and reuse already prepared parent context. Native match subforms prepare the required fields and relation IDs when loaded directly. The DFB import layouts retain shared list-header/footer paths and use the Joomla Date class. Historical alias suffixes remain available.
- The new PHP 8.3/8.4/8.5 gate checks all 268 entry points and tests direct list and match rendering with an isolated state/form fixture. Existing popup and table compatibility assertions were aligned with native match statistics templates and the central table alias loader. The previous frontend matrix, installation package, real installation smoke and reduced installation checks passed on commit 0277f386; four historical workflow assertions still needed this follow-up. Complete runtime feature parity, database-specific configurations, optional integrations and template overrides are not implied by this structural milestone.

Follow-up: the administrator PHP matrix passed under 8.3, 8.4 and 8.5, as did all four repaired workflow assertions from the frontend batch. The installer structure audit now also verifies the exact native bridge destination for every historical site and admin PHP layout. Eight newly triggered older workflows were aligned with current native layout aliases, the public Joomla database container and central MVC aliases. The native altered-decision partial delegates fieldset rendering to Joomla, preserving the form's declared `showon` conditions rather than manually rendering labels and inputs or requiring obsolete inline scripts. The new isolated test exercises this delegation; a browser interaction is still required to confirm all field visibility behavior.

The deeper structure scan also found eleven duplicate prediction PHP layouts under `site/src/View/*/tmpl`, outside the original 314 historical frontend files. These now delegate to the same `site/tmpl` implementations, including the authorized prediction-entry partial. Both the frontend gate and installer audit cover this extra group (593 compatibility layout entry points overall). The existing prediction fixture now checks delegation rather than requiring identical duplicate implementation bytes.

## Related frontend MVC models and database context (21 December 2026)

- Twelve direct secondary-model constructions across eight native frontend views (Clubplan, Clubinfo, Player, Nextmatch, Ranking, Rankingalltime, Teamplan and Results) now delegate to the component's Joomla MVC factory through a shared, type-checked `SiteModelFactory`. The factory requires the active site client and a native model of the expected class, and explicitly binds the caller's validated database mode.
- PlayerStatistics, RankingalltimeCalculator, Matchreport and the three combined results/ranking/matrix models use the same factory for their eight additional delegated readers. The all-time ranking calculator no longer loads its reader manually or replaces an explicit database selection with filtered request input. Combined views preserve their existing injected-model test seams and sports-specific ranking adapter.
- The common native site model exposes its effective database mode to delegated readers. Matchreport clears its cached match and related statistics/readers on explicit database rebinding. The historical ranking adapter's selector stays aligned with the combined native model.
- The dedicated PHP 8.3/8.4/8.5 gate checks the factory contract, strict database modes, wrong client/component/model rejection, all migrated call sites, and existing combined-view and ranking presentation regressions. Historical model aliases, sport-specific ranking engines, custom overrides and other still-direct MVC constructions remain for subsequent review. An installed Joomla 5/6 runtime and alternate-database feature test are still necessary.

## Related frontend models: compatibility facades and result write scope (21 December 2026)

- The remaining 25 direct related-model constructions in the frontend player, project, ranking and match-report compatibility facades and native Person, Teaminfo, Jltournamenttree, Results and ResultsEdit models now use the shared Joomla MVC factory. Six repeated manual native model-loading blocks and the match-report facade's top-level model loader are removed. Historical aliases and their guarded bootstrap entry points remain available.
- The factory accepts an explicit database mode or validates the raw request when a legacy caller has not provided one. Additional constructor configuration is retained while related model creation explicitly ignores Joomla's automatic request state. Player compatibility caches are reset on database rebinding. Tournament-node reads use the caller's selected project and database mode.
- Compact results edits delegate access checks through the native factory using the writer's effective mode, then bind the access model to the identical already-authorised writer connection. This prevents independent external database fallback from authorising a write against a different connection. Project and match membership checks and result field guards remain unchanged.
- The PHP 8.3/8.4/8.5 regression gate covers the related-model factory with implicit and explicit modes, configuration handling, same-instance connection binding, direct-write ACL checks and the existing layout/alias regressions. Real installed Joomla 5/6 feature coverage, sport-specific ranking engines, backend relation operations and third-party integrations remain separate migration work.

Follow-up: an exact current-tree scan of all 200 PHP files in `site/src/Model` and `site/src/View` located one additional direct model construction in the iCal RawView. It now obtains the EventModel through the shared site factory, including the validated implicit database mode. The gate now rejects direct literal model constructions throughout those two directories. Legacy class aliases, dynamically constructed models outside this scan, and the guarded tournament-bracket dependency include are not removed. Older CI contracts and fixtures now follow the native factory, current administrator alias bridges and media-root resolution; the missing ResultsModel method description was completed.


## Related administrator form models (21 December 2026)

- The shared AdministratorModelFactory now accepts the exact operation database for native form models as well as native list models. An already injected MVC factory can be reused without booting the component again. Both entry points validate the expected model type and bind the resolved connection.
- Five related model calls now use the shared contract: position-event and position-statistic writes, project-team match deletion and training-data saves, and the project-team editor's related team reader. The project-team editor now obtains the form model's resolved database directly without the historical table `getDbo()` accessor; its season-team table is explicitly bound to that same connection. Existing access controls, transaction boundaries and Joomla MVC creation remain in place.
- The administrator database-choice regression exercises both entry points with local and external operation connections, checks the request-independent factory configuration and rejects an unexpected form model. The real Joomla installation and external-database transaction scenarios still require runtime verification. Other import-specific factory calls and the legacy functionality described above remain separate migration work.


Follow-up: the real installation matrix detected a PHP inheritance conflict with RoundModel's historical private static getSportsManagementDatabase method. The new resolved connection accessor is now scoped to ProjectteamModel as getProjectteamDatabase(); the shared base no longer declares the conflicting name. The database fixture loads both models together and asserts the exact project-team connection. The projectteam workflow also follows the current native Date and central model alias contracts.

## Administrator import MVC dispatch (21 December 2026)

- DBB, DFB.net player, LMO, ProfiLeague, SIS and XML import controllers now use the shared AdministratorModelFactory. The factory checks the administrator client, component MVC service, native class type and request-independent construction.
- Import permission, CSRF, file staging, session state and payload controls remain unchanged. The importer regression uses the actual shared factory and checks client/component and model configuration; existing historical workflow assertions now follow the central controller aliases.
- The previous commit had 48 successful workflows, one skipped and three failed (including both practical installation matrices). The corrected code and the additional importer migration require a new runtime test run; there is no completed new test result yet.


## Administrator related MVC dispatch completion (21 December 2026)

- The previous commit [51c277e4](https://github.com/diddipoeler/sportsmanagement/commit/51c277e4e137efdab825f82b524a3bb0d555d63c) completed 53 workflows successfully and skipped one; the standard package, practical Joomla 5/6 installations and reduced package installations passed. These results belong to that commit, not this new batch.
- An exact scan of the 353 PHP files in `admin/src/Controller`, `admin/src/Model` and `admin/src/View` located the remaining direct related-model MVC factory calls in eight files. The XML export controller, age-group maintenance, DFB.net import, club list, LMO, DFB.net, XML and JoomLeague import views now use the shared typed AdministratorModelFactory. The DFB.net writer and season lookup bind to the importer's existing database; club, season and association models bind to the club list database and the selected country is passed as explicit association filter state. XML import lookup models ignore unrelated request state.
- The existing administrator factory gate checks that direct `->createModel()` calls do not return in these three native directories. The XML export ACL fixture now verifies the factory inputs and rejects an unexpected model type. The older targeted gates use the current central alias and factory contracts. No routes, compatibility bridges, schema or import payload handling were removed.
- Installation and regression tests for this batch are pending. Structural path coverage is not a guarantee of complete feature parity: custom overrides, external database configurations, all supported sport and prediction modes, complex relation workflows, third-party integrations and Community Builder extensions still need functional verification.

Follow-up: PHP lint succeeded for the eight changed production PHP files and the related administrator model factory test passed. The first run exposed five existing undocumented LMO view methods and a historical club editor gate still expecting the database resolver in the view instead of the native ClubModel. Added the method descriptions and updated that assertion to check the native model and its related read methods. Fresh validation is required for the follow-up commit.


## Frontend related-model dispatch completion (21 December 2026)

- The preceding commit [586ff54](https://github.com/diddipoeler/sportsmanagement/commit/586ff54f4777cf144b394a45228df2746ed78bb5) completed 43 successful workflows, one skipped, none failed; standard, practical Joomla 5/6 and reduced-package installation workflows succeeded.
- An exact scan of 222 native PHP files in `site/src/Controller`, `site/src/Model` and `site/src/View` found five further direct MVC model creation sites (including a fully qualified class construction that the earlier grep did not detect). The match AJAX and editor ACL models, prediction compatibility facade, playground team lookup and match report player lookup now use SiteModelFactory, either directly or via the existing base view delegate. Match-report related lookup models are retained per validated database mode, and exact player assignments remain cached per database, project and assignment.
- The frontend factory gate rejects literal direct constructions (including qualified class names) and direct `->createModel()` calls in the three scanned directories. The isolated match and prediction regressions now exercise the real SiteModelFactory via Joomla component/application fixtures. The existing permission, POST validation and editor database selection policies remain; the historical distinction between the local event/comment connection and the sports substitution connection is unchanged and remains a separate functional migration decision.
- The new commit requires fresh PHP and installed runtime tests. The native path inventory is not proof of full sport-specific functionality or compatibility with all custom overrides and integrations.

## Native frontend database mode consistency (22 December 2026)

- The previous corrective commit [20df5734](https://github.com/diddipoeler/sportsmanagement/commit/20df57345e0ed70a4815c2237a8260d530c86be1) completed 32 successful workflows, one skipped and none failed. The preceding frontend dispatch commit passed the full package and real Joomla installation checks; its reduced-package matrix was cancelled, not passed.
- A fresh scan of all 575 native controller, model and view PHP files found no use of the reviewed obsolete Joomla database/session/user/document accessors or legacy model/table factories (`getDbo`, `setDbo`, `Factory::getDbo/getUser/getSession/getDocument`, `Table::getInstance`, `BaseDatabaseModel::getInstance`). This is a source inventory, not proof of complete runtime compatibility.
- Twenty-two native frontend model constructors now initialise database-related presentation and compatibility fields from their shared base model's validated raw mode rather than coercing input through Joomla's integer filter. iCalendar and scoresheet readers reuse the connection corresponding to the instance's effective mode; the person event reader and statistics route also use that mode rather than a mutable static mirror. Public historical fields and aliases remain.
- The PHP 8.3–8.5 related-model gate now checks these constructors, runs an isolated malformed-input and scoresheet connection identity regression, and updates the iCalendar fixtures to provide the validated base selector. The final PHP and installed-runtime results for this batch are pending.
- Remaining work includes the separately maintained static compatibility facades, explicit rebinding of their legacy presentation and cache state, raw options in additional views, and testing all sports, external database configurations, template overrides and third-party integrations.

## Consistent frontend presentation and export database selection (22 December 2026)

- The preceding selector commit [0eb1c588](https://github.com/diddipoeler/sportsmanagement/commit/0eb1c588e88227b22ffb5cda53ac3c4d74fb6af3) had 63 successful workflows, six failed and one skipped; package generation and real installed Joomla 5/6 smoke tests passed. The six failures traced to an isolated person-model fixture, an undocumented Rivals helper and two historical alias gates (each issue affected two workflows, except the alias gates each affected one).
- The common native HTML view uses the factory's validated request selector. Ranking, results, all-time ranking and team plan reuse that mode instead of reinterpreting their request; the scoresheet PDF response and match-report player links and assignment lookups use the same raw validation rule. All four remaining legacy-filtered frontend model request reads (playground static lookup, project/ranking compatibility constructors, XML export) use the validated mode as well. The explicit local metadata connection of XML exports and the component-wide external-database entitlement policy are unchanged.
- The person regression distinguishes the actual instance mode from a conflicting static compatibility mirror. Match-report link regression exercises valid zero padding and malformed values, and the general frontend gate forbids integer-filtered database-mode reads in native model/view code. The old playground and calendar contracts now verify central aliases instead of per-file alias declarations. New CI and runtime results are pending.
- The historical public aliases and static compatibility state remain available; the migration does not certify third-party overrides, all sports or every external database configuration.

## Native frontend helper and compatibility boundaries (22 December 2026)

- The previous commit [3e8d3805](https://github.com/diddipoeler/sportsmanagement/commit/3e8d38051e490aa6ef4500d89ba66ad9367969e9) reached 95 successful workflows, one skipped and three still running when this batch was prepared; the package and related frontend model factory workflows passed.
- A source scan of 124 PHP files in the native frontend Helper, Legacy, Service and Dispatcher directories identified 16 remaining integer-filtered database-mode request reads and one directly constructed related MVC model. The nine affected PHP files now delegate raw database-mode interpretation to SiteModelFactory, including HTML and country presentation, result and team-plan adapters and the ranking compatibility boundary. Matchday pagination now creates ResultsDataModel through the installed Joomla component MVC factory rather than manually including model dependencies and invoking its constructor.
- The existing project/season validation and source-database authorization are retained. The PHP 8.3–8.5 factory gate covers all seven native frontend directories and runs navigation, country, presentation and ranking regression fixtures, including explicit project/database binding, rejected malformed navigation modes and separate country caches.
- These source changes retain historical aliases and their intended contracts. Passing source gates do not establish complete compatibility of all legacy entry points, custom overrides, sports and integrations. The new commit requires fresh regression and real installation results before any release decision.

## Prediction and result controller database boundaries (22 December 2026)

- The previous commit [32af4b7](https://github.com/diddipoeler/sportsmanagement/commit/32af4b7194fc14f8b96dfd29f6ca51d82d4f3c07) reached 59 successful workflows, four failed, one skipped and one still running when this batch was prepared. Package generation and real installed Joomla 5/6 smoke tests passed. The related frontend model runtime fixtures passed on PHP 8.3–8.5, but its expanded static gate detected eight remaining integer-filtered database reads in six controllers. Two older static assertions still expected pre-migration helper implementations or call counts; the administrator extra-field fixture used the old application-resolver namespace.
- All six controllers now validate the raw request mode. Prediction routes use the common defaulting policy; result writes reject unsupported or malformed explicit modes before access checks and preserve the validated mode in the redirect. The common factory exposes a nullable strict validator for callers that must reject invalid modes instead of defaulting. The navigation menu module validates its outgoing link mode without coercing partially numeric input.
- A repeat source scan of all 22 native frontend controllers and 112 native module/plugin provider, dispatcher, helper, service and extension PHP files found no integer-filtered database-mode reads, or (in the module/plugin scope) the reviewed obsolete database/user/session/document or direct model/table construction patterns. Three existing explicit Joomla MVC-factory calls in modules/plugins were retained: the content article writer, prediction ranking helper with temporary request context, and administrator sport standards installer. These are native Joomla factory calls, not legacy constructors.
- Corrected the three affected regression/check fixtures and added tests for explicit primary/alternate modes, invalid result-write fallbacks, navigation route modes and six prediction controller actions. The new code and gates require fresh CI. The previous installation results do not certify every sport, third-party override, external database or user workflow.

## Native administrator compatibility and shared database resolution (22 December 2026)

- The previous commit [ffe3a186](https://github.com/diddipoeler/sportsmanagement/commit/ffe3a18696996945932565bbbc287b22c2443381) completed 58 successful workflows, one skipped and one failed. Package generation, the related frontend model factory and real installed Joomla 5/6 smoke tests passed. The remaining isolated referee test had loaded the ResultsController without its new SiteModelFactory dependency; this fixture now loads the actual service.
- A source scan of 139 administrator Helper, Legacy, Service, Dispatcher and Extension PHP files identified three old BaseDatabaseModel factory reads in the legacy administrator view, a legacy season-team table factory, three related write-model lookups and one integer-filtered request database mode. The shared legacy administrator view now invokes the native project configuration method, resolves the player and team models through AdministratorModelFactory, and loads the season-team on the exact native team model connection. Position-event/statistic and training writes reuse the common factory with the already selected operation database.
- The historical SportsManagementHelper::getDBConnection method delegates external database authorization to the native SportsManagementDatabaseResolver rather than creating a second driver and reimplementing access checks. Malformed explicit modes no longer coerce to external mode; only an approved external driver remains exposed through the historical public mirror. Favourite-team presentation resolves the active Joomla client and uses the raw input mode. The native resolver's existing serial/access interval checks, private error logging and global configuration policy apply to these compatibility callers.
- The remaining Table::getInstance fallback in JSMModelAdmin is deliberately restricted to third-party table prefixes or tables without a native implementation, as covered by the separate legacy table contract. The press report import adapter is not a Joomla MVC model (it deliberately receives the native MatchModel); other reviewed direct factory calls use Joomla's native factory for action logging/extension integration or are inside AdministratorModelFactory itself.
- Added PHP regression coverage for matching operation/season-team connection identity, invalid relations and incorrect factory model types, malformed helper database modes and active frontend presentation. The updated source gate rejects the obsolete model lookup in both legacy admin adapters. Fresh CI and installation results are required; the migration still does not establish full functional parity for external databases, third-party tables or overrides.

## Native match presentation reader and team-plan adapters (22 December 2026)

- The previous commit [c8f1df9](https://github.com/diddipoeler/sportsmanagement/commit/c8f1df9fe93cc0623c515c8a611b9a36ec012584) completed 63 successful workflows, one skipped and none failed. The standard installation package, real Joomla 5/6 smoke tests, reduced installation tests and related administrator model factory all passed.
- A source scan of 305 native administrator field/table/rule files and frontend helper/service/legacy/dispatcher/metadata/pagination files located an obsolete table-factory lookup in the frontend division presentation. The matchday title and venue display also contained duplicated raw SQL, database-selection inconsistencies and stale team-cache dependencies. The Joomla 6 API documentation still documents Factory::getApplication() as a supported global application accessor, so the shared frontend/backend image selector keeps its deliberately current-client-aware call; the site resolver comment no longer incorrectly describes that API as removed.
- The new MatchPresentationReader uses the authorised native site connection and bound identifiers. Division and round records are scoped to their project; venue fallback reads the selected project's team assignment and the corresponding club on the same connection. It returns narrow presentation records without MySQL-specific slug concatenation. Native and historical team-plan views now reuse the same helper and retain their prior route strategies. Valid numeric/alias routes, including historical trailing colons, work; malformed explicit IDs fail closed. The team-plan layouts pass each match's project context, including matches from other projects. Missing records no longer produce placeholder links or uninitialised properties; displayed labels and venue tooltips are escaped.
- The historical public team/project properties remain for extension compatibility; the venue reader deliberately does not trust a mutable team cache across source databases. Group labels no longer swap the caller's two references, and a venue-change alert requires a known standard venue. These are intentional presentation fixes. Added runtime fixtures for raw mode, explicit project ownership, malformed IDs, cross-database venue fallback, escaped labels and native facade routes, plus a static gate against direct-table and SQL access in both presentation helpers.
- The source and test changes require fresh PHP and installed-runtime results. No public release or full functional certification of all overrides and third-party integrations is implied.


## Native statistic runtime and frontend match editor database continuity (22 December 2026)

- The previous commit [202f4ee4](https://github.com/diddipoeler/sportsmanagement/commit/202f4ee44a2cdf5a903c2f1b0bb7d29555c517fc) completed 114 successful workflows, one skipped and one failed. All three native statistic runtime matrix jobs and the real installation smoke test passed. Compatibility batch 521 still required the removed statistics base include in MatchLegacyModel; its gate now verifies the native StatisticFactory, database argument and statistic runtime regression instead.
- All four native frontend edit-match read services now use the same effective database as the native edit model. Historical split service constructors retain their parameter lists for compatibility but use the selected connection for every read. The match editor checks the requested project and fixture with ResultsAccessModel bound to the exact driver before preparing form data; invalid identifiers/modes, refused external fallbacks and unauthorised fixtures are rejected. The displayed round comes from the actual match. The lineup team must be one of its two project teams.
- The model retains the historical static database selector as a mirror only; database resolution uses the instance selector. All five form layouts and the event AJAX script options carry the validated mode, including the statistics form which previously omitted it. The editor no longer reads its selector from an integer-filtered request/user-state fallback. Added a PHP 8.3/8.4/8.5 regression for access, driver identity, split-constructor compatibility, invalid inputs, external fallback and form context.
- This is native source and connection consolidation, not completion of all functional migration. The existing Golf/Billard template still creates missing default single matches while rendering; converting that historical behaviour to an explicit authorised POST action remains separate follow-up work. Fresh CI and installation testing are needed for these changes. 


## Explicit native Golf/Billard single-match setup and previous CI repair (22 December 2026)

- The previous commit [b83dce8a](https://github.com/diddipoeler/sportsmanagement/commit/b83dce8a5d3c2f0ffee9a96b6867bb1e2839d1b5) completed 57 successful workflows, one skipped and five failed. The new edit-view database context matrix, corrected statistic gate, standard and reduced installation and real Joomla 5/6 installation tests passed. Eight pre-existing missing trait function descriptions triggered both documentation gates; they are now supplied. Two failure fixtures now verify the existing generic exception-class logging instead of requiring private database exception text in logs; compatibility batch 685 now checks the single authorised connection and runs the actual view regression.
- The frontend Golf/Billard layout is now read-only. An explicit translated POST form invokes a native dispatcher task with a checked token and project-match ACL. The shared IndividualMatchGolfSetupService resolves the actual project, sport, round and teams on the authorised database, locks the parent fixture in a transaction, and inserts only missing, unambiguously paired numbered starters. Existing results are never overwritten; repeated requests skip occupied numbers. The old administrator initial-only setup behaviour is retained. The existing public model method remains for third-party compatibility but is no longer used during frontend rendering.
- Added PHP 8.3/8.4/8.5 coverage for invalid request method/token, denied fixture, selected connection, forged participant inputs, ambiguous or absent starters, repeat submissions, transaction rollback, and legacy administrator initial-only behaviour. German and English strings accompany the new action. Other language packs can supply their translations. Transaction/row-lock guarantees depend on supported transactional tables (standard InnoDB installation); older nontransactional/external installations require testing. The administrator view's historical initial setup remains separate from the now explicitly POST-driven frontend task. Fresh CI and installation tests remain required.

## Native administrator individual-game preparation (22 December 2026)

- Previous commit [eecc3688](https://github.com/diddipoeler/sportsmanagement/commit/eecc36889a006e7dcca356fc6025ec9c0d5bb04f): 61 workflows passed, one skipped, two failed. All three new explicit Golf/Billard setup jobs passed. The older scoped-write regression fixture now checks the new parent-row lock and accepts the corresponding game-list query while retaining repeat and rollback checks. Seven of eight real installation matrix jobs succeeded; the remaining Joomla 6 full-upgrade job failed at the final artifact checksum archive step with an artifact service ECONNRESET, after the actual test checks.
- The administrator's native individual-sport editor no longer inserts tennis, rifle or Golf/Billard games upon opening. The project-scoped fixture query determines the round and both teams from persistence; missing/invalid fixtures are rejected and missing match identifiers never produce an unfiltered list. The translated preparation form uses an explicit POST task with a Joomla token and core.create permission, retains the database selector and refuses an external request that resolved to the primary database. The native dispatcher now routes the specialised individual-game editor operations and generation layouts. The existing editor forms and their return routes preserve the explicit project and database selection rather than depending solely on the most recent session choice.
- Existing tennis/rifle slots are counted by type and only missing rows are created in a transaction, with a parent fixture lock; existing Golf/Billard setup fills only missing numbered games. Legacy initial-only and non-view compatibility APIs are retained. The administrator's historical automatic setup behaviour is deliberately replaced by an explicit action. New PHP 8.3/8.4/8.5 tests cover request and permissions, scope, connection continuity, forged participant inputs, repeat submissions and rollback. Joomla installation and functional UI confirmation are still required; no certification of all remaining legacy workflows is implied.

## Scoped native administrator individual-game mutations (22 December 2026)

- Previous commit [1420d9a9](https://github.com/diddipoeler/sportsmanagement/commit/1420d9a9a8042ca9ff23debc78fd71deb957440a) completed 53 successful workflows, one skipped and none failed. The individual-game setup and scoped-write workflows and all eight Joomla 5/6 real-installation jobs passed.
- Native administrator matrix insertion and pairing generation now verify the project and parent fixture and both season/team player registrations on the same connection. The stored fixture supplies round, teams and date; hidden form values cannot reassign them. Existing pairings are idempotent, misaligned or foreign-participant batches are rejected, and driver errors roll back the entire generated batch. Publication and deletion require the complete selected child set to belong to the verified parent fixture and include the bound parent condition in the write itself. Compatibility model methods use the same scoped services; callers must supply or resolve a parent project and match.
- Both administrator controller paths share a native POST context reader, canonical return URL and explicit external-database fallback guard. Failed saves and failed generation leave the editor available; generation messages are translated. The generation layout registers its own Joomla Web Asset Manager script, submits only complete pairs, and escapes roster names. The matrix uses all saved games (not just the current list page) and disables creation for nonplayers or lacking creation permission.
- Extended PHP 8.3/8.4/8.5 regression coverage for false insert returns, atomic rollback, existing pairs, foreign player and child IDs, incorrect project, malformed or conflicting database context, unsafe external fallback and correct scoped publication/deletion. Transaction safety assumes transactional tables. Fresh CI and installation results are required; the remaining compatibility entry points and full cross-sport functional parity are not yet certified.

## Native individual-result persistence and fixture-locked aggregation (22 December 2026)

- Previous commit [39461b2b](https://github.com/diddipoeler/sportsmanagement/commit/39461b2b31bb5c56fcb581517c3c8157eae99a26): 48 workflows passed, one skipped, and one failed. Both new administrator mutation regressions and the real installation matrix passed. The older extended-editor/controller permission fixture did not load the new native request service; updated it to exercise the real request validation, scoped bulk context, distinct external database and fallback rejection.
- The shared frontend and administrator individual-result writer now validates project, fixture and selected IDs without lossy casts, takes the same transactional parent fixture lock as native setup and CRUD, then rechecks the entire selected child set. Participants are verified against actual project/season/team registrations, including historical unpublished people, before any result is written. Score-only forms retain stored participant and game metadata; malformed/unaligned score parts, foreign players and excessive selections are rejected.
- Result and event writes now treat a false Joomla driver return as a rollback-triggering failure. Small-bore totals include all persisted child results after a partial edit, and the scoped score-event entry is updated when a score changes. Racket outcome event deletion also includes the actual project team; the historical sport-specific scoring and event semantics otherwise remain unchanged.
- Frontend short individual-result actions use explicit POST/token validation and the identical normalized project, match and database mode for ACL, persistence and return route. The new regression checks rejected GET/token/ACL/scalar selections, verified connection identity, invalid participants and score arrays, rechecking after the parent lock, failed-parent-write rollback, preserving existing roster assignments and small-bore aggregation. Fresh automated and installed-runtime results remain necessary, including functional checking of historical sport-specific layouts and overrides.

## Common native frontend POST context and transactional lineup editing (22 December 2026)

- Previous commit [f48675b0](https://github.com/diddipoeler/sportsmanagement/commit/f48675b0a08f12fbb0da3c55907b9d7c70f85115) completed 47 successful workflows, one skipped and three failed. The scoped individual-result, administrator-game, extended-editor and real installation workflows passed. Two failed workflows shared the older direct-match ACL fixture, which did not implement Joomla Input::getMethod or the non-redirecting token result. The metadata audit also still expected the old literal checkToken() call. Both regressions now verify the common explicit POST/token/fixture ACL path and canonical return routes.
- Frontend match short editing, statistics, referees, player/staff lineup and individual results share a single native context normalizer. It validates the requested project, fixture and database selector before accessing the authorized connection, uses one canonical fixture ID across historical form names, and returns to the appropriate native editor layout with project/database context (and selected lineup team). Legacy delete-single remains a historical no-op.
- The shared MatchWriteService accepts the active client application for audit timestamps/user identity rather than requiring the administrator application during a frontend write. The frontend model now delegates player and staff selection to the existing common atomic saveLineup method with authoritative project positions. Position lookups are inside the generic error boundary. Golf/Billard numbered lineup additions move to the shared native write service, which checks the actual Golf/Billard project fixture and selected team, registered season players and actual role definitions, locks the fixture, preserves existing occupied slots and inserts only genuinely missing assignments atomically. Duplicate submissions are harmless; conflicting slots and foreign registrations are rejected. The old direct model roster insert helper is removed.
- Frontend lineup, statistics and referee forms use view-instance project/round/season context instead of the compatibility model's static mirrors. The legacy model API is retained where external overrides may use it. New PHP 8.3/8.4/8.5 tests verify active-site audit identity, normal roster/staff rollback, wrong-project/team/sport/slot/player rejection, repeated Golf/Billard submissions, and POST/ACL and redirect continuity. Fresh CI and installation results still pending; remaining compatibility paths and functional coverage are not yet certified.

## Native numbered pairing compatibility and project request integrity (22 December 2026)

- Previous commit [b2101e28](https://github.com/diddipoeler/sportsmanagement/commit/b2101e2861e1f8fae7792bba7ccb6a4d81b17c2d) had 62 successful workflows, one skipped, two failed and 1 still running at this check. All three native frontend lineup jobs (PHP 8.3–8.5) passed. Two historical guards still expected an administrator-only audit helper and obsolete direct billiards roster SQL. The guards now exercise the injected application/fallback contract and the actual scoped lineup service; historical zero-padded numeric selections are supported without accepting malformed IDs.
- The frontend compatibility method insertSingleMatchData no longer inserts a row directly. It requires a connection already authorised by its caller and an explicit or request project, and delegates to the native IndividualMatchAdminService. The positive numbered game, exact fixture teams, project/season roster membership and authenticated user are checked. The parent fixture is locked, existing numbers are preserved, an identical repeat is a no-op, conflicting numbers reject the request and a failed driver insert rolls back. The stored fixture supplies the round and date. Third-party overrides must bind the authorised connection before calling this method, and pass a positive numeric game number; built-in views already use the explicit native action. The old facade name remains available for overrides.
- Both historical individual-game read methods now delegate to IndividualMatchViewService with bound fixture and optional exact number; malformed IDs and non-scalar numbers do not reach the database. The native frontend model uses the shared administrator-side write service directly rather than its alias, which is retained for compatibility. Controller query-only project fallbacks use raw input followed by the strict positive ID parser instead of lossy integer filtering.
- Updated regression tests check the real roster service, active-site user identity, padded decimal selection, invalid or foreign game and player IDs, conflicting/repeated numbered pairings, authorised database continuity, insert rollback, exact numbered reads and malformed query-only project IDs. The frontend PHP matrix includes this regression. Fresh CI and installation results are required; the full legacy API and all optional overrides are not yet certified.

## Native frontend master-data editors and form discovery (23 December 2026)

- Previous commit [6eeb0c1f](https://github.com/diddipoeler/sportsmanagement/commit/6eeb0c1f77114a50657fcf9140aece4837ad762e): 65 workflows passed, one skipped, none failed. All eight real Joomla 5/6 installation, reinstall and upgrade matrix jobs and package creation passed. The PHP 8.4/8.5 compile-time inventories found zero diagnostic files among 3,560 scanned PHP files; the native runtime API gate passed. The report-only first-party PHPDoc inventory still recorded 170 undocumented named functions (40 site, 130 admin, zero modules), so comprehensive legacy and functional completion is not certified.
- Club, person and team frontend save/apply and historical submit tasks now require explicit POST and non-redirecting CSRF validation. Their direct edit views and controllers share the active identity and local-database access boundary; invalid database modes fail with 400 and alternate database editing with 403. These master-data editors historically used the local Joomla-injected connection, so external read permission must not silently update a matching local record. Alternate editing is deliberately not enabled pending its own write authorization. Unfiltered record selectors are interpreted as positive decimal IDs; redirect context uses the actual submitted ID rather than an independently filtered query value.
- All three model write paths load the existing native table row before binding partial updates; nonexistent IDs cannot be inserted, and nested IDs cannot redirect a write. Omitted club merge selectors are preserved, and all submitted form layers use the same validated merge IDs. Exposed the native local model database to related view readers, including the missing person-editor accessor. Form views check editor access before loading the row. The historical club checkout action is retained.
- The person and team forms now load from the native site/forms directory, listed in the extension manifest. Their custom field types have native administrator Field implementations and use the registered namespace rather than old field/rule paths. Matching XML files remain at the historical paths for overrides during transition. Club already loads the administrator's native form. The person Web Asset Manager registration is now idempotent.
- The historical XML import cache checks the deserialized class before accessing properties, avoiding the incomplete-class warning observed on PHP 8. A strict error-handler regression rejects unrelated cached objects without replacing the caller's parser. The new PHP 8.3–8.5 workflow covers editor POST, permission and database isolation, malformed IDs, existing-row retention, native forms and XML cache. XML definitions and manifest parsed locally; PHP tests must run in fresh CI. No production deployment or full sport/override certification is implied.

## Project-team editor, strict XML callbacks and package compatibility (23 December 2026)

- The preceding commit 3adca7f5 had 56 successful workflows, ten failures, one skipped and one still running at review time. All eight real Joomla 5/6 smoke matrix jobs and the experimental reduced-installation workflow passed. Eight historical editor checks needed updated fixtures for existing-row loading, active identity and POST/token validation; the package hash and strict PHP 8.4/8.5 XML checks exposed two additional problems. The earlier native editor regressions themselves passed.
- The frontend project-team editor now uses the shared native local edit context, explicit POST and CSRF validation, strict submitted project and project-team IDs, project-scoped row lookup and existing-row updates. View access is checked before row loading. A failed mirrored season-team picture write now rolls back instead of reporting success. The form loads from site/forms with the registered native field namespace; the previous XML path is retained for compatibility. The person form also specifies a valid native media field type.
- The historical XML parser uses direct method callbacks and PHP object lifecycle management instead of deprecated object registration/free calls. Incremental parsing, malformed data and cache rejection are regression-tested under PHP 8.3–8.5. The reviewed legacy parser checksum in the package builder is updated to match the changed source.
- The opt-in reduced package can omit the three reviewed old editor-form XML duplicates only when they are byte-identical to their native forms and all required custom native fields exist. Standard packages retain those files; existing installations are not subject to automatic deletion. Tests cover modified copies, unavailable fields and package cleanup exclusions.
- The native editor workflow also runs the historical editor guards. XML definitions and the Python pruning rules were locally checked; new PHP matrix and real installation results remain pending. The migration is not yet a comprehensive Joomla 6 feature certification and no production deployment is implied.

## Native match and sample update forms; closure of remaining historical gates (23 December 2026)

- Previous commit [615cd712](https://github.com/diddipoeler/sportsmanagement/commit/615cd712751995bf35ea53f7bc7bf16a35ac8c3d): 59 workflows passed, four failed, one skipped. All eight real Joomla 5/6 installation/reinstall/upgrade jobs and four experimental reduced-package jobs passed. The native frontend entity editor matrix and strict PHP XML tests passed; the PHP 8.4 and 8.5 compile-time inventories found zero diagnostic files among 3,561 checked files in each version.
- The remaining four failures were in historical test integration: two workflows ran the outdated project-team ACL application/input fixture, one expected the old administrator layout to contain the relocated implementation, and the combined archive check omitted the new reviewed site form exclusions. This batch updates those checks without weakening the application ACL, CSRF, native layout or archive-byte integrity expectations. The dependent workflows now also trigger on changes to the common access fixture and service.
- The match and sample-record update frontend models explicitly register the native site/forms directory. The match form uses the registered native administrator field namespace instead of old field/rule filesystem paths; the existing fields, their options and filters are retained. The historical XML copies remain byte-identical to their native definitions. The reduced-package allowlist now covers five reviewed site form pairs; standard installer behaviour and preservation of existing customised copies are unchanged. The inactive historical prediction-user XML and the old club XML (the active club model uses the native administrator form) are not removed.
- The real Joomla installation form-loading smoke test now checks the five native site XML definitions and resolves their fields, in addition to the existing administrator forms. Full/reduced installation workflows explicitly watch site form changes. Local XML/YAML parsing and synthetic package-exclusion checks passed, including retention of a modified duplicate and missing custom-field protection. Fresh PHP and Joomla CI results are pending.
- Inventory of the previous commit: 75 historical site view directories and 111 historical administrator view directories; no missing native counterpart for historical PHP view entry files and no native view entry files referencing old paths detected. Of 377 site templates, 315 are verified forwarding bridges, six have no native menu-metadata counterpart, and 17 have differing XML implementations requiring separate review. Of 268 administrator layouts, 267 are verified same-name forwarding bridges and one delegates to the distinct native legacy match-details partial. These file-presence checks are not complete functional certification. The report-only first-party PHPDoc inventory still has 170 undocumented named functions (40 site, 130 administrator, zero modules). Keep the standard package compatible until the remaining legacy entry points, menu metadata, sport-specific workflows and overrides are reviewed; no production deployment is implied.

## Native frontend menu metadata and standard package form promotion (23 December 2026)

- Previous commit [803677d3](https://github.com/diddipoeler/sportsmanagement/commit/803677d32deabe569fa40b26841cc8bdc90a0197): 63 workflows passed, one failed, one skipped. All eight real Joomla 5/6 split/full reinstall/upgrade jobs and all four reduced-package jobs passed, including installed native site form resolution. The sole failed workflow was an older isolated installer model fixture that mocked Factory::getDate instead of the native Joomla Date class; the fixture now also verifies the persisted modification timestamp.
- Reviewed all 57 active site/tmpl menu XML definitions. Replaced the remaining filesystem-based field declarations in 42 native menu metadata files with the administrator Field namespace and added the missing native coefficient-year field prefix to the UEFA menu. Each custom-field group declares the native prefix, including separate request and params groups when necessary. Mirrored the same attribute-only migration in 43 historical XML counterparts without replacing any intentional layout-specific content. All 86 modified XML documents retain their previous XML structure, values, fields, selectors and options apart from the namespace attributes. The 28 previously byte-identical changed pairs remain byte-identical. The six configuration-only metadata files remain under site/src/Metadata/Template and are not restored as unsupported menu views.
- The package test audits all active native menu XML definitions for legacy path declarations and missing native field classes. The installed Joomla smoke check resolves the actual namespaced custom field classes before historical form aliases are registered. No field rendering or full per-sport menu functionality certification is implied by these class-resolution checks.
- Promoted the five previously trial-only frontend form duplicates to the ordinary installation archive exclusion list after successful reduced-installation run 51283307011. The native forms remain present, and the old XML copies are deliberately excluded from the automatic upgrade deletion inventory. The real upgrade smoke test seeds a customised historical match form and verifies its unchanged checksum, and full-package tests verify native presence and absence of the five redundant XML entries.
- All modified XML documents were parsed and compared locally after excluding only field-path/prefix changes; the previous 57 active menu definitions are now free of legacy field/rule path declarations. Fresh PHP, full package and Joomla installation/migration results after this commit are pending. Existing customised installations and unrelated compatibility APIs are not forcibly cleaned up.

## Native component configuration, settings and menu parity (23 December 2026)

- Previous commit [835f1a14](https://github.com/diddipoeler/sportsmanagement/commit/835f1a14ea6c1bbb090bfc0869ebf4267ab92b79): 55 workflows passed, three failed, one skipped and development publishing still running at review time. All eight real Joomla 5/6 installation/reinstall/upgrade jobs and four reduced-package jobs passed, including form and menu field-class resolution and the preservation of the customised historical site form. The package checks and the formerly failed installer-date fixture also passed.
- Three historical test workflows had outdated source assertions: the Clubs/League compatibility classes now use the shared checked native alias loader, the single dependent selector normalises all supported legacy multiple-value attributes, and the multi-selector guards row shape before converting scalar keys/labels. Updated the contracts to check the actual native files, alias loader and guards; no ACL or input validation was removed.
- Compared the 17 previously differing historical and native menu pairs. Seven native public list menus now use the reviewed Bootstrap table-sm option (and the clubs version label 5.6.0), rather than their stale native copies. The other pairs use the reviewed native definitions, preserving the current optional all-time ranking map toggle and the corrected native ranking, results, UEFA and SIS metadata. All 17 pairs are now byte-identical, including three already identical after the preceding namespace migration. The existing byte-equality omission rule can exclude 14 additional redundant historical menu XML copies from new installers. No new deletion of existing custom menu files is introduced.
- Audited all 58 default frontend setting XML files, 66 native administrator form XML files, the global administrator config and 30 module manifests (including the administrator module). Migrated the 29 default setting XML files with legacy field paths or missing custom-field namespace declarations and the global component config to native Field/Rule namespaces. The staff setting keeps its existing contact_cat_id key but uses Joomla's namespaced modal_contact field with select/clear enabled. Four module manifests and the events-ranking default now offer Bootstrap table-sm instead of table-condensed; existing saved values are not rewritten. All 66 native administrator forms and all 30 module manifests were already free of old field/rule path declarations.
- Added package regressions for menu parity, the 58 default settings, global config and module manifests; real installed Joomla tests resolve settings fields before historical aliases are registered. Installation workflow triggers cover settings/config/module XML edits. Local checks parsed and compared all 34 modified configuration/module XML documents (only the specified namespace, contact selector and table-style changes differ), checked the 17 menu pairs, parsed changed YAML/Python and checked the three updated static contracts. Fresh runtime tests and sport/override checks are still required; no production deployment or automatic deletion of custom existing files is implied.

### Source retirement follow-up

- Retired five byte-identical frontend form copies (`editperson`, `editteam`, `editprojectteam`, `editmatch`, `updsportsmanagement`) from `site/models/forms` following successful reduced real installations (51283307011). Native `site/forms` files and native custom fields are preserved. The upgrade fixture now seeds its customised old match form from the identical native definition; automatic deletion of installed legacy site forms remains disabled.
- Expanded the source-retirement inventory to guarded historical helpers, menu metadata, forms, fields, rules, MVC entries and layouts already omitted from standard archives. Qualified paths and legacy symbols distinguish native references; the report requires manual review and does not delete anything. The standalone historical XML cache/parser regression remains intact pending a complete source inventory.
- Aligned five historical CI gates with native match layout, module asset registration, new alias registries and removal of the RandomPlayer entry/helper. Local targeted Python regressions and non-PHP shell checks passed; fresh Joomla runtime checks are required.

### Native menu metadata and historical parser source retirement

- Reviewed the full source inventory from package run 51607260344: 921 entries, 873 without detected source references. This is a conservative textual inventory, not proof of runtime reachability. Retired all 60 byte-identical historical frontend `default.xml` menu definitions; 54 native template definitions and six configuration-only metadata files remain. The full installer built from c0616c83 contained each native counterpart and none of these old copies. Existing customised menu XML remains outside automatic upgrade deletion.
- Retired `admin/helpers/xml_parser.php` after confirming no component source reference in the inventory and no installed PHP/XML reference to its classes or path in the full package. Removed only its standalone cache regression and lint inputs; active native XML/Csv parsers and their regression checks remain. Retained the exact-byte omission guard for restored historical copies.
- Fixed frontend entity-editor and ranking-matrix regressions to verify the native forms and metadata while requiring retired paths to remain absent. Package checks enforce all 60 native metadata targets and absence of the retired parser. Historical navigation checks now validate native metadata and missing retired copies. Thirteen targeted local Python tests passed; the previous real Joomla 5/6 installation and reduced matrices succeeded. Fresh PHP/Joomla CI is required for this source retirement.

### Backend form source retirement and durable cleanup inventory

- Retired all 25 previously approved administrator form XML copies under `admin/models/forms`. Verified each exact SHA-256 against the standard installer cleanup inventory and reran the original selectors with all 25 old files and native targets. All 25 selectors accepted the reviewed versions. The native `admin/forms` definitions remain unchanged.
- The installer now retains the exact former hashes even when the reviewed source files no longer exist, provided the native form exists and has no legacy field/rule paths. Installed files still need their exact approved checksum for removal. A restored source file is handled by the original selectors, not by the absent-source inventory. Two original XMLs are retained strictly as CI fixtures for revision matching and upgrade verification, outside the installed package.
- Adjusted the round/season and package tests to check the native forms and preserved cleanup inventory. Extended the retirement audit to flag potential dynamic directory references separately, including CI glob and variable-based accesses. Thirteen selected local regression tests passed and an archive-derived package rebuild confirmed all 25 cleanup hashes and native forms. The preceding full and reduced Joomla 5/6 matrices all passed; fresh CI is required for this change.

### Native form field and rule bridge source retirement

- Retired 20 administrator field and two rule forwarding files only after verifying all 22 exact SHA-256 values against the standard installer cleanup inventory and rerunning the guarded source selectors. The native classes and the registered legacy form aliases remain. The remaining dependent-SQL compatibility files reference the native class directly and are not removed in this batch.
- The package builder now retains the approved cleanup hashes for absent form field/rule bridges only when their native target and alias registry mapping still exist. Restored source copies use the original Git blob identity guard. The original time rule forwarding file is preserved solely as an exact regression fixture outside the package.
- Adapted 24 historical CI workflows to verify absence, native metadata, PHP lint and alias/cleanup mappings through a shared regression checker while preserving checks on other files. The existing real installed form alias tests remain unchanged. The retirement audit retains legacy symbols even after their forwarding files disappear.
- Locally, 16 targeted regression tests, all 22 shared checker entries and YAML/shell validation of 24 workflows passed. An archive-derived rebuild verified all 47 retained cleanup hashes (25 forms and 22 bridges). The preceding commit's full and reduced Joomla 5/6 matrices and package workflow passed. Fresh PHP/Joomla CI is still required.
