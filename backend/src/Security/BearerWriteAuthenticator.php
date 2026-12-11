<?php

declare(strict_types=1);

namespace App\Security;

use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Core\Exception\BadCredentialsException;
use Symfony\Component\Security\Core\Exception\TooManyLoginAttemptsAuthenticationException;
use Symfony\Component\Security\Core\User\InMemoryUser;
use Symfony\Component\Security\Http\Authenticator\AbstractAuthenticator;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Passport;
use Symfony\Component\Security\Http\Authenticator\Passport\SelfValidatingPassport;
use Symfony\Component\Security\Http\EntryPoint\AuthenticationEntryPointInterface;

final class BearerWriteAuthenticator extends AbstractAuthenticator implements AuthenticationEntryPointInterface
{
    public function __construct(
        #[\SensitiveParameter] private readonly string $writeToken,
        private readonly RateLimiterFactoryInterface $limiter,
        private readonly LoggerInterface $logger,
    ) {
        if (strlen($writeToken) < 32) {
            throw new \LogicException('Configure um token de escrita com pelo menos 32 bytes.');
        }
    }

    public function supports(Request $request): ?bool
    {
        return true;
    }

    public function authenticate(Request $request): Passport
    {
        $limit = $this->limiter->create($request->getClientIp() ?? 'unknown')->consume(1);
        if (!$limit->isAccepted()) {
            $retryAfter = max(1, (int) ceil(($limit->getRetryAfter()->getTimestamp() - time()) / 60));
            $this->logger->warning('purchase_write_rate_limited');
            throw new TooManyLoginAttemptsAuthenticationException($retryAfter);
        }

        $authorization = $request->headers->get('Authorization') ?? '';
        if (!hash_equals('Bearer '.$this->writeToken, $authorization)) {
            $this->logger->warning('purchase_write_auth_failed');
            throw new BadCredentialsException();
        }

        return new SelfValidatingPassport(new UserBadge(
            'purchase_writer',
            static fn (string $id): InMemoryUser => new InMemoryUser($id, null, ['ROLE_PURCHASE_WRITER']),
        ));
    }

    public function onAuthenticationSuccess(Request $request, TokenInterface $token, string $firewallName): ?Response
    {
        return null;
    }

    public function onAuthenticationFailure(Request $request, AuthenticationException $exception): Response
    {
        if ($exception instanceof TooManyLoginAttemptsAuthenticationException) {
            return new JsonResponse(
                ['message' => 'Muitas requisições. Aguarde e tente novamente.'],
                Response::HTTP_TOO_MANY_REQUESTS,
                ['Retry-After' => '60'],
            );
        }

        return new JsonResponse(
            ['message' => 'Autenticação necessária.'],
            Response::HTTP_UNAUTHORIZED,
            ['WWW-Authenticate' => 'Bearer'],
        );
    }

    public function start(Request $request, ?AuthenticationException $authException = null): Response
    {
        return new JsonResponse(
            ['message' => 'Autenticação necessária.'],
            Response::HTTP_UNAUTHORIZED,
            ['WWW-Authenticate' => 'Bearer'],
        );
    }
}
