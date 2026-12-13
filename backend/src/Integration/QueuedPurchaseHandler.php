<?php

declare(strict_types=1);

namespace App\Integration;

use App\Integration\WooCommerce\WooCommercePurchaseMessage;
use App\Observability\CorrelationContext;
use App\Purchases\Application\CancelPurchase;
use App\Purchases\Application\InputProblem;
use App\Purchases\Application\PurchaseOrigin;
use App\Purchases\Application\RegisterPurchase;
use Doctrine\DBAL\Exception\ConnectionException;
use Doctrine\DBAL\Exception\ConnectionLost;
use Doctrine\DBAL\Exception\RetryableException;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Messenger\Exception\UnrecoverableMessageHandlingException;

#[AsMessageHandler(fromTransport: 'purchase_events')]
final readonly class QueuedPurchaseHandler
{
    public function __construct(
        private PurchaseCipher $cipher,
        private RegisterPurchase $registerPurchase,
        private CancelPurchase $cancelPurchase,
        private IntegrationActivityRecorder $activity,
        private CorrelationContext $correlation,
        private LoggerInterface $logger,
    ) {
    }

    public function __invoke(QueuedPurchaseMessage $message): void
    {
        $this->correlation->set($message->correlationId);

        try {
            if ($message->action === QueuedPurchaseMessage::ACTION_CANCEL) {
                $this->handleCancel($message);

                return;
            }

            if ($message->action !== QueuedPurchaseMessage::ACTION_REGISTER || $message->sealedPurchase === null) {
                throw new UnrecoverableMessageHandlingException('Mensagem enfileirada inválida.');
            }

            $this->handleRegister($message);
        } finally {
            $this->correlation->reset();
        }
    }

    #[AsMessageHandler(fromTransport: 'purchase_events')]
    public function registerLegacy(WooCommercePurchaseMessage $message): void
    {
        $this(QueuedPurchaseMessage::register($message->sealedPurchase, $message->deliveryId));
    }

    private function handleRegister(QueuedPurchaseMessage $message): void
    {
        try {
            $purchase = $this->cipher->open($message->sealedPurchase ?? '');
            $origin = PurchaseOrigin::tryFrom($message->provider) ?? PurchaseOrigin::WooCommerce;
        } catch (\UnexpectedValueException|\JsonException|InputProblem) {
            throw new UnrecoverableMessageHandlingException('Dados enfileirados inválidos.');
        }

        try {
            $result = $this->registerPurchase->execute($purchase, $origin);
        } catch (ConnectionException|ConnectionLost|RetryableException $error) {
            // The original database error may contain personal data in the message or trace.
            $this->logger->error('integration_write_transient_failure', [
                'provider' => $message->provider,
                'deliveryId' => $message->deliveryId,
                'type' => $error::class,
            ]);
            throw new \RuntimeException('Não foi possível registrar a compra enfileirada.');
        } catch (\Throwable $error) {
            $this->logger->error('integration_write_permanent_failure', [
                'provider' => $message->provider,
                'deliveryId' => $message->deliveryId,
                'type' => $error::class,
            ]);
            throw new UnrecoverableMessageHandlingException('Falha permanente ao registrar a compra enfileirada.');
        }

        $outcome = $result->created ? 'created' : 'duplicate';
        $this->activity->recordProcessing($outcome, $message->provider);
        $this->logger->info('integration_purchase_processed', [
            'provider' => $message->provider,
            'deliveryId' => $message->deliveryId,
            'result' => $outcome,
        ]);
    }

    private function handleCancel(QueuedPurchaseMessage $message): void
    {
        if ($message->reference === null || $message->reference === '') {
            throw new UnrecoverableMessageHandlingException('Referência ausente para cancelamento.');
        }

        try {
            $cancelled = $this->cancelPurchase->execute($message->reference);
        } catch (ConnectionException|ConnectionLost|RetryableException $error) {
            $this->logger->error('integration_cancel_transient_failure', [
                'provider' => $message->provider,
                'deliveryId' => $message->deliveryId,
                'type' => $error::class,
            ]);
            throw new \RuntimeException('Não foi possível cancelar a compra enfileirada.');
        } catch (\Throwable $error) {
            $this->logger->error('integration_cancel_permanent_failure', [
                'provider' => $message->provider,
                'deliveryId' => $message->deliveryId,
                'type' => $error::class,
            ]);
            throw new UnrecoverableMessageHandlingException('Falha permanente ao cancelar a compra enfileirada.');
        }

        if ($cancelled) {
            $this->activity->recordProcessing('cancelled', $message->provider);
        }
        $this->logger->info('integration_purchase_cancel_processed', [
            'provider' => $message->provider,
            'deliveryId' => $message->deliveryId,
            'result' => $cancelled ? 'cancelled' : 'already_cancelled',
        ]);
    }
}
