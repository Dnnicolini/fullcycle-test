<?php

declare(strict_types=1);

namespace App\Controller;

use App\Http\ApiRequest;
use App\Integration\IntegrationActivity;
use App\Integration\PurchaseCipher;
use App\Integration\QueuedPurchaseMessage;
use App\Integration\WooCommerce\WooCommerceOrderMapper;
use App\Observability\CorrelationContext;
use App\Purchases\Application\InputProblem;
use App\Purchases\Application\InputRules;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;
use Symfony\Component\Messenger\Exception\TransportException;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Routing\Attribute\Route;

final readonly class WooCommerceWebhookController
{
    private const ACCEPTED_STATUSES = ['processing', 'completed'];
    private const CANCELLED_STATUSES = ['cancelled', 'refunded'];

    public function __construct(
        private MessageBusInterface $bus,
        private WooCommerceOrderMapper $mapper,
        private PurchaseCipher $cipher,
        private IntegrationActivity $activity,
        private CorrelationContext $correlation,
        private LoggerInterface $logger,
    ) {
    }

    #[Route('/api/webhooks/woocommerce', name: 'woocommerce_webhook', methods: ['POST'])]
    public function __invoke(Request $request): Response
    {
        $occurredAt = new \DateTimeImmutable();
        $deliveryId = QueuedPurchaseMessage::normalizeDeliveryId($request->headers->get('X-WC-Webhook-Delivery-ID') ?? '');

        try {
            if ($request->headers->get('X-WC-Webhook-Topic') !== 'order.updated') {
                throw InputProblem::field('topic', 'Evento de pedido não reconhecido.');
            }

            $order = ApiRequest::object($request);
            $status = $order['status'] ?? null;
            if (!is_string($status) || $status === '') {
                throw InputProblem::field('status', 'Informe a situação do pedido.');
            }

            $message = $this->buildMessage($order, $status, $deliveryId);
        } catch (BadRequestHttpException|InputProblem $error) {
            $this->activity->recordDelivery('invalid_order', $occurredAt);
            $this->logger->warning('woocommerce_delivery_invalid_order', ['deliveryId' => $deliveryId]);
            throw $error;
        }

        if ($message === null) {
            $this->activity->recordDelivery('ignored', $occurredAt);
            $this->logger->info('woocommerce_delivery_ignored', ['deliveryId' => $deliveryId]);

            return new Response(status: Response::HTTP_NO_CONTENT);
        }

        try {
            $this->bus->dispatch($message);
        } catch (TransportException) {
            $this->activity->recordDelivery('publish_failed', $occurredAt);
            $this->logger->error('woocommerce_delivery_publish_failed', ['deliveryId' => $deliveryId]);
            throw new ServiceUnavailableHttpException(5);
        }

        $this->activity->recordDelivery('queued', $occurredAt);
        $this->logger->info('woocommerce_delivery_queued', [
            'deliveryId' => $deliveryId,
            'action' => $message->action,
        ]);

        return new Response(status: Response::HTTP_ACCEPTED);
    }

    /** @param array<string, mixed> $order */
    private function buildMessage(array $order, string $status, string $deliveryId): ?QueuedPurchaseMessage
    {
        if (in_array($status, self::ACCEPTED_STATUSES, true)) {
            $purchase = $this->mapper->map($order);

            return QueuedPurchaseMessage::register(
                $this->cipher->seal($purchase),
                $deliveryId,
                IntegrationActivity::PROVIDER_WOOCOMMERCE,
                $this->correlation->get(),
            );
        }

        if (in_array($status, self::CANCELLED_STATUSES, true)) {
            $orderId = InputRules::integer($order['id'] ?? null, 'id', 1, PHP_INT_MAX);

            return QueuedPurchaseMessage::cancel(
                'woo:'.$orderId,
                $deliveryId,
                IntegrationActivity::PROVIDER_WOOCOMMERCE,
                $this->correlation->get(),
            );
        }

        return null;
    }
}
