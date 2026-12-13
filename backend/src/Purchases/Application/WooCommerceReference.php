<?php

declare(strict_types=1);

namespace App\Purchases\Application;

final class WooCommerceReference
{
    private const PREFIX = 'woo:';
    public const PATTERN = '^'.self::PREFIX.'[1-9][0-9]{0,18}$';

    public static function fromOrderId(int $id): string
    {
        if ($id < 1) {
            throw new \InvalidArgumentException('O identificador do pedido deve ser positivo.');
        }

        return self::PREFIX.$id;
    }

    public static function orderId(string $reference): ?int
    {
        if (preg_match('/'.self::PATTERN.'/D', $reference) !== 1) {
            return null;
        }

        $id = filter_var(substr($reference, strlen(self::PREFIX)), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

        return $id === false ? null : $id;
    }

    public static function hasReservedPrefix(string $reference): bool
    {
        return str_starts_with(strtolower($reference), self::PREFIX);
    }
}
