<?php

namespace App\Tests\Entity;

use App\Entity\Group;
use App\Entity\School;
use App\Enums\Segment;
use App\Tests\Support\ClockTrait;
use PHPUnit\Framework\TestCase;

class SchoolTest extends TestCase
{
    use ClockTrait;

    private function school(): School
    {
        $school = new School();
        $school->id = 'natu';
        $school->Name = 'Naturskolan';
        $school->Coordinates = null;
        $school->VisitOrder = 1;

        return $school;
    }

    private function group(School $school, Segment $segment, ?int $startYear, bool $active = true): Group
    {
        $group = new Group();
        $group->Name = $segment->value . '-' . $startYear;
        $group->School = $school;
        $group->Segment = $segment;
        $group->StartYear = $startYear;
        $group->Status = $active;

        return $group;
    }

    public function testGetActiveGroupsBySegmentAndYearDefaultsToTheCurrentYear(): void
    {
        $this->freezeTime('2026-05-10 12:00:00');
        $school = $this->school();

        $current = $this->group($school, Segment::AK_5, 2026);
        $previous = $this->group($school, Segment::AK_5, 2025);
        $otherSegment = $this->group($school, Segment::AK_2, 2026);
        $school->Groups->add($current);
        $school->Groups->add($previous);
        $school->Groups->add($otherSegment);

        $this->assertSame([$current], $school->getActiveGroupsBySegmentAndYear(Segment::AK_5)->getValues());
    }

    public function testGetActiveGroupsBySegmentAndAnExplicitYear(): void
    {
        $school = $this->school();

        $y2025 = $this->group($school, Segment::AK_5, 2025);
        $y2026 = $this->group($school, Segment::AK_5, 2026);
        $school->Groups->add($y2025);
        $school->Groups->add($y2026);

        $this->assertSame([$y2025], $school->getActiveGroupsBySegmentAndYear(Segment::AK_5, 2025)->getValues());
        $this->assertSame([$y2026], $school->getActiveGroupsBySegmentAndYear(Segment::AK_5, 2026)->getValues());
    }

    public function testPassingFalseAsYearIncludesAllYears(): void
    {
        $school = $this->school();

        $y2025 = $this->group($school, Segment::AK_5, 2025);
        $y2026 = $this->group($school, Segment::AK_5, 2026);
        $school->Groups->add($y2025);
        $school->Groups->add($y2026);

        $this->assertSame(
            [$y2025, $y2026],
            $school->getActiveGroupsBySegmentAndYear(Segment::AK_5, false)->getValues()
        );
    }

    public function testInactiveGroupsAreExcluded(): void
    {
        $school = $this->school();

        $active = $this->group($school, Segment::AK_5, 2026);
        $inactive = $this->group($school, Segment::AK_5, 2026, false);
        $school->Groups->add($active);
        $school->Groups->add($inactive);

        $this->assertSame([$active], $school->getActiveGroupsBySegmentAndYear(Segment::AK_5, 2026)->getValues());
        $this->assertCount(1, $school->getActiveGroupsBySegmentAndYear(Segment::AK_5, 2026));
    }

    public function testGetSegmentsReturnsUniqueActiveSegments(): void
    {
        $school = $this->school();

        $ak5a = $this->group($school, Segment::AK_5, 2026);
        $ak5b = $this->group($school, Segment::AK_5, 2025);
        $ak2 = $this->group($school, Segment::AK_2, 2026);
        $inactive = $this->group($school, Segment::AK_9, 2026, false);
        foreach ([$ak5a, $ak5b, $ak2, $inactive] as $group) {
            $school->Groups->add($group);
        }

        $this->assertSame([Segment::AK_5, Segment::AK_2], $school->getSegments()->getValues());
    }

    public function testHasSegment(): void
    {
        $school = $this->school();
        $school->Groups->add($this->group($school, Segment::AK_5, 2026));
        $school->Groups->add($this->group($school, Segment::AK_9, 2026, false));

        $this->assertTrue($school->hasSegment(Segment::AK_5));
        $this->assertFalse($school->hasSegment(Segment::AK_2));
        $this->assertFalse($school->hasSegment(Segment::AK_9));
    }

    public function testGetNrActiveGroupsBySegmentAndYear(): void
    {
        $this->freezeTime('2026-05-10 12:00:00');
        $school = $this->school();

        $school->Groups->add($this->group($school, Segment::AK_5, 2026));
        $school->Groups->add($this->group($school, Segment::AK_5, 2026));
        $school->Groups->add($this->group($school, Segment::AK_5, 2025));
        $school->Groups->add($this->group($school, Segment::AK_5, 2026, false));

        $this->assertSame(2, $school->getNrActiveGroupsBySegmentAndYear(Segment::AK_5));
        $this->assertSame(2, $school->getNrActiveGroupsBySegmentAndYear(Segment::AK_5, 2026));
        $this->assertSame(1, $school->getNrActiveGroupsBySegmentAndYear(Segment::AK_5, 2025));
    }

    public function testEqualsUsesTheId(): void
    {
        $school = $this->school();
        $same = $this->school();
        $other = $this->school();
        $other->id = 'other';

        $this->assertTrue($school->equals($same));
        $this->assertFalse($school->equals($other));
    }

    public function testToStringReturnsTheName(): void
    {
        $this->assertSame('Naturskolan', (string) $this->school());
    }
}
