<?php

namespace App\Entity;

use App\Enums\Segment;
use App\Repository\GroupRepository;
use App\Utils\Attributes\ConvertToEntityFirst;
use App\Utils\Attributes\RunOnChange;
use App\Utils\ExtendedCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: GroupRepository::class), ORM\Table(name: "groups")]
class Group
{
    //use DefaultSerializable;

    //public array $standardMembers = ['id', 'Name', 'Segment', 'StartYear', 'NumberStudents', 'Info'];

    #[ORM\Id, ORM\Column, ORM\GeneratedValue]
    public int $id;

    #[ORM\Column(nullable: true)]
    #[RunOnChange]
    public ?string $Name;

    #[ORM\ManyToOne(inversedBy: "Groups")]
    #[RunOnChange(isAssociative: true)]
    public protected(set) ?User $User;

    #[ORM\ManyToOne(inversedBy: "Groups")]
    public protected(set) School $School;

    #[ORM\Column(nullable: true, enumType: Segment::class)]
    public ?Segment $Segment;

    #[ORM\Column(type: Types::SMALLINT, nullable: true)]
    public ?int $StartYear;

    #[ORM\Column(type: Types::SMALLINT, nullable: true)]
    #[RunOnChange]
    public ?int $NumberStudents;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    #[RunOnChange]
    public ?string $Info;

    #[ORM\Column]
    #[RunOnChange]
    public bool $Status = true;

    #[ORM\OneToMany(targetEntity: Visit::class, mappedBy: "Group")]
    #[ORM\OrderBy(['Date' => 'ASC'])]
    public Collection $Visits;

    public function __construct()
    {
        $this->Visits = new ExtendedCollection();
    }

    public function __toString(): string
    {
        $s = '[' . mb_strtoupper($this->School->id) . ':';
        $s .= $this->Segment->value . '] ' . $this->Name;
        $s .= $this->isActive() ? '' : ' (inaktiv)';

        return $s;
    }


    #[ConvertToEntityFirst]
    public function setUser(?User $User = null): void
    {
        $this->User = $User;
    }

    public function hasUser(): bool
    {
        return $this->User !== null;
    }

    #[ConvertToEntityFirst]
    public function setSchool(School $School): void
    {
        $this->School = $School;
    }

    public function isSegment(Segment $segment): bool
    {
        return $this->Segment === $segment;
    }

    public function getSegmentString(): string
    {
        return $this->Segment->value;
    }

    public function setSegmentString(string $SegmentString): void
    {
        $this->Segment = Segment::from($SegmentString);
    }

    public function hasStartYear(int $StartYear): bool
    {
        return $this->StartYear === $StartYear;
    }

    /**
     * Used in GroupCrudController::configureFields()
    */
    public function getShortInfo(): ?string
    {
        if($this->Info === null){
            return null;
        }
        $length = 50;
        $return = substr($this->Info, 0, 50);
        if(strlen($this->Info) > $length){
            $return .= '[...]';
        }
        return $return;
    }

    public function isActive(): bool
    {
        return $this->Status;
    }

    public function getLabel(): string
    {
        return (string)$this;
    }

    public function getVisits(): ExtendedCollection
    {
        return ExtendedCollection::create($this->Visits);
    }

    public function getActiveVisits(): ExtendedCollection
    {
        return $this->getVisits()->filter(fn(Visit $v) => $v->isActive());
    }

    public function getNotes(): ExtendedCollection
    {
        return $this->getVisits()
            ->map(fn(Visit $v) => $v->Notes)
            ->collapse();
    }

    public function hasFutureVisit(): bool
    {
        return $this->getNextVisit() !== null;
    }

    public function getFutureVisits(): ExtendedCollection
    {
        return $this->getVisits()->filter(
            fn(Visit $v) => $v->isAfterToday() && $v->isActive()
        );
    }

    public function getNextVisit(): ?Visit
    {
        return $this->getFutureVisits()->first();
    }

}