<?php


namespace App\Controller\Admin\Tool;


use App\Controller\Admin\DashboardController;
use App\Controller\Api\AdminApiController;
use App\Entity\Group;
use App\Entity\School;
use App\Entity\Topic;
use App\Entity\User;
use App\Entity\Visit;
use App\Enums\Segment;
use App\Kernel;
use App\Message\MessageBuilder;
use App\Settings;
use App\Utils\VisualCalendarDayAnalyzer;
use App\Utils\VisualCalendarKeyParser;
use App\Utils\VisualCalendarOtherEventCollector;
use App\Utils\VisualCalendarStatusDiffer;
use App\Utils\VisualCalendarStatusExporter;
use App\Utils\VisualCalendarVisitPlanner;
use Carbon\Carbon;
use DateTime;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\EntityManagerInterface;
use InvalidArgumentException;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminDashboard;
use Symfony\Bridge\Twig\Attribute\Template;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Serializer\Encoder\CsvEncoder;
use Symfony\Component\Serializer\Normalizer\ObjectNormalizer;
use Symfony\Component\Serializer\Serializer;

#[AdminDashboard(routePath: '/admin/tool', routeName: 'tool_index')]
class ToolController extends DashboardController
{


//    #[Route('/admin/confirm-bus-orders', name: 'tools_confirm_bus_orders')]
//    #[Template('admin/tools/confirm_bus_orders.html.twig')]
//    public function confirmBusOrders(): array
//    {
//
//        $visits = $this->rc->getVisitRepo()->getActiveVisitsAfterToday();
//        $data['visits'] = $visits->filter(fn(Visit $v) => $v->needsBus());
//        $data['colors'] = $this->calculateColorIndexForVisits($data['visits']);
//
//        return $data;
//    }

    #[Route('/admin/distribute-visits/{topic}/{startyear}', name: 'tools_distribute_visits')]
    #[Template('admin/tools/distribute_visits.html.twig')]
    public function distributeVisits(?Topic $topic = null, ?int $startyear = null): array
    {
        // TODO: Allow to filter for start-year. You don't want the current groups to appear here
        $topics = $this->rc->getTopicRepo()->getActiveTopics();
        if($topic !== null) {
            $segment = $topic->Segment;
            assert($segment instanceof Segment);

            if ($startyear !== null) {
                $startYear = $startyear;
            } else if ($segment === Segment::AK_2) {
                $startYear = Carbon::today()->addDays(60)->year;
            } else if ($segment === Segment::AK_5) {
                $startYear = Carbon::today()->subDays(60)->year;
            } else {
                $startYear = Carbon::today();
            }

            $visits = $this->rc->getVisitRepo()->getActiveVisitsWithTopic($topic);
            $orphanedVisits = $visitsForGroups = [];
            foreach ($visits as $visit) {
                /** @var Visit $visit */
                if ($visit->belongsToGroup()) {
                    $visitsForGroups[$visit->Group?->id] = $visit;
                } else {
                    $orphanedVisits[] = $visit;
                }
            }

            $groups = $this->rc->getGroupRepo()->getActiveGroupsFromSegmentWithStartYear($segment, $startYear);
            $chosenVisits = [];
            foreach ($groups as $group) {
                /** @var Group $group */
                $visit = $visitsForGroups[$group->id] ?? null;
                $chosenVisits[] = [$group->id, $visit?->id];
            }

            $visitColors = $this->calculateColorIndexForVisits($visits);
            $groupColors = $this->calculateColorIndexForGroups($groups);

            $data = [
                'visits' => $visits,
                'visits_for_groups' => $visitsForGroups,
                'orphaned_visits' => $orphanedVisits,
                'groups' => $groups,
                'chosen_visits' => $chosenVisits,
                'visit_colors' => $visitColors,
                'group_colors' => $groupColors,
                'this_topic' => $topic
            ];
        }

        return ['topics' => $topics] + ($data ?? []);
    }

