<?php

namespace App\Service;

use App\Entity\Category;
use App\Repository\CategoryRepository;
use App\Repository\ProductRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Validator\Validator\ValidatorInterface;

class CategoryService
{
    public function __construct(
        private CategoryRepository $categoryRepository,
        private ProductRepository $productRepository,
        private EntityManagerInterface $em,
        private ValidatorInterface $validator,
    ) {
    }

    public function findAll(): array
    {
        return $this->categoryRepository->findAll();
    }

    public function findOne(int $id): Category
    {
        $category = $this->categoryRepository->find($id);

        if ($category === null) {
            throw new NotFoundHttpException('Category not found.');
        }

        return $category;
    }

    public function create(mixed $data): Category
    {
        $category = new Category();
        $this->fill($category, $data);

        $this->em->persist($category);
        $this->em->flush();

        return $category;
    }

    public function update(int $id, mixed $data): Category
    {
        $category = $this->findOne($id);
        $this->fill($category, $data);

        $this->em->flush();

        return $category;
    }

    public function delete(int $id): void
    {
        $category = $this->findOne($id);

        if ($this->productRepository->count(['category' => $category]) > 0) {
            throw new ConflictHttpException('This category has products, so it cannot be deleted.');
        }

        $this->em->remove($category);
        $this->em->flush();
    }

    /**
     * Copies the JSON data into the category and checks it.
     */
    private function fill(Category $category, mixed $data): void
    {
        // json_decode() returns null when the JSON is wrong
        if (!is_array($data)) {
            throw new BadRequestHttpException('The JSON is not valid.');
        }

        $title = $data['title'] ?? null;
        $description = $data['description'] ?? null;

        if ($title !== null && !is_string($title)) {
            throw new BadRequestHttpException('The title must be a text.');
        }

        if ($description !== null && !is_string($description)) {
            throw new BadRequestHttpException('The description must be a text.');
        }

        $category->setTitle($title);
        $category->setDescription($description);

        // The validator reads the #[Assert\...] rules of the entity
        $errors = $this->validator->validate($category);

        if (count($errors) > 0) {
            throw new BadRequestHttpException($errors[0]->getMessage());
        }
    }
}
