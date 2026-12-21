<?php
/**
 * Base model for native Joomla 5/6 SportsManagement site models.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Site\Model;

\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Site\Service\SportsManagementDatabaseResolver;
use Diddipoeler\Component\SportsManagement\Site\Service\SportsManagementSiteApplicationResolver;
use Joomla\CMS\Application\SiteApplication;
use Joomla\CMS\Factory;
use Joomla\CMS\MVC\Model\BaseDatabaseModel;
use Joomla\Database\DatabaseInterface;

abstract class SportsManagementModel extends BaseDatabaseModel
{
    private ?int $databaseSelectorOverride = null;

    /**
     * Resolve the active Joomla site application for model requests.
     *
     * Use the component's shared Joomla 5/6 application resolver instead
     * of a legacy static factory accessor, ensuring input and session state
     * are read from the active site client.
     *
     * @return SiteApplication Active Joomla frontend application.
     * @throws \RuntimeException If the active site application cannot be resolved.
     */
    protected function siteApplication(): SiteApplication
    {
        return SportsManagementSiteApplicationResolver::resolve();
    }

    /**
     * Set an explicit database connection selection for this site model.
     *
     * Accept only the main or alternate SportsManagement database selector,
     * normalise all other values to the main database, verify the frontend
     * application and rebind the model to the chosen Joomla database service.
     * This is useful when a module creates the model outside a menu request.
     *
     * @param int $selector Requested component database selector (0 or 1).
     * @return void The model database binding is updated.
     * @throws \RuntimeException If the site or database service is unavailable.
     */
    public function setDatabaseSelector(int $selector): void
    {
        $this->databaseSelectorOverride = $selector === 1 ? 1 : 0;
        $this->siteApplication();

        $this->setDatabase($this->joomlaDatabase());
    }

    /**
     * Expose the resolved Joomla database connection to site consumers.
     *
     * Read the database bound to this model using Joomla's native database
     * interface, allowing views and helpers to query component data without
     * depending on the protected DatabaseAwareTrait implementation.
     *
     * @return DatabaseInterface Database currently assigned to this model.
     */
    public function getSportsManagementDatabase(): DatabaseInterface
    {
        return $this->getDatabase();
    }

    /**
     * Resolve the primary Joomla database service for site models.
     * @return DatabaseInterface Valid Joomla database connection.
     * @throws \RuntimeException When the database service is unavailable.
     */
    private function joomlaDatabase(): DatabaseInterface
    {
        $database = Factory::getContainer()->get(DatabaseInterface::class);

        if (!$database instanceof DatabaseInterface) {
            throw new \RuntimeException('SportsManagement site database service is unavailable.', 500);
        }

        return $database;
    }

    /**
     * Bind this model to the configured SportsManagement connection.
     * Honours an explicit database selection or the current frontend request
     * and delegates database resolution to the native Joomla 5/6 service.
     * Rejects malformed raw request selectors rather than allowing Joomla's
     * integer input filter to reinterpret partial numeric strings.
     * @param DatabaseInterface $db Primary Joomla database connection.
     * @return void
     */
    public function setDatabase(DatabaseInterface $db): void
    {
        parent::setDatabase(SportsManagementDatabaseResolver::resolve($db, $this->selectedDatabaseMode()));
    }

    /**
     * Reuse an already authorised component connection for a delegated operation.
     * This deliberately does not resolve the database again; access checks and
     * writes must occur on the very same connection even if the external database
     * becomes temporarily unavailable during a second resolution.
     * @param DatabaseInterface $db Connection already selected by the owning model.
     * @return void
     */
    protected function bindResolvedDatabase(DatabaseInterface $db): void
    {
        parent::setDatabase($db);
    }

    /**
     * Return the effective database mode for this model and its delegated reads.
     * Explicit caller selection takes precedence over the unfiltered request;
     * component-wide external access is still resolved by the database service.
     * @return int Supported database mode zero or one.
     */
    protected function selectedDatabaseMode(): int
    {
        if ($this->databaseSelectorOverride !== null) {
            return $this->databaseSelectorOverride;
        }

        $raw = $this->siteApplication()->getInput()->get('cfg_which_database', 0, 'raw');

        return self::requestDatabaseSelector($raw);
    }

    /**
     * Interpret the unfiltered frontend database selector.
     * Accepts only an explicit integer one or a bounded decimal string
     * representing one, including legacy zero padding. Malformed values
     * leave the selector at zero, preserving the component-wide defaults.
     * @param mixed $value Raw Joomla input parameter.
     * @return int Supported selector zero or one.
     */
    private static function requestDatabaseSelector(mixed $value): int
    {
        return $value === 1 || (is_string($value) && strlen($value) <= 64
            && preg_match('/^0*1$/D', $value) === 1) ? 1 : 0;
    }
}
