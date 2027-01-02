<?php
/**
 * Project-team image link import and persisted owner regression.
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
declare(strict_types=1);

namespace Joomla\CMS\Component {
    final class ComponentHelper {
        /** Return the configured image size (KiB). */
        public static function getParams(string $extension): object {
            return new class {
                /** Return a deterministic test option. */
                public function get(string $name, mixed $default): mixed { return $name === 'image_max_size' ? 120 : $default; }
            };
        }
    }
}
namespace Joomla\CMS\Language {
    final class Text {
        /** Return a language key without Joomla bootstrapping. */
        public static function _(string $key): string { return $key; }
    }
}
namespace Joomla\CMS\HTML {
    final class HTMLHelper {
        /** Render named tab boundaries for the template regression. */
        public static function _(string $task, mixed ...$args): string {
            return match ($task) {
                'uitab.addTab' => '<section id="' . htmlspecialchars($args[1], ENT_QUOTES) . '">',
                'uitab.endTab' => '</section>',
                default => '',
            };
        }
    }
}
namespace Joomla\CMS\Router {
    final class Route {
        /** Return the form action without starting the router. */
        public static function _(string $url): string { return $url; }
    }
}
namespace Joomla\Database {
    interface DatabaseInterface {}
    final class ParameterType { public const INTEGER = 'int'; }
}
namespace Diddipoeler\Component\SportsManagement\Administrator\Helper {
    final class RemoteImageDownloadHelper {
        public static array $downloads = [];
        public static array $stored = [];
        /** Simulate the validated downloader without outbound network traffic. */
        public function downloadBytes(string $url, int $maxBytes): ?string {
            self::$downloads[] = [$url, $maxBytes];
            return str_starts_with($url, 'https://example.test/')
                ? base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+a0BsAAAAASUVORK5CYII=') : null;
        }
        /** Capture validated image destinations without writing any files. */
        public function storeNewImage(string $path, string $body): bool {
            self::$stored[] = $path;
            return true;
        }
    }
}
namespace Diddipoeler\Component\SportsManagement\Administrator\Table {
    final class ProjectteamTable {
        public int $project_id = 7;
        public int $team_id = 13;
        /** Accept the injected database connection. */
        public function __construct(mixed $db, bool $resolved) {}
        /** Resolve exactly one persisted project-team record. */
        public function load(int $id): bool { return $id === 41; }
    }
}
namespace Diddipoeler\Component\SportsManagement\Administrator\Model {
    class SportsManagementAdminModel {
        public object $app;
        public object $db;
        public ?string $error = null;
        public object $formFixture;
        /** Return the injected form in the model tests. */
        public function getForm($data = [], $loadData = true) { return $this->formFixture; }
        /** Return the test application. */
        protected function administratorApplication(): object { return $this->app; }
        /** Return the selected database. */
        protected function getDatabase(): object { return $this->db; }
        /** Capture a redacted model error. */
        public function setError(string $error): void { $this->error = $error; }
        /** Keep unrelated form values unchanged. */
        protected function prepareSportsManagementData(array $data): array { return $data; }
        /** Simulate an empty base post-save hook. */
        protected function afterSportsManagementSave(array $data, int $id, bool $isNew): void {}
    }
}
namespace {
    use Diddipoeler\Component\SportsManagement\Administrator\Helper\RemoteImageDownloadHelper as Downloader;
    use Diddipoeler\Component\SportsManagement\Administrator\Model\ProjectteamModel;
    define('_JEXEC', 1);
    define('JPATH_ROOT', '/testsite');
    $root = dirname(__DIR__, 2);
    require $root . '/admin/src/Model/ProjectteamModel.php';
    $xml = simplexml_load_file($root . '/admin/forms/projectteam.xml');
    $crestFields = $xml->xpath('//fieldset[@name="picturelogo"]/field[@name="link_logo_big"]');
    $photoFields = $xml->xpath('//fieldset[@name="picture"]/field[@name="link_teampicture_big"]');
    if (count($crestFields) !== 1 || count($photoFields) !== 1) {
        throw new RuntimeException('Project-team image URL fields are missing from the correct tabs.');
    }
    foreach (['type' => 'text', 'size' => '400', 'class' => 'inputbox'] as $name => $value) {
        if ((string) $crestFields[0][$name] !== $value || (string) $photoFields[0][$name] !== $value) {
            throw new RuntimeException('Project-team crest and photo URL field attributes differ.');
        }
    }
    foreach ([$crestFields[0], $photoFields[0]] as $field) {
        if (isset($field['showon']) || isset($field['hidden']) || isset($field['disabled']) || isset($field['readonly'])) {
            throw new RuntimeException('Project-team image link must remain visible and editable.');
        }
    }
    $model = new ProjectteamModel();

