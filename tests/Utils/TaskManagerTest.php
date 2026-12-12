<?php

namespace App\Tests\Utils;

use App\Entity\CalendarEvent;
use App\Entity\Record;
use App\Entity\Visit;
use App\Settings;
use App\Tests\Support\ClockTrait;
use App\Tests\Support\DatabaseTestCase;
use App\Tests\Support\EntityFactory;
use App\Utils\Calendar;
use App\Utils\RepoContainer;
use App\Utils\TaskManager;
use Carbon\Carbon;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use ReflectionMethod;

#[AllowMockObjectsWithoutExpectations]
class TaskManagerTest extends DatabaseTestCase
{
    use ClockTrait;

    private Settings $settings;
    private Calendar $calendar;

    protected function setUp(): void
    {
        parent::setUp();

        $this->settings = self::getContainer()->get(Settings::class);
        $this->calendar = $this->createMock(Calendar::class);
    }

    private function manager(): TaskManager
    {
        return new TaskManager($this->settings, new RepoContainer($this->em), $this->calendar);
    }

    /**
     * @return list<Record>
     */
    private function recordsOfType(string $type): array
    {
        return $this->em->getRepository(Record::class)->findBy(['Type' => $type], ['id' => 'ASC']);
    }

    private function clearRecords(): void
    {
        $this->em->createQuery('DELETE App\Entity\Record r')->execute();
    }

    public function testGetTaskNamesAndMethodDiscovery(): void
    {
        $manager = $this->manager();

        $this->assertSame(['update_calendar'], $manager->getTaskNames());
        $this->assertSame(['update_calendar'], array_keys($manager->getTaskToMethods()));

        $method = $manager->getMethodForTask('update_calendar');
        $this->assertInstanceOf(ReflectionMethod::class, $method);
        $this->assertSame('updateCalendar', $method->getName());
    }

    public function testGetLastExecutionDefaultsTo1900(): void
    {
        $last = $this->manager()->getLastExecution('update_calendar');

        $this->assertSame('1900-01-01 00:00:00', $last->toDateTimeString());
    }

    public function testGetLastExecutionReturnsTheNewestRecordOfTheTaskType(): void
    {
        EntityFactory::record($this->em, 'update_calendar', [], Carbon::parse('2026-05-01 10:00:00'));
        EntityFactory::record($this->em, 'update_calendar', [], Carbon::parse('2026-05-03 10:00:00'));
        EntityFactory::record($this->em, 'update_calendar', [], Carbon::parse('2026-05-02 10:00:00'));
        $this->em->flush();

        $last = $this->manager()->getLastExecution('update_calendar');

        $this->assertSame('2026-05-03 10:00:00', $last->toDateTimeString());
    }

    public function testGetLastExecutionIsCached(): void
    {
        $manager = $this->manager();
        $first = $manager->getLastExecution('update_calendar');

        EntityFactory::record($this->em, 'update_calendar', [], Carbon::parse('2026-05-01 10:00:00'));
        $this->em->flush();

        $this->assertSame($first, $manager->getLastExecution('update_calendar'));

        $fresh = $this->manager()->getLastExecution('update_calendar');
        $this->assertSame('2026-05-01 10:00:00', $fresh->toDateTimeString());
    }

    public function testLongEnoughSinceLastExecution(): void
    {
        $this->freezeTime('2026-05-10 12:00:00');

        EntityFactory::record(
            $this->em,
            'update_calendar',
            [],
            Carbon::parse('2026-05-10 11:57:00') // 3 minutes ago, frequency is PT2M
        );
        $this->em->flush();

        $this->assertTrue($this->manager()->longEnoughSinceLastExecution('update_calendar'));
    }

    public function testLongEnoughSinceLastExecutionIsFalseForARecentRun(): void
    {
        $this->freezeTime('2026-05-10 12:00:00');

        EntityFactory::record(
            $this->em,
            'update_calendar',
            [],
            Carbon::parse('2026-05-10 11:59:00') // 1 minute ago
        );
        $this->em->flush();

        $this->assertFalse($this->manager()->longEnoughSinceLastExecution('update_calendar'));
    }

