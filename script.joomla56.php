<?php
/**
 * Joomla 5/6 installer for com_sportsmanagement.
 *
 * Keeps the SportsManagement package-specific module/plugin installation behaviour
 * while using the Joomla 5/6 installer and database APIs.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Administrator\Model\DatabasetoolModel;
use Diddipoeler\Component\SportsManagement\Administrator\Service\ConfiguredSportTypeInstaller;
use Diddipoeler\Component\SportsManagement\Administrator\Service\ConfiguredQuoteInstaller;
use Diddipoeler\Component\SportsManagement\Administrator\Service\ConfiguredAssociationInstaller;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Installer\Installer;
use Joomla\CMS\Installer\InstallerAdapter;
use Joomla\CMS\Installer\InstallerScriptInterface;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Log\Log;
use Joomla\Database\DatabaseInterface;
use Joomla\Filesystem\File;
use Joomla\Filesystem\Folder;

final class com_sportsmanagementInstallerScript implements InstallerScriptInterface
{
    private string $release = '4.25.02';

    /**
     * Initialise the component installation lifecycle.
     * Reads the release version from the incoming manifest; bundled extension installation and media preparation are deferred to postflight.
     * @param InstallerAdapter $adapter Joomla component installation adapter.
     * @return bool True to allow installation to continue.
     */
    public function install(InstallerAdapter $adapter): bool
    {
        $this->syncReleaseFromManifest($adapter);

        return true;
    }

    /**
     * Perform the initial Joomla component update callback.
     * Uses the incoming manifest version for the update message and leaves bundled modules and plugins to the postflight stage.
     * @param InstallerAdapter $adapter Joomla component update adapter.
     * @return bool True to allow the update to continue.
     */
    public function update(InstallerAdapter $adapter): bool
    {
        $this->syncReleaseFromManifest($adapter);

        Factory::getApplication()->enqueueMessage(
            Text::_('COM_SPORTSMANAGEMENT_UPDATE_TEXT') . $this->release,
            'message'
        );

        return true;
    }

    /**
     * Clean up optional bundled modules and plugins during component removal.
     * Consults stored component options before uninstalling dependent extensions, and reports the uninstall result via Joomla messages.
     * @param InstallerAdapter $adapter Installer supplying the bundled extension manifest.
     * @return bool True after the configured cleanup steps complete.
     */
    public function uninstall(InstallerAdapter $adapter): bool
    {
        $params = ComponentHelper::getParams('com_sportsmanagement');

        if ((int) $params->get('jsm_deinstall_module', 0) === 1) {
            $this->uninstallBundledExtensions($adapter, 'modules/module', 'module');
        }

        if ((int) $params->get('jsm_deinstall_plugin', 0) === 1) {
            $this->uninstallBundledExtensions($adapter, 'plugins/plugin', 'plugin');
        }

        Factory::getApplication()->enqueueMessage(
            Text::_('COM_SPORTSMANAGEMENT_UNINSTALL_TEXT'),
            'message'
        );

        return true;
    }

    /**
     * Check the upgrade version before Joomla mutates component files.
     * Prevents downgrading from a newer installed release, and displays the source version, target version and operation type.
     * @param string $type Installer operation such as install or update.
     * @param InstallerAdapter $adapter Incoming component installation adapter.
     * @return bool False for a forbidden downgrade or an invalid installation package.
     */
    public function preflight(string $type, InstallerAdapter $adapter): bool
    {
        $this->syncReleaseFromManifest($adapter);

        $app = Factory::getApplication();
        $currentVersion = $this->getInstalledVersion();

        if ($type === 'update' && $currentVersion !== '' && version_compare($currentVersion, $this->release, 'gt')) {
            $app->enqueueMessage(
                sprintf('SportsManagement %s cannot be downgraded to %s.', $currentVersion, $this->release),
                'error'
            );

            return false;
        }

        $app->enqueueMessage(
            sprintf('SportsManagement: %s → %s (%s)', $currentVersion ?: 'new install', $this->release, $type),
            'message'
        );

        if (in_array($type, ['install', 'update'], true)) {
            if ($currentVersion !== '' && !is_file(JPATH_ADMINISTRATOR . '/components/com_sportsmanagement/sportsmanagement.xml')) {
                $app->enqueueMessage(
                    'SportsManagement: database registration exists but the installed administrator manifest is missing. Existing data will not be deleted by this check.',
                    'warning'
                );
            }

            try {
                $this->validateCopySources($adapter);
                $this->enableCopyDiagnostics();
                $this->reportFilesystemCapacity($adapter);
                $this->ensureRoundAndSeasonColumns();
            } catch (\Throwable $exception) {
                $app->enqueueMessage('SportsManagement preflight: ' . $exception->getMessage(), 'error');

                return false;
            }
        }

        return true;
    }

    /**
     * Capture suppressed PHP filesystem warnings during the installer request.
     * Reports failed copy and directory creation operations from Joomla's
     * filesystem library while preserving delegation to the previous handler.
     * Paths under the Joomla root are masked for administrator output.
     * No files or database rows are modified by this diagnostic.
     *
     * @return void
     */
    private function enableCopyDiagnostics(): void
    {
        $previous = null;
        $previous = set_error_handler(
            static function (int $severity, string $message, string $file, int $line) use (&$previous): bool {
                $normalized = str_replace('\\', '/', $file);

                if ($severity === E_WARNING
                    && preg_match('~^(copy|mkdir)\(~i', $message)
                    && preg_match('~/(?:filesystem/src|Filesystem)/(?:Folder|File)\.php$~i', $normalized)
                ) {
                    try {
                        $detail = str_replace(JPATH_ROOT, '[ROOT]', $message);
                        Factory::getApplication()->enqueueMessage(
                            'SportsManagement filesystem diagnostic: ' . htmlspecialchars($detail, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
                            'warning'
                        );
                    } catch (\Throwable $exception) {
                        // Diagnostic reporting must not change the original failure.
                    }
                }

                return $previous !== null
                    ? (bool) $previous($severity, $message, $file, $line)
                    : false;
            },
            E_ALL
        );
    }

    /**
     * Report extracted package size and filesystem capacity for diagnosis.
     * Counts regular files and directories without following directory symlinks.
     * Free space is only an indicator: hosting account quotas and inode limits
     * may differ from the filesystem-wide values returned by PHP.
     * A failed capacity measurement must not prevent installation.
     *
     * @param InstallerAdapter $adapter Adapter supplying the extracted package root.
     * @return void
     */
    private function reportFilesystemCapacity(InstallerAdapter $adapter): void
    {
        try {
            $source = (string) $adapter->getParent()->getPath('source');
            $files = 0;
            $folders = 0;
            $bytes = 0;
            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($source, \FilesystemIterator::SKIP_DOTS),
                \RecursiveIteratorIterator::SELF_FIRST
            );

            foreach ($iterator as $entry) {
                if ($entry->isLink()) {
                    continue;
                }

                if ($entry->isDir()) {
                    ++$folders;
                } elseif ($entry->isFile()) {
                    ++$files;
                    $bytes += $entry->getSize();
                }
            }

            $free = @disk_free_space(JPATH_ROOT);
            Factory::getApplication()->enqueueMessage(
                sprintf(
                    'SportsManagement package: %d files, %d directories, %.1f MiB extracted; filesystem free space: %s (hosting quotas may differ).',
                    $files,
                    $folders,
                    $bytes / 1048576,
                    $free === false ? 'unavailable' : sprintf('%.1f MiB', $free / 1048576)
                ),
                'message'
            );
        } catch (\Throwable $exception) {
            // Capacity reporting is optional and must not interrupt installation.
        }
    }

    /**
     * Validate the source entries that Joomla copies from the extracted package.
     * Checks each declared file and directory for existence and readability before the component copy stage.
     * Checks language entries separately because their paths are relative to the language block's source folder.
     * Does not modify files, remove extension registrations or touch SportsManagement database tables.
     *
     * @param InstallerAdapter $adapter Component adapter providing the manifest and extracted package root.
     * @return void
     * @throws \RuntimeException If the source root or any declared copy entry is missing or unreadable.
     */
    private function validateCopySources(InstallerAdapter $adapter): void
    {
        $source = (string) $adapter->getParent()->getPath('source');

        if ($source === '' || !is_dir($source) || !is_readable($source)) {
            throw new \RuntimeException('Extracted installation package is missing or unreadable.');
        }

        $manifest = $adapter->getManifest();
        $blocks = $manifest->xpath('files | languages | media | administration/files | administration/languages') ?: [];
        $errors = [];

        foreach ($blocks as $block) {
            $folder = trim((string) $block['folder'], '/');
            $base = rtrim($source, '/\\') . ($folder !== '' ? '/' . $folder : '');

            foreach ($block->children() as $entry) {
                $kind = $entry->getName();

                if (!in_array($kind, ['filename', 'folder', 'language'], true)) {
                    continue;
                }

                $relative = trim((string) $entry);
                $path = $base . '/' . $relative;
                $exists = $kind === 'folder' ? is_dir($path) : is_file($path);

                if (!$exists || !is_readable($path)) {
                    $errors[] = ($folder !== '' ? $folder . '/' : '') . $relative;
                }
            }
        }

        if ($errors !== []) {
            throw new \RuntimeException('Missing or unreadable package entries: ' . implode(', ', $errors));
        }
    }

    /**
     * Finish the SportsManagement package installation or upgrade.
     * Installs bundled modules and plugins, enables the options listener, installs missing sports, quotes and associations already selected in saved settings, and prepares logging/media folders.
     * @param string $type Joomla installer operation.
     * @param InstallerAdapter $adapter Source manifest and extracted package paths.
     * @return bool True on success; false for a fatal package setup failure.
     */
    public function postflight(string $type, InstallerAdapter $adapter): bool
    {
        $this->syncReleaseFromManifest($adapter);

        if (!in_array($type, ['install', 'update', 'discover_install'], true)) {
            return true;
        }

        try {
            $this->ensureNullableScheduleDates();
            $this->installModules($adapter);
            $this->installPlugins($adapter);
            $this->installMissingCountries();
            $this->installConfiguredSportTypes();
            $this->installConfiguredQuotes();
            $this->installConfiguredAssociations();
            $this->ensureActionLogConfiguration();
            $this->createImagesFolder();
            $this->deleteInstallFiles();
            if ($type === 'update') {
                $this->cleanupReviewedLegacyFiles($adapter);
            }
            // Enforce search plugin activation after all bundled installation and cleanup steps.
            $this->setPluginEnabled('finder', 'jsm_search', true);
            // Older JSM installations may still have the classic search plugin registered.
            // Update only an existing registry entry; do not install the removed Joomla search API.
            $this->setPluginEnabled('search', 'sportsmanagement', true);
            $this->setPluginEnabled('search', 'search_sportsmanagement', true);
            $this->setPluginEnabled('search', 'jsm_search', true);
        } catch (\Throwable $exception) {
            Log::add(__METHOD__ . ': ' . $exception->getMessage(), Log::ERROR, 'jsmerror');
            Factory::getApplication()->enqueueMessage(
                'SportsManagement installer: ' . $exception->getMessage(),
                'error'
            );

            return false;
        }

        Factory::getApplication()->enqueueMessage(
            Text::_('COM_SPORTSMANAGEMENT_POSTFLIGHT_' . $type . '_TEXT') . $this->release,
            'message'
        );

        return true;
    }

    /**
     * Remove unchanged, reviewed legacy forwarders omitted from the incoming package.
     * Preserve modified files, symlinks, unknown paths and any file still shipped.
     * @param InstallerAdapter $adapter Source package paths.
     * @return void
     */
    private function cleanupReviewedLegacyFiles(InstallerAdapter $adapter): void
    {
        $source = (string) $adapter->getParent()->getPath('source');
        if ($source === '' || !is_file($source . '/jsm-legacy-cleanup.json')) {
            return;
        }
        try {
            $inventory = json_decode((string) file_get_contents($source . '/jsm-legacy-cleanup.json'), true, 512, JSON_THROW_ON_ERROR);
            if (!is_array($inventory)) {
                return;
            }
            foreach ($inventory as $relative => $hash) {
                if (!is_string($relative) || !is_string($hash)
                    || (!preg_match('~\A(admin|site)/(views|models|controllers|tables)/(?:[A-Za-z0-9_-]+/)*[A-Za-z0-9_-]+(?:\.[A-Za-z0-9_-]+)*\.php\z~D', $relative, $match)
                        && !preg_match('~\A(admin)/models/forms/(?:projectteam|jsmgcalendar|division|jlextcountry|position|predictionproject|predictiontemplate|rosterposition|agegroup|club|eventtype|extrafield|league|playground|predictionround|season|sportstype|team|player|predictiongroup|predictionmember|project|projectposition|projectreferee|round)\.xml\z~D', $relative, $match))
                    || !preg_match('/\A[a-f0-9]{64}\z/D', $hash)
                    || file_exists($source . '/' . $relative)) {
                    continue;
                }
                $base = ($match[1] === 'admin' ? JPATH_ADMINISTRATOR : JPATH_SITE) . '/components/com_sportsmanagement';
                $root = realpath($base);
                if (is_link($base)) {
                    continue;
                }
                $file = $base . '/' . substr($relative, strlen($match[1]) + 1);
                $actual = realpath($file);
                if ($root === false || $actual === false || $actual !== $root . '/' . substr($relative, strlen($match[1]) + 1)
                    || is_link($file) || !is_file($file) || !hash_equals($hash, (string) hash_file('sha256', $file))) {
                    continue;
                }
                try {
                    if (!File::delete($file)) {
                        $this->logInstallerWarning('Could not remove reviewed legacy file: ' . $relative);
                    }
                } catch (\Throwable $exception) {
                    $this->logInstallerWarning('Could not remove reviewed legacy file: ' . $relative . ': ' . $exception->getMessage());
                }
            }
        } catch (\Throwable $exception) {
            $this->logInstallerWarning('Legacy cleanup skipped: ' . $exception->getMessage());
        }
    }

    /**
     * Resolve Joomla's main database through dependency injection.
     * The installer must use the same connection as the extension registry and the SportsManagement sports-type tables.
     * @return DatabaseInterface Active Joomla database connection.
     * @throws \RuntimeException If the container does not provide a database driver.
     */
    private function getDatabase(): DatabaseInterface
    {
        $database = Factory::getContainer()->get(DatabaseInterface::class);

        if (!$database instanceof DatabaseInterface) {
            throw new \RuntimeException('SportsManagement installer database service is unavailable.');
        }

        return $database;
    }

    /**
     * Reconcile the additive 4.24.03 schema before Joomla replays SQL updates.
     *
     * Inspect actual column names rather than trusting the manifest version or
     * Joomla's schema registry. An interrupted update may already have added
     * some columns. Preserve existing columns, types and data; add only missing
     * nullable fields. Fresh installations create absent tables via install SQL.
     * Compatible with MySQL and MariaDB without ADD COLUMN IF NOT EXISTS.
     *
     * @return void
     * @throws \RuntimeException If a required column cannot be added.
     */
    private function ensureRoundAndSeasonColumns(): void
    {
        $db = $this->getDatabase();
        $tables = $db->getTableList();
        $definitions = [
            'sportsmanagement_round' => ['notes' => 'TEXT NULL DEFAULT NULL'],
            'sportsmanagement_season' => [
                'picture_blob' => 'MEDIUMBLOB NULL DEFAULT NULL',
                'picture' => 'VARCHAR(250) NULL DEFAULT NULL',
            ],
        ];

        foreach ($definitions as $suffix => $fields) {
            $table = $db->getPrefix() . $suffix;

            if (!in_array($table, $tables, true)) {
                continue;
            }

            $columns = array_change_key_case($db->getTableColumns($table), CASE_LOWER);

            foreach ($fields as $column => $definition) {
                if (array_key_exists($column, $columns)) {
                    continue;
                }

                $db->setQuery(
                    'ALTER TABLE ' . $db->quoteName($table)
                    . ' ADD COLUMN ' . $db->quoteName($column) . ' ' . $definition
                );

                if (!$db->execute()) {
                    throw new \RuntimeException('Could not add SportsManagement schema column: ' . $suffix . '.' . $column);
                }
            }
        }
    }

    /**
     * Reconcile date columns even when Joomla has already recorded the historical SQL updates.
     * Keep valid dates and custom columns intact; convert only literal legacy zero dates to NULL.
     * The session SQL mode is always restored, including on an installation failure.
     * @return void
     * @throws \RuntimeException If schema repair fails or an incompatible custom type is found.
     */
    private function ensureNullableScheduleDates(): void
    {
        $db = $this->getDatabase();
        $tables = $db->getTableList();
        $fields = [
            'sportsmanagement_project' => ['start_date'],
            'sportsmanagement_round' => ['round_date_first', 'round_date_last'],
        ];
        $columns = [];
        foreach ($fields as $suffix => $names) {
            $table = $db->getPrefix() . $suffix;
            if (!in_array($table, $tables, true)) {
                continue;
            }

            $metadata = $db->getTableColumns($table, false);
            foreach ($names as $name) {
                if (!isset($metadata[$name]) || strtolower((string) $metadata[$name]->Type) !== 'date') {
                    throw new \RuntimeException('Unexpected schedule date column: ' . $suffix . '.' . $name);
                }
                $columns[] = [$table, $name, $metadata[$name]];
            }
        }
        if ($columns === []) {
            return;
        }

        $db->setQuery('SELECT @@SESSION.sql_mode');
        $mode = (string) $db->loadResult();
        try {
            $db->setQuery("SET SESSION sql_mode = ''");
            if (!$db->execute()) {
                throw new \RuntimeException('Could not set installer SQL mode.');
            }
            foreach ($columns as [$table, $name, $metadata]) {
                $table = $db->quoteName($table);
                $name = $db->quoteName($name);
                if (strtoupper((string) $metadata->Null) !== 'YES' || ($metadata->Default !== null && strtoupper((string) $metadata->Default) !== 'NULL')) {
                    $db->setQuery('ALTER TABLE ' . $table . ' MODIFY ' . $name . ' DATE NULL DEFAULT NULL');
                    if (!$db->execute()) {
                        throw new \RuntimeException('Could not repair schedule date definition: ' . $name);
                    }
                }
                $db->setQuery('UPDATE ' . $table . ' SET ' . $name . ' = NULL WHERE CAST(' . $name . " AS CHAR) = '0000-00-00'");
                if (!$db->execute()) {
                    throw new \RuntimeException('Could not repair zero schedule dates: ' . $name);
                }
            }
        } finally {
            $db->setQuery('SET SESSION sql_mode = ' . $db->quote($mode));
            if (!$db->execute()) {
                throw new \RuntimeException('Could not restore installer SQL mode.');
            }
        }
    }

    /**
     * Create a Joomla extension installer for packaged dependencies.
     * Injects the shared database service so module and plugin installation use the parent Joomla installation context.
     * @return Installer Configured Joomla installer instance.
     */
    private function getInstaller(): Installer
    {
        $installer = new Installer();
        $installer->setDatabase($this->getDatabase());

        return $installer;
    }

    /**
     * Read the installed SportsManagement component release number.
     * Looks up the component entry in Joomla's extension registry using a native query.
     * Extracts a textual version from its JSON manifest cache and ignores malformed or non-string cache values.
     * @return string Existing component version or empty string.
     */
    private function getInstalledVersion(): string
    {
        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select($db->quoteName('manifest_cache'))
            ->from($db->quoteName('#__extensions'))
            ->where($db->quoteName('type') . ' = ' . $db->quote('component'))
            ->where($db->quoteName('element') . ' = ' . $db->quote('com_sportsmanagement'));
        $db->setQuery($query);
        $cache = $db->loadResult();
        if (!is_string($cache) || $cache === '') {
            return '';
        }

        $manifest = json_decode($cache, true);
        $version = is_array($manifest) ? ($manifest['version'] ?? null) : null;

        return is_string($version) ? trim($version) : '';
    }

    /**
     * Update the installer release label from the packaged manifest.
     * Keeps user-facing installation and upgrade messages aligned with the actual manifest version rather than a hard-coded fallback.
     * @param InstallerAdapter $adapter Source of the component manifest.
     * @return void
     */
    private function syncReleaseFromManifest(InstallerAdapter $adapter): void
    {
        $version = trim((string) ($adapter->getManifest()->version ?? ''));

        if ($version !== '') {
            $this->release = $version;
        }
    }

    /**
     * Install bundled Joomla site and administrator modules.
     * Iterates the component manifest's module entries and installs or upgrades extracted module packages. Applies default positions, publishing and administrator menu assignments only on first installation.
     * @param InstallerAdapter $adapter Component manifest and extracted source location.
     * @return void
     */
    private function installModules(InstallerAdapter $adapter): void
    {
        $source = $adapter->getParent()->getPath('source');
        $manifest = $adapter->getManifest();
        $modules = $manifest->xpath('modules/module') ?: [];
        $db = $this->getDatabase();

        foreach ($modules as $module) {
            $name = (string) $module['module'];
            $client = (string) $module['client'] ?: 'site';
            $clientId = $client === 'administrator' ? 1 : 0;
            $position = (string) $module['position'];
            $published = (string) $module['published'];
            $path = $clientId === 1
                ? $source . '/admin/modules/' . $name
                : $source . '/modules/' . $name;

            if (!is_dir($path)) {
                Factory::getApplication()->enqueueMessage('Module package not found: ' . $name, 'warning');
                continue;
            }

            try {
                // Apply initial defaults only when neither a registration nor an
                // existing configured instance is present before installation.
                $isNewModule = !$this->hasInstalledModule($name, $clientId);
                $installer = $this->getInstaller();

                if (!$installer->install($path)) {
                    $this->logInstallerWarning('Module installation failed: ' . $name);
                    continue;
                }
            } catch (\Throwable $exception) {
                $this->logInstallerWarning(
                    sprintf('Module installation failed for %s: %s', $name, $exception->getMessage())
                );
                continue;
            }

            // Run only after this site module was successfully installed.
            if ($clientId === 0 && is_file($source . '/jsm-module-cleanup.php')) {
                try {
                    $cleanup = require $source . '/jsm-module-cleanup.php';
                    $cleanup($source, JPATH_SITE, [$name]);
                } catch (\Throwable $exception) {
                    $this->logInstallerWarning('Reviewed module cleanup skipped: ' . $name);
                }
            }

            if ($isNewModule && $position !== '') {
                $query = $db->createQuery()
                    ->update($db->quoteName('#__modules'))
                    ->set($db->quoteName('position') . ' = ' . $db->quote($position))
                    ->set($db->quoteName('ordering') . ' = ' . ($clientId === 1 ? 1 : 99))
                    ->set($db->quoteName('published') . ' = ' . (int) ($published !== '' ? $published : 0))
                    ->where($db->quoteName('module') . ' = ' . $db->quote($name))
                    ->where($db->quoteName('client_id') . ' = ' . $clientId);
                $db->setQuery($query)->execute();
            }

            if ($isNewModule && $clientId === 1) {
                $this->ensureAdministratorModuleAssignment($name);
            }
        }
    }

    /**
     * Determine whether a module already has a registration or configured instance.
     * Preserve administrator-defined settings on updates, including disabled modules
     * and modules whose extension registry needs to be restored.
     *
     * @param string $name Module element from the component manifest.
     * @param int $clientId Joomla client identifier (site or administrator).
     * @return bool Whether an existing registration or instance was found.
     */
    private function hasInstalledModule(string $name, int $clientId): bool
    {
        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select($db->quoteName('extension_id'))
            ->from($db->quoteName('#__extensions'))
            ->where($db->quoteName('type') . ' = ' . $db->quote('module'))
            ->where($db->quoteName('element') . ' = ' . $db->quote($name))
            ->where($db->quoteName('client_id') . ' = ' . $clientId);
        $db->setQuery($query, 0, 1);

        if ((int) $db->loadResult() > 0) {
            return true;
        }

        $query = $db->createQuery()
            ->select($db->quoteName('id'))
            ->from($db->quoteName('#__modules'))
            ->where($db->quoteName('module') . ' = ' . $db->quote($name))
            ->where($db->quoteName('client_id') . ' = ' . $clientId);
        $db->setQuery($query, 0, 1);

        return (int) $db->loadResult() > 0;
    }

    /**
     * Install and activate supported SportsManagement companion plugins.
     * Installs extension packages declared in the component manifest, records nonfatal failures and enables the mandatory registration and configured-sport listeners.
     * @param InstallerAdapter $adapter Manifest describing packaged plugin folders.
     * @return void
     */
    private function installPlugins(InstallerAdapter $adapter): void
    {
        $source = $adapter->getParent()->getPath('source');
        $manifest = $adapter->getManifest();
        $plugins = $manifest->xpath('plugins/plugin') ?: [];

        foreach ($plugins as $plugin) {
            $name = (string) $plugin['plugin'];
            $path = $source . '/plugins/' . $name;

            if (!is_dir($path)) {
                Factory::getApplication()->enqueueMessage('Plugin package not found: ' . $name, 'warning');
                continue;
            }

            try {
                $installer = $this->getInstaller();

                if (!$installer->install($path)) {
                    $this->logInstallerWarning('Plugin installation failed: ' . $name);
                }
            } catch (\Throwable $exception) {
                $this->logInstallerWarning(
                    sprintf('Plugin installation failed for %s: %s', $name, $exception->getMessage())
                );
            }
        }

        $this->setPluginEnabled('system', 'jsm_registercomp', true);
        // com_config imports extension plugins before emitting onExtensionAfterSave.
        // Enable the bundled listener so selected sport types are installed on save.
        $this->setPluginEnabled('extension', 'jsm_sportbootstrap', true);
        // Enable the bundled Smart Search plugin after fresh installs and component updates.
        $this->setPluginEnabled('finder', 'jsm_search', true);
    }

    /**
     * Install sport types already selected in saved options during an upgrade.
     *
     * New installs and upgrades run the same idempotent service as the
     * onExtensionAfterSave listener. This covers configurations where sport
     * choices were saved before the listener was installed, without requiring
     * an administrator to resave options or causing writes on dashboard GET.
     * The selected standard-position setting is honoured when the native
     * database-tool model is available. A failed optional bootstrap reports a
     * warning but must not abort the component installation transaction.
     *
     * @return void
     */
    private function installConfiguredSportTypes(): void
    {
        try {
            $params = ComponentHelper::getParams('com_sportsmanagement');
            $selected = $params->get('cfg_sport_types', []);

            if ($selected === [] || $selected === '') {
                return;
            }

            // During postflight Joomla may not yet have booted the component
            // namespace, even though all administrator files are installed.
            if (!class_exists(ConfiguredSportTypeInstaller::class)) {
                $file = JPATH_ADMINISTRATOR
                    . '/components/com_sportsmanagement/src/Service/ConfiguredSportTypeInstaller.php';

                if (!is_file($file)) {
                    throw new \RuntimeException('SportsManagement configured sport installer is missing.');
                }

                require_once $file;
            }

            $seed = null;

            if ((string) $params->get('install_standard_position', '0') === '1') {
                try {
                    $component = Factory::getApplication()->bootComponent('com_sportsmanagement');
                    $model = $component->getMVCFactory()->createModel(
                        'Databasetool',
                        'Administrator',
                        ['ignore_request' => true]
                    );

                    if ($model instanceof DatabasetoolModel) {
                        $seed = static function (string $name, int $id, string $token) use ($model): void {
                            $model->addStandardForSportType($name, $id, $token, 0);
                        };
                    } else {
                        Log::add(
                            'SportsManagement sport standard definitions model is unavailable in postflight.',
                            Log::WARNING,
                            'com_sportsmanagement'
                        );
                    }
                } catch (\Throwable $exception) {
                    Log::add(
                        'SportsManagement sport standards could not be initialised: ' . $exception->getMessage(),
                        Log::WARNING,
                        'com_sportsmanagement'
                    );
                }
            }

            $installed = (new ConfiguredSportTypeInstaller($this->getDatabase()))
                ->installMissing($selected, $seed);

            if ($installed !== []) {
                $app = Factory::getApplication();
                $app->getLanguage()->load(
                    'plg_extension_jsm_sportbootstrap',
                    JPATH_ADMINISTRATOR,
                    $app->getLanguage()->getTag(),
                    true
                );
                $app->enqueueMessage(
                    Text::sprintf('PLG_EXTENSION_JSM_SPORTBOOTSTRAP_INSTALLED', count($installed)),
                    'message'
                );
            }
        } catch (\Throwable $exception) {
            Log::add(
                'SportsManagement configured sport upgrade failed: ' . $exception->getMessage(),
                Log::ERROR,
                'com_sportsmanagement'
            );
            Factory::getApplication()->enqueueMessage(Text::_('JERROR_AN_ERROR_HAS_OCCURRED'), 'warning');
        }
    }

    /**
     * Bootstrap the bundled country catalogue only when the entire table is empty.
     * Existing and intentionally incomplete catalogues must not be overwritten.
     * @return void
     */
    private function installMissingCountries(): void
    {
        try {
            $db = $this->getDatabase();
            $table = $db->quoteName('#__sportsmanagement_countries');
            $db->setQuery($db->createQuery()->select('COUNT(*)')->from($table));
            if ((int) $db->loadResult() !== 0) {
                return;
            }

            $file = JPATH_ADMINISTRATOR . '/components/com_sportsmanagement/sql/countries.sql';
            $lines = is_readable($file) ? file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) : false;
            if ($lines === false) {
                throw new \RuntimeException('Bundled country catalogue is missing.');
            }

            // Rebuild the bundled VALUES data with Joomla quoting, not arbitrary SQL.
            $columns = ['name', 'alpha2', 'alpha3', 'ordering', 'checked_out',
                'checked_out_time', 'itu', 'fips', 'ioc', 'picture', 'fifa', 'ds', 'wmo', 'published'];
            $query = $db->createQuery()->insert($table)->columns($db->quoteName($columns));
            $seen = [];
            foreach ($lines as $line) {
                $line = trim($line);
                if ($line === '' || str_starts_with($line, '--') || str_starts_with($line, 'INSERT INTO ')) {
                    continue;
                }

                if (!preg_match("~^\\(NULL, '([^']*)', '([^']*)', '([A-Z]{3})', 0, 0, '[^']*', '([^']*)', '([^']*)', '([^']*)', '([^']*)', '([^']*)', '([^']*)', '([^']*)'\\)[,;]$~D", $line, $row)
                    || isset($seen[$row[3]])) {
                    throw new \RuntimeException('Invalid or duplicate bundled country record.');
                }

                $seen[$row[3]] = true;
                $values = [$row[1], $row[2], $row[3], '0', '0', '1970-01-01 00:00:00',
                    $row[4], $row[5], $row[6], $row[7], $row[8], $row[9], $row[10], '1'];
                $query->values(implode(', ', array_map([$db, 'quote'], $values)));
            }

            if (count($seen) < 200) {
                throw new \RuntimeException('Bundled country catalogue is incomplete.');
            }

            // A single multi-row insert is atomic on the component's InnoDB table.
            $db->setQuery($query)->execute();
            Factory::getApplication()->enqueueMessage(
                'SportsManagement: ' . count($seen) . ' country records installed.',
                'message'
            );
        } catch (\Throwable $exception) {
            Log::add('SportsManagement country initialization failed: ' . $exception->getMessage(), Log::ERROR, 'com_sportsmanagement');
            Factory::getApplication()->enqueueMessage(Text::_('JERROR_AN_ERROR_HAS_OCCURRED'), 'warning');
        }
    }

    /**
     * Install quote collections already selected before the extension update.
     *
     * The options listener only runs when an administrator saves the component
     * configuration. Reconciling saved quote selections during installer
     * postflight also fixes earlier installations with empty quote categories.
     * Each category is imported only if it has no stored quote records.
     * Read-only administrator pages never insert quotes. Missing XML or SQL
     * failures are logged and reported generically without aborting upgrades.
     *
     * @return void
     */
    private function installConfiguredQuotes(): void
    {
        try {
            $selection = ComponentHelper::getParams('com_sportsmanagement')->get('cfg_quotes', []);

            if ($selection === [] || $selection === '') {
                return;
            }

            // The component namespace might not be bootstrapped yet in a
            // Joomla install/update postflight callback.
            if (!class_exists(ConfiguredQuoteInstaller::class)) {
                $file = JPATH_ADMINISTRATOR
                    . '/components/com_sportsmanagement/src/Service/ConfiguredQuoteInstaller.php';

                if (!is_file($file)) {
                    throw new \RuntimeException('SportsManagement quote installation service is missing.');
                }

                require_once $file;
            }

            $installed = (new ConfiguredQuoteInstaller($this->getDatabase()))->installMissing($selection);

            if ($installed === []) {
                return;
            }

            $app = Factory::getApplication();
            $app->getLanguage()->load(
                'plg_extension_jsm_sportbootstrap',
                JPATH_ADMINISTRATOR,
                $app->getLanguage()->getTag(),
                true
            );
            $app->enqueueMessage(
                Text::sprintf(
                    'PLG_EXTENSION_JSM_SPORTBOOTSTRAP_QUOTES_INSTALLED',
                    array_sum($installed),
                    count($installed)
                ),
                'message'
            );
        } catch (\Throwable $exception) {
            Log::add(
                'SportsManagement configured quote upgrade failed: ' . $exception->getMessage(),
                Log::ERROR,
                'com_sportsmanagement'
            );
            Factory::getApplication()->enqueueMessage(Text::_('JERROR_AN_ERROR_HAS_OCCURRED'), 'warning');
        }
    }

    /**
     * Reconcile configured country associations during component postflight.
     *
     * Selected countries can already be saved in the Joomla component options
     * before the extension listener is installed. Uses the same non-destructive
     * installer as option saves, bootstrapping only empty country categories
     * from local XML and keeping all existing association records untouched.
     * Reports missing bundled country XML as a warning and logs SQL failures
     * privately instead of interrupting the component upgrade.
     *
     * @return void
     */
    private function installConfiguredAssociations(): void
    {
        try {
            $selected = ComponentHelper::getParams('com_sportsmanagement')
                ->get('cfg_country_associations', []);

            if ($selected === [] || $selected === '') {
                return;
            }

            // The namespace may be unavailable before the component has been
            // booted in Joomla's install/update postflight lifecycle.
            if (!class_exists(ConfiguredAssociationInstaller::class)) {
                $file = JPATH_ADMINISTRATOR
                    . '/components/com_sportsmanagement/src/Service/ConfiguredAssociationInstaller.php';

                if (!is_file($file)) {
                    throw new \RuntimeException('SportsManagement association installer is unavailable.');
                }

                require_once $file;
            }

            $importer = new ConfiguredAssociationInstaller($this->getDatabase());
            $installed = $importer->installMissing($selected);
            $missing = $importer->getMissingSources();

            if ($installed === [] && $missing === []) {
                return;
            }

            $app = Factory::getApplication();
            $app->getLanguage()->load(
                'plg_extension_jsm_sportbootstrap',
                JPATH_ADMINISTRATOR,
                $app->getLanguage()->getTag(),
                true
            );

            if ($installed !== []) {
                $app->enqueueMessage(
                    Text::sprintf(
                        'PLG_EXTENSION_JSM_SPORTBOOTSTRAP_ASSOCIATIONS_INSTALLED',
                        array_sum($installed),
                        count($installed)
                    ),
                    'message'
                );
            }

            if ($missing !== []) {
                $app->enqueueMessage(
                    Text::sprintf(
                        'PLG_EXTENSION_JSM_SPORTBOOTSTRAP_ASSOCIATIONS_XML_MISSING',
                        implode(', ', $missing)
                    ),
                    'warning'
                );
            }
        } catch (\Throwable $exception) {
            Log::add(
                'SportsManagement configured association upgrade failed: ' . $exception->getMessage(),
                Log::ERROR,
                'com_sportsmanagement'
            );
            Factory::getApplication()->enqueueMessage(Text::_('JERROR_AN_ERROR_HAS_OCCURRED'), 'warning');
        }
    }

    /**
     * Set the activation state of one explicitly identified Joomla plugin.
     * Updates Joomla's extension registry by the plugin's group, element and type, avoiding unintended changes to similarly named extensions.
     * @param string $folder Plugin group such as system or extension.
     * @param string $element Joomla plugin element name.
     * @param bool $enabled Whether to activate the extension.
     * @return void
     */
    private function setPluginEnabled(string $folder, string $element, bool $enabled): void
    {
        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->update($db->quoteName('#__extensions'))
            ->set($db->quoteName('enabled') . ' = ' . (int) $enabled)
            ->where($db->quoteName('type') . ' = ' . $db->quote('plugin'))
            ->where($db->quoteName('folder') . ' = ' . $db->quote($folder))
            ->where($db->quoteName('element') . ' = ' . $db->quote($element));
        $db->setQuery($query)->execute();
    }

    /**
     * Make an installed administrator module visible on all backend pages.
     * Finds the module by name and administrator client, and adds a default modules_menu assignment only when none exists.
     * @param string $moduleName Joomla administrator module element.
     * @return void
     */
    private function ensureAdministratorModuleAssignment(string $moduleName): void
    {
        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select($db->quoteName('id'))
            ->from($db->quoteName('#__modules'))
            ->where($db->quoteName('module') . ' = ' . $db->quote($moduleName))
            ->where($db->quoteName('client_id') . ' = 1');
        $db->setQuery($query);
        $moduleId = (int) $db->loadResult();

        if ($moduleId <= 0) {
            return;
        }

        $query = $db->createQuery()
            ->select('COUNT(*)')
            ->from($db->quoteName('#__modules_menu'))
            ->where($db->quoteName('moduleid') . ' = ' . $moduleId);
        $db->setQuery($query);

        if ((int) $db->loadResult() === 0) {
            $assignment = (object) ['moduleid' => $moduleId, 'menuid' => 0];
            $db->insertObject('#__modules_menu', $assignment);
        }
    }

    /**
     * Remove bundled extensions selected by the component removal settings.
     * Resolves installed module or plugin IDs from manifest entries and Joomla's extension registry.
     * Only positive integer IDs reach the native installer; individual removal failures
     * are reported without preventing cleanup of the remaining bundled extensions.
     * @param InstallerAdapter $adapter Component manifest containing bundled dependencies.
     * @param string $xpath Manifest path identifying modules or plugins.
     * @param string $type Joomla extension type to uninstall.
     * @return void
     */
    private function uninstallBundledExtensions(
        InstallerAdapter $adapter,
        string $xpath,
        string $type
    ): void {
        $manifest = $adapter->getManifest();
        $items = $manifest->xpath($xpath) ?: [];
        $db = $this->getDatabase();
        $installer = $this->getInstaller();

        foreach ($items as $item) {
            $element = $type === 'module'
                ? (string) $item['module']
                : ((string) $item['element'] ?: (string) $item['plugin']);

            $query = $db->createQuery()
                ->select($db->quoteName('extension_id'))
                ->from($db->quoteName('#__extensions'))
                ->where($db->quoteName('type') . ' = ' . $db->quote($type))
                ->where($db->quoteName('element') . ' = ' . $db->quote($element));

            if ($type === 'plugin') {
                $query->where($db->quoteName('folder') . ' = ' . $db->quote((string) $item['group']));
            } else {
                $client = (string) $item['client'] ?: 'site';
                $query->where($db->quoteName('client_id') . ' = ' . ($client === 'administrator' ? 1 : 0));
            }

            $db->setQuery($query);

            $extensionIds = $db->loadColumn();

            if (!is_array($extensionIds)) {
                $this->logInstallerWarning('Unable to read bundled extension IDs for ' . $element);
                continue;
            }

            foreach ($extensionIds as $extensionId) {
                if (!is_int($extensionId) && !is_string($extensionId)) {
                    continue;
                }

                $id = filter_var($extensionId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

                if ($id === false) {
                    continue;
                }

                try {
                    if (!$installer->uninstall($type, $id)) {
                        $this->logInstallerWarning('Bundled extension removal failed: ' . $element);
                    }
                } catch (\Throwable $exception) {
                    $this->logInstallerWarning('Bundled extension removal failed: ' . $element . ' (' . get_class($exception) . ')');
                }
            }
        }
    }

    /**
     * Register SportsManagement in Joomla's action log configuration.
     * Creates the required action-logging extension configuration only when no matching component record exists.
     * @return void
     */
    private function ensureActionLogConfiguration(): void
    {
        $db = $this->getDatabase();
        $extension = 'com_sportsmanagement';

        $query = $db->createQuery()
            ->select('COUNT(*)')
            ->from($db->quoteName('#__action_logs_extensions'))
            ->where($db->quoteName('extension') . ' = ' . $db->quote($extension));
        $db->setQuery($query);

        if ((int) $db->loadResult() === 0) {
            $registration = (object) ['extension' => $extension];
            $db->insertObject('#__action_logs_extensions', $registration);
        }

        foreach ([
            ['club', '#__sportsmanagement_club'],
            ['league', '#__sportsmanagement_league'],
        ] as [$title, $table]) {
            $query = $db->createQuery()
                ->select('COUNT(*)')
                ->from($db->quoteName('#__action_log_config'))
                ->where($db->quoteName('type_alias') . ' = ' . $db->quote($extension))
                ->where($db->quoteName('type_title') . ' = ' . $db->quote($title));
            $db->setQuery($query);

            if ((int) $db->loadResult() !== 0) {
                continue;
            }

            $configuration = (object) [
                'id' => 0,
                'type_title' => $title,
                'type_alias' => $extension,
                'id_holder' => 'id',
                'title_holder' => $title,
                'table_name' => $table,
                'text_prefix' => 'COM_SPORTSMANAGEMENT_TRANSACTION',
            ];
            $db->insertObject('#__action_log_config', $configuration);
        }
    }

    /**
     * Prepare writable SportsManagement image folders for a Joomla installation.
     * Creates the component image hierarchy, merges packaged media assets into compatible locations and installs standard placeholder images.
     * @return void
     */
    private function createImagesFolder(): void
    {
        $imageRoot = JPATH_ROOT . '/images/com_sportsmanagement';
        $base = $imageRoot . '/database';
        $folders = [
            'agegroups', 'clubs', 'clubs/large', 'clubs/medium', 'clubs/small',
            'clubs/trikot_home', 'clubs/trikot_away', 'clubs/trikot', 'laender_karten',
            'events', 'leagues', 'positions', 'divisions', 'person_playground',
            'associations', 'flags_associations', 'persons', 'placeholders',
            'predictionusers', 'playgrounds', 'projects', 'projectimages',
            'projectreferees', 'projectteams', 'projectteams/trikot_home',
            'projectteams/trikot_away', 'flag_maps', 'flag_maps_world', 'rosterground',
            'matchreport', 'seasons', 'sport_types', 'rounds', 'teams', 'flags',
            'teamplayers', 'teamstaffs', 'venues', 'jl_images', 'statistics',
        ];

        $this->ensureDirectory($imageRoot);
        $this->ensureDirectory($base);
        $this->copyIndexFile($imageRoot);
        $this->copyIndexFile($base);

        foreach ($folders as $folder) {
            $path = $base . '/' . $folder;
            $this->ensureDirectory($path);
            $this->copyIndexFile($path);
        }

        $this->mergeBundledMedia($base, $folders);
        $this->copyPlaceholderAssets($base);
    }

    /**
     * Copy existing component media assets into the installation image structure.
     * Respects the configured list of image subfolders and skips missing package media roots to preserve existing user-managed files.
     * @param string $targetBase Root target image directory.
     * @param array $folders Expected image subdirectories.
     * @return void
     */
    private function mergeBundledMedia(string $targetBase, array $folders): void
    {
        $sourceBase = JPATH_ROOT . '/media/com_sportsmanagement';

        if (!is_dir($sourceBase)) {
            return;
        }

        foreach ($folders as $folder) {
            $source = $sourceBase . '/' . $folder;

            if (!is_dir($source)) {
                continue;
            }

            try {
                $this->mergeFolder($source, $targetBase . '/' . $folder);
            } catch (\Throwable $exception) {
                $this->logInstallerWarning(
                    sprintf('Could not migrate media folder %s: %s', $folder, $exception->getMessage())
                );
            }
        }
    }

    /**
     * Merge one packaged media directory into a component image directory.
     * Traverses the source tree, creates needed target directories and preserves existing destination files instead of overwriting user assets.
     * Reports unsuccessful file copies through the installer warning channel.
     * @param string $source Source folder to merge.
     * @param string $target Destination folder for media assets.
     * @return void
     */
    private function mergeFolder(string $source, string $target): void
    {
        $this->ensureDirectory($target);
        $source = rtrim($source, '/\\');
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($source, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::SELF_FIRST
        );

        foreach ($iterator as $item) {
            $relative = ltrim(substr($item->getPathname(), strlen($source)), '/\\');
            $destination = $target . '/' . str_replace('\\', '/', $relative);

            if ($item->isDir()) {
                $this->ensureDirectory($destination);
                continue;
            }

            if ($item->isFile() && !is_file($destination)) {
                $this->ensureDirectory(dirname($destination));
                if (!File::copy($item->getPathname(), $destination)) {
                    $this->logInstallerWarning('Could not migrate media file: ' . $relative);
                }
            }
        }
    }

    /**
     * Populate missing person and general-purpose image placeholders.
     * Copies the standard placeholder files into the appropriate SportsManagement directories without replacing installed customized images.
     * Reports both unsuccessful return values and thrown copy failures.
     * @param string $base Root images/com_sportsmanagement database directory.
     * @return void
     */
    private function copyPlaceholderAssets(string $base): void
    {
        $placeholderBase = $base . '/placeholders';
        $targets = [
            'persons' => [
                'men_small.png', 'men_large.png', 'woman_small.png', 'woman_large.png', 'placeholder_150_2.png',
            ],
            'projectreferees' => [
                'men_small.png', 'men_large.png', 'woman_small.png', 'woman_large.png', 'placeholder_150_2.png',
            ],
            'teamplayers' => [
                'men_small.png', 'men_large.png', 'woman_small.png', 'woman_large.png', 'placeholder_150_2.png',
            ],
            'flags_associations' => ['placeholder_flags.png'],
            'flags' => ['placeholder_flags.png'],
            'positions' => ['placeholder_150_3.png'],
            'teams' => ['placeholder_450_3.png'],
            'projectteams' => ['placeholder_450_3.png'],
            'projects' => ['placeholder_450_2.png'],
            'playgrounds' => ['placeholder_stadium.png'],
            'agegroups' => ['placeholder_21.png'],
            'leagues' => ['placeholder_21.png'],
            'sport_types' => ['placeholder_21.png'],
            'clubs/trikot_home' => ['placeholder_small.gif'],
            'clubs/trikot_away' => ['placeholder_small.gif'],
            'projectteams/trikot_home' => ['placeholder_small.gif'],
            'projectteams/trikot_away' => ['placeholder_small.gif'],
            'clubs/trikot' => ['placeholder_small.gif'],
            'clubs/small' => ['placeholder_wappen_20.png'],
            'clubs/medium' => ['placeholder_50.png', 'placeholder_wappen_50.png', 'placeholder_flags.png'],
            'associations' => ['placeholder_50.png', 'placeholder_wappen_50.png', 'placeholder_flags.png'],
            'flag_maps' => ['placeholder_50.png', 'placeholder_wappen_50.png', 'placeholder_flags.png'],
            'clubs/large' => ['placeholder_150.png', 'placeholder_wappen_150.png'],
        ];

        foreach ($targets as $folder => $files) {
            foreach ($files as $file) {
                $source = $placeholderBase . '/' . $file;
                $destination = $base . '/' . $folder . '/' . $file;

                if (!is_file($source) || is_file($destination)) {
                    continue;
                }

                try {
                    if (!File::copy($source, $destination)) {
                        $this->logInstallerWarning(sprintf('Could not copy placeholder %s to %s.', $file, $folder));
                    }
                } catch (\Throwable $exception) {
                    $this->logInstallerWarning(
                        sprintf('Could not copy placeholder %s to %s: %s', $file, $folder, $exception->getMessage())
                    );
                }
            }
        }
    }

    /**
     * Ensure a required component image directory exists.
     * Uses Joomla's Filesystem Folder service to create the directory only when it is not already available.
     * Verifies the resulting directory before dependent operations continue.
     * @throws \RuntimeException If the required directory cannot be created.
     * @param string $path Absolute directory path to create.
     * @return void
     */
    private function ensureDirectory(string $path): void
    {
        if (!is_dir($path)) {
            Folder::create($path);

            if (!is_dir($path)) {
                throw new \RuntimeException('Could not create required SportsManagement image directory.');
            }
        }
    }

    /**
     * Add an index.html access placeholder to a component image directory.
     * Copies Joomla's standard index file into directories where no index file exists, reducing casual directory browsing.
     * Reports an unsuccessful copy as an installer warning.
     * @param string $targetDirectory Destination directory to protect.
     * @return void
     */
    private function copyIndexFile(string $targetDirectory): void
    {
        $source = JPATH_ROOT . '/images/index.html';
        $target = $targetDirectory . '/index.html';

        if (is_file($source) && !is_file($target)) {
            if (!File::copy($source, $target)) {
                $this->logInstallerWarning('Could not copy image directory index file.');
            }
        }
    }

    /**
     * Delete obsolete temporary archive files after component installation.
     * Removes recognised SportsManagement package archives and stale temporary artifacts without affecting unrelated files.
     * Reports unsuccessful deletion results as well as exceptions.
     * @return void
     */
    private function deleteInstallFiles(): void
    {
        foreach ([
            JPATH_ROOT . '/tmp/master.zip',
            JPATH_ROOT . '/tmp/sportsmanagement-master.zip',
        ] as $file) {
            if (!is_file($file)) {
                continue;
            }

            try {
                if (!File::delete($file)) {
                    $this->logInstallerWarning('Could not remove temporary file: ' . basename($file));
                }
            } catch (\Throwable $exception) {
                $this->logInstallerWarning('Could not remove temporary file ' . $file . ': ' . $exception->getMessage());
            }
        }

        $folder = JPATH_ROOT . '/tmp/sportsmanagement-master';

        if (is_dir($folder)) {
            try {
                if (!Folder::delete($folder)) {
                    $this->logInstallerWarning('Could not remove temporary SportsManagement folder.');
                }
            } catch (\Throwable $exception) {
                $this->logInstallerWarning('Could not remove temporary folder ' . $folder . ': ' . $exception->getMessage());
            }
        }
    }

    /**
     * Log and display a nonfatal bundled extension installation warning.
     * Writes diagnostic text at warning severity to Joomla's installer log and notifies the administrator that a companion extension needs attention.
     * @param string $message Installer failure summary.
     * @return void
     */
    private function logInstallerWarning(string $message): void
    {
        Log::add($message, Log::WARNING, 'jsmerror');
        Factory::getApplication()->enqueueMessage('SportsManagement installer: ' . $message, 'warning');
    }
}
