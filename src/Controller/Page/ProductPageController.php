<?php

namespace App\Controller\Page;

use App\Form\ProductType;
use App\Service\CategoryService;
use App\Service\ProductService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\Routing\Attribute\Route;

/**
 * The admin pages of the products. The rules are in ProductService, like for the API.
 */
#[Route('/admin/products')]
class ProductPageController extends AbstractController
{
    public function __construct(private ProductService $productService, private CategoryService $categoryService)
    {
    }

    #[Route('', name: 'admin_product_list', methods: ['GET'])]
    public function list(): Response
    {
        return $this->render('admin/products.html.twig', [
            // Each category has its products: category.products in Twig
            'categories' => $this->categoryService->findAll(),
        ]);
    }

    #[Route('/new', name: 'admin_product_new', methods: ['GET', 'POST'])]
    public function new(Request $request): Response
    {
        $form = $this->createForm(ProductType::class, ['available' => true]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $this->productService->create($form->getData());
                $this->addFlash('success', 'The product is created.');

                return $this->redirectToRoute('admin_product_list');
            } catch (HttpExceptionInterface $exception) {
                // The service said no: we show its message in the form
                $form->addError(new FormError($exception->getMessage()));
            }
        }

        return $this->render('admin/form.html.twig', [
            'title' => 'New product',
            'form' => $form,
            'back' => $this->generateUrl('admin_product_list'),
        ]);
    }

    #[Route('/{id}/edit', name: 'admin_product_edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function edit(int $id, Request $request): Response
    {
        $product = $this->productService->findOne($id);

        // The current values, to fill the form
        $form = $this->createForm(ProductType::class, [
            'name' => $product->getName(),
            'price' => $product->getPrice(),
            'description' => $product->getDescription(),
            'categoryId' => $product->getCategory()->getId(),
            'available' => $product->isAvailable(),
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $this->productService->update($id, $form->getData());
                $this->addFlash('success', 'The product is changed.');

                return $this->redirectToRoute('admin_product_list');
            } catch (HttpExceptionInterface $exception) {
                $form->addError(new FormError($exception->getMessage()));
            }
        }

        return $this->render('admin/form.html.twig', [
            'title' => 'Edit product',
            'form' => $form,
            'back' => $this->generateUrl('admin_product_list'),
        ]);
    }

    #[Route('/{id}/delete', name: 'admin_product_delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function delete(int $id, Request $request): Response
    {
        if (!$this->isCsrfTokenValid('delete', $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Wrong CSRF token.');
        }

        try {
            $this->productService->delete($id);
            $this->addFlash('success', 'The product is deleted.');
        } catch (HttpExceptionInterface $exception) {
            $this->addFlash('error', $exception->getMessage());
        }

        return $this->redirectToRoute('admin_product_list');
    }
}
