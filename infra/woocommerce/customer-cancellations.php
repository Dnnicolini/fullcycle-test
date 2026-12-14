<?php
/**
 * Plugin Name: Arctron Cancelamentos do Cliente
 * Description: Consulta e solicita cancelamentos na confirmação e nos pedidos da conta.
 */

declare(strict_types=1);

namespace Arctron\WooCommerce;

defined('ABSPATH') || exit;

enum CustomerCancellationOutcome
{
    case Available;
    case AwaitingSynchronization;
    case Conflict;
    case InvalidReason;
    case Unavailable;
}

enum CustomerCancellationStatus: string
{
    case Open = 'open';
    case Approved = 'approved';
    case Rejected = 'rejected';
}

final readonly class CustomerCancellationTicket
{
    public function __construct(public int $id, public CustomerCancellationStatus $status)
    {
    }
}

final readonly class CustomerCancellationResult
{
    public function __construct(public CustomerCancellationOutcome $outcome, public ?CustomerCancellationTicket $ticket = null)
    {
    }
}

interface CustomerCancellationGateway
{
    public function view(int $orderId): CustomerCancellationResult;

    public function request(int $orderId, string $reason): CustomerCancellationResult;
}

final class ArctronCancellationClient implements CustomerCancellationGateway
{
    private const ENDPOINT = 'http://api:80/api/webhooks/woocommerce/cancellation';

    public function view(int $orderId): CustomerCancellationResult
    {
        return $this->send($orderId, 'view');
    }

    public function request(int $orderId, string $reason): CustomerCancellationResult
    {
        return $this->send($orderId, 'request', $reason);
    }

    public static function allowInternalEndpoint(bool $allowed, string $host, string $url): bool
    {
        return $allowed || ($host === 'api' && $url === self::ENDPOINT);
    }

    /** @param 'view'|'request' $operation */
    private function send(int $orderId, string $operation, ?string $reason = null): CustomerCancellationResult
    {
        $secret = getenv('WOOCOMMERCE_WEBHOOK_SECRET');
        $payload = ['orderId' => $orderId, 'operation' => $operation];
        if ($reason !== null) {
            $payload['reason'] = $reason;
        }
        $body = wp_json_encode($payload);
        if (!is_string($secret) || strlen($secret) < 32 || !is_string($body)) {
            return new CustomerCancellationResult(CustomerCancellationOutcome::Unavailable);
        }

        $response = wp_safe_remote_post(self::ENDPOINT, [
            'headers' => [
                'Content-Type' => 'application/json',
                'X-WC-Webhook-Signature' => base64_encode(hash_hmac('sha256', $body, $secret, true)),
            ],
            'body' => $body,
            'timeout' => 3,
            'redirection' => 0,
            'limit_response_size' => 4096,
        ]);
        $code = (int) wp_remote_retrieve_response_code($response);
        if ($code !== 200) {
            return new CustomerCancellationResult(match ($code) {
                404 => CustomerCancellationOutcome::AwaitingSynchronization,
                409 => CustomerCancellationOutcome::Conflict,
                422 => CustomerCancellationOutcome::InvalidReason,
                default => CustomerCancellationOutcome::Unavailable,
            });
        }

        $decoded = json_decode(wp_remote_retrieve_body($response), true, 8);
        if (is_array($decoded) && array_key_exists('ticket', $decoded)) {
            $ticket = $decoded['ticket'];
            if ($operation === 'view' && $ticket === null) {
                return new CustomerCancellationResult(CustomerCancellationOutcome::Available);
            }
            $status = $ticket['status'] ?? null;
            $status = is_string($status) ? CustomerCancellationStatus::tryFrom($status) : null;
            if (is_array($ticket) && is_int($ticket['id'] ?? null) && $ticket['id'] > 0 && $status !== null) {
                return new CustomerCancellationResult(
                    CustomerCancellationOutcome::Available,
                    new CustomerCancellationTicket($ticket['id'], $status),
                );
            }
        }

        return new CustomerCancellationResult(CustomerCancellationOutcome::Unavailable);
    }
}

final class CustomerCancellations
{
    private const OPERATION = 'arctron_cancellation';
    private const NONCE = 'arctron_cancellation_nonce';
    private const REASON = 'arctron_cancellation_reason';

    /** @var array{orderId: int, notice: string, ticket: ?CustomerCancellationTicket, reason: ?string}|null */
    private ?array $submission = null;

    public function __construct(private readonly CustomerCancellationGateway $tickets)
    {
    }

    public function handlePost(): void
    {
        $operation = self::postField(self::OPERATION);
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !in_array($operation, ['view', 'request'], true)
            || !function_exists('wc_get_order')
        ) {
            return;
        }

