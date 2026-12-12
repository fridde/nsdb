<?php

namespace App\Tests\Entity;

use App\Entity\Group;
use App\Entity\Location;
use App\Entity\School;
use App\Entity\Topic;
use App\Entity\User;
use App\Entity\Visit;
use App\Enums\Segment;
use App\Tests\Support\ClockTrait;
use Carbon\Carbon;
use PHPUnit\Framework\TestCase;

class VisitTest extends TestCase
{
    use ClockTrait;

    private function school(int $busRule = 0): School
    {
        $school = new School();
        $school->id = 'natu';
        $school->Name = 'Naturskolan';
        $school->Coordinates = null;
        $school->VisitOrder = 1;
        $school->BusRule = $busRule;

        return $school;
    }

    private function location(int $id = 0): Location
    {
        $location = new Location();
        $location->id = $id;
        $location->Name = 'location';

        return $location;
    }

    private function topic(?string $food = null, ?Location $location = null): Topic
    {
        $topic = new Topic();
        $topic->ShortName = 'Fjäril';
        $topic->Location = $location ?? $this->location();
        $topic->Food = $food;

        return $topic;
    }

    private function group(?School $school = null, ?User $user = null): Group
    {
        $group = new Group();
        $group->Name = '3A';
        $group->School = $school ?? $this->school();
        $group->User = $user ?? $this->user();
        $group->Segment = Segment::AK_5;
        $group->StartYear = 2026;
        $group->NumberStudents = 24;

        return $group;
    }

    private function user(): User
    {
        $user = new User();
        $user->Mail = 'teacher@example.com';
        $user->FirstName = 'Tina';
        $user->LastName = 'Lärarson';
        $user->School = $this->school();

        return $user;
    }

    private function visit(
        string $date = '2026-05-10',
        ?Topic $topic = null,
        ?Group $group = null,
        ?string $time = null
    ): Visit {
        $visit = new Visit();
        $visit->Date = $date;
        $visit->Topic = $topic ?? $this->topic();
        $visit->Group = $group;
        $visit->Time = $time;
        $visit->Rating = null;

        return $visit;
    }

    public function testBelongsToGroup(): void
    {
        $this->assertFalse($this->visit()->belongsToGroup());
        $this->assertTrue($this->visit(group: $this->group())->belongsToGroup());
    }

    public function testNeedsBusIsFalseForAnInactiveVisit(): void
    {
        $visit = $this->visit(group: $this->group($this->school(1)));
        $visit->Status = false;

        $this->assertFalse($visit->needsBus());
    }

    public function testNeedsBusIsFalseWithoutAGroup(): void
    {
        $this->assertFalse($this->visit()->needsBus());
    }

    public function testNeedsBusFollowsTheSchoolBusRuleForTheTopicLocation(): void
    {
        $visit = $this->visit(
            topic: $this->topic(location: $this->location(1)),
            group: $this->group($this->school(0b10))
        );

        $this->assertTrue($visit->needsBus());

        $visit = $this->visit(
            topic: $this->topic(location: $this->location(0)),
            group: $this->group($this->school(0b10))
        );

        $this->assertFalse($visit->needsBus());
    }

    public function testNeedsFoodIsFalseWithoutAGroupEvenIfTheTopicHasFood(): void
    {
        $this->assertFalse($this->visit(topic: $this->topic('Korv'))->needsFood());
    }

    public function testNeedsFoodFollowsTheTopic(): void
    {
        $this->assertTrue($this->visit(topic: $this->topic('Korv'), group: $this->group())->needsFood());
        $this->assertFalse($this->visit(topic: $this->topic(), group: $this->group())->needsFood());
        $this->assertFalse($this->visit(topic: $this->topic(''), group: $this->group())->needsFood());
    }

    public function testDateSetterAcceptsStringsAndDateTimeObjects(): void
    {
        $visit = $this->visit('2026-05-10');
        $this->assertSame('2026-05-10', $visit->Date);
        $this->assertSame('2026-05-10', $visit->getDateString());

        $visit->Date = new \DateTime('2026-06-01 14:35:00');
        $this->assertSame('2026-06-01', $visit->Date);

        $visit->Date = '2026-07-01 08:00:00';
        $this->assertSame('2026-07-01', $visit->Date);
        $this->assertSame('2026-07-01', $visit->getDateInstance()->toDateString());
    }

