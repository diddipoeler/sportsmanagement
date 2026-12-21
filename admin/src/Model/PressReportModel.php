<?php
/**
 * Administrator press report model for Joomla 5/6.
 * @version 5.6.0
 * @author SportsManagement contributors
 * @copyright Copyright (C) SportsManagement contributors
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Administrator\Model;

\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Administrator\Service\SportsManagementAdministratorApplicationResolver;
use Joomla\CMS\Application\AdministratorApplication;
use Joomla\CMS\Date\Date;
use Joomla\Database\DatabaseInterface;

/** Dedicated import model sharing the selected native match connection. */
final class PressReportModel
{
    use PressReportAssignmentTrait;
    use PressReportPreviewTrait;
    use PressReportPersistenceTrait;

    private AdministratorApplication $jsmapp;
    private DatabaseInterface $jsmdb;
    private Date $jsmdate;
    private int $_id = 0;
    public array $csv_referee = [], $csv_player = [], $csv_in_out = [], $csv_cards = [], $csv_staff = [];
    public int $projectteamid = 0;
    public array $_success_text = [];

    /**
     * Bind the import adapter to the exact database selected by the native match model.
     * @param MatchModel $matchModel Native match model for project data.
     */
    public function __construct(private MatchModel $matchModel)
    {
        $this->jsmapp = SportsManagementAdministratorApplicationResolver::resolve();
        $this->jsmdb = $matchModel->getSportsManagementDatabase();
        $this->jsmdate = new Date();
    }

    /**
     * Retrieve position choices through the same native match model.
     * @param int $positionId Optional position identifier.
     * @param int $personType Personnel type.
     * @param int $projectId Owning project.
     * @return array Project position options.
     */
    public function getProjectPositionsOptions(int $positionId, int $personType, int $projectId): array
    {
        return $this->matchModel->getProjectPositionsOptions($positionId, $personType, $projectId);
    }

    /**
     * Read event type options for the report's selected project.
     * @param int $projectId Project identifier.
     * @return array Event options.
     */
    public function getEventsOptions(int $projectId): array
    {
        return $this->matchModel->getEventsOptions($projectId);
    }
}
