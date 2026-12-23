<?php
/**
 * Common input and application fixtures for isolated frontend editor guards.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
declare(strict_types=1);

namespace Joomla\CMS\Application {
    interface CMSApplicationInterface {}
}
namespace SportsManagement\Tests {
    /** Joomla input fixture retaining method, POST data and raw request mode. */
    final class EditorInput {
        public string $method = 'POST';
        public array $fields = [];
        public object $post;

        /**
         * Initialise the separate POST input and preserve its raw fields.
         */
        public function __construct()
        {
            $this->post = new class($this) {
                public function __construct(private EditorInput $input) {}
                public function getArray(): array { return $this->input->fields; }
            };
        }

        /** Return the actual simulated HTTP request method. */
        public function getMethod(): string { return $this->method; }

        /**
         * Return an unfiltered request value; reject a lossy input access.
         * @param string $key Requested field.
         * @param mixed $default Fallback value.
         * @param string $filter Expected raw filter.
         * @return mixed Input value.
         */
        public function get(string $key, mixed $default, string $filter): mixed
        {
            if ($filter !== 'raw') {
                throw new \LogicException('Expected raw editor context.');
            }
            return $this->fields[$key] ?? $default;
        }
    }

    /** Active Joomla application facade for isolated editor guard tests. */
    final class EditorApplication implements \Joomla\CMS\Application\CMSApplicationInterface {
        public EditorInput $input;

        /**
         * Initialise with an optional identity and independent input.
         * @param object|null $identity Fake Joomla user.
         */
        public function __construct(public ?object $identity = null)
        {
            $this->input = new EditorInput();
        }

        /** Return the simulated active identity. */
        public function getIdentity(): ?object { return $this->identity; }

        /** Return the simulated Joomla input. */
        public function getInput(): EditorInput { return $this->input; }
    }
}
namespace {
    require_once dirname(__DIR__, 3) . '/site/src/Service/SiteModelFactory.php';
    require_once dirname(__DIR__, 3) . '/site/src/Service/FrontendEntityEditContext.php';
}
