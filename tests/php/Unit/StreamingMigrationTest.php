<?php

declare(strict_types=1);

namespace LmsMigrator\Tests\Unit;

use LmsMigrator\Migration\DryRunMigrator;
use LmsMigrator\Xml\StreamingCurriculumReader;
use PHPUnit\Framework\TestCase;

final class StreamingMigrationTest extends TestCase
{
    private string $tempXml;

    protected function setUp(): void
    {
        $this->tempXml = sys_get_temp_dir() . '/lms_curriculum_' . bin2hex(random_bytes(4)) . '.xml';
        $xml = <<<'XML'
<?xml version="1.0" encoding="UTF-8"?>
<Catalog>
  <Record>
    <ProgramCode>CS-100</ProgramCode>
    <Curriculum>Plan 2024</Curriculum>
    <CourseCode>ALG-101</CourseCode>
    <CourseName>Data Structures</CourseName>
    <Level>Semestre II</Level>
    <Credits>3</Credits>
  </Record>
  <Record>
    <ProgramCode>CS-100</ProgramCode>
    <Curriculum>Plan 2024</Curriculum>
    <CourseCode>ALG-101</CourseCode>
    <CourseName>Data Structures Duplicate</CourseName>
    <Level>Semestre II</Level>
    <Credits>3</Credits>
  </Record>
  <Record>
    <ProgramCode>CS-100</ProgramCode>
    <Curriculum>Plan 2024</Curriculum>
    <CourseCode>DB-201</CourseCode>
    <CourseName>Relational Databases</CourseName>
    <Level>Nivel 4</Level>
    <Credits>4</Credits>
  </Record>
  <Record>
    <ProgramCode>CS-100</ProgramCode>
    <Curriculum>Plan 2024</Curriculum>
    <CourseCode>NET-301</CourseCode>
    <CourseName>Distributed Systems</CourseName>
    <Level>Term 6</Level>
    <Credits>3.5</Credits>
  </Record>
</Catalog>
XML;
        file_put_contents($this->tempXml, $xml);
    }

    protected function tearDown(): void
    {
        @unlink($this->tempXml);
    }

    public function testStreamsXmlRecordsAndRespectsDryRunVsApplyIdempotency(): void
    {
        $reader = new StreamingCurriculumReader();
        $migrator = new DryRunMigrator();
        $existing = ['CS-100|Plan 2024|DB-201' => true];

        $dryRun = $migrator->run($reader->streamFile($this->tempXml), $existing, apply: false);
        self::assertSame('DRY_RUN', $dryRun['mode']);
        self::assertSame(4, $dryRun['scanned']);
        self::assertSame(2, $dryRun['to_insert']);
        self::assertSame(0, $dryRun['inserted']);
        self::assertSame(1, $dryRun['skipped_existing']);
        self::assertSame(1, $dryRun['skipped_duplicate_in_stream']);

        $persisted = [];
        $apply = $migrator->run(
            records: $reader->streamFile($this->tempXml),
            existingKeys: $existing,
            apply: true,
            batchSize: 1,
            batchWriter: static function (array $batch) use (&$persisted): void {
                foreach ($batch as $row) {
                    $persisted[] = $row['course_code'];
                }
            }
        );

        self::assertSame('APPLY', $apply['mode']);
        self::assertSame(2, $apply['inserted']);
        self::assertSame(2, $apply['batches_committed']);
        self::assertSame(['ALG-101', 'NET-301'], $persisted);
    }
}
