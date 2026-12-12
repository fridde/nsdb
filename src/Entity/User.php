<?php

namespace App\Entity;

use App\Enums\Segment;
use App\Repository\UserRepository;
use App\Security\Role;
use App\Utils\Attributes\ConvertToEntityFirst;
use App\Utils\Attributes\RunOnChange;
use App\Utils\Attributes\RunOnCreation;
use App\Utils\ExtendedCollection;
use Carbon\Carbon;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Security\Core\User\UserInterface;


#[ORM\Entity(repositoryClass: UserRepository::class), ORM\Table(name: "users")]
#[RunOnCreation]
class User implements UserInterface
{
    //use DefaultSerializable;

    // public array $standardMembers = ['id', 'FirstName', 'LastName', 'Mobil', 'Mail', 'Acronym'];

    #[ORM\Id, ORM\Column, ORM\GeneratedValue]
    public int $id;

    #[ORM\Column(nullable: true)]
    #[RunOnChange]
    public ?string $FirstName = null;

    #[ORM\Column(nullable: true)]
    #[RunOnChange]
    public ?string $LastName = null;

    #[ORM\Column(nullable: true)]
    #[RunOnChange]
    public ?string $Mobil = null;

    #[ORM\Column(unique: true)]
    #[RunOnChange]
    public string $Mail {
        set => mb_strtolower(trim($value));
    }

    #[ORM\ManyToOne(inversedBy: "Users")]
    #[ConvertToEntityFirst]
    public School $School;

    /** Additional schools the user has the same access to as to the primary school (see $School) */
    #[ORM\ManyToMany(targetEntity: School::class)]
    protected Collection $ExtraSchools;

    #[ORM\Column(type: Types::JSON)]
    protected array $Roles = [];

    #[ORM\Column(nullable: true)]
    #[RunOnChange]
    public ?string $Acronym = null;

    public ?string $AcronymLetter {
        get => array_last(explode(':', $this->Acronym ?? '0:'));
    }

    public int $AcronymNumber {
        get => (int)array_first(explode(':', $this->Acronym ?? '0:'));
    }

    #[ORM\Column]
    #[RunOnChange]
    public bool $Status = true;  // means active

    public bool $Active {
        get => $this->Status;
    }

    #[ORM\Column]
    public \DateTime $Created;

    #[ORM\OneToMany(targetEntity: Group::class, mappedBy: "User")]
    #[ORM\OrderBy(['Name' => 'ASC'])]
    protected Collection $Groups;

    #[ORM\ManyToMany(targetEntity: Visit::class, mappedBy: "Colleagues")]
    protected Collection $Visits;

    #[ORM\OneToMany(targetEntity: Note::class, mappedBy: "User")]
    protected Collection $Notes;

    #[ORM\OneToMany(targetEntity: Record::class, mappedBy: "User")]
    protected Collection $Records;

    public function __construct()
    {
        $this->Created = Carbon::now();

        $this->ExtraSchools = new ExtendedCollection();
        $this->Visits = new ExtendedCollection();
        $this->Groups = new ExtendedCollection();
        $this->Notes = new ExtendedCollection();
        $this->Records = new ExtendedCollection();
    }

    public function __toString(): string
    {
        return $this->FullName . ' [' . mb_strtoupper($this->School->id) . ']';
    }

    public string $FullName {
        get => $this->FirstName . ' ' . $this->LastName;
    }

    public ?string $MobilInPlusFormat {
        get {
            $nr = $this->Mobil;
            if (empty($nr) || str_starts_with($nr, '+46')) {
                return $nr;
            }
            $nr = ltrim(filter_var($nr, FILTER_SANITIZE_NUMBER_INT), '0');
            return '+46' . str_replace('-', '', $nr);
        }
    }

    public function hasMobil(): bool
    {
        return !empty($this->Mobil);
    }

    /** The primary school first, followed by all extra schools */
    public array $Schools {
        get => [$this->School, ...$this->ExtraSchools->getValues()];
    }

    public function hasAccessToSchool(School $school): bool
    {
        return array_any($this->Schools, fn($ownSchool) => $ownSchool->equals($school));

    }

    public function hasSameSchoolAs(self $user): bool
    {
        return array_any($user->Schools, fn($school) => $this->hasAccessToSchool($school));

    }

    public function getExtraSchools(): ExtendedCollection
    {
        return ExtendedCollection::create($this->ExtraSchools);
    }

    public function addExtraSchool(School $school): void
    {
        if ($this->hasAccessToSchool($school)) {
            return;
        }
        $this->ExtraSchools->add($school);
    }