        $orderId = filter_var(get_query_var('order-received') ?: get_query_var('view-order'), FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]]);
        $order = $orderId ? wc_get_order($orderId) : false;
        if (!$order instanceof \WC_Order || !self::mayAccess($order)) {
            return;
        }

        $verified = $order->get_customer_id() > 0 || self::verifiedGuestEmail($order);
        if (!wp_verify_nonce(self::postField(self::NONCE), self::nonceAction($order->get_id())) || !$verified) {
            $this->record($order, 'Confirme os dados do pedido e tente novamente.', reason: $operation === 'request' ? '' : null);
            return;
        }

        $reason = null;
        if ($operation === 'request') {
            if (!$order->has_status('processing')) {
                $this->record($order, 'O pedido já mudou de situação. Consulte a situação atual.');
                return;
            }
            $reason = sanitize_text_field(self::postField(self::REASON));
            if ($reason === '' || mb_strlen($reason) > 500) {
                $this->record($order, 'Informe um motivo de 1 a 500 caracteres.', reason: mb_substr($reason, 0, 500));
                return;
            }
        }

        $result = $reason === null
            ? $this->tickets->view($order->get_id())
            : $this->tickets->request($order->get_id(), $reason);
        if ($result->outcome !== CustomerCancellationOutcome::Available) {
            $this->record($order, self::notice($result->outcome), reason: $reason);
            return;
        }

        $this->record($order, '', $result->ticket);
    }

    public function render(int $orderId): void
    {
        $order = wc_get_order($orderId);
        if (!$order instanceof \WC_Order || !self::mayAccess($order)
            || !$order->has_status(['processing', 'completed', 'cancelled', 'refunded'])
        ) {
            return;
        }

        $isGuest = $order->get_customer_id() === 0;
        $feedback = ($this->submission['orderId'] ?? null) === $orderId ? $this->submission : null;
        $verified = !$isGuest || self::verifiedGuestEmail($order);
        $ticket = $feedback['ticket'] ?? null;
        $notice = $feedback['notice'] ?? '';
        if ($feedback === null && $verified) {
            $result = $this->tickets->view($orderId);
            $ticket = $result->ticket;
            $notice = self::notice($result->outcome);
        }

        $canRequest = $order->has_status('processing')
            && $ticket?->status !== CustomerCancellationStatus::Open
            && $ticket?->status !== CustomerCancellationStatus::Approved;
        $reason = $feedback['reason'] ?? null;
        $pageUrl = is_order_received_page() ? $order->get_checkout_order_received_url() : $order->get_view_order_url();
        $actionUrl = $pageUrl.'#arctron-cancellation';
        ?>

        <section class="woocommerce-order-details arctron-cancellation" aria-labelledby="arctron-cancellation-heading" id="arctron-cancellation">
            <div class="arctron-cancellation-panel">
                <h2 id="arctron-cancellation-heading">Acompanhar cancelamento</h2>
                <?php if ($notice !== '') : ?>
                    <p class="arctron-cancellation-notice" role="alert"><?php echo esc_html($notice); ?></p>
                <?php elseif ($ticket !== null) : ?>
                    <p class="arctron-cancellation-status" data-status="<?php echo esc_attr($ticket->status->value); ?>" role="status">
                        <?php echo esc_html(self::ticketStatus($ticket)); ?>
                    </p>
                <?php elseif ($verified) : ?>
                    <p role="status">Nenhuma solicitação registrada para este pedido.</p>
                <?php endif; ?>

                <?php if ($isGuest) : ?>
                    <p>Guarde o link desta confirmação. Use o e-mail da compra para consultar a solicitação.</p>
                    <form method="post" action="<?php echo esc_url($actionUrl); ?>" aria-label="Consultar cancelamento">
                        <?php self::formFields($orderId, 'view', true); ?>
                        <button class="button" type="submit"><?php echo $ticket === null ? 'Consultar situação' : 'Atualizar situação'; ?></button>
                    </form>
                <?php else : ?>
                    <div class="arctron-cancellation-links">
                        <?php if ($ticket !== null || $notice !== '') : ?>
                            <a href="<?php echo esc_url($actionUrl); ?>">Atualizar situação</a>
                        <?php endif; ?>
                        <a href="<?php echo esc_url(wc_get_account_endpoint_url('orders')); ?>">Ver meus pedidos</a>
                    </div>
                <?php endif; ?>
                <?php if ($order->has_status('completed') && $ticket === null) : ?>
                    <p>O pedido foi concluído. Fale com a loja para solicitar a análise de um reembolso.</p>
                <?php endif; ?>
            </div>

            <?php if ($canRequest) : ?>
                <details class="arctron-cancellation-panel arctron-cancellation-request"<?php if ($reason !== null) echo ' open'; ?>>
                    <summary>Solicitar cancelamento</summary>
                    <div>
                        <p>A loja analisa o motivo e informa a decisão nesta página.</p>
                        <form method="post" action="<?php echo esc_url($actionUrl); ?>" aria-label="Solicitar cancelamento">
                            <?php self::formFields($orderId, 'request', $isGuest); ?>
                            <div class="arctron-cancellation-field">
                                <label for="arctron-cancellation-reason">Motivo do cancelamento</label>
                                <textarea id="arctron-cancellation-reason" name="<?php echo esc_attr(self::REASON); ?>"
                                    maxlength="500" rows="3" required><?php echo esc_textarea($reason ?? ''); ?></textarea>
                            </div>
                            <button class="button" type="submit">Enviar solicitação</button>
                        </form>
                    </div>
                </details>
            <?php endif; ?>
        </section>
        <?php
    }

    /** @param 'view'|'request' $operation */
    private static function formFields(int $orderId, string $operation, bool $isGuest): void
    {
        $emailId = 'arctron-cancellation-email-'.$operation;
        ?>
        <input type="hidden" name="<?php echo esc_attr(self::OPERATION); ?>" value="<?php echo esc_attr($operation); ?>">
        <input type="hidden" name="<?php echo esc_attr(self::NONCE); ?>" value="<?php echo esc_attr(wp_create_nonce(self::nonceAction($orderId))); ?>">
        <?php if ($isGuest) : ?>
            <?php $emailNonce = wp_create_nonce('wc_verify_email'); ?>
            <input type="hidden" name="_wpnonce" value="<?php echo esc_attr($emailNonce); ?>">
            <input type="hidden" name="check_submission" value="<?php echo esc_attr($emailNonce); ?>">
            <div class="arctron-cancellation-field">
                <label for="<?php echo esc_attr($emailId); ?>">E-mail usado na compra</label>
                <input id="<?php echo esc_attr($emailId); ?>" type="email" name="email" maxlength="254" autocomplete="email" required>
            </div>
        <?php endif; ?>
        <?php
    }

    private static function mayAccess(\WC_Order $order): bool
    {
        $owner = $order->get_customer_id();
        if ($owner > 0) {
            return get_current_user_id() === $owner;
        }

        $key = $_GET['key'] ?? null;

        return is_order_received_page() && is_string($key) && $key !== '' && $order->key_is_valid(wp_unslash($key));
    }

    private static function verifiedGuestEmail(\WC_Order $order): bool
    {
        $email = $order->get_billing_email();

        return $email !== '' && wp_verify_nonce(self::postField('_wpnonce'), 'wc_verify_email')
            && hash_equals($email, sanitize_email(self::postField('email')));
    }

    private static function postField(string $field): string
    {
        $value = $_POST[$field] ?? '';

        return is_string($value) ? wp_unslash($value) : '';
    }

    private static function nonceAction(int $orderId): string
    {
        return self::OPERATION.'_'.$orderId;
    }

    private static function ticketStatus(CustomerCancellationTicket $ticket): string
    {
        return match ($ticket->status) {
            CustomerCancellationStatus::Approved => sprintf('Cancelamento #%d aprovado. A loja confirmou o cancelamento do pedido.', $ticket->id),
            CustomerCancellationStatus::Rejected => sprintf('Solicitação #%d recusada. Consulte a situação do pedido acima.', $ticket->id),
            CustomerCancellationStatus::Open => sprintf('Solicitação #%d em análise pela loja. Volte a esta página para consultar a decisão.', $ticket->id),
        };
    }

    private static function notice(CustomerCancellationOutcome $outcome): string
    {
        return match ($outcome) {
            CustomerCancellationOutcome::Available => '',
            CustomerCancellationOutcome::AwaitingSynchronization => 'Estamos sincronizando seu pedido. Aguarde um momento e tente novamente.',
            CustomerCancellationOutcome::Conflict => 'O pedido já tem uma análise em andamento ou mudou de situação.',
            CustomerCancellationOutcome::InvalidReason => 'Confira o motivo informado e tente novamente.',
            CustomerCancellationOutcome::Unavailable => 'O atendimento está temporariamente indisponível. Tente novamente em instantes.',
        };
    }

    private function record(\WC_Order $order, string $notice, ?CustomerCancellationTicket $ticket = null, ?string $reason = null): void
    {
        $this->submission = ['orderId' => $order->get_id(), 'notice' => $notice, 'ticket' => $ticket, 'reason' => $reason];
    }
}

$customerCancellations = new CustomerCancellations(new ArctronCancellationClient());
add_action('template_redirect', [$customerCancellations, 'handlePost'], 5);
add_action('woocommerce_thankyou', [$customerCancellations, 'render'], 30);
add_action('woocommerce_view_order', [$customerCancellations, 'render'], 30);
add_filter('http_request_host_is_external', [ArctronCancellationClient::class, 'allowInternalEndpoint'], 10, 3);
