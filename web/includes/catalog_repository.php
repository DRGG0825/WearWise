<?php
declare(strict_types=1);

function load_catalog_details(): void
{
    global $products, $baseCatalogPrices;
    $database = database_connection();
    if (!$database) return;
    try {
        $rows = $database->query('SELECT p.product_id, p.product_name, p.description, p.base_price, c.category_name, d.style_name, d.display_type, d.audience, d.primary_colour, d.sizes_json, d.colours_json, d.image_path, d.is_active FROM products p JOIN categories c ON c.category_id = p.category_id JOIN product_details d ON d.product_id = p.product_id ORDER BY p.product_id')->fetchAll();
        foreach ($rows as $row) {
            $id = (int) $row['product_id'];
            $sizes = json_decode($row['sizes_json'], true);
            $colours = json_decode($row['colours_json'], true);
            if (!is_array($sizes) || !$sizes || !is_array($colours) || !$colours) continue;
            $products[$id] = array_merge($products[$id] ?? ['match' => 60], [
                'id' => $id, 'name' => $row['product_name'], 'description' => $row['description'] ?? '',
                'price' => (float) $row['base_price'], 'category' => $row['category_name'],
                'style' => $row['style_name'], 'type' => $row['display_type'], 'audience' => $row['audience'],
                'colour' => in_array($row['primary_colour'], $colours, true) ? $row['primary_colour'] : $colours[0],
                'image_colour' => $row['primary_colour'], 'sizes' => $sizes, 'colours' => $colours,
                'image_path' => $row['image_path'], 'active' => (bool) $row['is_active'],
            ]);
            $baseCatalogPrices[$id] = (float) $row['base_price'];
        }
    } catch (Throwable $error) {
        error_log('WearWise catalogue metadata unavailable: ' . $error->getMessage());
    }
}

function product_is_active(array $product): bool
{
    return (int) $product['id'] !== 30 && ($product['active'] ?? true);
}
