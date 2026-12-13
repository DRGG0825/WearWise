<?php
declare(strict_types=1);

function allocate_order_number(PDO $database): string
{
    if (!$database->inTransaction()) throw new LogicException('Order number allocation requires a transaction.');
    $database->exec('INSERT INTO order_number_sequence () VALUES ()');
    $sequence = $database->lastInsertId();
    if ($sequence === '0' || !ctype_digit($sequence)) throw new RuntimeException('Unable to allocate an order number.');
    $date = (new DateTimeImmutable('now', new DateTimeZone('Asia/Kuala_Lumpur')))->format('ymd');
    return 'WW' . $date . str_pad($sequence, 6, '0', STR_PAD_LEFT);
}
