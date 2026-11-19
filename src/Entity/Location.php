<?php

namespace App\Entity;

use App\Repository\LocationRepository;
use App\Utils\ExtendedCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;


#[ORM\Entity(repositoryClass: LocationRepository::class), ORM\Table(name: "locations")]
class Location
{
    #[ORM\Id, ORM\Column, ORM\GeneratedValue]
    public int $id;

    #[ORM\Column]
    public string $Name;

    #[ORM\Column(nullable: true)]
    public ?string $Coordinates;

    #[ORM\Column(nullable: true)]
    public ?string $Description;

    #[ORM\Column]
    public bool $Status = true;

    public bool $Active {
        get => $this->Status;
    }


    #[ORM\OneToMany(targetEntity: Topic::class, mappedBy: "Location")]
    protected Collection $Topics;


    public function __construct()
    {
        $this->Topics = new ExtendedCollection();
    }

    public function __toString(): string
    {
        return $this->Name;
    }

    public function isActive(): bool
    {
        return $this->Status;
    }

}