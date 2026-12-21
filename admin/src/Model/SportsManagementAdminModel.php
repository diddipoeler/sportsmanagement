<?php
/**
 * Joomla 5/6 base form model for SportsManagement administrator models.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 * @package     SportsManagement
 * @subpackage  com_sportsmanagement
 */

namespace Diddipoeler\Component\SportsManagement\Administrator\Model;

\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Administrator\Helper\ActionLogHelper;
use Diddipoeler\Component\SportsManagement\Administrator\Helper\SportsManagementDatabaseResolver;
use Diddipoeler\Component\SportsManagement\Administrator\Service\SportsManagementAdministratorApplicationResolver;
use Joomla\CMS\Application\AdministratorApplication;
use Joomla\CMS\Filter\OutputFilter;
use Joomla\CMS\Form\FormFactoryInterface;
use Joomla\CMS\Form\FormHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Factory\MVCFactoryInterface;
use Joomla\CMS\MVC\Model\AdminModel;
use Joomla\Database\DatabaseInterface;
use Joomla\Registry\Registry;

/**
 * Native Joomla 5/6 base model for SportsManagement administrator forms.
 *
 * It keeps the component-specific database selection and save metadata while
 * relying on Joomla's current AdminModel flow.
 */
abstract class SportsManagementAdminModel extends AdminModel
{
    /**
     * Initialise the SportsManagement administrator form-model base.
     * @param array $config Joomla admin model configuration.
     * @param MVCFactoryInterface|null $factory Optional MVC factory.
     * @param FormFactoryInterface|null $formFactory Optional Joomla form factory.
     */
    public function __construct(
        $config = [],
        ?MVCFactoryInterface $factory = null,
        ?FormFactoryInterface $formFactory = null
    ) {
        parent::__construct($config, $factory, $formFactory);
    }

    /**
     * Resolve the active Joomla administrator application for form models.
     * Delegates to the shared runtime service so form data, identity and
     * database preferences are read from the correct Joomla client.
     * @return AdministratorApplication Active administrator application.
     * @throws \RuntimeException If the application cannot be resolved.
     */
    protected function administratorApplication(): AdministratorApplication
    {
        return SportsManagementAdministratorApplicationResolver::resolve();
    }

    /**
     * Expose the resolved form-model database to native administrator views.
     *
     * @return DatabaseInterface Active model connection.
     */
    public function getSportsManagementDatabase(): DatabaseInterface
    {
        return $this->getDatabase();
    }

    /**
     * Bind the administrator form model to its selected component database.
     *
     * Uses exactly the same two supported database modes as the administrator
     * form controller. Invalid submitted or stored choices fail closed before
     * opening an external connection. A missing application during Joomla's
     * early model construction and a failed connection resolution continue
     * to fall back to the injected Joomla database.
     *
     * @param DatabaseInterface $db Joomla's default database connection.
     * @return void
     * @throws \InvalidArgumentException For malformed database preferences.
     */
    public function setDatabase(DatabaseInterface $db): void
    {
        try {
            $app = $this->administratorApplication();
            $input = $app->getInput();
            $requested = $input->get('cfg_which_database', null, 'raw');
            $value = $requested ?? $app->getUserState(
                'com_sportsmanagement.cfg_which_database',
                0
            );
        } catch (\Throwable) {
            // Joomla may create the model before the administrator application
            // is available. Keep the injected database in that case.
            parent::setDatabase($db);
            return;
        }

        $selector = self::databaseSelector($value);

        if ($selector === null) {
            throw new \InvalidArgumentException('Invalid SportsManagement model database selector.', 400);
        }

        try {
            parent::setDatabase((new SportsManagementDatabaseResolver())->resolve($selector, $db));
        } catch (\Throwable) {
            // Recoverable external connection problems still use Joomla's DB.
            parent::setDatabase($db);
        }
    }

    /** Load editor extra fields using this model's resolved database. */
    final public function getEditorExtraFields(int $id, string $view): array
    {
        return (new \Diddipoeler\Component\SportsManagement\Administrator\Helper\ExtraFieldsReadHelper())
            ->getFields($id, $view, 'backend', $this->getDatabase(), true);
    }

