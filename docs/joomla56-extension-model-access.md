# Modellzugriff aus eigenen JSM-Extensions (Joomla 5 und 6)

Für vertrauenswürdige PHP-Erweiterungen im Administratorbereich steht die Klasse
`Diddipoeler\Component\SportsManagement\Administrator\Helper\ExtensionHelper`
zur Verfügung. Sie verwendet die MVCFactory der installierten Komponente und
damit deren Datenbankauflösung. Sie ersetzt nicht die Berechtigungsprüfung
für einzelne Lese- oder Schreiboperationen.

## Projekt und Spieltage lesen

```php
<?php
defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Administrator\Helper\ExtensionHelper;
use Diddipoeler\Component\SportsManagement\Administrator\Model\ProjectModel;
use Diddipoeler\Component\SportsManagement\Administrator\Service\SportsManagementAdministratorApplicationResolver;

$app = SportsManagementAdministratorApplicationResolver::resolve();
$pid = $app->getInput()->getInt('pid', 0);
if ($pid <= 0) {
    return;
}

$roundsModel = ExtensionHelper::getModel('Rounds');
$project = ProjectModel::getProject($pid);
if (!$project) {
    return;
}

echo htmlspecialchars((string) $project->name, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
echo ' – Spieltage: ' . $roundsModel->getRoundsCount($pid);
```

Der Helper erzeugt bei jedem Aufruf eine Modellinstanz, standardmäßig mit
`ignore_request => true`. Für Frontend-Modellklassen aus einer Administrator-
Extension kann als zweites Argument `'Site'` angegeben werden. Einige Site-Modelle
benötigen jedoch zusätzlichen Frontend-Kontext und sind nicht ohne Weiteres
in jeder Administrator-Anfrage verwendbar.

Statische Modellfunktionen mit eigenem Datenbankselektor müssen weiterhin
den passenden Selektor erhalten. Der Helper ändert diese Funktionssignaturen nicht.
Modellnamen nicht direkt aus URL-Parametern übernehmen. Für Schreiboperationen
sind insbesondere die passende ACL-Berechtigung, ein POST-Token und die
Validierung der Projektzugehörigkeit erforderlich. Alte Extensions bleiben
unverändert; eine Migration ist freiwillig.
