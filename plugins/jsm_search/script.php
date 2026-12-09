<?php
/**
 * SportsManagement Joomla 5/6 file metadata.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Installer\InstallerAdapter;
use Joomla\CMS\Installer\InstallerScriptInterface;
use Joomla\Database\DatabaseInterface;

return new class () implements InstallerScriptInterface {
    private ?DatabaseInterface $database = null;

    /**
     * Resolve and cache the Joomla extension registry database connection.
     */
    private function database(): DatabaseInterface
    {
        return $this->database ??= Factory::getContainer()->get(DatabaseInterface::class);
    }

    /**
     * Defer activation until Joomla has registered the newly installed plugin.
     */
    public function install(InstallerAdapter $adapter): bool
    {
        return true;
    }

    /**
     * Defer activation until Joomla has completed updating the plugin.
     */
    public function update(InstallerAdapter $adapter): bool
    {
        return true;
    }

    /**
     * Allow Joomla to remove the plugin without modifying unrelated extensions.
     */
    public function uninstall(InstallerAdapter $adapter): bool
    {
        return true;
    }

    /**
     * Allow the installer to validate and prepare the requested operation.
     */
    public function preflight(string $type, InstallerAdapter $adapter): bool
    {
        return true;
    }

    /**
     * Activate Finder after installation or update, once the extension row exists.
     */
    public function postflight(string $type, InstallerAdapter $adapter): bool
    {
        return !in_array($type, ['install', 'update', 'discover_install'], true)
            || $this->migrateLegacySearchPlugin();
    }

    /**
     * Disable obsolete Search entries and unconditionally enable the Joomla 5/6 Finder replacement without changing other plugins.
     */
    private function migrateLegacySearchPlugin(): bool
    {
        try {
            $db = $this->database();
            // Activate the supported Finder plugin even when no legacy entry exists.
            $legacyElements = [
                $db->quote('search_sportsmanagement'),
                $db->quote('jsm_search'),
            ];

            $query = $db->getQuery(true)
                ->update($db->quoteName('#__extensions'))
                ->set($db->quoteName('enabled') . ' = 0')
                ->where($db->quoteName('type') . ' = ' . $db->quote('plugin'))
                ->where($db->quoteName('folder') . ' = ' . $db->quote('search'))
                ->where($db->quoteName('element') . ' IN (' . implode(',', $legacyElements) . ')');

            $db->setQuery($query)->execute();

            $query = $db->getQuery(true)
                ->update($db->quoteName('#__extensions'))
                ->set($db->quoteName('enabled') . ' = 1')
                ->where($db->quoteName('type') . ' = ' . $db->quote('plugin'))
                ->where($db->quoteName('folder') . ' = ' . $db->quote('finder'))
                ->where($db->quoteName('element') . ' = ' . $db->quote('jsm_search'));

            $db->setQuery($query)->execute();
        } catch (\Throwable $exception) {
            Factory::getApplication()->enqueueMessage(
                'SportsManagement: the obsolete Joomla Search plugin could not be migrated automatically: '
                . $exception->getMessage(),
                'warning'
            );
        }

        return true;
    }
};
