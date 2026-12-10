<?php

declare(strict_types=1);

namespace App\Integration\WooCommerce;

use App\Purchases\Application\InputProblem;
use App\Purchases\Application\RegisterPurchase;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Messenger\Exception\UnrecoverableMessageHandlingException;

#[AsMessageHandler(fromTransport: 'purchase_events')]
final readonly class WooCommercePurchaseHandler
{
    public function __construct(
        private WooCommercePurchaseCipher $cipher,
        private RegisterPurchase $registerPurchase,
        private WooCommerceActivity $activity,
    ) {
    }

    public function __invoke(WooCommercePurchaseMessage $message): void
    {
        try {
            $purchase = $this->cipher->open($message->sealedPurchase);
        } catch (\UnexpectedValueException|\JsonException|InputProblem) {
            throw new UnrecoverableMessageHandlingException('Dados enfileirados inválidos.');
        }

        try {
            $result = $this->registerPurchase->execute($purchase);
        } catch (\Throwable $error) {
            // The original database error may contain personal data in the message or trace.
            error_log(sprintf('woocommerce delivery=%s result=write_failed type=%s', $message->deliveryId, $error::class));
            throw new \RuntimeException('Não foi possível registrar a compra enfileirada.');
        }

        $this->activity->recordProcessing($result->created);
        error_log(sprintf('woocommerce delivery=%s result=%s', $message->deliveryId, $result->created ? 'created' : 'duplicate'));
    }
}
