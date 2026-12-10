<?php

namespace App\Tests\Controller;

use App\Controller\Admin\Tool\ToolController;
use App\Entity\Location;
use App\Entity\School;
use App\Entity\Topic;
use App\Entity\User;
use App\Settings;
use Carbon\Carbon;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;

class VisualCalendarStatusDiffTest extends KernelTestCase
{
    private EntityManagerInterface $em;
    private ToolController $controller;
    private string $statusDir;
    private string $statusFile;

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
        $this->statusDir = $container->get(Settings::class)->getProjectDir() . '/data/pluppkalender';
        $this->statusFile = $this->statusDir . '/9999-12-31_23-59-59.json';

        if (!is_dir($this->statusDir)) {
            mkdir($this->statusDir, 0777, true);
        }
        file_put_contents($this->statusFile, "[]\n");
    }

    protected function tearDown(): void
    {
        if (file_exists($this->statusFile)) {
            unlink($this->statusFile);
        }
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

    private function topic(): Topic
    {
        $topic = new Topic();
        $topic->ShortName = 'Fjäril';
        $topic->ColleaguesPerGroup = 2.0;
        $topic->Location = $this->location();
        $this->em->persist($topic);
        $this->em->flush();

        return $topic;
    }

    private function expectedDate(int $isoDayOfWeek): string
    {
        $date = Carbon::today()->addMonths(6);

        return $date->setISODate($date->year, 3, $isoDayOfWeek)->toDateString();
    }

    private function diff(array $payload): JsonResponse
    {
        $request = Request::create(
            '/admin/convert-visual-calendar/diff',
            'POST',
            [],
            [],
            [],
            ['CONTENT_TYPE' => 'application/json'],
            json_encode($payload)
        );

        return $this->controller->diffVisualCalendarStatus($request, self::getContainer()->get(Settings::class));
    }

    public function testItReportsWhatChangedAgainstTheLatestStatusFile(): void
    {
        $school = $this->school();
        $users = $this->colleagues($school, 4);
        $topic = $this->topic();
        $thursday = $this->expectedDate(4);
        $monday = $this->expectedDate(1);

        file_put_contents($this->statusFile, json_encode([
            [$thursday, $users[0]->id, ['topic' => $topic->id]],
            [$thursday, $users[1]->id, ['other' => 'Utflykt']],
            [$thursday, $users[2]->id, ['topic' => $topic->id]],
            ['2026-01-05', $users[0]->id, ['topic' => $topic->id]],
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n");

        $response = $this->diff([
            'mapping' => json_encode([
                'blue-purple' => ['type' => 'topic', 'topic_id' => $topic->id],
                'teal' => ['type' => 'other', 'text' => 'Teambuilding'],
            ]),
            'source' => json_encode([
                '03-03.jpg' => 'blue-purple',
                '03-08.jpg' => 'teal',
                '03-05.jpg' => 'teal',
            ]),
        ]);

        self::assertSame(200, $response->getStatusCode());
        $content = json_decode($response->getContent(), true);

        self::assertSame('9999-12-31_23-59-59.json', $content['filename']);
        self::assertSame(3, $content['count']);
        self::assertSame([], $content['warnings']);

        $changes = [];
        foreach ($content['changes'] as $change) {
            $changes[$change['date'] . '|' . $change['user_id']] = $change;
        }

        $removed = $changes[$thursday . '|' . $users[2]->id];
        self::assertSame('removed', $removed['type']);
        self::assertSame('Fjäril', $removed['from']);
        self::assertNull($removed['to']);
        self::assertSame('Colleague 2', $removed['user']);

        $changed = $changes[$thursday . '|' . $users[1]->id];
        self::assertSame('changed', $changed['type']);
        self::assertSame('Utflykt', $changed['from']);
        self::assertSame('Teambuilding', $changed['to']);
        self::assertSame('Colleague 1', $changed['user']);

        $added = $changes[$monday . '|' . $users[1]->id];
        self::assertSame('added', $added['type']);
        self::assertNull($added['from']);
        self::assertSame('Teambuilding', $added['to']);

        self::assertArrayNotHasKey($thursday . '|' . $users[0]->id, $changes, 'Unchanged rows must not be reported');
    }

    public function testAnInvalidSourceIsRejected(): void
    {
        $response = $this->diff([
            'mapping' => json_encode([]),
            'source' => 'not-json',
        ]);

        self::assertSame(400, $response->getStatusCode());
        self::assertArrayHasKey('error', json_decode($response->getContent(), true));
    }

    public function testAnEmptySourceIsRejected(): void
    {
        $response = $this->diff([
            'mapping' => json_encode([]),
            'source' => '',
        ]);

        self::assertSame(400, $response->getStatusCode());
        self::assertSame('Inga dagar att jämföra', json_decode($response->getContent(), true)['error']);
    }
}
