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

    protected function requiresLegacyPresentationDependencies(): bool
    {
        return false;
    }

    protected function requiresJceMediaBox(): bool
    {
        return false;
    }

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
            $assets = $document->getWebAssetManager();
            foreach ([
                'jspdf' => ['https://unpkg.com/jspdf@2.5.2/dist/jspdf.umd.min.js', []],
                'autotable' => ['https://unpkg.com/jspdf-autotable@3.8.3/dist/jspdf.plugin.autotable.js', ['com_sportsmanagement.rankingplayerbillard.jspdf']],
                'html2canvas' => ['https://html2canvas.hertzen.com/dist/html2canvas.min.js', []],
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
