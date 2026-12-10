<?php

namespace App\Tests\Utils;

use App\Entity\Topic;
use App\Utils\VisualCalendarDayAnalyzer;
use Carbon\Carbon;
use PHPUnit\Framework\TestCase;

class VisualCalendarDayAnalyzerTest extends TestCase
{
    private function topic(int $id, string $shortName, ?float $colleaguesPerGroup, ?string $symbol = null): Topic
    {
        $topic = new Topic();
        $topic->id = $id;
        $topic->ShortName = $shortName;
        $topic->Symbol = $symbol;
        $topic->ColleaguesPerGroup = $colleaguesPerGroup;

        return $topic;
    }

    private function date(): Carbon
    {
        return Carbon::parse('2027-01-21');
    }

    public function testGroupByValueGroupsUserIds(): void
    {
        self::assertSame(
            ['A' => [1, 2], 'B' => [3]],
            VisualCalendarDayAnalyzer::groupByValue([1 => 'A', 2 => 'A', 3 => 'B'])
        );
    }

    public function testFiveUsersWithTwoPointFivePerGroupNeedNoAdjustment(): void
    {
        $warnings = [];
        $adjustments = VisualCalendarDayAnalyzer::analyze(
            $this->date(),
            [1 => 'A', 2 => 'A', 3 => 'A', 4 => 'A', 5 => 'A'],
            ['A' => ['type' => 'topic', 'topic_id' => 1]],
            [1 => $this->topic(1, 'Fjäril', 2.5, 'F')],
            $warnings
        );

        self::assertSame([], $adjustments);
        self::assertSame([], $warnings);
    }

    public function testFourUsersWithTwoPointFivePerGroupSuggestTwoGroups(): void
    {
        $warnings = [];
        $adjustments = VisualCalendarDayAnalyzer::analyze(
            $this->date(),
            [1 => 'A', 2 => 'A', 3 => 'A', 4 => 'A'],
            ['A' => ['type' => 'topic', 'topic_id' => 1]],
            [1 => $this->topic(1, 'Fjäril', 2.5, 'F')],
            $warnings
        );

        self::assertCount(1, $adjustments);
        $row = $adjustments[0];
        self::assertSame('2027-01-21', $row['date']);
        self::assertSame(3, $row['week']);
        self::assertSame(3, $row['weekday']);
        self::assertSame('v3 torsdag', $row['label']);
        self::assertSame(1, $row['topic_id']);
        self::assertSame('Fjäril', $row['topic']);
        self::assertSame(4, $row['user_count']);
        self::assertSame(2.5, $row['colleagues_per_group']);
        self::assertSame(2, $row['suggested']);
        self::assertSame([], $warnings);
    }

    public function testThreeUsersWithTwoPointFivePerGroupSuggestOneGroup(): void
    {
        $warnings = [];
        $adjustments = VisualCalendarDayAnalyzer::analyze(
            $this->date(),
            [1 => 'A', 2 => 'A', 3 => 'A'],
            ['A' => ['type' => 'topic', 'topic_id' => 1]],
            [1 => $this->topic(1, 'Fjäril', 2.5)],
            $warnings
        );

        self::assertCount(1, $adjustments);
        self::assertSame(1, $adjustments[0]['suggested']);
        self::assertSame('Fjäril', $adjustments[0]['topic']);
    }

    public function testOneUserWithTwoPointFivePerGroupSuggestsZeroGroups(): void
    {
        $warnings = [];
        $adjustments = VisualCalendarDayAnalyzer::analyze(
            $this->date(),
            [1 => 'A'],
            ['A' => ['type' => 'topic', 'topic_id' => 1]],
            [1 => $this->topic(1, 'Fjäril', 2.5)],
            $warnings
        );

        self::assertCount(1, $adjustments);
        self::assertSame(0, $adjustments[0]['suggested']);
    }

    public function testDifferenceOfExactlyPointOneIsNotReported(): void
    {
        $warnings = [];
        $assignments = array_fill(1, 21, 'A');
        $adjustments = VisualCalendarDayAnalyzer::analyze(
            $this->date(),
            $assignments,
            ['A' => ['type' => 'topic', 'topic_id' => 1]],
            [1 => $this->topic(1, 'Fjäril', 10.0)],
            $warnings
        );

        self::assertSame([], $adjustments);
        self::assertSame([], $warnings);
    }

    public function testOtherValuesNeverProduceAdjustments(): void
    {
        $warnings = [];
        $adjustments = VisualCalendarDayAnalyzer::analyze(
            $this->date(),
            [1 => 'A', 2 => 'A'],
            ['A' => ['type' => 'other', 'text' => 'Eget']],
            [],
            $warnings
        );

        self::assertSame([], $adjustments);
        self::assertSame([], $warnings);
    }

    public function testMissingColleaguesPerGroupGivesAWarning(): void
    {
        foreach ([null, 0.0] as $perGroup) {
            $warnings = [];
            $adjustments = VisualCalendarDayAnalyzer::analyze(
                $this->date(),
                [1 => 'A'],
                ['A' => ['type' => 'topic', 'topic_id' => 1]],
                [1 => $this->topic(1, 'Fjäril', $perGroup)],
                $warnings
            );

            self::assertSame([], $adjustments);
            self::assertCount(1, $warnings);
        }
    }

    public function testUnknownTopicGivesAWarning(): void
    {
        $warnings = [];
        $adjustments = VisualCalendarDayAnalyzer::analyze(
            $this->date(),
            [1 => 'A'],
            ['A' => ['type' => 'topic', 'topic_id' => 99]],
            [],
            $warnings
        );

        self::assertSame([], $adjustments);
        self::assertCount(1, $warnings);
    }

    public function testMissingMappingEntryGivesAWarning(): void
    {
        $warnings = [];
        $adjustments = VisualCalendarDayAnalyzer::analyze(
            $this->date(),
            [1 => 'A'],
            [],
            [],
            $warnings
        );

        self::assertSame([], $adjustments);
        self::assertCount(1, $warnings);
    }
}
