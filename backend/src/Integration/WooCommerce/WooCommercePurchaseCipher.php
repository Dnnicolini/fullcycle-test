<?php

declare(strict_types=1);

namespace App\Integration\WooCommerce;

use App\Purchases\Application\PurchaseInput;
use App\Purchases\Application\PurchaseItem;

final readonly class WooCommercePurchaseCipher
{
    private string $key;

    public function __construct(#[\SensitiveParameter] string $appSecret)
    {
        if (strlen($appSecret) < 32) {
            throw new \LogicException('Configure APP_SECRET com pelo menos 32 bytes.');
        }

        $this->key = hash_hkdf('sha256', $appSecret, SODIUM_CRYPTO_SECRETBOX_KEYBYTES, 'arctron-woocommerce-queue-v1');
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
            // Preserve the WooCommerce line subtotal even when the per-unit amount rounds.
            'subtotals' => array_map(static fn (PurchaseItem $item): int => $item->subtotalCents, $purchase->items),
            'notes' => $purchase->notes,
        ], JSON_THROW_ON_ERROR);
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);

        return base64_encode($nonce.sodium_crypto_secretbox($payload, $nonce, $this->key));
    }

    public function open(string $sealedPurchase): PurchaseInput
    {
        $bytes = base64_decode($sealedPurchase, true);
        if ($bytes === false || strlen($bytes) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES + SODIUM_CRYPTO_SECRETBOX_MACBYTES) {
            throw new \UnexpectedValueException('Dados enfileirados inválidos.');
        }

        $nonce = substr($bytes, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $payload = sodium_crypto_secretbox_open(substr($bytes, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), $nonce, $this->key);
        if ($payload === false) {
            throw new \UnexpectedValueException('Dados enfileirados inválidos.');
        }

        $purchase = json_decode($payload, true, 16, JSON_THROW_ON_ERROR);
        if (!is_array($purchase) || !is_array($purchase['subtotals'] ?? null)) {
            throw new \UnexpectedValueException('Dados enfileirados inválidos.');
        }

        return PurchaseInput::fromPayload($purchase, $purchase['subtotals']);
    }
}
