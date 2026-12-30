<?php
/**
 * Verify shared Joomla 5/6 icon assets and back-button rendering.
 *
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
declare(strict_types=1);

namespace Joomla\CMS\Document {
    class Document {}
    final class HtmlDocument extends Document {
        public array $styles = [];
        public array $scripts = [];
        public int $registrations = 0;
        public function getWebAssetManager(): self { return $this; }
        public function useStyle(string $name): self {
            $this->styles[$name] = true;
            return $this;
        }
        public function assetExists(string $type, string $name): bool { return isset($this->scripts[$name]); }
        public function registerScript(string $name, string $path, array $options, array $attributes): self {
            $this->registrations++;
            $this->scripts[$name] = $path;
            return $this;
        }
        public function useScript(string $name): self { return $this; }
        public function registerAndUseScript(string $name, string $path, array $options, array $attributes): self {
            if (!$this->assetExists('script', $name)) {
                $this->registerScript($name, $path, $options, $attributes);
            }
            return $this->useScript($name);
        }
    }
}

namespace Joomla\CMS\MVC\View {
    class HtmlView {
        private \Joomla\CMS\Document\Document $document;
        public function setDocument(\Joomla\CMS\Document\Document $document): void { $this->document = $document; }
        public function getDocument(): \Joomla\CMS\Document\Document { return $this->document; }
    }
}

namespace Joomla\CMS\Uri {
    final class Uri {
        public static function root(bool $pathOnly = false): string { return $pathOnly ? '/joomla' : 'https://example.test/joomla/'; }
    }
}

namespace Joomla\CMS\Language {
    final class Text {
        public static function _(string $key): string { return $key . ' & <back>'; }
    }
}

namespace {
    define('_JEXEC', 1);
    $root = dirname(__DIR__, 2);
    require $root . '/site/src/Helper/IconHelper.php';
    require $root . '/site/src/View/SportsManagementHtmlView.php';

    $view = new class extends \Diddipoeler\Component\SportsManagement\Site\View\SportsManagementHtmlView {
        public array $overallconfig = ['show_back_button' => '1'];
        public string $divclassrow = 'row';
        public function __construct() {}
        public function render(string $path): string {
            ob_start();
            try {
                include $path;
                return (string) ob_get_clean();
            } catch (\Throwable $error) {
                ob_end_clean();
                throw $error;
            }
        }
    };
    $raw = new \Joomla\CMS\Document\Document();
    $view->setDocument($raw);
    if ($view->getDocument() !== $raw) {
        throw new \RuntimeException('Non-HTML document lost during injection.');
    }

    $document = new \Joomla\CMS\Document\HtmlDocument();
    $view->setDocument($document);
    $view->setDocument($document);
    if (!isset($document->styles['fontawesome']) || $document->registrations !== 1) {
        throw new \RuntimeException('Shared icon stylesheet or deduplicated script missing.');
    }
    $path = $root . '/site/tmpl/globalviews/default_backbutton.php';
    $html = $view->render($path);
    if (!str_contains($html, 'fa-arrow-left') || !str_contains($html, 'data-jsm-back-button')
        || !str_contains($html, '&amp; &lt;back&gt;') || str_contains($html, '<back>')
        || !isset($document->scripts['com_sportsmanagement.site.backbutton'])) {
        throw new \RuntimeException('Back button lost its icon, escaped label or script.');
    }
    $view->overallconfig['show_back_button'] = '0';
    if (trim($view->render($path)) !== '') {
        throw new \RuntimeException('Disabled back button should not render.');
    }
    echo "Shared HTML document assets and back button passed.\n";
}
