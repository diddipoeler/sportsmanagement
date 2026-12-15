<?php
/**
 * Joomla 5/6 MVC factory with controlled legacy compatibility fallbacks.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Administrator\Service;

\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Administrator\Helper\LegacyModelDatabaseHelper;
use Diddipoeler\Component\SportsManagement\Administrator\Model\SportsManagementAdminModel;
use Diddipoeler\Component\SportsManagement\Administrator\Model\ImagehandlerModel;
use Diddipoeler\Component\SportsManagement\Administrator\Model\JlxmlimportModel;
use Diddipoeler\Component\SportsManagement\Administrator\Model\JlxmlimportsModel;
use Diddipoeler\Component\SportsManagement\Administrator\Model\SportsManagementListModel as AdministratorListModel;
use Diddipoeler\Component\SportsManagement\Site\Model\SportsManagementModel as SiteModel;
use Diddipoeler\Component\SportsManagement\Site\Model\SportsManagementListModel as SiteListModel;
use Diddipoeler\Component\SportsManagement\Administrator\Legacy\LegacyBootstrap as AdministratorLegacyBootstrap;
use Diddipoeler\Component\SportsManagement\Site\Legacy\LegacyBootstrap as SiteLegacyBootstrap;
use Diddipoeler\Component\SportsManagement\Site\Service\SportsManagementDatabaseResolver;
use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\MVC\Factory\MVCFactory;
use Joomla\Database\DatabaseAwareInterface;
use Joomla\Database\DatabaseInterface;
use Joomla\Input\Input;

final class SportsManagementMVCFactory extends MVCFactory
{
    /**
     * Create a Joomla controller, falling back to the packaged legacy bridge.
     *
     * Normalises the client namespace and tries the native controller first.
     * If unavailable, it boots the corresponding legacy controller, registers
     * the namespaced class alias and retries Joomla's regular MVC creation.
     *
     * @param string $name Requested controller name.
     * @param string $prefix Site or administrator MVC prefix.
     * @param array $config Controller configuration passed through to Joomla.
     * @param CMSApplicationInterface $app Active Joomla application.
     * @param Input $input Joomla request input.
     * @return mixed Native or compatibility controller; null if unavailable.
     */
    public function createController(
        $name,
        $prefix,
        array $config,
        CMSApplicationInterface $app,
        Input $input
    ) {
        $prefix = $this->normalisePrefix((string) $prefix);
        // Preserve the historical match AJAX task prefix without loading
        // the global legacy controller or its bootstrap. Joomla still
        // performs normal controller construction and task dispatch.
        if ($prefix === 'Administrator' && strtolower((string) $name) === 'ajaxcalls') {
            $name = 'Matches';
        }

        $controller = parent::createController($name, $prefix, $config, $app, $input);

        if ($controller !== null) {
            return $controller;
        }

        if (!$this->loadLegacyController((string) $name, $prefix)) {
            return null;
        }

        return parent::createController($name, $prefix, $config, $app, $input);
    }

    /**
     * Resolve a native or bridged SportsManagement model for Joomla 5/6.
     *
     * Removes obsolete constructor-level dbo configuration, loads compatible
     * legacy models only when necessary, then restores the selected component
     * database via DatabaseAwareInterface when supported.
     *
     * @param string $name Requested model identifier.
     * @param string $prefix Client-specific model namespace prefix.
     * @param array $config Model creation options.
     * @return mixed Joomla model object or null when no implementation exists.
     */
    public function createModel($name, $prefix = '', array $config = [])
    {
        $prefix = $this->normalisePrefix((string) $prefix);

        // Joomla 6 no longer supports injecting the database through the model constructor.
        // SportsManagement restores the resolved database through setDatabase() below.
        unset($config['dbo']);

        $model = parent::createModel($name, $prefix, $config);

        if ($model === null && $this->loadLegacyModel((string) $name, $prefix)) {
            $model = parent::createModel($name, $prefix, $config);
        }

        $this->restoreSportsManagementDatabase($model, $prefix);

        return $model;
    }

    /**
     * Instantiate a native view while supporting legacy administrator layouts.
     *
     * Chooses a validated default HTML type, configures a legacy template
     * directory if the new template has not been ported, then tries Joomla's
     * native view factory. Missing views may be loaded through their legacy
     * compatibility aliases and retried with the historical template path.
     *
     * @param string $name Requested MVC view.
     * @param string $prefix Site or administrator prefix.
     * @param string $type Output format, defaulting to HTML.
     * @param array $config Joomla view configuration.
     * @return mixed Native or bridged view; null if unavailable.
     */
    public function createView($name, $prefix = '', $type = '', array $config = [])
    {
        $prefix = $this->normalisePrefix((string) $prefix);
        $type = trim((string) $type);
        $type = $type !== '' ? $type : 'html';
        $this->bridgeAdministratorTemplatePath((string) $name, $prefix, $type, $config);
        $view = parent::createView($name, $prefix, $type, $config);

        if ($view !== null) {
            return $view;
        }

        $legacyBasePath = $this->loadLegacyView((string) $name, $prefix, $type);

        if ($legacyBasePath === null) {
            return null;
        }

        $viewName = strtolower((string) $name);
        $legacyTemplatePath = $legacyBasePath . '/views/' . $viewName . '/tmpl';
        $nativeTemplatePath = $legacyBasePath . '/tmpl/' . $viewName;

        // Only switch complete, explicitly migrated frontend layout sets.
        // Keep legacy class resolution and all other clients/formats unchanged.
        if ($prefix === 'Site' && strtolower($type) === 'html'
            && $legacyBasePath === JPATH_SITE . '/components/com_sportsmanagement'
            && in_array($viewName, ['matchreport', 'rankingmatrix', 'rankingplayerbillard'], true)
            && is_file($nativeTemplatePath . '/default.php')) {
            $config['template_path'] = $nativeTemplatePath;
        } else {
            $config['template_path'] = $legacyTemplatePath;
        }

        return parent::createView($name, $prefix, $type, $config);
    }

    /**
     * Preserve installed administrator layouts missing from the native tmpl tree.
     *
     * Checks the requested client, HTML format and safe view identifier before
     * assigning the legacy template folder to the by-reference MVC config.
     * Explicit template paths always take precedence.
     *
     * @param string $name Requested administrator view.
     * @param string $prefix Normalised MVC client prefix.
     * @param string $type Requested document format.
     * @param array $config Mutable factory options receiving template_path.
     * @return void
     */
    private function bridgeAdministratorTemplatePath(string $name, string $prefix, string $type, array &$config): void
    {
        if ($prefix !== 'Administrator' || strtolower($type) !== 'html' || isset($config['template_path']) || !$this->validLegacyName($name)) {
            return;
        }

        $view = strtolower($name);
        $nativeTemplatePath = JPATH_ADMINISTRATOR . '/components/com_sportsmanagement/tmpl/' . $view;
        $legacyTemplatePath = JPATH_ADMINISTRATOR . '/components/com_sportsmanagement/views/' . $view . '/tmpl';

        if (!is_dir($nativeTemplatePath) && is_dir($legacyTemplatePath)) {
            $config['template_path'] = $legacyTemplatePath;
        }
    }

    /**
     * Validate a legacy MVC class or filesystem path segment.
     *
     * Allows only a leading ASCII letter followed by letters, digits or
     * underscores; rejects empty or oversized names, traversal and suffix injection before
     * legacy PHP files can be resolved.
     *
     * @param string $name Untrusted controller, view, model or type name.
     * @return bool Whether the value is safe as a legacy MVC path segment.
     */
    private function validLegacyName(string $name): bool
    {
        // Names become filesystem path segments when resolving legacy MVC files.
        return $name !== '' && strlen($name) <= 128 && preg_match('/^[a-zA-Z][a-zA-Z0-9_]*$/D', $name) === 1;
    }

    /**
     * Load a legacy controller and expose it through the namespaced MVC factory.
     *
     * Rejects invalid controller names, boots the matching client, searches
     * approved component and installed extension paths, and aliases supported
     * historical class names to Joomla's controller namespace.
     *
     * @param string $name Requested legacy controller name.
     * @param string $prefix Client namespace, Site or Administrator.
     * @return bool True if a native-compatible controller class was resolved.
     */
    private function loadLegacyController(string $name, string $prefix): bool
    {
        if (!$this->validLegacyName($name)) {
            return false;
        }

        $prefix = $this->normalisePrefix($prefix);
        $basePath = $this->legacyBasePath($prefix);

        if ($basePath === null) {
            return false;
        }

        $this->bootLegacy($prefix, $name);
        $targetClass = 'Diddipoeler\\Component\\SportsManagement\\' . $prefix . '\\Controller\\' . ucfirst($name) . 'Controller';

        if (class_exists($targetClass, false)) {
            return true;
        }

        if ($prefix === 'Site'
            && \Diddipoeler\Component\SportsManagement\Site\Legacy\LegacySiteControllerAliases::loadReviewed(strtolower($name))
            && class_exists($targetClass, false)) {
            return true;
        }

        foreach ($this->legacySearchPaths($prefix) as $searchPath) {
            $file = $searchPath . '/controllers/' . strtolower($name) . '.php';

            if (!is_file($file)) {
                continue;
            }

            require_once $file;

            if (class_exists($targetClass, false)) {
                return true;
            }

            foreach ([
                'sportsmanagementController' . ucfirst($name),
                'SportsManagementController' . ucfirst($name),
            ] as $legacyClass) {
                if (class_exists($legacyClass, false)) {
                    return class_alias($legacyClass, $targetClass);
                }
            }
        }

        return false;
    }

    /**
     * Resolve an older model implementation through the Joomla 5/6 class alias.
     *
     * Validates the model identifier and client path, initialises the legacy
     * bootstrap, then searches component and extension model files until the
     * expected namespaced or historic model class becomes available.
     *
     * @param string $name Requested legacy model.
     * @param string $prefix Model client prefix.
     * @return bool True if a class usable by the MVC factory was resolved.
     */
    private function loadLegacyModel(string $name, string $prefix): bool
    {
        if (!$this->validLegacyName($name)) {
            return false;
        }

        $prefix = $this->normalisePrefix($prefix);

        if ($this->legacyBasePath($prefix) === null) {
            return false;
        }

        $this->bootLegacy($prefix, $name);
        $targetClass = 'Diddipoeler\\Component\\SportsManagement\\' . $prefix . '\\Model\\' . ucfirst($name) . 'Model';

        if (class_exists($targetClass, false)) {
            return true;
        }

        foreach ($this->legacySearchPaths($prefix) as $searchPath) {
            $file = $searchPath . '/models/' . strtolower($name) . '.php';

            if (!is_file($file)) {
                continue;
            }

            require_once $file;
            $legacyClass = 'sportsmanagementModel' . ucfirst($name);

            if (class_exists($targetClass, false)) {
                return true;
            }

            if (class_exists($legacyClass, false)) {
                return class_alias($legacyClass, $targetClass);
            }
        }

        return false;
    }

    /**
     * Prepare a legacy view class when no native implementation was found.
     *
     * Validates the view name and output type, boots the relevant site or
     * administrator view dependencies, includes eligible legacy view files,
     * and registers their namespace alias for Joomla's view factory.
     *
     * @param string $name Legacy view identifier.
     * @param string $prefix Site or administrator namespace.
     * @param string $type Requested view format, such as html.
     * @return string|null Base directory of the matching view, if found.
     */
    private function loadLegacyView(string $name, string $prefix, string $type): ?string
    {
        if (!$this->validLegacyName($name) || !$this->validLegacyName($type)) {
            return null;
        }

        $prefix = $this->normalisePrefix($prefix);

        if ($this->legacyBasePath($prefix) === null) {
            return null;
        }

        if ($prefix === 'Site') {
            SiteLegacyBootstrap::bootViewForView($name);
        } else {
            $this->bootLegacy($prefix, $name);
        }

        $targetClass = 'Diddipoeler\\Component\\SportsManagement\\' . $prefix . '\\View\\' . ucfirst($name) . '\\' . ucfirst($type) . 'View';

        foreach ($this->legacySearchPaths($prefix) as $searchPath) {
            $file = $searchPath . '/views/' . strtolower($name) . '/view.' . strtolower($type) . '.php';

            if (!is_file($file)) {
                continue;
            }

            require_once $file;
            $legacyClass = 'sportsmanagementView' . ucfirst($name);

            if (!class_exists($targetClass, false) && class_exists($legacyClass, false)) {
                class_alias($legacyClass, $targetClass);
            }

            if (class_exists($targetClass, false)) {
                return $searchPath;
            }
        }

        return null;
    }

    /**
     * Enumerate approved component and extension roots for legacy MVC loading.
     *
     * Always includes the fixed client component root. For the administrator,
     * it loads the legacy extension registry and adds existing extension admin
     * folders only when their names are actual strings matching the directory
     * whitelist; malformed records cannot trigger PHP 8 conversion warnings.
     *
     * @param string $prefix Normalised Site or Administrator prefix.
     * @return array<string> Unique directories eligible for legacy MVC lookup.
     */
    private function legacySearchPaths(string $prefix): array
    {
        $basePath = $this->legacyBasePath($prefix);

        if ($basePath === null) {
            return [];
        }

        $paths = [$basePath];

        if ($prefix !== 'Administrator') {
            return $paths;
        }

        if (!class_exists('sportsmanagementHelper')) {
            $helperFile = JPATH_ADMINISTRATOR . '/components/com_sportsmanagement/helpers/sportsmanagement.php';

            if (is_file($helperFile)) {
                require_once $helperFile;
            }
        }

        if (!class_exists('sportsmanagementHelper')) {
            return $paths;
        }

        try {
            $extensions = \sportsmanagementHelper::getExtensions();
        } catch (\Throwable) {
            return $paths;
        }

        foreach ((array) $extensions as $extensionName) {
            // Invalid extension registry values must not trigger PHP 8's
            // array-to-string warnings or object conversion failures.
            if (!is_string($extensionName)
                || preg_match('/^[A-Za-z0-9_-]+$/D', $extensionName) !== 1) {
                continue;
            }

            $extensionPath = JPATH_SITE
                . '/components/com_sportsmanagement/extensions/'
                . $extensionName
                . '/admin';

            if (is_dir($extensionPath)) {
                $paths[] = $extensionPath;
            }
        }

        return array_values(array_unique($paths));
    }

    /**
     * Initialise the appropriate compatibility bootstrap for a legacy view.
     *
     * Administrator requests load administrator controller/view dependencies;
     * frontend requests load the site bootstrap, without changing the native
     * Joomla MVC factory's default selection strategy.
     *
     * @param string $prefix Normalised client namespace.
     * @param string $view View or controller whose dependencies are needed.
     * @return void
     */
    private function bootLegacy(string $prefix, string $view): void
    {
        if ($prefix === 'Administrator') {
            AdministratorLegacyBootstrap::bootForView($view);

            return;
        }

        SiteLegacyBootstrap::bootForView($view);
    }

    /**
     * Retrieve the active Joomla application for automatic MVC client selection.
     *
     * The current client's identity determines whether legacy unprefixed
     * requests resolve to administrator or site namespaces.
     *
     * @return CMSApplicationInterface Current Joomla CMS application.
     */
    private static function joomlaApplication(): CMSApplicationInterface
    {
        return Factory::getApplication();
    }

    /**
     * Resolve Joomla's typed database service for model restoration.
     *
     * Uses the central dependency injection container rather than an obsolete
     * model dbo constructor option.
     *
     * @return DatabaseInterface Database service provided by Joomla.
     * @throws \RuntimeException If the container does not provide a database driver.
     */
    private static function joomlaDatabase(): DatabaseInterface
    {
        $database = Factory::getContainer()->get(DatabaseInterface::class);

        if (!$database instanceof DatabaseInterface) {
            throw new \RuntimeException('SportsManagement MVC database service is unavailable.', 500);
        }

        return $database;
    }

    /**
     * Convert historical SportsManagement MVC prefixes to Joomla client names.
     *
     * Trims separators and whitespace, maps known admin and site aliases and
     * infers the active application client when an old unqualified
     * sportsmanagement prefix is used.
     *
     * @param string $prefix Incoming legacy or native namespace prefix.
     * @return string Canonical Administrator or Site prefix when recognised.
     */
    private function normalisePrefix(string $prefix): string
    {
        $normalised = trim(strtolower(trim($prefix)), '\\');

        if ($normalised === '' || str_starts_with($normalised, 'sportsmanagement')) {
            return self::joomlaApplication()->isClient('administrator')
                ? 'Administrator'
                : 'Site';
        }

        return match ($normalised) {
            'admin', 'administrator' => 'Administrator',
            'site' => 'Site',
            default => ucfirst($normalised),
        };
    }

    /**
     * Resolve the fixed Joomla component root for a supported MVC client.
     *
     * Returns only the installed site or administrator SportsManagement
     * directory; arbitrary prefixes cannot turn into filesystem paths.
     *
     * @param string $prefix Normalised Site or Administrator value.
     * @return string|null Installed component base path or null if unsupported.
     */
    private function legacyBasePath(string $prefix): ?string
    {
        return match ($prefix) {
            'Administrator' => JPATH_ADMINISTRATOR . '/components/com_sportsmanagement',
            'Site' => JPATH_SITE . '/components/com_sportsmanagement',
            default => null,
        };
    }

    /**
     * Restore the component database after Joomla's MVC factory injects its driver.
     *
     * Native JSM base models, the image handler and XML import models already resolve their database in setDatabase().
     * Legacy administrator and frontend models instead retain the exact connection selected
     * during construction, including the driver used by their query builders and the ProfiLeague and DBB importers.
     * Other models receive the resolver appropriate to their MVC client.
     *
     * @param mixed $model Model returned by Joomla's factory, if any.
     * @param string $prefix Normalised MVC client prefix.
     * @return void
     */
    private function restoreSportsManagementDatabase($model, string $prefix): void
    {
        if (!$model instanceof DatabaseAwareInterface
            || $model instanceof SportsManagementAdminModel
            || $model instanceof AdministratorListModel
            || $model instanceof ImagehandlerModel
            || $model instanceof JlxmlimportModel
            || $model instanceof JlxmlimportsModel
            || $model instanceof SiteModel
            || $model instanceof SiteListModel) {
            return;
        }

        if (in_array($prefix, ['Administrator', 'Site'], true)
            && ($model instanceof \JSMModelAdmin
                || $model instanceof \JSMModelList
                || $model instanceof \JSMModelLegacy
                || ($prefix === 'Administrator'
                    && ($model instanceof \sportsmanagementModeljlextprofleagimport
                        || $model instanceof \Diddipoeler\Component\SportsManagement\Administrator\Model\JlextprofleagimportModel
                        || $model instanceof \sportsmanagementModeljlextdbbimport
                        || $model instanceof \Diddipoeler\Component\SportsManagement\Administrator\Model\JlextdbbimportModel)))
            && ($model->jsmdb ?? null) instanceof DatabaseInterface) {
            $model->setDatabase($model->jsmdb);
            return;
        }

        if ($prefix === 'Administrator') {
            // Do not swallow malformed administrator selectors.
            $model->setDatabase(LegacyModelDatabaseHelper::resolve(self::joomlaDatabase()));
            return;
        }

        if ($prefix === 'Site') {
            try {
                $model->setDatabase(
                    SportsManagementDatabaseResolver::resolve(self::joomlaDatabase(), 0)
                );
            } catch (\Throwable) {
                // Keep Joomla's injected database connection as fallback.
            }
        }
    }
}
