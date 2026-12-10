<?php

declare(strict_types=1);

use App\Kernel;

// Apache can expose process variables through getenv without populating the PHP superglobals.
$_SERVER['APP_ENV'] ??= getenv('APP_ENV') ?: 'prod';
$_SERVER['APP_DEBUG'] ??= getenv('APP_DEBUG') ?: '0';

require_once dirname(__DIR__).'/vendor/autoload_runtime.php';

return static fn (array $context): Kernel => new Kernel($context['APP_ENV'], (bool) $context['APP_DEBUG']);
