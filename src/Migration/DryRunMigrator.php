<?php

declare(strict_types=1);

namespace LmsMigrator\Migration;

/**
 * Idempotent batch migrator supporting strict --dry-run simulation and --apply execution
 * with deterministic deduplication and audit counters.
 */
final class DryRunMigrator
{
    /**
     * Process an iterable stream of normalized curriculum records in bounded batches.
     *
     * @param iterable<array{program_code: string, curriculum: string, course_code: string, course_name: string, term: int, credits: float}> $records
     * @param array<string, bool>                                                                                                            $existingKeys Composite keys "PROGRAM|CURRICULUM|COURSE" already persisted
     * @param null|callable(list<array<string, mixed>>): void                                                                                $batchWriter  Optional persistence callback invoked only when $apply === true
     * @return array{mode: string, scanned: int, to_insert: int, inserted: int, skipped_existing: int, skipped_duplicate_in_stream: int, batches_committed: int}
     */
    public function run(
        iterable $records,
        array $existingKeys,
        bool $apply = false,
        int $batchSize = 250,
        ?callable $batchWriter = null,
    ): array {
        $batchSize = max(1, $batchSize);
        $seenInStream = [];
        $pendingBatch = [];

        $stats = [
            'mode' => $apply ? 'APPLY' : 'DRY_RUN',
            'scanned' => 0,
            'to_insert' => 0,
            'inserted' => 0,
            'skipped_existing' => 0,
            'skipped_duplicate_in_stream' => 0,
            'batches_committed' => 0,
        ];

        foreach ($records as $record) {
            $stats['scanned']++;
            $compositeKey = $record['program_code'] . '|' . $record['curriculum'] . '|' . $record['course_code'];

            if (isset($existingKeys[$compositeKey])) {
                $stats['skipped_existing']++;
                continue;
            }

            if (isset($seenInStream[$compositeKey])) {
                $stats['skipped_duplicate_in_stream']++;
                continue;
            }

            $seenInStream[$compositeKey] = true;
            $stats['to_insert']++;

            if ($apply) {
                $pendingBatch[] = $record;
                if (count($pendingBatch) >= $batchSize) {
                    $this->flushBatch($pendingBatch, $batchWriter);
                    $stats['inserted'] += count($pendingBatch);
                    $stats['batches_committed']++;
                    $pendingBatch = [];
                }
            }
        }

        if ($apply && $pendingBatch !== []) {
            $this->flushBatch($pendingBatch, $batchWriter);
            $stats['inserted'] += count($pendingBatch);
            $stats['batches_committed']++;
        }

        return $stats;
    }

    /**
     * @param list<array<string, mixed>>                      $batch
     * @param null|callable(list<array<string, mixed>>): void $batchWriter
     */
    private function flushBatch(array $batch, ?callable $batchWriter): void
    {
        if ($batchWriter !== null) {
            $batchWriter($batch);
        }
    }
}
