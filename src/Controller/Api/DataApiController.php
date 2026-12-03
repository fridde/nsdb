<?php

namespace App\Controller\Api;

use App\Entity\Group;
use App\Entity\Note;
use App\Entity\User;
use App\Entity\Visit;
use App\Repository\Filterable;
use App\Security\Role;
use App\Security\Voter\SameSchoolVoter;
use App\Utils\Attributes\ConvertToEntityFirst;
use App\Utils\RepoContainer;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use ReflectionNamedType;
use ReflectionType;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Bundle\SecurityBundle\Security;


class DataApiController extends AbstractController
{
    private ?Request $request;
    private EntityManagerInterface $em;

    public function __construct(
        RequestStack                   $requestStack,
        private readonly RepoContainer $rc,
        private readonly Security      $security
    )
    {
        $this->em = $rc->getEntityManager();
        $this->request = $requestStack->getCurrentRequest();
    }

    #[Route(
        '/api/user/{user}',
        methods: ['POST']
    )]
    #[IsGranted(SameSchoolVoter::EDIT, 'user')]
    public function updateUser(User $user): JsonResponse
    {
        $this->updateEntityData($user);
        return $this->asJson(['success' => true]);
    }

    #[Route(
        '/api/create/user',
        methods: ['POST']
    )]
    #[IsGranted(Role::ACTIVE_USER)]
    public function createUser(
        Request $request,
    ): JsonResponse
    {
        $data = $request->getPayload()->all('user');
        /** @var User $requestingUser  */
        $requestingUser = $this->security->getUser();

        $tempId = $data['id'];
        unset($data['id']);
        $user = new User();
        $this->updateSingleEntity($user, $data);

        if(!($this->security->isGranted(Role::SUPER_ADMIN) || $requestingUser->hasSameSchoolAs($user))){
            throw $this->createAccessDeniedException();
        }
        $user->addRole(Role::ACTIVE_USER);
        try {
            $this->em->flush();
        } catch(UniqueConstraintViolationException $ue){
            $msg = 'En %s användare med mejladress "%s" finns redan i databasen och tillhör %s. ';
            $msg .= 'Kontakta oss ifall detta bör ändras!';
            $active = $user->Status ? 'aktiv' : 'inaktiv';
            throw new \DomainException(sprintf($msg, $active, $user->Mail, $user->School->Name));
        }

        return $this->asJson(['temp_id' => $tempId, 'user_id' => $user->id]);
    }

    #[Route(
        '/api/delete/user/{user}',
        methods: ['POST']
    )]
    #[IsGranted(SameSchoolVoter::DELETE , 'user')]
    public function deleteUser(User $user): JsonResponse
    {
        if($user->hasGroupWithFutureVisit()){
            $msg = 'Användaren %s har fortfarande besök kvar och bör inte tas bort. Kontakta oss om det inte verkar stämma.';
            throw new \RuntimeException(sprintf($msg, $user->Mail));
        }
        $user->Status = false;
        $this->em->flush();

        return $this->asJson([
            'user_id' => $user->id
        ]);
    }

    #[Route(
        '/api/visit/{visit}',
        methods: ['POST']
    )]
    #[IsGranted('edit', subject: 'visit')]
    public function updateVisit(Visit $visit): JsonResponse
    {
        $this->updateEntityData($visit);
        return $this->asJson(['success' => true]);
    }

    #[Route(
        '/api/rate-visit/{visit}',
        methods: ['POST']
    )]
    #[IsGranted('confirm', subject: 'visit')]
    public function rateVisit(Visit $visit): JsonResponse
    {
        $this->updateEntityData($visit);
        return $this->asJson(['success' => true]);
    }

    #[Route(
        '/api/note/{note}',
        methods: ['GET', 'POST']
    )]
    #[IsGranted(Role::SUPER_ADMIN)]
    public function updateNoteForVisit(
        ?Note $note,
        Request $request,
    ): Response
    {

        $visitId = $request->getPayload()->getInt('visit');
        if(!($note instanceof Note)){
            /** @var Visit $visit */
            $visit = $this->rc->getVisitRepo()->find($visitId);
            $user = $this->getUser();
            $crit = ['Visit' => $visit, 'User' => $user];
            /** @noinspection CallableParameterUseCaseInTypeContextInspection */
            $note = $this->rc->getNoteRepo()->findOneBy($crit);
            if(!($note instanceof Note) && ($user instanceof User)){
                $note = new Note();
                $note->User = $user;
                $note->Visit = $visit;
                $this->em->persist($note);
            }
        }
        $note->Text =$request->getPayload()->getString('text');
        $this->em->flush();

        return $this->json(['success' => true, 'note_id' => $note->getId()]);
    }


    #[Route(
        '/api/group/{group}',
        methods: ['POST']
    )]
    #[IsGranted(SameSchoolVoter::EDIT, 'group')]
    public function updateGroup(Group $group): JsonResponse
    {
        //throw new \Exception('this amazing error message');
        $this->updateEntityData($group);
        return $this->asJson(['success' => true]);
    }

    public function updateMultipleEntities(
        string $className,
        ?array $entities = null

    ): void
    {
        $repo = $this->em->getRepository($className);

        foreach ($entities as $id => $entityData) {
            $entity = $repo->find($id);
            $this->updateSingleEntity($entity, $entityData);
        }
        $this->em->flush();
    }

    public function updateSingleEntity($e, array $data = []): void
    {
        foreach ($data as $property => $newValue) {
            $newValue = $this->convertToEntityIfNecessary($e, $property, $newValue);
            $e->$property = ($newValue);
        }
        $this->em->persist($e);
    }

    private function updateEntityData($e, ?array $data = null): void
    {
        $data ??= $this->request->getPayload()->all('updates');
        $this->updateSingleEntity($e, $data);
        $this->em->flush();
    }



    private function asJson($data): JsonResponse
    {
        return new JsonResponse((array) $data);
    }

    private function convertToEntityIfNecessary($e, string $propertyName, $value): mixed
    {
        $reflector = new \ReflectionClass($e);
        $property = $reflector->getProperty($propertyName);
        $attributes = $property->getAttributes(ConvertToEntityFirst::class);
        if (empty($attributes)) {
            return $value;
        }
        $typeName = $property->getType()->getName();

        if (is_object($value) && \str_ends_with(get_class($value), $typeName)) {  // this covers both the FQCN and the short version
            return $value;
        }

        $entity = $this->em->find($typeName, $value);
        if (empty($entity)) {
            throw new \RuntimeException('An entity of the type ' . $typeName . ' and id ' . $value . ' does not exist');
        }

        return $entity;
    }

    private function getFiltered(string $fqcn): array
    {
        /** @var Filterable $repo */
        $repo = $this->em->getRepository($fqcn);

        $filter = $repo->translateFilterFromRequest($this->request);

        $criteria = $repo->applyFilterFunctions($filter);
        /** @var EntityRepository $repo */

        return $repo->matching($criteria)->toArray();
    }


}