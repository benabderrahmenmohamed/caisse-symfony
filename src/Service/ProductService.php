<?php

namespace App\Service;

use App\Entity\Product;
use App\Repository\OrderItemRepository;
use App\Repository\ProductRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Validator\Validator\ValidatorInterface;

class ProductService
{
    public function __construct(
        private ProductRepository $productRepository,
        private OrderItemRepository $orderItemRepository,
        private CategoryService $categoryService,
        private EntityManagerInterface $em,
        private ValidatorInterface $validator,
    ) {
    }

    public function findAll(): array
    {
        return $this->productRepository->findAll();
    }

    public function findOne(int $id): Product
    {
        $product = $this->productRepository->find($id);

        if ($product === null) {
            throw new NotFoundHttpException('Product not found.');
        }

        return $product;
    }

    public function create(mixed $data): Product
    {
        $product = new Product();
        $this->fill($product, $data);

        $this->em->persist($product);
        $this->em->flush();

        return $product;
    }

    public function update(int $id, mixed $data): Product
    {
        $product = $this->findOne($id);
        $this->fill($product, $data);

        $this->em->flush();

        return $product;
    }

    public function delete(int $id): void
    {
        $product = $this->findOne($id);

        if ($this->orderItemRepository->count(['product' => $product]) > 0) {
            throw new ConflictHttpException('This product was already ordered, so it cannot be deleted.');
        }

        $this->em->remove($product);
        $this->em->flush();
    }

    /**
     * Copies the JSON data into the product and checks it.
     */
    private function fill(Product $product, mixed $data): void
    {
        if (!is_array($data)) {
            throw new BadRequestHttpException('The JSON is not valid.');
        }

        $name = $data['name'] ?? null;
        $price = $data['price'] ?? null;
        $description = $data['description'] ?? null;
        // Not in the JSON: we keep the current value (true for a new product)
        $available = $data['available'] ?? $product->isAvailable();
        $categoryId = $data['categoryId'] ?? null;

        if ($name !== null && !is_string($name)) {
            throw new BadRequestHttpException('The name must be a text.');
        }

        // 2.5 without quotes is a float in PHP, so we refuse it
        if ($price !== null && !is_string($price)) {
            throw new BadRequestHttpException('The price must be a text, like "2.500".');
        }

        if ($description !== null && !is_string($description)) {
            throw new BadRequestHttpException('The description must be a text.');
        }

        if (!is_bool($available)) {
            throw new BadRequestHttpException('Available must be true or false.');
        }

        if (!is_int($categoryId)) {
            throw new BadRequestHttpException('The categoryId is required and must be a number.');
        }

        $product->setName($name);
        $product->setPrice($price);
        $product->setDescription($description);
        $product->setAvailable($available);
        // findOne() answers 404 if the category does not exist
        $product->setCategory($this->categoryService->findOne($categoryId));

        $errors = $this->validator->validate($product);

        if (count($errors) > 0) {
            throw new BadRequestHttpException($errors[0]->getMessage());
        }

        // Always 3 decimals: "2.5" becomes "2.500"
        $product->setPrice(bcadd($price, '0', 3));
    }
}