    // Reproduce an older installed form and a fieldset iterator that omits
    // the link. Verify the actual model and template, not just the XML file.
    $model->formFixture = new class {
        public array $registered = [];
        public bool $omitCrestFromIterator = false;
        /** Resolve one field in the current form definition. */
        public function getField(string $name): object|false {
            if ($name === 'link_logo_big' && !isset($this->registered[$name])) {
                return false;
            }
            return new class($name) {
                public string $type = 'text';
                public string $name;
                /** Construct a renderable form field with the Joomla control name. */
                public function __construct(public string $fieldname) {
                    $this->name = 'jform[' . $fieldname . ']';
                }
                /** Render the input for the tab placement assertion. */
                public function renderField(): string {
                    return '<input name="' . htmlspecialchars($this->name, ENT_QUOTES) . '">';
                }
            };
        }
        /** Capture fallback registration in the specified fieldset. */
        public function setField(SimpleXMLElement $field, ?string $group, bool $replace, string $fieldset): bool {
            $this->registered[(string) $field['name']] = [$field, $group, $replace, $fieldset];
            return true;
        }
        /** Accept the editor media folder settings. */
        public function setFieldAttribute(string $name, string $attribute, string $value): bool { return true; }
        /** Provide the fieldsets that the edit layout enumerates. */
        public function getFieldsets(): array {
            return array_map(static fn ($name) => (object) ['name' => $name, 'label' => $name], ['details', 'picturelogo', 'picture']);
        }
        /** Return tab fields with an optional simulated iterator omission. */
        public function getFieldset(string $name): array {
            return match ($name) {
                'picturelogo' => $this->omitCrestFromIterator
                    ? [$this->getField('logo_big')]
                    : [$this->getField('link_logo_big'), $this->getField('logo_big')],
                'picture' => [$this->getField('link_teampicture_big'), $this->getField('picture')],
                default => [],
            };
        }
        /** Render a field by its explicit Joomla form name. */
        public function renderField(string $name): string {
            $field = $this->getField($name);
            return $field ? $field->renderField() : '';
        }
    };
    $form = $model->getForm();
    $registered = $form->registered['link_logo_big'] ?? [];
    if (count($registered) !== 4 || $registered[1] !== null || $registered[2] !== false || $registered[3] !== 'picturelogo'
        || (string) $registered[0]['type'] !== 'text' || (string) $registered[0]['class'] !== 'inputbox'
        || (string) $registered[0]['size'] !== '400') {
        throw new RuntimeException('Missing crest URL field was not registered as a normal editable input.');
    }
    $form->registered['link_logo_big'][0]['label'] = 'existing-field';
    $model->getForm();
    if ((string) $form->registered['link_logo_big'][0]['label'] !== 'existing-field') {
        throw new RuntimeException('The model replaced an already registered crest input.');
    }

