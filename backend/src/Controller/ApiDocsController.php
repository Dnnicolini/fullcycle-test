<?php

declare(strict_types=1);

namespace App\Controller;

use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Yaml\Yaml;

final readonly class ApiDocsController
{
    public function __construct(
        private string $specPath,
        private bool $docsEnabled = true,
    ) {
    }

    #[Route('/api/docs', name: 'api_docs_ui', methods: ['GET'])]
    public function ui(): Response
    {
        $this->assertEnabled();

        $html = <<<'HTML'
            <!doctype html>
            <html lang="pt-BR">
            <head>
              <meta charset="utf-8" />
              <meta name="viewport" content="width=device-width, initial-scale=1" />
              <title>Arctron API — Swagger UI</title>
              <link rel="stylesheet" href="https://unpkg.com/swagger-ui-dist@5/swagger-ui.css" />
              <style>
                body { margin: 0; background: #f6f8fb; font-family: system-ui, -apple-system, sans-serif; }
                .arctron-docs-bar {
                  display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 12px;
                  padding: 12px 24px; background: #0f1422; color: #f8fafc; font-size: 14px;
                }
                .arctron-docs-bar strong { font-size: 16px; letter-spacing: -0.02em; }
                .arctron-docs-links { display: flex; gap: 14px; }
                .arctron-docs-links a { color: #b6beff; text-decoration: none; font-weight: 600; }
                .arctron-docs-links a:hover { text-decoration: underline; }
                #swagger-ui { max-width: 1280px; margin: 0 auto 48px; }
              </style>
            </head>
            <body>
              <header class="arctron-docs-bar">
                  <strong>Arctron API · Documentação REST</strong>
                <nav class="arctron-docs-links" aria-label="Downloads do contrato">
                  <a href="/api/openapi.yaml">openapi.yaml</a>
                  <a href="/api/openapi.json">openapi.json</a>
                </nav>
              </header>
              <main id="swagger-ui" aria-label="Documentação OpenAPI 3.1">
                <noscript>Ative o JavaScript para usar o Swagger ou use os links para baixar o contrato.</noscript>
              </main>
              <script src="https://unpkg.com/swagger-ui-dist@5/swagger-ui-bundle.js" crossorigin></script>
              <script>
                window.addEventListener('load', function () {
                  window.ui = SwaggerUIBundle({
                    url: '/api/openapi.json',
                    dom_id: '#swagger-ui',
                    deepLinking: true,
                    displayRequestDuration: true,
                    filter: true,
                    docExpansion: 'list',
                    defaultModelsExpandDepth: 1,
                    persistAuthorization: false,
                    tryItOutEnabled: false,
                    withCredentials: true
                  });
                });
              </script>
            </body>
            </html>
            HTML;

        return new Response($html, Response::HTTP_OK, [
            'Content-Type' => 'text/html; charset=utf-8',
        ]);
    }

    #[Route('/api/openapi.json', name: 'api_docs_json', methods: ['GET'])]
    public function json(): JsonResponse
    {
        $this->assertEnabled();

        $spec = Yaml::parseFile($this->specPath);
        if (!is_array($spec)) {
            throw new \RuntimeException('Especificação OpenAPI inválida.');
        }

        return new JsonResponse($spec);
    }

    #[Route('/api/openapi.yaml', name: 'api_docs_yaml', methods: ['GET'])]
    public function yaml(): Response
    {
        $this->assertEnabled();

        $contents = file_get_contents($this->specPath);
        if ($contents === false) {
            throw new \RuntimeException('Não foi possível ler a especificação OpenAPI.');
        }

        return new Response($contents, Response::HTTP_OK, [
            'Content-Type' => 'application/yaml; charset=utf-8',
        ]);
    }

    private function assertEnabled(): void
    {
        if (!$this->docsEnabled || !is_file($this->specPath)) {
            throw new NotFoundHttpException();
        }
    }
}