    public function removeExtraSchool(School $school): void
    {
        foreach ($this->ExtraSchools as $key => $extraSchool) {
            if ($extraSchool->equals($school)) {
                $this->ExtraSchools->remove($key);
            }
        }
    }

    public function addRole(string $role): void
    {
        $this->Roles = Role::addRole($role, $this->getRoles());
    }

    public function addRoles(array $roles): void
    {
        $this->Roles = Role::addRoles($roles, $this->getRoles());
    }

    public function removeRole(string $role): void
    {
        $this->Roles = Role::removeRole($role, $this->getRoles());
    }

    public function removeRoles(array $roles): void
    {
        $this->Roles = Role::removeRoles($roles, $this->getRoles());
    }

    public function getRoles(): array
    {
        return Role::addRole(Role::USER, $this->Roles);
    }

    public function hasRole(string $role): bool
    {
        return in_array($role, $this->getRoles(), true);
    }

    public function hasAtLeastRole(string $role): bool
    {
        $highest = Role::getHighestRole($this->getRoles());

        return Role::isAtLeast($highest, $role);
    }

    public function isPending(): bool
    {
        return !$this->hasAtLeastRole(Role::ACTIVE_USER);
    }

    public function getFilteredAcronym(): ?string
    {
        if ($this->Acronym === null) {
            return null;
        }
        if (str_contains($this->Acronym, ':')) {
            return explode(':', $this->Acronym)[1];
        }
        return $this->Acronym;
    }

    public function getCreated(): Carbon
    {
        return Carbon::instance($this->Created);
    }

    public function getGroups(): ExtendedCollection
    {
        return ExtendedCollection::create($this->Groups);
    }

    public function getActiveGroups(): ExtendedCollection
    {
        return $this->getGroups()->filter(fn(Group $g) => $g->Active);
    }

    public function getRecords(): ExtendedCollection
    {
        return ExtendedCollection::create($this->Records);
    }

    public function getSegment(): ?Segment
    {
        /** @var Group $group */
        $group = $this->getGroups()->first();

        return $group?->Segment;
    }

    public function hasGroupWithFutureVisit(): bool
    {
        return $this->getGroups()
            ->filter(fn(Group $g) => $g->hasFutureVisit())
            ->isNotEmpty();
    }

    public function hasActiveGroupInSegment(Segment $segment): bool
    {
        return $this->getGroups()
            ->filter(fn(Group $g) => $g->Active && $g->belongsToSegment($segment))
            ->isNotEmpty();
    }

    public function getNextVisit(): ?Visit
    {
        return $this->getGroups()
            ->map(fn(Group $g) => $g->getNextVisit())
            ->removeNull()
            ->sortByFunction(fn(Visit $v1, Visit $v2) => $v1->compareDateWithVisit($v2))
            ->first();
    }

    public function nextVisitIsBefore(Carbon $date): bool
    {
        return $this->getNextVisit()?->getDateInstance()->lt($date) ?? false;
    }

    public function getAllVisits(): ExtendedCollection
    {
        return $this->getGroups()
            ->map(fn(Group $g) => $g->getVisits())
            ->collapse();
    }

    public function getFutureVisits(): ExtendedCollection
    {
        return $this->getGroups()
            ->map(fn(Group $g) => $g->getFutureVisits())
            ->collapse()
            ->sortByFunction(fn(Visit $v1, Visit $v2) => $v1->getDateInstance()->lt($v2->getDateInstance()) ? -1 : 1);
    }

    public function getFutureVisitsUntil(Carbon $until): ExtendedCollection
    {
        return $this->getFutureVisits()->filter(fn(Visit $v) => $v->getDateInstance()->lte($until));
    }

    public function getUnconfirmedFutureVisitsUntil(Carbon $until): ExtendedCollection
    {
        return $this->getFutureVisitsUntil($until)->filter(fn(Visit $v) => !$v->Confirmed);
    }

    /** Code below is necessary to implement \Symfony\Component\Security\Core\User\UserInterface
     *||||||||||||||||||||||||||||||||||||||||||||||||||||||||||||||||||||||||||||
     * vvvvvvvvvvvvvvvvvvvvvvvvvvvvvvvvvvvvvvvvvvvvvvvvvvvvvvvvvvvvvvvvvvvvvvvvvvvv
     */

    public function getUserIdentifier(): string
    {
        return $this->Mail;
    }

    public function getUsername(): ?string
    {
        return $this->Mail;
    }

    public function getPassword(): ?string
    {
        return null;
    }

    public function getSalt(): ?string
    {
        return null;
    }

    public function eraseCredentials(): void
    {
    }


}