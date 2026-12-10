<?php

namespace App\Tests\Utils;

use App\Entity\Topic;
use App\Utils\VisualCalendarVisitPlanner;
use Carbon\Carbon;
use PHPUnit\Framework\TestCase;

class VisualCalendarVisitPlannerTest extends TestCase
{
    private function topic(int $id, string $shortName, ?float $colleaguesPerGroup): Topic
    {
        $topic = new Topic();
        $topic->id = $id;
        $topic->ShortName = $shortName;
        $topic->ColleaguesPerGroup = $colleaguesPerGroup;

        return $topic;
    }

    private function date(): Carbon
    {
        return Carbon::parse('2027-01-21');
    }

    public function testItRoundsTheNumberOfVisits(): void
    {
        $warnings = [];
        $plan = VisualCalendarVisitPlanner::planDay(
            $this->date(),
            [1 => 'A', 2 => 'A', 3 => 'A', 4 => 'A', 5 => 'A'],
            ['A' => ['type' => 'topic', 'topic_id' => 1]],
            [1 => $this->topic(1, 'Fjäril', 2.5)],
            [],
            $warnings
        );

        self::assertCount(1, $plan);
        self::assertSame('2027-01-21', $plan[0]['date']);
        self::assertSame(1, $plan[0]['topic_id']);
        self::assertSame(2, $plan[0]['nr_of_visits']);
        self::assertSame([1, 2, 3, 4, 5], $plan[0]['user_ids']);
        self::assertSame([], $warnings);
    }

    public function testAnOverrideReplacesTheCalculatedValue(): void
    {
        $warnings = [];
        $plan = VisualCalendarVisitPlanner::planDay(
            $this->date(),
            [1 => 'A', 2 => 'A', 3 => 'A', 4 => 'A'],
            ['A' => ['type' => 'topic', 'topic_id' => 1]],
            [1 => $this->topic(1, 'Fjäril', 2.5)],
            ['2027-01-21|1' => 3],
            $warnings
        );

        self::assertCount(1, $plan);
        self::assertSame(3, $plan[0]['nr_of_visits']);
        self::assertSame([], $warnings);
    }

    public function testAnOverrideIsUsedEvenWithoutColleaguesPerGroup(): void
    {
        $warnings = [];
        $plan = VisualCalendarVisitPlanner::planDay(
            $this->date(),
            [1 => 'A', 2 => 'A'],
            ['A' => ['type' => 'topic', 'topic_id' => 1]],
            [1 => $this->topic(1, 'Fjäril', null)],
            ['2027-01-21|1' => 1],
            $warnings
        );

        self::assertCount(1, $plan);
        self::assertSame(1, $plan[0]['nr_of_visits']);
        self::assertSame([], $warnings);
    }

    public function testANegativeOverrideIsClampedToZero(): void
    {
        $warnings = [];
        $plan = VisualCalendarVisitPlanner::planDay(
            $this->date(),
            [1 => 'A'],
            ['A' => ['type' => 'topic', 'topic_id' => 1]],
            [1 => $this->topic(1, 'Fjäril', 2.5)],
            ['2027-01-21|1' => -2],
            $warnings
        );

        self::assertCount(1, $plan);
        self::assertSame(0, $plan[0]['nr_of_visits']);
    }

    public function testOtherValuesAreSkippedWithoutWarning(): void
    {
        $warnings = [];
        $plan = VisualCalendarVisitPlanner::planDay(
            $this->date(),
            [1 => 'A', 2 => 'A'],
            ['A' => ['type' => 'other', 'text' => 'Eget']],
            [],
            [],
            $warnings
        );

        self::assertSame([], $plan);
        self::assertSame([], $warnings);
    }

    public function testMissingMappingGivesAWarning(): void
    {
        $warnings = [];
        $plan = VisualCalendarVisitPlanner::planDay(
            $this->date(),
            [1 => 'A'],
            [],
            [],
            [],
            $warnings
        );

        self::assertSame([], $plan);
        self::assertCount(1, $warnings);
    }

    public function testMissingColleaguesPerGroupGivesAWarning(): void
    {
        foreach ([null, 0.0] as $perGroup) {
            $warnings = [];
            $plan = VisualCalendarVisitPlanner::planDay(
                $this->date(),
                [1 => 'A', 2 => 'A'],
                ['A' => ['type' => 'topic', 'topic_id' => 1]],
                [1 => $this->topic(1, 'Fjäril', $perGroup)],
                [],
                $warnings
            );

            self::assertSame([], $plan);
            self::assertCount(1, $warnings, 'Expected a warning for ' . var_export($perGroup, true));
        }
    }
}
