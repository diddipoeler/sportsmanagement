<?php
/**
 * Native Joomla 5/6 age-groups list model.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Administrator\Model;

\defined('_JEXEC') or die;

use Joomla\CMS\MVC\Factory\MVCFactoryInterface;
use Joomla\Database\ParameterType;

/**
 * Native Joomla 5/6 list model for age groups.
 */
class AgegroupsModel extends SportsManagementListModel
{
    /**
     * Configure the list model's allowed sort and filter fields.
     * Registers the age-group database columns and their aliases before
     * initialising Joomla's namespaced list model with MVCFactory.
     * @param array $config Joomla list-model configuration.
     * @param MVCFactoryInterface|null $factory Optional Joomla MVC factory.
     */
    public function __construct($config = [], ?MVCFactoryInterface $factory = null)
    {
        $config['filter_fields'] = $config['filter_fields'] ?? [
            'obj.name', 'name',
            'obj.alias', 'alias',
            'obj.age_from', 'age_from',
            'obj.age_to', 'age_to',
            'obj.deadline_day', 'deadline_day',
            'obj.country', 'country',
            'obj.sportstype_id', 'sportstype_id',
            'sportstype',
            'obj.id', 'id',
            'obj.ordering', 'ordering',
            'obj.published', 'published', 'state',
            'search', 'sports_type', 'search_nation',
            'obj.modified', 'modified',
        ];

        parent::__construct($config, $factory);
    }

    /**
     * Restore administrator filter and ordering state for age groups.
     * Reads search, publication, sport and country filters from the Joomla
     * application and restricts ordering to registered sortable fields.
     * @param string $ordering Default database ordering column.
     * @param string $direction Default sort direction.
     * @return void
     */
    protected function populateState($ordering = 'obj.name', $direction = 'ASC')
    {
        parent::populateState($ordering, $direction);

        $app = $this->administratorApplication();
        $input = $app->getInput();
        $native = $input->get('filter', [], 'array');
        $native = is_array($native) ? $native : [];
        $saved = $app->getUserState($this->context . '.filter', []);
        $saved = is_array($saved) ? $saved : [];
        $legacyChanged = false;

        foreach (['search', 'state', 'sports_type', 'search_nation'] as $filter) {
            $legacy = 'filter_' . $filter;

            if (array_key_exists($filter, $native)) {
                $raw = $native[$filter];
            } elseif ($input->exists($legacy)) {
                $raw = $input->get($legacy, '', 'raw');
                $legacyChanged = $legacyChanged || ($saved[$filter] ?? '') !== $raw;
            } else {
                $raw = $saved[$filter] ?? '';
            }

            $value = is_string($raw) || is_int($raw) ? trim((string) $raw) : '';
            $this->setState('filter.' . $filter, $value);
            $saved[$filter] = $value;
        }

        $app->setUserState($this->context . '.filter', $saved);

        if ($legacyChanged) {
            $this->setState('list.start', 0);
            $app->setUserState($this->context . '.list.start', 0);
        }

        // Native search tools submit list[fullordering]. Accept the historical
        // sort fields only when the native ordering was not submitted.
        $list = $input->get('list', [], 'array');

        if (!is_array($list) || !array_key_exists('fullordering', $list)) {
            if ($input->exists('filter_order') || $input->exists('filter_order_Dir')) {
                $order = $input->get('filter_order', $this->getState('list.ordering', 'obj.name'), 'cmd');
                $dir = strtoupper($input->get('filter_order_Dir', $this->getState('list.direction', 'ASC'), 'cmd'));
                $order = in_array($order, $this->filter_fields, true) ? $order : 'obj.name';
                $dir = $dir === 'DESC' ? 'DESC' : 'ASC';
                $this->setState('list.ordering', $order);
                $this->setState('list.direction', $dir);
                $savedList = $app->getUserState($this->context . '.list', []);
                $savedList = is_array($savedList) ? $savedList : [];
                $savedList['fullordering'] = $order . ' ' . $dir;
                $app->setUserState($this->context . '.list', $savedList);
            }
        }
    }

    /**
     * Include all filters in Joomla's list/query cache identity.
     */
    protected function getStoreId($id = '')
    {
        foreach (['search', 'state', 'sports_type', 'search_nation'] as $filter) {
            $id .= ':' . serialize($this->getState('filter.' . $filter, ''));
        }

        return parent::getStoreId($id);
    }