    /**
     * Adopt the already resolved connection of a trusted parent model.
     *
     * Internal callers must pass their active database object, not a request
     * parameter or a new connection. This preserves transaction identity
     * without resolving the external database configuration a second time.
     *
     * @param DatabaseInterface $db Parent model's active connection.
     * @return void
     */
    final public function useResolvedDatabase(DatabaseInterface $db): void
    {
        parent::setDatabase($db);
    }

    /**
     * Construct a native table whose constructor supports resolved connections.
     *
     * Internal callers supply a known component table class. Reuses this model's
     * exact database driver and propagates Joomla 6's exception mode when present.
     *
     * @param class-string<\Diddipoeler\Component\SportsManagement\Administrator\Table\SportsManagementTable> $tableClass Native table class.
     * @return \Diddipoeler\Component\SportsManagement\Administrator\Table\SportsManagementTable Initialised native table.
     */
    protected function createResolvedTable(string $tableClass): \Diddipoeler\Component\SportsManagement\Administrator\Table\SportsManagementTable
    {
        $table = new $tableClass($this->getDatabase(), true);

        if (method_exists($this, 'shouldUseExceptions') && $this->shouldUseExceptions()) {
            $table->setUseExceptions(true);
        }

        return $table;
    }

    /**
     * Validate the database preference without Joomla's lossy getInt().
     *
     * Accept zero and one, as well as zero-padded legacy radio-field values.
     * Reject structured data, booleans, unsupported modes, whitespace and
     * overflowing input before any component database resolver is called.
     *
     * @param mixed $value Raw request or administrator user-state selection.
     * @return int|null Supported 0/1 database mode, or null for invalid input.
     */
    private static function databaseSelector(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value === 0 || $value === 1 ? $value : null;
        }

        if (!is_string($value) || strlen($value) > 64
            || preg_match('/^0*([01])$/D', $value, $matches) !== 1) {
            return null;
        }

