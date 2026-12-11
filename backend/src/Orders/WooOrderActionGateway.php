<?php

declare(strict_types=1);

namespace App\Orders;

final readonly class WooOrderActionGateway implements OrderActionGateway
{
    private const LOCAL_URL = 'http://shop/?rest_route=/arctron/v1/order-action';
    private const KEY_PURPOSE = 'arctron:woo-order-action:v1';
    private const CONFLICT_MESSAGES = [
        'arctron_order_missing' => 'O pedido não existe mais no WooCommerce.',
        'arctron_order_not_cancellable' => 'O estado atual do pedido não permite cancelamento. Pedidos concluídos podem exigir reembolso.',
        'arctron_order_not_refundable' => 'O estado atual do pedido não permite registrar este reembolso.',
        'arctron_existing_refund' => 'O pedido já tem um reembolso. Confira o histórico no WooCommerce.',
        'arctron_refund_gateway' => 'O registro de reembolso de demonstração exige pagamento na entrega.',
        'arctron_refund_amount' => 'O pedido precisa ter valor positivo para registrar reembolso.',
    ];

    public function __construct(
        private string $url,
        #[\SensitiveParameter] private string $webhookSecret,
    ) {
    }

    public function apply(int $orderId, int $ticketId, string $type): void
    {
        if ($orderId < 1 || $ticketId < 1 || !in_array($type, ['cancel', 'refund'], true)) {
            throw new OrderActionConflict('A ação do pedido é inválida.');
        }
        if ($this->url !== self::LOCAL_URL || strlen($this->webhookSecret) < 32) {
            throw new OrderActionUnavailable('A integração de pedidos com a loja local não está configurada.');
        }

        $body = json_encode(['orderId' => $orderId, 'ticketId' => $ticketId, 'type' => $type], JSON_THROW_ON_ERROR);
        $timestamp = (string) time();
        $key = hash_hmac('sha256', self::KEY_PURPOSE, $this->webhookSecret, true);
        $signature = hash_hmac('sha256', $timestamp.'.'.$body, $key);
        $context = stream_context_create(['http' => [
            'method' => 'POST',
            'header' => [
                'Content-Type: application/json',
                'Accept: application/json',
                'Connection: close',
                'X-Arctron-Timestamp: '.$timestamp,
                'X-Arctron-Signature: '.$signature,
            ],
            'content' => $body,
            'timeout' => 5.0,
            'ignore_errors' => true,
            'follow_location' => 0,
            'max_redirects' => 0,
        ]]);

        $stream = @fopen($this->url, 'r', false, $context);
        if ($stream === false) {
            throw new OrderActionUnavailable('Não foi possível conectar à loja para aplicar o ticket.');
        }

        try {
            $payload = @stream_get_contents($stream, 4097);
            $metadata = stream_get_meta_data($stream);
            $headers = $metadata['wrapper_data'] ?? [];
        } finally {
            fclose($stream);
        }

        if ($metadata['timed_out'] || $payload === false || strlen($payload) > 4096) {
            throw new OrderActionUnavailable('A loja não confirmou a aplicação do ticket.');
        }

        $status = 0;
        foreach (is_array($headers) ? $headers : [] as $line) {
            if (is_string($line) && preg_match('/^HTTP\/\d+(?:\.\d+)? ([1-5]\d\d)(?: |$)/', $line, $matches) === 1) {
                $status = (int) $matches[1];
            }
        }

        try {
            $response = json_decode($payload, true, 8, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new OrderActionUnavailable('A loja retornou uma resposta inválida.');
        }
        if ($status === 200 && is_array($response) && ($response['applied'] ?? null) === true) {
            return;
        }

        $code = is_array($response) ? ($response['code'] ?? null) : null;
        if ($status === 409 && is_string($code) && isset(self::CONFLICT_MESSAGES[$code])) {
            throw new OrderActionConflict(self::CONFLICT_MESSAGES[$code]);
        }

        throw new OrderActionUnavailable('A loja não confirmou a aplicação do ticket.');
    }
}
