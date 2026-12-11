<?php

declare(strict_types=1);

namespace LmsMigrator\Cli;

use LmsMigrator\Migration\DryRunMigrator;
use LmsMigrator\Xml\StreamingCurriculumReader;

/**
 * WP-CLI command entrypoint:
 *   wp lms-migrate xml <path-to-xml> [--apply] [--batch-size=250]
 */
final class MigrateCommand
{
    public function __construct(
        private readonly StreamingCurriculumReader $reader = new StreamingCurriculumReader(),
        private readonly DryRunMigrator $migrator = new DryRunMigrator(),
    ) {
    }

    /**
     * @param list<string>         $args
     * @param array<string, mixed> $assocArgs
     */
    public function xml(array $args, array $assocArgs): void
    {
        $xmlPath = $args[0] ?? '';
        if ($xmlPath === '' || !is_file($xmlPath)) {
            if (class_exists('WP_CLI')) {
                \WP_CLI::error('Provide a valid readable XML file path.');
            }
            return;
        }

        $apply = isset($assocArgs['apply']);
        $batchSize = isset($assocArgs['batch-size']) ? max(1, (int) $assocArgs['batch-size']) : 250;

        $summary = $this->migrator->run(
            records: $this->reader->streamFile($xmlPath),
            existingKeys: [],
            apply: $apply,
            batchSize: $batchSize,
        );

        if (class_exists('WP_CLI')) {
            \WP_CLI::success(sprintf(
                '[%s] Scanned: %d | To insert: %d | Inserted: %d | Existing skipped: %d | Batches: %d',
                $summary['mode'],
                $summary['scanned'],
                $summary['to_insert'],
                $summary['inserted'],
                $summary['skipped_existing'],
                $summary['batches_committed']
            ));
        }
    }
}
