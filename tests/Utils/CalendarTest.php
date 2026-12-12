<?php

namespace App\Tests\Utils;

use App\Entity\CalendarEvent;
use App\Entity\Group;
use App\Entity\Location;
use App\Entity\School;
use App\Entity\Topic;
use App\Entity\User;
use App\Entity\Visit;
use App\Enums\Segment;
use App\Settings;
use App\Utils\Calendar;
use Carbon\Carbon;
use Google_Service_Calendar;
use Google_Service_Calendar_Event;
use Google_Service_Calendar_Resource_Events;
use Google\Service\Exception as GoogleServiceException;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

#[AllowMockObjectsWithoutExpectations]
class CalendarTest extends KernelTestCase
{
    private Calendar $calendar;
    private Settings $settings;
    private Google_Service_Calendar_Resource_Events $events;
    private UrlGeneratorInterface $router;

    protected function setUp(): void
    {
        self::bootKernel();

        $this->settings = self::getContainer()->get(Settings::class);
        $this->router = $this->createMock(UrlGeneratorInterface::class);
        $this->router->method('generate')->willReturn('https://example.test/visit/1');

        $googleCalendar = $this->createMock(Google_Service_Calendar::class);
        $this->events = $this->createMock(Google_Service_Calendar_Resource_Events::class);
        $googleCalendar->events = $this->events;

        $calendar = (new \ReflectionClass(Calendar::class))->newInstanceWithoutConstructor();
        \Closure::bind(function (Settings $settings, UrlGeneratorInterface $router, Google_Service_Calendar $googleCalendar) {
            $this->settings = $settings;
            $this->router = $router;
            $this->calendarId = 'test-calendar';
            $this->calendar = $googleCalendar;
        }, $calendar, Calendar::class)($this->settings, $this->router, $googleCalendar);

        $this->calendar = $calendar;
    }

    protected function tearDown(): void
    {
        self::ensureKernelShutdown();
        parent::tearDown();
    }

    private function school(string $id = 'natu'): School
    {
        $school = new School();
        $school->id = $id;
        $school->Name = 'Naturskolan';
        $school->Coordinates = null;
        $school->VisitOrder = 1;

        return $school;
    }

