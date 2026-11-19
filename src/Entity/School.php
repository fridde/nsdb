<?php

namespace App\Entity;

use App\Enums\Segment;
use App\Repository\SchoolRepository;
use App\Utils\Attributes\ConvertToEntityFirst;
use App\Utils\ExtendedCollection;
use Carbon\Carbon;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;


#[ORM\Entity(repositoryClass: SchoolRepository::class), ORM\Table(name: "schools")]
class School
{
    //public array $standard_members = ['id', 'Name', 'Status', 'BusRule', 'FoodRule', 'Status'];

    public const string NATURSKOLAN = 'natu';

    #[ORM\Id, ORM\Column]
    public string $id;

    #[ORM\Column]
    public string $Name;

    #[ORM\Column(nullable: true)]
    public ?string $Coordinates;

    #[ORM\Column(type: Types::SMALLINT)]
    public int $VisitOrder;

    #[ORM\Column(options: ["default" => 0])]
    public int $BusRule = 0;

    #[ORM\Column]
    public bool $Status = true {
        set(int|bool $status) => (bool) $status;
    }

    #[ORM\OneToMany(targetEntity: Group::class, mappedBy: "School")]
    #[ORM\OrderBy(["Name" => "ASC"])]
    public Collection $Groups;

    #[ORM\OneToMany(targetEntity: User::class, mappedBy: "School")]
    #[ORM\OrderBy(["FirstName" => "ASC"])]
    public protected(set) Collection $Users;


    public function __construct()
    {
        $this->Groups = new ExtendedCollection();
        $this->Users = new ExtendedCollection();
    }

    public function __toString(): string
    {
        return $this->Name;
    }

    public function equals(self $school): bool
    {
        return $this->id === $school->id;
    }

    public function addLocationToBusRule(Location $location): void
    {
        $locationBusValue = 1 << $location->id;  // 2^id

        $this->BusRule |= $locationBusValue;
    }

    public function removeLocationFromBusRule(Location $location): void
    {
        $locationBusValue = 1 << $location->id; // 2^id

        $this->BusRule ^= $locationBusValue; // removes the corresponding bit
    }

    public function updateBusRule(Location $location, bool $needsBus): void
    {
        if ($needsBus) {
            $this->addLocationToBusRule($location);
        } else {
            $this->removeLocationFromBusRule($location);
        }
    }

    public function needsBus(?Location $location = null): bool
    {
        if ($location === null) {
            return false;
        }
        $locationBusValue = 1 << $location->id;

        return $this->BusRule & $locationBusValue; // bitwise
    }

    #[ConvertToEntityFirst]
    public function addUser(User $User): void
    {
        $this->Users->add($User);
    }

    /**
     * @param bool|int|null $startYear If null, the current year is assumed. If false, all years are included
     */
    public function getActiveGroupsBySegmentAndYear(Segment $segment, bool|int|null $startYear = null): Collection
    {
        $startYear = $startYear ?? Carbon::today()->year;

        return $this->Groups->filter(fn(Group $g) =>
            ($startYear === false || $g->hasStartYear($startYear))
            && ($g->isSegment($segment))
            && ($g->isActive())
        );
    }

    public function getSegments(): ExtendedCollection
    {
        return ExtendedCollection::create(
            $this->Groups
                ->filter(fn(Group $g) => $g->isActive())
                ->map(fn(Group $g) => $g->Segment))
            ->unique();
    }

    public function hasSegment(Segment $segment): bool
    {
        return ! $this->getActiveGroupsBySegmentAndYear($segment, false)->isEmpty();
    }

    public function getNrActiveGroupsBySegmentAndYear(Segment $segment, int|null $startYear = null): int
    {
        return $this->getActiveGroupsBySegmentAndYear($segment, $startYear)->count();
    }

//    public function isNaturskolan(): bool
//    {
//        return $this->getId() === self::NATURSKOLAN;
//    }


}