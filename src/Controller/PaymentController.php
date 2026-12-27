<?php

namespace App\Controller;

use App\Service\PaymentService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * No PUT and no DELETE: a payment cannot be changed or deleted.
 */
#[Route('/api/payments')]
class PaymentController extends AbstractController
{
    public function __construct(private PaymentService $paymentService)
    {
    }

    #[Route('', name: 'payment_list', methods: ['GET'])]
    public function list(): Response
    {
        $payments = $this->paymentService->findAll();

        return $this->json($payments, 200, [], ['groups' => 'payment:read']);
    }

    #[Route('/{id}', name: 'payment_show', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function show(int $id): Response
    {
        $payment = $this->paymentService->findOne($id);

        return $this->json($payment, 200, [], ['groups' => 'payment:read']);
    }

    #[Route('', name: 'payment_new', methods: ['POST'])]
    public function new(Request $request): Response
    {
        $data = json_decode($request->getContent(), true);
        $payment = $this->paymentService->create($data, $this->getUser());

        return $this->json($payment, 201, [], ['groups' => 'payment:read']);
    }
}