    /**
     * Build the Joomla database query for the age-group list.
     * Joins sport and editor names, applies bound search/filter values and
     * uses an explicit allowlist for user-selected ordering columns.
     * @return \Joomla\Database\DatabaseQuery Query for the filtered list.
     */
    protected function getListQuery()
    {
        $db = $this->getDatabase();
        $query = $db->createQuery();

        $query
            ->select([
                $db->quoteName('obj.id'),
                $db->quoteName('obj.name'),
                $db->quoteName('obj.alias'),
                $db->quoteName('obj.age_from'),
                $db->quoteName('obj.age_to'),
                $db->quoteName('obj.deadline_day'),
                $db->quoteName('obj.country'),
                $db->quoteName('obj.sportstype_id'),
                $db->quoteName('obj.picture'),
                $db->quoteName('obj.ordering'),
                $db->quoteName('obj.published'),
                $db->quoteName('obj.modified'),
                $db->quoteName('obj.modified_by'),
                $db->quoteName('obj.checked_out'),
                $db->quoteName('obj.checked_out_time'),
                $db->quoteName('obj.extended'),
                $db->quoteName('st.name', 'sportstype'),
                $db->quoteName('uc.name', 'editor'),
            ])
            ->from($db->quoteName('#__sportsmanagement_agegroup', 'obj'))
            ->join('LEFT', $db->quoteName('#__sportsmanagement_sports_type', 'st') . ' ON ' . $db->quoteName('st.id') . ' = ' . $db->quoteName('obj.sportstype_id'))
            ->join('LEFT', $db->quoteName('#__users', 'uc') . ' ON ' . $db->quoteName('uc.id') . ' = ' . $db->quoteName('obj.checked_out'));

        $rawSearch = $this->getState('filter.search', '');
        $search = is_string($rawSearch) || is_int($rawSearch) ? trim((string) $rawSearch) : '';

        if ($search !== '') {
            $token = '%' . strtr($search, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
            $query->where('LOWER(' . $db->quoteName('obj.name') . ') LIKE LOWER(:ageGroupSearch) ESCAPE \'!\'')
                ->bind(':ageGroupSearch', $token, ParameterType::STRING);
        }

        $country = (string) $this->getState('filter.search_nation');

        if ($country !== '' && $country !== '0') {
            $query->where($db->quoteName('obj.country') . ' = :ageGroupCountry')
                ->bind(':ageGroupCountry', $country, ParameterType::STRING);
        }

        $sportsType = (int) $this->getState('filter.sports_type');

        if ($sportsType > 0) {
            $query->where($db->quoteName('obj.sportstype_id') . ' = :ageGroupSportsType')
                ->bind(':ageGroupSportsType', $sportsType, ParameterType::INTEGER);
        }

        $state = $this->getState('filter.state');

        if ($state !== '' && is_numeric($state)) {
            $publishedState = (int) $state;
            $query->where($db->quoteName('obj.published') . ' = :ageGroupPublished')
                ->bind(':ageGroupPublished', $publishedState, ParameterType::INTEGER);
        }

        $ordering = (string) $this->getState('list.ordering', 'obj.name');
        $direction = strtoupper((string) $this->getState('list.direction', 'ASC')) === 'DESC' ? 'DESC' : 'ASC';
        $orderMap = [
            'obj.name' => $db->quoteName('obj.name'),
            'name' => $db->quoteName('obj.name'),
            'obj.alias' => $db->quoteName('obj.alias'),
            'alias' => $db->quoteName('obj.alias'),
            'obj.age_from' => $db->quoteName('obj.age_from'),
            'age_from' => $db->quoteName('obj.age_from'),
            'obj.age_to' => $db->quoteName('obj.age_to'),
            'age_to' => $db->quoteName('obj.age_to'),
            'obj.deadline_day' => $db->quoteName('obj.deadline_day'),
            'deadline_day' => $db->quoteName('obj.deadline_day'),
            'obj.country' => $db->quoteName('obj.country'),
            'country' => $db->quoteName('obj.country'),
            'obj.sportstype_id' => $db->quoteName('obj.sportstype_id'),
            'sportstype_id' => $db->quoteName('obj.sportstype_id'),
            'sportstype' => $db->quoteName('st.name'),
            'obj.id' => $db->quoteName('obj.id'),
            'id' => $db->quoteName('obj.id'),
            'obj.ordering' => $db->quoteName('obj.ordering'),
            'ordering' => $db->quoteName('obj.ordering'),
            'obj.published' => $db->quoteName('obj.published'),
            'published' => $db->quoteName('obj.published'),
            'obj.modified' => $db->quoteName('obj.modified'),
            'modified' => $db->quoteName('obj.modified'),
        ];

        $query->order(($orderMap[$ordering] ?? $orderMap['obj.name']) . ' ' . $direction);

        return $query;
    }

    /**
     * Load age groups formatted as Joomla selector option objects.
     * Optionally filters by country and includes either age ranges and
     * cutoff dates or the country code in the visible option label.
     * @param string $country Optional country filter.
     * @param bool $infoText Whether to include age limits in option labels.
     * @return array<int,object> Database-backed option records.
     */
    public function getAgeGroups(string $country = '', bool $infoText = false): array
    {
        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select($db->quoteName('a.id', 'value'))
            ->from($db->quoteName('#__sportsmanagement_agegroup', 'a'))
            ->order($db->quoteName('a.name') . ' ASC');

        if ($infoText) {
            $query->select(
                "CONCAT(" . $db->quoteName('a.name') . ", ' von: ', " . $db->quoteName('a.age_from') . ", ' bis: ', " . $db->quoteName('a.age_to') . ", ' Stichtag: ', " . $db->quoteName('a.deadline_day') . ") AS " . $db->quoteName('text')
            );
        } else {
            $query->select(
                "CONCAT(" . $db->quoteName('a.name') . ", ' (', " . $db->quoteName('a.country') . ", ')') AS " . $db->quoteName('text')
            );
        }

        if ($country !== '') {
            $query->where($db->quoteName('a.country') . ' = :ageGroupOptionCountry')
                ->bind(':ageGroupOptionCountry', $country, ParameterType::STRING);
        }

        $db->setQuery($query);

        return $db->loadObjectList();
    }
}
