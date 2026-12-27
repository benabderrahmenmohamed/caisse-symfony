<?php

namespace App\Controller;

use App\Service\OrderService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/orders')]
class OrderController extends AbstractController
{
    public function __construct(private OrderService $orderService)
    {
    }

    #[Route('', name: 'order_list', methods: ['GET'])]
    public function list(): Response
    {
        $orders = $this->orderService->findAll();

        return $this->json($orders, 200, [], ['groups' => 'order:read']);
    }

    #[Route('/{id}', name: 'order_show', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function show(int $id): Response
    {
        $order = $this->orderService->findOne($id);

        return $this->json($order, 200, [], ['groups' => 'order:read']);
    }

    #[Route('', name: 'order_open', methods: ['POST'])]
    public function open(Request $request): Response
    {
        $data = json_decode($request->getContent(), true);
        $order = $this->orderService->open($data, $this->getUser());

        return $this->json($order, 201, [], ['groups' => 'order:read']);
    }

    #[Route('/{id}/items', name: 'order_add_item', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function addItem(int $id, Request $request): Response
    {
        $data = json_decode($request->getContent(), true);
        $order = $this->orderService->addItem($id, $data);

        return $this->json($order, 201, [], ['groups' => 'order:read']);
    }

    #[Route('/{id}/items/{itemId}', name: 'order_remove_item', requirements: ['id' => '\d+', 'itemId' => '\d+'], methods: ['DELETE'])]
    public function removeItem(int $id, int $itemId): Response
    {
        $this->orderService->removeItem($id, $itemId);

        return new Response(null, 204);
    }

    #[Route('/{id}/cancel', name: 'order_cancel', requirements: ['id' => '\d+'], methods: ['PUT'])]
    public function cancel(int $id): Response
    {
        $order = $this->orderService->cancel($id);

        return $this->json($order, 200, [], ['groups' => 'order:read']);
    }
}
