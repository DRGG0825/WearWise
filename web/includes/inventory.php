<?php
declare(strict_types=1);

function deduct_order_stock(PDO $database, array $lines): void
{
    if (!$database->inTransaction()) {
        throw new LogicException('Stock deductions require an order transaction.');
    }
    $quantities = [];
    foreach ($lines as $line) {
        $skuId = (int) ($line['sku_id'] ?? 0);
        $quantity = (int) ($line['quantity'] ?? 0);
        if ($skuId < 1 || $quantity < 1) {
            throw new RuntimeException('invalid_cart');
        }
        $quantities[$skuId] = ($quantities[$skuId] ?? 0) + $quantity;
    }
    if (!$quantities) throw new RuntimeException('invalid_cart');
    ksort($quantities, SORT_NUMERIC);
    $update = $database->prepare('UPDATE stock_keeping_unit SET stock_quantity = stock_quantity - ? WHERE sku_id = ? AND stock_quantity >= ?');
    foreach ($quantities as $skuId => $quantity) {
        $update->execute([$quantity, $skuId, $quantity]);
        if ($update->rowCount() !== 1) throw new RuntimeException('insufficient_stock');
    }
}
