<?php

namespace App\Controller\Page;

use App\Form\CafeTableType;
use App\Service\CafeTableService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\Routing\Attribute\Route;

/**
 * The admin pages of the tables. The rules are in CafeTableService, like for the API.
 */
#[Route('/admin/tables')]
class CafeTablePageController extends AbstractController
{
    public function __construct(private CafeTableService $cafeTableService)
    {
    }

    #[Route('', name: 'admin_table_list', methods: ['GET'])]
    public function list(): Response
    {
        return $this->render('admin/tables.html.twig', [
            'tables' => $this->cafeTableService->findAll(),
        ]);
    }

    #[Route('/new', name: 'admin_table_new', methods: ['GET', 'POST'])]
    public function new(Request $request): Response
    {
        $form = $this->createForm(CafeTableType::class);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $this->cafeTableService->create($form->getData());
                $this->addFlash('success', 'The table is created.');

                return $this->redirectToRoute('admin_table_list');
            } catch (HttpExceptionInterface $exception) {
                // The service said no: we show its message in the form
                $form->addError(new FormError($exception->getMessage()));
            }
        }

        return $this->render('admin/form.html.twig', [
            'title' => 'New table',
            'form' => $form,
            'back' => $this->generateUrl('admin_table_list'),
        ]);
    }

    #[Route('/{id}/edit', name: 'admin_table_edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function edit(int $id, Request $request): Response
    {
        $table = $this->cafeTableService->findOne($id);

        // The current values, to fill the form
        $form = $this->createForm(CafeTableType::class, [
            'number' => $table->getNumber(),
            'seats' => $table->getSeats(),
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $this->cafeTableService->update($id, $form->getData());
                $this->addFlash('success', 'The table is changed.');

                return $this->redirectToRoute('admin_table_list');
            } catch (HttpExceptionInterface $exception) {
                $form->addError(new FormError($exception->getMessage()));
            }
        }

        return $this->render('admin/form.html.twig', [
            'title' => 'Edit table',
            'form' => $form,
            'back' => $this->generateUrl('admin_table_list'),
        ]);
    }

    #[Route('/{id}/delete', name: 'admin_table_delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function delete(int $id, Request $request): Response
    {
        if (!$this->isCsrfTokenValid('delete', $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Wrong CSRF token.');
        }

        try {
            $this->cafeTableService->delete($id);
            $this->addFlash('success', 'The table is deleted.');
        } catch (HttpExceptionInterface $exception) {
            $this->addFlash('error', $exception->getMessage());
        }

        return $this->redirectToRoute('admin_table_list');
    }
}
