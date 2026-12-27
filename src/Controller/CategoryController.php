<?php

namespace App\Controller;

use App\Service\CategoryService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/categories')]
class CategoryController extends AbstractController
{
    public function __construct(private CategoryService $categoryService)
    {
    }

    #[Route('', name: 'category_list', methods: ['GET'])]
    public function list(): Response
    {
        $categories = $this->categoryService->findAll();

        return $this->json($categories, 200, [], ['groups' => 'category:read']);
    }

    #[Route('/{id}', name: 'category_show', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function show(int $id): Response
    {
        $category = $this->categoryService->findOne($id);

        return $this->json($category, 200, [], ['groups' => 'category:read']);
    }

    #[Route('', name: 'category_new', methods: ['POST'])]
    public function new(Request $request): Response
    {
        $data = json_decode($request->getContent(), true);
        $category = $this->categoryService->create($data);

        return $this->json($category, 201, [], ['groups' => 'category:read']);
    }

    #[Route('/{id}', name: 'category_edit', requirements: ['id' => '\d+'], methods: ['PUT'])]
    public function edit(int $id, Request $request): Response
    {
        $data = json_decode($request->getContent(), true);
        $category = $this->categoryService->update($id, $data);

        return $this->json($category, 200, [], ['groups' => 'category:read']);
    }

    #[Route('/{id}', name: 'category_delete', requirements: ['id' => '\d+'], methods: ['DELETE'])]
    public function delete(int $id): Response
    {
        $this->categoryService->delete($id);

        return new Response(null, 204);
    }
}