    public function testLongEnoughSinceLastExecutionIsFalseAtTheExactBoundary(): void
    {
        $this->freezeTime('2026-05-10 12:00:00');

        EntityFactory::record(
            $this->em,
            'update_calendar',
            [],
            Carbon::parse('2026-05-10 11:58:00') // exactly the frequency ago
        );
        $this->em->flush();

        $this->assertFalse($this->manager()->longEnoughSinceLastExecution('update_calendar'));
    }

    public function testCollectUpdatableEntityIdsForVisits(): void
    {
        $topic = EntityFactory::topic($this->em);
        $visit = EntityFactory::visit($this->em, $topic);
        $this->em->flush();

        EntityFactory::record($this->em, 'visit_created', ['visit' => $visit->id]);
        $this->em->flush();

        $ids = $this->manager()->collectUpdatableEntityIds(Visit::class);

        $this->assertSame([$visit->id], $ids);
    }

    public function testCollectUpdatableEntityIdsDeduplicatesRepeatedRecords(): void
    {
        $topic = EntityFactory::topic($this->em);
        $visit = EntityFactory::visit($this->em, $topic);
        $this->em->flush();

        EntityFactory::record($this->em, 'visit_created', ['visit' => $visit->id]);
        EntityFactory::record($this->em, 'visit_date_changed', ['visit' => $visit->id, 'old_value' => '2026-05-01']);
        $this->em->flush();

        $this->assertSame([$visit->id], $this->manager()->collectUpdatableEntityIds(Visit::class));
    }

    public function testCollectUpdatableEntityIdsOnlyUsesRelevantRecordTypes(): void
    {
        $topic = EntityFactory::topic($this->em);
        $first = EntityFactory::visit($this->em, $topic);
        $second = EntityFactory::visit($this->em, $topic);
        $this->em->flush();
        $this->clearRecords();

        EntityFactory::record($this->em, 'visit_created', ['visit' => $first->id]);
        EntityFactory::record($this->em, 'note_created', ['visit' => $second->id]);
        $this->em->flush();

        $this->assertSame([$first->id], $this->manager()->collectUpdatableEntityIds(Visit::class));
    }

    public function testCollectUpdatableEntityIdsRespectsTheLastExecutionBoundary(): void
    {
        $topic = EntityFactory::topic($this->em);
        $visit = EntityFactory::visit($this->em, $topic);
        $included = EntityFactory::visit($this->em, $topic);
        $this->em->flush();
        $this->clearRecords();

        $boundary = Carbon::parse('2026-05-10 12:00:00');
        EntityFactory::record($this->em, 'update_calendar', [], $boundary);
        EntityFactory::record($this->em, 'visit_created', ['visit' => $visit->id], $boundary->copy()->subSecond());
        EntityFactory::record($this->em, 'visit_created', ['visit' => $included->id], $boundary->copy());
        $this->em->flush();

        $this->assertSame([$included->id], $this->manager()->collectUpdatableEntityIds(Visit::class));
    }

    public function testCollectUpdatableEntityIdsExpandsGroupRecordsToVisits(): void
    {
        $school = EntityFactory::school($this->em);
        $user = EntityFactory::user($this->em, 'teacher@example.com', $school);
        $group = EntityFactory::group($this->em, $school, $user);
        $topic = EntityFactory::topic($this->em);
        $first = EntityFactory::visit($this->em, $topic, '2026-05-10', $group);
        $second = EntityFactory::visit($this->em, $topic, '2026-05-11', $group);
        $this->em->flush();
        $this->clearRecords();

        EntityFactory::record($this->em, 'group_name_changed', ['group' => $group->id, 'old_value' => 'old']);
        $this->em->flush();
        $this->em->clear();

        $ids = $this->manager()->collectUpdatableEntityIds(\App\Entity\Group::class);
        sort($ids);

        $this->assertSame([$first->id, $second->id], $ids);
    }

