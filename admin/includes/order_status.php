<?php
declare(strict_types=1);

/** Change an order to the same or a later fulfilment status atomically. */
function update_order_status_forward(PDO $db, int $orderId, string $status): string
{
    $statuses = ['Processing', 'Packed', 'On its way', 'Delivered'];
    $rank = array_search($status, $statuses, true);
    if ($orderId < 1 || $rank === false) return 'invalid';
    $stmt = $db->prepare("UPDATE orders SET delivered_at = CASE WHEN ? = 'Delivered' AND order_status <> 'Delivered' THEN NOW() ELSE delivered_at END, order_status = ? WHERE order_id = ? AND FIELD(order_status, 'Processing', 'Packed', 'On its way', 'Delivered') BETWEEN 1 AND ?");
    $stmt->execute([$status, $status, $orderId, $rank + 1]);
    if ($stmt->rowCount() > 0) return 'updated';
    $lookup = $db->prepare('SELECT order_status FROM orders WHERE order_id = ?');
    $lookup->execute([$orderId]);
    $current = $lookup->fetchColumn();
    if ($current === false) return 'not_found';
    return $current === $status ? 'unchanged' : 'backward';
}
