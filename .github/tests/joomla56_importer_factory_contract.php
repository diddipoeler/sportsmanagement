<?php
/**
 * Verify import model constructors refer to Joomla's actual MVC factory interface.
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
declare(strict_types=1);

namespace Joomla\CMS\MVC\Factory {
    interface MVCFactoryInterface {}
}

namespace Joomla\CMS\MVC\Model {
    // Constructor signatures are validated without performing external imports.
    class BaseDatabaseModel {}
}

namespace {
    use Joomla\CMS\MVC\Factory\MVCFactoryInterface;

    define('_JEXEC', 1);
    $root = dirname(__DIR__, 2);
    foreach (['JlextdbbimportModel', 'JlextdfbnetplayerimportModel', 'JlextlmoimportsModel',
              'JlextsisimportModel', 'JlextprofleagimportModel'] as $name) {
        require_once $root . '/admin/src/Model/' . $name . '.php';
        $class = 'Diddipoeler\\Component\\SportsManagement\\Administrator\\Model\\' . $name;
        $type = (new ReflectionClass($class))->getConstructor()->getParameters()[1]->getType();
        if (!$type instanceof ReflectionNamedType || $type->getName() !== MVCFactoryInterface::class
            || !$type->allowsNull()) {
            throw new RuntimeException($name . ' does not accept a Joomla MVCFactoryInterface.');
        }
    }
    echo "Five importer MVC factory contracts verified.\n";
}
