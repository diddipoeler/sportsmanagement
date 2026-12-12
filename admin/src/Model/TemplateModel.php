<?php
/**
 * Native Joomla 5/6 administrator form model for project templates.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Administrator\Model;

\defined('_JEXEC') or die;

use Joomla\CMS\Application\AdministratorApplication;
use Joomla\CMS\Factory;
use Joomla\CMS\Form\FormFactoryInterface;
use Joomla\CMS\Form\FormHelper;
use Diddipoeler\Component\SportsManagement\Administrator\Table\TemplateTable;
use Joomla\CMS\Language\Text;
use Joomla\Database\ParameterType;

/** Native Joomla 5/6 administrator form model for project templates. */
final class TemplateModel extends SportsManagementAdminModel
{
    /**
     * Resolve a Joomla template configuration table.
     *
     * @param mixed $type type value.
     * @param mixed $prefix prefix value.
     * @param mixed $config config value.
     * @return mixed
     */
    public function getTable($type = 'template', $prefix = 'sportsmanagementTable', $config = [])
    {
        if (strcasecmp((string) $type, 'template') === 0) {
            return $this->createResolvedTable(TemplateTable::class);
        }

        return parent::getTable($type, $prefix, $config);
    }

    /**
     * Load the settings XML belonging to the selected template.
     *
     * Template settings intentionally use the legacy-compatible params[] control
     * because the shared administrator edit layout renders these XML forms directly.
     */
    public function getForm($data = [], $loadData = true)
    {
        $input = self::resolveAdministratorApplication()->getInput();
        $id = (int) ($data['id'] ?? $input->getInt('id'));

        if ($id <= 0) {
            $this->setError(Text::_('JLIB_APPLICATION_ERROR_INVALID_CONTROLLER_CLASS'));

            return false;
        }

        $item = $this->getTemplateRecord($id);

        if (!$item || empty($item->template)) {
            return false;
        }

        $xmlFile = $this->findTemplateXml((string) $item->template, (int) $item->project_id);

        if ($xmlFile === null) {
            $this->setError('Template settings XML not found: ' . (string) $item->template);

            return false;
        }

        try {
            FormHelper::addFieldPrefix('Diddipoeler\\Component\\SportsManagement\\Administrator\\Field');
            $formFactory = Factory::getContainer()->get(FormFactoryInterface::class);
            $form = $formFactory->createForm((string) $item->template, ['control' => 'params']);

            if (!$form->loadFile($xmlFile)) {
                return false;
            }

            if ($loadData) {
                $params = $data['params'] ?? self::decodeTemplateParams($item->params ?? '');
                $form->bind(is_array($params) ? $params : []);
            }

            return $form;
        } catch (\Throwable $e) {
            \Joomla\CMS\Log\Log::add(
                'SportsManagement template operation 1 failed: ' . $e->getMessage(),
                \Joomla\CMS\Log\Log::ERROR,
                'com_sportsmanagement'
            );
            $this->setError(Text::_('JERROR_AN_ERROR_HAS_OCCURRED'));

            return false;
        }
    }

    /** Return all own templates plus templates still available from the master project. */
    public function getAllTemplatesList($project_id, $master_id): array
    {
        $projectId = (int) $project_id;
        $masterId = (int) $master_id;
        $db = $this->getDatabase();

        $currentQuery = $db->createQuery()
            ->select($db->quoteName('template'))
            ->from($db->quoteName('#__sportsmanagement_template_config'))
            ->where($db->quoteName('project_id') . ' = :currentProjectId')
            ->bind(':currentProjectId', $projectId, ParameterType::INTEGER);
        $db->setQuery($currentQuery);
        $current = array_values(array_filter(array_map('strval', $db->loadColumn() ?: [])));

        $masterTemplates = [];

        if ($masterId > 0) {
            $masterQuery = $db->createQuery()
                ->select([
                    $db->quoteName('id', 'value'),
                    $db->quoteName('title', 'text'),
                ])
                ->from($db->quoteName('#__sportsmanagement_template_config'))
                ->where($db->quoteName('project_id') . ' = :masterProjectId')
                ->bind(':masterProjectId', $masterId, ParameterType::INTEGER);

            if ($current) {
                $masterQuery->whereNotIn($db->quoteName('template'), $current, ParameterType::STRING);
            }

            $masterQuery->order($db->quoteName('title') . ' ASC');
            $db->setQuery($masterQuery);
            $masterTemplates = $db->loadObjectList() ?: [];
        }

        $ownQuery = $db->createQuery()
            ->select([
                $db->quoteName('id', 'value'),
                $db->quoteName('title', 'text'),
            ])
            ->from($db->quoteName('#__sportsmanagement_template_config'))
            ->where($db->quoteName('project_id') . ' = :ownProjectId')
            ->order($db->quoteName('title') . ' ASC')
            ->bind(':ownProjectId', $projectId, ParameterType::INTEGER);
        $db->setQuery($ownQuery);
        $ownTemplates = $db->loadObjectList() ?: [];

        foreach (array_merge($ownTemplates, $masterTemplates) as $template) {
            $template->text = Text::_((string) $template->text);
        }

        return array_merge($ownTemplates, $masterTemplates);
    }

