<?php

declare(strict_types=1);

namespace App\Controller;

use App\Http\ApiRequest;
use App\Integration\IntegrationActivityRecorder;
use App\Integration\QueuedPurchaseMessage;
use App\Integration\WooCommerce\WooCommerceEventMapper;
use App\Purchases\Application\InputProblem;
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
    public function __construct(
        private MessageBusInterface $bus,
        private WooCommerceEventMapper $events,
        private IntegrationActivityRecorder $activity,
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

            $message = $this->events->map(ApiRequest::object($request), $deliveryId);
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
}
