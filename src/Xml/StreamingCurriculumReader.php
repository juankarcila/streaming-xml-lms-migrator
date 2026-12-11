<?php

declare(strict_types=1);

namespace LmsMigrator\Xml;

use LmsMigrator\Domain\SemesterParser;

/**
 * Constant-memory streaming XML reader powered by PHP's XMLReader pull-parser.
 * Streams arbitrarily large legacy ERP/SIS exports record-by-record without loading
 * the entire document tree into PHP memory.
 */
final class StreamingCurriculumReader
{
    public function __construct(
        private readonly SemesterParser $semesterParser = new SemesterParser(),
    ) {
    }

    /**
     * Stream normalized curriculum course records from an XML file path.
     *
     * @return \Generator<int, array{program_code: string, curriculum: string, course_code: string, course_name: string, term: int, credits: float}>
     */
    public function streamFile(string $xmlFilePath, string $recordElementName = 'Record'): \Generator
    {
        if (!is_file($xmlFilePath) || !is_readable($xmlFilePath)) {
            throw new \RuntimeException('XML source file is missing or unreadable: ' . $xmlFilePath);
        }

        $reader = new \XMLReader();
        if (!$reader->open($xmlFilePath, null, LIBXML_NONET | LIBXML_COMPACT)) {
            throw new \RuntimeException('Unable to open XML stream: ' . $xmlFilePath);
        }

        try {
            while ($reader->read()) {
                if ($reader->nodeType !== \XMLReader::ELEMENT || $reader->name !== $recordElementName) {
                    continue;
                }

                $outer = $reader->readOuterXML();
                if ($outer === '') {
                    continue;
                }

                $previousErrors = libxml_use_internal_errors(true);
                $node = simplexml_load_string($outer, 'SimpleXMLElement', LIBXML_NONET);
                libxml_clear_errors();
                libxml_use_internal_errors($previousErrors);

                if ($node === false) {
                    continue;
                }

                $programCode = strtoupper(trim((string) ($node->ProgramCode ?? '')));
                $curriculum = trim((string) ($node->Curriculum ?? ''));
                $courseCode = strtoupper(trim((string) ($node->CourseCode ?? '')));
                $courseName = trim((string) ($node->CourseName ?? ''));
                $levelRaw = trim((string) ($node->Level ?? ''));
                $credits = (float) ($node->Credits ?? 0);

                if ($programCode === '' || $curriculum === '' || $courseCode === '') {
                    continue;
                }

                yield [
                    'program_code' => $programCode,
                    'curriculum' => $curriculum,
                    'course_code' => $courseCode,
                    'course_name' => $courseName,
                    'term' => $this->semesterParser->parseTermNumber($levelRaw),
                    'credits' => max(0.0, $credits),
                ];
            }
        } finally {
            $reader->close();
        }
    }
}
