<?php
/**
 * Joomla 5/6 administrator individual-sport form model.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Administrator\Model;

\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Administrator\Helper\SportsManagementDatabaseResolver;
use Diddipoeler\Component\SportsManagement\Administrator\Service\IndividualMatchAdminService;
use Diddipoeler\Component\SportsManagement\Administrator\Service\IndividualMatchAdminRequestService;
use Diddipoeler\Component\SportsManagement\Administrator\Service\IndividualMatchWriteService;
use Diddipoeler\Component\SportsManagement\Administrator\Table\MatchSingleTable;
use Joomla\CMS\Date\Date;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;

/** Joomla 5/6 compatibility form model for individual-match rows. */
final class JlextindividualsportModel extends SportsManagementAdminModel
{
    /**
     * Create the native single-match table for individual sports.
     * @param string $type Requested table type.
     * @param string $prefix Joomla table prefix.
     * @param array $config Additional table options.
     * @return MatchSingleTable Table bound to the component database.
     */
    public function getTable($type = 'MatchSingle', $prefix = 'Administrator', $config = [])
    {
        return new MatchSingleTable($this->getDatabase());
    }

    /**
     * Generate individual match rows through the native admin service.
     *
     * @return array{0:int,1:int} Numbers of inserted and failed matches.
     */
    public function generatematchsingles(): array
    {
        $app = $this->administratorApplication();
        $identityId = $this->requireImportIdentityId($app, 'core.create');
        $post = IndividualMatchAdminRequestService::read($app);
        return (new IndividualMatchAdminService($this->writeDatabase()))->generateSingles(
            $post,
            $identityId,
            (new Date())->toSql()
        );
    }

    /**
     * Create an individual match through the native admin service.
     * @param array $post Submitted individual match values.
     * @return bool Whether a match was added.
     */
    public function addmatch(array $post = []): bool
    {
        $identity = $this->administratorApplication()->getIdentity();

        if ($identity === null || !$identity->authorise('core.create', 'com_sportsmanagement')) {
            throw new \RuntimeException(\Joomla\CMS\Language\Text::_('JERROR_ALERTNOAUTHOR'), 403);
        }

        $app = $this->administratorApplication();
        $post = $post ? IndividualMatchAdminRequestService::normalise($post, $app)
            : IndividualMatchAdminRequestService::read($app);
        return (new IndividualMatchAdminService($this->writeDatabase()))->addMatch($post);
    }

    /**
     * Persist short-form individual match changes from POST.
     * Delegates to the native write service and records the current user.
     * @return bool Whether the changes were saved.
     */
    public function saveshort(): bool
    {
        $app = $this->administratorApplication();
        $identityId = $this->requireImportIdentityId($app);
        $post = IndividualMatchAdminRequestService::read($app);
        $rawIds = $app->getInput()->post->get('cid', [], 'raw');
        if (!is_array($rawIds) || count($rawIds) > 500) {
            return false;
        }
        $ids = array_values(array_filter(array_map([IndividualMatchAdminService::class, 'positiveId'], $rawIds)));
        return (new IndividualMatchWriteService($this->writeDatabase()))->saveShort(
            $post,
            $ids,
            $identityId,
            (new Date())->toSql()
        );
    }

    /**
     * Delete selected individual matches via the native service.
     * @param array $pks Selected match identifiers.
     * @return bool Whether the matches were deleted.
     */
    public function delete(&$pks): bool
    {
        $identity = $this->administratorApplication()->getIdentity();

        if ($identity === null || !$identity->authorise('core.delete', 'com_sportsmanagement')) {
            throw new \RuntimeException(\Joomla\CMS\Language\Text::_('JERROR_ALERTNOAUTHOR'), 403);
        }

        $post = IndividualMatchAdminRequestService::read($this->administratorApplication());
        return (new IndividualMatchAdminService($this->writeDatabase()))->deleteSingles((array) $pks, $post);
    }

    /**
     * Read individual match rows for a player's selected team and project.
     *
     * Backwards-compatible reader for external templates; component code
     * should prefer IndividualMatchReadService.
     *
     * @param int $projectId Project identifier.
     * @param int $projectTeamId Project-team identifier.
     * @param int $seasonTeamPersonId Player membership identifier.
     * @param string $matchType Individual match type.
     * @param string $homeAway Which team side to select.
     * @return array<int,object> Individual match records.
     */
    public static function getmatchsingle_rowshome(
        $projectId = 0,
        $projectTeamId = 0,
        $seasonTeamPersonId = 0,
        $matchType = 'SINGLE',
        $homeAway = 'HOME'
    ): array {
        $projectId = (int) $projectId;
        $projectTeamId = (int) $projectTeamId;
        $seasonTeamPersonId = (int) $seasonTeamPersonId;

        if ($projectId <= 0 || $projectTeamId <= 0 || $seasonTeamPersonId <= 0) {
            return [];
        }

        $db = self::sportsDatabase();
        $side = strtoupper((string) $homeAway) === 'AWAY' ? 2 : 1;
        $matchType = (string) $matchType;
        $query = $db->createQuery()
            ->select($db->quoteName('ms') . '.*')
            ->from($db->quoteName('#__sportsmanagement_match_single', 'ms'))
            ->join(
                'INNER',
                $db->quoteName('#__sportsmanagement_round', 'r')
                . ' ON ' . $db->quoteName('r.id') . ' = ' . $db->quoteName('ms.round_id')
            )
            ->where($db->quoteName('r.project_id') . ' = :projectId')
            ->where($db->quoteName('ms.projectteam' . $side . '_id') . ' = :projectTeamId')
            ->where($db->quoteName('ms.teamplayer' . $side . '_id') . ' = :seasonTeamPersonId')
            ->where($db->quoteName('ms.match_type') . ' = :matchType')
            ->bind(':projectId', $projectId, ParameterType::INTEGER)
            ->bind(':projectTeamId', $projectTeamId, ParameterType::INTEGER)
            ->bind(':seasonTeamPersonId', $seasonTeamPersonId, ParameterType::INTEGER)
            ->bind(':matchType', $matchType, ParameterType::STRING);

        return $db->setQuery($query)->loadObjectList() ?: [];
    }

    /**
     * Require component edit access for individual match writes.
     *
     * @param mixed $app Active Joomla administrator application.
     * @param string $action Required component permission.
     * @return int ID of the administrator authorised to edit matches.
     * @throws \RuntimeException If authentication or component edit access is absent.
     */
    private function requireImportIdentityId($app, string $action = 'core.edit'): int
    {
        $identity = $app->getIdentity();

        if ($identity === null || (int) ($identity->id ?? 0) <= 0
            || !$identity->authorise($action, 'com_sportsmanagement')) {
            throw new \RuntimeException(\Joomla\CMS\Language\Text::_('JERROR_ALERTNOAUTHOR'), 403);
        }

        return (int) $identity->id;
    }

    /**
     * Guard the model's selected database against external-to-primary fallback.
     * @return DatabaseInterface Checked database assigned to the native model.
     */
    private function writeDatabase(): DatabaseInterface
    {
        return IndividualMatchAdminRequestService::requireSelectedDatabase($this->getDatabase());
    }

    /**
     * Resolve the component database for compatibility match readers.
     * @return DatabaseInterface Selected SportsManagement database.
     */
    private static function sportsDatabase(): DatabaseInterface
    {
        return (new SportsManagementDatabaseResolver())->resolve();
    }
}