        return (int) $matches[1];
    }

    /**
     * Load the native Joomla form and SportsManagement custom fields.
     * @param array $data Existing form values.
     * @param bool $loadData Whether to load persisted values.
     * @return mixed Joomla form object or failure result.
     */
    public function getForm($data = [], $loadData = true)
    {
        FormHelper::addFormPath(JPATH_ADMINISTRATOR . '/components/com_sportsmanagement/forms');
        FormHelper::addFieldPrefix('Diddipoeler\\Component\\SportsManagement\\Administrator\\Field');

        $name = strtolower($this->getName());

        return $this->loadForm(
            'com_sportsmanagement.' . $name,
            $name,
            ['control' => 'jform', 'load_data' => $loadData]
        );
    }

    /**
     * Load pending administrator form data or the stored item.
     * @return mixed Current form data.
     */
    protected function loadFormData()
    {
        $name = strtolower($this->getName());
        $data = $this->administratorApplication()->getUserState(
            'com_sportsmanagement.edit.' . $name . '.data',
            []
        );

        if (empty($data)) {
            $data = $this->getItem();
        }

        return $data;
    }

    /**
     * Persist a SportsManagement administrator record with audit fields.
     * Rejects non-array submissions and malformed explicit record identifiers.
     * Preserves Joomla's model-state fallback for absent or null identifiers.
     * Requires an authenticated administrator identity, supports copying
     * an existing record only after its source ID and row are verified, and
     * invokes preparation and post-save hooks. Failed source lookups never
     * fall through to an update of the original record. Preparation failures
     * abort before Joomla's primary record persistence. After a successful
     * primary save, validate the returned ID before related writes and report
     * incomplete related saves without implying that the main row rolled back.
     * @param array $data Submitted form model values.
     * @return bool Whether the record was saved.
     */
    public function save($data)
    {
        if (!is_array($data)) {
            $this->setError(Text::_('JLIB_APPLICATION_ERROR_SAVE_FAILED'));

            return false;
        }

        $app = $this->administratorApplication();
        $input = $app->getInput();
        $user = $app->getIdentity();

        if ($user === null || (int) $user->id <= 0) {
            $this->setError(Text::_('JERROR_ALERTNOAUTHOR'));

            return false;
        }

        $db = $this->getDatabase();

        $data['modified'] = (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format('Y-m-d H:i:s');
        $data['modified_by'] = (int) $user->id;
        $data['checked_out'] = 0;
        $data['checked_out_time'] = $db->getNullDate();

        $rawTask = $input->getCmd('task', '');
        $task = is_string($rawTask) ? strtolower($rawTask) : '';

        $isCopy = $task === 'save2copy' || str_ends_with($task, '.save2copy');

        // Ordinary saves must not let a malformed explicit primary key reach
        // Joomla's table lookup. Keep absent/null IDs for Joomla's model-state
        // fallback and the historical empty form ID for a new record.
        if (!$isCopy && isset($data['id'])) {
            $recordId = $data['id'] === '' ? 0 : self::normaliseRecordId($data['id']);

            if ($recordId === null) {
                $this->setError(Text::_('JLIB_APPLICATION_ERROR_SAVE_FAILED'));

                return false;
            }

            $data['id'] = $recordId;
        }

        if ($isCopy) {
            $sourceId = self::normaliseRecordId($data['id'] ?? $input->get('id', 0, 'raw'));

            if ($sourceId === null) {
                $this->setError(Text::_('JLIB_APPLICATION_ERROR_SAVE_FAILED'));

                return false;
            }

            // Explicit zero also occurs when an internal caller creates a new
            // dependent record during a save-as-copy request.
            $data['id'] = 0;

            if ($sourceId > 0) {
                try {
                    $table = $this->getTable();

                    if (!$table || !$table->load($sourceId)) {
                        $this->setError(Text::_('JLIB_APPLICATION_ERROR_SAVE_FAILED'));

                        return false;
                    }
                } catch (\Throwable) {
                    $this->setError(Text::_('JLIB_APPLICATION_ERROR_SAVE_FAILED'));

                    return false;
                }

                if (isset($data['name']) && !is_string($data['name'])) {
                    $this->setError(Text::_('JLIB_APPLICATION_ERROR_SAVE_FAILED'));

                    return false;
                }

                if (isset($data['name']) && is_string($table->name ?? null) && $data['name'] === $table->name) {
                    $data['name'] .= ' ' . Text::_('JGLOBAL_COPY');

                    if (array_key_exists('alias', $data)) {
                        $data['alias'] = OutputFilter::stringURLSafe($data['name']);
                    }
                }
            }
        }

        try {
            $data = $this->prepareSportsManagementData($data);
        } catch (\Throwable $exception) {
            // Preparation has failed before Joomla's primary record save.
            // Do not expose paths, credentials or other raw exception details.
            $this->setError(Text::_('JLIB_APPLICATION_ERROR_SAVE_FAILED'));

            $this->logSaveFailure('preparation', $exception);

            return false;
        }

        if (!parent::save($data)) {
            return false;
        }

        $id = self::normaliseRecordId($this->getState($this->getName() . '.id'));

        if ($id === null || $id === 0) {
            // The parent reported success, but no reliable record ID is known.
            // Never run relationship writes with an invalid or stale ID.
            $input->set('insert_id', 0);
            $this->setError(Text::_('COM_SPORTSMANAGEMENT_ADMIN_SAVE_RESULT_ID_INVALID'));
            $this->logSaveFailure('result identifier', new \UnexpectedValueException());

            return false;
        }

        $isNew = (bool) $this->getState($this->getName() . '.new');
        $data['id'] = $id;

        $input->set('insert_id', $id);

        try {
            $this->afterSportsManagementSave($data, $id, $isNew);
        } catch (\Throwable $exception) {
            // The main record was already saved. Preserve its ID so the
            // controller can return to that record instead of creating a copy.
            $this->setError(Text::_('COM_SPORTSMANAGEMENT_ADMIN_SAVE_RELATED_FAILED'));
            $this->logSaveFailure('related data', $exception);

            return false;
        }

        try {
            ActionLogHelper::record(
                $user,
                $data,
                $isNew,
                $input->getCmd('view', 'cpanel')
            );
        } catch (\Throwable) {
            // Action logging must not turn a successful entity save into a failure.
        }

        return true;
    }

    /**
     * Record a safe diagnostic for a failed phase of administrator saving.
     *
     * Internal callers supply a fixed phase label. Log only the model and
     * exception class, not raw database errors or other private details.
     * Failure of the logging service must not replace the original result.
     *
     * @param string $phase Internal save phase label.
     * @param \Throwable $exception Failure being reported.
     * @return void
     */
    private function logSaveFailure(string $phase, \Throwable $exception): void
    {
        try {
            \Joomla\CMS\Log\Log::add(
                static::class . ' save ' . $phase . ' failed (' . get_class($exception) . ').',
                \Joomla\CMS\Log\Log::ERROR,
                'com_sportsmanagement'
            );
        } catch (\Throwable) {
            // Logging is best effort, not part of record persistence.
        }
    }

    /**
     * Validate an explicit record identifier before saving or copying.
     *
     * Zero is reserved for a new record; positive integer IDs may be supplied
     * as bounded decimal strings, including legacy zero padding. Reject
     * malformed input and integer overflow rather than loading another row.
     *
     * @param mixed $value Raw form or request record identifier.
     * @return int|null Valid non-negative identifier or null for malformed input.
     */
    private static function normaliseRecordId(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value >= 0 ? $value : null;
        }

        if (!is_string($value) || strlen($value) > 64
            || preg_match('/^[0-9]+$/D', $value) !== 1) {
            return null;
        }

        $digits = ltrim($value, '0');

        if ($digits === '') {
            return 0;
        }

        $id = filter_var($digits, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

        return $id === false ? null : $id;
    }

    /**
     * Normalise an optional Joomla media field without coercing invalid input.
     *
     * A textual copy selection overrides the submitted image, as in the
     * historical editor. Absent and null values preserve the existing form
     * contract, and an empty string allows a deliberate removal. Reject
     * structured or non-text values instead of persisting an array label.
     *
     * @param array $data Submitted record fields.
     * @param array $post Raw administrator POST values.
     * @return array Record fields with a cleaned optional picture.
     * @throws \InvalidArgumentException If a submitted picture is not text.
     */
    protected function prepareOptionalPicture(array $data, array $post): array
    {
        $copy = $post['copy_jform'] ?? null;

        if (is_array($copy) && isset($copy['picture'])) {
            $data['picture'] = $copy['picture'];
        }

        if (!isset($data['picture'])) {
            return $data;
        }

        if (!is_string($data['picture'])) {
            throw new \InvalidArgumentException('Invalid SportsManagement picture field.');
        }

        if ($data['picture'] !== '') {
            $data['picture'] = \Joomla\CMS\Helper\MediaHelper::getCleanMediaFieldValue($data['picture']);
        }

        return $data;
    }

    /**
     * Convert extended form arrays into serialised registry fields.
     * @param array $data Submitted admin form values.
     * @return array Prepared values.
     */
    protected function prepareSportsManagementData(array $data): array
    {
        $post = $this->administratorApplication()->getInput()->post->getArray();

        foreach (['extended', 'extendeduser'] as $field) {
            if (!isset($post[$field]) || !is_array($post[$field])) {
                continue;
            }

            $registry = new Registry();
            $registry->loadArray($post[$field]);
            $data[$field] = $registry->toString();
        }

        return $data;
    }

    /**
     * Handle an optional post-save hook in derived admin models.
     * @param array $data Saved form values.
     * @param int $id Saved record identifier.
     * @param bool $isNew Whether a new record was inserted.
     * @return void
     */
    protected function afterSportsManagementSave(array $data, int $id, bool $isNew): void
    {
    }
}
