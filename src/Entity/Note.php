<?php

namespace App\Entity;

use App\Repository\NoteRepository;
use App\Utils\Attributes\ConvertToEntityFirst;
use App\Utils\Attributes\RunOnChange;
use App\Utils\Attributes\RunOnCreation;
use Carbon\Carbon;
use DateTime;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Security\Core\User\UserInterface;

#[RunOnCreation]
#[ORM\Entity(repositoryClass: NoteRepository::class), ORM\Table(name: "notes")]
class Note
{
    #[ORM\Id, ORM\Column, ORM\GeneratedValue]
    public int $id;

    #[ORM\ManyToOne(inversedBy: "Notes")]
    #[ConvertToEntityFirst]
    public Visit $Visit;

    #[ORM\ManyToOne(inversedBy: "Notes")]
    #[ConvertToEntityFirst]
    public User $User {
        set(UserInterface|User $user) {
            $this->User = $user;
        }
    }

    #[ORM\Column(type: Types::TEXT)]
    #[RunOnChange]
    public string $Text;

    // TODO: Implement GEDMO timestampable (on=update)
    #[ORM\Column(nullable: true)]
    public ?DateTime $LastUpdate;

    public function __construct()
    {
        $this->LastUpdate = Carbon::now();
    }





}