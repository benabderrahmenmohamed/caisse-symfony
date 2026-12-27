<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity]
class CashPayment extends Payment
{
    // The money that the customer gives
    #[ORM\Column(type: 'decimal', precision: 10, scale: 3)]
    #[Assert\Regex(pattern: '/^\d{1,7}(\.\d{1,3})?$/D', message: 'The amountGiven must look like "2.500".')]
    #[Groups(['payment:read'])]
    private ?string $amountGiven = null;

    // The money that we give back
    #[ORM\Column(type: 'decimal', precision: 10, scale: 3)]
    #[Groups(['payment:read'])]
    private ?string $changeReturned = null;

    public function getType(): string
    {
        return 'CASH';
    }

    public function getAmountGiven(): ?string
    {
        return $this->amountGiven;
    }

    public function setAmountGiven(string $amountGiven): static
    {
        $this->amountGiven = $amountGiven;

        return $this;
    }

    public function getChangeReturned(): ?string
    {
        return $this->changeReturned;
    }

    public function setChangeReturned(string $changeReturned): static
    {
        $this->changeReturned = $changeReturned;

        return $this;
    }
}
