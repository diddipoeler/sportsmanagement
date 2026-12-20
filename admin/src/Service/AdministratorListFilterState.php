<?php
/**
 * Shared Joomla 5/6 administrator list filter state normalization.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Administrator\Service;

\defined('_JEXEC') or die;

final class AdministratorListFilterState
{
    /**
     * Merge native Joomla search tools with explicitly submitted legacy filters.
     *
     * Native values, including empty strings and zero, always win. Persist
     * normalized values, reset pagination when legacy filters change and
     * validate the selected ordering before passing it to the model.
     *
     * @param object $app Administrator application with input and user state.
     * @param string $context Joomla list context.
     * @param array $aliases Native filter keys mapped to legacy request names.
     * @param array $allowedOrdering Allowed sort columns.
     * @param string $defaultOrder Default sort column.
     * @param string $defaultDirection Default sort direction.
     * @param string $currentOrder Ordering after Joomla populated model state.
     * @param string $currentDirection Direction after Joomla populated state.
     * @return array Normalized model state keys and values.
     */
    public static function restore(
        object $app,
        string $context,
        array $aliases,
        array $allowedOrdering,
        string $defaultOrder,
        string $defaultDirection,
        string $currentOrder,
        string $currentDirection
    ): array {
        $input = $app->getInput();
        $native = $input->get('filter', [], 'array');
        $native = is_array($native) ? $native : [];
        $saved = $app->getUserState($context . '.filter', []);
        $saved = is_array($saved) ? $saved : [];
        $result = [];
        $legacyChanged = false;

        foreach ($aliases as $filter => $names) {
            $raw = $saved[$filter] ?? $app->getUserState($context . '.filter.' . $filter, '');
            if (array_key_exists($filter, $native)) {
                $raw = $native[$filter];
            } else {
                foreach ($names as $legacy) {
                    if ($input->exists($legacy)) {
                        $raw = $input->get($legacy, '', 'raw');
                        $legacyChanged = $legacyChanged
                            || self::scalar($saved[$filter] ?? $app->getUserState($context . '.filter.' . $filter, '')) !== self::scalar($raw);
                        break;
                    }
                }
            }

            $value = self::scalar($raw);
            $result['filter.' . $filter] = $value;
            $saved[$filter] = $value;
        }

        $app->setUserState($context . '.filter', $saved);

        if ($legacyChanged) {
            $result['list.start'] = 0;
            $app->setUserState($context . '.limitstart', 0);
        }

        $list = $input->get('list', [], 'array');
        $list = is_array($list) ? $list : [];
        $savedList = $app->getUserState($context . '.list', []);
        $savedList = is_array($savedList) ? $savedList : [];
        $hasLegacySort = $input->exists('filter_order') || $input->exists('filter_order_Dir');

        $order = $currentOrder;
        $direction = $currentDirection;

        // Core ListModel also reads the historical sort fields after parsing
        // fullordering. Reassert native ordering when both are submitted.
        if (array_key_exists('fullordering', $list)
            || (!$hasLegacySort && array_key_exists('fullordering', $savedList))) {
            $full = self::scalar(array_key_exists('fullordering', $list)
                ? $list['fullordering'] : ($savedList['fullordering'] ?? ''));
            $parts = preg_split('/\s+/', $full);
            if (count($parts) === 2) {
                [$order, $direction] = $parts;
            } else {
                $order = $defaultOrder;
                $direction = $defaultDirection;
            }
        } elseif ($hasLegacySort) {
            $order = self::scalar($input->get('filter_order', $currentOrder, 'raw'));
            $direction = self::scalar($input->get('filter_order_Dir', $currentDirection, 'raw'));
        }

        $order = in_array($order, $allowedOrdering, true) ? $order : $defaultOrder;
        $direction = strtoupper($direction);
        if (!in_array($direction, ['ASC', 'DESC'], true)) {
            $direction = strtoupper($defaultDirection) === 'DESC' ? 'DESC' : 'ASC';
        }

        $result['list.ordering'] = $order;
        $result['list.direction'] = $direction;
        $result['list.fullordering'] = $order . ' ' . $direction;
        $savedList['fullordering'] = $result['list.fullordering'];

        // Do not turn a legacy list-limit configuration into an incomplete
        // native list array: the core derives pagination from list[limit].
        if (!array_key_exists('limit', $savedList)) {
            $savedList['limit'] = (int) $app->getUserState('global.list.limit', 25);
        }

        $app->setUserState($context . '.list', $savedList);

        return $result;
    }

    /**
     * Normalize scalar form values without coercing nested request data.
     *
     * @param mixed $value Submitted or saved filter value.
     * @return string Trimmed filter value, or an empty string.
     */
    private static function scalar(mixed $value): string
    {
        return is_string($value) || is_int($value) ? trim((string) $value) : '';
    }
}
