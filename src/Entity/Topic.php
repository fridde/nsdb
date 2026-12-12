<?php

namespace App\Entity;

use App\Enums\Segment;
use App\Repository\TopicRepository;
use App\Utils\ExtendedCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;


#[ORM\Entity(repositoryClass: TopicRepository::class), ORM\Table(name: "topics")]
class Topic
{
    #[ORM\Id, ORM\Column, ORM\GeneratedValue]
    public int $id;

    #[ORM\Column(nullable: true, enumType: Segment::class)]
    public ?Segment $Segment = null {
        set(Segment|string|null $Segment) {
            $this->Segment = match (true) {
                $Segment instanceof Segment => $Segment,
                $Segment === null => null,
                default => Segment::tryFrom($Segment),
            };
        }
    }

    #[ORM\Column(type: Types::SMALLINT)]
    public int $VisitOrder = -1;

    #[ORM\Column]
    public string $ShortName;

    #[ORM\Column(nullable: true)]
    public ?string $LongName = null;

    #[ORM\Column(nullable: true)]
    public ?string $Symbol = null;

    #[ORM\Column(nullable: true)]
    public ?float $ColleaguesPerGroup = 1.0;

    #[ORM\ManyToOne(inversedBy: "Topics")]
    public Location $Location;

    #[ORM\Column(nullable: true)]
    public ?string $Food;

    #[ORM\Column(nullable: true)]
    public ?string $Url;

    #[ORM\Column]
    public bool $Status = true;

    public bool $Active {
        get => $this->Status;
    }

    #[ORM\OneToMany(targetEntity: Visit::class, mappedBy: "Topic")]
    #[ORM\OrderBy(["Date" => "ASC"])]
    public private(set) Collection $Visits;

    public function __construct()
    {
        $this->Visits = new ExtendedCollection();
    }

    public function __toString()
    {
        $s = '[' . $this->Segment->value;
        $s .= ':' . $this->VisitOrder;
        $s .= '] ' . $this->ShortName;

        return $s;
    }

    public function getSegmentString(): string
    {
        return $this->Segment->value;
    }

    public function setSegmentString(string $SegmentString): void
    {
        $this->Segment = $SegmentString; // goes through the setter!
    }


    public function getLongestName(): ?string
    {
        return $this->LongName ?? $this->ShortName;
    }

    public bool $SymbolNotEmpty {
        get => $this->Symbol !== null;
    }

    public function getFutureVisits(): Collection
    {
        return $this->Visits->filter(fn(Visit $v) => $v->isAfterToday());
    }

    public function hasFutureVisits(): bool
    {
        return !$this->getFutureVisits()->isEmpty();
    }


}