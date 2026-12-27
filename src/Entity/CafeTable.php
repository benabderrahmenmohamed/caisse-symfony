<?php

namespace App\Entity;

use App\Repository\CafeTableRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: CafeTableRepository::class)]
#[ORM\Table(name: 'cafe_table')]
class CafeTable
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(['table:read', 'order:read'])]
    private ?int $id = null;

    // unique: the database also refuses two tables with the same number
    #[ORM\Column(type: 'integer', unique: true)]
    #[Assert\Range(min: 1, max: 1000, notInRangeMessage: 'The number must be between 1 and 1000.')]
    #[Groups(['table:read', 'order:read'])]
    private ?int $number = null;

    #[ORM\Column(type: 'integer')]
    #[Assert\Range(min: 1, max: 100, notInRangeMessage: 'The seats must be between 1 and 100.')]
    #[Groups(['table:read'])]
    private ?int $seats = null;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getNumber(): ?int
    {
        return $this->number;
    }

    public function setNumber(int $number): static
    {
        $this->number = $number;

        return $this;
    }

    public function getSeats(): ?int
    {
        return $this->seats;
    }

    public function setSeats(int $seats): static
    {
        $this->seats = $seats;

        return $this;
    }
}
