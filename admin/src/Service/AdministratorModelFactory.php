<?php
/**
 * Native factory boundary for related SportsManagement administrator models.
 *
 * @version    5.6.0
 * @author     diddipoeler, SportsManagement contributors
 * @copyright  Copyright (C) SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Administrator\Service;

\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Administrator\Model\SportsManagementListModel;
use Diddipoeler\Component\SportsManagement\Administrator\Model\SportsManagementAdminModel;
use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\MVC\Factory\MVCFactoryServiceInterface;
use Joomla\CMS\MVC\Model\BaseDatabaseModel;
use Joomla\Database\DatabaseInterface;

final class AdministratorModelFactory
{
    /**
     * Create a related native administrator model through the installed component.
     *
     * Explicit connections belong to an already authorised operation and must not
     * be reselected from unrelated request state. Both native form and list
     * models expose this exact-connection contract.
     *
     * @template T of BaseDatabaseModel
     * @param CMSApplicationInterface $application Active administrator application.
     * @param class-string<T> $modelClass Expected native administrator model class.
     * @param DatabaseInterface|null $database Previously resolved operation database.
     * @return T Configured native model.
     * @throws \RuntimeException If the context or expected model is not available.
     */
    public static function create(
        CMSApplicationInterface $application,
        string $modelClass,
        ?DatabaseInterface $database = null
    ): BaseDatabaseModel {
        if (!$application->isClient('administrator')) {
            throw new \RuntimeException('SportsManagement administrator model context is unavailable.', 500);
        }

        $component = $application->bootComponent('com_sportsmanagement');
        if (!$component instanceof MVCFactoryServiceInterface) {
            throw new \RuntimeException('SportsManagement administrator MVC factory is unavailable.', 500);
        }

        return self::createFromFactory($component->getMVCFactory(), $modelClass, $database);
    }

    /**
     * Create a related model using an already injected Joomla MVC factory.
     *
     * Callers already executing a native administrator model operation can reuse
     * their factory without booting the component again. The expected model
     * class and optional resolved database are validated identically.
     *
     * @template T of BaseDatabaseModel
     * @param object $factory Joomla MVC factory supplied by the active component or model.
     * @param class-string<T> $modelClass Expected native administrator model class.
     * @param DatabaseInterface|null $database Previously resolved operation database.
     * @return T Configured native model.
     */
    public static function createFromFactory(
        object $factory,
        string $modelClass,
        ?DatabaseInterface $database = null
    ): BaseDatabaseModel {
        $namespace = 'Diddipoeler\\Component\\SportsManagement\\Administrator\\Model\\';
        if (!str_starts_with($modelClass, $namespace)) {
            throw new \RuntimeException('SportsManagement administrator model context is unavailable.', 500);
        }

        $shortClass = substr($modelClass, strlen($namespace));
        if (preg_match('/^[A-Za-z][A-Za-z0-9]*Model$/D', $shortClass) !== 1) {
            throw new \RuntimeException('Invalid SportsManagement administrator model type.', 500);
        }

        if (!is_callable([$factory, 'createModel'])) {
            throw new \RuntimeException('SportsManagement administrator MVC factory is unavailable.', 500);
        }

        $model = $factory->createModel(
            substr($shortClass, 0, -5),
            'Administrator',
            ['ignore_request' => true]
        );
        if (!$model instanceof BaseDatabaseModel || !$model instanceof $modelClass) {
            throw new \RuntimeException('SportsManagement related administrator model is unavailable.', 500);
        }

        if ($database !== null) {
            if (!$model instanceof SportsManagementListModel && !$model instanceof SportsManagementAdminModel) {
                throw new \RuntimeException('The administrator model cannot bind an explicit operation database.', 500);
            }
            $model->useResolvedDatabase($database);
        }

        return $model;
    }
}
