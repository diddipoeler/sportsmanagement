<?php
/**
 * Localizable ordering selector for native Joomla administrator list forms.
 *
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Administrator\Field;

\defined('_JEXEC') or die;

use Joomla\CMS\Form\Field\ListField;

final class JsmorderingField extends ListField
{
    protected $type = 'Jsmordering';

    /**
     * Append a direction marker to each translated column label.
     * This keeps custom column names localized without raw language constants.
     */
    protected function getOptions(): array
    {
        $options = parent::getOptions();

        foreach ($options as $option) {
            $value = (string) $option->value;
            if (str_ends_with($value, ' ASC')) {
                $option->text .= ' ↑';
            } elseif (str_ends_with($value, ' DESC')) {
                $option->text .= ' ↓';
            }
        }

        return $options;
    }
}
