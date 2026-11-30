<?php
/**
 * Joomla 5/6 administrator controller for database-tool actions.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Administrator\Controller;

\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Administrator\Helper\LegacyModelDatabaseHelper;
use Diddipoeler\Component\SportsManagement\Administrator\Service\DatabaseEngineMigrationService;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Log\Log;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\Database\DatabaseInterface;
use Joomla\CMS\MVC\Controller\BaseController;

/** Native administrator controller for destructive database-tool actions. */
final class DatabasetoolController extends BaseController
{
    /**
     * Inspect the selected database's JSM storage engines without modifying tables.
     * Require administrator rights and a valid form token before resolving the
     * selected connection. Report only aggregate counts, never database credentials
     * or raw driver exception messages. Reject an external selection that
     * resolves to the local fallback rather than reporting the wrong schema.
     * @return void
     */
    public function inspectengines(): void
    {
        $this->authoriseAction();

        try {
            $selector = LegacyModelDatabaseHelper::selector();
            $primary = Factory::getContainer()->get(DatabaseInterface::class);
            $configured = ComponentHelper::getParams('com_sportsmanagement')->get('cfg_which_database', 0);
            $externalExpected = $selector === 1 || in_array($configured, [true, 1, '1', 'true'], true);
            $database = LegacyModelDatabaseHelper::resolve($primary);

            if ($externalExpected && $database === $primary) {
                $this->setRedirect(
                    'index.php?option=com_sportsmanagement&view=databasetools',
                    Text::_('COM_SPORTSMANAGEMENT_ADMIN_DBTOOLS_ENGINES_UNAVAILABLE'),
                    'warning'
                );
                return;
            }

            $source = Text::_($database === $primary
                ? 'COM_SPORTSMANAGEMENT_ADMIN_DBTOOLS_ENGINES_LOCAL'
                : 'COM_SPORTSMANAGEMENT_ADMIN_DBTOOLS_ENGINES_EXTERNAL');
            $engines = (new DatabaseEngineMigrationService($database))->inspect();
            $counts = ['INNODB' => 0, 'MYISAM' => 0, 'other' => 0, 'missing' => 0];

            foreach ($engines as $engine) {
                $key = $engine === null ? 'missing' : (in_array($engine, ['INNODB', 'MYISAM'], true) ? $engine : 'other');
                $counts[$key]++;
            }

            $this->setRedirect(
                'index.php?option=com_sportsmanagement&view=databasetools',
                Text::sprintf('COM_SPORTSMANAGEMENT_ADMIN_DBTOOLS_ENGINES_RESULT', $source,
                    $counts['INNODB'], $counts['MYISAM'], $counts['other'], $counts['missing']),
                $counts['MYISAM'] + $counts['other'] + $counts['missing'] > 0 ? 'warning' : 'message'
            );
        } catch (\Throwable) {
            $this->setRedirect(
                'index.php?option=com_sportsmanagement&view=databasetools',
                Text::_('JERROR_AN_ERROR_HAS_OCCURRED'),
                'error'
            );
        }
    }

    /**
     * Convert local JSM MyISAM tables after explicit maintenance confirmation.
     * Accept only POST requests with a valid token, component administration
     * rights and the exact confirmation phrase. Require Joomla offline mode
     * and reject external database selection rather than risk a fallback.
     * DDL may commit partially; record the start, verified result count and
     * failure category without exposing credentials or raw SQL diagnostics.
     * @return void
     */
    public function migrateengines(): void
    {
        $this->authoriseAction();
        $url = 'index.php?option=com_sportsmanagement&view=databasetools';
        $input = $this->app->getInput();

        if ($input->getMethod() !== 'POST'
            || $input->post->get('jsm_engine_confirmation', '', 'raw') !== 'INNODB'
            || !(bool) $this->app->get('offline', false)) {
            $this->setRedirect($url, Text::_('COM_SPORTSMANAGEMENT_ADMIN_DBTOOLS_MIGRATE_CONFIRM'), 'warning');
            return;
        }

        try {
            $selector = LegacyModelDatabaseHelper::selector();
            $configured = ComponentHelper::getParams('com_sportsmanagement')->get('cfg_which_database', 0);

            if ($selector !== 0 || !in_array($configured, [0, '0', false, 'false'], true)) {
                $this->setRedirect($url, Text::_('COM_SPORTSMANAGEMENT_ADMIN_DBTOOLS_MIGRATE_LOCAL_ONLY'), 'warning');
                return;
            }

            // This action is explicitly local; never invoke a fallback resolver.
            $database = Factory::getContainer()->get(DatabaseInterface::class);
            $this->logEngineMigration('Local InnoDB conversion started.', Log::INFO);
            $converted = (new DatabaseEngineMigrationService($database))->migrate();
            $this->logEngineMigration('Local InnoDB conversion verified tables: ' . count($converted), Log::INFO);
            $this->setRedirect(
                $url,
                Text::sprintf('COM_SPORTSMANAGEMENT_ADMIN_DBTOOLS_MIGRATE_RESULT', count($converted))
            );
        } catch (\Throwable $exception) {
            $this->logEngineMigration('Local InnoDB conversion stopped (' . get_class($exception) . '). Inspect current engines before retrying.', Log::ERROR);
            $this->setRedirect($url, Text::_('COM_SPORTSMANAGEMENT_ADMIN_DBTOOLS_MIGRATE_FAILED'), 'error');
        }
    }

