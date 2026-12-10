<?php

namespace App\Tests\Controller;

use App\Controller\Admin\Tool\ToolController;
use App\Entity\School;
use App\Entity\User;
use Carbon\Carbon;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;

class VisualCalendarOtherCsvTest extends KernelTestCase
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

    private function expectedDate(): string
    {
        return Carbon::today()->addMonths(6)->setISODate(Carbon::today()->addMonths(6)->year, 3, 4)->toDateString();
    }

    private function download(array $payload): JsonResponse
    {
        $request = Request::create(
            '/admin/convert-visual-calendar/other-csv',
            'POST',
            [],
            [],
            [],
            ['CONTENT_TYPE' => 'application/json'],
            json_encode($payload)
        );

        return $this->controller->downloadVisualCalendarOtherCsv($request);
    }

    public function testItReturnsTheOtherCategoriesAsCsv(): void
    {
        $school = $this->school();
        $this->colleagues($school, 2);

        $response = $this->download([
            'mapping' => json_encode(['blue-blue' => ['type' => 'other', 'text' => 'Utflykt']]),
            'source' => json_encode([
                '03-03.jpg' => 'blue-blue',
                '03-08.jpg' => 'blue-blue',
            ]),
        ]);

        self::assertSame(200, $response->getStatusCode());
        $data = json_decode($response->getContent(), true);

        self::assertSame('other-categories.csv', $data['filename']);
        self::assertSame([], $data['warnings']);

        $lines = explode("\n", rtrim($data['csv'], "\n"));
        self::assertSame('Subject,Start Date,Start Time,End Date,End Time,All Day Event,Description,Location', $lines[0]);
        self::assertSame(
            '[A+B] Utflykt,' . $this->expectedDate() . ',08:00,' . $this->expectedDate() . ',16:30,FALSE,,',
            $lines[1]
        );
    }

    public function testTopicCategoriesProduceOnlyTheHeader(): void
    {
        $school = $this->school();
        $this->colleagues($school, 2);

        $response = $this->download([
            'mapping' => json_encode(['blue-blue' => ['type' => 'topic', 'topic_id' => 1]]),
            'source' => json_encode(['03-03.jpg' => 'blue-blue']),
        ]);

        self::assertSame(200, $response->getStatusCode());
        $data = json_decode($response->getContent(), true);

        self::assertSame(
            'Subject,Start Date,Start Time,End Date,End Time,All Day Event,Description,Location' . "\n",
            $data['csv']
        );
    }

    public function testAnInvalidSourceIsRejected(): void
    {
        $response = $this->download([
            'mapping' => json_encode([]),
            'source' => 'not json',
        ]);

        self::assertSame(400, $response->getStatusCode());
        self::assertArrayHasKey('error', json_decode($response->getContent(), true));
    }
}
