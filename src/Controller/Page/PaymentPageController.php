<?php

namespace App\Controller\Page;

use App\Entity\CashPayment;
use App\Form\CardPaymentType;
use App\Form\CashPaymentType;
use App\Service\CashSessionService;
use App\Service\OrderService;
use App\Service\PaymentService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\Routing\Attribute\Route;

/**
 * The page to pay an order. The rules are in PaymentService, like for the API.
 */
class PaymentPageController extends AbstractController
{
    public function __construct(
        private PaymentService $paymentService,
        private OrderService $orderService,
        private CashSessionService $cashSessionService,
    ) {
    }

    // The type is in the address: /payments/cash/12 or /payments/card/12
    #[Route('/payments/{type}/{orderId}', name: 'payment_page_new', requirements: ['type' => 'cash|card', 'orderId' => '\d+'], methods: ['GET', 'POST'])]
    public function new(string $type, int $orderId, Request $request): Response
    {
        $order = $this->orderService->findOne($orderId);

        // Without an open session, we send the user to the page that opens one
        try {
            $this->cashSessionService->findOpenSession($this->getUser());
        } catch (HttpExceptionInterface $exception) {
            $this->addFlash('error', $exception->getMessage());

            return $this->redirectToRoute('cash_session_page_new');
        }

        $formClass = $type === 'cash' ? CashPaymentType::class : CardPaymentType::class;

        // We propose the rest to pay, and the user can write less
        $form = $this->createForm($formClass, ['amount' => $order->getRestAmount()]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            // The service wants the same data as the API
            $data = $form->getData();
            $data['orderId'] = $orderId;
            $data['type'] = strtoupper($type);

            try {
                $payment = $this->paymentService->create($data, $this->getUser());
                $message = 'The payment is saved.';

                if ($payment instanceof CashPayment) {
                    $message .= ' Change to give back: '.$payment->getChangeReturned();
                }

                $this->addFlash('success', $message);

                return $this->redirectToRoute('order_page_show', ['id' => $orderId]);
            } catch (HttpExceptionInterface $exception) {
                $form->addError(new FormError($exception->getMessage()));
            }
        }

        return $this->render('admin/form.html.twig', [
            'title' => 'Pay order '.$orderId.' by '.$type,
            'form' => $form,
            'back' => $this->generateUrl('order_page_show', ['id' => $orderId]),
        ]);
    }
}
