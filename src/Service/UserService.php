<?php

namespace App\Service;

use App\Entity\User;
use App\Repository\CashSessionRepository;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;

class UserService
{
    public function __construct(
        private UserRepository $userRepository,
        private CashSessionRepository $cashSessionRepository,
        private EntityManagerInterface $em,
        private ValidatorInterface $validator,
        private UserPasswordHasherInterface $passwordHasher,
    ) {
    }

    public function findAll(): array
    {
        return $this->userRepository->findAll();
    }

    public function findOne(int $id): User
    {
        $user = $this->userRepository->find($id);

        if ($user === null) {
            throw new NotFoundHttpException('User not found.');
        }

        return $user;
    }

    public function create(mixed $data): User
    {
        $user = new User();
        $this->fill($user, $data);

        $this->em->persist($user);
        $this->em->flush();

        return $user;
    }

    public function update(int $id, mixed $data): User
    {
        $user = $this->findOne($id);

        try {
            $this->fill($user, $data);
        } catch (HttpExceptionInterface $exception) {
            // We put the old values back: this user can be the logged-in user,
            // and the session must not keep the wrong values
            $this->em->refresh($user);

            throw $exception;
        }

        $this->em->flush();

        return $user;
    }

    public function delete(int $id): void
    {
        $user = $this->findOne($id);

        if ($this->cashSessionRepository->count(['user' => $user]) > 0) {
            throw new ConflictHttpException('This user has cash sessions, so it cannot be deleted.');
        }

        $this->em->remove($user);
        $this->em->flush();
    }

    /**
     * Copies the JSON data into the user and checks it.
     */
    private function fill(User $user, mixed $data): void
    {
        if (!is_array($data)) {
            throw new BadRequestHttpException('The JSON is not valid.');
        }

        $username = $data['username'] ?? null;
        $email = $data['email'] ?? null;
        $roles = $data['roles'] ?? null;
        $password = $data['password'] ?? null;

        if ($username !== null && !is_string($username)) {
            throw new BadRequestHttpException('The username must be a text.');
        }

        if ($email !== null && !is_string($email)) {
            throw new BadRequestHttpException('The email must be a text.');
        }

        if (!is_array($roles)) {
            throw new BadRequestHttpException('The roles are required and must be a list.');
        }

        $user->setUsername($username);
        $user->setEmail($email);
        $user->setRoles(array_values($roles));

        $errors = $this->validator->validate($user);

        if (count($errors) > 0) {
            throw new BadRequestHttpException($errors[0]->getMessage());
        }

        $this->fillPassword($user, $password);
        $this->checkIsUnique($user);
    }

    private function fillPassword(User $user, mixed $password): void
    {
        // Update without a password: we keep the old one
        if ($password === null && $user->getPassword() !== null) {
            return;
        }

        if (!is_string($password) || strlen($password) < 8 || strlen($password) > 72) {
            throw new BadRequestHttpException('The password is required (8 to 72 characters).');
        }

        // We save the hash, never the real password
        $user->setPassword($this->passwordHasher->hashPassword($user, $password));
    }

    // The user itself can keep its username and its email
    private function checkIsUnique(User $user): void
    {
        $other = $this->userRepository->findOneBy(['username' => $user->getUsername()]);

        if ($other !== null && $other !== $user) {
            throw new ConflictHttpException('This username already exists.');
        }

        $other = $this->userRepository->findOneBy(['email' => $user->getEmail()]);

        if ($other !== null && $other !== $user) {
            throw new ConflictHttpException('This email already exists.');
        }
    }
}
