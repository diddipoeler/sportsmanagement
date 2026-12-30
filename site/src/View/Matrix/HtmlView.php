<?php
/**
 * Native Joomla 5/6 frontend SportsManagement Matrix view.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Site\View\Matrix;

\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Site\Model\MatrixModel;
use Diddipoeler\Component\SportsManagement\Site\View\SportsManagementProjectHtmlView;
use Joomla\CMS\Document\HtmlDocument;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Uri\Uri;

/** Joomla 5/6 site view for the matrix layout. */
final class HtmlView extends SportsManagementProjectHtmlView
{
    public int $divisionid = 0;
    public int $roundid = 0;
    public ?object $round = null;
    public array $teams = [];
    public array $results = [];
    public array $russiamatrix = [];
    public array $divisions = [];
    public array $favteams = [];

    /**
     * Initialise the native Joomla 5/6 matrix view without prioritising old layouts.
     *
     * Joomla MVC resolves site/tmpl/matrix/default.php automatically. Removing
     * the old addTemplatePath() override ensures that it does not shadow the
     * safe native template with a legacy script relying on the removed static
     * Factory::getApplication() API. Joomla template overrides still work.
     *
     * @param array $config Joomla view configuration.
     */
    public function __construct($config = [])
    {
        parent::__construct($config);
    }

    /**
     * Prepare the project results matrix and division-based presentations.
     * Validates the native MatrixModel, loads the current round, teams and
     * results, optionally builds the Russian matrix and division notes,
     * and registers the component stylesheet and translated document title.
     * Restricts legacy team-name settings to known display columns so an
     * array or sensitive object property cannot reach the native matrix
     * renderer. Uses Joomla's own template lookup for safe default HTML.
     * @return void
     * @throws \RuntimeException If MatrixModel is unavailable.
     */
    protected function prepareView(): void
    {
        $model = $this->getModel();

        if (!$model instanceof MatrixModel) {
            throw new \RuntimeException('Matrix view requires MatrixModel.', 500);
        }

        $this->divisionid = $model->getDivisionId();
        $this->roundid = MatrixModel::$roundid;
        $this->division = $model->getDivision();
        $this->round = $model->getRound();

        $this->teams = $model->getProjectTeamsIndexed($this->divisionid);
        // Legacy template settings can be malformed or point at arbitrary
        // object properties; accept only public team-name fields.
        $configuredTeamName = $this->config['teamnames'] ?? 'name';
        $teamNameField = is_string($configuredTeamName)
            && in_array($configuredTeamName, ['name', 'short_name', 'middle_name'], true)
                ? $configuredTeamName
                : 'name';
        $this->config['teamnames'] = $teamNameField;

        foreach ($this->teams as $team) {
            if (!is_object($team)) {
                continue;
            }

            $displayName = $team->{$teamNameField} ?? null;
            if (is_string($displayName) && trim($displayName) !== '') {
                $team->name = $displayName;
            }
        }

        if (!isset($this->config['image_placeholder'])) {
            $this->config['image_placeholder'] = '';
        }

        if ($this->project) {
            $this->results = $model->getMatrixResults((int) $this->project->id);
        }

        if (!empty($this->config['show_matrix_russia'])) {
            $this->russiamatrix = $model->getRussiaMatrixResults($this->teams, $this->results);
        }

        if (($this->project->project_type ?? '') === 'DIVISIONS_LEAGUE' && $this->divisionid === 0) {
            $this->divisions = $model->getDivisions();
            $this->attachDivisionRankingNotes();
        }

        if ($this->project !== null) {
            $this->favteams = $model->getFavTeams();
        }

        $pageTitle = Text::_('COM_SPORTSMANAGEMENT_MATRIX_PAGE_TITLE');
        if (!empty($this->project->name)) {
            $pageTitle .= ': ' . $this->project->name;
        }
        $document = $this->getDocument();
        if ($document instanceof HtmlDocument) {
            $document->getWebAssetManager()->useStyle('fontawesome');
        }
        $document->setTitle($pageTitle);

        if ($document instanceof HtmlDocument) {
            if (!empty($this->config['show_button_download_pdf'])
                || !empty($this->config['show_button_download_excel'])
                || !empty($this->config['show_button_download_mediawiki'])) {
                $document->getWebAssetManager()->registerAndUseScript(
                    'com_sportsmanagement.ranking.export',
                    'components/com_sportsmanagement/assets/js/ranking-export.js',
                    ['version' => 'auto'], ['defer' => true]
                );
            }
            $base = Uri::root(true);
            $document->getWebAssetManager()->registerAndUseStyle(
                'com_sportsmanagement.site.matrix',
                $base . '/components/com_sportsmanagement/assets/css/matrix.css'
            );
        }
    }

    /**
     * Attach escaped starting-point adjustment notes to each division.
     * Finds the divisions related to match results and formats team
     * names, point differences and reasons for the existing matrix template.
     * @return void
     */
    private function attachDivisionRankingNotes(): void
    {
        $rankingReasons = [];

        foreach ($this->results as $result) {
            $divisionId = (int) ($result->division_id ?? 0);
            if ($divisionId <= 0) {
                continue;
            }

            foreach ($this->teams as $team) {
                $projectTeamId = (int) ($team->projectteamid ?? 0);
                if (
                    $projectTeamId !== (int) ($result->projectteam1_id ?? 0)
                    && $projectTeamId !== (int) ($result->projectteam2_id ?? 0)
                ) {
                    continue;
                }

                // Keep the project team's actual division for matrix section filtering.
                if ((int) ($team->division_id ?? 0) !== $divisionId) {
                    continue;
                }
                $startPoints = (float) ($team->start_points ?? 0);
                if ($startPoints == 0.0) {
                    continue;
                }

                $color = $startPoints < 0 ? 'red' : 'green';
                $teamName = (string) ($team->name ?? '');
                $reason = (string) ($team->reason ?? '');
                $rankingReasons[$divisionId][$teamName] = sprintf(
                    '<span style="color:%s">%s: %s Punkte Grund: %s</span>',
                    $color,
                    htmlspecialchars($teamName, ENT_QUOTES, 'UTF-8'),
                    htmlspecialchars((string) $startPoints, ENT_QUOTES, 'UTF-8'),
                    htmlspecialchars($reason, ENT_QUOTES, 'UTF-8')
                );
            }
        }

        foreach ($this->divisions as $division) {
            $divisionId = (int) ($division->id ?? 0);
            if (isset($rankingReasons[$divisionId])) {
                $division->notes = trim((string) ($division->notes ?? '') . ' ' . implode(', ', $rankingReasons[$divisionId]));
            }
        }
    }
}
