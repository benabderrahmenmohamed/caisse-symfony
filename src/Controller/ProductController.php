<?php

namespace App\Controller;

use App\Service\ProductService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/products')]
class ProductController extends AbstractController
{
    public function __construct(private ProductService $productService)
    {
    }

    #[Route('', name: 'product_list', methods: ['GET'])]
    public function list(): Response
    {
        $products = $this->productService->findAll();

        return $this->json($products, 200, [], ['groups' => 'product:read']);
    }

    #[Route('/{id}', name: 'product_show', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function show(int $id): Response
    {
        $product = $this->productService->findOne($id);

        return $this->json($product, 200, [], ['groups' => 'product:read']);
    }

    #[Route('', name: 'product_new', methods: ['POST'])]
    public function new(Request $request): Response
    {
        $data = json_decode($request->getContent(), true);
        $product = $this->productService->create($data);

        return $this->json($product, 201, [], ['groups' => 'product:read']);
    }

    #[Route('/{id}', name: 'product_edit', requirements: ['id' => '\d+'], methods: ['PUT'])]
    public function edit(int $id, Request $request): Response
    {
        $data = json_decode($request->getContent(), true);
        $product = $this->productService->update($id, $data);

        return $this->json($product, 200, [], ['groups' => 'product:read']);
    }

    #[Route('/{id}', name: 'product_delete', requirements: ['id' => '\d+'], methods: ['DELETE'])]
    public function delete(int $id): Response
    {
        $this->productService->delete($id);

        return new Response(null, 204);
    }
}
