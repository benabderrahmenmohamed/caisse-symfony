<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity]
class CardPayment extends Payment
{
    // The number printed by the card machine
    #[ORM\Column(type: 'string', length: 50)]
    #[Assert\NotBlank(message: 'The authorizationNumber is required.')]
    #[Assert\Length(max: 50, maxMessage: 'The authorizationNumber is too long (50 characters maximum).')]
    #[Groups(['payment:read'])]
    private ?string $authorizationNumber = null;

    public function getType(): string
    {
        return 'CARD';
    }

    public function getAuthorizationNumber(): ?string
    {
        return $this->authorizationNumber;
    }

    public function setAuthorizationNumber(string $authorizationNumber): static
    {
        $this->authorizationNumber = $authorizationNumber;

        return $this;
    }
}
