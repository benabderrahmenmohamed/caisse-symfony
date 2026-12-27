<?php

namespace App\Service;

use App\Entity\Order;
use App\Entity\OrderItem;
use App\Entity\User;
use App\Enum\OrderStatusEnum;
use App\Repository\OrderItemRepository;
use App\Repository\OrderRepository;
use App\Repository\PaymentRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Validator\Validator\ValidatorInterface;

class OrderService
{
    public function __construct(
        private OrderRepository $orderRepository,
        private OrderItemRepository $orderItemRepository,
        private PaymentRepository $paymentRepository,
        private CafeTableService $cafeTableService,
        private ProductService $productService,
        private EntityManagerInterface $em,
        private ValidatorInterface $validator,
    ) {
    }

    public function findAll(): array
    {
        return $this->orderRepository->findAll();
    }

    // The orders that are not paid and not cancelled
    public function findOpen(): array
    {
        return $this->orderRepository->findBy(['status' => OrderStatusEnum::Open]);
    }

    public function findOne(int $id): Order
    {
        $order = $this->orderRepository->find($id);

        if ($order === null) {
            throw new NotFoundHttpException('Order not found.');
        }

        return $order;
    }

    // $user is the logged-in user (from the token)
    public function open(mixed $data, User $user): Order
    {
        if (!is_array($data)) {
            throw new BadRequestHttpException('The JSON is not valid.');
        }

        $tableId = $data['tableId'] ?? null;

        if (!is_int($tableId)) {
            throw new BadRequestHttpException('The tableId is required and must be a number.');
        }

        $table = $this->cafeTableService->findOne($tableId);

        $order = new Order();
        $order->setWaiter($user->getUsername());
        $order->setCafeTable($table);

        // Only one open order per table
        $openOrder = $this->orderRepository->findOneBy([
            'cafeTable' => $table,
            'status' => OrderStatusEnum::Open,
        ]);

        if ($openOrder !== null) {
            throw new ConflictHttpException('This table already has an open order.');
        }

        $this->em->persist($order);
        $this->em->flush();

        return $order;
    }

    public function addItem(int $id, mixed $data): Order
    {
        $order = $this->findOne($id);
        $this->checkIsOpen($order);

        if (!is_array($data)) {
            throw new BadRequestHttpException('The JSON is not valid.');
        }

        $productId = $data['productId'] ?? null;
        $quantity = $data['quantity'] ?? null;

        if (!is_int($productId)) {
            throw new BadRequestHttpException('The productId is required and must be a number.');
        }

        if (!is_int($quantity)) {
            throw new BadRequestHttpException('The quantity is required and must be a whole number.');
        }

        $product = $this->productService->findOne($productId);

        if (!$product->isAvailable()) {
            throw new ConflictHttpException('This product is not available.');
        }

        $item = new OrderItem();
        $item->setProduct($product);
        $item->setQuantity($quantity);
        // The price comes from the database, never from the request
        $item->setUnitPrice($product->getPrice());
        $this->validate($item);

        $order->addItem($item);

        $this->em->persist($item);
        $this->em->flush();

        return $order;
    }

    public function removeItem(int $id, int $itemId): void
    {
        $order = $this->findOne($id);
        $this->checkIsOpen($order);
        $this->checkHasNoPayment($order);

        // We search with the order too: we cannot remove an item of another order
        $item = $this->orderItemRepository->findOneBy(['id' => $itemId, 'order' => $order]);

        if ($item === null) {
            throw new NotFoundHttpException('Item not found in this order.');
        }

        $this->em->remove($item);
        $this->em->flush();
    }

    public function cancel(int $id): Order
    {
        $order = $this->findOne($id);
        $this->checkIsOpen($order);
        $this->checkHasNoPayment($order);

        $order->setStatus(OrderStatusEnum::Cancelled);
        $this->em->flush();

        return $order;
    }

    // A PAID or CANCELLED order cannot be changed (also used by the payments)
    public function checkIsOpen(Order $order): void
    {
        if ($order->getStatus() !== OrderStatusEnum::Open) {
            throw new ConflictHttpException('This order is '.$order->getStatus()->value.', so it cannot be changed.');
        }
    }

    // After a first payment, we can only add products
    private function checkHasNoPayment(Order $order): void
    {
        if ($this->paymentRepository->count(['order' => $order]) > 0) {
            throw new ConflictHttpException('This order has a payment, so we can only add products.');
        }
    }

    // The validator reads the #[Assert\...] rules of the entity
    private function validate(OrderItem $item): void
    {
        $errors = $this->validator->validate($item);

        if (count($errors) > 0) {
            throw new BadRequestHttpException($errors[0]->getMessage());
        }
    }
}
