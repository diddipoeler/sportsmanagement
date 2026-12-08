<?php
/**
 * Model access for trusted administrator-side SportsManagement extensions.
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Administrator\Helper;

\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Administrator\Service\SportsManagementAdministratorApplicationResolver;
use Joomla\CMS\MVC\Factory\MVCFactoryServiceInterface;

final class ExtensionHelper
{
    /**
     * Create a SportsManagement model using the component's native MVC factory.
     * Only trusted PHP extensions should choose the model name. This method
     * does not grant authorization for individual model operations.
     * @param string $name Model name without namespace or Model suffix.
     * @param string $client Administrator or Site model namespace.
     * @param array $config Model options; request-derived state is disabled by default.
     * @return object Resolved SportsManagement model.
     * @throws \InvalidArgumentException For an invalid model name or client.
     * @throws \RuntimeException If the component or model is unavailable.
     */
    public static function getModel(string $name, string $client = 'Administrator', array $config = []): object
    {
        if (preg_match('/^[A-Za-z][A-Za-z0-9]{0,63}$/D', $name) !== 1
            || !in_array($client, ['Administrator', 'Site'], true)) {
            throw new \InvalidArgumentException('Invalid SportsManagement model selector.');
        }

        $app = SportsManagementAdministratorApplicationResolver::resolve();
        $identity = $app->getIdentity();
        if (!$identity || !$identity->authorise('core.manage', 'com_sportsmanagement')) {
            throw new \RuntimeException('SportsManagement access denied.', 403);
        }

        $component = $app->bootComponent('com_sportsmanagement');
        if (!$component instanceof MVCFactoryServiceInterface) {
            throw new \RuntimeException('SportsManagement MVC factory unavailable.', 500);
        }

        $model = $component->getMVCFactory()->createModel(
            $name,
            $client,
            array_replace(['ignore_request' => true], $config)
        );
        if (!is_object($model)) {
            throw new \RuntimeException('SportsManagement model unavailable: ' . $name, 404);
        }

        return $model;
    }
}
