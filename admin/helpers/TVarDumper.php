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

\defined('_JEXEC') or die;

if (!class_exists('TVarDumper', false)) {
    if (!class_exists(\Diddipoeler\Component\SportsManagement\Administrator\Legacy\Diagnostics\TVarDumper::class, false)) {
        require_once dirname(__DIR__) . '/src/Legacy/Diagnostics/TVarDumper.php';
    }
    class_alias(\Diddipoeler\Component\SportsManagement\Administrator\Legacy\Diagnostics\TVarDumper::class, 'TVarDumper');
}