    /**
     * Record a bounded migration event through Joomla's component logger.
     * Logging failures must not hide the outcome of an already committed DDL.
     * @param string $message Internal diagnostic without database secrets.
     * @param int $priority Joomla log severity.
     * @return void
     */
    private function logEngineMigration(string $message, int $priority): void
    {
        try {
            Log::add($message, $priority, 'jsmerror');
        } catch (\Throwable) {
            // Preserve the actual maintenance outcome if logging is unavailable.
        }
    }

    /**
     * Run the administrator's REPAIR action on supported database tables.
     * Requires Joomla CSRF and component administrator rights, delegates
     * the maintenance to the existing database-tool model and redirects
     * with a result rather than executing raw SQL in the controller.
     * @return void
     */
    public function repair(): void
    {
        $this->runTableAction('REPAIR', false, 'Alle Tabellen repariert');
    }

    /**
     * Run the administrator's OPTIMIZE action for component tables.
     * Uses the shared authorised maintenance path and reports the
     * result after invoking the native database-tool model.
     * @return void
     */
    public function optimize(): void
    {
        $this->runTableAction('OPTIMIZE', false, 'Alle Tabellen optimiert');
    }

    /**
     * Request an authorised TRUNCATE operation on component tables.
     * Requires a valid Joomla form token and core.admin permission
     * before passing a destructive database operation to the model.
     * @return void
     */
    public function truncate(): void
    {
        $this->runTableAction('TRUNCATE', false, 'Alle Tabellen geleert');
    }

    /**
     * Truncate legacy JoomLeague tables through the administrator tool.
     * Uses the dedicated legacy table selection while preserving the
     * shared CSRF, permission and error-handling contract.
     * @return void
     */
    public function truncatejl(): void
    {
        $this->runTableAction('TRUNCATE', true, 'Alle JL Tabellen geleert');
    }

    /**
     * Explain that the legacy template-master maintenance task is unavailable.
     * Checks administrator authorisation but does not claim a successful
     * database mutation when no native implementation exists.
     * @return void
     */
    public function updatetemplatemasters(): void
    {
        $this->authoriseAction();
        // The legacy task no longer has an implementation in DatabasetoolModel.
        // Do not report a successful database update when nothing was changed.
        $this->setRedirect(
            'index.php?option=com_sportsmanagement&view=databasetools',
            'Die Aktualisierung der Template-Master ist derzeit nicht implementiert.',
            'warning'
        );
    }

    /**
     * Invoke the database-tool model to update stored picture paths.
     * Checks administrator permission and token, rejects missing models
     * and redirects with a message describing the attempted operation.
     * Verifies that the returned MVC model really exposes the required
     * picture migration method before attempting a database change.
     *
     * @return void
     */
    public function picturepath(): void
    {
        $this->authoriseAction();
        $model = $this->getModel('Databasetool', 'Administrator', ['ignore_request' => true]);

        if (!is_object($model) || !is_callable([$model, 'setNewPicturePath'])) {
            $this->setRedirect(
                'index.php?option=com_sportsmanagement&view=databasetools',
                'Datenbankwerkzeug konnte nicht geladen werden',
                'error'
            );

            return;
        }

        $model->setNewPicturePath();
        $this->setRedirect(
            'index.php?option=com_sportsmanagement&view=databasetools',
            'Alle Bilderpfade angepasst'
        );
    }