    #[Route('/admin/swap-visits/{topic}', name: 'tools_swap_visits')]
    #[Template('admin/tools/swap_visits.html.twig')]
    public function swapVisits(?Topic $topic = null): array
    {
        if ($topic !== null) {
            return [
                'this_topic' => $topic,
                'visits' => $this->rc->getVisitRepo()->getActiveVisitsWithTopic($topic),
            ];
        }

        $topics = $this->rc->getTopicRepo()->getActiveTopics()
            ->filter(fn(Topic $t) => $this->rc->getVisitRepo()->getActiveVisitsWithTopic($t)->count() >= 2);

        return ['topics' => $topics];
    }

    #[Route('/admin/plan-year', name: 'tools_plan_year')]
    #[Template('admin/tools/plan_year.html.twig')]
    public function planYear(): array
    {
        /** @var Carbon $monday */
        $monday = Carbon::today()->locale('sv_SE')->startOfWeek();
        $lastDayThisYear = Carbon::today()->month(12)->day(31);
        $data['days_left_this_year'] = $monday->diffInDays($lastDayThisYear);
        $dates = $monday->daysUntil(Carbon::today()->addDays(400))->toArray();
        $dates = array_filter($dates, fn(Carbon $d) => $d->isWeekday());
        $data['dates'] = $dates;

        $data['existing_visits'] = [];

        $visits = $this->rc->getVisitRepo()->getActiveVisitsAfter($monday);
        foreach ($visits as $visit) {
            /** @var Visit $visit */
            foreach ($visit->Colleagues as $user) {
                /** @var User $user */
                $key = $visit->getDateString() . '_' . $user->id;
                $data['existing_visits'][$key] = $visit->Topic->Symbol . '_1';  // we can't know which one of the colleagues will be a bystander
            }
        }


        $topics = array_filter($this->rc->getTopicRepo()->findAll(), fn(Topic $t) => $t->SymbolNotEmpty && $t->Active);
        $topics = array_map(fn(Topic $t) => [$t->getSymbol(), $t->getColleaguesPerGroup(), $t->getSegment()->value], $topics);
        $data['topics'] = array_combine(
            array_column($topics, 0),
            array_map(fn($v) => ['cpg' => $v[1], 'segment' => $v[2]], $topics)   // cpg means "colleagues per group"
        );

        $data['colleagues'] = $this->rc->getUserRepo()->getColleagues();
        $data['first_cell_id'] = $monday->toDateString() . '_' . $data['colleagues']->first()->getId();

        return $data;
    }

    #[Route('/admin/import-dates', name: 'tools_batch_import_dates')]
    #[Template('admin/tools/batch_import_dates.html.twig')]
    public function batchImportCalendarDates(): array
    {
        // TODO: Implement this method
        return [];
    }

    #[Route('/admin/order-bus', name: 'tools_order_bus')]
    #[Template('admin/tools/order_bus.html.twig')]
    public function orderBus(): array
    {
        Carbon::setLocale('sv');
        $visits = $this->rc->getVisitRepo()->getActiveVisitsAfterToday();
        $data['visits'] = $visits->filter(fn(Visit $v) => $v->needsBus());

        return $data;
    }

    #[Route('/admin/order-food', name: 'tools_order_food')]
    #[Template('admin/tools/order_food.html.twig')]
    public function orderFood(): array
    {
        $visits = $this->rc->getVisitRepo()->getActiveVisitsAfterToday();
        $data['visits'] = $visits->filter(fn(Visit $v) => $v->needsFood())->getValues();

        return $data;
    }

    #[Route('/admin/schedule-colleagues', name: 'tools_schedule_colleagues')]
    #[Template('admin/tools/schedule_colleagues.html.twig')]
    public function scheduleColleagues(): array
    {
        $data['colleagues'] = $this->rc->getUserRepo()->getColleagues();

        $visits = $this->rc->getVisitRepo()->getActiveVisitsAfterToday();
        $data['colors'] = $this->calculateColorIndexForVisits($visits);
        $data['visits'] = $visits;

        return $data;
    }