    $footerRoot = sys_get_temp_dir() . '/jsm-projectteam-' . bin2hex(random_bytes(8));
    $footerDir = $footerRoot . '/components/com_sportsmanagement/tmpl/footer';
    if (!mkdir($footerDir, 0700, true)) {
        throw new RuntimeException('Could not create isolated template fixture.');
    }
    file_put_contents($footerDir . '/default_footer.php', '<?php');
    define('JPATH_ADMINISTRATOR', $footerRoot);
    $view = new class($form) {
        public object $item;
        public int $season_id = 1;
        /** Supply form data used by the real project-team layout. */
        public function __construct(public object $form) { $this->item = (object) ['id' => 41, 'project_id' => 7]; }
        /** Supply no-op asset registration for rendering without Joomla. */
        public function getDocument(): object {
            return new class {
                /** Supply the editor asset manager fixture. */
                public function getWebAssetManager(): object {
                    return new class {
                        /** Accept the form validation script. */
                        public function useScript(string $name): void {}
                        /** Accept the component editor script registration. */
                        public function registerAndUseScript(mixed ...$args): void {}
                    };
                }
            };
        }
        /** Execute the real view template with this fixture as its context. */
        public function render(string $file): string {
            ob_start();
            try {
                require $file;
                return (string) ob_get_contents();
            } finally {
                ob_end_clean();
            }
        }
    };
    try {
        foreach ([false, true] as $omit) {
            $form->omitCrestFromIterator = $omit;
            $markup = $view->render($root . '/admin/tmpl/projectteam/edit.php');
            $dom = new DOMDocument();
            $dom->loadHTML($markup, LIBXML_NOERROR | LIBXML_NOWARNING);
            $xpath = new DOMXPath($dom);
            if ($xpath->query('//input[@name="jform[link_logo_big]"]')->length !== 1
                || $xpath->query('//section[@id="projectteam-picturelogo"]//input[@name="jform[link_logo_big]"]')->length !== 1
                || $xpath->query('//section[@id="projectteam-picture"]//input[@name="jform[link_teampicture_big]"]')->length !== 1) {
                throw new RuntimeException('The edit template did not render each URL exactly once in its own tab.');
            }
        }
    } finally {
        unlink($footerDir . '/default_footer.php');
        for ($dir = $footerDir; $dir !== dirname($footerRoot); $dir = dirname($dir)) {
            rmdir($dir);
        }
    }

    $model->app = new class {
        public bool $allowed = true;
        public array $messages = [];
        /** Return the fake administrator and its edit permission. */
        public function getIdentity(): object {
            $allowed = $this->allowed;
            return new class($allowed) {
                public int $id = 17;
                /** Set the permission for this identity. */
                public function __construct(private bool $allowed) {}
                /** Authorise only the component edit permission. */
                public function authorise(string $action, string $asset): bool {
                    return $this->allowed && $action === 'core.edit' && $asset === 'com_sportsmanagement';
                }
            };
        }
        /** Return an empty POST body to skip unrelated training actions. */
        public function getInput(): object {
            return (object) ['post' => new class {
                /** Return no unrelated training controls. */
                public function getArray(): array { return []; }
            }];
        }
        /** Capture generic import failure messages. */
        public function enqueueMessage(string $message, string $type): void { $this->messages[] = [$message, $type]; }
    };
    $model->db = new class implements \Joomla\Database\DatabaseInterface {
        public array $updates = [];
        public int $seasonTeam = 13;
        /** Emulate the scoped season-team lookup query. */
        public function createQuery(): object {
            return new class {
                /** Store the queried column. */
                public function select(string $column): self { return $this; }
                /** Store the queried table. */
                public function from(string $table): self { return $this; }
                /** Store the identity predicate. */
                public function where(string $condition): self { return $this; }
                /** Bind the validated project-team ID. */
                public function bind(string $key, mixed $value, mixed $type): self { return $this; }
            };
        }
        /** Return the input column name in the fake SQL driver. */
        public function quoteName(string $name): string { return $name; }
        /** Accept the scoped lookup. */
        public function setQuery(object $query, int $offset, int $limit): void {}
        /** Return the currently persisted membership. */
        public function loadResult(): int { return $this->seasonTeam; }
        /** Capture the exact row updated by the post-save hook. */
        public function updateObject(string $table, object $record, string $key): bool {
            $this->updates[] = [$table, $record, $key];
            return true;
        }
    };
    $prepare = new ReflectionMethod($model, 'prepareSportsManagementData');
    $after = new ReflectionMethod($model, 'afterSportsManagementSave');
    $base = ['id' => 41, 'project_id' => 7, 'team_id' => 13, 'picture' => 'previous.png'];
    $prepared = $prepare->invoke($model, $base + ['link_logo_big' => ' ', 'link_teampicture_big' => '']);
    $after->invoke($model, $prepared, 41, false);
    if ($prepared !== $base || Downloader::$downloads || $model->db->updates) {
        throw new RuntimeException('Empty link changed existing images.');
    }

