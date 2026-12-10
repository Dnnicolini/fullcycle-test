<?php

declare(strict_types=1);

namespace App\Controller;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

final class DashboardSessionController
{
    #[Route('/api/dashboard/session', name: 'dashboard_session', methods: ['GET'])]
    public function session(): Response
    {
        return new Response(status: 204);
    }

    #[Route('/api/dashboard/login', name: 'dashboard_login', methods: ['POST'])]
    public function login(): Response
    {
        return new Response(status: 204);
    }

    #[Route('/api/dashboard/logout', name: 'dashboard_logout', methods: ['POST'])]
    public function logout(Request $request, TokenStorageInterface $tokens): Response
    {
        $tokens->setToken(null);
        $request->getSession()->invalidate();

        return new Response(status: 204);
    }
}