    /** Copy one master template configuration to another project. */
    public function import($templateid, $projectid): bool
    {
        $userId = $this->requireTemplateEditUserId();
        $templateId = (int) $templateid;
        $projectId = (int) $projectid;

        if ($templateId <= 0 || $projectId <= 0) {
            return false;
        }

        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select('*')
            ->from($db->quoteName('#__sportsmanagement_template_config'))
            ->where($db->quoteName('id') . ' = :importTemplateId')
            ->bind(':importTemplateId', $templateId, ParameterType::INTEGER);
        $db->setQuery($query, 0, 1);
        $row = $db->loadObject();

        if (!$row) {
            return false;
        }

        unset($row->id);
        $row->project_id = $projectId;
        $row->checked_out = 0;
        $row->checked_out_time = $db->getNullDate();
        $row->modified = Factory::getDate()->toSql();
        $row->modified_by = $userId;

        try {
            return (bool) $db->insertObject('#__sportsmanagement_template_config', $row, 'id');
        } catch (\Throwable $e) {
            \Joomla\CMS\Log\Log::add(
                'SportsManagement template operation 2 failed: ' . $e->getMessage(),
                \Joomla\CMS\Log\Log::ERROR,
                'com_sportsmanagement'
            );
            $this->setError(Text::_('JERROR_AN_ERROR_HAS_OCCURRED'));

            return false;
        }
    }

