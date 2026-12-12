<?php

namespace App\Tests\Controller;

use App\Controller\Admin\Tool\ToolController;
use App\Controller\Api\AdminApiController;
use App\Entity\Group;
use App\Entity\Record;
use App\Entity\School;
use App\Entity\Topic;
use App\Entity\Visit;
use App\Security\Role;
use App\Tests\Support\DatabaseTestCase;
use App\Tests\Support\EntityFactory;
use Carbon\Carbon;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Http\Attribute\IsGranted;

class SwapVisitsTest extends DatabaseTestCase
{
    private ToolController $toolController;
    private AdminApiController $apiController;

    protected function setUp(): void
    {
        parent::setUp();

        $container = self::getContainer();
        $this->toolController = $container->get(ToolController::class);
        $this->apiController = $container->get(AdminApiController::class);
    }

    private function futureDate(int $days = 10): string
    {
        return Carbon::today()->addDays($days)->toDateString();
    }

    private function swap(int $visitA, int $visitB): JsonResponse
    {
        $request = Request::create('/api/swap-visits', 'POST', [
            'visit_a' => $visitA,
            'visit_b' => $visitB,
        ]);

        return $this->apiController->swapVisitGroups($request);
    }

    private function school(): School
    {
        $school = EntityFactory::school($this->em);
        $this->em->flush();

        return $school;
    }

    public function testTheOverviewOnlyListsTopicsWithAtLeastTwoActiveFutureVisits(): void
    {
        $school = $this->school();
        $withTwo = EntityFactory::topic($this->em, shortName: 'Två besök');
        $withOne = EntityFactory::topic($this->em, shortName: 'Ett besök');
        $withPastOnly = EntityFactory::topic($this->em, shortName: 'Bara dåtid');
        $withInactive = EntityFactory::topic($this->em, shortName: 'Inaktivt');

        EntityFactory::visit($this->em, $withTwo, $this->futureDate(10));
        EntityFactory::visit($this->em, $withTwo, $this->futureDate(20), EntityFactory::group($this->em, $school));

        EntityFactory::visit($this->em, $withOne, $this->futureDate(10));

        EntityFactory::visit($this->em, $withPastOnly, Carbon::today()->subDay()->toDateString());

        $inactiveVisit = EntityFactory::visit($this->em, $withInactive, $this->futureDate(10));
        $inactiveVisit->Status = false;
        EntityFactory::visit($this->em, $withInactive, $this->futureDate(20));
        EntityFactory::visit($this->em, $withInactive, $this->futureDate(30));
        $this->em->flush();

        $result = $this->toolController->swapVisits();
        $ids = $result['topics']->map(fn(Topic $t) => $t->id)->getValues();

        self::assertEqualsCanonicalizing([$withTwo->id, $withInactive->id], $ids);
        self::assertNotContains($withOne->id, $ids);
        self::assertNotContains($withPastOnly->id, $ids);
    }

    public function testTheTopicPageReturnsOnlyActiveFutureVisitsInDateOrder(): void
    {
        $school = $this->school();
        $topic = EntityFactory::topic($this->em);
        $otherTopic = EntityFactory::topic($this->em);
        $group = EntityFactory::group($this->em, $school);

        $later = EntityFactory::visit($this->em, $topic, $this->futureDate(20), $group);
        $earlier = EntityFactory::visit($this->em, $topic, $this->futureDate(10));
        $inactive = EntityFactory::visit($this->em, $topic, $this->futureDate(15));
        $inactive->Status = false;
        $past = EntityFactory::visit($this->em, $topic, Carbon::today()->subDay()->toDateString());
        $other = EntityFactory::visit($this->em, $otherTopic, $this->futureDate(10));
        $this->em->flush();

        $result = $this->toolController->swapVisits($topic);
        $ids = $result['visits']->map(fn(Visit $v) => $v->id)->getValues();

        self::assertSame($topic->id, $result['this_topic']->id);
        self::assertSame([$earlier->id, $later->id], $ids);
        self::assertNotContains($inactive->id, $ids);
        self::assertNotContains($past->id, $ids);
        self::assertNotContains($other->id, $ids);
    }

    public function testTwoGroupedVisitsSwapTheirGroupsAndPersist(): void
    {
        $school = $this->school();
        $topic = EntityFactory::topic($this->em);
        $groupA = EntityFactory::group($this->em, $school, name: '3A');
        $groupB = EntityFactory::group($this->em, $school, name: '3B');
        $visitA = EntityFactory::visit($this->em, $topic, $this->futureDate(10), $groupA);
        $visitB = EntityFactory::visit($this->em, $topic, $this->futureDate(20), $groupB);
        $this->em->flush();

        $response = $this->swap($visitA->id, $visitB->id);

        self::assertSame(200, $response->getStatusCode());
        self::assertSame(['success' => true], json_decode($response->getContent(), true));

        $this->em->clear();
        $reloadedA = $this->em->getRepository(Visit::class)->find($visitA->id);
        $reloadedB = $this->em->getRepository(Visit::class)->find($visitB->id);

        self::assertSame($groupB->id, $reloadedA->Group->id);
        self::assertSame($groupA->id, $reloadedB->Group->id);
        self::assertSame($topic->id, $reloadedA->Topic->id);
        self::assertSame($this->futureDate(10), $reloadedA->Date);
    }

