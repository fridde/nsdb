<?php

namespace App\Tests\Entity;

use App\Entity\Group;
use App\Entity\Location;
use App\Entity\School;
use App\Entity\Topic;
use App\Entity\User;
use App\Entity\Visit;
use App\Enums\Segment;
use App\Security\Role;
use App\Tests\Support\ClockTrait;
use App\Utils\ExtendedCollection;
use Carbon\Carbon;
use PHPUnit\Framework\TestCase;

class UserTest extends TestCase
{
    use ClockTrait;

    private function school(string $id = 'natu'): School
    {
        $school = new School();
        $school->id = $id;
        $school->Name = 'Naturskolan';
        $school->Coordinates = null;
        $school->VisitOrder = 1;

        return $school;
    }

    private function user(?School $school = null): User
    {
        $user = new User();
        $user->Mail = 'Teacher@Example.com ';
        $user->FirstName = 'Tina';
        $user->LastName = 'Lärarson';
        $user->School = $school ?? $this->school();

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

    private function group(User $user, Segment $segment, string $name = '3A', bool $active = true): Group
    {
        $group = new Group();
        $group->Name = $name;
        $group->School = $user->School;
        $group->User = $user;
        $group->Segment = $segment;
        $group->StartYear = 2026;
        $group->NumberStudents = 20;
        $group->Status = $active;

        return $group;
    }

    private function visit(?Group $group, string $date, bool $confirmed = false, bool $active = true): Visit
    {
        $visit = new Visit();
        $visit->Date = $date;
        $visit->Topic = $this->topic();
        $visit->Group = $group;
        $visit->Time = null;
        $visit->Rating = null;
        $visit->Status = $active;
        $visit->Confirmed = $confirmed;

        return $visit;
    }

    private function assignGroups(User $user, Group ...$groups): void
    {
        (new \ReflectionProperty(User::class, 'Groups'))
            ->setValue($user, new ExtendedCollection($groups));
    }

    public function testMailIsTrimmedAndLowercased(): void
    {
        $this->assertSame('teacher@example.com', $this->user()->Mail);
    }

    public function testFullNameAndToString(): void
    {
        $user = $this->user();

        $this->assertSame('Tina Lärarson', $user->FullName);
        $this->assertSame('Tina Lärarson [NATU]', (string) $user);
    }

    public function testNewUserIsPendingAndHasTheUserRole(): void
    {
        $user = $this->user();

        $this->assertSame([Role::USER], $user->getRoles());
        $this->assertTrue($user->hasRole(Role::USER));
        $this->assertFalse($user->hasRole(Role::ACTIVE_USER));
        $this->assertFalse($user->hasAtLeastRole(Role::ACTIVE_USER));
        $this->assertTrue($user->isPending());
        $this->assertTrue($user->Active);

        $user->Status = false;
        $this->assertFalse($user->Active);
    }

    public function testRoleTransitions(): void
    {
        $user = $this->user();

        $user->addRole(Role::ACTIVE_USER);
        $this->assertTrue($user->hasRole(Role::ACTIVE_USER));
        $this->assertTrue($user->hasAtLeastRole(Role::ACTIVE_USER));
        $this->assertFalse($user->isPending());

        $user->addRoles([Role::SCHOOL_ADMIN, Role::SUPER_ADMIN]);
        $this->assertTrue($user->hasAtLeastRole(Role::SUPER_ADMIN));

        $user->removeRole(Role::SUPER_ADMIN);
        $this->assertTrue($user->hasAtLeastRole(Role::SCHOOL_ADMIN));
        $this->assertFalse($user->hasRole(Role::SUPER_ADMIN));

        $user->removeRoles([Role::SCHOOL_ADMIN, Role::ACTIVE_USER]);
        $this->assertSame([Role::USER], $user->getRoles());
        $this->assertTrue($user->isPending());
    }

    public function testAcronymParsingForTheCurrentFormat(): void
    {
        $user = $this->user();

        $this->assertSame('', $user->AcronymLetter);
        $this->assertSame(0, $user->AcronymNumber);
        $this->assertNull($user->getFilteredAcronym());

        $user->Acronym = '1:TL';
        $this->assertSame('TL', $user->AcronymLetter);
        $this->assertSame(1, $user->AcronymNumber);
        $this->assertSame('TL', $user->getFilteredAcronym());
    }

    public function testAcronymParsingForTheLegacyFormat(): void
    {
        $user = $this->user();
        $user->Acronym = 'A';

        $this->assertSame('A', $user->AcronymLetter);
        $this->assertSame(0, $user->AcronymNumber);
        $this->assertSame('A', $user->getFilteredAcronym());
    }

    public function testMobilInPlusFormat(): void
    {
        $user = $this->user();

        $this->assertNull($user->MobilInPlusFormat);
        $this->assertFalse($user->hasMobil());

        $user->Mobil = '+46 70 123 45 67';
        $this->assertSame('+46 70 123 45 67', $user->MobilInPlusFormat);
        $this->assertTrue($user->hasMobil());

        $user->Mobil = '070-123 45 67';
        $this->assertSame('+46701234567', $user->MobilInPlusFormat);
    }

    public function testGetActiveGroups(): void
    {
        $user = $this->user();
        $active = $this->group($user, Segment::AK_5, '3A');
        $inactive = $this->group($user, Segment::AK_5, '3B', false);
        $this->assignGroups($user, $active, $inactive);

        $this->assertSame([$active, $inactive], $user->getGroups()->getValues());
        $this->assertSame([$active], $user->getActiveGroups()->getValues());
    }

    public function testGetSegmentUsesTheFirstGroup(): void
    {
        $user = $this->user();
        $this->assertNull($user->getSegment());

        $this->assignGroups(
            $user,
            $this->group($user, Segment::AK_5, '3A'),
            $this->group($user, Segment::AK_2, '2A')
        );

        $this->assertSame(Segment::AK_5, $user->getSegment());
    }

    public function testHasActiveGroupInSegment(): void
    {
        $user = $this->user();
        $this->assignGroups(
            $user,
            $this->group($user, Segment::AK_5, '3A'),
            $this->group($user, Segment::AK_2, '2A', false)
        );

        $this->assertTrue($user->hasActiveGroupInSegment(Segment::AK_5));
        $this->assertFalse($user->hasActiveGroupInSegment(Segment::AK_2));
        $this->assertFalse($user->hasActiveGroupInSegment(Segment::AK_9));
    }

    public function testGetNextVisitSortsAcrossGroups(): void
    {
        $this->freezeTime('2026-05-10 12:00:00');
        $user = $this->user();
        $first = $this->group($user, Segment::AK_5, '3A');
        $second = $this->group($user, Segment::AK_2, '2A');
        $this->assignGroups($user, $first, $second);

        $later = $this->visit($first, '2026-06-01');
        $sooner = $this->visit($second, '2026-05-20');
        $first->Visits->add($later);
        $second->Visits->add($sooner);

        $this->assertSame($sooner, $user->getNextVisit());
        $this->assertTrue($user->nextVisitIsBefore(Carbon::parse('2026-05-21')));
        $this->assertFalse($user->nextVisitIsBefore(Carbon::parse('2026-05-20')));
    }

    public function testNextVisitIsNullWithoutGroups(): void
    {
        $user = $this->user();

        $this->assertNull($user->getNextVisit());
        $this->assertFalse($user->nextVisitIsBefore(Carbon::now()));
        $this->assertFalse($user->hasGroupWithFutureVisit());
    }

    public function testHasGroupWithFutureVisit(): void
    {
        $this->freezeTime('2026-05-10 12:00:00');
        $user = $this->user();
        $group = $this->group($user, Segment::AK_5);
        $this->assignGroups($user, $group);

        $this->assertFalse($user->hasGroupWithFutureVisit());

        $group->Visits->add($this->visit($group, '2026-05-11'));
        $this->assertTrue($user->hasGroupWithFutureVisit());
    }

    public function testGetFutureVisitsIsSortedAcrossGroups(): void
    {
        $this->freezeTime('2026-05-10 12:00:00');
        $user = $this->user();
        $first = $this->group($user, Segment::AK_5, '3A');
        $second = $this->group($user, Segment::AK_2, '2A');
        $this->assignGroups($user, $first, $second);

        $juneFirst = $this->visit($first, '2026-06-01');
        $mayFirst = $this->visit($first, '2026-05-20');
        $maySecond = $this->visit($second, '2026-05-21');
        $past = $this->visit($second, '2026-05-09');
        foreach ([$juneFirst, $mayFirst, $past] as $visit) {
            $first->Visits->add($visit);
        }
        $second->Visits->add($maySecond);
        $second->Visits->add($past);

        $this->assertSame([$mayFirst, $maySecond, $juneFirst], $user->getFutureVisits()->getValues());
    }

    public function testGetFutureVisitsUntilAndUnconfirmed(): void
    {
        $this->freezeTime('2026-05-10 12:00:00');
        $user = $this->user();
        $group = $this->group($user, Segment::AK_5);
        $this->assignGroups($user, $group);

        $may20 = $this->visit($group, '2026-05-20', true);
        $may25 = $this->visit($group, '2026-05-25');
        $june01 = $this->visit($group, '2026-06-01');
        foreach ([$may20, $may25, $june01] as $visit) {
            $group->Visits->add($visit);
        }

        $until = Carbon::parse('2026-05-31');

        $this->assertSame([$may20, $may25], $user->getFutureVisitsUntil($until)->getValues());
        $this->assertSame([$may25], $user->getUnconfirmedFutureVisitsUntil($until)->getValues());
    }

    public function testGetAllVisitsIncludesPastVisits(): void
    {
        $user = $this->user();
        $group = $this->group($user, Segment::AK_5);
        $this->assignGroups($user, $group);

        $past = $this->visit($group, '2026-01-01');
        $future = $this->visit($group, '2026-12-01');
        $group->Visits->add($past);
        $group->Visits->add($future);

        $this->assertSame([$past, $future], $user->getAllVisits()->getValues());
    }

    public function testSecurityUserInterfaceMethods(): void
    {
        $user = $this->user();

        $this->assertSame('teacher@example.com', $user->getUserIdentifier());
        $this->assertSame('teacher@example.com', $user->getUsername());
        $this->assertNull($user->getPassword());
        $this->assertNull($user->getSalt());

        $user->eraseCredentials();
        $this->assertSame('teacher@example.com', $user->getUserIdentifier());
    }

    public function testGetCreatedReturnsACarbonInstance(): void
    {
        $this->freezeTime('2026-05-10 12:00:00');
        $user = new User();

        $this->assertInstanceOf(Carbon::class, $user->getCreated());
        $this->assertSame('2026-05-10 12:00:00', $user->getCreated()->toDateTimeString());
    }
}
