<?php

namespace App\Controller;

use App\Service\CafeTableService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/tables')]
class CafeTableController extends AbstractController
{
    public function __construct(private CafeTableService $cafeTableService)
    {
    }

    #[Route('', name: 'table_list', methods: ['GET'])]
    public function list(): Response
    {
        $tables = $this->cafeTableService->findAll();

        return $this->json($tables, 200, [], ['groups' => 'table:read']);
    }

    #[Route('/{id}', name: 'table_show', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function show(int $id): Response
    {
        $table = $this->cafeTableService->findOne($id);

        return $this->json($table, 200, [], ['groups' => 'table:read']);
    }

    #[Route('', name: 'table_new', methods: ['POST'])]
    public function new(Request $request): Response
    {
        $data = json_decode($request->getContent(), true);
        $table = $this->cafeTableService->create($data);

        return $this->json($table, 201, [], ['groups' => 'table:read']);
    }

    #[Route('/{id}', name: 'table_edit', requirements: ['id' => '\d+'], methods: ['PUT'])]
    public function edit(int $id, Request $request): Response
    {
        $data = json_decode($request->getContent(), true);
        $table = $this->cafeTableService->update($id, $data);

        return $this->json($table, 200, [], ['groups' => 'table:read']);
    }

    #[Route('/{id}', name: 'table_delete', requirements: ['id' => '\d+'], methods: ['DELETE'])]
    public function delete(int $id): Response
    {
        $this->cafeTableService->delete($id);

        return new Response(null, 204);
    }
}
