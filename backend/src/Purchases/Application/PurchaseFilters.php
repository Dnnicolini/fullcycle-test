<?php

declare(strict_types=1);

namespace App\Purchases\Application;

final readonly class PurchaseFilters
{
    public const DEFAULT_TIMEZONE = 'America/Porto_Velho';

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
        public ?int $maxId = null,
        public ?int $customerId = null,
    ) {
    }

    /** @param array<string, mixed> $payload */
    public static function fromPayload(array $payload, string $timezone = self::DEFAULT_TIMEZONE, ?int $pageSizeOverride = null): self
    {
        $tz = new \DateTimeZone($timezone);
        $dateFrom = isset($payload['dateFrom']) ? self::date($payload['dateFrom'], 'dateFrom', $tz) : null;
        $dateTo = isset($payload['dateTo']) ? self::date($payload['dateTo'], 'dateTo', $tz) : null;
        if ($dateFrom !== null && $dateTo !== null && $dateFrom > $dateTo) {
            throw InputProblem::field('dateTo', 'A data final deve ser igual ou posterior à inicial.');
        }

        $min = isset($payload['minTotalCents']) ? InputRules::integer($payload['minTotalCents'], 'minTotalCents', 0, InputRules::MAX_CENTS) : null;
        $max = isset($payload['maxTotalCents']) ? InputRules::integer($payload['maxTotalCents'], 'maxTotalCents', 0, InputRules::MAX_CENTS) : null;
        if ($min !== null && $max !== null && $min > $max) {
            throw InputProblem::field('maxTotalCents', 'O valor máximo deve ser igual ou superior ao mínimo.');
        }

        $maxId = isset($payload['maxId']) ? InputRules::integer($payload['maxId'], 'maxId', 1, PHP_INT_MAX) : null;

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
            $pageSizeOverride ?? InputRules::integer($payload['pageSize'] ?? 20, 'pageSize', 1, 100),
            $maxId,
            isset($payload['customerId']) ? InputRules::integer($payload['customerId'], 'customerId', 1, PHP_INT_MAX) : null,
        );
    }

    /** @return list<string> */
    public function sensitiveFilterFields(): array
    {
        $fields = [];
        if ($this->customerCpf !== null) {
            $fields[] = 'customerCpf';
        }
        if ($this->customerEmail !== null) {
            $fields[] = 'customerEmail';
        }
        if ($this->customerName !== null) {
            $fields[] = 'customerName';
        }
        if ($this->customerId !== null) {
            $fields[] = 'customerId';
        }

        return $fields;
    }

    private static function date(mixed $value, string $field, \DateTimeZone $timezone): \DateTimeImmutable
    {
        if (is_string($value) && preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/D', $value) === 1 && !str_starts_with($value, '0000-')) {
            $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value, $timezone);
            if ($date !== false && $date->format('Y-m-d') === $value) {
                return $date;
            }
        }

        throw InputProblem::field($field, 'Informe uma data no formato AAAA-MM-DD.');
    }
}
