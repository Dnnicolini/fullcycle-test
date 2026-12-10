<?php

declare(strict_types=1);

require dirname(__DIR__).'/vendor/autoload.php';

$settings = [
    'APP_ENV' => 'test',
    'APP_DEBUG' => '0',
    'APP_SECRET' => 'arctron-isolated-phpunit-environment',
    'KERNEL_CLASS' => App\Kernel::class,
    'DASHBOARD_USER' => 'operador-teste',
    'DASHBOARD_PASSWORD_HASH' => password_hash('senha-sintetica-para-phpunit', PASSWORD_BCRYPT, ['cost' => 4]),
    'DASHBOARD_ORIGIN' => 'http://127.0.0.1:3100',
    'PURCHASE_WRITE_TOKEN' => 'token-sintetico-de-escrita-para-testes',
    'CPF_LOOKUP_KEY' => 'chave-sintetica-de-busca-para-phpunit',
    'WOOCOMMERCE_WEBHOOK_SECRET' => 'segredo-sintetico-do-woo-para-phpunit',
];

foreach ($settings as $name => $value) {
    $_ENV[$name] = $_SERVER[$name] = $value;
}