    /**
     * Add newly introduced XML settings to selected templates while retaining
     * existing values, matching the legacy update action.
     */
    public function update(&$pks): bool
    {
        $userId = $this->requireTemplateEditUserId();
        $ids = array_values(array_unique(array_filter(array_map('intval', (array) $pks))));
        $db = $this->getDatabase();
        $userId = $userId;

        foreach ($ids as $id) {
            $query = $db->createQuery()
                ->select([
                    $db->quoteName('id'),
                    $db->quoteName('template'),
                    $db->quoteName('params'),
                    $db->quoteName('project_id'),
                ])
                ->from($db->quoteName('#__sportsmanagement_template_config'))
                ->where($db->quoteName('id') . ' = :updateTemplateId')
                ->bind(':updateTemplateId', $id, ParameterType::INTEGER);
            $db->setQuery($query, 0, 1);
            $row = $db->loadObject();

            if (!$row) {
                continue;
            }

            $xmlFile = $this->findTemplateXml((string) $row->template, (int) $row->project_id);

            if ($xmlFile === null) {
                self::resolveAdministratorApplication()->enqueueMessage(
                    'Template settings XML not found: ' . (string) $row->template,
                    'notice'
                );
                continue;
            }

            try {
                $formFactory = Factory::getContainer()->get(FormFactoryInterface::class);
                $form = $formFactory->createForm((string) $row->template, ['control' => 'params']);

                if (!$form->loadFile($xmlFile)) {
                    continue;
                }

                $current = json_decode((string) $row->params, true);
                $form->bind(is_array($current) ? $current : []);
                $params = [];

                foreach ($form->getFieldsets() as $fieldset) {
                    foreach ($form->getFieldset($fieldset->name) as $field) {
                        if (in_array(strtolower((string) $field->type), ['spacer', 'jsmmessage'], true)) {
                            continue;
                        }

                        $params[$field->fieldname] = $field->value;
                    }
                }

                $update = (object) [
                    'id' => $id,
                    'params' => json_encode($params, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
                    'modified' => Factory::getDate()->toSql(),
                    'modified_by' => $userId,
                ];
                $db->updateObject('#__sportsmanagement_template_config', $update, 'id');
            } catch (\Throwable $e) {
                self::resolveAdministratorApplication()->enqueueMessage(
                    Text::sprintf('COM_SPORTSMANAGEMENT_DATABASE_ERROR_FUNCTION_FAILED', $e->getCode(), $e->getMessage()),
                    'notice'
                );
            }
        }

        $this->cleanCache();

        return true;
    }

    /**
     * Read the actual stored template row without Joomla AdminModel's
     * automatic params-to-array conversion or cached item state.
     * @param int $id Template record identifier.
     * @return object|null Stored configuration row.
     */
    public function getTemplateRecord(int $id): ?object
    {
        if ($id <= 0) {
            return null;
        }
        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select('*')
            ->from($db->quoteName('#__sportsmanagement_template_config'))
            ->where($db->quoteName('id') . ' = :recordId')
            ->bind(':recordId', $id, ParameterType::INTEGER);
        $db->setQuery($query, 0, 1);
        return $db->loadObject() ?: null;
    }

    /**
     * Normalize stored JSON or Joomla's already decoded parameter values.
     * @param mixed $value Stored template parameters.
     * @return array Decoded parameters.
     */
    private static function decodeTemplateParams(mixed $value): array
    {
        if ($value instanceof \Joomla\Registry\Registry) {
            return $value->toArray();
        }
        if (is_array($value)) {
            return $value;
        }
        if (is_string($value) && trim($value) !== '') {
            $decoded = json_decode($value, true);
            if (!is_array($decoded)) {
                throw new \UnexpectedValueException('Invalid stored template parameters.');
            }
            return $decoded;
        }
        return [];
    }

    /**
     * Validate and persist the dynamic settings form and optionally release its lock.
     * @param int $id Template record identifier.
     * @param array $params Submitted settings.
     * @param bool $checkin Release the current editor lock after saving.
     * @return bool Whether the stored settings were verified.
     */
    public function saveTemplateParams(int $id, array $params, bool $checkin = false): bool
    {
        $userId = $this->requireTemplateEditUserId();

        if ($id <= 0 || $params === []) {
            $this->setError(Text::_('JLIB_APPLICATION_ERROR_SAVE_FAILED'));

            return false;
        }

        $form = $this->getForm(['id' => $id], false);

        if (!$form) {
            return false;
        }

        $filtered = $form->filter($params);

        if (!is_array($filtered) || $filtered === []) {
            $this->setError(Text::_('JLIB_APPLICATION_ERROR_SAVE_FAILED'));
            return false;
        }

        if (!$form->validate($filtered)) {
            foreach ($form->getErrors() as $error) {
                $this->setError($error instanceof \Throwable ? $error->getMessage() : (string) $error);
            }

            return false;
        }

        // Preserve settings not rendered by the current XML, including extension values.
        $item = $this->getTemplateRecord($id);
        if (!$item || (int) ($item->id ?? 0) !== $id) {
            $this->setError(Text::_('JLIB_APPLICATION_ERROR_SAVE_FAILED'));
            return false;
        }
        $owner = (int) ($item->checked_out ?? 0);
        if ($owner !== 0 && $owner !== $userId) {
            $this->setError(Text::_('JLIB_APPLICATION_ERROR_CHECKIN_USER_MISMATCH'));
            return false;
        }
        $current = self::decodeTemplateParams($item->params ?? '');
        $merged = array_replace(is_array($current) ? $current : [], $filtered);
        $encoded = json_encode($merged, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        if ($encoded === false) {
            $this->setError(json_last_error_msg());

            return false;
        }

        $row = (object) [
            'id' => $id,
            'params' => $encoded,
            'modified' => Factory::getDate()->toSql(),
            'modified_by' => $userId,
        ];

        // Save and release the editor's lock in the same database update.
        if ($checkin) {
            $row->checked_out = 0;
            $row->checked_out_time = $this->getDatabase()->getNullDate();
        }

        try {
            if (!$this->getDatabase()->updateObject('#__sportsmanagement_template_config', $row, 'id', true)) {
                $this->setError(Text::_('JLIB_APPLICATION_ERROR_SAVE_FAILED'));
                return false;
            }
            $saved = $this->getTemplateRecord($id);
            if (!$saved || self::decodeTemplateParams($saved->params ?? '') != $merged
                || ($checkin && (int) ($saved->checked_out ?? -1) !== 0)) {
                $this->setError(Text::_('JLIB_APPLICATION_ERROR_SAVE_FAILED'));
                return false;
            }
            // Cache invalidation must not turn a verified write into a failed save.
            try {
                $this->cleanCache('com_sportsmanagement');
            } catch (\Throwable $cacheError) {
                \Joomla\CMS\Log\Log::add('Template cache cleanup failed: ' . get_class($cacheError),
                    \Joomla\CMS\Log\Log::WARNING, 'com_sportsmanagement');
            }

            return true;
        } catch (\Throwable $e) {
            \Joomla\CMS\Log\Log::add(
                'SportsManagement template operation 3 failed: ' . $e->getMessage(),
                \Joomla\CMS\Log\Log::ERROR,
                'com_sportsmanagement'
            );
            $this->setError(Text::_('JERROR_AN_ERROR_HAS_OCCURRED'));

            return false;
        }
    }

    /**
     * Load project details for the selected template.
     *
     * @param int $projectId projectId value.
     * @return ?object
     */
    public function getProject(int $projectId): ?object
    {
        if ($projectId <= 0) {
            return null;
        }

        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select([
                $db->quoteName('id'),
                $db->quoteName('name'),
                $db->quoteName('master_template'),
                $db->quoteName('season_id'),
                $db->quoteName('project_art_id'),
                $db->quoteName('sports_type_id'),
                $db->quoteName('extension'),
            ])
            ->from($db->quoteName('#__sportsmanagement_project'))
            ->where($db->quoteName('id') . ' = :templateProjectId')
            ->bind(':templateProjectId', $projectId, ParameterType::INTEGER);
        $db->setQuery($query, 0, 1);

        return $db->loadObject() ?: null;
    }

    /**
     * Count teams assigned to a project.
     *
     * @param int $projectId projectId value.
     * @return int
     */
    public function getProjectTeamsCount(int $projectId): int
    {
        if ($projectId <= 0) {
            return 0;
        }

        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select('COUNT(' . $db->quoteName('id') . ')')
            ->from($db->quoteName('#__sportsmanagement_project_team'))
            ->where($db->quoteName('project_id') . ' = :teamCountProjectId')
            ->bind(':teamCountProjectId', $projectId, ParameterType::INTEGER);
        $db->setQuery($query);

        return (int) $db->loadResult();
    }

    /**
     * Resolve the project that owns a template configuration.
     *
     * @param int $id id value.
     * @return int
     */
    public function getProjectIdForTemplate(int $id): int
    {
        if ($id <= 0) {
            return 0;
        }

        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select($db->quoteName('project_id'))
            ->from($db->quoteName('#__sportsmanagement_template_config'))
            ->where($db->quoteName('id') . ' = :templateConfigId')
            ->bind(':templateConfigId', $id, ParameterType::INTEGER);
        $db->setQuery($query, 0, 1);

        return (int) $db->loadResult();
    }

    /**
     * Find the XML definition of a project template.
     *
     * @param string $template template value.
     * @param int $projectId projectId value.
     * @return ?string
     */
    private function findTemplateXml(string $template, int $projectId): ?string
    {
        $default = JPATH_COMPONENT_SITE . '/settings/default/' . $template . '.xml';

        if (is_file($default)) {
            return $default;
        }

        $extensions = [];

        if (!class_exists('sportsmanagementHelper')) {
            if (is_file(JPATH_ADMINISTRATOR . '/components/com_sportsmanagement/helpers/sportsmanagement.php')) {
                require_once JPATH_ADMINISTRATOR . '/components/com_sportsmanagement/helpers/sportsmanagement.php';
            }
        }

        try {
            $extensions = (array) \sportsmanagementHelper::getExtensions($projectId);
        } catch (\Throwable) {
        }

        foreach ($extensions as $extension) {
            $candidate = JPATH_COMPONENT_SITE . '/extensions/' . basename((string) $extension)
                . '/settings/default/' . $template . '.xml';

            if (is_file($candidate)) {
                return $candidate;
            }
        }

        $extensionRoot = JPATH_COMPONENT_SITE . '/extensions';

        if (is_dir($extensionRoot)) {
            foreach (new \DirectoryIterator($extensionRoot) as $directory) {
                if (!$directory->isDir() || $directory->isDot()) {
                    continue;
                }

                $candidate = $directory->getPathname() . '/settings/default/' . $template . '.xml';

                if (is_file($candidate)) {
                    return $candidate;
                }
            }
        }

        return null;
    }
    /**
     * Require Joomla component edit rights before mutating template settings.
     *
     * Direct calls to import(), update() and saveTemplateParams() must be
     * authorised independently of the controller and must never dereference
     * a missing Joomla identity.
     *
     * @return int Authenticated Joomla administrator user ID.
     * @throws \RuntimeException When component edit permission is absent.
     */
    private function requireTemplateEditUserId(): int
    {
        $identity = self::resolveAdministratorApplication()->getIdentity();

        if ($identity === null || (int) ($identity->id ?? 0) <= 0
            || !$identity->authorise('core.edit', 'com_sportsmanagement')) {
            throw new \RuntimeException(Text::_('JERROR_ALERTNOAUTHOR'), 403);
        }

        return (int) $identity->id;
    }

    /**
     * Resolve and validate the Joomla administrator application.
     *
     * @return AdministratorApplication Native Joomla administrator application.
     * @throws \RuntimeException If the current client is not the administrator.
     */
    private static function resolveAdministratorApplication(): AdministratorApplication
    {
        /** @var AdministratorApplication $app */
        $app = Factory::getContainer()->get(AdministratorApplication::class);

        if (!$app->isClient('administrator')) {
            throw new \RuntimeException('SportsManagement template model requires the Joomla administrator application.', 500);
        }

        return $app;
    }

}