    public function testAGroupedVisitCanSwapWithAnEmptyVisitInBothDirections(): void
    {
        $school = $this->school();
        $topic = EntityFactory::topic($this->em);
        $groupA = EntityFactory::group($this->em, $school, name: '3A');
        $groupB = EntityFactory::group($this->em, $school, name: '3B');
        $groupedA = EntityFactory::visit($this->em, $topic, $this->futureDate(10), $groupA);
        $emptyB = EntityFactory::visit($this->em, $topic, $this->futureDate(20));
        $emptyC = EntityFactory::visit($this->em, $topic, $this->futureDate(30));
        $groupedD = EntityFactory::visit($this->em, $topic, $this->futureDate(40), $groupB);
        $this->em->flush();

        $this->swap($groupedA->id, $emptyB->id);
        $this->swap($emptyC->id, $groupedD->id);

        $this->em->clear();
        $repo = $this->em->getRepository(Visit::class);

        self::assertNull($repo->find($groupedA->id)->Group);
        self::assertSame($groupA->id, $repo->find($emptyB->id)->Group->id);
        self::assertSame($groupB->id, $repo->find($emptyC->id)->Group->id);
        self::assertNull($repo->find($groupedD->id)->Group);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidSwaps(): iterable
    {
        yield 'nonexistent first visit' => ['nonexistent_first'];
        yield 'nonexistent second visit' => ['nonexistent_second'];
        yield 'same visit' => ['same'];
        yield 'different topics' => ['different_topic'];
        yield 'inactive visit' => ['inactive'];
        yield 'past visit' => ['past'];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('invalidSwaps')]
    public function testAnInvalidSwapIsRejectedAndLeavesTheGroupsUntouched(string $scenario): void
    {
        $data = $this->visitsForInvalidCase();
        [$visitAId, $visitBId] = match ($scenario) {
            'nonexistent_first' => [$data['a']->id, 999999],
            'nonexistent_second' => [999999, $data['a']->id],
            'same' => [$data['a']->id, $data['a']->id],
            'different_topic' => [$data['a']->id, $data['other_topic']->id],
            'inactive' => [$data['a']->id, $data['inactive']->id],
            'past' => [$data['a']->id, $data['past']->id],
        };

        try {
            $this->swap($visitAId, $visitBId);
            self::fail('Expected an InvalidArgumentException');
        } catch (\InvalidArgumentException) {
        }

        $this->em->clear();
        $repo = $this->em->getRepository(Visit::class);

        self::assertSame($data['groupA']->id, $repo->find($data['a']->id)->Group->id);
        if ($repo->find($data['b']->id) !== null) {
            self::assertSame($data['groupB']->id, $repo->find($data['b']->id)->Group->id);
        }
    }

    /**
     * Builds a fixture with two grouped future visits plus one alternative for every rejection case.
     *
     * @return array<string, Visit|Group>
     */
    private function visitsForInvalidCase(): array
    {
        $school = EntityFactory::school($this->em);
        $topic = EntityFactory::topic($this->em);
        $otherTopic = EntityFactory::topic($this->em);
        $groupA = EntityFactory::group($this->em, $school, name: '3A');
        $groupB = EntityFactory::group($this->em, $school, name: '3B');

        $a = EntityFactory::visit($this->em, $topic, $this->futureDate(10), $groupA);
        $b = EntityFactory::visit($this->em, $topic, $this->futureDate(20), $groupB);
        $otherTopicVisit = EntityFactory::visit($this->em, $otherTopic, $this->futureDate(30), $groupB);
        $inactive = EntityFactory::visit($this->em, $topic, $this->futureDate(40), $groupB);
        $inactive->Status = false;
        $past = EntityFactory::visit($this->em, $topic, Carbon::today()->subDay()->toDateString(), $groupB);
        $this->em->flush();

        return [
            'a' => $a,
            'b' => $b,
            'other_topic' => $otherTopicVisit,
            'inactive' => $inactive,
            'past' => $past,
            'groupA' => $groupA,
            'groupB' => $groupB,
        ];
    }

    public function testASuccessfulSwapEmitsChangeRecordsForBothVisits(): void
    {
        $school = $this->school();
        $topic = EntityFactory::topic($this->em);
        $groupA = EntityFactory::group($this->em, $school, name: '3A');
        $groupB = EntityFactory::group($this->em, $school, name: '3B');
        $visitA = EntityFactory::visit($this->em, $topic, $this->futureDate(10), $groupA);
        $visitB = EntityFactory::visit($this->em, $topic, $this->futureDate(20), $groupB);
        $this->em->flush();

        $this->swap($visitA->id, $visitB->id);

        $records = array_values(array_filter(
            $this->em->getRepository(Record::class)->findAll(),
            fn(Record $r) => $r->Type === 'visit_group_changed'
        ));

        self::assertCount(2, $records);
        $byVisit = [];
        foreach ($records as $record) {
            $byVisit[$record->getFromContent('visit')] = $record->getFromContent('old_value');
        }

        self::assertSame($groupA->id, $byVisit[$visitA->id]);
        self::assertSame($groupB->id, $byVisit[$visitB->id]);
    }

    public function testTheEndpointIsRestrictedToSuperAdmins(): void
    {
        $attributes = (new \ReflectionMethod(AdminApiController::class, 'swapVisitGroups'))
            ->getAttributes(IsGranted::class);

        self::assertCount(1, $attributes);
        self::assertSame(Role::SUPER_ADMIN, $attributes[0]->newInstance()->attribute);
    }
}
