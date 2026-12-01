<?php
/**
 * Native XML record serializer for SportsManagement project exports.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Administrator\Service;

\defined('_JEXEC') or die;

/**
 * Serialize historical JLG records independently of Joomla MVC and HTTP.
 */
final class XmlExportSerializer
{
	/**
	 * Encode scalar record fields using XML-safe names, escaped attributes
	 * and CDATA sections; omit unsupported nested values.
	 * @param mixed $data Export record collection, or an empty result.
	 * @return string Serialized XML record fragments.
	 */
	public static function serialize(mixed $data): string
	{
		if (!is_array($data) || $data === [])
		{
			return '';
		}

		$object = htmlspecialchars(self::stripInvalidXml($data[0]['object'] ?? ''), ENT_QUOTES | ENT_XML1, 'UTF-8');
		$output = '';

		foreach ($data as $row)
		{
			$output .= "<record object=\"" . $object . "\">\n";

			foreach ($row as $key => $value)
			{
				if ($value === null || !is_scalar($value) || $key === 'object'
					|| preg_match('/^[A-Za-z][A-Za-z0-9_.-]*$/D', (string) $key) !== 1)
				{
					continue;
				}

				$text = str_replace(']]>', ']]]]><![CDATA[>', self::stripInvalidXml(trim((string) $value)));
				$output .= "  <$key><![CDATA[" . $text . "]]></$key>\n";
			}

			$output .= "</record>\n";
		}

		return $output;
	}

	/**
	 * Preserve valid UTF-8 XML 1.0 characters and replace forbidden code points.
	 *
	 * @access private
	 *
	 * @param   mixed  $value
	 *
	 * @return string
	 */
	private static function stripInvalidXml(mixed $value): string
	{
		if (!is_scalar($value))
		{
			return '';
		}

		$value = (string) $value;
		if (!mb_check_encoding($value, 'UTF-8'))
		{
			$value = mb_scrub($value, 'UTF-8');
		}

		return preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', ' ', $value) ?? '';
	}

}
