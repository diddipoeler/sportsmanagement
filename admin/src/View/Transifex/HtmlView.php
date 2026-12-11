<?php
/**
 * Native Joomla 5/6 administrator translation overview.
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Administrator\View\Transifex;

\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Administrator\Helper\TransifexHelper;
use Diddipoeler\Component\SportsManagement\Administrator\Service\SportsManagementAdministratorApplicationResolver;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\CMS\Toolbar\ToolbarHelper;
use Joomla\CMS\Session\Session;

final class HtmlView extends BaseHtmlView
{
    public array $language = [];
    public string $request_url = '';
    public string $sortColumn = '';
    public string $sortDirection = '';
    public bool $canSynchronise = false;

    public function display($tpl = null)
    {
        $app = SportsManagementAdministratorApplicationResolver::resolve();
        $this->request_url = 'index.php?option=com_sportsmanagement&view=transifex';
        $this->language = [];
        $tag = (string) ComponentHelper::getParams('com_languages')->get('site', 'en-GB');
        // Synchronisation writes language files, so only administrators may run it.
        $this->canSynchronise = $app->getIdentity()->authorise('core.admin', 'com_sportsmanagement')
            && !in_array($tag, ['de-DE', 'en-GB'], true);
        if ($app->getInput()->post->getInt('synchronise', 0) === 1) {
            if (!$this->canSynchronise || !Session::checkToken('post')) {
                throw new \RuntimeException(Text::_('JERROR_ALERTNOAUTHOR'), 403);
            }
            $code = TransifexHelper::getLangCode($tag);
            if (is_string($code) && $code !== '') {
                $response = TransifexHelper::getData('resources');
                $resources = json_decode($response['data'] ?? '[]');
                $files = [];
                foreach (is_array($resources) ? $resources : [] as $resource) {
                    if (!is_object($resource) || !is_string($resource->name ?? null)
                        || !is_string($resource->slug ?? null)
                        || !preg_match('/^[A-Za-z0-9][A-Za-z0-9_.-]*$/D', $resource->slug)) {
                        continue;
                    }
                    $response = TransifexHelper::getData('resource/' . $resource->slug . '/stats');
                    $stats = json_decode($response['data'] ?? '{}');
                    $entry = is_object($stats) ? ($stats->{$code} ?? null) : null;
                    $files[] = (object) [
                        'file' => $resource->name,
                        'slug' => $resource->slug,
                        'languagetag' => $tag,
                        'language' => $code,
                        'images' => '',
                        'completed' => (string) ($entry->completed ?? ''),
                        'untranslated_words' => $entry->untranslated_words ?? 0,
                        'untranslated_entities' => $entry->untranslated_entities ?? 0,
                        'translated_words' => $entry->translated_words ?? 0,
                        'translated_entities' => $entry->translated_entities ?? 0,
                    ];
                }
                if ($files) {
                    $this->language = TransifexHelper::updatelanguage($files, $tag) ?? [];
                }
            }
        }
        $app->getInput()->set('hidemainmenu', true);
        ToolbarHelper::title(Text::_('COM_SPORTSMANAGEMENT_ADMIN_TRANSIFEX'), 'transifex');
        ToolbarHelper::back('JPREV', 'index.php?option=com_sportsmanagement');
        parent::display($tpl);
    }
}
