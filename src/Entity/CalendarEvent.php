<?php

namespace App\Entity;

use App\Repository\CalendarEventRepository;
use App\Utils\Attributes\RunOnChange;
use App\Utils\Attributes\RunOnCreation;
use DateTime;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[RunOnCreation]
#[ORM\Entity(repositoryClass: CalendarEventRepository::class)]
#[ORM\Table(name: "calendar_events")]
class CalendarEvent
{
    #[ORM\Id, ORM\Column(nullable: true), ORM\GeneratedValue]
    public ?int $id = null;

    #[ORM\Column]
    #[RunOnChange]
    public string $StartDate;

    #[ORM\Column(nullable: true)]
    #[RunOnChange]
    public ?string $EndDate = null;

    #[ORM\Column(nullable: true)]
    #[RunOnChange]
    public ?string $Time = null;

    #[ORM\Column]
    #[RunOnChange]
    public string $Title;

    #[ORM\Column]
    #[RunOnChange]
    public bool $Status = true;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    #[RunOnChange]
    public ?string $Description = null;

    #[ORM\Column(nullable: true)]
    #[RunOnChange]
    public ?string $Location = null;

    public function hasEndDate(): bool
    {
        return !empty($this->EndDate);
    }


}