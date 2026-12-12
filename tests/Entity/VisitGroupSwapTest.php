<?php

namespace App\Tests\Entity;

use App\Entity\Group;
use App\Entity\Location;
use App\Entity\School;
use App\Entity\Topic;
use App\Entity\User;
use App\Entity\Visit;
use App\Enums\Segment;
use PHPUnit\Framework\TestCase;

class VisitGroupSwapTest extends TestCase
{
    private function school(): School
    {
        $school = new School();
        $school->id = 'natu';
        $school->Name = 'Naturskolan';
        $school->Coordinates = null;
        $school->VisitOrder = 1;
        $school->BusRule = 0;

        return $school;
    }

    private function topic(int $id = 1): Topic
    {
        $topic = new Topic();
        $topic->id = $id;
        $topic->ShortName = 'Fjäril';
        $topic->Location = new Location();
        $topic->Food = null;

        return $topic;
    }

    private function group(string $name): Group
    {
        $group = new Group();
        $group->Name = $name;
        $group->School = $this->school();
        $group->User = new User();
        $group->Segment = Segment::AK_5;
        $group->StartYear = 2026;
        $group->NumberStudents = 24;

        return $group;
    }

    private function visit(string $date, Topic $topic, ?Group $group = null): Visit
    {
        $visit = new Visit();
        $visit->Date = $date;
        $visit->Topic = $topic;
        $visit->Group = $group;
        $visit->Time = null;
        $visit->Rating = null;

        return $visit;
    }

    public function testTwoGroupedVisitsSwapTheirGroups(): void
    {
        $topic = $this->topic();
        $groupA = $this->group('3A');
        $groupB = $this->group('3B');
        $visitA = $this->visit('2026-05-10', $topic, $groupA);
        $visitB = $this->visit('2026-05-11', $topic, $groupB);

        $visitA->swapGroupWith($visitB);

        $this->assertSame($groupB, $visitA->Group);
        $this->assertSame($groupA, $visitB->Group);
        $this->assertSame('2026-05-10', $visitA->Date);
        $this->assertSame('2026-05-11', $visitB->Date);
        $this->assertSame($topic, $visitA->Topic);
        $this->assertSame($topic, $visitB->Topic);
    }

    public function testEmptyVisitTakesOverTheGroupAndTheOtherBecomesEmpty(): void
    {
        $topic = $this->topic();
        $group = $this->group('3A');
        $grouped = $this->visit('2026-05-10', $topic, $group);
        $empty = $this->visit('2026-05-11', $topic);

        $grouped->swapGroupWith($empty);

        $this->assertNull($grouped->Group);
        $this->assertSame($group, $empty->Group);
    }

    public function testGroupedVisitCanTakeOverTheGroupOfAnEmptyVisitWhenSwappedTheOtherWay(): void
    {
        $topic = $this->topic();
        $group = $this->group('3A');
        $empty = $this->visit('2026-05-10', $topic);
        $grouped = $this->visit('2026-05-11', $topic, $group);

        $empty->swapGroupWith($grouped);

        $this->assertSame($group, $empty->Group);
        $this->assertNull($grouped->Group);
    }

    public function testTwoEmptyVisitsStayEmpty(): void
    {
        $topic = $this->topic();
        $visitA = $this->visit('2026-05-10', $topic);
        $visitB = $this->visit('2026-05-11', $topic);

        $visitA->swapGroupWith($visitB);

        $this->assertNull($visitA->Group);
        $this->assertNull($visitB->Group);
    }

    public function testDifferentTopicsAreRejectedWithoutChangingTheGroups(): void
    {
        $groupA = $this->group('3A');
        $groupB = $this->group('3B');
        $visitA = $this->visit('2026-05-10', $this->topic(1), $groupA);
        $visitB = $this->visit('2026-05-11', $this->topic(2), $groupB);

        try {
            $visitA->swapGroupWith($visitB);
            $this->fail('Expected an InvalidArgumentException');
        } catch (\InvalidArgumentException) {
        }

        $this->assertSame($groupA, $visitA->Group);
        $this->assertSame($groupB, $visitB->Group);
    }

    public function testAVisitCannotSwapWithItself(): void
    {
        $group = $this->group('3A');
        $visit = $this->visit('2026-05-10', $this->topic(), $group);

        try {
            $visit->swapGroupWith($visit);
            $this->fail('Expected an InvalidArgumentException');
        } catch (\InvalidArgumentException) {
        }

        $this->assertSame($group, $visit->Group);
    }
}
