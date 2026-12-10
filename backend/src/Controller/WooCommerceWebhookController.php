<?php

declare(strict_types=1);

namespace App\Controller;

use App\Http\ApiRequest;
use App\Integration\WooCommerce\WooCommerceOrderMapper;
use App\Integration\WooCommerce\WooCommercePurchaseCipher;
use App\Integration\WooCommerce\WooCommercePurchaseMessage;
use App\Purchases\Application\InputProblem;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;
use Symfony\Component\HttpKernel\Exception\UnauthorizedHttpException;
use Symfony\Component\Messenger\Exception\TransportException;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Routing\Attribute\Route;

final readonly class WooCommerceWebhookController
{
    public function __construct(
        private MessageBusInterface $bus,
        private WooCommerceOrderMapper $mapper,
        private WooCommercePurchaseCipher $cipher,
        #[\SensitiveParameter] private string $webhookSecret,
    ) {
        if (strlen($webhookSecret) < 32) {
            throw new \LogicException('Configure um segredo de webhook com pelo menos 32 bytes.');
        }
    }

    #[Route('/api/webhooks/woocommerce', name: 'woocommerce_webhook', methods: ['POST'])]
    public function __invoke(Request $request): Response
    {
        $expected = base64_encode(hash_hmac('sha256', $request->getContent(), $this->webhookSecret, true));
        if (!hash_equals($expected, $request->headers->get('X-WC-Webhook-Signature', ''))) {
            throw new UnauthorizedHttpException('HMAC');
        }

        if ($request->headers->get('X-WC-Webhook-Topic') !== 'order.updated') {
            throw InputProblem::field('topic', 'Evento de pedido não reconhecido.');
        }

        $order = ApiRequest::object($request);
        $status = $order['status'] ?? null;
        if (!is_string($status) || $status === '') {
            throw InputProblem::field('status', 'Informe a situação do pedido.');
        }

        $deliveryId = WooCommercePurchaseMessage::normalizeDeliveryId($request->headers->get('X-WC-Webhook-Delivery-ID', ''));
        if (!in_array($status, ['processing', 'completed'], true)) {
            error_log(sprintf('woocommerce delivery=%s result=ignored', $deliveryId));

            return new Response(status: Response::HTTP_NO_CONTENT);
        }

        $purchase = $this->mapper->map($order);
        $message = new WooCommercePurchaseMessage($this->cipher->seal($purchase), $deliveryId);
        try {
            $this->bus->dispatch($message);
        } catch (TransportException) {
            error_log(sprintf('woocommerce delivery=%s result=publish_failed', $deliveryId));
            throw new ServiceUnavailableHttpException(5);
        }

        error_log(sprintf('woocommerce delivery=%s result=queued', $deliveryId));

        return new Response(status: Response::HTTP_ACCEPTED);
    }
}
