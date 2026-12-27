<?php

namespace App\Service;

use App\Entity\CashSession;
use App\Entity\User;
use App\Repository\CashSessionRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Validator\Validator\ValidatorInterface;

class CashSessionService
{
    public function __construct(
        private CashSessionRepository $cashSessionRepository,
        private EntityManagerInterface $em,
        private ValidatorInterface $validator,
    ) {
    }

    public function findAll(): array
    {
        return $this->cashSessionRepository->findAll();
    }

    public function findOne(int $id): CashSession
    {
        $session = $this->cashSessionRepository->find($id);

        if ($session === null) {
            throw new NotFoundHttpException('Cash session not found.');
        }

        return $session;
    }

    // Used by the payments: a user can only use their own open session
    public function findOpenSession(User $user): CashSession
    {
        $session = $this->cashSessionRepository->findOneBy(['user' => $user, 'closedAt' => null]);

        if ($session === null) {
            throw new ConflictHttpException('Open a cash session before taking a payment.');
        }

        return $session;
    }

    // $user is the logged-in user (from the token)
    public function open(mixed $data, User $user): CashSession
    {
        $amount = $this->readAmount($data, 'openingAmount');

        $session = new CashSession();
        $session->setUser($user);
        $session->setOpeningAmount($amount);
        $this->validate($session);
        // Always 3 decimals: "100" becomes "100.000"
        $session->setOpeningAmount(bcadd($amount, '0', 3));

        // Only one open session per user (closedAt is null = open)
        if ($this->cashSessionRepository->findOneBy(['user' => $user, 'closedAt' => null]) !== null) {
            throw new ConflictHttpException('This user already has an open cash session.');
        }

        $this->em->persist($session);
        $this->em->flush();

        return $session;
    }

    public function close(int $id, mixed $data, User $user): CashSession
    {
        $session = $this->findOne($id);
        $amount = $this->readAmount($data, 'countedAmount');

        if ($session->getUser()->getId() !== $user->getId()) {
            throw new AccessDeniedHttpException('This cash session belongs to another user.');
        }

        if ($session->getClosedAt() !== null) {
            throw new ConflictHttpException('This cash session is already closed.');
        }

        $session->setCountedAmount($amount);
        $this->validate($session);
        $session->setCountedAmount(bcadd($amount, '0', 3));
        $session->setClosedAt(new \DateTimeImmutable());

        $this->em->flush();

        return $session;
    }

    private function readAmount(mixed $data, string $name): string
    {
        if (!is_array($data)) {
            throw new BadRequestHttpException('The JSON is not valid.');
        }

        $amount = $data[$name] ?? null;

        // 100.5 without quotes is a float in PHP, so we refuse it
        if (!is_string($amount) || $amount === '') {
            throw new BadRequestHttpException('The '.$name.' is required and must be a text, like "100.000".');
        }

        return $amount;
    }

    private function validate(CashSession $session): void
    {
        $errors = $this->validator->validate($session);

        if (count($errors) > 0) {
            throw new BadRequestHttpException($errors[0]->getMessage());
        }
    }
}
