<?php

declare(strict_types=1);

// One-time CLI migration. Run schema migration and take a full backup first.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
if (!in_array('--apply-spread', $argv, true)) {
    fwrite(STDERR, "Usage: php initialize_inventory.php --apply-spread\n");
    exit(1);
}
require __DIR__ . '/../web/includes/bootstrap.php';
$db = database_connection();
if (!$db) throw new RuntimeException('Database unavailable.');
if ($db->query('SELECT COUNT(*) FROM inventory_initializations WHERE initialization_id=1')->fetchColumn()) {
    throw new RuntimeException('Inventory was already initialized; refusing to reset stock twice.');
}
$dbProducts = $db->query('SELECT product_id, product_name, base_price FROM products ORDER BY product_id')->fetchAll();
$rows = $db->query('SELECT sku_id, product_id, size, color FROM stock_keeping_unit ORDER BY sku_id')->fetchAll();
$legacySales = $db->query('SELECT s.product_id, s.color, SUM(oi.quantity) AS sold FROM order_items oi JOIN stock_keeping_unit s ON s.sku_id=oi.sku_id GROUP BY s.product_id, s.color')->fetchAll();
$sales = [];
foreach ($legacySales as $row) $sales[(int) $row['product_id']][mb_strtolower($row['color'])] = (int) $row['sold'];
$stockRows = [];
foreach ($rows as $row) $stockRows[(int) $row['product_id']][] = $row;
$skuByCombination = [];
$affected = 0;
try {
    $db->beginTransaction();
    $db->exec("INSERT INTO inventory_initializations (initialization_id, initialized_at, allocation_method) VALUES (1, NOW(), 'spread historical sales by product and recorded colour')");
    $db->exec('INSERT IGNORE INTO legacy_order_items (order_item_id) SELECT order_item_id FROM order_items');
    $carts = $db->query('SELECT ci.*, s.product_id, s.color FROM cart_items ci JOIN stock_keeping_unit s ON s.sku_id=ci.sku_id FOR UPDATE')->fetchAll();
    $db->exec('UPDATE stock_keeping_unit SET stock_quantity=0');
    $details = $db->prepare('INSERT INTO product_details (product_id,style_name,display_type,audience,primary_colour,sizes_json,colours_json,image_path,is_active) VALUES (?,?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE style_name=VALUES(style_name),display_type=VALUES(display_type),audience=VALUES(audience),primary_colour=VALUES(primary_colour),sizes_json=VALUES(sizes_json),colours_json=VALUES(colours_json),is_active=VALUES(is_active)');
    $create = $db->prepare('INSERT INTO stock_keeping_unit (product_id,sku_code,size,color,current_price,stock_quantity,buffer_stock_level,min_velocity_threshold) VALUES (?,?,?,?,?,0,0,0)');
    $update = $db->prepare('UPDATE stock_keeping_unit SET stock_quantity=? WHERE sku_id=?');
    foreach ($dbProducts as $row) {
        $id = (int) $row['product_id'];
        if (!isset($products[$id])) throw new RuntimeException("Missing catalogue metadata for product $id");
        $p = $products[$id];
        $sizes = array_values(array_unique($p['sizes']));
        $visibleColours = array_column(available_colours_for_product($id), 'name');
        $details->execute([$id, $p['style'], $p['type'], product_audience($id), $p['colour'], json_encode($sizes, JSON_THROW_ON_ERROR), json_encode($visibleColours, JSON_THROW_ON_ERROR), null, $id === 30 ? 0 : 1]);
        // Keep recorded historical colours even if they are no longer offered.
        $colours = $visibleColours;
        foreach ($stockRows[$id] ?? [] as $old) {
            if (!in_array(mb_strtolower($old['color']), array_map('mb_strtolower', $colours), true)) $colours[] = $old['color'];
        }
        foreach ($colours as $colour) {
            $sold = $sales[$id][mb_strtolower($colour)] ?? 0;
            $each = intdiv($sold, count($sizes));
            $remainder = $sold % count($sizes);
            if ($each + ($remainder ? 1 : 0) > 30) throw new RuntimeException("Historical sales exceed starting stock for product $id, colour $colour");
            foreach ($sizes as $index => $size) {
                $key = $id . '|' . mb_strtolower($colour) . '|' . mb_strtolower($size);
                $existing = null;
                foreach ($stockRows[$id] ?? [] as $old) {
                    if (mb_strtolower($old['color']) === mb_strtolower($colour) && mb_strtolower($old['size']) === mb_strtolower($size)) {
                        $existing = (int) $old['sku_id'];
                        break;
                    }
                }
                if (!$existing) {
                    $code = 'WW' . $id . '-' . strtoupper(substr(hash('sha256', $key), 0, 16));
                    $create->execute([$id, $code, $size, $colour, $row['base_price']]);
                    $existing = (int) $db->lastInsertId();
                }
                $skuByCombination[$key] = $existing;
                $update->execute([30 - $each - ($index < $remainder ? 1 : 0), $existing]);
                $affected++;
            }
        }
    }
    if ($carts) {
        $db->exec('DELETE FROM cart_items');
        $insertCart = $db->prepare('INSERT INTO cart_items (user_id,sku_id,selected_size,quantity,created_at,updated_at) VALUES (?,?,?,?,?,?) ON DUPLICATE KEY UPDATE quantity=quantity+VALUES(quantity),updated_at=GREATEST(updated_at,VALUES(updated_at))');
        foreach ($carts as $cart) {
            $key = (int) $cart['product_id'] . '|' . mb_strtolower($cart['color']) . '|' . mb_strtolower($cart['selected_size']);
            if (!isset($skuByCombination[$key])) throw new RuntimeException('A cart variant has no matching SKU; migration cancelled.');
            $insertCart->execute([$cart['user_id'], $skuByCombination[$key], $cart['selected_size'], $cart['quantity'], $cart['created_at'], $cart['updated_at']]);
        }
    }
    $db->commit();
    echo "Initialized $affected product/colour/size combinations; historic orders retained.\n";
} catch (Throwable $error) {
    if ($db->inTransaction()) $db->rollBack();
    throw $error;
}
