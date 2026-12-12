<?php

namespace App\Tests\EventSubscriber;

use App\Entity\Record;
use App\Entity\User;
use App\Tests\Support\DatabaseTestCase;
use App\Tests\Support\EntityFactory;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;

class UpdateSubscriberTest extends DatabaseTestCase
{
    /**
     * @return list<Record>
     */
    private function records(): array
    {
        return $this->em->getRepository(Record::class)->findBy([], ['id' => 'ASC']);
    }

    private function clearRecords(): void
    {
        $this->em->createQuery('DELETE App\Entity\Record r')->execute();
    }

    /**
     * @return array<string, Record>
     */
    private function recordsByType(): array
    {
        $byType = [];
        foreach ($this->records() as $record) {
            $byType[$record->Type] = $record;
        }

        return $byType;
    }

    public function testAScalarChangeCreatesARecordWithTheOldValue(): void
    {
        $school = EntityFactory::school($this->em);
        $user = EntityFactory::user($this->em, 'teacher@example.com', $school);
        $this->em->flush();
        $this->clearRecords();

        $this->em->refresh($user);
        $user->FirstName = 'New name';
        $this->em->flush();

        $records = $this->records();
        $this->assertCount(1, $records);
        $this->assertSame('user_firstname_changed', $records[0]->Type);
        $this->assertSame($user->id, $records[0]->getFromContent('user'));
        $this->assertSame('teacher@example.com', $records[0]->getFromContent('old_value'));
    }

    public function testAnAssociativeChangeStoresTheOldEntityId(): void
    {
        $school = EntityFactory::school($this->em);
        $user = EntityFactory::user($this->em, 'teacher@example.com', $school);
        $groupA = EntityFactory::group($this->em, $school, $user, name: '3A');
        $groupB = EntityFactory::group($this->em, $school, $user, name: '3B');
        $topic = EntityFactory::topic($this->em);
        $visit = EntityFactory::visit($this->em, $topic, '2026-05-10', $groupA);
        $this->em->flush();
        $this->clearRecords();

        $this->em->refresh($visit);
        $visit->Group = $groupB;
        $this->em->flush();

        $records = $this->records();
        $this->assertCount(1, $records);
        $this->assertSame('visit_group_changed', $records[0]->Type);
        $this->assertSame($visit->id, $records[0]->getFromContent('visit'));
        $this->assertSame($groupA->id, $records[0]->getFromContent('old_value'));
    }

    public function testACollectionChangeCreatesARecordWithoutAnOldValue(): void
    {
        $school = EntityFactory::school($this->em);
        $user = EntityFactory::user($this->em, 'teacher@example.com', $school);
        $colleague = EntityFactory::user($this->em, 'colleague@example.com', $school);
        $topic = EntityFactory::topic($this->em);
        $visit = EntityFactory::visit($this->em, $topic);
        $this->em->flush();
        $this->clearRecords();

        $this->em->refresh($visit);
        $visit->addColleague($colleague);
        // A collection update alone does not trigger preUpdate, so change a scalar too.
        $visit->Confirmed = true;
        $this->em->flush();

        $records = $this->recordsByType();

        $this->assertArrayHasKey('visit_colleagues_changed', $records);
        $this->assertArrayNotHasKey('old_value', $records['visit_colleagues_changed']->Content);
        $this->assertSame($visit->id, $records['visit_colleagues_changed']->getFromContent('visit'));

        $this->assertArrayHasKey('visit_confirmed_changed', $records);
        $this->assertFalse($records['visit_confirmed_changed']->getFromContent('old_value'));
    }

    public function testTheUserFromTheSecurityTokenIsAttachedToTheRecord(): void
    {
        $school = EntityFactory::school($this->em);
        $user = EntityFactory::user($this->em, 'editor@example.com', $school);
        $this->em->flush();
        $this->clearRecords();

        $tokenStorage = self::getContainer()->get('security.token_storage');
        $tokenStorage->setToken(new UsernamePasswordToken($user, 'main', $user->getRoles()));

        EntityFactory::calendarEvent($this->em);
        $this->em->flush();

        $records = $this->records();
        $this->assertCount(1, $records);
        $this->assertSame('calendarevent_created', $records[0]->Type);
        $this->assertInstanceOf(User::class, $records[0]->User);
        $this->assertSame($user->id, $records[0]->User->id);
    }

    public function testChangingAPropertyWithoutTheAttributeCreatesNoRecord(): void
    {
        $school = EntityFactory::school($this->em, 'natu');
        $this->em->flush();
        $this->clearRecords();

        $this->em->refresh($school);
        $school->Name = 'Renamed';
        $this->em->flush();

        $this->assertSame([], $this->records());
    }

    public function testRemovingAnEntityCreatesNoRecord(): void
    {
        $school = EntityFactory::school($this->em);
        $user = EntityFactory::user($this->em, 'teacher@example.com', $school);
        $topic = EntityFactory::topic($this->em);
        $visit = EntityFactory::visit($this->em, $topic);
        $note = EntityFactory::note($this->em, $visit, $user);
        $this->em->flush();
        $this->clearRecords();

        $this->em->remove($note);
        $this->em->flush();

        $this->assertSame([], $this->records());
    }

    public function testFlushingWithoutChangesCreatesNoRecord(): void
    {
        EntityFactory::school($this->em);
        $this->em->flush();
        $this->clearRecords();

        $this->em->flush();

        $this->assertSame([], $this->records());
    }
}
