<?php

namespace App\Entity;

use App\Repository\CashSessionRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: CashSessionRepository::class)]
#[ORM\Table(name: 'cash_session')]
class CashSession
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(['session:read', 'payment:read'])]
    private ?int $id = null;

    #[ORM\Column(type: 'datetime_immutable')]
    #[Groups(['session:read'])]
    private \DateTimeImmutable $openedAt;

    // null = the session is still open
    #[ORM\Column(type: 'datetime_immutable', nullable: true)]
    #[Groups(['session:read'])]
    private ?\DateTimeImmutable $closedAt = null;

    // The money in the drawer at the start
    #[ORM\Column(type: 'decimal', precision: 10, scale: 3)]
    #[Assert\NotBlank(message: 'The openingAmount is required.')]
    #[Assert\Regex(pattern: '/^\d{1,7}(\.\d{1,3})?$/D', message: 'The openingAmount must look like "100.000".')]
    #[Groups(['session:read'])]
    private ?string $openingAmount = null;

    // The money counted at the end
    #[ORM\Column(type: 'decimal', precision: 10, scale: 3, nullable: true)]
    #[Assert\Regex(pattern: '/^\d{1,7}(\.\d{1,3})?$/D', message: 'The countedAmount must look like "100.000".')]
    #[Groups(['session:read'])]
    private ?string $countedAmount = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    #[Groups(['session:read'])]
    private ?User $user = null;

    // No #[Groups] here: the payment shows its session, so there is no infinite loop
    #[ORM\OneToMany(targetEntity: Payment::class, mappedBy: 'cashSession')]
    private Collection $payments;

    public function __construct()
    {
        $this->openedAt = new \DateTimeImmutable();
        $this->payments = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getOpenedAt(): \DateTimeImmutable
    {
        return $this->openedAt;
    }

    public function getClosedAt(): ?\DateTimeImmutable
    {
        return $this->closedAt;
    }

    public function setClosedAt(\DateTimeImmutable $closedAt): static
    {
        $this->closedAt = $closedAt;

        return $this;
    }

    public function getOpeningAmount(): ?string
    {
        return $this->openingAmount;
    }

    public function setOpeningAmount(?string $openingAmount): static
    {
        $this->openingAmount = $openingAmount;

        return $this;
    }

    public function getCountedAmount(): ?string
    {
        return $this->countedAmount;
    }

    public function setCountedAmount(?string $countedAmount): static
    {
        $this->countedAmount = $countedAmount;

        return $this;
    }

    public function getUser(): ?User
    {
        return $this->user;
    }

    public function setUser(?User $user): static
    {
        $this->user = $user;

        return $this;
    }

    public function getPayments(): Collection
    {
        return $this->payments;
    }

    /**
     * The money that must be in the drawer = openingAmount + cash payments.
     * The card payments are not in the drawer.
     */
    #[Groups(['session:read'])]
    public function getExpectedAmount(): string
    {
        $expected = $this->openingAmount;

        foreach ($this->payments as $payment) {
            if ($payment instanceof CashPayment) {
                $expected = bcadd($expected, $payment->getAmount(), 3);
            }
        }

        return $expected;
    }

    /**
     * Difference = countedAmount - expected.
     * Negative: money is missing. null: the session is not closed yet.
     */
    #[Groups(['session:read'])]
    public function getDifference(): ?string
    {
        if ($this->countedAmount === null) {
            return null;
        }

        return bcsub($this->countedAmount, $this->getExpectedAmount(), 3);
    }
}
