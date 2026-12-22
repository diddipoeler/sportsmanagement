<?php
/**
 * Joomla 5/6 administrator individual-match request context.
 *
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Administrator\Service;

\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Administrator\Helper\LegacyModelDatabaseHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\Database\DatabaseInterface;

/** Shared request and database context for individual-game mutations. */
final class IndividualMatchAdminRequestService
{
    /**
     * Read the native editor's POST data without coercing identifiers.
     * Preserves legacy project-state fallback if the project field is absent,
     * but rejects conflicting POST and selected database modes.
     * @param object $app Active Joomla administrator application.
     * @return array Normalised project, fixture and database context plus submitted fields.
     */
    public static function read(object $app): array
    {
        $input = $app->getInput();
        if ($input->getMethod() !== 'POST') {
            throw new \RuntimeException(Text::_('JERROR_ALERTNOAUTHOR'), 403);
        }
        return self::normalise($input->post->getArray(), $app);
    }

    /**
     * Validate explicitly supplied compatibility form data with the active context.
     * @param array $post Form values.
     * @param object $app Active administrator application.
     * @return array Normalised write context.
     */
    public static function normalise(array $post, object $app): array
    {
        $project = IndividualMatchAdminService::positiveId($post['project_id'] ?? $app->getUserState('com_sportsmanagement.pid', 0));
        $match = IndividualMatchAdminService::positiveId($post['match_id'] ?? null);
        $mode = LegacyModelDatabaseHelper::selector();
        $rawMode = $post['cfg_which_database'] ?? $mode;
        if ($project <= 0 || $match <= 0 || (!is_int($rawMode) && !is_string($rawMode))
            || strlen((string) $rawMode) > 64 || !preg_match('/^0*[01]$/D', (string) $rawMode)
            || (int) $rawMode !== $mode) {
            throw new \InvalidArgumentException('Invalid individual match write context.', 400);
        }

        $post['project_id'] = $project;
        $post['match_id'] = $match;
        $post['cfg_which_database'] = $mode;
        return $post;
    }

    /**
     * Ensure an explicit external selection cannot mutate the primary fallback database.
     * @param DatabaseInterface $database Driver resolved by the existing Joomla database bridge.
     * @return DatabaseInterface Checked database driver.
     */
    public static function requireSelectedDatabase(DatabaseInterface $database): DatabaseInterface
    {
        if (LegacyModelDatabaseHelper::selector() === 1
            && $database === Factory::getContainer()->get(DatabaseInterface::class)) {
            throw new \RuntimeException(Text::_('JERROR_ALERTNOAUTHOR'), 403);
        }
        return $database;
    }

    /**
     * Build the canonical editor route from the validated context.
     * Round and teams are reloaded from the parent fixture by the view.
     * @param array $post Normalised editor context.
     * @return string Editor URL.
     */
    public static function editorUrl(array $post): string
    {
        return 'index.php?option=com_sportsmanagement&view=jlextindividualsportes&tmpl=component'
            . '&pid=' . $post['project_id'] . '&id=' . $post['match_id']
            . '&cfg_which_database=' . $post['cfg_which_database'];
    }
}
