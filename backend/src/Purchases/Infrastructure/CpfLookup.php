<?php

declare(strict_types=1);

namespace App\Purchases\Infrastructure;

final readonly class CpfLookup
{
    /** @var list<string> */
    private array $previousKeys;

    public function __construct(
        #[\SensitiveParameter] private string $key,
        #[\SensitiveParameter] string $previousKeys = '',
    ) {
        if (strlen($key) < 32) {
            throw new \LogicException('Configure uma chave de busca de CPF com pelo menos 32 bytes.');
        }

        $parsed = [];
        foreach (explode(',', $previousKeys) as $candidate) {
            $trimmed = trim($candidate);
            if ($trimmed === '') {
                continue;
            }
            if (strlen($trimmed) < 32) {
                throw new \LogicException('Configure chaves anteriores de CPF com pelo menos 32 bytes.');
            }
            $parsed[] = $trimmed;
        }
        $this->previousKeys = $parsed;
    }

    public function hash(#[\SensitiveParameter] string $normalizedCpf): string
    {
        return hash_hmac('sha256', $normalizedCpf, $this->key);
    }

    /** @return list<string> */
    public function hashes(#[\SensitiveParameter] string $normalizedCpf): array
    {
        $hashes = [$this->hash($normalizedCpf)];
        foreach ($this->previousKeys as $previousKey) {
            $hashes[] = hash_hmac('sha256', $normalizedCpf, $previousKey);
        }

        return array_values(array_unique($hashes));
    }
}
