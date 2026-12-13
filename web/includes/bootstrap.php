<?php
declare(strict_types=1);

session_start();
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/api_client.php';
require_once __DIR__ . '/inventory.php';

$products = [];
$baseCatalogPrices = [];

$_SESSION['wishlist'] ??= [];
$_SESSION['cart'] ??= [];
$_SESSION['orders'] ??= [];

function database_connection(): ?PDO
{
    static $connection = false;

    if ($connection instanceof PDO) {
        return $connection;
    }

    try {
        $settings = wearwise_config()['database'];
        $connection = new PDO(
            'mysql:host=' . $settings['host'] . ';dbname=' . $settings['name'] . ';charset=utf8mb4',
            $settings['user'],
            $settings['password'],
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            ]
        );
        return $connection;
    } catch (Throwable) {
        return null;
    }
}

function simulated_payment_cards(): array
{
    if (!user_is_signed_in() || !($db = database_connection())) return [];
    $statement = $db->prepare('SELECT card_id,cardholder_name,bank_name,last_four FROM simulated_payment_cards WHERE user_id=? ORDER BY card_id');
    $statement->execute([(int)$_SESSION['user_id']]);
    return $statement->fetchAll();
}

function active_campaign(): ?array
{
    static $loaded = false;
    static $campaign = null;

    if ($loaded) {
        return $campaign;
    }

    $loaded = true;
    $database = database_connection();
    if (!$database) {
        return null;
    }

    try {
        $statement = $database->query(
            'SELECT campaign_code, campaign_name, start_date, end_date, discount_percent, announcement
             FROM campaigns
             WHERE active = 1 AND start_date <= CURDATE() AND end_date >= CURDATE()
             ORDER BY discount_percent DESC, end_date ASC
             LIMIT 1'
        );
        $row = $statement->fetch();
        $campaign = $row ?: null;
    } catch (Throwable) {
        $campaign = null;
    }

    return $campaign;
}

function apply_current_campaign_prices(): void
{
    global $products, $baseCatalogPrices;

    $database = database_connection();
    if ($database) {
        try {
            $rows = $database->query('SELECT product_id, base_price FROM products')->fetchAll();
            foreach ($rows as $row) {
                $baseCatalogPrices[(int) $row['product_id']] = (float) $row['base_price'];
            }
        } catch (Throwable) {
        }
    }

    $campaign = active_campaign();
    $clearances = [];
    if ($database) {
        try {
            foreach ($database->query('SELECT product_id, discount_percent, end_date FROM product_clearance WHERE is_active = 1 AND start_date <= CURDATE() AND end_date >= CURDATE()')->fetchAll() as $row) {
                $clearances[(int) $row['product_id']] = $row;
            }
        } catch (Throwable) { /* Optional until migration is installed. */ }
    }

    foreach ($products as $productId => $product) {
        $basePrice = $baseCatalogPrices[$productId] ?? (float) $product['price'];
        $chosen = $campaign;
        $clearance = $clearances[$productId] ?? null;
        if ($clearance && (!$chosen || (float) $clearance['discount_percent'] > (float) $chosen['discount_percent'])) {
            $chosen = ['campaign_name' => 'Clearance', 'discount_percent' => $clearance['discount_percent'], 'end_date' => $clearance['end_date']];
        }
        $discountRate = $chosen ? ((float) $chosen['discount_percent'] / 100) : 0.0;
        $products[$productId]['base_price'] = $basePrice;
        $products[$productId]['old_price'] = $basePrice;
        $products[$productId]['price'] = $chosen ? round($basePrice * (1 - $discountRate), 2) : $basePrice;
        $products[$productId]['on_sale'] = $chosen !== null;
        $products[$productId]['campaign'] = $chosen;
    }
}

