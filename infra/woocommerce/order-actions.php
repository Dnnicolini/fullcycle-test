<?php
/**
 * Plugin Name: Arctron Ações de Pedidos Locais
 * Description: Canal interno para aplicar tickets ao WooCommerce de demonstração.
 */

declare(strict_types=1);

namespace Arctron\WooCommerce;

if (!defined('ABSPATH')) {
    exit;
}

enum OrderTicketAction: string
{
    case Cancel = 'cancel';
    case Refund = 'refund';
}

enum OrderTicketOutcome
{
    case Applied;
    case Unavailable;
    case MissingOrder;
    case NotCancellable;
    case NotRefundable;
    case ExistingRefund;
    case RefundGateway;
    case RefundAmount;
}

final class LocalOrderActions
{
    private const LOCAL_HOME = 'http://127.0.0.1:8181';
    private const KEY_PURPOSE = 'arctron:woo-order-action:v1';

    public static function register(): void
    {
        register_rest_route('arctron/v1', '/order-action', [
            'methods' => 'POST',
            'callback' => [self::class, 'apply'],
            'permission_callback' => [self::class, 'authorize'],
        ]);
    }

    public static function authorize(\WP_REST_Request $request): bool|\WP_Error
    {
        if (rtrim((string) get_option('home'), '/') !== self::LOCAL_HOME) {
            return new \WP_Error('arctron_local_only', 'Operação indisponível neste ambiente.', ['status' => 403]);
        }

        $secret = getenv('WOOCOMMERCE_WEBHOOK_SECRET');
        if (!is_string($secret) || strlen($secret) < 32) {
            return self::unavailable();
        }

        $timestamp = $request->get_header('x-arctron-timestamp') ?? '';
        $signature = $request->get_header('x-arctron-signature') ?? '';
        $body = $request->get_body();
        if (preg_match('/^[0-9]{10}$/D', $timestamp) !== 1
            || abs(time() - (int) $timestamp) > 60
            || preg_match('/^[0-9a-f]{64}$/D', $signature) !== 1
            || strlen($body) > 1024
        ) {
            return self::unauthorized();
        }

        $key = hash_hmac('sha256', self::KEY_PURPOSE, $secret, true);
        $expected = hash_hmac('sha256', $timestamp.'.'.$body, $key);

        return hash_equals($expected, $signature) ? true : self::unauthorized();
    }

