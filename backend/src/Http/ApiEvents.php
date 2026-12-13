<?php

declare(strict_types=1);

namespace App\Http;

use App\Observability\CorrelationContext;
use App\Purchases\Application\InputProblem;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Event\FinishRequestEvent;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Core\Exception\AuthenticationException;

final readonly class ApiEvents
{
    private const SESSION_POST_PATHS = [
        '/api/dashboard/login',
        '/api/dashboard/logout',
        '/api/purchases/search',
        '/api/purchases/operations',
        '/api/purchases/summary',
        '/api/purchases/breakdown',
        '/api/purchases/trend',
        '/api/purchases/report',
    ];

    public function __construct(
        private string $dashboardOrigin,
        private CorrelationContext $correlation,
        private LoggerInterface $logger,
    ) {
    }

    #[AsEventListener(priority: 16)]
    public function checkRequest(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $request = $event->getRequest();
        $this->correlation->set($request->headers->get('X-Request-Id'));

        $path = $request->getPathInfo();
        if (!$request->isMethod('POST') || !str_starts_with($path, '/api/')) {
            return;
        }

        $origin = $request->headers->get('Origin');
        if (
            (in_array($path, self::SESSION_POST_PATHS, true)
                || preg_match('#^/api/dashboard/(?:orders/[1-9][0-9]*/tickets|order-tickets/[1-9][0-9]*/decide)$#D', $path) === 1)
            && $origin !== $this->dashboardOrigin
        ) {
            $event->setResponse(new JsonResponse(['message' => 'Origem não autorizada.'], 403));

            return;
        }

        $mediaType = strtolower(trim(explode(';', $request->headers->get('Content-Type') ?? '')[0]));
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
            $this->logger->error('api_unhandled_failure', [
                'route' => (string) $event->getRequest()->attributes->get('_route', 'unknown'),
                'status' => $status,
                'type' => $error::class,
            ]);
        }

        $headers = $error instanceof HttpExceptionInterface ? $error->getHeaders() : [];
        $event->setResponse(new JsonResponse(['message' => $message], $status, $headers));
    }

    #[AsEventListener]
    public function protectResponse(ResponseEvent $event): void
    {
        if (str_starts_with($event->getRequest()->getPathInfo(), '/api/')) {
            $response = $event->getResponse();
            $response->setPrivate();
            $response->headers->addCacheControlDirective('no-store');
            $response->headers->set('X-Content-Type-Options', 'nosniff');
            $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
            $response->headers->set('X-Request-Id', $this->correlation->get());
        }
    }

    #[AsEventListener]
    public function resetCorrelation(FinishRequestEvent $event): void
    {
        if ($event->isMainRequest()) {
            $this->correlation->reset();
        }
    }
}
