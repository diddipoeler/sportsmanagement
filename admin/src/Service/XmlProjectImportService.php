<?php
/**
 * Joomla 5/6 native project XML import orchestrator.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Administrator\Service;

\defined('_JEXEC') or die;

use Joomla\Database\DatabaseInterface;
use Joomla\CMS\Log\Log;
use RuntimeException;

/** Coordinates the native project XML import steps in dependency order. */
final class XmlProjectImportService
{
    /**
     * Retain the authorised target driver for every project import stage.
     * @param DatabaseInterface $database Shared target database connection.
     */
    public function __construct(private readonly DatabaseInterface $database)
    {
    }

    /**
     * Execute the project import graph up to the requested numbered stage.
     * Prepare reference records first, then templates, project structure and
     * dependent records, sharing the target driver and generated ID mappings.
     * Enable a transaction only when all known project tables use InnoDB.
     * Preserve the historical nontransactional path for older schemas or
     * unavailable metadata, logging that rollback protection is unavailable.
     * A failed transaction start never triggers an unprotected retry.
     * @param array<string,mixed> $post Validated import form data and mappings.
     * @param array<string,mixed> $parsedData Parsed XML collections.
     * @param string $targetStep Last requested import stage.
     * @param int $importProjectId Original project identifier.
     * @param string $importVersion Source format version.
     * @return array<string,mixed> Messages accumulated by completed stages.
     * @throws RuntimeException If a required project or write operation fails.
     */
    public function import(
        array $post,
        array $parsedData,
        string $targetStep,
        int $importProjectId,
        string $importVersion
    ): array {
        $transactional = false;

        try {
            $transactional = (new DatabaseEngineMigrationService($this->database))
                ->xmlProjectTransactionBlockers() === [];
        } catch (\Throwable) {
            // Metadata access may be restricted on older or external databases.
        }

        if (!$transactional) {
            $this->logTransactionWarning('XML project import has no verified transaction protection.');
            return $this->importStages($post, $parsedData, $targetStep, $importProjectId, $importVersion);
        }

        // Joomla's transaction methods signal driver errors by throwing.
        $this->database->transactionStart();

        try {
            $messages = $this->importStages($post, $parsedData, $targetStep, $importProjectId, $importVersion);
            $this->database->transactionCommit();

            return $messages;
        } catch (\Throwable $exception) {
            try {
                $this->database->transactionRollback();
            } catch (\Throwable) {
                $this->logTransactionWarning('XML project import rollback failed; database state requires inspection.');
                throw new RuntimeException('XML project import failed and rollback could not be verified.', 500, $exception);
            }

            throw $exception;
        }
    }

    /**
     * Execute the existing project import stages on the injected connection.
     * The caller owns the transaction boundary; no stage opens a new connection.
     * @param array<string,mixed> $post Prepared import form data.
     * @param array<string,mixed> $parsedData Parsed source collections.
     * @param string $targetStep Last requested import stage.
     * @param int $importProjectId Original project identifier.
     * @param string $importVersion Source format version.
     * @return array<string,mixed> Accumulated import messages.
     */
    private function importStages(
        array $post,
        array $parsedData,
        string $targetStep,
        int $importProjectId,
        string $importVersion
    ): array {
        $prepared = (new XmlProjectReferenceImportService($this->database))->prepare(
            $post,
            $parsedData,
            $targetStep,
            $importProjectId
        );
        $post = $prepared['post'];
        $messages = $this->referenceMessages((array) ($prepared['messages'] ?? []));
        $projectId = max(0, (int) ($prepared['projectId'] ?? 0));

        if (version_compare($targetStep, '15', 'ge')) {
            if ($projectId <= 0) {
                throw new RuntimeException('Project step 15 requires a prepared project.', 500);
            }

            $templateResult = (new XmlProjectTemplateImportService($this->database))->import(
                $post,
                $parsedData,
                $projectId
            );
            $messages = array_replace($messages, $templateResult['messages']);
        }

        $maps = [];

        if (version_compare($targetStep, '16', 'ge')) {
            if ($projectId <= 0) {
                throw new RuntimeException('Project structure import requires a prepared project.', 500);
            }

            $structureResult = (new XmlProjectStructureImportService($this->database))->import(
                $post,
                $parsedData,
                $projectId,
                max(0, (int) ($post['season'] ?? 0)),
                !empty($post['admin']) ? (int) $post['admin'] : 62,
                $importVersion,
                $targetStep
            );
            $maps = $structureResult['maps'];
            $messages = array_replace($messages, $structureResult['messages']);
        }

        if (version_compare($targetStep, '21', 'ge')) {
            $messages = (new XmlProjectContinuationService($this->database))->import(
                $post,
                $parsedData,
                $maps,
                $messages,
                $targetStep,
                $projectId,
                max(0, (int) ($post['season'] ?? 0)),
                $importVersion
            );
        }

        return $messages;
    }

    /**
     * Record a transaction warning without exposing SQL or connection details.
     * A logging failure must not mask the original import outcome.
     * @param string $message Fixed diagnostic message.
     * @return void
     */
    private function logTransactionWarning(string $message): void
    {
        try {
            Log::add($message, Log::WARNING, 'jsmerror');
        } catch (\Throwable) {
            // Preserve compatibility when the logger is unavailable.
        }
    }

    /**
     * Convert ordered reference preparation messages into named import results.
     * Preserve additional messages using numbered fallback labels.
     * @param list<string> $messages Messages returned by reference preparation.
     * @return array<string,string> Import result labels and message text.
     */
    private function referenceMessages(array $messages): array
    {
        $keys = [
            'Importing sports-type data:',
            'Importing league data:',
            'Importing season data:',
        ];
        $result = [];

        foreach (array_values($messages) as $index => $message) {
            $key = $keys[$index] ?? ('Importing project reference data ' . ($index + 1) . ':');
            $result[$key] = (string) $message;
        }

        return $result;
    }
}
