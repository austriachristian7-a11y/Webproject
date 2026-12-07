<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/config.php';
$expired = expire_rejected_payment_orders(db());
fwrite(STDOUT, "Expired {$expired} rejected payment order(s)." . PHP_EOL);
