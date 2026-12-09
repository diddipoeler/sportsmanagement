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
            || $this->activateSearchPlugins();
    }

    /**
     * Enable Finder and any existing SportsManagement classic search registration without installing obsolete APIs.
     */
    private function activateSearchPlugins(): bool
    {
        try {
            $db = $this->database();
            // The canonical Joomla 5/6 plugin is always enabled first.
            $query = $db->createQuery()
                ->update($db->quoteName('#__extensions'))
                ->set($db->quoteName('enabled') . ' = 1')
                ->where($db->quoteName('type') . ' = ' . $db->quote('plugin'))
                ->where($db->quoteName('folder') . ' = ' . $db->quote('finder'))
                ->where($db->quoteName('element') . ' = ' . $db->quote('jsm_search'));
            $db->setQuery($query)->execute();

            // Historical installations used different element names. Enable
            // existing registrations only; no removed Joomla search API is installed.
            $legacyElements = [
                $db->quote('search_sportsmanagement'),
                $db->quote('sportsmanagement'),
                $db->quote('jsm_search'),
            ];
            $query = $db->createQuery()
                ->update($db->quoteName('#__extensions'))
                ->set($db->quoteName('enabled') . ' = 1')
                ->where($db->quoteName('type') . ' = ' . $db->quote('plugin'))
                ->where($db->quoteName('folder') . ' = ' . $db->quote('search'))
                ->where($db->quoteName('element') . ' IN (' . implode(',', $legacyElements) . ')');
            $db->setQuery($query)->execute();
        } catch (\Throwable $exception) {
            Factory::getApplication()->enqueueMessage(
                'SportsManagement: the search plugins could not be enabled automatically: '
                . $exception->getMessage(),
                'warning'
            );
        }

        return true;
    }
};
