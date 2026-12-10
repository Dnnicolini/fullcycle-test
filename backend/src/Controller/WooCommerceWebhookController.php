<?php

declare(strict_types=1);

namespace App\Controller;

use App\Http\ApiRequest;
use App\Integration\WooCommerce\WooCommerceOrderMapper;
use App\Purchases\Application\InputProblem;
use App\Purchases\Application\RegisterPurchase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\UnauthorizedHttpException;
use Symfony\Component\Routing\Attribute\Route;

final readonly class WooCommerceWebhookController
{
    public function __construct(
        private RegisterPurchase $registerPurchase,
        private WooCommerceOrderMapper $mapper,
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

        if (in_array($status, ['processing', 'completed'], true)) {
            $result = $this->registerPurchase->execute($this->mapper->map($order));
            $outcome = $result->created ? 'created' : 'duplicate';
        } else {
            $outcome = 'ignored';
        }

        $deliveryId = $request->headers->get('X-WC-Webhook-Delivery-ID', '');
        if (preg_match('/^[a-f0-9]{32}$/iD', $deliveryId) !== 1) {
            $deliveryId = 'unavailable';
        }
        error_log(sprintf('woocommerce delivery=%s result=%s', $deliveryId, $outcome));

        return new Response(status: 204);
    }
}