function user_from_database_row(array $row): array
{
    $styles = json_decode((string) ($row['styles_json'] ?? '[]'), true);
    $colours = json_decode((string) ($row['colours_json'] ?? '[]'), true);

    return [
        'id' => (int) $row['user_id'],
        'name' => (string) $row['full_name'],
        'first_name' => (string) ($row['first_name'] ?? ''),
        'email' => (string) $row['email'],
        'joined_on' => (string) $row['joined_on'],
        'birthday_mmdd' => (string) $row['birthday_mmdd'],
        'phone' => (string) ($row['phone'] ?? ''),
        'address' => (string) ($row['address'] ?? ''),
        'styles' => is_array($styles) ? $styles : [],
        'fit' => (string) ($row['fit'] ?? 'Regular'),
        'colours' => is_array($colours) ? $colours : [],
        'preferred_categories' => json_decode((string) ($row['preferred_categories_json'] ?? '[]'), true) ?: [],
        'preferred_audiences' => json_decode((string) ($row['preferred_audiences_json'] ?? '[]'), true) ?: [],
        'budget_max' => $row['budget_max'] !== null ? (float) $row['budget_max'] : 250.0,
    ];
}

function find_user_record_by_email(string $email): ?array
{
    $database = database_connection();
    if (!$database) {
        return null;
    }

    $statement = $database->prepare('SELECT * FROM users WHERE email = :email LIMIT 1');
    $statement->execute(['email' => strtolower(trim($email))]);
    $row = $statement->fetch();

    return $row ?: null;
}

function find_user_by_id(int $userId): ?array
{
    $database = database_connection();
    if (!$database) {
        return null;
    }

    $statement = $database->prepare('SELECT * FROM users WHERE user_id = :user_id LIMIT 1');
    $statement->execute(['user_id' => $userId]);
    $row = $statement->fetch();

    return $row ? user_from_database_row($row) : null;
}

function create_database_user(array $user, string $password): ?array
{
    $database = database_connection();
    if (!$database || find_user_record_by_email($user['email'])) {
        return null;
    }

    $statement = $database->prepare(
        'INSERT INTO users (full_name, first_name, email, password_hash, joined_on, birthday_mmdd, phone, address, styles_json, fit, colours_json)
         VALUES (:full_name, :first_name, :email, :password_hash, :joined_on, :birthday_mmdd, :phone, :address, :styles_json, :fit, :colours_json)'
    );
    $statement->execute([
        'full_name' => $user['name'],
        'first_name' => $user['first_name'] ?? '',
        'email' => strtolower(trim($user['email'])),
        'password_hash' => password_hash($password, PASSWORD_DEFAULT),
        'joined_on' => $user['joined_on'],
        'birthday_mmdd' => $user['birthday_mmdd'],
        'phone' => $user['phone'] ?? '',
        'address' => $user['address'] ?? '',
        'styles_json' => json_encode($user['styles'] ?? []),
        'fit' => $user['fit'] ?? 'Regular',
        'colours_json' => json_encode($user['colours'] ?? []),
    ]);

    return find_user_by_id((int) $database->lastInsertId());
}

function authenticate_user(string $email, string $password): ?array
{
    $record = find_user_record_by_email($email);

    if (!$record || !password_verify($password, (string) ($record['password_hash'] ?? ''))) {
        return null;
    }

    return user_from_database_row($record);
}

function refresh_session_user(): void
{
    if (!isset($_SESSION['user_id'])) {
        unset($_SESSION['user']);
        return;
    }

    $user = find_user_by_id((int) $_SESSION['user_id']);
    if (!$user) {
        unset($_SESSION['user_id'], $_SESSION['user']);
        return;
    }

    $_SESSION['user'] = $user;
}

function user_is_signed_in(): bool
{
    return isset($_SESSION['user_id'], $_SESSION['user']);
}

function require_signed_in(): void
{
    if (!user_is_signed_in()) {
        header('Location: login.php');
        exit;
    }
}

