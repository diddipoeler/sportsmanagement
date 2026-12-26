<?php
/**
 * Legacy SportsManagement extended XML editor table compatibility class.
 *
 * This historical table does not map to a database table. It is retained only
 * for third-party callers which still request the legacy class name.
 *
 * @version    5.6.0
 * @package    Sportsmanagement
 * @subpackage tables
 * @file       smextxmleditor.php
 * @author     diddipoeler, stony, svdoldie und donclumsy (diddipoeler@gmx.de)
 * @copyright  Copyright: © 2013-2023 Fussball in Europa http://fussballineuropa.de/ All rights reserved.
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Administrator\Table;

\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Administrator\Legacy\LegacyAdministratorLibraryAliases;

// Preserve the historical JSMTable inheritance contract.
if (!class_exists('JSMTable', false)) {
    if (!class_exists(LegacyAdministratorLibraryAliases::class, false)) {
        require_once dirname(__DIR__) . '/Legacy/LegacyAdministratorLibraryAliases.php';
    }
    LegacyAdministratorLibraryAliases::registerTable();
}

/** Compatibility placeholder; not a database table. */
class SmextxmleditorCompatibilityTable extends \JSMTable
{
    /** Preserve the by-reference legacy signature without initialising a table. */
    public function __construct(&$db)
    {
        // Intentionally no-op: the XML editor has no database table.
    }
}
