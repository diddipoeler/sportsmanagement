<?php
/**
 * Shared isolated Joomla core action-log MVC factory fixture.
 *
 * @version    5.6.0
 * @author     diddipoeler, SportsManagement contributors
 * @copyright  Copyright (C) SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Joomla\CMS\MVC\Factory {
    interface MVCFactoryServiceInterface {
        /** Expose the Joomla core component MVC factory to the helper. */
        public function getMVCFactory(): object;
    }

    final class ActionlogFactoryFixture implements MVCFactoryServiceInterface {
        /** Return the core component MVC factory for this isolated test. */
        public function getMVCFactory(): object { return $this; }

        /**
         * Validate the actual MVC factory request before creating the test model.
         * @param string $name Expected native model name.
         * @param string $prefix Expected administrator namespace.
         * @param array $config Model options.
         * @return object Test action-log model.
         */
        public function createModel($name, $prefix, array $config): object {
            if ([$name, $prefix, $config] !== ['Actionlog', 'Administrator', ['ignore_request' => true]]) {
                throw new \RuntimeException('Unexpected core action-log MVC factory request.');
            }
            return new \Joomla\Component\Actionlogs\Administrator\Model\ActionlogModel();
        }
    }
}

namespace Joomla\CMS\Application {
    interface CMSApplicationInterface {
        /** Boot the named Joomla component for native model creation. */
        public function bootComponent($name): object;
    }

    final class AdministratorApplication implements CMSApplicationInterface {
        /** Ensure the shared administrator resolver recognises the client. */
        public function isClient($name): bool { return $name === 'administrator'; }

        /** Expose only the Joomla core action-log component to these tests. */
        public function bootComponent($name): object {
            if ($name !== 'com_actionlogs') {
                throw new \RuntimeException('Wrong component for Joomla core action logs.');
            }

            return new \Joomla\CMS\MVC\Factory\ActionlogFactoryFixture();
        }
    }
}

namespace Joomla\CMS {
    final class Factory {
        /** Supply the backend application through Joomla's container fixture. */
        public static function getContainer(): object {
            return new class {
                /** Resolve only the expected Joomla backend application service. */
                public function get($name): object {
                    if ($name !== \Joomla\CMS\Application\AdministratorApplication::class) {
                        throw new \RuntimeException('Unexpected action-log container service.');
                    }
                    return new \Joomla\CMS\Application\AdministratorApplication();
                }
            };
        }
    }
}