function h(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

function money(float $value): string
{
    return 'RM ' . number_format($value, 2);
}

function product_by_id(int $id): ?array
{
    global $products;

    return $products[$id] ?? null;
}

function product_audience(int $id): string
{
    global $products;
    if (!empty($products[$id]['audience'])) return $products[$id]['audience'];
    if (in_array($id, [3, 4, 5, 7, 9, 11, 13, 17, 20, 24, 25, 27, 32, 33, 34, 36, 37, 39, 42, 44], true)) {
        return 'Women';
    }

    return 'Men';
}

function persist_user_to_database(array &$user): bool
{
    $database = database_connection();
    if (!$database || empty($user['id'])) {
        return false;
    }

    try {
        $statement = $database->prepare(
            'UPDATE users
             SET full_name = :full_name,
                 first_name = :first_name,
                 email = :email,
                 joined_on = :joined_on,
                 birthday_mmdd = :birthday_mmdd,
                 phone = :phone,
                 address = :address,
                 styles_json = :styles_json,
                 fit = :fit,
                 colours_json = :colours_json,
                 preferred_categories_json = :preferred_categories_json,
                 preferred_audiences_json = :preferred_audiences_json,
                 budget_max = :budget_max
             WHERE user_id = :user_id'
        );
        $statement->execute([
            'user_id' => $user['id'],
            'full_name' => $user['name'],
            'first_name' => $user['first_name'] ?? '',
            'email' => strtolower(trim($user['email'])),
            'joined_on' => $user['joined_on'],
            'birthday_mmdd' => $user['birthday_mmdd'],
            'phone' => $user['phone'] ?? '',
            'address' => $user['address'] ?? '',
            'styles_json' => json_encode($user['styles'] ?? []),
            'fit' => $user['fit'] ?? 'Regular',
            'colours_json' => json_encode($user['colours'] ?? []),
            'preferred_categories_json' => json_encode($user['preferred_categories'] ?? []),
            'preferred_audiences_json' => json_encode($user['preferred_audiences'] ?? []),
            'budget_max' => $user['budget_max'] ?? 250.0,
        ]);
        refresh_session_user();
        refresh_user_collections();
        return true;
    } catch (Throwable) {
        return false;
    }
}

function refresh_user_collections(): void
{
    if (!user_is_signed_in() || !($database = database_connection())) {
        return;
    }

    $userId = (int) $_SESSION['user']['id'];
    $wish = $database->prepare('SELECT product_id FROM wishlist_items WHERE user_id = :user_id ORDER BY created_at DESC');
    $wish->execute(['user_id' => $userId]);
    $_SESSION['wishlist'] = array_map('intval', array_column($wish->fetchAll(), 'product_id'));

    $cart = $database->prepare(
        'SELECT ci.cart_item_id, ci.sku_id, ci.selected_size, ci.quantity, sku.product_id, sku.color
         FROM cart_items ci INNER JOIN stock_keeping_unit sku ON sku.sku_id = ci.sku_id
         WHERE ci.user_id = :user_id ORDER BY ci.updated_at DESC'
    );
    $cart->execute(['user_id' => $userId]);
    $_SESSION['cart'] = [];
    foreach ($cart->fetchAll() as $line) {
        $_SESSION['cart'][(string) $line['cart_item_id']] = [
            'id' => (int) $line['product_id'], 'sku_id' => (int) $line['sku_id'],
            'size' => $line['selected_size'], 'colour' => $line['color'], 'quantity' => (int) $line['quantity'],
        ];
    }

    $hasLegacyTable = (bool) $database->query("SHOW TABLES LIKE 'legacy_order_items'")->fetchColumn();
    $sizeExpression = $hasLegacyTable ? "CASE WHEN legacy.order_item_id IS NOT NULL THEN 'Not recorded' ELSE sku.size END" : 'sku.size';
    $legacyJoin = $hasLegacyTable ? 'LEFT JOIN legacy_order_items legacy ON legacy.order_item_id = oi.order_item_id' : '';
    $orders = $database->prepare(
        'SELECT o.order_id, o.order_number, o.order_date, o.total_amount, o.order_status, o.delivery_method, o.delivery_fee, o.shipping_address_json, o.payment_method, o.delivered_at,
                oi.order_item_id, oi.sku_id, oi.quantity, oi.unit_price, oi.subtotal,
                sku.product_id, ' . $sizeExpression . ' AS size, sku.color
         FROM orders o
         LEFT JOIN order_items oi ON oi.order_id = o.order_id
         LEFT JOIN stock_keeping_unit sku ON sku.sku_id = oi.sku_id
         ' . $legacyJoin . '
         WHERE o.user_id = :user_id ORDER BY o.order_date DESC, o.order_id DESC'
    );
    $orders->execute(['user_id' => $userId]);
    $_SESSION['orders'] = [];
    foreach ($orders->fetchAll() as $row) {
        $orderId = (int) $row['order_id'];
        if (!isset($_SESSION['orders'][$orderId])) {
            $_SESSION['orders'][$orderId] = [
                'id' => $orderId, 'number' => $row['order_number'],
                'date' => date('d M Y', strtotime($row['order_date'])),
                'status' => $row['order_status'], 'total' => (float) $row['total_amount'],
                'delivery_method' => $row['delivery_method'], 'delivery_fee' => $row['delivery_fee'] === null ? null : (float) $row['delivery_fee'],
                'payment_method' => $row['payment_method'],
                'delivered_at' => $row['delivered_at'],
                'shipping_address' => json_decode((string) ($row['shipping_address_json'] ?? ''), true), 'items' => [],
            ];
        }
        if ($row['order_item_id'] !== null) {
            $_SESSION['orders'][$orderId]['items'][] = [
                'order_item_id' => (int) $row['order_item_id'], 'id' => (int) $row['product_id'],
                'sku_id' => (int) $row['sku_id'], 'size' => $row['size'], 'colour' => $row['color'],
                'quantity' => (int) $row['quantity'], 'qty' => (int) $row['quantity'],
                'price' => (float) $row['unit_price'], 'subtotal' => (float) $row['subtotal'],
            ];
        }
    }
    $_SESSION['orders'] = array_values($_SESSION['orders']);
}

function wishlist_has(int $id): bool { return in_array($id, $_SESSION['wishlist'] ?? [], true); }
function cart_count(): int { return array_sum(array_column($_SESSION['cart'] ?? [], 'quantity')); }

function cart_lines(): array
{
    $lines = [];
    foreach ($_SESSION['cart'] ?? [] as $key => $line) {
        $product = product_by_id((int) $line['id']);
        if ($product) {
            $lines[$key] = $line + ['key' => $key, 'product' => $product, 'unit_price' => (float) $product['price']];
        }
    }
    return $lines;
}

function cart_subtotal(): float
{
    $total = 0.0;
    foreach (cart_lines() as $line) {
        $total += $line['unit_price'] * $line['quantity'];
    }
    return $total;
}

function cart_tax(): float
{
    return round(cart_subtotal() * 0.06, 2);
}

function malaysia_states(): array
{
    return ['Johor', 'Kedah', 'Kelantan', 'Melaka', 'Negeri Sembilan', 'Pahang', 'Penang', 'Perak', 'Perlis', 'Sabah', 'Sarawak', 'Selangor', 'Terengganu', 'Kuala Lumpur', 'Labuan', 'Putrajaya'];
}

function user_addresses(): array
{
    $db = database_connection();
    if (!$db || !user_is_signed_in()) return [];
    $stmt = $db->prepare('SELECT * FROM user_addresses WHERE user_id = ? ORDER BY is_default DESC, address_id DESC');
    $stmt->execute([$_SESSION['user_id']]);
    return $stmt->fetchAll();
}

function delivery_fee(string $method = 'standard'): float
{
    if ($method === 'express') return 18.00;
    return cart_subtotal() > 250 ? 0.00 : 5.00;
}

function cart_total(string $method = 'standard'): float
{
    return cart_subtotal() + cart_tax() + delivery_fee($method);
}

function order_by_number(string $number): ?array
{
    foreach ($_SESSION['orders'] as $order) {
        if ($order['number'] === $number) {
            return $order;
        }
    }

    return null;
}

function price_history_for_product(int $productId, float $fallbackPrice): array
{
    static $historyCache = [];
    if (isset($historyCache[$productId])) {
        return $historyCache[$productId];
    }

    try {
        $pdo = database_connection();
        if (!$pdo) {
            throw new RuntimeException('The WearWise database is unavailable.');
        }
        $statement = $pdo->prepare(
            'SELECT DATE_FORMAT(ph.effective_date, "%d %b %Y, %H:%i:%s") AS label, ph.effective_date AS sort_time, ph.old_price, ph.new_price AS price, ph.change_reason AS reason
             FROM price_history ph
             INNER JOIN stock_keeping_unit sku ON sku.sku_id = ph.sku_id
             WHERE sku.sku_id = (
                 SELECT MIN(primary_sku.sku_id)
                 FROM stock_keeping_unit primary_sku
                 WHERE primary_sku.product_id = :product_id
             )
             ORDER BY ph.effective_date ASC, ph.price_history_id ASC'
        );
        $statement->execute(['product_id' => $productId]);
        $rows = $statement->fetchAll();
        $history = array_map(
            fn(array $row): array => ['label' => $row['label'], 'price' => (float) $row['price'], 'reason' => $row['reason'] ?: 'Price update', 'sort_time' => $row['sort_time']],
            $rows
        );
        $observed = $pdo->prepare('SELECT DATE_FORMAT(observed_at, "%d %b %Y, %H:%i:%s") AS label, observed_at AS sort_time, price, reason FROM effective_price_history WHERE product_id = ? ORDER BY observed_at, id');
        $observed->execute([$productId]);
        foreach ($observed->fetchAll() as $row) {
            $history[] = ['label' => $row['label'], 'price' => (float)$row['price'], 'reason' => $row['reason'] . ' · price observed', 'sort_time' => $row['sort_time']];
        }
        usort($history, fn($a, $b) => strcmp($a['sort_time'], $b['sort_time']));
        if ($history) return $historyCache[$productId] = $history;
    } catch (Throwable) {
    }

    return $historyCache[$productId] = [
        ['label' => 'Current price', 'price' => $fallbackPrice, 'reason' => 'No recorded price changes available'],
    ];
}

function available_colours_for_product(int $productId): array
{
    $palette = [
        'Oat beige' => '#dac5a0', 'Ink black' => '#222222', 'Cream' => '#ede0cc', 'Camel' => '#a87645',
        'White' => '#f8f7f3', 'Sand' => '#c9b28c', 'Silver' => '#b9bdc1',
        'Charcoal' => '#555856', 'Champagne' => '#d5bd8a', 'Indigo' => '#334d76',
        'Dusty blue' => '#8097a7', 'Forest green' => '#315845', 'Navy' => '#283b59',
        'Heather grey' => '#999b9b', 'Olive' => '#78825b', 'Burgundy' => '#783c4a',
        'Slate blue' => '#6c8194', 'Cocoa brown' => '#785c50', 'Muted teal' => '#527d7c',
    ];
    if ($db = database_connection()) {
        try {
            foreach ($db->query("SELECT name, colour_hex FROM preference_options WHERE option_type='colour'")->fetchAll() as $option) {
                if (preg_match('/^#[0-9a-fA-F]{6}$/', (string)$option['colour_hex'])) $palette[$option['name']] = $option['colour_hex'];
            }
        } catch (Throwable $error) { error_log('Colour options: ' . $error->getMessage()); }
    }
    $product = product_by_id($productId);
    if (!$product) return [];
    if (!empty($product['colours'])) {
        return array_map(fn(string $name): array => ['name' => $name, 'hex' => $palette[$name] ?? '#88847e'], $product['colours']);
    }
    $main = $product['colour'];
    $matchingAlternates = [
        1 => ['Ink black'], 2 => ['Cream'], 3 => ['Ink black'],
        4 => ['Ink black'], 5 => ['Ink black'], 6 => ['Cream', 'Ink black'], 7 => ['Ink black'],
        9 => ['Cream'], 10 => ['Cream'], 11 => ['Cream', 'Ink black'], 12 => ['Ink black'],
        13 => ['Ink black'], 14 => ['Ink black', 'Cream'], 15 => ['Ink black', 'Cream'],
        16 => ['Ink black', 'Cream'], 17 => ['Cream'], 18 => ['Ink black', 'Cream'],
        19 => ['Ink black', 'Cream'], 20 => ['Ink black'], 21 => ['Ink black', 'Cream'],
        22 => ['Ink black', 'Cream'], 23 => ['Cream'], 25 => ['Ink black', 'Cream'],
        26 => ['Ink black', 'Cream'], 27 => ['Ink black', 'Cream'], 29 => ['Cream'],
        31 => ['Ink black', 'Cream'], 32 => ['Ink black'],
        33 => ['Ink black', 'Cream'], 34 => ['Ink black', 'Cream'],
        35 => ['Ink black', 'Cream'], 36 => ['Ink black', 'Cream'],
        37 => ['Ink black', 'Cream'], 38 => ['Ink black', 'Cream'], 39 => ['Ink black', 'Cream'],
        40 => ['Ink black', 'Cream'], 41 => ['Ink black', 'Cream'], 42 => ['Ink black', 'Cream'],
        43 => ['Ink black', 'Cream'], 44 => ['Ink black', 'Cream'], 45 => ['Ink black', 'Cream'],
    ];
    $names = array_unique(array_merge([$main], $matchingAlternates[$productId] ?? []));
    return array_map(fn(string $name): array => ['name' => $name, 'hex' => $palette[$name] ?? '#88847e'], $names);
}

function sku_for_selection(int $productId, string $colour, string $size): ?array
{
    if (!in_array($colour, array_column(available_colours_for_product($productId), 'name'), true)) return null;
    $product = product_by_id($productId);
    if (!$product || !in_array($size, $product['sizes'], true)) return null;
    $database = database_connection();
    if (!$database) return null;
    $statement = $database->prepare('SELECT * FROM stock_keeping_unit WHERE product_id = :product_id AND color = :colour AND size = :size ORDER BY sku_id LIMIT 1');
    $statement->execute(['product_id' => $productId, 'colour' => $colour, 'size' => $size]);
    $sku = $statement->fetch();
    if ($sku) return $sku;
    return null;
}

function rating_summary_for_product(int $productId): array
{
    $database = database_connection();
    if (!$database) return ['average' => 0.0, 'count' => 0];
    $statement = $database->prepare('SELECT COALESCE(AVG(rating), 0) AS average, COUNT(*) AS count FROM product_ratings WHERE product_id = :product_id');
    $statement->execute(['product_id' => $productId]);
    $row = $statement->fetch() ?: [];
    return ['average' => (float) ($row['average'] ?? 0), 'count' => (int) ($row['count'] ?? 0)];
}

function user_rating_for_order_item(int $orderItemId): int
{
    $database = database_connection();
    if (!user_is_signed_in() || !$database) return 0;
    $statement = $database->prepare('SELECT rating FROM product_ratings WHERE user_id = :user_id AND order_item_id = :order_item_id');
    $statement->execute(['user_id' => $_SESSION['user']['id'], 'order_item_id' => $orderItemId]);
    return (int) ($statement->fetchColumn() ?: 0);
}

function personalise_catalog(): void
{
    global $products;
    if (!user_is_signed_in()) return;
    $user = $_SESSION['user'];
    foreach ($products as $id => $product) {
        $score = 60;
        if (in_array($product['style'], $user['styles'] ?? [], true)) $score += 25;
        if (in_array($product['colour'], $user['colours'] ?? [], true)) $score += 10;
        $products[$id]['match'] = min(99, $score);
    }
}

require_once __DIR__ . '/catalog_repository.php';
load_catalog_details();
refresh_session_user();
apply_current_campaign_prices();
refresh_user_collections();
personalise_catalog();
