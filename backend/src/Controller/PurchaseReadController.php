<?php

declare(strict_types=1);

namespace App\Controller;

use App\Http\ApiRequest;
use App\Purchases\Application\AuditLogger;
use App\Purchases\Application\BreakdownGroup;
use App\Purchases\Application\InputProblem;
use App\Purchases\Application\PurchaseFilters;
use App\Purchases\Application\PurchaseOperationsStatus;
use App\Purchases\Application\PurchaseQueries;
use App\Purchases\Application\TrendPeriod;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

#[Route('/api/purchases')]
final readonly class PurchaseReadController
{
    private const REPORT_ROW_LIMIT = 2000;

    public function __construct(
        private PurchaseQueries $queries,
        private AuditLogger $auditLogger,
        private TokenStorageInterface $tokens,
        private string $timezone = PurchaseFilters::DEFAULT_TIMEZONE,
    ) {
    }

    #[Route('/{id}', name: 'purchase_detail', requirements: ['id' => '[1-9][0-9]*'], methods: ['GET'])]
    public function detail(int $id): JsonResponse
    {
        $purchase = $this->queries->findById($id);
        if ($purchase === null) {
            throw new NotFoundHttpException();
        }

        return new JsonResponse($purchase);
    }

    #[Route('/search', name: 'purchase_search', methods: ['POST'])]
    public function search(Request $request): JsonResponse
    {
        $filters = PurchaseFilters::fromPayload(ApiRequest::object($request), $this->timezone);
        $this->auditSensitiveLookup('purchase_search', $filters);

        return new JsonResponse($this->queries->search($filters));
    }

    #[Route('/operations', name: 'purchase_operations', methods: ['POST'])]
    public function operations(Request $request): JsonResponse
    {
        $payload = ApiRequest::object($request);
        $rawStatus = array_key_exists('status', $payload) ? $payload['status'] : PurchaseOperationsStatus::All->value;
        $status = is_string($rawStatus) ? PurchaseOperationsStatus::tryFrom($rawStatus) : null;
        if ($status === null) {
            throw InputProblem::field('status', 'Selecione um status de compra válido.');
        }

        $filters = PurchaseFilters::fromPayload($payload, $this->timezone);
        $this->auditSensitiveLookup('purchase_operations', $filters);

        return new JsonResponse($this->queries->operations($filters, $status));
    }

    #[Route('/summary', name: 'purchase_summary', methods: ['POST'])]
    public function summary(Request $request): JsonResponse
    {
        $filters = PurchaseFilters::fromPayload(ApiRequest::object($request), $this->timezone);
        $this->auditSensitiveLookup('purchase_summary', $filters);

        return new JsonResponse($this->queries->summary($filters));
    }

    #[Route('/breakdown', name: 'purchase_breakdown', methods: ['POST'])]
    public function breakdown(Request $request): JsonResponse
    {
        $body = ApiRequest::object($request);
        $rawGroupBy = $body['groupBy'] ?? null;
        $groupBy = is_string($rawGroupBy) ? BreakdownGroup::tryFrom($rawGroupBy) : null;
        if ($groupBy === null) {
            throw InputProblem::field('groupBy', 'Escolha agrupar por cliente ou produto.');
        }

        $filters = PurchaseFilters::fromPayload($body, $this->timezone);
        $this->auditSensitiveLookup('purchase_breakdown', $filters);

        return new JsonResponse($this->queries->breakdown($filters, $groupBy));
    }

    #[Route('/report', name: 'purchase_report', methods: ['POST'])]
    public function report(Request $request): JsonResponse
    {
        $body = ApiRequest::object($request);
        $report = $body['report'] ?? null;
        $group = is_string($report) ? BreakdownGroup::tryFrom($report) : null;
        if ($report !== 'orders' && $group === null) {
            throw InputProblem::field('report', 'Escolha um relatório de pedidos, clientes ou produtos.');
        }
        if (!isset($body['dateFrom'], $body['dateTo'])) {
            throw InputProblem::field('dateFrom', 'Informe a data inicial e a data final do relatório.');
        }
        $filters = PurchaseFilters::fromPayload(
            ['dateFrom' => $body['dateFrom'], 'dateTo' => $body['dateTo']],
            $this->timezone,
            self::REPORT_ROW_LIMIT,
        );
        $result = $group === null ? $this->queries->search($filters) : $this->queries->breakdown($filters, $group);
        if ($result->pagination->totalItems > self::REPORT_ROW_LIMIT) {
            throw InputProblem::field('dateTo', 'O relatório comporta até 2.000 registros. Escolha um período menor.');
        }

        return new JsonResponse(['report' => $report, 'items' => $result->items]);
    }

    #[Route('/trend', name: 'purchase_trend', methods: ['POST'])]
    public function trend(Request $request): JsonResponse
    {
        $body = ApiRequest::object($request);
        $rawPeriod = $body['period'] ?? 'custom';
        $period = is_string($rawPeriod) ? TrendPeriod::tryFrom($rawPeriod) : null;
        if ($period === null) {
            throw InputProblem::field('period', 'Escolha um período válido: 30d, 90d, 12m ou custom.');
        }

        $filters = PurchaseFilters::fromPayload($body, $this->timezone);
        $this->auditSensitiveLookup('purchase_trend', $filters);

        return new JsonResponse($this->queries->trend($filters, $period));
    }

    private function auditSensitiveLookup(string $action, PurchaseFilters $filters): void
    {
        $fields = $filters->sensitiveFilterFields();
        if ($fields === []) {
            return;
        }

        $actor = $this->tokens->getToken()?->getUserIdentifier() ?? 'anonymous';
        $this->auditLogger->record($actor, $action, ['filterFields' => $fields]);
    }
}
