<?php

declare(strict_types=1);

namespace App\Purchases\Application;

final readonly class PurchaseFilters
{
    private function __construct(
        public ?string $reference,
        public ?string $customerName,
        public ?string $customerEmail,
        public ?string $customerCpf,
        public ?\DateTimeImmutable $dateFrom,
        public ?\DateTimeImmutable $dateToExclusive,
        public ?int $minTotalCents,
        public ?int $maxTotalCents,
        public int $page,
        public int $pageSize,
    ) {
    }

    /** @param array<string, mixed> $payload */
    public static function fromPayload(array $payload): self
    {
        $dateFrom = isset($payload['dateFrom']) ? self::date($payload['dateFrom'], 'dateFrom') : null;
        $dateTo = isset($payload['dateTo']) ? self::date($payload['dateTo'], 'dateTo') : null;
        if ($dateFrom !== null && $dateTo !== null && $dateFrom > $dateTo) {
            throw InputProblem::field('dateTo', 'A data final deve ser igual ou posterior à inicial.');
        }

        $min = isset($payload['minTotalCents']) ? InputRules::integer($payload['minTotalCents'], 'minTotalCents', 0, InputRules::MAX_CENTS) : null;
        $max = isset($payload['maxTotalCents']) ? InputRules::integer($payload['maxTotalCents'], 'maxTotalCents', 0, InputRules::MAX_CENTS) : null;
        if ($min !== null && $max !== null && $min > $max) {
            throw InputProblem::field('maxTotalCents', 'O valor máximo deve ser igual ou superior ao mínimo.');
        }

        return new self(
            isset($payload['reference']) ? InputRules::text($payload['reference'], 'reference', 120) : null,
            isset($payload['customerName']) ? InputRules::text($payload['customerName'], 'customerName', 200) : null,
            isset($payload['customerEmail']) ? InputRules::email($payload['customerEmail'], 'customerEmail') : null,
            isset($payload['customerCpf']) ? InputRules::cpf($payload['customerCpf'], 'customerCpf') : null,
            $dateFrom,
            $dateTo?->modify('+1 day'),
            $min,
            $max,
            InputRules::integer($payload['page'] ?? 1, 'page', 1, 1_000_000),
            InputRules::integer($payload['pageSize'] ?? 20, 'pageSize', 1, 100),
        );
    }

    private static function date(mixed $value, string $field): \DateTimeImmutable
    {
        if (is_string($value) && preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/D', $value) === 1 && !str_starts_with($value, '0000-')) {
            $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value, new \DateTimeZone('America/Porto_Velho'));
            if ($date !== false && $date->format('Y-m-d') === $value) {
                return $date;
            }
        }

        throw InputProblem::field($field, 'Informe uma data no formato AAAA-MM-DD.');
    }
}
