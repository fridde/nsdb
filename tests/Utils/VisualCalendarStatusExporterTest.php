<?php

namespace App\Tests\Utils;

use App\Utils\VisualCalendarStatusExporter;
use PHPUnit\Framework\TestCase;

class VisualCalendarStatusExporterTest extends TestCase
{
    public function testItBuildsTopicAndOtherRows(): void
    {
        $warnings = [];
        $rows = VisualCalendarStatusExporter::buildRows(
            [
                '2026-05-03' => [255 => 'blue-purple'],
                '2026-04-01' => [232 => 'teal'],
            ],
            [
                'blue-purple' => ['type' => 'topic', 'topic_id' => 14],
                'teal' => ['type' => 'other', 'text' => 'Teambuilding'],
            ],
            $warnings
        );

        self::assertSame([
            ['2026-05-03', 255, ['topic' => 14]],
            ['2026-04-01', 232, ['other' => 'Teambuilding']],
        ], $rows);
        self::assertSame([], $warnings);
    }

    public function testToJsonWritesTheExpectedShape(): void
    {
        $json = VisualCalendarStatusExporter::toJson([
            ['2026-05-03', 255, ['topic' => 14]],
            ['2026-04-01', 232, ['other' => 'Teambuilding']],
        ]);

        self::assertSame(
            '[["2026-05-03",255,{"topic":14}],["2026-04-01",232,{"other":"Teambuilding"}]]' . "\n",
            $json
        );
    }

    public function testToJsonWithNoRowsWritesAnEmptyArray(): void
    {
        self::assertSame('[]' . "\n", VisualCalendarStatusExporter::toJson([]));
    }

    public function testMissingMappingGivesAWarningAndNoRow(): void
    {
        $warnings = [];
        $rows = VisualCalendarStatusExporter::buildRows(
            ['2026-05-03' => [255 => 'blue-purple']],
            [],
            $warnings
        );

        self::assertSame([], $rows);
        self::assertCount(1, $warnings);
        self::assertStringContainsString('blue-purple', $warnings[0]);
    }
}