    #[Route('/admin/send-mail', name: 'tools_send_mail')]
    #[Template('admin/tools/send_mail.html.twig')]
    public function sendMail(MessageBuilder $mb): array
    {
        $data['messages'] = $mb->collectAllMessages();

        $users = $this->rc->getUserRepo()->getActiveUsersWithFutureVisits();
        $usersBySegment = [];
        foreach (Segment::cases() as $segment) {
            $filteredUsers = $users->filter(fn(User $u) => $u->hasActiveGroupInSegment($segment));
            if ($filteredUsers->isNotEmpty()) {
                $usersBySegment[$segment->value] = $filteredUsers->map(fn(User $u) => $u->Mail);
            }
        }
        $data['segment_labels'] = Segment::getLabels();
        $data['users_by_segment'] = $usersBySegment;

        return $data;
    }

    #[Route('/admin/set-bus-settings', name: 'tools_set_bus_settings')]
    #[Template('admin/tools/bus_settings.html.twig')]
    public function setBusSettings(): array
    {
        $locationRepo = $this->rc->getLocationRepo();
        $schoolRepo = $this->rc->getSchoolRepo();

        $data['locations'] = $locationRepo->getActiveLocations();
        $data['schools'] = $schoolRepo->getActiveSchools();

        return $data;
    }

    #[Route('/admin/order-schools', name: 'tools_order_schools')]
    #[Template('admin/tools/order_schools.html.twig')]
    public function orderSchools(): array
    {
        $schools = $this->rc->getSchoolRepo()->getActiveSchoolsByVisitOrder();

        return ['schools' => $schools];
    }

    #[Route('/admin/show-log', name: 'tools_show_log')]
    #[Template('admin/tools/show_log.html.twig')]
    public function showLog(): array
    {
        // TODO: Implement this tool
        return [];
    }

    #[Route('/admin/add-groups', name: 'tools_add_groups')]
    #[Template('admin/tools/add_groups.html.twig')]
    public function addMultipleGroups(): array
    {
        $years = [
            Segment::AK_2->value => Carbon::today()->year,
            Segment::AK_5->value => Carbon::today()->subYear()->year
        ];

        $groups = array_fill_keys(array_keys($years), []);  // '2' => [], '5' => [], etc

        $schools = $this->rc->getSchoolRepo()->getActiveSchools();
        $data = ['schools' => $schools, 'all_groups' => $groups, 'years' => $years];

        foreach ($schools as $school) {
            /** @var School $school */
            foreach ($years as $segmentValue => $year) {
                $segment = Segment::from($segmentValue);
                $data['all_groups'][$segmentValue][$school->id] = $school->getActiveGroupsBySegmentAndYear($segment, $year)->count();
            }
        }

        return $data;
    }

