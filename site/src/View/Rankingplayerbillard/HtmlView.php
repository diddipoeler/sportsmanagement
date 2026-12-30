<?php
/**
 * Native Joomla 5/6 Billard player ranking view.
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Site\View\Rankingplayerbillard;

\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Site\Model\RankingplayerbillardModel;
use Diddipoeler\Component\SportsManagement\Site\Service\BillardRankingCalculator;
use Diddipoeler\Component\SportsManagement\Site\View\SportsManagementProjectHtmlView;
use Joomla\CMS\Document\HtmlDocument;

final class HtmlView extends SportsManagementProjectHtmlView
{
    public array $ranking = [];
    public array $rounds = [];

    /**
     * Use the native model and calculator without the historical presentation bootstrap.
     * @return bool False because this ranking needs no legacy dependencies.
     */
    protected function requiresLegacyPresentationDependencies(): bool
    {
        return false;
    }

    /**
     * Disable the legacy media lightbox for the ranking table and export controls.
     * @return bool False because the view does not render modal images.
     */
    protected function requiresJceMediaBox(): bool
    {
        return false;
    }

    /**
     * Validate the selected project, calculate billiards ranking rows, and register export assets.
     * @return void
     * @throws \RuntimeException If the model or published project is unavailable.
     */
    protected function prepareView(): void
    {
        $model = $this->getModel();
        if (!$model instanceof RankingplayerbillardModel) {
            throw new \RuntimeException('Billard ranking model unavailable.', 500);
        }
        if (!$this->project || (int) ($this->project->published ?? 0) !== 1) {
            throw new \RuntimeException('Project not found.', 404);
        }

        $this->rounds = $model->getRounds('ASC', false);
        $this->ranking = $model->prepareRankingRows(
            BillardRankingCalculator::calculate($model->getMatchSingles())
        );

        $document = $this->getDocument();
        if ($document instanceof HtmlDocument) {
            $document->getWebAssetManager()->useStyle('fontawesome');
            $assets = $document->getWebAssetManager();
            foreach ([
                'jspdf' => ['https://unpkg.com/jspdf@2.5.2/dist/jspdf.umd.min.js', []],
                'autotable' => ['https://unpkg.com/jspdf-autotable@3.8.3/dist/jspdf.plugin.autotable.js', ['com_sportsmanagement.rankingplayerbillard.jspdf']],

            ] as $suffix => [$uri, $dependencies]) {
                $name = 'com_sportsmanagement.rankingplayerbillard.' . $suffix;
                if (!$assets->assetExists('script', $name)) {
                    $assets->registerScript($name, $uri, [], [], $dependencies);
                }
                $assets->useScript($name);
            }
        }
    }
}
