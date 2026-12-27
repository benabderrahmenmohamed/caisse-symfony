<?php

namespace App\Controller\Page;

use App\Form\CategoryType;
use App\Service\CategoryService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\Routing\Attribute\Route;

/**
 * The admin pages of the categories. The rules are in CategoryService, like for the API.
 */
#[Route('/admin/categories')]
class CategoryPageController extends AbstractController
{
    public function __construct(private CategoryService $categoryService)
    {
    }

    #[Route('', name: 'admin_category_list', methods: ['GET'])]
    public function list(): Response
    {
        return $this->render('admin/categories.html.twig', [
            'categories' => $this->categoryService->findAll(),
        ]);
    }

    #[Route('/new', name: 'admin_category_new', methods: ['GET', 'POST'])]
    public function new(Request $request): Response
    {
        $form = $this->createForm(CategoryType::class);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $this->categoryService->create($form->getData());
                $this->addFlash('success', 'The category is created.');

                return $this->redirectToRoute('admin_category_list');
            } catch (HttpExceptionInterface $exception) {
                // The service said no: we show its message in the form
                $form->addError(new FormError($exception->getMessage()));
            }
        }

        return $this->render('admin/form.html.twig', [
            'title' => 'New category',
            'form' => $form,
            'back' => $this->generateUrl('admin_category_list'),
        ]);
    }

    #[Route('/{id}/edit', name: 'admin_category_edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function edit(int $id, Request $request): Response
    {
        $category = $this->categoryService->findOne($id);

        // The current values, to fill the form
        $form = $this->createForm(CategoryType::class, [
            'title' => $category->getTitle(),
            'description' => $category->getDescription(),
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $this->categoryService->update($id, $form->getData());
                $this->addFlash('success', 'The category is changed.');

                return $this->redirectToRoute('admin_category_list');
            } catch (HttpExceptionInterface $exception) {
                $form->addError(new FormError($exception->getMessage()));
            }
        }

        return $this->render('admin/form.html.twig', [
            'title' => 'Edit category',
            'form' => $form,
            'back' => $this->generateUrl('admin_category_list'),
        ]);
    }

    #[Route('/{id}/delete', name: 'admin_category_delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function delete(int $id, Request $request): Response
    {
        if (!$this->isCsrfTokenValid('delete', $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Wrong CSRF token.');
        }

        try {
            $this->categoryService->delete($id);
            $this->addFlash('success', 'The category is deleted.');
        } catch (HttpExceptionInterface $exception) {
            $this->addFlash('error', $exception->getMessage());
        }

        return $this->redirectToRoute('admin_category_list');
    }
}
