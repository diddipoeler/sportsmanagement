<?php
/**
 * Isolated Joomla MVC application seam for frontend controller and report tests.
 *
 * The production SiteModelFactory is loaded; only the Joomla component and
 * the particular related model are substituted by the calling test.
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
declare(strict_types=1);

namespace Joomla\CMS\Application {
    interface CMSApplicationInterface {
        public function isClient($name): bool;
        public function bootComponent($name): object;
    }
}

namespace Joomla\CMS\MVC\Factory {
    interface MVCFactoryServiceInterface {
        public function getMVCFactory(): object;
    }
}

namespace Diddipoeler\Component\SportsManagement\Site\Model {
    abstract class SportsManagementModel {
        abstract public function setDatabaseSelector(int $selector): void;
    }
}

namespace SportsManagement\Tests {
    final class SiteFactoryFixture {
        public static array $calls = [];
    }

    trait SiteFactoryApplicationTrait {
        /** Identify this fixture as a site application. */
        public function isClient($name): bool { return $name === 'site'; }

        /** Supply the installed component's isolated model factory. */
        public function bootComponent($name): object {
            if ($name !== 'com_sportsmanagement') {
                throw new \RuntimeException('Unexpected site component.');
            }
            return new class implements \Joomla\CMS\MVC\Factory\MVCFactoryServiceInterface {
                /** Provide only the related models declared by the calling regression. */
                public function getMVCFactory(): object {
                    return new class {
                        /** Verify request-independent construction and create the expected fixture. */
                        public function createModel($name, $client, array $config): object {
                            if (!in_array($name, ['ResultsAccess', 'Player'], true)
                                || $client !== 'Site' || $config !== ['ignore_request' => true]) {
                                throw new \RuntimeException('Unexpected frontend model creation.');
                            }
                            SiteFactoryFixture::$calls[] = [$name, $client, $config];
                            $class = 'Diddipoeler\\Component\\SportsManagement\\Site\\Model\\' . $name . 'Model';
                            return new $class();
                        }
                    };
                }
            };
        }
    }

    final class SiteFactoryApplication implements \Joomla\CMS\Application\CMSApplicationInterface {
        use SiteFactoryApplicationTrait;

        /** Return the authenticated fixture identity used in AJAX tests. */
        public function getIdentity(): object { return (object) ['id' => 28]; }
    }
}

