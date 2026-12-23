<?php
/**
 * Local frontend entity editor access boundary for Joomla 5 and 6.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Site\Service;

\defined('_JEXEC') or die;

use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\Language\Text;

/** Shared access and database context for the local frontend entity editors. */
final class FrontendEntityEditContext
{
    /**
     * Require an authenticated component editor and the local database.
     *
     * These master-data editors operate on Joomla's injected local table
     * connection. External read access is not permission to change matching
     * local record IDs. Reject an alternate or malformed mode rather than
     * silently falling back to the local database.
     * @param CMSApplicationInterface $app Active site application.
     * @param bool $club Whether the additional club.edit permission applies.
     * @param array $post Explicit submitted context, if any.
     * @return void
     */
    public static function assertAccess(CMSApplicationInterface $app, bool $club = false, array $post = []): void
    {
        $identity = $app->getIdentity();
        if ($identity === null || (int) $identity->id <= 0
            || (!$identity->authorise('core.edit', 'com_sportsmanagement')
                && (!$club || !$identity->authorise('club.edit', 'com_sportsmanagement')))) {
            throw new \RuntimeException(Text::_('JERROR_ALERTNOAUTHOR'), 403);
        }

        $raw = $app->getInput()->get('cfg_which_database', 0, 'raw');
        foreach ([$raw, array_key_exists('cfg_which_database', $post) ? $post['cfg_which_database'] : $raw] as $choice) {
            $mode = SiteModelFactory::validateDatabaseMode($choice);
            if ($mode === null) {
                throw new \RuntimeException(Text::_('JERROR_AN_ERROR_HAS_OCCURRED'), 400);
            }
            if ($mode !== 0) {
                throw new \RuntimeException(Text::_('JERROR_ALERTNOAUTHOR'), 403);
            }
        }
    }

    /**
     * Parse a record or navigation identifier without Joomla's lossy integer filter.
     * @param mixed $value Unfiltered input value.
     * @return int Positive decimal ID, or zero when absent or malformed.
     */
    public static function positiveId(mixed $value): int
    {
        if (!is_int($value) && (!is_string($value) || !preg_match('/^[0-9]+$/D', $value))) {
            return 0;
        }
        if (is_string($value)) {
            $value = ltrim($value, '0');
        }
        $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        return $id === false ? 0 : $id;
    }
}
