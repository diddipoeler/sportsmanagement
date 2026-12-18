<?php
/**
 * TVarDumper class file bundled as a legacy SportsManagement admin helper.
 *
 * @version   4.24.00
 * @author    Qiang Xue <qiang.xue@gmail.com>
 * @copyright Copyright information is provided by the PRADO project source history.
 * @link      https://github.com/pradosoft/prado
 * @license   https://github.com/pradosoft/prado/blob/master/LICENSE
 * @package   Prado\Util
 * @license   GNU General Public License version 2 or later; see LICENSE.txt
 */

/**
 * TVarDumper class.
 *
 * TVarDumper is intended to replace the buggy PHP function .
 * It can correctly identify the recursively referenced objects in a complex
 * object structure. It also has a recursive depth control to avoid indefinite
 * recursive display of some peculiar variables.
 *
 * TVarDumper can be used as follows,
 * <code>
 *   echo TVarDumper::dump($var);
 * </code>
 *
 * @author  Qiang Xue <qiang.xue@gmail.com>
 * @package Prado\Util
 * @since   3.0
 */

namespace Diddipoeler\Component\SportsManagement\Administrator\Legacy\Diagnostics;

\defined('_JEXEC') or die;

class TVarDumper
{
	private static $_objects;

	private static $_output;

	private static $_depth;

	/**
	 * Converts a variable into a string representation.
	 * This method achieves the similar functionality as
	 * but is more robust when handling complex objects such as PRADO controls.
	 *
	 * @param   mixed  $var        variable to be dumped
	 * @param   int    $depth      maximum depth that the dumper should go into the variable. Defaults to 10.
	 * @param   bool   $highlight  wether to highlight th resulting string
	 *
	 * @return string the string representation of the variable
	 */
	public static function dump($var, $depth = 10, $highlight = false)
	{
		self::$_output  = '';
		self::$_objects = array();
		self::$_depth   = $depth;
		self::dumpInternal($var, 0);

		if ($highlight)
		{
			$result = highlight_string("<?php\n" . self::$_output, true);

			return preg_replace('/&lt;\\?php<br \\/>/', '', $result, 1);
		}
		else
		{
			return self::$_output;
		}
	}

	/**
	 * Recursively append a readable representation of a nested PHP value.
	 *
	 * Formats primitive values, array keys and object properties, tracks
	 * previously seen object references to prevent recursive object loops,
	 * and truncates nested structures at the configured maximum depth.
	 * The accumulated output is stored in the dumper's static buffer.
	 *
	 * @param mixed $var Current value or collection being rendered.
	 * @param int $level Current recursion depth, starting at zero.
	 * @return void Appends the formatted representation to the output buffer.
	 */
	private static function dumpInternal($var, $level)
	{
		switch (gettype($var))
		{
			case 'boolean':
				self::$_output .= $var ? 'true' : 'false';
				break;
			case 'integer':
				self::$_output .= "$var";
				break;
			case 'double':
				self::$_output .= "$var";
				break;
			case 'string':
				self::$_output .= "'$var'";
				break;
			case 'resource':
				self::$_output .= '{resource}';
				break;
			case 'NULL':
				self::$_output .= "null";
				break;
			case 'unknown type':
				self::$_output .= '{unknown}';
				break;
			case 'array':
				if (self::$_depth <= $level)
				{
					self::$_output .= 'array(...)';
				}
				elseif (empty($var))
				{
					self::$_output .= 'array()';
				}
				else
				{
					$keys          = array_keys($var);
					$spaces        = str_repeat(' ', $level * 4);
					self::$_output .= "array\n" . $spaces . '(';

					foreach ($keys as $key)
					{
						self::$_output .= "\n" . $spaces . "    [$key] => ";
						self::$_output .= self::dumpInternal($var[$key], $level + 1);
					}

					self::$_output .= "\n" . $spaces . ')';
				}
				break;
			case 'object':
				if (($id = array_search($var, self::$_objects, true)) !== false)
				{
					self::$_output .= get_class($var) . '#' . ($id + 1) . '(...)';
				}
				elseif (self::$_depth <= $level)
				{
					self::$_output .= get_class($var) . '(...)';
				}
				else
				{
					$id            = array_push(self::$_objects, $var);
					$className     = get_class($var);
					$members       = (array) $var;
					$keys          = array_keys($members);
					$spaces        = str_repeat(' ', $level * 4);
					self::$_output .= "$className#$id\n" . $spaces . '(';

					foreach ($keys as $key)
					{
						$keyDisplay    = strtr(trim($key), array("\0" => ':'));
						self::$_output .= "\n" . $spaces . "    [$keyDisplay] => ";
						self::$_output .= self::dumpInternal($members[$key], $level + 1);
					}

					self::$_output .= "\n" . $spaces . ')';
				}
				break;
		}
	}
}
