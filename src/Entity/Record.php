<?php

namespace App\Entity;

use App\Repository\RecordRepository;
use Carbon\Carbon;
use DateTime;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: RecordRepository::class), ORM\Table(name: "recordings")]
class Record
{
    #[ORM\Id, ORM\Column, ORM\GeneratedValue]
    public protected(set) int $id;

    #[ORM\Column]
    public string $Type;

    #[ORM\Column(type: Types::JSON)]
    public array $Content = [];

    #[ORM\Column]
    public DateTime $Created;

    #[ORM\ManyToOne(inversedBy: "Records")]
    public ?User $User = null;

    public function __construct(?string $type = null)
    {
        if(null !== $type){
            $this->Type = $type;
        }
        $this->Created = Carbon::now();
    }


    public function TypeEquals(string $type): bool
    {
        return $this->Type === $type;
    }



    public function getFromContent(string $key)
    {
        return $this->Content[$key] ?? null;
    }

    public function hasInContent(...$args): bool
    {
        $args = match(count($args)) {
            1 => $args[0],
            2 => [$args[0] => $args[1]],
            default => throw new \InvalidArgumentException('This method accepts either 1 or 2 arguments')
        };

        if (array_any($args, fn($val, $field) => $this->Content[$field] !== $val)) {
            return false;
        }
        return true;
    }

    public function addToContent(string $key, $value): void
    {
        $this->Content[$key] = $value;
    }

    public function wasCreatedAfter(Carbon $date): bool
    {
        return $this->Created->gt($date);
    }

    public function hasUser(): bool
    {
        return $this->User !== null;
    }

    public function __serialize(): array
    {
        return [
            'Type' => $this->Type,
            'Content' => $this->Content,
            'Created' => $this->Created->toIso8601String(),
            'User' => serialize($this->User)
        ];
    }

    public function __unserialize(array $data): void
    {
        $this->Type = $data['Type'];
        $this->Content = $data['Content'];
        $this->Created = Carbon::create($data['Created']);
        $this->User = unserialize($data['User'], ['allowed_classes' => [User::class]]);
    }

}