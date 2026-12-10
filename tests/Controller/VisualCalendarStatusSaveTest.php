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

class VisualCalendarStatusSaveTest extends KernelTestCase
{
    private EntityManagerInterface $em;
    private ToolController $controller;
    private string $statusDir;
    /** @var list<string> */
    private array $existingStatusFiles;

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
        $this->existingStatusFiles = $this->statusFiles();
    }

    protected function tearDown(): void
    {
        foreach ($this->statusFiles() as $file) {
            if (!in_array($file, $this->existingStatusFiles, true)) {
                unlink($file);
            }
        }
    }

    /**
     * @return list<string>
     */
    private function statusFiles(): array
    {
        $files = glob($this->statusDir . '/*.json');

        return $files === false ? [] : array_values($files);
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

    private function expectedDate(): string
    {
        return Carbon::today()->addMonths(6)->setISODate(Carbon::today()->addMonths(6)->year, 3, 4)->toDateString();
    }

    private function save(array $payload): JsonResponse
    {
        $request = Request::create(
            '/admin/convert-visual-calendar/save-status',
            'POST',
            [],
            [],
            [],
            ['CONTENT_TYPE' => 'application/json'],
            json_encode($payload)
        );

        return $this->controller->saveVisualCalendarStatus($request, self::getContainer()->get(Settings::class));
    }

    public function testItWritesTheStatusOfTheCurrentDay(): void
    {
        $school = $this->school();
        $users = $this->colleagues($school, 3);
        $topic = $this->topic();

        $response = $this->save([
            'mapping' => json_encode([
                'blue-purple' => ['type' => 'topic', 'topic_id' => $topic->id],
                'teal' => ['type' => 'other', 'text' => 'Teambuilding'],
            ]),
            'source' => json_encode([
                '03-03.jpg' => 'blue-purple',
                '03-08.jpg' => 'teal',
            ]),
        ]);

        self::assertSame(200, $response->getStatusCode());
        $content = json_decode($response->getContent(), true);
        self::assertMatchesRegularExpression(
            '/^' . preg_quote(Carbon::today()->format('Y-m-d'), '/') . '_\\d{2}-\\d{2}-\\d{2}\\.json$/',
            $content['filename']
        );
        self::assertSame(2, $content['rows']);
        self::assertSame([], $content['warnings']);

        $statusFile = $this->statusDir . '/' . $content['filename'];
        self::assertFileExists($statusFile);
        $expected = json_encode([
            [$this->expectedDate(), $users[0]->id, ['topic' => $topic->id]],
            [$this->expectedDate(), $users[1]->id, ['other' => 'Teambuilding']],
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";
        self::assertSame($expected, file_get_contents($statusFile));
    }

    public function testAnEmptySourceIsRejectedWithoutWritingAFile(): void
    {
        $response = $this->save([
            'mapping' => json_encode([]),
            'source' => '',
        ]);

        self::assertSame(400, $response->getStatusCode());
        self::assertArrayHasKey('error', json_decode($response->getContent(), true));
        self::assertSame($this->existingStatusFiles, $this->statusFiles());
    }
}
