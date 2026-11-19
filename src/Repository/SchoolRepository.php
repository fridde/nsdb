<?php

namespace App\Repository;

use App\Entity\School;
use App\Utils\ExtendedCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\EntityRepository;

class SchoolRepository extends EntityRepository
{
    use Filterable;

    public function getActiveSchools(): ExtendedCollection
    {
        $this->isActive();
        return $this->getMatching();
    }

    public function getActiveSchoolsByVisitOrder(): ExtendedCollection
    {
        $sortFunction = fn(School $s1, School $s2) => $s1->VisitOrder - $s2->VisitOrder;

        return $this->getActiveSchools()->sortByFunction($sortFunction);
    }

}