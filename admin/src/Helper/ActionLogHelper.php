<?php
/**
 * Joomla 5/6 SportsManagement administrator helper.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Administrator\Helper;

\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Administrator\Service\SportsManagementAdministratorApplicationResolver;
use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\MVC\Factory\MVCFactoryServiceInterface;
use Joomla\CMS\Language\Text;
use Joomla\Component\Actionlogs\Administrator\Model\ActionlogModel;

/**
 * Joomla 5/6 action-log bridge for SportsManagement entity saves.
 */
final class ActionLogHelper
{
    /**
     * Resolve the active administrator application for logging entity changes.
     *
     * Uses the shared Joomla 5/6 dependency-injection resolver rather than
     * the removed global application helper.
     *
     * @return CMSApplicationInterface Active administrator application.
     */
    private static function administratorApplication(): CMSApplicationInterface
    {
        return SportsManagementAdministratorApplicationResolver::resolve();
    }

    /**
     * Create Joomla's own action-log model using the core component factory.
     * The core model keeps Joomla's database, not the selected sports database.
     * @param CMSApplicationInterface $app Active Joomla administrator application.
     * @return ActionlogModel Native action-log model.
     */
    public static function createLogModel(CMSApplicationInterface $app): ActionlogModel
    {
        $component = $app->bootComponent('com_actionlogs');
        if (!$component instanceof MVCFactoryServiceInterface) {
            throw new \RuntimeException('Joomla Action Logs MVC factory is unavailable.', 500);
        }

        $model = $component->getMVCFactory()->createModel('Actionlog', 'Administrator', ['ignore_request' => true]);
        if (!$model instanceof ActionlogModel) {
            throw new \RuntimeException('Joomla Action Logs model is unavailable.', 500);
        }

        return $model;
    }

    /**
     * Record a SportsManagement entity creation or update in Joomla action logs.
     *
     * Derives an administrator view name and a concise entity label, then
     * sends the associated user, action and edit link to Joomla's native
     * ActionlogModel. Nonpositive IDs are ignored because they cannot refer
     * to a persisted entity or accountable Joomla user. Rejects malformed
     * view identifiers instead of transforming them into different tasks.
     * Ignores malformed non-scalar labels from imported legacy records rather
     * than producing PHP 8 array-to-string conversion warnings. Validates
     * entity and actor IDs as complete positive decimals: malformed imported
     * strings and arrays must not be partially cast to another user's ID.
     *
     * @param object $user Acting Joomla user with id and username properties.
     * @param array<string,mixed> $transaction Saved entity row and identifier.
     * @param bool $isNew Whether the entity was newly created.
     * @param string|null $view Optional administrator entity view identifier.
     * @return void
     */
    public static function record(object $user, array $transaction, bool $isNew, ?string $view = null): void
    {
        $id = self::positiveLogId($transaction['id'] ?? null);
        $userId = self::positiveLogId($user->id ?? null);

        if ($id === null || $userId === null) {
            return;
        }

        if ($view === null || $view === '') {
            $app = self::administratorApplication();

            $view = $app->getInput()->getCmd('view', 'cpanel');
        }

        // A log target must never silently change to another controller.
        if (!is_string($view) || $view === '' || strlen($view) > 100
            || preg_match('/^[A-Za-z][A-Za-z0-9_-]*$/D', $view) !== 1) {
            return;
        }

        $view = strtolower($view);
        $type = Text::_($isNew ? 'JTOOLBAR_NEW' : 'JLIB_INSTALLER_UPDATE');

        if ($view === 'player') {
            $first = $transaction['firstname'] ?? '';
            $last = $transaction['lastname'] ?? '';
            $label = trim(
                (is_scalar($first) ? (string) $first : '')
                . ' '
                . (is_scalar($last) ? (string) $last : '')
            );
        } else {
            $name = $transaction['name'] ?? '';
            $label = is_scalar($name) ? trim((string) $name) : '';
        }

        $message = [
            'action' => $view,
            'type' => trim($type . ' ' . $label),
            'id' => $id,
            'title' => 'com_sportsmanagement',
            'extension_name' => 'com_sportsmanagement',
            'itemlink' => 'index.php?option=com_sportsmanagement&task=' . $view . '.edit&id=' . $id,
            'userid' => $userId,
            'username' => is_scalar($user->username ?? null) ? (string) $user->username : '',
            'accountlink' => 'index.php?option=com_users&task=user.edit&id=' . $userId,
        ];

        self::createLogModel(self::administratorApplication())->addLog(
            [$message],
            Text::_('COM_SPORTSMANAGEMENT_TRANSACTION_LINK'),
            'com_sportsmanagement.' . $view,
            $userId
        );
    }

    /**
     * Validate a persisted entity or actor identifier before action logging.
     *
     * Accepts positive PHP integers and complete decimal strings (including
     * zero-padded stored identifiers). Rejects floats, booleans, arrays,
     * partially numeric strings and values exceeding the PHP integer range,
     * preventing log entries from being attributed to unrelated records.
     *
     * @param mixed $raw Untrusted identifier from an imported row or user.
     * @return int|null Positive identifier or null when the value is invalid.
     */
    private static function positiveLogId(mixed $raw): ?int
    {
        if (is_int($raw)) {
            return $raw > 0 ? $raw : null;
        }

        if (!is_string($raw) || $raw === '' || strlen($raw) > 24
            || preg_match('/^[0-9]+$/D', $raw) !== 1) {
            return null;
        }

        $digits = ltrim($raw, '0');

        if ($digits === '') {
            return null;
        }

        $id = filter_var($digits, FILTER_VALIDATE_INT);

        return $id !== false && $id > 0 ? $id : null;
    }
}
