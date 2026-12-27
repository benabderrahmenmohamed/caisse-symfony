<?php

namespace App\Service;

use App\Entity\CardPayment;
use App\Entity\CashPayment;
use App\Entity\Order;
use App\Entity\Payment;
use App\Entity\User;
use App\Enum\OrderStatusEnum;
use App\Repository\PaymentRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Validator\Validator\ValidatorInterface;

class PaymentService
{
    public function __construct(
        private PaymentRepository $paymentRepository,
        private OrderService $orderService,
        private CashSessionService $cashSessionService,
        private EntityManagerInterface $em,
        private ValidatorInterface $validator,
    ) {
    }

    public function findAll(): array
    {
        return $this->paymentRepository->findAll();
    }

    public function findOne(int $id): Payment
    {
        $payment = $this->paymentRepository->find($id);

        if ($payment === null) {
            throw new NotFoundHttpException('Payment not found.');
        }

        return $payment;
    }

    // $user is the logged-in user (from the token)
    public function create(mixed $data, User $user): Payment
    {
        if (!is_array($data)) {
            throw new BadRequestHttpException('The JSON is not valid.');
        }

        $orderId = $data['orderId'] ?? null;

        if (!is_int($orderId)) {
            throw new BadRequestHttpException('The orderId is required and must be a number.');
        }

        $payment = $this->buildPayment($data);

        $order = $this->orderService->findOne($orderId);
        $payment->setCashSession($this->cashSessionService->findOpenSession($user));

        // The payment and the order status are saved together, or not at all.
        // If there is an exception, the database cancels everything (rollback).
        $this->em->wrapInTransaction(function () use ($order, $payment) {
            // We lock the order: another payment of this order must wait
            $this->em->refresh($order, LockMode::PESSIMISTIC_WRITE);

            $this->orderService->checkIsOpen($order);
            $this->checkIsNotTooMuch($order, $payment);

            $order->addPayment($payment);
            $this->em->persist($payment);

            if (bccomp($order->getPaidAmount(), $order->getTotal(), 3) === 0) {
                $order->setStatus(OrderStatusEnum::Paid);
            }
        });

        return $payment;
    }

    // Creates the correct child class
    private function buildPayment(array $data): Payment
    {
        $type = $data['type'] ?? null;

        if ($type === 'CASH') {
            return $this->buildCashPayment($data);
        }

        if ($type === 'CARD') {
            return $this->buildCardPayment($data);
        }

        throw new BadRequestHttpException('The type must be CASH or CARD.');
    }

    private function buildCashPayment(array $data): CashPayment
    {
        $amount = $this->readText($data, 'amount');
        $amountGiven = $this->readText($data, 'amountGiven');

        $payment = new CashPayment();
        $payment->setAmount($amount);
        $payment->setAmountGiven($amountGiven);
        $this->validate($payment);

        // Change = amountGiven - amount, never negative
        $change = bcsub($amountGiven, $amount, 3);

        if (bccomp($change, '0', 3) < 0) {
            throw new ConflictHttpException('The amountGiven is less than the amount.');
        }

        // Always 3 decimals: "20" becomes "20.000"
        $payment->setAmount(bcadd($amount, '0', 3));
        $payment->setAmountGiven(bcadd($amountGiven, '0', 3));
        $payment->setChangeReturned($change);

        return $payment;
    }

    private function buildCardPayment(array $data): CardPayment
    {
        $amount = $this->readText($data, 'amount');

        $payment = new CardPayment();
        $payment->setAmount($amount);
        $payment->setAuthorizationNumber($this->readText($data, 'authorizationNumber'));
        $this->validate($payment);

        $payment->setAmount(bcadd($amount, '0', 3));

        return $payment;
    }

    // Never more than the total of the order
    private function checkIsNotTooMuch(Order $order, Payment $payment): void
    {
        $rest = $order->getRestAmount();

        if (bccomp($payment->getAmount(), $rest, 3) > 0) {
            throw new ConflictHttpException('The amount is more than the rest to pay ('.$rest.').');
        }
    }

    private function readText(array $data, string $name): string
    {
        $text = $data[$name] ?? null;

        // 2.5 without quotes is a float in PHP, so we refuse it
        if (!is_string($text) || $text === '') {
            throw new BadRequestHttpException('The '.$name.' is required and must be a text.');
        }

        return $text;
    }

    private function validate(Payment $payment): void
    {
        $errors = $this->validator->validate($payment);

        if (count($errors) > 0) {
            throw new BadRequestHttpException($errors[0]->getMessage());
        }
    }
}
