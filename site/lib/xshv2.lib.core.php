<?php

/**
 * XML SIS Handball v2
 *
 * @package       xmlsishandballv2 for Joomla 2.5
 * @version       2.5.0: xshv2.lib.core.php 2012-06-12
 * @author        Martin Maetz (webmaster@maetzokopter.at)
 * @copyright (C) 2012 Martin Maetz (http://www.maetzokopter.at)
 * @license       GNU/GPLv3 http://www.gnu.org/licenses/gpl-3.0.html
 **/

defined('_JEXEC') or die('Restricted access');


/**
 * Render the attribution footer for the legacy SIS Handball integration.
 *
 * Returns the existing HTML credit and external project link without performing
 * network requests or changing application state. The new browser tab cannot
 * access the originating Joomla page through window.opener.
 *
 * @return string HTML attribution footer.
 */
function xshv2Footer()
{

	$html = '<div class="clr"/></div><div style="text-align:center;"><span class="small">
		<a href="http://www.maetzokopter.at/cms/index.php?option=com_content&view=article&id=61&Itemid=47" target="_blank" rel="noopener noreferrer">XML SIS-Handball v2</a></span>
	</div>';

	return $html;
}




