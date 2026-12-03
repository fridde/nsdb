<?php

namespace App\Repository;

use App\Entity\School;
use App\Entity\User;
use App\Security\Role;
use App\Utils\Attributes\FilterMethod;
use App\Utils\ExtendedCollection;
use Doctrine\Common\Collections\Criteria;
use Doctrine\Common\Collections\Order;
use Doctrine\ORM\EntityRepository;

class UserRepository extends EntityRepository
{
    use Filterable;

    #[FilterMethod('school')]
    public function hasSchool(School $school): self
    {
        // Criteria cannot filter on a ManyToMany relation, so the ids of the users
        // having this school as an extra school are fetched first.
        $extraSchoolUserIds = array_column(
            $this->createQueryBuilder('u')
                ->select('u.id')
                ->innerJoin('u.ExtraSchools', 'es')
                ->where('es.id = :school')
                ->setParameter('school', $school->id)
                ->getQuery()
                ->getScalarResult(),
            'id'
        );

        $this->setCriteriaIfNotSet();
        $expr = Criteria::expr();
        $condition = $expr->eq('School', $school);
        if (!empty($extraSchoolUserIds)) {
            $condition = array_map('intval', $extraSchoolUserIds)
                    |> (fn($x) => $expr->in('id', $x))
                    |> (fn($x) => $expr->orX($condition, $x));
        }
        $this->criteria->andWhere($condition);

        return $this;
    }

    public function orderedBy(array $fields = ['FirstName', 'LastName']): self
    {
        $orders = array_fill_keys($fields, Order::Ascending->value);

        return $this->addMultipleOrders($orders);
    }

    public function findOneByMail($mail): ?User
    {
        return $this->findOneBy(['Mail' => $mail]);
    }

    public function getColleagues(): ExtendedCollection
    {
        return $this
            ->isActive()
            ->hasSchool($this->getEntityManager()->find(School::class, School::NATURSKOLAN))
            ->orderedBy(['Acronym'])
            ->getMatching();
    }

    public function getActiveUsersWithFutureVisits(): ExtendedCollection
    {
        return $this->isActive()->getMatching()
            ->filter(fn(User $u) => $u->hasGroupWithFutureVisit());
    }

    public function getSchoolAdmins(): ExtendedCollection
    {
        return $this->isActive()->getMatching()
            ->filter(fn(User $u) => $u->hasRole(Role::SCHOOL_ADMIN));
    }

//    public function getClosestMatch(ExtendedCollection $allUsers, string $completeName): ?User
//    {
//        $shortest = 999;
//        $closest = $allUsers->first();
//
//        foreach($allUsers as $user){
//            /** @var User $user  */
//            $distance = levenshtein($completeName, $user->FullName);
//            if($distance < $shortest){
//                $closest = $user;
//                $shortest = $distance;
//            }
//            if($shortest === 0){
//                break;
//            }
//        }
//        return $closest;
//    }






}