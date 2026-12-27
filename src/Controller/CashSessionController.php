<?php

namespace App\Controller;

use App\Service\CashSessionService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/cash-sessions')]
class CashSessionController extends AbstractController
{
    public function __construct(private CashSessionService $cashSessionService)
    {
    }

    #[Route('', name: 'session_list', methods: ['GET'])]
    public function list(): Response
    {
        $sessions = $this->cashSessionService->findAll();

        return $this->json($sessions, 200, [], ['groups' => 'session:read']);
    }

    #[Route('/{id}', name: 'session_show', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function show(int $id): Response
    {
        $session = $this->cashSessionService->findOne($id);

        return $this->json($session, 200, [], ['groups' => 'session:read']);
    }

    #[Route('', name: 'session_open', methods: ['POST'])]
    public function open(Request $request): Response
    {
        $data = json_decode($request->getContent(), true);
        $session = $this->cashSessionService->open($data, $this->getUser());

        return $this->json($session, 201, [], ['groups' => 'session:read']);
    }

    #[Route('/{id}/close', name: 'session_close', requirements: ['id' => '\d+'], methods: ['PUT'])]
    public function close(int $id, Request $request): Response
    {
        $data = json_decode($request->getContent(), true);
        $session = $this->cashSessionService->close($id, $data, $this->getUser());

        return $this->json($session, 200, [], ['groups' => 'session:read']);
    }
}
