<?php

namespace App\Tests\Utils;

use App\Entity\User;
use App\Utils\VisualCalendarOtherEventCollector;
use Carbon\Carbon;
use PHPUnit\Framework\TestCase;

class VisualCalendarOtherEventCollectorTest extends TestCase
{
    private function user(int $id, string $acronym): User
    {
        $user = new User();
        $user->id = $id;
        $user->Acronym = $acronym;

        return $user;
    }

    private function date(): Carbon
    {
        return Carbon::parse('2027-01-21');
    }

    public function testItBuildsACalendarRowPerOtherCategory(): void
    {
        $warnings = [];
        $rows = VisualCalendarOtherEventCollector::collect(
            $this->date(),
            [1 => 'A', 2 => 'B', 3 => 'A'],
            [
                'A' => ['type' => 'other', 'text' => 'Utflykt'],
                'B' => ['type' => 'topic', 'topic_id' => 1],
            ],
            [1 => $this->user(1, '0:F'), 3 => $this->user(3, '5:P')],
            $warnings
        );

        self::assertSame([
            ['[F+P] Utflykt', '2027-01-21', '08:00', '2027-01-21', '16:30', 'FALSE', '', ''],
        ], $rows);
        self::assertSame([], $warnings);
    }

    public function testItKeepsTheAssignmentOrderOfTheAcronyms(): void
    {
        $warnings = [];
        $rows = VisualCalendarOtherEventCollector::collect(
            $this->date(),
            [1 => 'A', 2 => 'A', 3 => 'A'],
            ['A' => ['type' => 'other', 'text' => 'Utflykt']],
            [1 => $this->user(1, 'F'), 2 => $this->user(2, 'P'), 3 => $this->user(3, 'MK')],
            $warnings
        );

        self::assertSame('[F+P+MK] Utflykt', $rows[0][0]);
    }

    public function testAnEmptyOtherTextIsSkipped(): void
    {
        $warnings = [];
        $rows = VisualCalendarOtherEventCollector::collect(
            $this->date(),
            [1 => 'A'],
            ['A' => ['type' => 'other', 'text' => '']],
            [1 => $this->user(1, 'F')],
            $warnings
        );

        self::assertSame([], $rows);
        self::assertSame([], $warnings);
    }

    public function testAMissingOtherTextIsSkipped(): void
    {
        $warnings = [];
        $rows = VisualCalendarOtherEventCollector::collect(
            $this->date(),
            [1 => 'A'],
            ['A' => ['type' => 'other']],
            [1 => $this->user(1, 'F')],
            $warnings
        );

        self::assertSame([], $rows);
        self::assertSame([], $warnings);
    }

    public function testAWhitespaceOnlyOtherTextIsSkipped(): void
    {
        $warnings = [];
        $rows = VisualCalendarOtherEventCollector::collect(
            $this->date(),
            [1 => 'A', 2 => 'B'],
            [
                'A' => ['type' => 'other', 'text' => "  \t\n "],
                'B' => ['type' => 'other', 'text' => 'Utflykt'],
            ],
            [1 => $this->user(1, 'F'), 2 => $this->user(2, 'P')],
            $warnings
        );

        self::assertSame([
            ['[P] Utflykt', '2027-01-21', '08:00', '2027-01-21', '16:30', 'FALSE', '', ''],
        ], $rows);
        self::assertSame([], $warnings);
    }

    public function testTopicValuesAreSkipped(): void
    {
        $warnings = [];
        $rows = VisualCalendarOtherEventCollector::collect(
            $this->date(),
            [1 => 'A'],
            ['A' => ['type' => 'topic', 'topic_id' => 1]],
            [1 => $this->user(1, 'F')],
            $warnings
        );

        self::assertSame([], $rows);
        self::assertSame([], $warnings);
    }

    public function testMissingMappingGivesAWarning(): void
    {
        $warnings = [];
        $rows = VisualCalendarOtherEventCollector::collect(
            $this->date(),
            [1 => 'A'],
            [],
            [1 => $this->user(1, 'F')],
            $warnings
        );

        self::assertSame([], $rows);
        self::assertCount(1, $warnings);
    }

    public function testMissingUserGivesAWarning(): void
    {
        $warnings = [];
        $rows = VisualCalendarOtherEventCollector::collect(
            $this->date(),
            [1 => 'A', 2 => 'A'],
            ['A' => ['type' => 'other', 'text' => 'Utflykt']],
            [1 => $this->user(1, 'F')],
            $warnings
        );

        self::assertSame([], $rows);
        self::assertCount(1, $warnings);
    }

    public function testToCsvWritesTheExactHeaderAndEscapesCommas(): void
    {
        $csv = VisualCalendarOtherEventCollector::toCsv([
            ['[F] Utflykt, med komma', '2027-01-21', '08:00', '2027-01-21', '16:30', 'FALSE', '', ''],
        ]);

        $lines = explode("\n", rtrim($csv, "\n"));
        self::assertSame('Subject,Start Date,Start Time,End Date,End Time,All Day Event,Description,Location', $lines[0]);
        self::assertSame('"[F] Utflykt, med komma",2027-01-21,08:00,2027-01-21,16:30,FALSE,,', $lines[1]);
    }

    public function testToCsvWithNoRowsContainsOnlyTheHeader(): void
    {
        $csv = VisualCalendarOtherEventCollector::toCsv([]);

        self::assertSame(
            'Subject,Start Date,Start Time,End Date,End Time,All Day Event,Description,Location' . "\n",
            $csv
        );
    }
}
