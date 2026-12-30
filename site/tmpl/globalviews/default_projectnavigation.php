<?php
/**
 * Shared previous/next project navigation for native ranking layouts.
 * @version 5.6.0
 * @author SportsManagement contributors
 * @copyright Copyright (C) SportsManagement contributors
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */
\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Site\Helper\IconHelper;
use Diddipoeler\Component\SportsManagement\Site\Helper\ProjectNavigationHelper;
use Diddipoeler\Component\SportsManagement\Site\Helper\SiteRouteHelper;
use Diddipoeler\Component\SportsManagement\Site\Model\SportsManagementProjectModel;

$viewName = (string) ($this->view ?? '');
$config = (array) ($this->config ?? []);
$project = $this->project ?? null;
$input = $this->input ?? $this->jinput ?? null;

if (in_array($viewName, ['ranking', 'rankingmatrix'], true) && $project) {
    $showNavigation = array_key_exists('show_project_navigation', $config)
        ? (bool) $config['show_project_navigation']
        : true;

    if ($showNavigation) {
        $model = $this->getModel();
        if ($model instanceof SportsManagementProjectModel) {
            $database = $model->getSportsManagementDatabase();
            $previousProject = ProjectNavigationHelper::previous($database, $project);
            $nextProject = ProjectNavigationHelper::next($database, $project);
            $databaseSelector = (int) ($this->databaseSelector ?? ($input ? $input->getInt('cfg_which_database', 0) : 0)) === 1 ? 1 : 0;
            ?>
            <div class="row mb-3" data-jsm-project-navigation>
                <div class="col-sm-6 text-start">
                    <?php if ($previousProject) :
                        $previousLink = SiteRouteHelper::view($viewName, [
                            'cfg_which_database' => $databaseSelector,
                            's' => (int) ($previousProject->season_id ?? 0),
                            'p' => (string) ($previousProject->slug ?? $previousProject->id ?? ''),
                            'type' => 0,
                            'r' => 0,
                            'from' => 0,
                            'to' => 0,
                            'division' => 0,
                        ]);
                        ?>
                        <a data-jsm-season-navigation="previous" href="<?php echo htmlspecialchars($previousLink, ENT_QUOTES, 'UTF-8'); ?>"
                           class="btn btn-primary btn-sm active"
                           role="button"><?php echo IconHelper::label('previous', (string) $previousProject->name); ?></a>
                    <?php endif; ?>
                </div>
                <div class="col-sm-6 text-end">
                    <?php if ($nextProject) :
                        $nextLink = SiteRouteHelper::view($viewName, [
                            'cfg_which_database' => $databaseSelector,
                            's' => (int) ($nextProject->season_id ?? 0),
                            'p' => (string) ($nextProject->slug ?? $nextProject->id ?? ''),
                            'type' => 0,
                            'r' => 0,
                            'from' => 0,
                            'to' => 0,
                            'division' => 0,
                        ]);
                        ?>
                        <a data-jsm-season-navigation="next" href="<?php echo htmlspecialchars($nextLink, ENT_QUOTES, 'UTF-8'); ?>"
                           class="btn btn-primary btn-sm active"
                           role="button"><?php echo htmlspecialchars((string) $nextProject->name, ENT_QUOTES, 'UTF-8') . ' ' . IconHelper::icon('next'); ?></a>
                    <?php endif; ?>
                </div>
            </div>
            <?php
        }
    }
}
