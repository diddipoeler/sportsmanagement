<?php
/**
 * Transaction boundary for Joomla 5/6 standalone XML imports.
 *
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) 2026 SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Administrator\Service;

\defined('_JEXEC') or die;

use Joomla\CMS\Log\Log;
use Joomla\Database\DatabaseInterface;
use RuntimeException;

/** Protect standalone XML database writes when the relevant engines support rollback. */
final class XmlStandaloneImportTransaction
{
    private const TABLES = [
        'clubs' => ['club'],
        'teams' => ['team', 'club', 'playground'],
        'persons' => ['person', 'season_person_id'],
        'playgrounds' => ['playground'],
        'events' => ['eventtype', 'sports_type'],
        'positions' => ['position', 'sports_type'],
        'statistics' => ['statistic'],
        'results' => ['match', 'round', 'project'],
    ];

    /**
     * Retain the same authorised connection used by the standalone writer.
     * @param DatabaseInterface $database Active target database.
     */
    public function __construct(private readonly DatabaseInterface $database)
    {
    }

    /**
     * Run a standalone writer once, using a transaction if every known write
     * table is verified as InnoDB. Preserve legacy nontransactional imports
     * when metadata is unavailable or a table uses another engine.
     * Never retry a failed transaction start or writer without protection.
     * @param string $type Supported standalone import type.
     * @param callable():array $writer Operation using the injected connection.
     * @return array Import report, returned only after successful commit.
     * @throws \Throwable If the writer, transaction or type validation fails.
     */
    public function run(string $type, callable $writer): array
    {
        if (!isset(self::TABLES[$type])) {
            throw new RuntimeException('Unsupported standalone XML transaction type.', 400);
        }

        $transactional = false;
        try {
            $engines = (new DatabaseEngineMigrationService($this->database))->inspect();
            $transactional = true;
            foreach (self::TABLES[$type] as $table) {
                if (($engines[$table] ?? null) !== 'INNODB') {
                    $transactional = false;
                    break;
                }
            }
        } catch (\Throwable) {
            // Older or restricted database connections may not expose metadata.
        }

        if (!$transactional) {
            $this->warn('Standalone XML import has no verified transaction protection.');
            return $writer();
        }

        $this->database->transactionStart();
        try {
            $report = $writer();
            $this->database->transactionCommit();
            return $report;
        } catch (\Throwable $error) {
            try {
                $this->database->transactionRollback();
            } catch (\Throwable) {
                $this->warn('Standalone XML import rollback failed; inspect database state.');
                throw new RuntimeException('Standalone XML import rollback could not be verified.', 500, $error);
            }
            throw $error;
        }
    }

    /**
     * Record fixed transaction diagnostics without leaking database credentials
     * or masking the original exception if logging itself is unavailable.
     * @param string $message Fixed diagnostic text.
     * @return void
     */
    private function warn(string $message): void
    {
        try {
            Log::add($message, Log::WARNING, 'jsmerror');
        } catch (\Throwable) {
            // Logging must not alter import behaviour.
        }
    }
}