    public function testCollectUpdatableEntityIdsExpandsUserRecordsToVisits(): void
    {
        $school = EntityFactory::school($this->em);
        $user = EntityFactory::user($this->em, 'teacher@example.com', $school);
        $group = EntityFactory::group($this->em, $school, $user);
        $topic = EntityFactory::topic($this->em);
        $visit = EntityFactory::visit($this->em, $topic, '2026-05-10', $group);
        $this->em->flush();
        $this->clearRecords();

        EntityFactory::record($this->em, 'user_mail_changed', ['user' => $user->id, 'old_value' => 'old']);
        $this->em->flush();
        $this->em->clear();

        $this->assertSame([$visit->id], $this->manager()->collectUpdatableEntityIds(\App\Entity\User::class));
    }

    public function testCollectUpdatableEntityIdsForCalendarEvents(): void
    {
        $event = EntityFactory::calendarEvent($this->em);
        $this->em->flush();
        $this->clearRecords();

        EntityFactory::record($this->em, 'calendarevent_created', ['calendarevent' => $event->id]);
        $this->em->flush();

        $this->assertSame([$event->id], $this->manager()->collectUpdatableEntityIds(CalendarEvent::class));
    }

    public function testUpdateCalendarReturnsNullWithoutRecords(): void
    {
        $this->calendar->expects($this->never())->method('syncEventWithEntity');

        $this->assertNull($this->manager()->updateCalendar());
    }

    public function testUpdateCalendarSyncsEveryDistinctEntityOnce(): void
    {
        $topic = EntityFactory::topic($this->em);
        $first = EntityFactory::visit($this->em, $topic);
        $second = EntityFactory::visit($this->em, $topic);
        $event = EntityFactory::calendarEvent($this->em);
        $this->em->flush();
        $this->clearRecords();

        EntityFactory::record($this->em, 'visit_created', ['visit' => $first->id]);
        EntityFactory::record($this->em, 'visit_date_changed', ['visit' => $first->id, 'old_value' => 'x']);
        EntityFactory::record($this->em, 'visit_confirmed_changed', ['visit' => $second->id, 'old_value' => false]);
        EntityFactory::record($this->em, 'calendarevent_title_changed', ['calendarevent' => $event->id, 'old_value' => 'old']);
        $this->em->flush();

        $synced = [];
        $this->calendar
            ->expects($this->exactly(3))
            ->method('syncEventWithEntity')
            ->willReturnCallback(function ($entity) use (&$synced) {
                $synced[] = [$entity::class, $entity->id];
            });

        $result = $this->manager()->updateCalendar();

        $this->assertSame([
            Visit::class => [$first->id, $second->id],
            CalendarEvent::class => [$event->id],
        ], $result);

        $this->assertEqualsCanonicalizing([
            [Visit::class, $first->id],
            [Visit::class, $second->id],
            [CalendarEvent::class, $event->id],
        ], $synced);
    }

    public function testExecuteWritesARecordWithTheResultArray(): void
    {
        $topic = EntityFactory::topic($this->em);
        $visit = EntityFactory::visit($this->em, $topic);
        $this->em->flush();
        $this->clearRecords();

        EntityFactory::record($this->em, 'visit_created', ['visit' => $visit->id]);
        $this->em->flush();

        $this->calendar->expects($this->once())->method('syncEventWithEntity');

        $this->manager()->execute('update_calendar');

        $records = $this->recordsOfType('update_calendar');
        $this->assertCount(1, $records);
        $this->assertSame([Visit::class => [$visit->id]], $records[0]->Content);
    }

    public function testExecuteWritesNoRecordWhenThereIsNothingToDo(): void
    {
        $this->calendar->expects($this->never())->method('syncEventWithEntity');

        $this->manager()->execute('update_calendar');

        $this->assertSame([], $this->recordsOfType('update_calendar'));
    }
}
