<?php

namespace App\Entity;

use App\Enum\OrderStatusEnum;
use App\Repository\OrderRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Groups;

// The table is "orders", because ORDER is a reserved word in SQL
#[ORM\Entity(repositoryClass: OrderRepository::class)]
#[ORM\Table(name: 'orders')]
class Order
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(['order:read', 'payment:read'])]
    private ?int $id = null;

    #[ORM\Column(type: 'datetime_immutable')]
    #[Groups(['order:read'])]
    private \DateTimeImmutable $date;

    #[ORM\Column(type: 'string', length: 20, enumType: OrderStatusEnum::class)]
    #[Groups(['order:read', 'payment:read'])]
    private OrderStatusEnum $status = OrderStatusEnum::Open;

    // A copy of the username, not a relation with User
    #[ORM\Column(type: 'string', length: 180)]
    #[Groups(['order:read'])]
    private ?string $waiter = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    #[Groups(['order:read'])]
    private ?CafeTable $cafeTable = null;

    #[ORM\OneToMany(targetEntity: OrderItem::class, mappedBy: 'order')]
    #[Groups(['order:read'])]
    private Collection $items;

    // No #[Groups] here: the payment shows its order, so there is no infinite loop
    #[ORM\OneToMany(targetEntity: Payment::class, mappedBy: 'order')]
    private Collection $payments;

    public function __construct()
    {
        $this->date = new \DateTimeImmutable();
        $this->items = new ArrayCollection();
        $this->payments = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getDate(): \DateTimeImmutable
    {
        return $this->date;
    }

    public function getStatus(): OrderStatusEnum
    {
        return $this->status;
    }

    public function setStatus(OrderStatusEnum $status): static
    {
        $this->status = $status;

        return $this;
    }

    public function getWaiter(): ?string
    {
        return $this->waiter;
    }

    public function setWaiter(?string $waiter): static
    {
        $this->waiter = $waiter;

        return $this;
    }

    public function getCafeTable(): ?CafeTable
    {
        return $this->cafeTable;
    }

    public function setCafeTable(?CafeTable $cafeTable): static
    {
        $this->cafeTable = $cafeTable;

        return $this;
    }

    public function getItems(): Collection
    {
        return $this->items;
    }

    // Changes the two sides of the relation
    public function addItem(OrderItem $item): static
    {
        $this->items->add($item);
        $item->setOrder($this);

        return $this;
    }

    /**
     * Total = sum of unitPrice x quantity.
     * It is calculated, not saved in the database.
     */
    #[Groups(['order:read'])]
    public function getTotal(): string
    {
        $total = '0.000';

        foreach ($this->items as $item) {
            $total = bcadd($total, $item->getLineTotal(), 3);
        }

        return $total;
    }

    public function getPayments(): Collection
    {
        return $this->payments;
    }

    // Changes the two sides of the relation
    public function addPayment(Payment $payment): static
    {
        $this->payments->add($payment);
        $payment->setOrder($this);

        return $this;
    }

    // The sum of the payments
    public function getPaidAmount(): string
    {
        $paid = '0.000';

        foreach ($this->payments as $payment) {
            $paid = bcadd($paid, $payment->getAmount(), 3);
        }

        return $paid;
    }

    // What the customer must still pay
    public function getRestAmount(): string
    {
        return bcsub($this->getTotal(), $this->getPaidAmount(), 3);
    }
}