    #[Route(
        '/admin/batch-edit/{entity}', 
        name: 'tools_batch_edit')
        ]
    #[Template('admin/tools/batch_edit.html.twig')]
    public function batchEdit(?string $entity = null): array
    {
        $data = ['entities' => null, 'type' => null];

        if ($entity === 'group') {
            $data['type'] = 'group';
            $data['segments'] = Segment::getLabels();

            $groups = $this->rc->getGroupRepo()->isActive()->getMatching();
            $entities = $groups->sortByFunction(function (Group $g1, Group $g2) {
                // see elvis-operator and spaceship operator
                return $g1->StartYear <=> $g2->StartYear
                    ?: $g1->Segment?->getOrder() <=> $g2->Segment?->getOrder()
                        ?: $g1->School->id <=> $g2->School->id
                            ?: $g1->Name <=> $g2->Name;
            });


            $data['years'] = $entities->map(fn(Group $g) => $g->StartYear)
                ->unique()
                ->sortByFunction(fn(int $y1, int $y2) => $y1 <=> $y2)
                ->toArray();
            $data['entities'] = $entities->toArray();

            return $data;
        }

        if ($entity === 'user') {
            $data['type'] = 'user';
            $data['entities'] = $this->rc->getUserRepo()->isActive()->getMatching();

            return $data;
        }

        return $data;
    }

    #[Route('/admin/create-api-keys', name: 'tools_create_api_keys')]
    #[Template('admin/tools/create_api_keys.html.twig')]
    public function createApiKeys(): array
    {
        // Yes, this is all!
        return [];
    }

    #[Route('/admin/convert-visual-calendar', name: 'tools_convert_visual_calendar')]
    #[Template('admin/tools/convert_visual_calendar.html.twig')]
    public function message(Settings $settings): array
    {
        $topics = $this->rc->getTopicRepo()->getActiveTopics()
            ->sortByFunction(function (Topic $t1, Topic $t2) {
                return ($t1->Segment?->getOrder() ?? 0) <=> ($t2->Segment?->getOrder() ?? 0)
                    ?: $t1->VisitOrder <=> $t2->VisitOrder;
            });

        $data['topics'] = array_values($topics->map(fn(Topic $t) => [
            'id' => $t->id,
            'label' => $this->topicLabel($t),
        ])->toArray());

        $path = $this->getVisualCalendarPath($settings);
        $mapping = file_exists($path) ? json_decode(file_get_contents($path), true) : null;
        $data['mapping'] = is_array($mapping) ? $mapping : new \stdClass();

        return $data;
    }

    #[Route('/admin/convert-visual-calendar/save', name: 'tools_save_visual_calendar', methods: ['POST'])]
    public function saveVisualCalendarMapping(Request $request, Settings $settings): JsonResponse
    {
        try {
            $mapping = $this->parseMappingPayload($request->getPayload()->get('mapping'));
            [$entries, $days] = $this->parseSourcePayload((string) $request->getPayload()->get('source', ''));
        } catch (InvalidArgumentException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 400);
        }

        $adjustments = [];
        $warnings = [];

        $json = json_encode($mapping ?: new \stdClass(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        new Filesystem()->dumpFile($this->getVisualCalendarPath($settings), $json);

        if ($days !== []) {
            $topicsById = $this->loadTopicsById($mapping);

            foreach ($days as $date => $assignments) {
                array_push(
                    $adjustments,
                    ...$this->processDay(Carbon::parse($date), $assignments, $mapping, $topicsById, $warnings)
                );
            }
        }

        return new JsonResponse([
            'saved' => count($mapping),
            'entries' => $entries,
            'days' => array_map(fn(array $assignments) => (object) $assignments, $days),
            'adjustments' => $adjustments,
            'warnings' => $warnings,
        ]);
    }

    #[Route('/admin/convert-visual-calendar/persist', name: 'tools_persist_visual_calendar', methods: ['POST'])]
    public function persistVisualCalendarVisits(Request $request, EntityManagerInterface $em): JsonResponse
    {
        try {
            $mapping = $this->parseMappingPayload($request->getPayload()->get('mapping'));
            [, $days] = $this->parseSourcePayload((string) $request->getPayload()->get('source', ''));
        } catch (InvalidArgumentException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 400);
        }

        if ($days === []) {
            return new JsonResponse(['error' => 'Inga dagar att spara'], 400);
        }

        $overrides = json_decode((string) $request->getPayload()->get('overrides', '{}'), true);
        if (!is_array($overrides)) {
            return new JsonResponse(['error' => 'Invalid overrides'], 400);
        }

        $topicsById = $this->loadTopicsById($mapping);
        $warnings = [];
        $created = 0;

        foreach ($days as $date => $assignments) {
            $plan = VisualCalendarVisitPlanner::planDay(Carbon::parse($date), $assignments, $mapping, $topicsById, $overrides, $warnings);

            foreach ($plan as $row) {
                $users = $this->loadUsersByIds($row['user_ids']);
                $topic = $topicsById[$row['topic_id']];

                for ($i = 0; $i < $row['nr_of_visits']; $i++) {
                    $visit = new Visit();
                    $visit->Date = $row['date'];
                    $visit->Topic = $topic;
                    foreach ($users as $user) {
                        $visit->addColleague($user);
                    }
                    $em->persist($visit);
                    $created++;
                }
            }
        }

        $em->flush();

        return new JsonResponse([
            'created' => $created,
            'warnings' => $warnings,
        ]);
    }

    #[Route('/admin/convert-visual-calendar/save-status', name: 'tools_save_visual_calendar_status', methods: ['POST'])]
    public function saveVisualCalendarStatus(Request $request, Settings $settings): JsonResponse
    {
        try {
            $mapping = $this->parseMappingPayload($request->getPayload()->get('mapping'));
            [, $days] = $this->parseSourcePayload((string) $request->getPayload()->get('source', ''));
        } catch (InvalidArgumentException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 400);
        }

        if ($days === []) {
            return new JsonResponse(['error' => 'Inga dagar att spara'], 400);
        }

        $warnings = [];
        $rows = VisualCalendarStatusExporter::buildRows($days, $mapping, $warnings);

        $filename = Carbon::now()->format('Y-m-d_H-i-s') . '.json';
        (new Filesystem())->dumpFile(
            $this->getVisualCalendarStatusDir($settings) . '/' . $filename,
            VisualCalendarStatusExporter::toJson($rows)
        );

        return new JsonResponse([
            'filename' => $filename,
            'rows' => count($rows),
            'warnings' => $warnings,
        ]);
    }

    #[Route('/admin/convert-visual-calendar/diff', name: 'tools_diff_visual_calendar_status', methods: ['POST'])]
    public function diffVisualCalendarStatus(Request $request, Settings $settings): JsonResponse
    {
        try {
            $mapping = $this->parseMappingPayload($request->getPayload()->get('mapping'));
            [, $days] = $this->parseSourcePayload((string) $request->getPayload()->get('source', ''));
        } catch (InvalidArgumentException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 400);
        }

        if ($days === []) {
            return new JsonResponse(['error' => 'Inga dagar att jämföra'], 400);
        }

        $file = $this->getLatestVisualCalendarStatusFile($settings);
        if ($file === null) {
            return new JsonResponse(['error' => 'Det finns ingen sparad pluppkalender att jämföra med'], 400);
        }

        $previousRows = json_decode((string) file_get_contents($file), true);
        if (!is_array($previousRows)) {
            return new JsonResponse(['error' => 'Den senaste pluppkalendern kunde inte läsas'], 400);
        }

        $warnings = [];
        $currentRows = VisualCalendarStatusExporter::buildRows($days, $mapping, $warnings);
        $changes = VisualCalendarStatusDiffer::diff($currentRows, $previousRows);

        $topicIds = [];
        foreach ($mapping as $entry) {
            if (($entry['type'] ?? null) === 'topic') {
                $topicIds[(int) $entry['topic_id']] = (int) $entry['topic_id'];
            }
        }
        foreach ($previousRows as $row) {
            if (is_array($row) && isset($row[2]['topic'])) {
                $topicIds[(int) $row[2]['topic']] = (int) $row[2]['topic'];
            }
        }
        $topicsById = $this->loadTopicsByIds(array_values($topicIds));

        $usersById = [];
        foreach ($this->loadUsersByIds(array_values(array_unique(array_column($changes, 'user_id')))) as $user) {
            $usersById[$user->id] = $user;
        }

        $result = [];
        foreach ($changes as $change) {
            $user = $usersById[$change['user_id']] ?? null;
            if (!$user instanceof User) {
                $warnings[] = 'Användaren med id ' . $change['user_id'] . ' finns inte';
                $userLabel = '#' . $change['user_id'];
            } else {
                $userLabel = $user->FullName;
            }

            $result[] = [
                'date' => $change['date'],
                'label' => VisualCalendarDayAnalyzer::dateLabel(Carbon::parse($change['date'])),
                'user_id' => $change['user_id'],
                'user' => $userLabel,
                'type' => $change['type'],
                'from' => $this->statusLabel($change['from'], $topicsById, $change['date'], $warnings),
                'to' => $this->statusLabel($change['to'], $topicsById, $change['date'], $warnings),
            ];
        }

        return new JsonResponse([
            'filename' => basename($file),
            'changes' => $result,
            'count' => count($result),
            'warnings' => array_values(array_unique($warnings)),
        ]);
    }

    #[Route('/admin/convert-visual-calendar/other-csv', name: 'tools_visual_calendar_other_csv', methods: ['POST'])]
    public function downloadVisualCalendarOtherCsv(Request $request): JsonResponse
    {
        try {
            $mapping = $this->parseMappingPayload($request->getPayload()->get('mapping'));
            [, $days] = $this->parseSourcePayload((string) $request->getPayload()->get('source', ''));
        } catch (InvalidArgumentException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 400);
        }

        $userIds = [];
        foreach ($days as $assignments) {
            foreach (array_keys($assignments) as $userId) {
                $userIds[$userId] = $userId;
            }
        }

        $usersById = [];
        foreach ($this->loadUsersByIds(array_values($userIds)) as $user) {
            $usersById[$user->id] = $user;
        }

        $warnings = [];
        $rows = [];

        foreach ($days as $date => $assignments) {
            array_push(
                $rows,
                ...VisualCalendarOtherEventCollector::collect(Carbon::parse($date), $assignments, $mapping, $usersById, $warnings)
            );
        }

        return new JsonResponse([
            'filename' => 'other-categories.csv',
            'csv' => VisualCalendarOtherEventCollector::toCsv($rows),
            'warnings' => $warnings,
        ]);
    }

    private function parseMappingPayload(?string $raw): array
    {
        $input = json_decode((string) $raw, true);
        if (!is_array($input)) {
            throw new InvalidArgumentException('Invalid mapping');
        }

        $mapping = [];
        foreach ($input as $value => $entry) {
            $type = $entry['type'] ?? null;
            if ($type === 'topic' && isset($entry['topic_id'])) {
                $mapping[(string) $value] = ['type' => 'topic', 'topic_id' => (int) $entry['topic_id']];
            } elseif ($type === 'other') {
                $mapping[(string) $value] = ['type' => 'other', 'text' => (string) ($entry['text'] ?? '')];
            } else {
                throw new InvalidArgumentException('Invalid entry for ' . $value);
            }
        }

        return $mapping;
    }

    private function parseSourcePayload(string $sourceRaw): array
    {
        if (trim($sourceRaw) === '') {
            return [[], []];
        }

        $source = json_decode($sourceRaw);
        if (json_last_error() !== JSON_ERROR_NONE) {
            throw new InvalidArgumentException('Ogiltig JSON i källan: ' . json_last_error_msg());
        }

        if (!$source instanceof \stdClass) {
            throw new InvalidArgumentException('Källan måste vara ett JSON-objekt');
        }

        $colleagues = $this->rc->getUserRepo()->getColleagues();
        $entries = VisualCalendarKeyParser::parseSource((array) $source, $colleagues);
        $days = VisualCalendarKeyParser::groupByDate($entries);

        return [$entries, $days];
    }

    private function loadTopicsById(array $mapping): array
    {
        $topicIds = [];
        foreach ($mapping as $entry) {
            if (($entry['type'] ?? null) === 'topic') {
                $topicIds[$entry['topic_id']] = $entry['topic_id'];
            }
        }

        return $this->loadTopicsByIds(array_values($topicIds));
    }

    private function loadTopicsByIds(array $topicIds): array
    {
        $topicsById = [];
        if ($topicIds !== []) {
            foreach ($this->rc->getTopicRepo()->findBy(['id' => array_values($topicIds)]) as $topic) {
                $topicsById[$topic->id] = $topic;
            }
        }

        return $topicsById;
    }

    private function statusLabel(?array $state, array $topicsById, string $date, array &$warnings): ?string
    {
        if ($state === null) {
            return null;
        }

        if (array_key_exists('topic', $state)) {
            $topicId = (int) $state['topic'];
            $topic = $topicsById[$topicId] ?? null;
            if (!$topic instanceof Topic) {
                $warnings[] = 'Ämnet med id ' . $topicId . ' finns inte för ' . $date;

                return 'Ämne #' . $topicId;
            }

            return $this->topicLabel($topic);
        }

        if (array_key_exists('other', $state)) {
            return (string) $state['other'];
        }

        return null;
    }

    private function getLatestVisualCalendarStatusFile(Settings $settings): ?string
    {
        $files = glob($this->getVisualCalendarStatusDir($settings) . '/*.json');
        if ($files === false || $files === []) {
            return null;
        }

        rsort($files, SORT_STRING);

        return $files[0];
    }

    private function loadUsersByIds(array $userIds): array
    {
        if ($userIds === []) {
            return [];
        }

        return $this->rc->getUserRepo()->findBy(['id' => array_values($userIds)]);
    }

    private function processDay(Carbon $date, array $assignments, array $mapping, array $topicsById, array &$warnings): array
    {
        return VisualCalendarDayAnalyzer::analyze($date, $assignments, $mapping, $topicsById, $warnings);
    }

    private function topicLabel(Topic $topic): string
    {
        return $topic->ShortName;
    }

    #[Route('/admin/extra-settings', name: 'tools_extra_settings')]
    #[Template('admin/tools/extra_settings.html.twig')]
    public function editExtraSettings(Settings $settings): array
    {
        $data['next_school_admin_mail'] = $settings->get('next_school_admin_mail');

        return $data;
    }

