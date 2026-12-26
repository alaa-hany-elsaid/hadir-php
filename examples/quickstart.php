<?php

// php examples/quickstart.php   (HADIR_KEY and HADIR_SECRET in the environment)

require __DIR__.'/../vendor/autoload.php';

use HadirChat\HadirClient;
use HadirChat\HadirException;

$hadir = new HadirClient(getenv('HADIR_KEY') ?: '', getenv('HADIR_SECRET') ?: '', [
    'base_url' => getenv('HADIR_BASE_URL') ?: HadirClient::BASE_URL,
]);

try {
    print_r($hadir->commerce()->commercePing());

    $answer = $hadir->commerce()->putOrder('A-1001', [
        'number' => 'A-1001',
        'status' => 'processing',
        'currency' => 'SAR',
        'totals' => ['total' => '120.00'],
        'payment' => ['method' => 'cod', 'status' => 'unpaid'],
        'customer' => ['id' => 'c-9', 'name' => 'سارة العتيبي', 'phone' => '+966555000111'],
        'items' => [['id' => 'l1', 'name' => 'عطر عود ملكي 100 مل', 'quantity' => 1, 'price' => '100.00']],
    ], idempotencyKey: 'order-A-1001-v1');
    print_r($answer);
} catch (HadirException $e) {
    fwrite(STDERR, "{$e->status} {$e->errorCode}: {$e->getMessage()}\n");
    exit(1);
}