    public static function apply(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        if (!function_exists('wc_get_order')) {
            return self::unavailable();
        }

        // Read only the signed JSON body. The REST router also accepts unsigned query parameters.
        try {
            $payload = json_decode($request->get_body(), true, 8, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return self::invalidPayload();
        }

        if (!is_array($payload) || count($payload) !== 3) {
            return self::invalidPayload();
        }

        $orderId = $payload['orderId'] ?? null;
        $ticketId = $payload['ticketId'] ?? null;
        $type = $payload['type'] ?? null;
        $action = is_string($type) ? OrderTicketAction::tryFrom($type) : null;
        if (!is_int($orderId) || $orderId < 1 || !is_int($ticketId) || $ticketId < 1 || $action === null) {
            return self::invalidPayload();
        }

        global $wpdb;
        $tickets = new WooCommerceOrderTickets($wpdb);

        return self::response($tickets->apply($action, $orderId, $ticketId));
    }

    private static function response(OrderTicketOutcome $outcome): \WP_REST_Response|\WP_Error
    {
        return match ($outcome) {
            OrderTicketOutcome::Applied => new \WP_REST_Response(['applied' => true]),
            OrderTicketOutcome::Unavailable => self::unavailable(),
            OrderTicketOutcome::MissingOrder => self::conflict('arctron_order_missing'),
            OrderTicketOutcome::NotCancellable => self::conflict('arctron_order_not_cancellable'),
            OrderTicketOutcome::NotRefundable => self::conflict('arctron_order_not_refundable'),
            OrderTicketOutcome::ExistingRefund => self::conflict('arctron_existing_refund'),
            OrderTicketOutcome::RefundGateway => self::conflict('arctron_refund_gateway'),
            OrderTicketOutcome::RefundAmount => self::conflict('arctron_refund_amount'),
        };
    }

    private static function conflict(string $code): \WP_Error
    {
        return new \WP_Error($code, 'O pedido não permite esta operação.', ['status' => 409]);
    }

    private static function invalidPayload(): \WP_Error
    {
        return new \WP_Error('arctron_invalid_payload', 'Ação ou referência inválida.', ['status' => 400]);
    }

    private static function unauthorized(): \WP_Error
    {
        return new \WP_Error('arctron_invalid_signature', 'Autenticação inválida.', ['status' => 401]);
    }

    private static function unavailable(): \WP_Error
    {
        return new \WP_Error('arctron_order_action_unavailable', 'Não foi possível confirmar a operação.', ['status' => 503]);
    }
}

final readonly class WooCommerceOrderTickets
{
    private const CANCELLATION_MARKER = '_arctron_cancellation_ticket';
    private const REFUNDABLE_STATUSES = ['processing', 'completed'];

    public function __construct(private \wpdb $database)
    {
    }

    public function apply(OrderTicketAction $action, int $orderId, int $ticketId): OrderTicketOutcome
    {
        $lock = 'arctron-order-action-'.$orderId;
        if ((string) $this->database->get_var($this->database->prepare('SELECT GET_LOCK(%s, 1)', $lock)) !== '1') {
            return OrderTicketOutcome::Unavailable;
        }

        try {
            $order = wc_get_order($orderId);
            if (!$order instanceof \WC_Order) {
                return $this->database->last_error === '' ? OrderTicketOutcome::MissingOrder : OrderTicketOutcome::Unavailable;
            }

            return match ($action) {
                OrderTicketAction::Cancel => self::cancel($order, $ticketId),
                OrderTicketAction::Refund => self::refund($order, $ticketId),
            };
        } catch (\Throwable) {
            return OrderTicketOutcome::Unavailable;
        } finally {
            $this->database->get_var($this->database->prepare('SELECT RELEASE_LOCK(%s)', $lock));
        }
    }

    private static function cancel(\WC_Order $order, int $ticketId): OrderTicketOutcome
    {
        $marker = (string) $order->get_meta(self::CANCELLATION_MARKER, true, 'edit');
        $sameTicket = $marker === (string) $ticketId;
        if ($order->has_status('cancelled') && $sameTicket) {
            return OrderTicketOutcome::Applied;
        }
        if (!in_array($order->get_status(), ['pending', 'on-hold', 'processing'], true)) {
            return $sameTicket ? OrderTicketOutcome::Unavailable : OrderTicketOutcome::NotCancellable;
        }
        if ($marker !== '' && !$sameTicket) {
            return OrderTicketOutcome::NotCancellable;
        }

        $order->update_meta_data(self::CANCELLATION_MARKER, (string) $ticketId);
        $updated = $order->update_status('cancelled', sprintf('Cancelamento aplicado pelo ticket Arctron #%d.', $ticketId));

        return $updated ? OrderTicketOutcome::Applied : OrderTicketOutcome::Unavailable;
    }

    private static function refund(\WC_Order $order, int $ticketId): OrderTicketOutcome
    {
        // WooCommerce saves this reason with the refund, before updating the parent order status.
        $reason = sprintf('Ticket Arctron #%d: reembolso de demonstração sem transferência financeira.', $ticketId);
        $decimals = wc_get_price_decimals();
        $amount = wc_format_decimal($order->get_total(), $decimals);
        $refunds = $order->get_refunds();
        foreach ($refunds as $refund) {
            if ($refund->get_reason('edit') === $reason) {
                $sameRefund = !$refund->get_refunded_payment('edit')
                    && wc_format_decimal($refund->get_amount('edit'), $decimals) === $amount;

                return $sameRefund ? self::confirmRefundStatus($order) : OrderTicketOutcome::Unavailable;
            }
        }

        if ($refunds !== []) {
            return OrderTicketOutcome::ExistingRefund;
        }
        if (!in_array($order->get_status(), self::REFUNDABLE_STATUSES, true)) {
            return OrderTicketOutcome::NotRefundable;
        }
        if ($order->get_payment_method() !== 'cod') {
            return OrderTicketOutcome::RefundGateway;
        }
        if ((float) $amount <= 0) {
            return OrderTicketOutcome::RefundAmount;
        }

        $refund = wc_create_refund([
            'order_id' => $order->get_id(),
            'amount' => $amount,
            'reason' => $reason,
            'refund_payment' => false,
            'restock_items' => false,
        ]);
        if (!$refund instanceof \WC_Order_Refund) {
            return OrderTicketOutcome::Unavailable;
        }

        $updatedOrder = wc_get_order($order->get_id());

        return $updatedOrder instanceof \WC_Order ? self::confirmRefundStatus($updatedOrder) : OrderTicketOutcome::Unavailable;
    }

    private static function confirmRefundStatus(\WC_Order $order): OrderTicketOutcome
    {
        if ((float) $order->get_remaining_refund_amount() !== 0.0) {
            return OrderTicketOutcome::Unavailable;
        }
        if ($order->has_status('refunded')) {
            return OrderTicketOutcome::Applied;
        }
        if (!in_array($order->get_status(), self::REFUNDABLE_STATUSES, true)) {
            return OrderTicketOutcome::Unavailable;
        }

        return $order->update_status('refunded') ? OrderTicketOutcome::Applied : OrderTicketOutcome::Unavailable;
    }
}

add_action('rest_api_init', [LocalOrderActions::class, 'register']);
