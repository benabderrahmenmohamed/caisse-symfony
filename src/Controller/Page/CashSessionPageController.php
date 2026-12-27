<?php

namespace App\Controller\Page;

use App\Form\CloseSessionType;
use App\Form\OpenSessionType;
use App\Service\CashSessionService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\Routing\Attribute\Route;

/**
 * The pages of the cash sessions. The rules are in CashSessionService, like for the API.
 */
#[Route('/cash-sessions')]
class CashSessionPageController extends AbstractController
{
    public function __construct(private CashSessionService $cashSessionService)
    {
    }

    #[Route('', name: 'cash_session_page_list', methods: ['GET'])]
    public function list(): Response
    {
        return $this->render('cash_session/list.html.twig', [
            'sessions' => $this->cashSessionService->findAll(),
        ]);
    }

    #[Route('/new', name: 'cash_session_page_new', methods: ['GET', 'POST'])]
    public function new(Request $request): Response
    {
        $form = $this->createForm(OpenSessionType::class);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                // The user of the session is the logged-in user, never a field of the form
                $session = $this->cashSessionService->open($form->getData(), $this->getUser());
                $this->addFlash('success', 'The cash session is open.');

                return $this->redirectToRoute('cash_session_page_show', ['id' => $session->getId()]);
            } catch (HttpExceptionInterface $exception) {
                // The service said no: we show its message in the form
                $form->addError(new FormError($exception->getMessage()));
            }
        }

        return $this->render('admin/form.html.twig', [
            'title' => 'Open a cash session',
            'form' => $form,
            'back' => $this->generateUrl('cash_session_page_list'),
        ]);
    }

    // GET shows the session, POST closes it
    #[Route('/{id}', name: 'cash_session_page_show', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function show(int $id, Request $request): Response
    {
        $session = $this->cashSessionService->findOne($id);

        $form = $this->createForm(CloseSessionType::class);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $this->cashSessionService->close($id, $form->getData(), $this->getUser());
                $this->addFlash('success', 'The cash session is closed.');
            } catch (HttpExceptionInterface $exception) {
                $this->addFlash('error', $exception->getMessage());
            }

            return $this->redirectToRoute('cash_session_page_show', ['id' => $id]);
        }

        return $this->render('cash_session/show.html.twig', [
            'session' => $session,
            'form' => $form,
        ]);
    }
}
