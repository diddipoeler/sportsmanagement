# SportsManagement für Joomla 5 und 6: getrennte Installationspakete

Die Installationspakete werden aus demselben Commit des Branches `joomla5-6` erzeugt. Die Trennung wird zunächst als zusätzliche Testvariante angeboten. Das bisherige Komplettpaket und die Update-Server bleiben unverändert.

## Pakete

| ZIP-Datei | Inhalt |
| --- | --- |
| `com_sportsmanagement-component-only-joomla5-6.zip` | Komponente, Backend, Frontend, SQL, Medien und bisher unterstützte Plugins; keine mitinstallierten Module |
| `pkg_sportsmanagement_modules-joomla5-6.zip` | Native Joomla-Paketerweiterung mit 29 Website-Modulen und einem Administrator-Quickicon-Modul |
| `com_sportsmanagement-joomla5-6.zip` | Bisheriges Komplettpaket als Übergangs- und Testvariante |

Das nicht im Komponentenmanifest deklarierte World-Navigation-Modul und die separaten Community-Builder-Plugins gehören nicht zu den neuen getrennten Paketen. Sie bleiben im Repository bzw. bisherigen Komplettpaket erhalten. Die bestehenden Modulmanifeste und Modulversionsnummern werden nicht umgeschrieben.

## Neuinstallation

1. Die beiden ZIP-Dateien aus demselben erfolgreichen GitHub-Actions-Paketbuild herunterladen. GitHub-Artefakte ggf. entpacken; nur die darin enthaltenen Joomla-ZIPs installieren.
2. Unter **System > Installieren > Erweiterungen** zuerst die Komponenten-ZIP installieren.
3. Anschließend das Modulpaket über denselben Installer hochladen, sofern Module benötigt werden.
4. Gewünschte Module unter den Website- bzw. Administrator-Modulen konfigurieren und veröffentlichen. Das Quickicon muss bei einer Neuinstallation ggf. in der Position `icon` manuell aktiviert und zugeordnet werden.

Das neue Modulpaket enthält eine Vorprüfung. Vorausgesetzt wird eine aktivierte, registrierte SportsManagement-Komponente ab Version 4.24.03 mit vorhandenem Administrator-Manifest und Service-Provider. Bei fehlender oder älterer Komponente muss zuerst das Komponentenpaket installiert werden. Die Modul-Deinstallation bleibt unabhängig möglich.

## Aktualisierung einer vorhandenen Website

Vor dem Update Dateien und SQL-Datenbank sichern. Die Komponenten-ZIP nicht durch Deinstallation der alten Komponente vorbereiten. Eine Deinstallation kann die Komponententabellen entfernen. Installierte Modulinstanzen sollen beim Komponentenupdate erhalten bleiben; dies wird in der neuen Testmatrix geprüft. Module separat mit dem zugehörigen Paket aktualisieren, nicht vorher deinstallieren.

Das Modulpaket registriert seine Module als Joomla-Paketbestandteile. Die Deinstallation des gesamten Modulpakets kann die enthaltenen Module und deren Einstellungen entfernen. Ein Modul einzeln zu deinstallieren bleibt erlaubt. Die Komponenten-Deinstallation ist kein regulärer Updateschritt.

## Entwicklung und Freigabe

```sh
python3 .github/scripts/build-joomla56-package.py --output dist/com_sportsmanagement-joomla5-6.zip
python3 .github/scripts/build-joomla56-split-packages.py --full dist/com_sportsmanagement-joomla5-6.zip --output-dir dist
```

Der zweite Builder erzeugt aus dem geprüften vollständigen Archiv die bereinigte Komponenten-ZIP und ein Joomla-Paket mit einzelnen Modul-ZIPs. Er entfernt die Moduldeklarationen aus der generierten Komponenten-XML, nicht aus der Quell-XML. Die Plugin-Deklarationen bleiben erhalten. ZIP-Integrität, Modulidentität, Client, Upgrade-Methode und deklarierte Quellen werden geprüft. Die CI erstellt SHA-256-Prüfsummen.

