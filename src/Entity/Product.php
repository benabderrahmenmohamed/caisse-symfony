<?php

namespace App\Entity;

use App\Repository\ProductRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: ProductRepository::class)]
#[ORM\Table(name: 'product')]
class Product
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(['product:read', 'order:read'])]
    private ?int $id = null;

    #[ORM\Column(type: 'string', length: 255)]
    #[Assert\NotBlank(message: 'The name is required.')]
    #[Assert\Length(max: 255, maxMessage: 'The name is too long (255 characters maximum).')]
    #[Groups(['product:read', 'order:read'])]
    private ?string $name = null;

    // A decimal is a string in PHP, never a float
    #[ORM\Column(type: 'decimal', precision: 10, scale: 3)]
    #[Assert\NotBlank(message: 'The price is required.')]
    #[Assert\Regex(pattern: '/^\d{1,7}(\.\d{1,3})?$/D', message: 'The price must look like "2.500".')]
    #[Assert\Positive(message: 'The price must be more than 0.')]
    #[Groups(['product:read'])]
    private ?string $price = null;

    #[ORM\Column(type: 'string', length: 255, nullable: true)]
    #[Assert\Length(max: 255, maxMessage: 'The description is too long (255 characters maximum).')]
    #[Groups(['product:read'])]
    private ?string $description = null;

    #[ORM\Column(type: 'boolean')]
    #[Groups(['product:read'])]
    private bool $available = true;

    #[ORM\ManyToOne(inversedBy: 'products')]
    #[ORM\JoinColumn(nullable: false)]
    #[Groups(['product:read'])]
    private ?Category $category = null;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getName(): ?string
    {
        return $this->name;
    }

    public function setName(?string $name): static
    {
        $this->name = $name;

        return $this;
    }

    public function getPrice(): ?string
    {
        return $this->price;
    }

    public function setPrice(?string $price): static
    {
        $this->price = $price;

        return $this;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(?string $description): static
    {
        $this->description = $description;

        return $this;
    }

    public function isAvailable(): bool
    {
        return $this->available;
    }

    public function setAvailable(bool $available): static
    {
        $this->available = $available;

        return $this;
    }

    public function getCategory(): ?Category
    {
        return $this->category;
    }

    public function setCategory(?Category $category): static
    {
        $this->category = $category;

        return $this;
    }
}
