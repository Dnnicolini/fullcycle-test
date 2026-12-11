<?php

declare(strict_types=1);

namespace App\Integration;

use App\Purchases\Application\PurchaseInput;
use App\Purchases\Application\PurchaseItem;

final readonly class PurchaseCipher
{
    private const VERSION = 'v1';
    private const HKDF_INFO = 'arctron-purchase-queue-v1';
    private const LEGACY_HKDF_INFO = 'arctron-woocommerce-queue-v1';

    private string $primaryKeyId;
    private string $primaryKey;

    /** @var array<string, string> */
    private array $decryptionKeys;

    private ?string $legacyAppSecretKey;

    public function __construct(
        #[\SensitiveParameter] string $encryptionKey,
        #[\SensitiveParameter] string $previousKeys = '',
        #[\SensitiveParameter] ?string $legacyAppSecret = null,
    ) {
        if (strlen($encryptionKey) < 32) {
            throw new \LogicException('Configure QUEUE_ENCRYPTION_KEY com pelo menos 32 bytes.');
        }

        $this->primaryKey = self::deriveKey($encryptionKey, self::HKDF_INFO);
        $this->primaryKeyId = self::keyId($this->primaryKey);

        $keys = [$this->primaryKeyId => $this->primaryKey];
        foreach (explode(',', $previousKeys) as $candidate) {
            $trimmed = trim($candidate);
            if ($trimmed === '') {
                continue;
            }
            if (strlen($trimmed) < 32) {
                throw new \LogicException('Configure chaves anteriores da fila com pelo menos 32 bytes.');
            }
            $derived = self::deriveKey($trimmed, self::HKDF_INFO);
            $keys[self::keyId($derived)] = $derived;
        }
        $this->decryptionKeys = $keys;

        $this->legacyAppSecretKey = ($legacyAppSecret !== null && strlen($legacyAppSecret) >= 32)
            ? self::deriveKey($legacyAppSecret, self::LEGACY_HKDF_INFO)
            : null;
    }

    public function keyIdForWrite(): string
    {
        return $this->primaryKeyId;
    }

    public function seal(#[\SensitiveParameter] PurchaseInput $purchase): string
    {
        $payload = json_encode([
            'reference' => $purchase->reference,
            'purchasedAt' => $purchase->purchasedAt->format('Y-m-d\TH:i:s.uP'),
            'totalCents' => $purchase->totalCents,
            'discountCents' => $purchase->discountCents,
            'customer' => [
                'name' => $purchase->customerName,
                'email' => $purchase->customerEmail,
                'cpf' => $purchase->customerCpf,
            ],
            'items' => array_map(static fn (PurchaseItem $item): array => [
                'name' => $item->name,
                'quantity' => $item->quantity,
                'unitPriceCents' => $item->unitPriceCents,
            ], $purchase->items),
            // Preserve the provider line subtotal even when the per-unit amount rounds.
            'subtotals' => array_map(static fn (PurchaseItem $item): int => $item->subtotalCents, $purchase->items),
            'notes' => $purchase->notes,
        ], JSON_THROW_ON_ERROR);
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $encoded = base64_encode($nonce.sodium_crypto_secretbox($payload, $nonce, $this->primaryKey));

        return sprintf('%s.%s.%s', self::VERSION, $this->primaryKeyId, $encoded);
    }

    public function open(string $sealedPurchase): PurchaseInput
    {
        $payload = $this->decrypt($sealedPurchase);
        $purchase = json_decode($payload, true, 16, JSON_THROW_ON_ERROR);
        if (!is_array($purchase) || !is_array($purchase['subtotals'] ?? null)) {
            throw new \UnexpectedValueException('Dados enfileirados inválidos.');
        }

        return PurchaseInput::fromPayload($purchase, $purchase['subtotals']);
    }

    private function decrypt(string $sealedPurchase): string
    {
        if (str_starts_with($sealedPurchase, self::VERSION.'.')) {
            $parts = explode('.', $sealedPurchase, 3);
            if (count($parts) !== 3 || $parts[1] === '' || $parts[2] === '') {
                throw new \UnexpectedValueException('Dados enfileirados inválidos.');
            }

            $key = $this->decryptionKeys[$parts[1]] ?? null;
            if ($key === null) {
                throw new \UnexpectedValueException('Chave de decifragem não encontrada.');
            }

            return self::openBox($parts[2], $key);
        }

        // Legacy unversioned envelope fallback for in-flight messages during migration.
        foreach ($this->decryptionKeys as $key) {
            try {
                return self::openBox($sealedPurchase, $key);
            } catch (\UnexpectedValueException) {
            }
        }
        if ($this->legacyAppSecretKey !== null) {
            return self::openBox($sealedPurchase, $this->legacyAppSecretKey);
        }

        throw new \UnexpectedValueException('Dados enfileirados inválidos.');
    }

    private static function openBox(string $encoded, string $key): string
    {
        $bytes = base64_decode($encoded, true);
        if ($bytes === false || strlen($bytes) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES + SODIUM_CRYPTO_SECRETBOX_MACBYTES) {
            throw new \UnexpectedValueException('Dados enfileirados inválidos.');
        }

        $nonce = substr($bytes, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $payload = sodium_crypto_secretbox_open(substr($bytes, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), $nonce, $key);
        if ($payload === false) {
            throw new \UnexpectedValueException('Dados enfileirados inválidos.');
        }

        return $payload;
    }

    private static function deriveKey(#[\SensitiveParameter] string $secret, string $info): string
    {
        return hash_hkdf('sha256', $secret, SODIUM_CRYPTO_SECRETBOX_KEYBYTES, $info);
    }

    private static function keyId(string $derivedKey): string
    {
        return substr(hash('sha256', $derivedKey), 0, 8);
    }
}
