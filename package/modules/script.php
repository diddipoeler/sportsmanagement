<?php
/**
 * Dependency checks for the separate SportsManagement modules package.
 *
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) 2026 SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Installer\InstallerAdapter;
use Joomla\CMS\Installer\InstallerScriptInterface;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;

return new class implements InstallerScriptInterface {
    /**
     * Check the required component before Joomla installs or updates any modules.
     * Require an enabled registered component and its installed manifest.
     * Removal remains possible even when the component has already been removed.
     *
     * @param string $type Joomla installation operation.
     * @param InstallerAdapter $adapter Package adapter for this operation.
     * @return bool Whether Joomla may continue.
     */
    public function preflight(string $type, InstallerAdapter $adapter): bool
    {
        if (!in_array($type, ['install', 'update', 'discover_install'], true)) {
            return true;
        }

        $message = 'SportsManagement Modules: install or update the SportsManagement component to version 4.24.03 or newer first.';

        try {
            $db = Factory::getContainer()->get(DatabaseInterface::class);
            $element = 'com_sportsmanagement';
            $extensionType = 'component';
            $query = $db->createQuery()
                ->select($db->quoteName('manifest_cache'))
                ->from($db->quoteName('#__extensions'))
                ->where($db->quoteName('element') . ' = :element')
                ->where($db->quoteName('type') . ' = :extensionType')
                ->where($db->quoteName('enabled') . ' = 1')
                ->bind(':element', $element, ParameterType::STRING)
                ->bind(':extensionType', $extensionType, ParameterType::STRING);
            $db->setQuery($query, 0, 1);
            $cache = $db->loadResult();
            $manifest = is_string($cache) ? json_decode($cache, true) : null;
            $version = is_array($manifest) ? ($manifest['version'] ?? null) : null;

            if (is_string($version) && version_compare($version, '4.24.03', '>=')
                && is_file(JPATH_ADMINISTRATOR . '/components/com_sportsmanagement/sportsmanagement.xml')
                && is_file(JPATH_ADMINISTRATOR . '/components/com_sportsmanagement/services/provider.php')) {
                return true;
            }
        } catch (\Throwable) {
            $message = 'SportsManagement Modules: the required component installation could not be verified.';
        }

        Factory::getApplication()->enqueueMessage($message, 'error');

        return false;
    }

    /**
     * Allow Joomla to complete a new modules package installation.
     * No component files or data are changed by this callback.
     * @param InstallerAdapter $adapter Active package adapter.
     * @return bool Always true.
     */
    public function install(InstallerAdapter $adapter): bool
    {
        return true;
    }

    /**
     * Allow Joomla to complete an update of the existing modules package.
     * Module configuration is managed by Joomla, not overwritten here.
     * @param InstallerAdapter $adapter Active package adapter.
     * @return bool Always true.
     */
    public function update(InstallerAdapter $adapter): bool
    {
        return true;
    }

    /**
     * Allow module package removal without requiring the main component.
     * No SportsManagement SQL tables are removed by this script.
     * @param InstallerAdapter $adapter Active package adapter.
     * @return bool Always true.
     */
    public function uninstall(InstallerAdapter $adapter): bool
    {
        return true;
    }

    /**
     * Complete successful module package installation and remove reviewed, unchanged legacy helpers.
     * @param string $type Joomla installation operation.
     * @param InstallerAdapter $adapter Active package adapter.
     * @return bool True; optional legacy cleanup must not prevent a successful installation.
     */
    public function postflight(string $type, InstallerAdapter $adapter): bool
    {
        if (!in_array($type, ['install', 'update'], true)) {
            return true;
        }

        try {
            $source = (string) $adapter->getParent()->getPath('source');
            if ($source === '' || !is_file($source . '/jsm-module-cleanup.php')) {
                return true;
            }
            $modules = [];
            foreach ($adapter->getManifest()->xpath('files/file') ?: [] as $entry) {
                if ((string) $entry['type'] === 'module' && (string) $entry['client'] === 'site') {
                    $modules[] = (string) $entry['id'];
                }
            }
            $cleanup = require $source . '/jsm-module-cleanup.php';
            $cleanup($source, JPATH_SITE, $modules);
        } catch (\Throwable) {
            Factory::getApplication()->enqueueMessage('SportsManagement Modules: reviewed legacy cleanup skipped.', 'warning');
        }

        return true;
    }
};
