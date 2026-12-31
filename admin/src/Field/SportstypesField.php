<?php
/**
 * Joomla 5/6 native sport type selector for edit forms.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Administrator\Field;

\defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;

/** Native sport type selector for edit forms without automatic submission. */
final class SportstypesField extends SportsManagementListField
{
    protected $type = 'sportstypes';

    protected $layout = 'joomla.form.field.list-fancy-select';

    /**
     * Load translated sport types for Joomla administrator selection.
     *
     * Queries the configured SportsManagement sports-type table in
     * alphabetical order, translates each label using Joomla's language
     * service and retains inherited select options for legacy forms.
     *
     * @return array<int,object> Sport type IDs and translated labels.
     */
    protected function getOptions(): array
    {
        $db = $this->getSportsManagementDatabase();
        $query = $db->createQuery()
            ->select([
                $db->quoteName('id', 'value'),
                $db->quoteName('name', 'text'),
            ])
            ->from($db->quoteName('#__sportsmanagement_sports_type'))
            ->order($db->quoteName('name'));
        $db->setQuery($query);

        $options = [];

        $rows = $db->loadObjectList();
        // The sport type names are keys of the administrator language file. Menu, module and
        // frontend forms do not load it on their own.
        if (class_exists(\Joomla\CMS\Factory::class) && \defined('JPATH_ADMINISTRATOR')) {
            $language = \Joomla\CMS\Factory::getApplication()->getLanguage();
            $language->load('com_sportsmanagement', JPATH_ADMINISTRATOR)
                || $language->load('com_sportsmanagement', JPATH_ADMINISTRATOR . '/components/com_sportsmanagement');
        }

        foreach (is_array($rows) ? $rows : [] as $item) {
            if (!is_object($item)
                || (!is_int($item->value ?? null) && !is_string($item->value ?? null))
                || !is_string($item->text ?? null)) {
                continue;
            }

            $options[] = (object) [
                'value' => (string) $item->value,
                'text' => Text::_((string) $item->text),
            ];
        }

        return array_merge(parent::getOptions(), $options);
    }
}
