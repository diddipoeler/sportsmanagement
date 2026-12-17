<?php
/**
 * Verify the editable project name remains wide without limiting stored text.
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
$source = file_get_contents(dirname(__DIR__, 2) . '/admin/tmpl/projects/default_data.php');
$start = strpos($source, 'name="new_project_name');
$end = strpos($source, '/>', $start);
$input = substr($source, $start, $end - $start);
if (!str_contains($input, 'size="50"')
    || !str_contains($input, 'min-width:calc(50ch + 1.5rem)')
    || str_contains($input, 'maxlength=')
    || !str_contains($input, 'htmlspecialchars')
    || !str_contains($input, 'checked=true')) {
    throw new RuntimeException('Project name field lost its width, unrestricted length or inline-edit behavior.');
}
echo "Project name display width passed.\n";
