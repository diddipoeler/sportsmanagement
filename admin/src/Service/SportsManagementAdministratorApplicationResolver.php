<?php
/**
 * Joomla 5/6 administrator application resolver for SportsManagement runtime code.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Administrator\Service;

\defined('_JEXEC') or die;

use Joomla\CMS\Application\AdministratorApplication;
use Joomla\CMS\Factory;
use Joomla\CMS\Uri\Uri;

final class SportsManagementAdministratorApplicationResolver
{
    /**
     * Resolve the active Joomla administrator application from its container.
     * Rejects missing services and non-administrator clients to prevent
     * backend operations from running in a frontend request.
     *
     * @return AdministratorApplication Valid backend application.
     * @throws \RuntimeException When no administrator application exists.
     */
    public static function resolve(): AdministratorApplication
    {
        // Joomla's AdministratorApplication moves the site root one folder up when it
        // is created. On the site this drops the folder of an installation in a
        // subdirectory from all assets and links, so the current root is restored.
        $rootPath = class_exists(Uri::class) ? Uri::root(true) : null;
        $app = Factory::getContainer()->get(AdministratorApplication::class);
        if ($rootPath !== null) {
            Uri::root(false, $rootPath);
        }

        if (!$app instanceof AdministratorApplication || !$app->isClient('administrator')) {
            throw new \RuntimeException('SportsManagement administrator application is unavailable.', 500);
        }

        return $app;
    }
}
