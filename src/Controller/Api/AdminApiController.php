<?php


namespace App\Controller\Api;


use App\Controller\Admin\Tool\BusController;
use App\Entity\Group;
use App\Entity\Location;
use App\Entity\School;
use App\Entity\Topic;
use App\Entity\User;
use App\Entity\Visit;
use App\Enums\Segment;
use App\Message\MessageBuilder;
use App\Message\MessageRecorder;
use App\Security\Key\ApiKeyManager;
use App\Security\Key\Key;
use App\Security\Role;
use App\Settings;
use App\Utils\RepoContainer;
use Carbon\Carbon;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\Exception\AlreadySubmittedException;
use Symfony\Component\Form\Exception\LogicException;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\KernelInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Symfony\Component\Notifier\Bridge\Slack\Block\SlackDividerBlock;
use Symfony\Component\Notifier\Bridge\Slack\Block\SlackSectionBlock;
use Symfony\Component\Notifier\Bridge\Slack\SlackOptions;
use Symfony\Component\Notifier\ChatterInterface;
use Symfony\Component\Notifier\Message\ChatMessage;
use Symfony\Component\Notifier\NotifierInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;


class AdminApiController extends AbstractController
{
    private ?array $allPeople = null;

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly RepoContainer          $rc,
        private readonly ApiKeyManager          $akm,
        private readonly DataApiController      $dataApiController,
        private readonly Settings               $settings,
        private readonly ChatterInterface       $chatter,
        private readonly BusController          $busController
    )
    {
    }

    #[Route(
        '/api/register',
        methods: ['GET','POST']
    )]
    #[IsGranted('PUBLIC_ACCESS')]
    public function registerUser(
        Request $request,
    ): JsonResponse
    {
        $userData = $request->getPayload()->all('user');


        $mail = $userData['Mail'] ?? null;
        if($this->rc->getUserRepo()->findOneByMail($mail) instanceof User){
            throw new AlreadySubmittedException('A user with this mail address already exists.');
        }
        $user = new User();
        $user->Mail = $mail;
        $user->School = $this->rc->getSchoolRepo()->find($userData['School']);
        $user->FirstName = $userData['FirstName'] ?? null;
        $user->LastName = $userData['LastName'] ?? null;

        $this->em->persist($user);
        $this->em->flush();

        $this->sendApprovalMessageForUser($user);

        return new JsonResponse(['success' => true]);
    }

    #[Route('/api/approve', methods: ['POST'])]
    #[IsGranted(Role::ACTIVE_USER)]
    public function approveUser(
        Request $request,
    ): JsonResponse
    {
        $payload = $request->getPayload()->all();
        /** @var User $submittingUser */
        $submittingUser = $this->getUser();
        $isAdmin = $submittingUser->hasRole(Role::SUPER_ADMIN);
        foreach ($payload['approvals'] as $value => $userIds) {
            if ($value === 'unsure') {
                continue;
            }
            foreach ($userIds as $userId) {
                $user = $this->em->find(User::class, (int)$userId);
                if (!($user instanceof User)) {
                    // TODO: log this pretty weird error
                    continue;
                }
                if (!$isAdmin && !$submittingUser->hasSameSchoolAs($user)) {
                    $f = 'The user\'s school "%s" was not among the submitter\'s schools "%s". That\'s weird!';
                    $submitterSchools = implode(', ', array_map(fn(School $s) => $s->id, $submittingUser->Schools));
                    throw new \LogicException(sprintf($f, $user->School->id, $submitterSchools));
                }
                if ($value === 'no') {
                    $user->setStatus(0);
                }
                if ($value === 'yes') {
                    $user->addRole(Role::ACTIVE_USER);
                }
            }
        }
        $this->em->flush();

        return new JsonResponse(['success' => true]);
    }


    #[Route('/api/schedule-colleague/{user}')]
    #[IsGranted(Role::SUPER_ADMIN)]
    public function scheduleColleague(
        User $user,
        Request $request,
    ): Response
    {
        $payload = $request->getPayload()->all();
        /** @var Visit $visit */
        $visit = $this->rc->getVisitRepo()->find($payload['visit_id']);
        $direction = $payload['direction'];

        if ($direction === 'add') {
            $visit->addColleague($user);
        } else {
            $visit->removeColleague($user);
        }
        $this->em->flush();

        return new JsonResponse(['success' => true]);
    }

    #[Route('/api/school-visit-order')]
    #[IsGranted(Role::SUPER_ADMIN)]
    public function updateSchoolVisitOrder(
        Request $request,
    ): Response
    {
        $payload = $request->getPayload()->all();
        $schoolRepo = $this->rc->getSchoolRepo();

        foreach ($payload['schoolOrder'] as $key => $schoolId) {
            $school = $schoolRepo->find($schoolId);
            /** @var School $school */
            $school->VisitOrder = $key + 1;
        }
        $this->em->flush();

        return new JsonResponse(['success' => true]);
    }

    #[Route('/api/set-bus-setting/{school}/{location}')]
    #[IsGranted(Role::SUPER_ADMIN)]
    public function setBusSetting(
        School $school,
        Location $location,
        Request $request,
    ): Response
    {
        $direction = $request->getPayload()->getString('direction');
        $school->updateBusRule($location, $direction === 'add');
        $this->em->flush();

        return new JsonResponse(['success' => true]);
    }

    #[Route('/api/confirm-bus-order/{visit}')]
    #[IsGranted(Role::SUPER_ADMIN)]
    public function confirmBusOrder(
        Visit $visit,
        Request $request,
    ): Response
    {
        $direction = $request->getPayload()->getString('direction');
        $visit->BusStatus = $direction === 'confirm';
        $this->em->flush();

        return new JsonResponse(['success' => true]);
    }

    #[Route('/api/distribute-visits')]
    #[IsGranted(Role::SUPER_ADMIN)]
    public function distributeVisits(
        Request $request,
    ): Response
    {
        $payload = $request->getPayload()->all();
        $updates = [];
        foreach ($payload['visits'] as $v) {
            $updates[$v['visit']] = ['Group' => $v['group']];
        }

        $this->dataApiController->updateMultipleEntities(Visit::class, $updates);

        return new JsonResponse(['success' => true]);
    }

    #[Route('/api/swap-visits', methods: ['POST'])]
    #[IsGranted(Role::SUPER_ADMIN)]
    public function swapVisitGroups(
        Request $request,
    ): JsonResponse
    {
        $visitA = $this->rc->getVisitRepo()->find($request->getPayload()->getInt('visit_a'));
        $visitB = $this->rc->getVisitRepo()->find($request->getPayload()->getInt('visit_b'));

        if (!($visitA instanceof Visit) || !($visitB instanceof Visit)) {
            throw new \InvalidArgumentException('Båda besöken måste finnas.');
        }
        if ($visitA === $visitB) {
            throw new \InvalidArgumentException('Besöken måste vara olika.');
        }
        if (!$visitA->Active || !$visitB->Active || !$visitA->isAfterToday() || !$visitB->isAfterToday()) {
            throw new \InvalidArgumentException('Bara aktiva framtida besök kan byta grupp.');
        }

        $visitA->swapGroupWith($visitB);
        $this->em->flush();

        return new JsonResponse(['success' => true]);
    }

    #[Route('/api/get-valid-cron-key')]
    #[IsGranted(Role::SUPER_ADMIN)]
    public function getValidCronKey(): JsonResponse
    {
        $key = $this->akm->createKeyFromValues(Key::TYPE_CRON);
        $keyString = $this->akm->createCodeStringForKey($key);

        return new JsonResponse(['key' => $keyString]);
    }

    #[Route('/api/save-planned-visits')]
    #[IsGranted(Role::SUPER_ADMIN)]
    public function savePlannedVisits(
        Request $request,
    ): Response
    {
        $payload = $request->getPayload()->all();
        $visits = $this->restructurePlannedVisitArray($payload['visits']);

        foreach ($visits as $letter => $dates) {
            $topic = $this->rc->getTopicRepo()->getTopicBySymbol($letter);
            assert($topic instanceof Topic);
            $cpg = $topic->ColleaguesPerGroup ?? 1.0;

            foreach ($dates as $date => $colleagues) {
                [$assignedColleagues, $bystanders] = $colleagues;
                $nrOfVisitsThisDay = (count($assignedColleagues) / $cpg);
                if(fmod($nrOfVisitsThisDay,1 ) !== 0.0) {
                    $msg = sprintf('Aborted! The number of assigned colleagues for topic %s on %s did not match. Correct this mistake and save again.', mb_strtoupper($letter), $date);
                    throw new LogicException($msg);
                }

                $combinedColleagues = [...$assignedColleagues, ...$bystanders];
                foreach (range(1, $nrOfVisitsThisDay) as $i) {
                    $visit = new Visit();
                    $visit->setDateString($date);
                    $visit->Topic = $topic;
                    foreach ($combinedColleagues as $userId) {
                        $user = $this->rc->getUserRepo()->find($userId);
                        assert($user instanceof User);
                        $visit->addColleague($user);
                    }
                    $this->em->persist($visit);
                }
            }
        }
        $this->em->flush();

        return new JsonResponse(['success' => true]);
    }


    #[Route('/api/get-waiting-mails')]
    #[IsGranted(Key::TYPE_CRON)]
    public function getWaitingMails(MessageBuilder $mb, MessageRecorder $mr): JsonResponse
    {
        $mails = $mb->collectAllMessages()
            ->map(fn(Email $m) => [
                'mail' => implode(' ; ', array_map(fn(Address $a) => $a->getAddress(), $m->getTo())),
                'subject' => $m->getSubject(),
                'body' => $m->getHtmlBody()
            ]);

        $transactionToken = $mr->saveTempRecordsToFile();

        return new JsonResponse(['mails' => $mails->getValues(), 'token' => $transactionToken]);
    }


    #[Route('/api/get-mail-subjects')]
    #[IsGranted(Key::TYPE_CRON)]
    public function getMailSubjects(Settings $settings): JsonResponse
    {
        return new JsonResponse(['subjects' => array_values($settings->get('mail_subjects'))]);
    }

    #[Route('/api/confirm-sent-mails')]
    #[IsGranted(Key::TYPE_CRON)]
    public function confirmSentMails(
        MessageRecorder $mr,
        Request $request,
    ): JsonResponse
    {
        $payload = $request->getPayload()->all();
        $token = $payload['token'];
        if ($payload['status'] === 'success') {
            $mr->saveTempRecordsToDB($token);
        }
        $mr->removeTempRecords($token);
        return new JsonResponse([]);
    }

    #[Route('/api/add-groups')]
    #[IsGranted(Role::SUPER_ADMIN)]
    public function addMultipleGroups(
        Request $request,
    ): JsonResponse
    {
        $payload = $request->getPayload()->all();
        $data = $payload['data'];
        $groupNumbers = $data['groupNumbers'];
        $segment = $data['segment'];
        $startYear = $data['startYear'];
        $letters = range('A', 'Z');
        $namePrefix = match($segment) {
            Segment::AK_2->value => '2',
            Segment::AK_5->value => '4'
        };
        $total = 0;

        foreach ($groupNumbers as $schoolId => $groupCount) {
            $groupCount = (int) $groupCount;
            if ($groupCount <= 0) {
                continue;
            }
            $school = $this->rc->getSchoolRepo()->find($schoolId);
            foreach (range(0, $groupCount - 1) as $i) {
                $group = new Group();
                $name = $namePrefix . ($groupCount === 1 ? ':orna' : $letters[$i]);
                $group->Name = $name;
                $group->School = $school;
                $group->Segment = Segment::from($segment);
                $group->StartYear = $startYear;
                $this->rc->getEntityManager()->persist($group);
                $total++;
            }
        }
        $this->rc->getEntityManager()->flush();

        return new JsonResponse(['groups_added' => $total]);
    }

    #[Route('/api/batch-rename-groups')]
    #[IsGranted(Role::SUPER_ADMIN)]
    public function renameMultipleGroups(
        Request $request,
    ): JsonResponse
    {
        $payload = $request->getPayload()->all();
        $data = $payload['data'];
        foreach($data as $group){
            $id = $group['group'];
            $newName = $group['name'];

            /** @var Group $group  */
            $group = $this->rc->getGroupRepo()->find($id);
            $group->Name = $newName;
            $this->rc->getEntityManager()->persist($group);
        }
        $this->rc->getEntityManager()->flush();

        return new JsonResponse(['groups_names_changed' => count($data)]);
    }

    #[Route('/api/change-editable-setting')]
    #[IsGranted(Role::SUPER_ADMIN)]
    public function changeEditableSetting(
        Request $request,
    ): JsonResponse
    {
        $payload = $request->getPayload()->all();
        $setting = $payload['setting'];
        $value = $payload['value'];
        $this->settings->save($setting, $value);

        return new JsonResponse(['success' => true]);

    }


    #[Route('/api/save-bus-data')]
    #[IsGranted(Role::SUPER_ADMIN)]
    public function updateUnknownLocations(
        Request $request,
    ): JsonResponse
    {
        $payload = $request->getPayload()->all();
        $locations = $payload['locations'] ?? [];
        $url = $payload['url'] ?? '';
        $settings = $this->busController->getSettings();

        if(!empty($locations)){
            $settings['locations'] ??= [];
            $settings['locations'] += $locations;
        }
        if(!empty($url)){
            $today = Carbon::today()->toDateString();
            $settings['urls'][$today] ??= [];
            $settings['urls'][$today][] = $this->busController->cleanUrl($url);
            $settings['urls'][$today] = array_unique($settings['urls'][$today]);
        }
        $this->busController->writeToSettings($settings);

        return new JsonResponse(['success'=> true]);
    }

    private function sendApprovalMessageForUser(User $user): void
    {
        $approvalUrl = $this->generateUrl(
            'school_overview',
            ['school' => $user->School->id],
            UrlGeneratorInterface::ABSOLUTE_URL
        );

        $chatMessage = new ChatMessage('User approval');

        $options = new SlackOptions()
            ->block(new SlackSectionBlock()
                ->text($user->FullName . ' ('. $user->Mail . ') ansöker om behörighet för ' . $user->School->Name)
            )
            ->block(new SlackDividerBlock())
            ->block(new SlackSectionBlock()->text('Bekräfta via ' . $approvalUrl));

        $chatMessage->options($options);

        $this->chatter->send($chatMessage);
    }

    private function restructurePlannedVisitArray(array $visits): array
    {
        $s = [];
        foreach ($visits as $key => $value) {
            [$d, $c] = explode('_', $key);
            [$l, $b] = explode('_', $value);
            $c = (int) $c;
            $b = ((int) $b === 0 ? 1 : 0); // invert 1 to 0 and vice versa

            $dates = $s[$l] ?? [];
            $colleagues = $dates[$d] ?? [[], []];  // 0 => assigned, 1 => bystanders
            $colleagues[$b][] = $c;
            $s[$l][$d] = $colleagues;
        }

        return $s;
    }

//    public function getClosestMatch(string $lookFor, string $searchType = 'mail'): array
//    {
//        $allPeople = $this->getAllPeople();
//        $bestMatch = $allPeople[0]; // an empty row
//        $shortestDistance = strlen($lookFor) + 1;
//        foreach($allPeople as $person){
//            if($searchType === 'mail' && mb_strtolower($person["mail"]) === $lookFor){
//                return $person;
//            }
//            if($searchType === 'name'){
//                $dist = levenshtein($lookFor, $person['displayName']);
//                if($dist === 0){
//                    return $person;
//                }
//                if($dist < $shortestDistance){
//                    $bestMatch = $person;
//                    $shortestDistance = $dist;
//                }
//            }
//        }
//        return $bestMatch;
//
//    }
//
//    private function getAllPeople(): array
//    {
//        if(empty($this->allPeople)){
//            $this->allPeople = unserialize(file_get_contents($this->kernel->getProjectDir() . '/data/all_people.txt'));
//            array_unshift($this->allPeople, array_fill_keys(array_keys($this->allPeople[0]),'')); // prepend an empty row in the beginning
//        }
//
//        return $this->allPeople;
//
//    }


}