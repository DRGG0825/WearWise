<?php
declare(strict_types=1);

/** Store an observed effective price transition. The caller supplies the current price. */
function record_effective_price(PDO $db, int $productId, float $price, string $reason, bool $promotional, bool $recordInitial = false, ?array $knownPrevious = null, ?string $cause = null): void
{
    $ownTransaction = !$db->inTransaction();
    if ($ownTransaction) $db->beginTransaction();
    try {
        $lock = $db->prepare('SELECT product_id FROM products WHERE product_id = ? FOR UPDATE');
        $lock->execute([$productId]);
        if (!$lock->fetchColumn()) throw new RuntimeException('Product not found');
        $last = $db->prepare('SELECT price, promotional, observed_at, base_price_snapshot, discount_percent_snapshot FROM effective_price_history WHERE product_id = ? ORDER BY observed_at DESC, id DESC LIMIT 1');
        $last->execute([$productId]);
        $previous = $last->fetch(PDO::FETCH_ASSOC);
        $current = current_effective_price($db, $productId);
        $snapshotMatches = abs($current['price'] - $price) < 0.005 && $current['promotional'] === $promotional;
        $snapshotChanged = $previous && $snapshotMatches && $previous['base_price_snapshot'] !== null && $previous['discount_percent_snapshot'] !== null
            && (abs((float)$previous['base_price_snapshot'] - $current['base_price']) >= 0.005 || abs((float)$previous['discount_percent_snapshot'] - $current['discount_percent']) >= 0.005);
        if ((!$previous && ($promotional || $recordInitial)) || ($previous && (abs((float)$previous['price'] - $price) >= 0.005 || (bool)$previous['promotional'] !== $promotional || $snapshotChanged))) {
            $previousPrice = $knownPrevious['price'] ?? null;
            $previousPromo = $knownPrevious['promotional'] ?? null;
            if ($knownPrevious === null && $previous) {
                $intervening = $db->prepare('SELECT 1 FROM price_history ph JOIN stock_keeping_unit s ON s.sku_id = ph.sku_id WHERE s.product_id = ? AND ph.effective_date >= ? AND ph.effective_date <= NOW() LIMIT 1');
                $intervening->execute([$productId, $previous['observed_at']]);
                if (!$intervening->fetchColumn()) {
                    $previousPrice = (float) $previous['price'];
                    $previousPromo = (bool) $previous['promotional'];
                }
            }
            $eventType = $cause === 'base_adjustment' ? 'effective_adjustment' : ($previousPromo === null ? 'observed' : (!$previousPromo && $promotional ? 'promotion_started' : ($previousPromo && !$promotional ? 'promotion_ended' : ($promotional ? 'promotion_updated' : 'effective_adjustment'))));
            $insert = $db->prepare('INSERT INTO effective_price_history (product_id, price, reason, promotional, observed_at, previous_price, base_price_snapshot, discount_percent_snapshot, event_type) VALUES (?, ?, ?, ?, NOW(), ?, ?, ?, ?)');
            $insert->execute([$productId, $price, $reason, (int)$promotional, $previousPrice, $snapshotMatches ? $current['base_price'] : null, $snapshotMatches ? $current['discount_percent'] : null, $eventType]);
        }
        if ($ownTransaction) $db->commit();
    } catch (Throwable $error) {
        if ($ownTransaction && $db->inTransaction()) $db->rollBack();
        throw $error;
    }
}

/** Read the effective price using the same non-stacking discount rule as the customer site. */
function current_effective_price(PDO $db, int $productId): array
{
    $stmt = $db->prepare('SELECT base_price FROM products WHERE product_id = ?');
    $stmt->execute([$productId]);
    $base = $stmt->fetchColumn();
    if ($base === false) throw new RuntimeException('Product not found');
    $event = $db->query('SELECT campaign_name, discount_percent FROM campaigns WHERE active = 1 AND start_date <= CURDATE() AND end_date >= CURDATE() ORDER BY discount_percent DESC, end_date ASC LIMIT 1')->fetch(PDO::FETCH_ASSOC);
    $clearance = $db->prepare('SELECT discount_percent, reason FROM product_clearance WHERE product_id = ? AND is_active = 1 AND start_date <= CURDATE() AND end_date >= CURDATE()');
    $clearance->execute([$productId]);
    $clearanceRow = $clearance->fetch(PDO::FETCH_ASSOC);
    $percent = $event ? (float)$event['discount_percent'] : 0.0;
    $name = $event ? (string)$event['campaign_name'] : 'Regular price';
    if ($clearanceRow && (float)$clearanceRow['discount_percent'] > $percent) {
        $percent = (float)$clearanceRow['discount_percent'];
        $name = trim((string)$clearanceRow['reason']) ?: 'Clearance';
    }
    return ['price' => round((float)$base * (1 - $percent / 100), 2), 'reason' => $name, 'promotional' => $percent > 0, 'base_price' => (float)$base, 'discount_percent' => $percent];
}
