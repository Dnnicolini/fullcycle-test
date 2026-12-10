<?php

declare(strict_types=1);

use App\Kernel;
use App\Purchases\Application\PurchaseInput;
use App\Purchases\Application\RegisterPurchase;

require __DIR__.'/bootstrap.php';

$kernel = new Kernel('test', false);
$kernel->boot();
$register = $kernel->getContainer()->get('test.service_container')->get(RegisterPurchase::class);
fwrite(STDOUT, "ready\n");

$payload = json_decode(fgets(STDIN), true, flags: JSON_THROW_ON_ERROR);
$result = $register->execute(PurchaseInput::fromPayload($payload));
fwrite(STDOUT, json_encode($result, JSON_THROW_ON_ERROR)."\n");