    public function testSetDateString(): void
    {
        $visit = $this->visit();
        $visit->setDateString('2026-12-24');

        $this->assertSame('2026-12-24', $visit->Date);
    }

    public function testStatusAndBusStatusCasts(): void
    {
        $visit = $this->visit();

        $visit->Status = 0;
        $this->assertFalse($visit->Status);
        $this->assertFalse($visit->Active);

        $visit->Status = true;
        $this->assertTrue($visit->Status);
        $this->assertTrue($visit->Active);

        $visit->BusStatus = true;
        $this->assertSame(Visit::BUS_IS_BOOKED, $visit->BusStatus);
        $this->assertTrue($visit->BusIsAtLeastBooked());

        $visit->BusStatus = false;
        $this->assertSame(0, $visit->BusStatus);
        $this->assertFalse($visit->BusIsAtLeastBooked());
    }

    public function testHasRatingAndHasCustomTime(): void
    {
        $visit = $this->visit();

        $this->assertFalse($visit->hasRating());
        $this->assertFalse($visit->hasCustomTime());

        $visit->Rating = 4;
        $visit->Time = '10-12';

        $this->assertTrue($visit->hasRating());
        $this->assertTrue($visit->hasCustomTime());

        $visit->Rating = 0;
        $this->assertTrue($visit->hasRating());

        $visit->Time = '';
        $this->assertFalse($visit->hasCustomTime());
    }

    public function testIsAfterIncludesTheDateItself(): void
    {
        $visit = $this->visit('2026-05-10');

        $this->assertTrue($visit->isAfter(Carbon::parse('2026-05-09')));
        $this->assertTrue($visit->isAfter(Carbon::parse('2026-05-10')));
        $this->assertFalse($visit->isAfter(Carbon::parse('2026-05-11')));
    }

    public function testIsBefore(): void
    {
        $visit = $this->visit('2026-05-10');

        $this->assertTrue($visit->isBefore(Carbon::parse('2026-05-11')));
        $this->assertFalse($visit->isBefore(Carbon::parse('2026-05-10')));
        $this->assertFalse($visit->isBefore(Carbon::parse('2026-05-09')));
    }

    public function testIsAfterTodayTreatsTodayAsAfterToday(): void
    {
        $this->freezeTime('2026-05-10 12:00:00');

        $this->assertTrue($this->visit('2026-05-10')->isAfterToday());
        $this->assertTrue($this->visit('2026-05-11')->isAfterToday());
        $this->assertFalse($this->visit('2026-05-09')->isAfterToday());
    }

    public function testCompareDateWithVisit(): void
    {
        $early = $this->visit('2026-05-10');
        $same = $this->visit('2026-05-10');
        $late = $this->visit('2026-05-11');

        $this->assertSame(0, $early->compareDateWithVisit($same));
        $this->assertSame(-1, $early->compareDateWithVisit($late));
        $this->assertSame(1, $late->compareDateWithVisit($early));
    }

    public function testGetLabelWithoutAGroup(): void
    {
        $this->assertSame('Fjäril (Reservtillfälle)', $this->visit()->getLabel());
        $this->assertSame('2026-05-10, Fjäril', (string) $this->visit());
    }

    public function testGetLabelWithAGroup(): void
    {
        $visit = $this->visit(group: $this->group());

        $this->assertSame('Fjäril med 3A från Naturskolan (Tina Lärarson)', $visit->getLabel());
        $this->assertSame('2026-05-10, Fjäril, NATU: 3A', (string) $visit);
    }

    public function testAddAndRemoveColleague(): void
    {
        $visit = $this->visit();
        $userA = $this->user();
        $userB = $this->user();

        $visit->addColleague($userA);
        $visit->addColleague($userB);
        $this->assertCount(2, $visit->Colleagues);

        $visit->removeColleague($userA);
        $this->assertSame([$userB], $visit->Colleagues->getValues());
    }
}
