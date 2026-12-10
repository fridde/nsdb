<?php

namespace App\Tests\Controller;

use App\Controller\Admin\Tool\ToolController;
use App\Entity\Location;
use App\Entity\School;
use App\Entity\Topic;
use App\Entity\User;
use App\Entity\Visit;
use Carbon\Carbon;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;

class VisualCalendarVisitPersistTest extends KernelTestCase
{
    private EntityManagerInterface $em;
    private ToolController $controller;

    protected function setUp(): void
    {
        self::bootKernel();
        $container = self::getContainer();

        $this->em = $container->get('doctrine.orm.entity_manager');
        $this->em->getConfiguration()->setUseSchemaEditorApi(true);
        $tool = new SchemaTool($this->em);
        $tool->dropDatabase();
        $tool->createSchema($this->em->getMetadataFactory()->getAllMetadata());

        $this->controller = $container->get(ToolController::class);
    }

    private function location(): Location
    {
        $location = new Location();
        $location->Name = 'Testlokalen';
        $location->Coordinates = null;
        $location->Description = null;
        $this->em->persist($location);

        return $location;
    }

    private function school(): School
    {
        $school = new School();
        $school->id = School::NATURSKOLAN;
        $school->Name = School::NATURSKOLAN;
        $school->Coordinates = null;
        $school->VisitOrder = 1;
        $this->em->persist($school);

        return $school;
    }

    /**
     * @return list<User>
     */
    private function colleagues(School $school, int $count): array
    {
        $users = [];
        for ($i = 0; $i < $count; $i++) {
            $user = new User();
            $user->Mail = 'colleague' . $i . '@example.com';
            $user->FirstName = 'Colleague';
            $user->LastName = (string) $i;
            $user->Acronym = chr(65 + $i);
            $user->School = $school;
            $this->em->persist($user);
            $users[] = $user;
        }

        $this->em->flush();

        return $users;
    }

    private function topic(float $colleaguesPerGroup): Topic
    {
        $topic = new Topic();
        $topic->ShortName = 'Fjäril';
        $topic->ColleaguesPerGroup = $colleaguesPerGroup;
        $topic->Location = $this->location();
        $this->em->persist($topic);
        $this->em->flush();

        return $topic;
    }

    private function expectedDate(): string
    {
        return Carbon::today()->addMonths(6)->setISODate(Carbon::today()->addMonths(6)->year, 3, 4)->toDateString();
    }

    private function persist(array $payload): JsonResponse
    {
        $request = Request::create(
            '/admin/convert-visual-calendar/persist',
            'POST',
            [],
            [],
            [],
            ['CONTENT_TYPE' => 'application/json'],
            json_encode($payload)
        );

        return $this->controller->persistVisualCalendarVisits($request, $this->em);
    }

    public function testItCreatesTheRoundedNumberOfVisitsWithAllColleagues(): void
    {
        $school = $this->school();
        $users = $this->colleagues($school, 3);
        $topic = $this->topic(2.0);

        $response = $this->persist([
            'mapping' => json_encode(['blue-blue' => ['type' => 'topic', 'topic_id' => $topic->id]]),
            'source' => json_encode([
                '03-03.jpg' => 'blue-blue',
                '03-08.jpg' => 'blue-blue',
                '03-13.jpg' => 'blue-blue',
            ]),
            'overrides' => json_encode([]),
        ]);

        self::assertSame(200, $response->getStatusCode());
        self::assertSame(2, json_decode($response->getContent(), true)['created']);

        $visits = $this->em->getRepository(Visit::class)->findAll();
        self::assertCount(2, $visits);
        foreach ($visits as $visit) {
            self::assertSame($this->expectedDate(), $visit->Date);
            self::assertSame($topic->id, $visit->Topic->id);
            $mails = $visit->Colleagues->map(fn(User $u) => $u->Mail)->getValues();
            sort($mails);
            self::assertSame(array_map(fn(User $u) => $u->Mail, $users), $mails);
        }
    }

    public function testAnOverrideDecidesTheNumberOfVisits(): void
    {
        $school = $this->school();
        $this->colleagues($school, 3);
        $topic = $this->topic(2.0);

        $response = $this->persist([
            'mapping' => json_encode(['blue-blue' => ['type' => 'topic', 'topic_id' => $topic->id]]),
            'source' => json_encode([
                '03-03.jpg' => 'blue-blue',
                '03-08.jpg' => 'blue-blue',
                '03-13.jpg' => 'blue-blue',
            ]),
            'overrides' => json_encode([$this->expectedDate() . '|' . $topic->id => 5]),
        ]);

        self::assertSame(200, $response->getStatusCode());
        self::assertSame(5, json_decode($response->getContent(), true)['created']);
        self::assertCount(5, $this->em->getRepository(Visit::class)->findAll());
    }

    public function testOtherValuesCreateNoVisits(): void
    {
        $school = $this->school();
        $this->colleagues($school, 1);

        $response = $this->persist([
            'mapping' => json_encode(['blue-blue' => ['type' => 'other', 'text' => 'Eget']]),
            'source' => json_encode(['03-03.jpg' => 'blue-blue']),
            'overrides' => json_encode([]),
        ]);

        self::assertSame(200, $response->getStatusCode());
        self::assertSame(0, json_decode($response->getContent(), true)['created']);
        self::assertCount(0, $this->em->getRepository(Visit::class)->findAll());
    }

    public function testAMissingSourceIsRejected(): void
    {
        $response = $this->persist([
            'mapping' => json_encode([]),
            'source' => '',
            'overrides' => json_encode([]),
        ]);

        self::assertSame(400, $response->getStatusCode());
        self::assertArrayHasKey('error', json_decode($response->getContent(), true));
    }
}
