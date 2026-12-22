<?php
/**
 * Native factory boundary for related SportsManagement frontend models.
 *
 * @version    5.6.0
 * @author     diddipoeler, SportsManagement contributors
 * @copyright  Copyright (C) SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Site\Service;

\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Site\Model\SportsManagementModel;
use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\MVC\Factory\MVCFactoryServiceInterface;

final class SiteModelFactory
{
    /**
     * Create a related native site model through the installed component's MVC factory.
     *
     * Model class names come from internal callers, not request parameters.
     * The expected type is checked before the explicit database mode is applied.
     * This preserves Joomla's factory injection and the component's authorised
     * database routing without loading legacy model files or constructors.
     *
     * @template T of SportsManagementModel
     * @param CMSApplicationInterface $application Active site application.
     * @param class-string<T> $modelClass Expected namespaced site model.
     * @param int|null $databaseSelector Explicit component mode; null uses validated raw request.
     * @param array $config Additional Joomla model configuration (request state ignored).
     * @return T Configured native model.
     * @throws \RuntimeException If the client, factory or model is unavailable.
     */
    public static function create(
        CMSApplicationInterface $application,
        string $modelClass,
        ?int $databaseSelector = null,
        array $config = []
    ): SportsManagementModel {
        $namespace = 'Diddipoeler\\Component\\SportsManagement\\Site\\Model\\';
        if (!$application->isClient('site') || !str_starts_with($modelClass, $namespace)) {
            throw new \RuntimeException('SportsManagement site model context is unavailable.', 500);
        }

        $shortClass = substr($modelClass, strlen($namespace));
        if (preg_match('/^[A-Za-z][A-Za-z0-9]*Model$/D', $shortClass) !== 1) {
            throw new \RuntimeException('Invalid SportsManagement site model type.', 500);
        }

        $component = $application->bootComponent('com_sportsmanagement');
        if (!$component instanceof MVCFactoryServiceInterface) {
            throw new \RuntimeException('SportsManagement site MVC factory is unavailable.', 500);
        }

        $model = $component->getMVCFactory()->createModel(
            substr($shortClass, 0, -5),
            'Site',
            ['ignore_request' => true] + $config
        );
        if (!$model instanceof SportsManagementModel || !$model instanceof $modelClass) {
            throw new \RuntimeException('SportsManagement related site model is unavailable.', 500);
        }

        $model->setDatabaseSelector($databaseSelector === null
            ? self::requestDatabaseMode($application)
            : ($databaseSelector === 1 ? 1 : 0));

        return $model;
    }

    /**
     * Interpret the unfiltered legacy frontend database option without coercion.
     * @param CMSApplicationInterface $application Active site application.
     * @return int Supported database mode zero or one.
     */
    public static function requestDatabaseMode(CMSApplicationInterface $application): int
    {
        return self::normalizeDatabaseMode($application->getInput()->get('cfg_which_database', 0, 'raw'));
    }

    /**
     * Interpret one raw site database mode for request-driven models and presentation.
     * @param mixed $raw Unfiltered request or legacy fallback value.
     * @return int Supported database mode zero or one.
     */
    public static function normalizeDatabaseMode(mixed $raw): int
    {
        return self::validateDatabaseMode($raw) ?? 0;
    }

    /**
     * Validate an explicit database choice without falling back to another source.
     * @param mixed $raw Raw request or configuration value.
     * @return int|null Validated primary or alternate mode, or null for invalid input.
     */
    public static function validateDatabaseMode(mixed $raw): ?int
    {
        if (is_int($raw)) {
            return $raw === 0 || $raw === 1 ? $raw : null;
        }

        return is_string($raw) && strlen($raw) <= 64
            && preg_match('/^0*([01])$/D', $raw, $matches) === 1
            ? (int) $matches[1] : null;
    }
}