Die praktische Joomla-5/6-Testmatrix prüft beide Installationsvarianten. Für die getrennte Variante werden eine Neuinstallation ohne Module, die nachträgliche Modulinstallation, die Registrierung aller 30 Module sowie getrennte Wiederinstallationen mit Vergleich von Modulkonfiguration und Testprojektdaten geprüft. Die Neuinstallation, getrennte Wiederinstallation und Umstellung einer Komplettinstallation derselben Version 4.24.03 wurden unter Joomla 5 und 6 erfolgreich geprüft ([Testlauf](https://github.com/diddipoeler/sportsmanagement/actions/runs/47631142235)). Die neu hinzugefügte Abhängigkeitsprüfung muss separat bestätigt werden. Migrationen von älteren produktiv eingesetzten Komponentenversionen und die Darstellung sämtlicher Module bleiben zusätzliche Freigabeprüfungen. Die regulären Update-URLs werden erst nach Freigabe umgestellt.

## Getrennte Joomla-Update-Server (Vorbereitung)

Bei den bisherigen 30 Modulmanifesten verweist die individuelle Update-Adresse noch auf den Branch `master`. Auch der bisherige Komponenten-Update-Server verweist auf ein Quellcodearchiv. Diese Adressen bleiben in dieser Entwicklungsrunde unverändert; eine automatische Aktualisierung darüber ist für die getrennte Testversion nicht empfohlen. Aktualisierungen bis zur Umstellung manuell mit den getesteten Release-ZIPs durchführen.

Die Paketerstellung erzeugt zusätzlich zwei **inaktive** Update-XML-Kandidaten:

- `component.xml`: Typ `component`, Element `com_sportsmanagement`.
- `modules.xml`: Typ `package`, Element `pkg_sportsmanagement_modules`.

Beide Dateien enthalten die Version aus dem tatsächlichen Paketmanifest, eine Joomla-5/6-Plattformbedingung, die für diese Kandidaten gewählte PHP-Mindestversion 8.3 und die SHA-256-Prüfsumme der jeweils erzeugten ZIP-Datei. Der Download verweist auf einen konkreten Release-Tag, nicht auf den Branch oder `latest`.

Zur Aktivierung ausschließlich die XML-Dateien verwenden, die im selben Release-Build wie die veröffentlichten ZIPs erzeugt wurden. Die ZIP-Builder verwenden jetzt feste Archivzeitstempel und normalisierte Dateirechte. Die CI baut die drei Pakete erneut und vergleicht sie bytegenau. Reproduzierbarkeit setzt denselben Quellstand und kompatible Python-/Kompressionsversionen voraus; bei abweichenden Werkzeugversionen können sich die ZIP-Prüfsummen weiterhin unterscheiden. Vor der Aktivierung beide öffentliche Download-Adressen und Prüfsummen kontrollieren, Versionsnummern und Versionspolitik prüfen, die neuen Update-Adressen in den Installationsmanifesten registrieren und alte Modul-Update-Zuordnungen gezielt migrieren. Der Joomla-Updatevorgang muss anschließend praktisch geprüft werden.

Die Komponentenversion wird in `sportsmanagement.xml` gepflegt, die Version des Modulpakets unabhängig in `package/modules/version.txt`. Für die gemeinsame Entwicklungsversion 4.25.00 stehen beide Paketversionen auf 4.25.00. Bei einem reinen Modulupdate nur die Paketversion erhöhen; bei einem reinen Komponentenupdate nur die Komponentenversion. Die einzelnen Modulmanifeste behalten ihre eigenen Versionsnummern. Die derzeitige Mindestkomponentenversion 4.24.03 ist im Modulpaket-Installationsskript festgelegt und muss bei neuen Abhängigkeiten ausdrücklich angepasst werden. Joomla bietet ein Update nur bei einer höheren Version der betreffenden Erweiterung an. Eine neue Commit-ID oder ein neuer Release-Tag allein reicht dafür nicht. Die Update-XML-Erstellung unterstützt eindeutige kombinierte Tags wie `joomla5-6-c4.24.04-m4.24.03` sowie die bisherigen commitbasierten Entwicklungstags. Bei einem gemeinsamen Versionstag müssen beide Versionen übereinstimmen. Bis zur Freigabe der Update-Server bleiben manuelle Updates der getesteten ZIPs der vorgesehene Weg.

Ein veröffentlichter Release darf nicht durch einen erneuten Build mit abweichenden Bytes überschrieben werden. Der Release-Workflow verweigert deshalb das Ersetzen von Assets eines bereits veröffentlichten Releases.

## Release-Freigabe mit praktischen Installationstests

Der Release-Workflow ruft die vollständige praktische Joomla-5/6-Testmatrix für denselben Commit auf. Die acht Testjobs (Joomla 5 und 6, jeweils Komplett- und getrennte Installation sowie Wiederinstallation oder Upgrade von 4.24.03) müssen erfolgreich sein. Jeder Job archiviert danach die SHA-256-Prüfsummen seiner drei geprüften Installer-ZIPs.

Der anschließende Release-Job baut die Pakete erneut und vergleicht ihre Prüfsummen mit allen acht Testberichten. Bei einer Abweichung oder einem fehlgeschlagenen Installationstest wird kein neuer Release-Entwurf erstellt. Die Datei `tested-packages.sha256` im Entwurf dokumentiert die getesteten ZIPs einschließlich des nicht mitveröffentlichten Komplettpakets. `split-packages.sha256` enthält nur die beiden angebotenen Installationsdateien.

Die manuelle öffentliche Freigabe durch den Maintainer bleibt notwendig. Die Tests bestätigen Installations- und Wiederinstallationsabläufe sowie den Wechsel von einer Komplettinstallation derselben Version. Die Upgrade-Szenarien vergleichen zusätzlich verknüpfte Testdatensätze für Projekte, Mannschaften, Spieltage, Ergebnisse, Saisonzuordnungen, Spielereignisse, gespeicherte Tabellenwerte, Tipps und Bildpfade sowie Bild-BLOB-Prüfsummen. Dies ist ein Datenbestandstest, kein Nachweis der korrekten Tabellen- oder Tippspielberechnung, der Bilddateien auf dem Dateisystem oder der Frontend-Darstellung. Die Darstellung aller Module, sämtliche Backend-Funktionen, der Joomla-Update-Server-Ablauf und weitere ältere Ausgangsversionen bleiben zusätzliche Prüfungen.

## Hosting

Getrennte Archive reduzieren den Platzbedarf eines einzelnen Installationsvorgangs. Die endgültige Anzahl installierter Dateien hängt davon ab, welche Erweiterungen installiert werden. Eine bestehende Hosting-Dateiquote wird dadurch nicht automatisch erhöht.

## Native Administrator-Views und weitere Paketbereinigung

Die Installationsmatrix für Commit `965a43fc97` war in allen acht regulären Szenarien und allen vier reduzierten Szenarien erfolgreich (Runs 49771027398 und 49771028205). Die bisher experimentell ausgelassenen Weiterleitungen für die Statistik- und Staffel-Views sowie die Projektmannschafts-Layouts `editlist.php`, `changeteams.php` und `copy.php` werden nun auch im Standardpaket ausgelassen, sofern die exakte Weiterleitungsprüfung erfolgreich ist. Die Quell-Dateien bleiben vorerst im Repository; die Bereinigung bereits installierter Altdateien ist davon unabhängig. Die Tests bestätigen nicht sämtliche Schreibaktionen oder individuellen Template-Overrides.

### Backend-View-Weiterleitungen (17. Dezember 2026)

Alle 110 einfachen HTML-Weiterleitungen unter `admin/views` verwenden nun den gemeinsamen `LegacyAdministratorViewAliases`-Loader. Die Lazy-Alias-Registrierung umfasst dieselben 110 nativen Views. `match/view.html.php` bleibt separat erhalten, da dort noch eine eigenständige Legacy-Implementierung verwendet wird. Die regulären Installer lassen weiterhin nur die 49 bereits freigegebenen Dateien aus; die 61 übrigen Weiterleitungen werden ausschließlich im reduzierten Testpaket ausgelassen (53 zusätzliche Kandidaten gegenüber dem bisherigen Testpaket). Die Installationstests prüfen dann auch die Auflösung aller ausgelassenen Aliase auf die tatsächlich installierten nativen Klassen. Erst nach erfolgreichen Joomla-5/6-Testläufen ist eine Übernahme in die Standardpakete vorgesehen. Eigene Altdateien, Layouts und Template-Overrides bleiben unverändert.

### Freigabe und nächster Reduktionsschritt (17. Dezember 2026)

Für Commit `5d37aaa93b` waren alle acht regulären Installationsszenarien (Run 50147504814) und alle vier reduzierten Szenarien (Run 50147508979) erfolgreich. Deshalb lässt nun auch der reguläre Installer alle 110 geprüften Backend-View-Weiterleitungen aus. `match/view.html.php` ist weiterhin enthalten. Nur bytegenau bekannte Altdateien werden für die Update-Bereinigung berücksichtigt; abweichende Dateien bleiben erhalten. Zusätzlich werden 23 reine Listen-Layout-Weiterleitungen ausschließlich im reduzierten Testpaket ausgelassen. Die nativen Layouts bleiben in beiden Paketen erhalten. Die 21 einfachen Frontend-View-Weiterleitungen verwenden einen gemeinsamen formatbewussten Loader und bleiben vorläufig in beiden Paketen, insbesondere zur Trennung von HTML, RAW und PDF. Individuelle Layouts und nicht weiterleitende Legacy-Views sind nicht Bestandteil dieser Bereinigung.

### Weitere native Layouts und Frontend-View-Dateien (17. Dezember 2026)

Commit `c7046822d5` hat alle acht regulären Installationsszenarien ([Run 50149879736](https://github.com/diddipoeler/sportsmanagement/actions/runs/50149879736)) und alle vier reduzierten Szenarien ([Run 50149875763](https://github.com/diddipoeler/sportsmanagement/actions/runs/50149875763)) bestanden. Die 23 zuvor experimentell ausgelassenen Backend-Listen-Layouts werden daher nun auch im Standardpaket ausgelassen. Die automatische Update-Bereinigung berücksichtigt nur unveränderte, hashgeprüfte Dateien.

Für die nächste reduzierte Testvariante werden zusätzlich 32 Backend- und 69 Frontend-Layout-Weiterleitungen geprüft. Alle 101 Kandidaten müssen exakt auf vorhandene native Templates verweisen; individuelle Implementierungen bleiben erhalten. Die Standardpakete enthalten diese Kandidaten weiterhin. Die reduzierten Installationsjobs überprüfen die Archiv- und Installationspfade bei Neuinstallation sowie nach Upgrade, bevor HTTP-Tests ausgeführt werden. Nicht durch die HTTP-Stichprobe erfasste Layouts und Aktionen müssen weiterhin praktisch geprüft werden.

Die verbleibenden 13 eigenständigen Frontend-View-Implementierungen wurden byteidentisch nach `site/src/View/<View>/LegacyView.php` bzw. `LegacyPdfView.php` verschoben. Die bisherigen formatbezogenen Einstiegspunkte unter `site/views` bleiben als kleine Loader in beiden Paketen. Native und historische View-Klassen bleiben getrennt, insbesondere bei HTML-, RAW- und PDF-Ausgaben. Dies ist eine strukturelle Auslagerung, keine vollständige Portierung der Legacy-Klassen. Die CI prüft beide Arten von Einstiegspunkten sowie die Implementierungen mit PHP 8.3 und 8.4.

### Freigabe der nächsten Layout-Bereinigung und MVC-Kandidaten (17. Dezember 2026)

Alle acht regulären ([Run 50151933611](https://github.com/diddipoeler/sportsmanagement/actions/runs/50151933611)) und alle vier reduzierten Installationsszenarien von Commit `ab133a55eb` waren erfolgreich ([Run 50151928810](https://github.com/diddipoeler/sportsmanagement/actions/runs/50151928810)). Die 32 weiteren Backend- und 69 Frontend-Layout-Weiterleitungen (101 Dateien) werden nun auch in den regulären Installationspaketen ausgelassen. Veränderte Altdateien werden nicht automatisch gelöscht. Die HTTP-Prüfungen bleiben Stichproben, keine vollständige Prüfung aller Layouts und Schreibaktionen.

Zusätzlich enthält die nächste reduzierte Testvariante 45 weitere native Administrator-MVC-Kandidaten (25 Controller, 20 Modelle). Die Lazy-Alias-Registrierung beschränkt sich auf diese ausdrücklich aufgelisteten Backend-Klassen. Der Paketbuilder prüft Original-Weiterleitung, Loader, Registry und native Klasse. Die praktische Installationsmatrix überprüft auch die tatsächliche Aliasauflösung nach Entfernung der alten PHP-Dateien. Die Standardpakete enthalten diese 45 Weiterleitungen vorläufig weiterhin.

Die historische HTML-JSON-Feed-Weiterleitung verwendet nun die bereits vorhandene native HTML-Feed-Implementierung, getrennt vom RAW-Einstieg. Dadurch entfällt die alte Implementierung mit nicht vorhandenen GCalendar-Bibliotheken. Zudem wurden die Legacy-View-Abhängigkeit für Tippspielbenutzer und ungenutzte CMS-Dateisystemimporte bereinigt, sowie die verschobenen Funktionen dokumentiert. Die neue CI muss diese Änderungen noch bestätigen.

### Erweiterte MVC- und Frontend-Alias-Prüfung (17. Dezember 2026)

Commit `a1335bf3db` hat alle acht regulären Installationstests bestanden ([Run 50153924522](https://github.com/diddipoeler/sportsmanagement/actions/runs/50153924522)). Beide reduzierten Upgrade-Szenarien waren erfolgreich; die beiden reduzierten Neuinstallationen scheiterten an einer veralteten Import-Testprüfung, die ausdrücklich ausgelassene Modelldateien verlangte ([Run 50153924288](https://github.com/diddipoeler/sportsmanagement/actions/runs/50153924288)). Diese Prüfung unterscheidet nun historische Ausgangsinstallation, vorhandene Weiterleitungsdateien und im Archiv absichtlich ausgelassene Dateien. Native Implementierung und Länder-Helper werden geprüft. Die 45 MVC-Kandidaten bleiben bis zur erfolgreichen vollständigen Matrix experimentell.

Für die nächste reduzierte Variante werden zusätzlich 32 ausdrücklich ausgewählte Administrator-MVC-Weiterleitungen geprüft. Damit umfasst der Backend-MVC-Versuch jetzt 77 Dateien. Die für Frontend-Aufrufe benötigten alten Administrator-Modelle `databasetool.php` und `jlextindividualsport.php` bleiben erhalten, ebenso die zentralen Ajax-, Match- und Project-Einstiegspunkte.

Zusätzlich werden 14 ausschließlich HTML betreffende Frontend-View-Weiterleitungen testweise ausgelassen. Ihre historischen Klassennamen werden nur im Site-Client und nur bei Bedarf über den nativen Loader registriert. Die konkurrierenden RAW/PDF-Einstiegspunkte sowie Matrix und Results bleiben separat. Die Installations- und Aliasprüfungen kontrollieren beide Clients ohne einzelne Weiterleitungsdateien. Insgesamt sind damit 91 MVC-/View-Kandidaten im reduzierten Testpaket, ohne die Standard-Update-Bereinigung zu erweitern.

### Freigabe der MVC-/View-Kandidaten und weitere Layout-Prüfung (18. Dezember 2026)

Commit `926aaf69dc` bestand alle acht regulären ([Run 50171929773](https://github.com/diddipoeler/sportsmanagement/actions/runs/50171929773)) und alle vier reduzierten ([Run 50171929574](https://github.com/diddipoeler/sportsmanagement/actions/runs/50171929574)) Installationsszenarien. Deshalb werden die 77 geprüften Backend-MVC- und 14 Frontend-HTML-View-Weiterleitungen nun auch im Standardpaket ausgelassen. Die Aliasauflösung wird in allen Installationsszenarien geprüft. Neue Upgrade-Testdateien prüfen die Entfernung unveränderter Modell- und View-Weiterleitungen sowie den Erhalt einer individuell veränderten View-Datei. Der Paketbuilder erfasst ausschließlich eindeutig identifizierte Weiterleitungen mit SHA-256-Prüfsummen für die Update-Bereinigung.

Zusätzlich werden 58 Backend- und 39 Frontend-Layout-Weiterleitungen (97 Dateien) ausschließlich im reduzierten Testpaket ausgelassen. Native Layouts bleiben in beiden Paketen erhalten. Gemeinsam verwendete Layouts, historische Match-Formulare und RAW-/PDF-Einstiegspunkte bleiben von diesem Schritt unberührt. Die 97 Kandidaten sind nicht Teil der Update-Bereinigung. Vier ältere statische CI-Prüfungen wurden an die bereits native Struktur und die gemeinsamen Loader angepasst. Die neue Installationsmatrix muss diesen Stand noch bestätigen; die bisherigen HTTP-Stichproben ersetzen keine vollständige Funktionsprüfung sämtlicher Ansichten.

### Strukturprüfung und weitere Layout-Kandidaten (18. Dezember 2026)

Die PHP-Prüfung sowie die vier zuvor korrigierten statischen CI-Prüfungen des Commits `0459a45e8f` waren erfolgreich. Alle acht regulären praktischen Installationsjobs ([Standard](https://github.com/diddipoeler/sportsmanagement/actions/runs/50252204366)) waren erfolgreich. Zwei der vier reduzierten Jobs ([reduziert](https://github.com/diddipoeler/sportsmanagement/actions/runs/50252204493)) waren erfolgreich, zwei waren beim Bearbeiten noch nicht abgeschlossen. Die 97 bisherigen Layout-Kandidaten bleiben daher experimentell.

Zusätzlich werden 17 Backend-Layout-Weiterleitungen (Kontrollzentrum, Kalenderimport, Spielerzuordnung/-upload, Projektpanel und Projektmannschaft) und neun Frontend-Layout-Weiterleitungen (Billard-Livespiele, Vereins-/Personen-/Projektmannschafts-/Mannschaftseditoren und Billardrangliste) im reduzierten Archiv ausgelassen. Damit sind 75 Backend- und 48 Frontend-Layoutdateien (123 insgesamt) experimentell; keine der 123 Dateien wird in die Standard-Update-Bereinigung aufgenommen. Gemeinsame Layouts, Spielbearbeitung und Feed-/PDF-Einstiege bleiben unangetastet. Nicht als UTF-8 lesbare historische Layouts werden ausdrücklich nicht als reine Weiterleitungen eingestuft.

Die automatische Strukturprüfung erfasst 582 historische PHP-Layouts mit entsprechendem nativem Pfad und überprüft deren Vorhandensein im Installationsarchiv sowie die Namespace-/Service-Struktur und native Quellen von 30 Joomla-Modulen und acht Joomla-Plugins. Eine vollständige Umstellung der Funktionen ist damit nicht bewiesen; die offenen Legacy-Implementierungen sind in `JOOMLA5-6-MIGRATION.md` aufgeführt.

### Native Ranking-/Spielbericht-View und Freigabe der 97 Layouts (18. Dezember 2026)

Die acht Standard- und alle vier reduzierten Installationstests des Commits `0459a45e8f` sind inzwischen erfolgreich ([Standard 50252204366](https://github.com/diddipoeler/sportsmanagement/actions/runs/50252204366), [reduziert 50252204493](https://github.com/diddipoeler/sportsmanagement/actions/runs/50252204493)). Damit werden 58 Backend- und 39 Frontend-Layout-Weiterleitungen auch in den regulären Installationsarchiven ausgelassen. In der Update-Bereinigung werden nur die unveränderten SHA-256-geprüften Altdateien erfasst. Die 26 weiteren Layout-Kandidaten aus Commit `930fd07eaa` bleiben im Standardpaket, bis die neuere praktische Matrix erfolgreich ist.

Die Frontend-View `Ranking/PdfView.php` verwendet dieselbe native Datenaufbereitung und dasselbe native Layout wie die Ranglisten-HTML-View; die separate Joomla-Dokumentart bleibt bestehen. Die frühere doppelte Ranking-Implementierung mit statischen Legacy-Modellzugriffen entfällt aus dem Archiv. Ein fehlender Joomla-PDF-Renderer wird hierdurch nicht ersetzt. Die tatsächliche Ranking-PDF-Ausgabe muss mit der verfügbaren Dokumentimplementierung getestet werden.

`Scoresheet/HtmlView.php` verwendet das vorhandene native Modell und den neuen `ScoresheetPdfService`. Der Service füllt weiterhin die vorhandenen Drei-/Fünf-Satz-PDF-Formulare. Je Seite werden maximal acht Spieler in die vorhandenen acht Formularfelder übernommen. Der HTML-Einstieg sendet eine private, nicht zwischengespeicherte PDF-Antwort ohne normales Seiten-HTML. RAW bleibt separat. Neue Regressionstests prüfen die Format-Aliase in beiden Ladereihenfolgen, die beiden tatsächlichen PDF-Formulare sowie die HTTP-PDF-Antwort in der Joomla-Upgrade-Testinstallation. Die PHP- und praktischen Laufzeittests des neuen Commits stehen noch aus. Die historischen Format-Einstiegspunkte bleiben in beiden Archiven; die beiden alten Implementierungsdateien unter src werden nicht automatisch aus bestehenden Installationen entfernt.

Die automatische Strukturauswertung ermittelt nun 33 von 34 Frontend-Formatpfaden sowie zehn weiterhin benötigte Site-View-Altimplementierungen in src. Globalviews bleibt als gemeinsame historische View-Klasse bestehen; die vollständige Legacy-Ablösung ist nicht abgeschlossen.

### Weitere geprüfte Layouts, Tippspielmodell und PDF-Korrektur (18. Dezember 2026)

Die acht Standard- und vier reduzierten Installationstests des Commits `930fd07eaa` sind erfolgreich ([Standard 50253397821](https://github.com/diddipoeler/sportsmanagement/actions/runs/50253397821), [reduziert 50253397989](https://github.com/diddipoeler/sportsmanagement/actions/runs/50253397989)). Die letzten 17 Backend- und neun Frontend-Layout-Kandidaten werden deshalb auch im Standardpaket ausgelassen; unveränderte Altdateien werden anhand ihrer Prüfsummen bereinigt.

Beim darauf folgenden Commit `1c90a3551b` waren sechs Neuinstallationstests erfolgreich; sechs Upgrade-Szenarien meldeten HTTP 500 bei der neuen Spielbericht-PDF-Prüfung. Ursache war unter anderem die leere FPDM-Filterregistrierung nach dem Vorladen der Filterklassen. Die Filterliste wird jetzt zuverlässig initialisiert. Die für die Formularbefüllung nicht benötigte Stream-Dekomprimierung erfolgt nur im Diagnosemodus. Der Regressionstest kontrolliert beide realen Formulare, zusätzlich einen befüllten Unicode-Wert und die PDF-Xref-Position. Die veraltete statische Division-View-Prüfung verwendet den zentralen Bridge-Vertrag. Die neue PHP-/Joomla-Laufzeitmatrix steht noch aus.

Die Implementierung des statischen Tippspielmodells wurde nach `site/src/Model/PredictionModel.php` verschoben. Der historische Einstieg lädt nur noch den nativen Klassennamen und registriert einen Alias; statische Zustände bleiben gemeinsam. Die bisherigen Tests prüfen den neuen Pfad, zusätzlich wird die Alias-Zustandsgleichheit geprüft. Die statischen Methoden und historische Aufrufer bleiben vorläufig kompatibel; die vollständige fachliche Ablösung dieser Methoden ist nicht Teil dieses Schrittes.

### Neun weitere native View-Aliase und CI-Bereinigung (18. Dezember 2026)

Beim Commit `272e5153b4` waren die neue Spielbericht-PDF-Prüfung, der Tippspielmodell-Alias-Test, alle acht Standard- und alle vier reduzierten Installationstests erfolgreich ([Standard 50257277137](https://github.com/diddipoeler/sportsmanagement/actions/runs/50257277137), [reduziert 50257277204](https://github.com/diddipoeler/sportsmanagement/actions/runs/50257277204)). Die PHP-Syntaxprüfung war erfolgreich, die Dokumentationsprüfung meldete fünf fehlende Funktionsbeschreibungen im verschobenen Modell. Die DI-Prüfung meldete vier Zugriffe auf die alte Input-Eigenschaft; beide Beanstandungen sind korrigiert. Der veraltete OpenLigaDB-Gate verlangt jetzt die bereits vorhandene öffentliche Datenbank-DI und weiterhin den zentralen Site-Anwendungsresolver.

Billardlivegames, Rankingplayerbillard, Ical, Jltournamenttree, Matchreport, Predictionuser, Rankingmatrix, Resultsmatrix und Resultsranking verwenden jetzt ihre vorhandenen namespaced HtmlView-Klassen auch über den historischen Klassennamen. Neun doppelte Altimplementierungen sind aus dem Quellbaum und den neu gebauten Archiven entfernt. Direkte Includes der historischen Einstiegspunkte bleiben möglich; Ical/HTML und Ical/RAW werden wie die anderen mehrformatigen Einstiege nicht automatisch miteinander verwechselt. Die Alias-Tests prüfen die direkten Includes und beide Ical-Ladereihenfolgen. Die neuen Weiterleitungsdateien bleiben vorerst in beiden Installationspaketen, die entfernten Implementierungsdateien werden noch nicht automatisch aus bestehenden Installationen gelöscht. Alte individuelle View-Overrides und direkte Aufrufe historischer Methoden können Anpassungen erfordern.

Somit verbleiben zwei View-Altimplementierungen: die gemeinsam verwendete Globalviews-Klasse im Frontend und Match im Backend. Die Layout-, Modul- und Plugin-Pfadabdeckung bleibt vollständig. Die erneute PHP- und Joomla-Laufzeitmatrix ist noch erforderlich.

### Vollständige native View-Pfadstruktur und weitere Paket-Kandidaten (18. Dezember 2026)

Die beiden verbleibenden View-Altimplementierungen, Globalviews/HTML und Administrator Match/HTML, wurden abgelöst. Globalviews ist ein nativer gemeinsamer Sublayout-Kontext mit beibehaltenem historischem Init-Hook; es gibt bewusst keine eigenständige Standardseite. Match verwendet die bestehende native View auch beim direkten Include des historischen HTML-Einstiegs. Aktionen wie Bildnavigation und Pressebericht-Bestätigung verbleiben in den abgesicherten Controller-Aufgaben; die früheren direkten Layouts `picture` und `savepressebericht` werden nicht gerendert. Individuelle alte Overrides müssen ggf. die Controller-Aufgaben verwenden. Die 29 ausschließlich auf die bisherige Match-Implementierung bezogenen, veralteten Einzelworkflows sind in den Administrator-View-Inventarworkflow und einen nativen Vertrags-/Alias-/Berechtigungstest konsolidiert. Andere Mehrdatei-Prüfungen bleiben erhalten.

Das Tippspielmodell verwendet den Site-Anwendungsresolver, Joomla-MailerFactoryInterface, die Anwendungskonfiguration und Joomla Date; der ungenutzte Legacy-Dokumentzugriff entfällt. Dies korrigiert die noch fehlgeschlagene öffentliche DI-Prüfung aus Commit `81cb80699b`. Die statische fachliche Logik bleibt kompatibel.

Acht weitere ausschließlich HTML-formatige Site-View-Weiterleitungen (Billardlivegames, Rankingplayerbillard, Jltournamenttree, Matchreport, Predictionuser, Rankingmatrix, Resultsmatrix und Resultsranking) werden im reduzierten Testpaket experimentell ausgelassen. In der Standardinstallation und ihrer SHA-256-Update-Bereinigung bleiben diese acht Weiterleitungen vorläufig erhalten. Ical und Globalviews bleiben explizite Einstiege. Bereits in früheren Installationen vorhandene doppelte Implementierungsdateien werden noch nicht automatisch gelöscht. Automatische Strukturprüfung: 111/111 Backend- und 34/34 Frontend-View-Formatpfade; keine LegacyView.php-Implementierungen in den Komponenten-src/View-Verzeichnissen; alle 582 Layoutpfade sowie 30 Module und acht Plugins sind erfasst. Die neue PHP-/Joomla-Laufzeitmatrix muss noch erfolgreich abgeschlossen werden.