    /**
     * Load the native database-tool model through Joomla MVCFactory.
     * Retains caller configuration but forces ignore_request for database
     * maintenance so request filters cannot overwrite model state.
     * @param string $name Model to load.
     * @param string $prefix Joomla administrator MVC prefix.
     * @param array $config Caller-supplied model options.
     * @return mixed Model returned by the parent controller.
     */
    public function getModel($name = 'Databasetool', $prefix = 'Administrator', $config = [])
    {
        $config['ignore_request'] = true;

        return parent::getModel($name, $prefix, $config);
    }

    /**
     * Perform authorised table maintenance using the native model.
     * Requires a valid CSRF token and administrator access, resolves the
     * Joomla or JoomLeague table selection, applies a fixed operation to
     * each table and reports empty sets or per-table failures by redirect.
     * Rejects unexpected MVC models, oversized batches and malformed
     * table names before executing any maintenance statement. Nested values
     * cannot cause PHP 8 type errors or partial destructive operations.
     * Duplicate discovered tables are processed only once. The expected
     * component namespace must follow an optional Joomla/database prefix
     * rather than merely appearing anywhere inside a table name.
     *
     * @param string $command Supported maintenance action.
     * @param bool $joomleague Whether to select legacy JoomLeague tables.
     * @param string $successMessage Feedback after all actions succeed.
     * @return void
     */
    private function runTableAction(string $command, bool $joomleague, string $successMessage): void
    {
        $this->authoriseAction();
        $model = $this->getModel();

        $tableLoader = $joomleague ? 'getJoomleagueTablesTruncate' : 'getSportsManagementTables';

        if (!is_object($model)
            || !is_callable([$model, $tableLoader])
            || !is_callable([$model, 'setSportsManagementTableQuery'])) {
            $this->setRedirect(
                'index.php?option=com_sportsmanagement&view=databasetools',
                'Datenbankwerkzeug konnte nicht geladen werden',
                'error'
            );

            return;
        }

        $tables = $joomleague
            ? $model->getJoomleagueTablesTruncate()
            : $model->getSportsManagementTables();
        if (!is_array($tables) || $tables === []) {
            $this->setRedirect(
                'index.php?option=com_sportsmanagement&view=databasetools',
                'Keine passenden Datenbanktabellen gefunden.',
                'warning'
            );

            return;
        }

        // Never run a partial maintenance batch when a legacy model
        // returns nested table data, unrelated names or an unbounded set.
        // Validate the entire list before issuing REPAIR or TRUNCATE queries.
        $expected = $joomleague ? 'joomleague_' : 'sportsmanagement_';

        if (count($tables) > 500) {
            $this->setRedirect(
                'index.php?option=com_sportsmanagement&view=databasetools',
                Text::_('JERROR_AN_ERROR_HAS_OCCURRED'),
                'error'
            );

            return;
        }

        foreach ($tables as $table) {
            if (!is_string($table) || strlen($table) > 255
                || preg_match(
                    '/^(?:#__|[A-Za-z0-9_]+_)?' . preg_quote($expected, '/') . '[A-Za-z0-9_]+$/D',
                    $table
                ) !== 1) {
                $this->setRedirect(
                    'index.php?option=com_sportsmanagement&view=databasetools',
                    Text::_('JERROR_AN_ERROR_HAS_OCCURRED'),
                    'error'
                );

                return;
            }
        }

        $failed = [];

        foreach (array_unique($tables) as $table) {
            if (!$model->setSportsManagementTableQuery($table, $command)) {
                $failed[] = $table;
            }
        }

        if ($failed) {
            $this->setRedirect(
                'index.php?option=com_sportsmanagement&view=databasetools',
                'Fehler bei: ' . implode(', ', $failed),
                'error'
            );

            return;
        }

        $this->setRedirect('index.php?option=com_sportsmanagement&view=databasetools', $successMessage);
    }

    /**
     * Require an administrator identity and valid Joomla form token.
     * Checks the CSRF token before any database action and denies guest
     * or unauthorised callers with an HTTP 403 error.
     * @return void
     * @throws \RuntimeException If the request lacks valid authorisation.
     */
    private function authoriseAction(): void
    {
        $this->checkToken();
        $identity = $this->app->getIdentity();

        if ($identity === null || !$identity->authorise('core.admin', 'com_sportsmanagement')) {
            throw new \RuntimeException(Text::_('JERROR_ALERTNOAUTHOR'), 403);
        }
    }
}
