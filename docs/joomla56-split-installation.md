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

## Hosting

Getrennte Archive reduzieren den Platzbedarf eines einzelnen Installationsvorgangs. Die endgültige Anzahl installierter Dateien hängt davon ab, welche Erweiterungen installiert werden. Eine bestehende Hosting-Dateiquote wird dadurch nicht automatisch erhöht.
