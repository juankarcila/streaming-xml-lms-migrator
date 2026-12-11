<?php

declare(strict_types=1);

namespace LmsMigrator\Tests\Unit;

use LmsMigrator\Domain\SemesterParser;
use PHPUnit\Framework\TestCase;

final class SemesterParserTest extends TestCase
{
    public function testParsesRomanAndNumericTermFormats(): void
    {
        $parser = new SemesterParser();

        self::assertSame(1, $parser->parseTermNumber('Semestre I'));
        self::assertSame(4, $parser->parseTermNumber('Semester IV'));
        self::assertSame(9, $parser->parseTermNumber('Semestre IX'));
        self::assertSame(6, $parser->parseTermNumber('Nivel 6'));
        self::assertSame(3, $parser->parseTermNumber('Term 3'));
        self::assertSame(1, $parser->parseTermNumber(''));
    }

    public function testSelectsCanonicalCurriculumVersionDeprioritizingTransitionalPlans(): void
    {
        $parser = new SemesterParser();

        $chosen = $parser->selectCanonicalVersion([
            'Curriculum 2025 (Transitorio)',
            'Curriculum 2022',
            'Curriculum 2024',
            'Curriculum 2023',
        ]);

        self::assertSame('Curriculum 2024', $chosen);
    }
}
