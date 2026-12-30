<?php
/**
 * Native combined ranking and matrix layout.
 * @version 5.6.0
 * @author SportsManagement contributors
 * @copyright Copyright (C) SportsManagement contributors
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */
\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Site\Service\MediaWikiPublisher;
use Diddipoeler\Component\SportsManagement\Site\Service\RankingWikiExport;
use Diddipoeler\Component\SportsManagement\Site\Helper\IconHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Session\Session;

if (!$this->project) {
    return;
}

$wikiApp = $this->app;
$wikiIdentity = $wikiApp->getIdentity();
$canPublishWiki = !empty($this->config['show_button_download_mediawiki'])
    && $wikiIdentity && !$wikiIdentity->guest
    && $wikiIdentity->authorise('core.edit', 'com_sportsmanagement');

// Only an authorised, token-verified POST can invoke the publishing service.
if ($wikiApp->getInput()->post->get('insertwikipage', null, 'raw') !== null) {
    if (!$canPublishWiki || !Session::checkToken('post')) {
        throw new \RuntimeException(Text::_('JERROR_ALERTNOAUTHOR'), 403);
    }

    try {
        $params = ComponentHelper::getParams('com_sportsmanagement');
        $pageText = RankingWikiExport::build(
            $this->project,
            $this->rankingPresentation ?? [],
            $this->teams ?? [],
            $this->results ?? []
        );
        $result = MediaWikiPublisher::publish(
            (string) $params->get('mediawikilink', ''),
            (string) $params->get('mediawikiusername', ''),
            (string) $params->get('mediawikipassword', ''),
            (string) ($this->project->name ?? ''),
            $pageText,
            null,
            RankingWikiExport::seasonCategory($this->project)
        );
        $wikiApp->enqueueMessage(Text::_('JLIB_APPLICATION_SAVE_SUCCESS'), 'message');
    } catch (\Throwable) {
        // Never expose credentials, API payloads or transport exceptions in the page.
        $wikiApp->enqueueMessage(Text::_('JERROR_AN_ERROR_HAS_OCCURRED'), 'error');
    }
}

$escape = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$staffelId = $this->project->staffel_id ?? null;
$staffelLabel = (is_string($staffelId) || is_int($staffelId)) && trim((string) $staffelId) !== ''
    ? ' Staffel-ID[' . (string) $staffelId . ']' : '';
$sections = (int) $this->params->get('what_to_show_first', 0) === 1 ? ['matrix', 'ranking'] : ['ranking', 'matrix'];
if (($this->rankingPresentation['hasRounds'] ?? true) === false) {
    $sections = ['ranking'];
}
?>

<?php if ($canPublishWiki) : ?>
    <form action="" method="post" class="mb-3">
        <?= HTMLHelper::_('form.token') ?>
        <button type="submit" class="btn btn-secondary" name="insertwikipage" value="1">
            <?= HTMLHelper::_('image', 'media/com_sportsmanagement/jl_images/mediawiki.png', Text::_('COM_SPORTSMANAGEMENT_FES_OVERALL_PARAM_LABEL_SHOW_BUTTON_DOWNLOAD_MEDIAWIKI'), ['width' => 40]) ?>
            MediaWiki
        </button>
    </form>
<?php endif; ?>





<div class="<?= $escape($this->divclasscontainer) ?>" id="rankingmatrix" data-jsm-ranking>
    <h1 class="h3"><?= $escape((string) ($this->project->name ?? '') . $staffelLabel) ?></h1>
    <?= $this->loadTemplate('projectnavigation') ?>
    <?php if (!empty($this->config['show_button_download_pdf']) || !empty($this->config['show_button_download_excel']) || !empty($this->config['show_button_download_mediawiki'])) : ?>
        <div class="d-flex flex-wrap gap-2 mb-3 ranking-export-controls">
            <?php if (!empty($this->config['show_button_download_pdf'])) : ?>
                <button type="button" class="btn btn-secondary" data-ranking-export="print"><?= IconHelper::label('print', 'PDF / ' . Text::_('JGLOBAL_PRINT')) ?></button>
            <?php endif; ?>
            <?php if (!empty($this->config['show_button_download_excel'])) : ?>
                <button type="button" class="btn btn-secondary" data-ranking-export="excel"><?= IconHelper::label('excel', 'Excel') ?></button>
            <?php endif; ?>
            <?php if (!empty($this->config['show_button_download_mediawiki'])) : ?>
                <button type="button" class="btn btn-secondary" data-ranking-export="mediawiki"><?= IconHelper::label('mediawiki', 'MediaWiki') ?></button>
            <?php endif; ?>
        </div>
    <?php endif; ?>
    <?php foreach ($sections as $section) : ?>
        <section class="mb-4" id="rankingmatrix-<?= $section ?>">
            <?php if ($section === 'ranking') : ?>
                <h2 class="h4"><?= $escape(Text::_('COM_SPORTSMANAGEMENT_RANKING_PAGE_TITLE')) ?></h2>
            <?php endif; ?>
            <?= $this->loadTemplate($section) ?>
            <?php if ($section === 'ranking') : ?>
                <?= $this->loadTemplate('projectinfo') ?>
            <?php endif; ?>
        </section>
    <?php endforeach; ?>
</div>
