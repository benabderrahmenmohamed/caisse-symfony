<?php

namespace App\EventListener;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * Symfony calls this class when an exception is thrown.
 * For the API, it changes the exception into a JSON answer.
 */
// Priority -10: Symfony writes the error in its log first, then we answer.
#[AsEventListener(event: 'kernel.exception', priority: -10)]
class ExceptionListener
{
    public function __invoke(ExceptionEvent $event): void
    {
        // For the pages, Symfony shows its normal HTML error page
        if (!str_starts_with($event->getRequest()->getPathInfo(), '/api')) {
            return;
        }

        $exception = $event->getThrowable();

        // An error that we did not expect: we hide the details
        $code = 500;
        $message = 'Internal server error.';

        // An error with an HTTP code: 400, 404, 409...
        if ($exception instanceof HttpExceptionInterface) {
            $code = $exception->getStatusCode();
            $message = $exception->getMessage();
        }

        $event->setResponse(new JsonResponse(['code' => $code, 'message' => $message], $code));
    }
}
