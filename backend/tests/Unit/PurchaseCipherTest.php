<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Integration\PurchaseCipher;
use App\Purchases\Application\PurchaseInput;
use PHPUnit\Framework\TestCase;

final class PurchaseCipherTest extends TestCase
{
    private const KEY_V1 = 'chave-primaria-v1-com-mais-de-32-bytes';
    private const KEY_V2 = 'chave-primaria-v2-com-mais-de-32-bytes';
    private const LEGACY_SECRET = 'app-secret-legado-com-mais-de-32-bytes';

    public function testSealsWithVersionedKeyIdAndSupportsRotation(): void
    {
        $cipherV1 = new PurchaseCipher(self::KEY_V1);
        $sealed = $cipherV1->seal($this->samplePurchase());

        self::assertStringStartsWith('v1.'.$cipherV1->keyIdForWrite().'.', $sealed);

        // Rotating to KEY_V2 while keeping KEY_V1 in previousKeys decrypts old envelopes.
        $cipherV2 = new PurchaseCipher(self::KEY_V2, self::KEY_V1);
        $opened = $cipherV2->open($sealed);

        self::assertSame('woo:99', $opened->reference);
        self::assertSame(700, $opened->items[0]->subtotalCents);
        self::assertSame(233, $opened->items[0]->unitPriceCents);

        // New envelopes use KEY_V2.
        $sealedV2 = $cipherV2->seal($opened);
        self::assertStringStartsWith('v1.'.$cipherV2->keyIdForWrite().'.', $sealedV2);
    }

    public function testDecryptsLegacyAppSecretEnvelopeDuringMigration(): void
    {
        $legacyKey = hash_hkdf('sha256', self::LEGACY_SECRET, SODIUM_CRYPTO_SECRETBOX_KEYBYTES, 'arctron-woocommerce-queue-v1');
        $payload = json_encode([
            'reference' => 'woo:77',
            'purchasedAt' => '2026-12-10T05:30:00.000000+00:00',
            'totalCents' => 600,
            'discountCents' => 100,
            'customer' => ['name' => 'Cliente Legado', 'email' => 'legado@example.test', 'cpf' => '52998224725'],
            'items' => [['name' => 'Caneca', 'quantity' => 3, 'unitPriceCents' => 233]],
            'subtotals' => [700],
            'notes' => null,
        ], JSON_THROW_ON_ERROR);
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $legacyEnvelope = base64_encode($nonce.sodium_crypto_secretbox($payload, $nonce, $legacyKey));

        $cipher = new PurchaseCipher(self::KEY_V2, '', self::LEGACY_SECRET);
        $opened = $cipher->open($legacyEnvelope);

        self::assertSame('woo:77', $opened->reference);
        self::assertSame(700, $opened->items[0]->subtotalCents);
    }

    public function testRejectsTamperedOrUnknownKeyEnvelope(): void
    {
        $cipherV1 = new PurchaseCipher(self::KEY_V1);
        $sealed = $cipherV1->seal($this->samplePurchase());

        $cipherUnrelated = new PurchaseCipher(self::KEY_V2);
        $this->expectException(\UnexpectedValueException::class);
        $cipherUnrelated->open($sealed);
    }

    private function samplePurchase(): PurchaseInput
    {
        return PurchaseInput::fromPayload([
            'reference' => 'woo:99',
            'purchasedAt' => '2026-12-10T05:30:00Z',
            'totalCents' => 600,
            'discountCents' => 100,
            'customer' => ['name' => 'Cliente Teste', 'email' => 'teste@example.test', 'cpf' => '529.982.247-25'],
            'items' => [['name' => 'Caneca', 'quantity' => 3, 'unitPriceCents' => 233]],
            'notes' => 'Observação',
        ], [700]);
    }
}
