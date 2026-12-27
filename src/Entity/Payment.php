<?php

namespace App\Entity;

use App\Repository\PaymentRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * The parent class of CashPayment and CardPayment.
 * SINGLE_TABLE: the two kinds are in the same table, and the column "type" says which one it is.
 */
#[ORM\Entity(repositoryClass: PaymentRepository::class)]
#[ORM\Table(name: 'payment')]
#[ORM\InheritanceType('SINGLE_TABLE')]
#[ORM\DiscriminatorColumn(name: 'type', type: 'string', length: 10)]
#[ORM\DiscriminatorMap(['CASH' => CashPayment::class, 'CARD' => CardPayment::class])]
abstract class Payment
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(['payment:read'])]
    private ?int $id = null;

    #[ORM\Column(type: 'decimal', precision: 10, scale: 3)]
    #[Assert\Regex(pattern: '/^\d{1,7}(\.\d{1,3})?$/D', message: 'The amount must look like "2.500".')]
    #[Assert\Positive(message: 'The amount must be more than 0.')]
    #[Groups(['payment:read'])]
    private ?string $amount = null;

    #[ORM\Column(type: 'datetime_immutable')]
    #[Groups(['payment:read'])]
    private \DateTimeImmutable $date;

    #[ORM\ManyToOne(inversedBy: 'payments')]
    #[ORM\JoinColumn(nullable: false)]
    #[Groups(['payment:read'])]
    private ?Order $order = null;

    #[ORM\ManyToOne(inversedBy: 'payments')]
    #[ORM\JoinColumn(nullable: false)]
    #[Groups(['payment:read'])]
    private ?CashSession $cashSession = null;

    public function __construct()
    {
        $this->date = new \DateTimeImmutable();
    }

    // Each child class gives its own answer: CASH or CARD
    #[Groups(['payment:read'])]
    abstract public function getType(): string;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getAmount(): ?string
    {
        return $this->amount;
    }

    public function setAmount(string $amount): static
    {
        $this->amount = $amount;

        return $this;
    }

    public function getDate(): \DateTimeImmutable
    {
        return $this->date;
    }

    public function getOrder(): ?Order
    {
        return $this->order;
    }

    public function setOrder(Order $order): static
    {
        $this->order = $order;

        return $this;
    }

    public function getCashSession(): ?CashSession
    {
        return $this->cashSession;
    }

    public function setCashSession(CashSession $cashSession): static
    {
        $this->cashSession = $cashSession;

        return $this;
    }
}
