<?php

namespace App\Controller\Page;

use App\Form\UserType;
use App\Service\UserService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\Routing\Attribute\Route;

/**
 * The admin pages of the users. The rules are in UserService, like for the API.
 */
#[Route('/admin/users')]
class UserPageController extends AbstractController
{
    public function __construct(private UserService $userService)
    {
    }

    #[Route('', name: 'admin_user_list', methods: ['GET'])]
    public function list(): Response
    {
        return $this->render('admin/users.html.twig', [
            'users' => $this->userService->findAll(),
        ]);
    }

    #[Route('/new', name: 'admin_user_new', methods: ['GET', 'POST'])]
    public function new(Request $request): Response
    {
        $form = $this->createForm(UserType::class);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $this->userService->create($form->getData());
                $this->addFlash('success', 'The user is created.');

                return $this->redirectToRoute('admin_user_list');
            } catch (HttpExceptionInterface $exception) {
                // The service said no: we show its message in the form
                $form->addError(new FormError($exception->getMessage()));
            }
        }

        return $this->render('admin/form.html.twig', [
            'title' => 'New user',
            'form' => $form,
            'back' => $this->generateUrl('admin_user_list'),
        ]);
    }

    #[Route('/{id}/edit', name: 'admin_user_edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function edit(int $id, Request $request): Response
    {
        $user = $this->userService->findOne($id);

        // The current values, to fill the form
        $form = $this->createForm(UserType::class, [
            'username' => $user->getUsername(),
            'email' => $user->getEmail(),
            'roles' => $user->getRoles(),
        ], ['is_new' => false]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $this->userService->update($id, $form->getData());
                $this->addFlash('success', 'The user is changed.');

                return $this->redirectToRoute('admin_user_list');
            } catch (HttpExceptionInterface $exception) {
                $form->addError(new FormError($exception->getMessage()));
            }
        }

        return $this->render('admin/form.html.twig', [
            'title' => 'Edit user',
            'form' => $form,
            'back' => $this->generateUrl('admin_user_list'),
        ]);
    }

    #[Route('/{id}/delete', name: 'admin_user_delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function delete(int $id, Request $request): Response
    {
        if (!$this->isCsrfTokenValid('delete', $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Wrong CSRF token.');
        }

        try {
            $this->userService->delete($id);
            $this->addFlash('success', 'The user is deleted.');
        } catch (HttpExceptionInterface $exception) {
            $this->addFlash('error', $exception->getMessage());
        }

        return $this->redirectToRoute('admin_user_list');
    }
}
