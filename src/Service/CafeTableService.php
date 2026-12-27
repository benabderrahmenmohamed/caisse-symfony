<?php

namespace App\Service;

use App\Entity\CafeTable;
use App\Repository\CafeTableRepository;
use App\Repository\OrderRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Validator\Validator\ValidatorInterface;

class CafeTableService
{
    public function __construct(
        private CafeTableRepository $cafeTableRepository,
        private OrderRepository $orderRepository,
        private EntityManagerInterface $em,
        private ValidatorInterface $validator,
    ) {
    }

    public function findAll(): array
    {
        return $this->cafeTableRepository->findAll();
    }

    public function findOne(int $id): CafeTable
    {
        $table = $this->cafeTableRepository->find($id);

        if ($table === null) {
            throw new NotFoundHttpException('Table not found.');
        }

        return $table;
    }

    public function create(mixed $data): CafeTable
    {
        $table = new CafeTable();
        $this->fill($table, $data);

        $this->em->persist($table);
        $this->em->flush();

        return $table;
    }

    public function update(int $id, mixed $data): CafeTable
    {
        $table = $this->findOne($id);
        $this->fill($table, $data);

        $this->em->flush();

        return $table;
    }

    public function delete(int $id): void
    {
        $table = $this->findOne($id);

        if ($this->orderRepository->count(['cafeTable' => $table]) > 0) {
            throw new ConflictHttpException('This table has orders, so it cannot be deleted.');
        }

        $this->em->remove($table);
        $this->em->flush();
    }

    /**
     * Copies the JSON data into the table and checks it.
     */
    private function fill(CafeTable $table, mixed $data): void
    {
        if (!is_array($data)) {
            throw new BadRequestHttpException('The JSON is not valid.');
        }

        $number = $data['number'] ?? null;
        $seats = $data['seats'] ?? null;

        if (!is_int($number)) {
            throw new BadRequestHttpException('The number is required and must be a whole number.');
        }

        if (!is_int($seats)) {
            throw new BadRequestHttpException('The seats are required and must be a whole number.');
        }

        $table->setNumber($number);
        $table->setSeats($seats);

        $errors = $this->validator->validate($table);

        if (count($errors) > 0) {
            throw new BadRequestHttpException($errors[0]->getMessage());
        }

        // Another table with this number? The table itself can keep its number.
        $other = $this->cafeTableRepository->findOneBy(['number' => $number]);

        if ($other !== null && $other !== $table) {
            throw new ConflictHttpException('This table number already exists.');
        }
    }
}
