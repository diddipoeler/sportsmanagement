<?php
/**
 * Joomla 5/6 administrator legacy SportsManagement list model.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Administrator\Model;

\defined('_JEXEC') or die;

/**
 * Native Joomla 5/6 list model for the legacy SportsManagement sample records.
 */
final class SportsmanagementsModel extends SportsManagementListModel
{
    private ?bool $sampleTableAvailable = null;

    /**
     * The old sample table is not part of current installation SQL.
     * Retain read access to existing installations without recreating it.
     */
    public function hasSampleTable(): bool
    {
        if ($this->sampleTableAvailable === null) {
            $db = $this->getDatabase();
            $this->sampleTableAvailable = in_array(
                $db->getPrefix() . 'sportsmanagement',
                $db->getTableList(),
                true
            );
        }

        return $this->sampleTableAvailable;
    }

    /**
     * Build the Joomla database query for legacy sample records.
     *
     * Return a native Joomla query selecting identifiers and greeting text
     * from the SportsManagement sample table; the administrator list model
     * applies any remaining pagination and presentation logic.
     *
     * @return \Joomla\Database\DatabaseQuery Query for the list model.
     */
    protected function getListQuery()
    {
        $db = $this->getDatabase();

        if (!$this->hasSampleTable()) {
            // A portable empty result with the expected columns also supports
            // Joomla's list count and pagination queries on clean installations.
            return $db->createQuery()
                ->select($db->quoteName('id'))
                ->select($db->quote('') . ' AS ' . $db->quoteName('greeting'))
                ->from($db->quoteName('#__sportsmanagement_project'))
                ->where('1 = 0');
        }

        return $db->createQuery()
            ->select([
                $db->quoteName('id'),
                $db->quoteName('greeting'),
            ])
            ->from($db->quoteName('#__sportsmanagement'));
    }
}
