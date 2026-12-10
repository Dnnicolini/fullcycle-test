<?php

declare(strict_types=1);

namespace App\Purchases\Infrastructure;

final readonly class CpfLookup
{
    public function __construct(#[\SensitiveParameter] private string $key)
    {
        if (strlen($key) < 32) {
            throw new \LogicException('Configure uma chave de busca de CPF com pelo menos 32 bytes.');
        }
    }

    public function hash(#[\SensitiveParameter] string $normalizedCpf): string
    {
        return hash_hmac('sha256', $normalizedCpf, $this->key);
    }
}
