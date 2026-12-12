<?php

namespace App\Tests\EventSubscriber;

use App\Entity\Record;
use App\Tests\Support\DatabaseTestCase;
use App\Tests\Support\EntityFactory;

class EntityObserverTest extends DatabaseTestCase
{
    /**
     * @return list<Record>
     */
    private function records(): array
    {
        return $this->em->getRepository(Record::class)->findBy([], ['id' => 'ASC']);
    }

    private function latestRecord(): Record
    {
        $records = $this->records();

        return array_last($records);
    }

    public function testCreatingAVisitCreatesAVisitCreatedRecord(): void
    {
        $topic = EntityFactory::topic($this->em, null, 'Fjäril');
        $visit = EntityFactory::visit($this->em, $topic, '2026-05-10');

        $this->em->flush();

        $records = $this->records();
        $this->assertCount(1, $records);
        $record = $records[0];
        $this->assertSame('visit_created', $record->Type);
        $this->assertSame($visit->id, $record->getFromContent('visit'));
        $this->assertNull($record->getFromContent('old_value'));
        $this->assertNull($record->User);
    }

    public function testCreatingACalendarEventCreatesACalendarEventCreatedRecord(): void
    {
        $event = EntityFactory::calendarEvent($this->em);

        $this->em->flush();

        $record = $this->latestRecord();
        $this->assertSame('calendarevent_created', $record->Type);
        $this->assertSame($event->id, $record->getFromContent('calendarevent'));
    }

    public function testCreatingAUserCreatesAUserCreatedRecord(): void
    {
        $school = EntityFactory::school($this->em);
        $user = EntityFactory::user($this->em, 'someone@example.com', $school);

        $this->em->flush();

        $record = $this->latestRecord();
        $this->assertSame('user_created', $record->Type);
        $this->assertSame($user->id, $record->getFromContent('user'));
    }

    /**
     * Group is not annotated with RunOnCreation (only its properties are watched),
     * so creating one intentionally produces no record.
     */
    public function testCreatingAGroupCreatesNoRecord(): void
    {
        $school = EntityFactory::school($this->em);
        EntityFactory::group($this->em, $school);

        $this->em->flush();

        $this->assertSame([], $this->records());
    }

    public function testCreatingANoteCreatesANoteCreatedRecord(): void
    {
        $school = EntityFactory::school($this->em);
        $user = EntityFactory::user($this->em, 'teacher@example.com', $school);
        $topic = EntityFactory::topic($this->em);
        $visit = EntityFactory::visit($this->em, $topic);
        $note = EntityFactory::note($this->em, $visit, $user, 'a note');

        $this->em->flush();

        $notes = array_values(array_filter(
            $this->records(),
            fn(Record $record) => $record->Type === 'note_created'
        ));
        $this->assertCount(1, $notes);
        $this->assertSame($note->id, $notes[0]->getFromContent('note'));
    }

    public function testEntitiesWithoutTheAttributeCreateNoRecord(): void
    {
        EntityFactory::school($this->em);

        $this->em->flush();

        $this->assertSame([], $this->records());
    }

    public function testTheRecordIsPersistedOnlyOnce(): void
    {
        $topic = EntityFactory::topic($this->em);
        EntityFactory::visit($this->em, $topic);

        $this->em->flush();
        $this->assertCount(1, $this->records());

        $this->em->flush();
        $this->assertCount(1, $this->records());
    }

    public function testEveryAnnotatedEntityGetsItsOwnRecord(): void
    {
        $school = EntityFactory::school($this->em);
        $user = EntityFactory::user($this->em, 'teacher@example.com', $school);
        $group = EntityFactory::group($this->em, $school, $user);
        $topic = EntityFactory::topic($this->em);
        $visit = EntityFactory::visit($this->em, $topic, '2026-05-10', $group);
        EntityFactory::calendarEvent($this->em);
        EntityFactory::note($this->em, $visit, $user);

        $this->em->flush();

        $types = array_map(fn(Record $record) => $record->Type, $this->records());
        sort($types);

        $this->assertSame(
            ['calendarevent_created', 'note_created', 'user_created', 'visit_created'],
            $types
        );
    }
}
