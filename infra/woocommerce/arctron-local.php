<?php
/**
 * Plugin Name: Arctron Loja Local
 * Description: Campo de CPF e entrega de webhook para a demonstração local.
 */

declare(strict_types=1);

namespace Arctron\WooCommerce;

if (!defined('ABSPATH')) {
    exit;
}

final class LocalCheckout
{
    public const WEBHOOK_URL = 'http://api:80/api/webhooks/woocommerce';

    public static function registerCpf(): void
    {
        if (!function_exists('woocommerce_register_additional_checkout_field')) {
            return;
        }

        woocommerce_register_additional_checkout_field([
            'id' => 'arctron/cpf',
            'label' => 'CPF',
            'location' => 'order',
            'type' => 'text',
            'required' => true,
            'sanitize_callback' => static fn (string $value): string => preg_replace('/\D/', '', $value) ?? '',
            'validate_callback' => static function (string $digits): ?\WP_Error {
                if (self::isValidCpf($digits)) {
                    return null;
                }

                return new \WP_Error('arctron_invalid_cpf', 'Informe um CPF válido.');
            },
        ]);
    }

    private static function isValidCpf(string $digits): bool
    {
        if (preg_match('/^\d{11}$/D', $digits) !== 1 || count(array_unique(str_split($digits))) === 1) {
            return false;
        }

        for ($position = 9; $position <= 10; ++$position) {
            $sum = 0;
            for ($index = 0; $index < $position; ++$index) {
                $sum += (int) $digits[$index] * ($position + 1 - $index);
            }
            if (($sum * 10 % 11) % 10 !== (int) $digits[$position]) {
                return false;
            }
        }

        return true;
    }
}

add_action('woocommerce_init', [LocalCheckout::class, 'registerCpf']);

add_filter('http_request_host_is_external', static function (bool $allowed, string $host, string $url): bool {
    return $allowed || ($host === 'api' && $url === LocalCheckout::WEBHOOK_URL);
}, 10, 3);

add_filter('woocommerce_webhook_enable_delivery_log', static function (bool $enabled, int $webhookId): bool {
    return $enabled && $webhookId !== (int) get_option('arctron_webhook_id', 0);
}, 10, 2);

// A loja usa dados sintéticos e não envia e-mails para fora do ambiente local.
add_filter('pre_wp_mail', '__return_true');
