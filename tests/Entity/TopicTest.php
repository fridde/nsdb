<?php

namespace App\Tests\Entity;

use App\Entity\Location;
use App\Entity\Topic;
use App\Entity\Visit;
use App\Enums\Segment;
use App\Tests\Support\ClockTrait;
use PHPUnit\Framework\TestCase;

class TopicTest extends TestCase
{
    use ClockTrait;

    private function topic(): Topic
    {
        $location = new Location();
        $location->id = 0;
        $location->Name = 'location';

        $topic = new Topic();
        $topic->ShortName = 'Fjäril';
        $topic->Location = $location;
        $topic->Segment = Segment::AK_5;
        $topic->VisitOrder = 2;

        return $topic;
    }

    private function visit(Topic $topic, string $date, bool $active = true): Visit
    {
        $visit = new Visit();
        $visit->Date = $date;
        $visit->Topic = $topic;
        $visit->Group = null;
        $visit->Time = null;
        $visit->Rating = null;
        $visit->Status = $active;

        return $visit;
    }

    public function testGetFutureVisitsIncludesTodayAndIgnoresTheActiveFlag(): void
    {
        $this->freezeTime('2026-05-10 12:00:00');
        $topic = $this->topic();

        $today = $this->visit($topic, '2026-05-10');
        $tomorrow = $this->visit($topic, '2026-05-11', false);
        $yesterday = $this->visit($topic, '2026-05-09');
        foreach ([$yesterday, $today, $tomorrow] as $visit) {
            $topic->Visits->add($visit);
        }

        $this->assertSame([$today, $tomorrow], $topic->getFutureVisits()->getValues());
        $this->assertTrue($topic->hasFutureVisits());
    }

    public function testHasFutureVisitsIsFalseWithoutFutureVisits(): void
    {
        $this->freezeTime('2026-05-10 12:00:00');
        $topic = $this->topic();
        $topic->Visits->add($this->visit($topic, '2026-05-09'));

        $this->assertFalse($topic->hasFutureVisits());
        $this->assertCount(0, $topic->getFutureVisits());
    }

    public function testSymbolNotEmpty(): void
    {
        $topic = $this->topic();

        $this->assertFalse($topic->SymbolNotEmpty);

        $topic->Symbol = '';
        $this->assertTrue($topic->SymbolNotEmpty);

        $topic->Symbol = 'F';
        $this->assertTrue($topic->SymbolNotEmpty);
    }

    public function testGetLongestNameFallsBackToTheShortName(): void
    {
        $topic = $this->topic();

        $this->assertSame('Fjäril', $topic->getLongestName());

        $topic->LongName = 'Fjärilens liv';
        $this->assertSame('Fjärilens liv', $topic->getLongestName());
    }

    public function testSegmentSetterAcceptsEnumStringAndNull(): void
    {
        $topic = $this->topic();

        $topic->Segment = Segment::AK_9;
        $this->assertSame(Segment::AK_9, $topic->Segment);

        $topic->Segment = '2';
        $this->assertSame(Segment::AK_2, $topic->Segment);

        $topic->Segment = 'invalid';
        $this->assertNull($topic->Segment);

        $topic->Segment = Segment::FRI;
        $topic->Segment = null;
        $this->assertNull($topic->Segment);
    }

    public function testGetAndSetSegmentString(): void
    {
        $topic = $this->topic();

        $this->assertSame('5', $topic->getSegmentString());

        $topic->setSegmentString('9');
        $this->assertSame(Segment::AK_9, $topic->Segment);
    }

    public function testToString(): void
    {
        $this->assertSame('[5:2] Fjäril', (string) $this->topic());
    }

    public function testActiveFollowsStatus(): void
    {
        $topic = $this->topic();

        $this->assertTrue($topic->Active);

        $topic->Status = false;
        $this->assertFalse($topic->Active);
    }
}
