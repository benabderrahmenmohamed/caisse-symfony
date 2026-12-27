<?php

namespace App\Entity;

use App\Repository\UserRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: UserRepository::class)]
#[ORM\Table(name: 'users')]
class User implements UserInterface, PasswordAuthenticatedUserInterface
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(['user:read', 'session:read'])]
    private ?int $id = null;

    #[ORM\Column(type: 'string', length: 180, unique: true)]
    #[Assert\NotBlank(message: 'The username is required.')]
    #[Assert\Length(max: 180, maxMessage: 'The username is too long (180 characters maximum).')]
    #[Groups(['user:read', 'session:read'])]
    private ?string $username = null;

    #[ORM\Column(type: 'string', length: 180, unique: true)]
    #[Assert\NotBlank(message: 'The email is required.')]
    #[Assert\Email(message: 'The email is not valid.')]
    #[Assert\Length(max: 180, maxMessage: 'The email is too long (180 characters maximum).')]
    #[Groups(['user:read'])]
    private ?string $email = null;

    // The hashed password. No #[Groups] here: it is never in the JSON
    #[ORM\Column(type: 'string', length: 255)]
    private ?string $password = null;

    #[ORM\Column(type: 'json')]
    #[Assert\Choice(
        choices: ['ROLE_ADMIN', 'ROLE_CASHIER', 'ROLE_WAITER'],
        multiple: true,
        min: 1,
        multipleMessage: 'The roles can be ROLE_ADMIN, ROLE_CASHIER or ROLE_WAITER.',
        minMessage: 'One role is required.',
    )]
    #[Groups(['user:read'])]
    private array $roles = [];

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getUsername(): ?string
    {
        return $this->username;
    }

    public function setUsername(?string $username): static
    {
        $this->username = $username;

        return $this;
    }

    public function getEmail(): ?string
    {
        return $this->email;
    }

    public function setEmail(?string $email): static
    {
        $this->email = $email;

        return $this;
    }

    public function getPassword(): ?string
    {
        return $this->password;
    }

    public function setPassword(string $password): static
    {
        $this->password = $password;

        return $this;
    }

    public function getRoles(): array
    {
        return $this->roles;
    }

    public function setRoles(array $roles): static
    {
        $this->roles = $roles;

        return $this;
    }

    // UserInterface: the name that Symfony puts in the token
    public function getUserIdentifier(): string
    {
        return (string) $this->username;
    }

    // UserInterface: nothing to erase, because we never keep the real password
    public function eraseCredentials(): void
    {
    }
}
