<?php

declare(strict_types=1);

namespace App\Purchases\Application;

final class InputProblem extends \DomainException
{
    /** @param array<string, string> $errors */
    public function __construct(public readonly array $errors)
    {
        parent::__construct('Revise os campos informados.');
    }

    public static function field(string $field, string $message): self
    {
        return new self([$field => $message]);
    }
}