    $valid = ['link_logo_big' => 'https://example.test/crest?id=1', 'link_teampicture_big' => 'https://example.test/photo'];
    foreach ([array_replace($base, ['team_id' => 99]), array_replace($base, ['project_id' => 99]),
        array_replace($base, ['id' => 42]), array_replace($base, ['id' => '41junk'])] as $bad) {
        $rejected = false;
        try { $prepare->invoke($model, $bad + $valid); } catch (RuntimeException) { $rejected = true; }
        if (!$rejected || Downloader::$downloads) { throw new RuntimeException('Forged owner triggered remote import.'); }
    }
    $model->app->allowed = false;
    $rejected = false;
    try { $prepare->invoke($model, $base + $valid); } catch (RuntimeException) { $rejected = true; }
    if (!$rejected || Downloader::$downloads) { throw new RuntimeException('Unauthorised user triggered remote import.'); }
    $model->app->allowed = true;

    $prepared = $prepare->invoke($model, $base + $valid);
    if (isset($prepared['link_logo_big']) || isset($prepared['link_teampicture_big'])
        || !preg_match('~^images/com_sportsmanagement/database/projectteams/projectteam-[0-9a-f]{24}\.png$~', $prepared['picture'])
        || strlen($prepared['picture']) > 128 || count(Downloader::$stored) !== 2
        || Downloader::$downloads !== [[$valid['link_logo_big'], 122880], [$valid['link_teampicture_big'], 122880]]
        || $model->db->updates) {
        throw new RuntimeException('Image imports did not use validated bounded unique destinations.');
    }
    $after->invoke($model, $prepared, 41, false);
    $updates = $model->db->updates;
    if (count($updates) !== 1 || $updates[0][0] !== '#__sportsmanagement_season_team_id'
        || $updates[0][1]->id !== 13 || $updates[0][2] !== 'id'
        || !preg_match('~^images/com_sportsmanagement/database/clubs/large/projectteam-[0-9a-f]{24}\.png$~', $updates[0][1]->logo_big)) {
        throw new RuntimeException('Crest was not stored on the matching season team.');
    }

    $rejected = false;
    try { $prepare->invoke($model, $base + ['link_logo_big' => 'http://127.0.0.1/crest.png']); }
    catch (RuntimeException) { $rejected = true; }
    if (!$rejected || count($model->db->updates) !== 1 || count($model->app->messages) !== 1) {
        throw new RuntimeException('Failed download did not preserve existing crest.');
    }
    $prepared = $prepare->invoke($model, $base + ['link_logo_big' => $valid['link_logo_big']]);
    $model->db->seasonTeam = 99;
    $rejected = false;
    try { $after->invoke($model, $prepared, 41, false); } catch (RuntimeException) { $rejected = true; }
    if (!$rejected || count($model->db->updates) !== 1) {
        throw new RuntimeException('Changed season membership received the imported crest.');
    }
    echo "Project-team URL import, owner binding and image failure regression passed.\n";
}
