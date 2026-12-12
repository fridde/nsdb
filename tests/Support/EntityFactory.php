<?php

namespace App\Tests\Support;

use App\Entity\CalendarEvent;
use App\Entity\Group;
use App\Entity\Location;
use App\Entity\Note;
use App\Entity\Record;
use App\Entity\School;
use App\Entity\Topic;
use App\Entity\User;
use App\Entity\Visit;
use App\Enums\Segment;
use Carbon\Carbon;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Creates entities with all non-nullable columns filled in.
 */
final class EntityFactory
{
    public static function school(EntityManagerInterface $em, string $id = 'school', int $visitOrder = 1): School
    {
        $school = new School();
        $school->id = $id;
        $school->Name = $id;
        $school->Coordinates = null;
        $school->VisitOrder = $visitOrder;
        $em->persist($school);

        return $school;
    }

    public static function user(EntityManagerInterface $em, string $mail = 'user@example.com', ?School $school = null): User
    {
        $user = new User();
        $user->Mail = $mail;
        $user->FirstName = $mail;
        $user->LastName = null;
        $user->Mobil = null;
        $user->Acronym = null;
        if ($school !== null) {
            $user->School = $school;
        }
        $em->persist($user);

        return $user;
    }

    public static function location(EntityManagerInterface $em, string $name = 'location'): Location
    {
        $location = new Location();
        $location->Name = $name;
        $location->Coordinates = null;
        $location->Description = null;
        $em->persist($location);

        return $location;
    }

    public static function topic(EntityManagerInterface $em, ?Location $location = null, string $shortName = 'topic'): Topic
    {
        $topic = new Topic();
        $topic->ShortName = $shortName;
        $topic->Location = $location ?? self::location($em);
        $topic->Segment = null;
        $topic->LongName = null;
        $topic->Symbol = null;
        $topic->Food = null;
        $topic->Url = null;
        $em->persist($topic);

        return $topic;
    }

    public static function group(
        EntityManagerInterface $em,
        School $school,
        ?User $user = null,
        Segment $segment = Segment::AK_5,
        ?int $startYear = 2026,
        string $name = 'group'
    ): Group {
        $group = new Group();
        $group->Name = $name;
        $group->School = $school;
        $group->User = $user;
        $group->Segment = $segment;
        $group->StartYear = $startYear;
        $group->NumberStudents = 20;
        $group->Info = null;
        $group->Status = true;
        $em->persist($group);

        return $group;
    }

    public static function visit(
        EntityManagerInterface $em,
        Topic $topic,
        string $date = '2026-05-10',
        ?Group $group = null,
        ?string $time = null
    ): Visit {
        $visit = new Visit();
        $visit->Date = $date;
        $visit->Topic = $topic;
        $visit->Group = $group;
        $visit->Time = $time;
        $visit->Rating = null;
        $em->persist($visit);

        return $visit;
    }

    public static function calendarEvent(
        EntityManagerInterface $em,
        string $title = 'event',
        string $startDate = '2026-05-10'
    ): CalendarEvent {
        $event = new CalendarEvent();
        $event->Title = $title;
        $event->StartDate = $startDate;
        $event->EndDate = null;
        $event->Time = null;
        $event->Description = null;
        $event->Location = null;
        $event->Status = true;
        $em->persist($event);

        return $event;
    }

    public static function note(EntityManagerInterface $em, Visit $visit, User $user, string $text = 'note'): Note
    {
        $note = new Note();
        $note->Visit = $visit;
        $note->User = $user;
        $note->Text = $text;
        $em->persist($note);

        return $note;
    }

    public static function record(
        EntityManagerInterface $em,
        string $type,
        array $content = [],
        ?Carbon $created = null
    ): Record {
        $record = new Record($type);
        $record->Content = $content;
        if ($created !== null) {
            $record->Created = $created;
        }
        $em->persist($record);

        return $record;
    }
}