    private function user(?string $mobil = null): User
    {
        $user = new User();
        $user->Mail = 'teacher@example.com';
        $user->FirstName = 'Tina';
        $user->LastName = 'Lärarson';
        $user->Acronym = '1:TL';
        $user->Mobil = $mobil;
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

    private function group(?User $user = null, ?string $info = null): Group
    {
        $group = new Group();
        $group->Name = '3A';
        $group->School = $this->school();
        $group->User = $user ?? $this->user();
        $group->Segment = Segment::AK_5;
        $group->StartYear = 2026;
        $group->NumberStudents = 24;
        $group->Info = $info;

        return $group;
    }

    private function visit(?Group $group = null, ?string $time = null, bool $confirmed = false): Visit
    {
        $visit = new Visit();
        $visit->id = 5;
        $visit->Date = '2026-05-10';
        $visit->Topic = $this->topic();
        $visit->Group = $group;
        $visit->Time = $time;
        $visit->Rating = null;
        $visit->Confirmed = $confirmed;

        return $visit;
    }

    public static function parseTimeProvider(): array
    {
        return [
            'two times' => ['15:20-17:08', [[15, 20], [17, 8]]],
            'single digit' => ['9', [[0, 9]]],
            'whitespace and single digits' => [' 2 -3', [[0, 2], [0, 3]]],
            'empty string' => ['', []],
            'null' => [null, []],
            'trailing dash' => ['15:20-', [[15, 20]]],
            'noise' => ['abc', [[0, 0]]],
            'three parts' => ['10-12-14', [[0, 10], [0, 12], [0, 14]]],
            'colon separated' => ['8:05-12:45', [[8, 5], [12, 45]]],
        ];
    }

    #[DataProvider('parseTimeProvider')]
    public function testParseTime(?string $input, array $expected): void
    {
        $this->assertSame($expected, $this->calendar->parseTime($input));
    }

    public function testCreateEventIdUsesTheBase32PrefixAndZeroPaddedId(): void
    {
        $visit = $this->visit();
        $visit->id = 1;

        $calendarEvent = $this->calendarEvent();
        $calendarEvent->id = 1;

        $this->assertSame('3m00000001', $this->calendar->createEventId($visit));
        $this->assertSame('3300000001', $this->calendar->createEventId($calendarEvent));

        $visit->id = 123456789;
        $this->assertSame('3m123456789', $this->calendar->createEventId($visit));
    }

    public function testCreateEventThrowsWithoutEndAndDuration(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->calendar->createEvent('id', 'title', Carbon::parse('2026-05-10 10:00'));
    }

    public function testCreateEventDoesNotThrowForAnAllDayEvent(): void
    {
        $start = Carbon::parse('2026-05-10 10:00');
        $end = Carbon::parse('2026-05-11 10:00');

        $event = $this->calendar->createEvent('id', 'title', $start, $end, null, [], true);

        $this->assertSame('2026-05-10', $event->getStart()->getDate());
        $this->assertSame('2026-05-12', $event->getEnd()->getDate());
        $this->assertNull($event->getStart()->getDateTime());
    }

    public function testCreateEventWithAnExplicitDuration(): void
    {
        $start = Carbon::parse('2026-05-10 10:00');

        $event = $this->calendar->createEvent('id', 'title', $start, duration: 'PT45M');

        $this->assertSame('2026-05-10T10:00:00+00:00', $event->getStart()->getDateTime());
        $this->assertSame('2026-05-10T10:45:00+00:00', $event->getEnd()->getDateTime());
    }

    public function testCreateEventWithAnExplicitEnd(): void
    {
        $start = Carbon::parse('2026-05-10 10:00');
        $end = Carbon::parse('2026-05-10 12:30');

        $event = $this->calendar->createEvent('id', 'title', $start, $end);

        $this->assertSame('2026-05-10T12:30:00+00:00', $event->getEnd()->getDateTime());
    }

    public function testCreateEventJoinsTheDescriptionWithNewlines(): void
    {
        $event = $this->calendar->createEvent(
            'id',
            'title',
            Carbon::parse('2026-05-10 10:00'),
            duration: 'PT1H',
            description: ['first', 'second', 'third']
        );

        $this->assertSame("first\nsecond\nthird", $event->getDescription());
        $this->assertSame('id', $event->getId());
        $this->assertSame('title', $event->getSummary());
    }

    public function testVisitWithoutTimeUsesTheDefaultTimes(): void
    {
        $event = $this->calendar->createEventForEntity($this->visit($this->group()));

        $this->assertSame('2026-05-10 08:15', Carbon::parse($event->getStart()->getDateTime())->format('Y-m-d H:i'));
        $this->assertSame('2026-05-10 13:30', Carbon::parse($event->getEnd()->getDateTime())->format('Y-m-d H:i'));
    }

    public function testVisitWithTwoTimesUsesThemDirectly(): void
    {
        $event = $this->calendar->createEventForEntity($this->visit($this->group(), '10:00-12:15'));

        $this->assertSame('2026-05-10 10:00', Carbon::parse($event->getStart()->getDateTime())->format('Y-m-d H:i'));
        $this->assertSame('2026-05-10 12:15', Carbon::parse($event->getEnd()->getDateTime())->format('Y-m-d H:i'));
    }

    public function testVisitWithOneTimeUsesTheDefaultDuration(): void
    {
        $event = $this->calendar->createEventForEntity($this->visit($this->group(), '10:00'));

        $this->assertSame('2026-05-10 10:00', Carbon::parse($event->getStart()->getDateTime())->format('Y-m-d H:i'));
        $this->assertSame('2026-05-10 10:30', Carbon::parse($event->getEnd()->getDateTime())->format('Y-m-d H:i'));
    }

    public function testTitleWithoutColleaguesUsesAQuestionMark(): void
    {
        $event = $this->calendar->createEventForEntity($this->visit($this->group()));

        $this->assertSame('[?] Fjäril med 3A från Naturskolan (Tina L)', $event->getSummary());
    }

    public function testTitleJoinsColleagueAcronyms(): void
    {
        $visit = $this->visit($this->group());
        $first = $this->user();
        $first->Acronym = 'A';
        $second = $this->user();
        $second->Acronym = '1:BE';
        $visit->addColleague($first);
        $visit->addColleague($second);

        $event = $this->calendar->createEventForEntity($visit);

        $this->assertSame('[A+BE] Fjäril med 3A från Naturskolan (Tina L)', $event->getSummary());
    }

    public function testTitleForAVisitWithoutAGroup(): void
    {
        $event = $this->calendar->createEventForEntity($this->visit());

        $this->assertSame('[?] Fjäril (Reservtillfälle)', $event->getSummary());
    }

    public function testDescriptionForAConfirmedGroupVisit(): void
    {
        $visit = $this->visit($this->group($this->user('070-123 45 67'), 'Ta med regnkläder'), confirmed: true);

        $description = $this->calendar->createEventForEntity($visit)->getDescription();

        $this->assertStringContainsString('Besök är bekräftat', $description);
        $this->assertStringContainsString('Lärare: Tina Lärarson', $description);
        $this->assertStringContainsString('Årskurs: 5', $description);
        $this->assertStringContainsString('Mobil: +46701234567', $description);
        $this->assertStringContainsString('Mejl: teacher@example.com', $description);
        $this->assertStringContainsString('Klass 3A med 24 elever', $description);
        $this->assertStringContainsString('Extra info från läraren: Ta med regnkläder', $description);
        $this->assertStringContainsString('https://example.test/visit/1', $description);
    }

    public function testDescriptionForAnUnconfirmedVisitWithDefaults(): void
    {
        $visit = $this->visit($this->group());

        $description = $this->calendar->createEventForEntity($visit)->getDescription();

        $this->assertStringContainsString('Besök *INTE* bekräftat', $description);
        $this->assertStringContainsString('Mobil: ', $description);
        $this->assertStringContainsString('Extra info från läraren: -inget-', $description);
    }

    public function testDescriptionForAVisitWithoutAGroupIsEmpty(): void
    {
        $description = $this->calendar->createEventForEntity($this->visit())->getDescription();

        $this->assertSame('', $description);
    }

    private function calendarEvent(): CalendarEvent
    {
        $event = new CalendarEvent();
        $event->Title = 'A calendar event';
        $event->StartDate = '2026-05-10';
        $event->Description = null;

        return $event;
    }

    public function testCalendarEventWithoutTimeBecomesAnAllDayEvent(): void
    {
        $event = $this->calendar->createEventForEntity($this->calendarEvent());

        $this->assertSame('2026-05-10', $event->getStart()->getDate());
        $this->assertSame('2026-05-11', $event->getEnd()->getDate());
        $this->assertSame('A calendar event', $event->getSummary());
        $this->assertSame('', $event->getDescription());
    }

    public function testCalendarEventWithStartAndEndDateKeepsThemForAllDay(): void
    {
        $calendarEvent = $this->calendarEvent();
        $calendarEvent->EndDate = '2026-05-12';

        $event = $this->calendar->createEventForEntity($calendarEvent);

        $this->assertSame('2026-05-10', $event->getStart()->getDate());
        $this->assertSame('2026-05-13', $event->getEnd()->getDate());
    }

    public function testCalendarEventWithTwoTimesIsNotAllDay(): void
    {
        $calendarEvent = $this->calendarEvent();
        $calendarEvent->Time = '10:00-12:15';

        $event = $this->calendar->createEventForEntity($calendarEvent);

        $this->assertSame('2026-05-10 10:00', Carbon::parse($event->getStart()->getDateTime())->format('Y-m-d H:i'));
        $this->assertSame('2026-05-10 12:15', Carbon::parse($event->getEnd()->getDateTime())->format('Y-m-d H:i'));
    }

    public function testCalendarEventWithOneTimeUsesTheEventDuration(): void
    {
        $calendarEvent = $this->calendarEvent();
        $calendarEvent->Time = '10:00';

        $event = $this->calendar->createEventForEntity($calendarEvent);

        $this->assertSame('2026-05-10 10:00', Carbon::parse($event->getStart()->getDateTime())->format('Y-m-d H:i'));
        $this->assertSame('2026-05-10 11:00', Carbon::parse($event->getEnd()->getDateTime())->format('Y-m-d H:i'));
    }

    public function testSyncInsertsTheEvent(): void
    {
        $this->events
            ->expects($this->once())
            ->method('insert')
            ->with('test-calendar', $this->isInstanceOf(Google_Service_Calendar_Event::class));

        $this->calendar->syncEventWithEntity($this->visit());
    }

    public function testSyncUpdatesTheEventWhenGoogleReportsADuplicate(): void
    {
        $this->events
            ->expects($this->once())
            ->method('insert')
            ->willThrowException($this->googleException('duplicate'));
        $this->events
            ->expects($this->once())
            ->method('update')
            ->with('test-calendar', '3m00000005', $this->isInstanceOf(Google_Service_Calendar_Event::class));

        $this->calendar->syncEventWithEntity($this->visit());
    }

    public function testSyncRethrowsOtherGoogleErrors(): void
    {
        $this->events
            ->method('insert')
            ->willThrowException($this->googleException('backendError'));

        $this->expectException(GoogleServiceException::class);

        $this->calendar->syncEventWithEntity($this->visit());
    }

    public function testSyncDeletesAnInactiveEntity(): void
    {
        $visit = $this->visit();
        $visit->Status = false;

        $this->events
            ->expects($this->once())
            ->method('delete')
            ->with('test-calendar', '3m00000005');
        $this->events->expects($this->never())->method('insert');

        $this->calendar->syncEventWithEntity($visit);
    }

    public function testDeleteSwallowsDeletedAndNotFoundErrors(): void
    {
        $this->events
            ->method('delete')
            ->willReturnCallback(function () {
                static $call = 0;
                $call++;
                throw $this->googleException($call === 1 ? 'deleted' : 'notFound');
            });

        $visit = $this->visit();
        $this->calendar->deleteEventForEntity($visit);
        $this->calendar->deleteEventForEntity($visit);

        $this->addToAssertionCount(1);
    }

    public function testDeleteRethrowsOtherErrors(): void
    {
        $this->events
            ->method('delete')
            ->willThrowException($this->googleException('forbidden'));

        $this->expectException(GoogleServiceException::class);

        $this->calendar->deleteEventForEntity($this->visit());
    }

    public function testInsertEventForEntityFallsBackToUpdateOnDuplicate(): void
    {
        $this->events->method('insert')->willThrowException($this->googleException('duplicate'));
        $this->events->expects($this->once())->method('update');

        $this->calendar->insertEventForEntity($this->visit());
    }

    public function testUpdateOrInsertEventSwallowsNonDuplicateErrors(): void
    {
        $this->events->method('insert')->willThrowException($this->googleException('backendError'));
        $this->events->expects($this->never())->method('update');

        $this->calendar->updateOrInsertEventForEntity($this->visit());

        $this->addToAssertionCount(1);
    }

    public function testUpdateEventForEntityUpdatesDirectly(): void
    {
        $this->events
            ->expects($this->once())
            ->method('update')
            ->with('test-calendar', '3m00000005', $this->isInstanceOf(Google_Service_Calendar_Event::class));

        $this->calendar->updateEventForEntity($this->visit());
    }

    private function googleException(string $reason): GoogleServiceException
    {
        return new GoogleServiceException('google error', 400, null, [['reason' => $reason]]);
    }
}
