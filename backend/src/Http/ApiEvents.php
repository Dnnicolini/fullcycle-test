<?php

declare(strict_types=1);

namespace App\Http;

use App\Purchases\Application\InputProblem;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Core\Exception\AuthenticationException;

final readonly class ApiEvents
{
    public function __construct(private string $dashboardOrigin)
    {
    }

    #[AsEventListener(priority: 16)]
    public function checkRequest(RequestEvent $event): void
    {
        $request = $event->getRequest();
        $path = $request->getPathInfo();
        if (!$event->isMainRequest() || !$request->isMethod('POST') || !str_starts_with($path, '/api/')) {
            return;
        }

        if (
            in_array($path, ['/api/dashboard/login', '/api/dashboard/logout'], true)
            && $request->headers->get('Origin') !== $this->dashboardOrigin
        ) {
            $event->setResponse(new JsonResponse(['message' => 'Origem não autorizada.'], 403));

            return;
        }

        $mediaType = strtolower(trim(explode(';', $request->headers->get('Content-Type', ''))[0]));
        if ($mediaType !== 'application/json') {
            $event->setResponse(new JsonResponse(['message' => 'Envie um corpo JSON.'], 415));

            return;
        }

        if ((int) $request->headers->get('Content-Length', '0') > 1_048_576 || strlen($request->getContent()) > 1_048_576) {
            $event->setResponse(new JsonResponse(['message' => 'O corpo da requisição é muito grande.'], 413));
        }
    }

    #[AsEventListener(priority: 2)]
    public function formatException(ExceptionEvent $event): void
    {
        if (!str_starts_with($event->getRequest()->getPathInfo(), '/api/')) {
            return;
        }

        $error = $event->getThrowable();
        if ($error instanceof AccessDeniedException || $error instanceof AuthenticationException) {
            return;
        }

        if ($error instanceof InputProblem) {
            $event->setResponse(new JsonResponse(['message' => $error->getMessage(), 'errors' => $error->errors], 422));

            return;
        }

        $status = $error instanceof HttpExceptionInterface ? $error->getStatusCode() : 500;
        $message = match ($status) {
            400 => 'A requisição contém um JSON inválido.',
            401 => 'Autenticação necessária.',
            403 => 'Acesso não autorizado.',
            404 => 'Endpoint não encontrado.',
            405 => 'Método HTTP não permitido.',
            default => 'Não foi possível processar a requisição.',
        };
        if ($status >= 500) {
            error_log(sprintf('api failure route=%s status=%d type=%s', $event->getRequest()->attributes->get('_route', 'unknown'), $status, $error::class));
        }

        $headers = $error instanceof HttpExceptionInterface ? $error->getHeaders() : [];
        $event->setResponse(new JsonResponse(['message' => $message], $status, $headers));
    }

    #[AsEventListener]
    public function protectResponse(ResponseEvent $event): void
    {
        if (str_starts_with($event->getRequest()->getPathInfo(), '/api/')) {
            $event->getResponse()->setPrivate();
            $event->getResponse()->headers->addCacheControlDirective('no-store');
            $event->getResponse()->headers->set('X-Content-Type-Options', 'nosniff');
        }
    }
}
