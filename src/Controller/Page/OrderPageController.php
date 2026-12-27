<?php

namespace App\Controller\Page;

use App\Form\OrderItemType;
use App\Service\CafeTableService;
use App\Service\OrderService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\Routing\Attribute\Route;

/**
 * The pages of the orders. The rules are in OrderService, like for the API.
 */
#[Route('/orders')]
class OrderPageController extends AbstractController
{
    public function __construct(private OrderService $orderService, private CafeTableService $cafeTableService)
    {
    }

    // The tables of the café, each one with its open order
    #[Route('', name: 'order_page_list', methods: ['GET'])]
    public function list(): Response
    {
        // The key is the id of the table, to find its order easily in Twig
        $openOrders = [];

        foreach ($this->orderService->findOpen() as $order) {
            $openOrders[$order->getCafeTable()->getId()] = $order;
        }

        return $this->render('order/list.html.twig', [
            'tables' => $this->cafeTableService->findAll(),
            'openOrders' => $openOrders,
        ]);
    }

    #[Route('/tables/{tableId}/open', name: 'order_page_open', requirements: ['tableId' => '\d+'], methods: ['POST'])]
    public function open(int $tableId, Request $request): Response
    {
        $this->checkCsrfToken('order', $request);

        try {
            // The waiter is the logged-in user, never a field of the form
            $order = $this->orderService->open(['tableId' => $tableId], $this->getUser());

            return $this->redirectToRoute('order_page_show', ['id' => $order->getId()]);
        } catch (HttpExceptionInterface $exception) {
            // The service said no: we show its message
            $this->addFlash('error', $exception->getMessage());

            return $this->redirectToRoute('order_page_list');
        }
    }

    // GET shows the order, POST adds a product
    #[Route('/{id}', name: 'order_page_show', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function show(int $id, Request $request): Response
    {
        $order = $this->orderService->findOne($id);

        $form = $this->createForm(OrderItemType::class, ['quantity' => 1]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $this->orderService->addItem($id, $form->getData());
                $this->addFlash('success', 'The product is added.');
            } catch (HttpExceptionInterface $exception) {
                $this->addFlash('error', $exception->getMessage());
            }

            return $this->redirectToRoute('order_page_show', ['id' => $id]);
        }

        return $this->render('order/show.html.twig', [
            'order' => $order,
            'form' => $form,
        ]);
    }

    #[Route('/{id}/items/{itemId}/delete', name: 'order_page_remove_item', requirements: ['id' => '\d+', 'itemId' => '\d+'], methods: ['POST'])]
    public function removeItem(int $id, int $itemId, Request $request): Response
    {
        $this->checkCsrfToken('delete', $request);

        try {
            $this->orderService->removeItem($id, $itemId);
            $this->addFlash('success', 'The product is removed.');
        } catch (HttpExceptionInterface $exception) {
            $this->addFlash('error', $exception->getMessage());
        }

        return $this->redirectToRoute('order_page_show', ['id' => $id]);
    }

    #[Route('/{id}/cancel', name: 'order_page_cancel', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function cancel(int $id, Request $request): Response
    {
        $this->checkCsrfToken('order', $request);

        try {
            $this->orderService->cancel($id);
            $this->addFlash('success', 'The order is cancelled.');
        } catch (HttpExceptionInterface $exception) {
            $this->addFlash('error', $exception->getMessage());
        }

        return $this->redirectToRoute('order_page_show', ['id' => $id]);
    }

    // Refuses a form that does not come from our pages
    private function checkCsrfToken(string $name, Request $request): void
    {
        if (!$this->isCsrfTokenValid($name, $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Wrong CSRF token.');
        }
    }
}
