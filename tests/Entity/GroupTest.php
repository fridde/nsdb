<?php

namespace App\Tests\Entity;

use App\Entity\Group;
use App\Entity\Location;
use App\Entity\Note;
use App\Entity\School;
use App\Entity\Topic;
use App\Entity\User;
use App\Entity\Visit;
use App\Enums\Segment;
use App\Utils\ExtendedCollection;
use App\Tests\Support\ClockTrait;
use PHPUnit\Framework\TestCase;

class GroupTest extends TestCase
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

    private function user(): User
    {
        $user = new User();
        $user->Mail = 'teacher@example.com';
        $user->FirstName = 'Tina';
        $user->LastName = 'Lärarson';
        $user->School = $this->school();

        return $user;
    }

    private function topic(): Topic
    {
        $location = new Location();
        $location->id = 0;
        $location->Name = 'location';

        $topic = new Topic();
        $topic->ShortName = 'Fjäril';
        $topic->Location = $location;

        return $topic;
    }

    private function group(?string $info = null): Group
    {
        $group = new Group();
        $group->Name = '3A';
        $group->School = $this->school();
        $group->User = $this->user();
        $group->Segment = Segment::AK_5;
        $group->StartYear = 2026;
        $group->NumberStudents = 20;
        $group->Info = $info;

        return $group;
    }

    private function visit(?Group $group, string $date, bool $active = true): Visit
    {
        $visit = new Visit();
        $visit->Date = $date;
        $visit->Topic = $this->topic();
        $visit->Group = $group;
        $visit->Time = null;
        $visit->Rating = null;
        $visit->Status = $active;

        return $visit;
    }

    public function testGetVisitsReturnsAnExtendedCollection(): void
    {
        $this->assertCount(0, $this->group()->getVisits());
    }

    public function testGetFutureVisitsExcludesInactiveVisits(): void
    {
        $this->freezeTime('2026-05-10 12:00:00');
        $group = $this->group();

        $active = $this->visit($group, '2026-05-11');
        $inactive = $this->visit($group, '2026-05-12', false);
        $group->Visits->add($active);
        $group->Visits->add($inactive);

        $this->assertSame([$active], $group->getFutureVisits()->getValues());
    }

    public function testGetFutureVisitsTreatsTodayAsFuture(): void
    {
        $this->freezeTime('2026-05-10 12:00:00');
        $group = $this->group();

        $today = $this->visit($group, '2026-05-10');
        $past = $this->visit($group, '2026-05-09');
        $group->Visits->add($past);
        $group->Visits->add($today);

        $this->assertSame([$today], $group->getFutureVisits()->getValues());
    }

    public function testGetNextVisitReturnsTheFirstFutureVisitInCollectionOrder(): void
    {
        $this->freezeTime('2026-05-10 12:00:00');
        $group = $this->group();

        $later = $this->visit($group, '2026-06-01');
        $sooner = $this->visit($group, '2026-05-20');
        $group->Visits->add($later);
        $group->Visits->add($sooner);

        $this->assertSame($later, $group->getNextVisit());
        $this->assertSame($later, $group->getFutureVisits()->first());
    }

    public function testHasFutureVisit(): void
    {
        $this->freezeTime('2026-05-10 12:00:00');
        $group = $this->group();

        $this->assertFalse($group->hasFutureVisit());

        $group->Visits->add($this->visit($group, '2026-05-11'));
        $this->assertTrue($group->hasFutureVisit());
    }

    public function testGetActiveVisits(): void
    {
        $group = $this->group();
        $active = $this->visit($group, '2026-05-11');
        $inactive = $this->visit($group, '2026-05-12', false);
        $group->Visits->add($active);
        $group->Visits->add($inactive);

        $this->assertSame([$active], $group->getActiveVisits()->getValues());
    }

    public function testGetNotesFlattensTheNotesOfAllVisits(): void
    {
        $group = $this->group();
        $user = $this->user();
        $first = $this->visit($group, '2026-05-11');
        $second = $this->visit($group, '2026-05-12');
        $group->Visits->add($first);
        $group->Visits->add($second);

        $noteA = new Note();
        $noteA->Visit = $first;
        $noteA->User = $user;
        $noteA->Text = 'first note';
        $noteB = new Note();
        $noteB->Visit = $second;
        $noteB->User = $user;
        $noteB->Text = 'second note';

        // Notes has a get-hook that returns a copy, so the backing collection is set directly
        $notesProperty = new \ReflectionProperty(Visit::class, 'Notes');
        $notesProperty->setValue($first, new ExtendedCollection([$noteA]));
        $notesProperty->setValue($second, new ExtendedCollection([$noteB]));

        $this->assertSame([$noteA, $noteB], $group->getNotes()->getValues());
    }

    public function testGetShortInfo(): void
    {
        $this->assertNull($this->group()->getShortInfo());

        $fifty = str_repeat('a', 50);
        $this->assertSame($fifty, $this->group($fifty)->getShortInfo());

        $fiftyOne = str_repeat('a', 51);
        $this->assertSame($fifty . '[...]', $this->group($fiftyOne)->getShortInfo());

        $this->assertSame('short', $this->group('short')->getShortInfo());
    }

    public function testBelongsToSegment(): void
    {
        $group = $this->group();

        $this->assertTrue($group->belongsToSegment(Segment::AK_5));
        $this->assertFalse($group->belongsToSegment(Segment::AK_2));
    }

    public function testGetAndSetSegmentString(): void
    {
        $group = $this->group();

        $this->assertSame('5', $group->getSegmentString());

        $group->setSegmentString('9');
        $this->assertSame(Segment::AK_9, $group->Segment);
    }

    public function testHasStartYear(): void
    {
        $group = $this->group();

        $this->assertTrue($group->hasStartYear(2026));
        $this->assertFalse($group->hasStartYear(2025));
    }

    public function testGetLabelForAnActiveGroup(): void
    {
        $group = $this->group();

        $this->assertSame('[NATU:5] 3A', $group->getLabel());
        $this->assertSame('[NATU:5] 3A', (string) $group);
    }

    public function testGetLabelForAnInactiveGroup(): void
    {
        $group = $this->group();
        $group->Status = false;

        $this->assertSame('[NATU:5] 3A (inaktiv)', $group->getLabel());
        $this->assertFalse($group->Active);
    }
}