//    #[Route(path: '/admin/lookup/{mail}', name: 'tools_lookup_profile')]
//    #[Template('admin/tools/lookup_profile.html.twig')]
//    public function lookupProfileInformation(?string $mail = null, Kernel $kernel, AdminApiController $aaC): array
//    {
//        $serializer = new Serializer([new ObjectNormalizer()], [new CsvEncoder()]);
//        $fs = new Filesystem();
//        $request = $this->requestStack->getCurrentRequest();
//        $fileBag = $request->files;
//        $allPeoplePath = $kernel->getProjectDir() . '/data/all_people.txt';
//        if(file_exists($allPeoplePath)){
//            $data['last_update'] = new DateTime()->setTimestamp(filemtime($allPeoplePath))->format("Y-m-d");
//        }
//        if($fileBag->has('fileToUpload')){
//            $file = $fileBag->get('fileToUpload');
//            /** @var UploadedFile $file */
//            $allPeople = $serializer->decode($file->getContent(), 'csv');
//            $allPeople = array_filter($allPeople, fn($u) => $u['jobTitle'] !== "Elev" && $u['userType'] === 'Member');
//            $fs->dumpFile($allPeoplePath, serialize($allPeople));
//        } elseif(!empty($mail) && strlen($mail) > 1) {
//            $data['found_user'] = $aaC->getClosestMatch(mb_strtolower($mail), 'mail');
//        }
//
//        return $data ?? [];
//    }


    private function getVisualCalendarPath(Settings $settings): string
    {
        return $settings->getProjectDir() . '/data/visual_calendar_mapping.json';
    }

    private function getVisualCalendarStatusDir(Settings $settings): string
    {
        return $settings->getProjectDir() . '/data/pluppkalender';
    }

    private function calculateColorIndexForVisits(Collection $visits): array
    {
        $r = [];
        foreach ($visits as $visit) {
            /** @var Visit $visit */
            $date = $visit->getDateInstance();
            $weekIsOdd = $date->isoWeek % 2 === 0 ? 0 : 1;
            $r[$visit->id] = $date->dayOfWeekIso + ($weekIsOdd * 5) - 1;
        }
        return $r;
    }

    private function calculateColorIndexForGroups(Collection $groups): array
    {
        $r = [];
        foreach ($groups as $group) {
            /** @var Group $group */
            $r[$group->id] = $group->School->VisitOrder % 10;
        }

        return $r;
    }


}