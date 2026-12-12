<?php

namespace App\Entity;

use App\Repository\VisitRepository;
use App\Utils\Attributes\ConvertToEntityFirst;
use App\Utils\Attributes\RunOnChange;
use App\Utils\Attributes\RunOnCreation;
use App\Utils\Attributes\Serializable;
use App\Utils\ExtendedCollection;
use Carbon\Carbon;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[RunOnCreation]
#[ORM\Entity(repositoryClass: VisitRepository::class), ORM\Table(name: "visits")]
class Visit
{
    //use DefaultSerializable;

    //public array $standardMembers = ['id', 'Time', 'Status', 'BusIsBooked', 'FoodIsBooked'];

    #[ORM\Id, ORM\Column, ORM\GeneratedValue]
    #[Serializable]
    public int $id;

    #[RunOnChange(isAssociative: true)]
    #[ORM\ManyToOne(inversedBy: "Visits")]
    #[ConvertToEntityFirst]
    public ?Group $Group;

    #[ORM\Column]
    #[RunOnChange]
    public string $Date {
        get => Carbon::parse($this->Date)->toDateString();
        set(\DateTime|string $Date) {
            if ($Date instanceof \DateTime) {
                $Date = Carbon::instance($Date)->toDateString();
            }
            $this->Date = $Date;
        }
    }

    #[RunOnChange(isAssociative: true)]
    #[ORM\ManyToOne(inversedBy: "Visits")]
    public Topic $Topic;

    /** This is the owning side. The visit has many colleagues (=users)
     */
    #[RunOnChange(isCollection: true)]
    #[ORM\ManyToMany(targetEntity: User::class, inversedBy: "Visits")]
    #[ORM\JoinTable(name: "colleagues_visits")]
    public Collection $Colleagues;

    #[ORM\OneToMany(targetEntity: Note::class, mappedBy: "Visit")]
    public Collection $Notes {
        get => ExtendedCollection::create($this->Notes);
    }

    #[RunOnChange]
    #[ORM\Column]
    public bool $Confirmed = false;

    #[RunOnChange]
    #[ORM\Column(nullable: true)]
    public ?string $Time;

    #[RunOnChange]
    #[ORM\Column]
    public bool $Status = true {
        get => $this->Status;
        set(int|bool $status) => (bool) $status;
    }

    public bool $Active {
        get => $this->Status;
    }

    #[ORM\Column(type: Types::SMALLINT)]
    public int $BusStatus = 0 {
        set(int|bool $busStatus) => (int) $busStatus;
    }

    #[ORM\Column(type: Types::SMALLINT, nullable: true)]
    public ?int $Rating;

    public const int BUS_IS_BOOKED = 1;
    public const int BUS_IS_BOOKED_AND_CONFIRMED = 2;

    public function __construct()
    {
        $this->Notes = new ExtendedCollection();
        $this->Colleagues = new ExtendedCollection();
    }

    public function __toString(): string
    {
        $s = $this->getDateString() . ', ';
        $s .= $this->Topic->ShortName;
        if ($this->belongsToGroup()) {
            $s .= ', ' . mb_strtoupper($this->Group?->School->id);
            $s .= ': ' . $this->Group?->Name;
        }
        return $s;
    }

    public function belongsToGroup(): bool
    {
        return $this->Group instanceof Group;
    }

    /**
     * Swaps the group of this visit with the group of another visit of the same topic.
     *
     * @throws \InvalidArgumentException if the other visit is this visit or belongs to another topic
     */
    public function swapGroupWith(self $other): void
    {
        if ($other === $this) {
            throw new \InvalidArgumentException('Ett besök kan inte byta grupp med sig självt.');
        }

        if ($this->Topic->id !== $other->Topic->id) {
            throw new \InvalidArgumentException('Besöken måste ha samma ämne.');
        }

        $group = $this->Group;
        $this->Group = $other->Group;
        $other->Group = $group;
    }

    public function getDateInstance(): Carbon
    {
        return Carbon::parse($this->Date);
    }

    public function getDateString(): string
    {
        return $this->Date;  // TODO: remove instances of this function
    }

    public function setDateString(string $Date): void
    {
        $this->Date = $Date; // TODO: remove instances of this function
    }

    public function addColleague(User $user): void
    {
        $this->Colleagues->add($user);
    }

    public function removeColleague(User $user): void
    {
        $this->Colleagues->removeElement($user);
    }

    public function hasCustomTime(): bool
    {
        return !empty($this->Time);
    }

    public function BusIsAtLeastBooked(): bool
    {
        return $this->BusStatus !== 0;
    }

    public function needsBus(): bool
    {
        if (!$this->Active || !$this->belongsToGroup()) {
            return false;
        }
        return $this->Group?->School->needsBus($this->Topic->Location);
    }

    public function needsFood(): bool
    {
        if (!$this->belongsToGroup()) {
            return false;
        }
        return !empty($this->Topic->Food);
    }

    public function hasRating(): bool
    {
        return $this->Rating !== null;
    }

    public function isAfter(Carbon $date): bool
    {
        return $date->lte($this->getDateInstance());
    }

    public function isBefore(Carbon $futureDate): bool
    {
        return $futureDate->gt($this->getDateInstance());
    }

    public function isAfterToday(): bool
    {
        return $this->isAfter(Carbon::today());
    }

    /**
     * @return int Returns 0 if dates are equal, +1 if argument is later than this visit, otherwise -1
     */
    public function compareDateWithVisit(self $visit): int
    {
        $d1 = $this->getDateInstance();
        $d2 = $visit->getDateInstance();

        if($d1->eq($d2)){
            return 0;
        }

        return $d1->lte($d2) ? -1 : 1;
    }


    public function getLabel(): string
    {
        $vars = [$this->Topic->ShortName];
        $txt = '%s (Reservtillfälle)';

        if ($this->belongsToGroup()) {
            $txt = '%s med %s från %s (%s)';
            $vars = array_merge($vars, [
                $this->Group?->Name,
                $this->Group?->School->Name,
                $this->Group?->User?->FullName
            ]);
        }

        return sprintf($txt, ...$vars);
    }

}