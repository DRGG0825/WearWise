<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/order_status.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function respond(int $status, array $body): never
{
    http_response_code($status);
    echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

$token = (string) getenv('WEARWISE_ADMIN_API_TOKEN');
$header = (string) ($_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '');
if (strlen($token) < 32) {
    respond(503, ['error' => 'Admin API is not configured.']);
}
if (!preg_match('/^Bearer\s+(.+)$/i', $header, $matches) || !hash_equals($token, $matches[1])) {
    respond(401, ['error' => 'Unauthorized.']);
}

try {
    $config = wearwise_config()['database'];
    $db = new PDO(
        'mysql:host=' . $config['host'] . ';dbname=' . $config['name'] . ';charset=utf8mb4',
        $config['user'],
        $config['password'],
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false]
    );
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    $resource = (string) ($_GET['resource'] ?? '');
    if ($method === 'GET' && $resource === 'products') {
        $rows = $db->query('SELECT p.product_id, p.product_name, p.description, p.base_price, p.category_id, c.category_name FROM products p JOIN categories c ON c.category_id = p.category_id ORDER BY p.product_id')->fetchAll();
        respond(200, ['products' => $rows]);
    }
    if ($method === 'GET' && $resource === 'stock') {
        $rows = $db->query('SELECT sku_id, product_id, sku_code, size, color, stock_quantity, current_price FROM stock_keeping_unit ORDER BY product_id, sku_id')->fetchAll();
        respond(200, ['stock' => $rows]);
    }
    if ($method === 'GET' && $resource === 'orders') {
        $rows = $db->query('SELECT order_id, order_number, user_id, order_date, total_amount, order_status, delivery_method, delivery_fee, delivered_at FROM orders ORDER BY order_date DESC, order_id DESC LIMIT 200')->fetchAll();
        respond(200, ['orders' => $rows]);
    }
    if ($method === 'PATCH' && in_array($resource, ['stock', 'order_status'], true)) {
        $body = json_decode(file_get_contents('php://input'), true);
        if (!is_array($body) || filter_var($body['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false) {
            respond(422, ['error' => 'A valid id is required.']);
        }
        $id = (int) $body['id'];
        if ($resource === 'stock') {
            $quantity = filter_var($body['quantity'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 1000000]]);
            if ($quantity === false) respond(422, ['error' => 'Quantity must be a non-negative integer.']);
            $stmt = $db->prepare('UPDATE stock_keeping_unit SET stock_quantity = ? WHERE sku_id = ?');
            $lookup = $db->prepare('SELECT sku_id FROM stock_keeping_unit WHERE sku_id = ?');
            $value = $quantity;
        } else {
            $value = $body['status'] ?? null;
            if (!in_array($value, ['Processing', 'Packed', 'On its way', 'Delivered'], true)) respond(422, ['error' => 'Invalid order status.']);
            $result = update_order_status_forward($db, $id, $value);
            if ($result === 'not_found') respond(404, ['error' => 'Record not found.']);
            if ($result === 'backward') respond(409, ['error' => 'Order status cannot move backwards.']);
            if ($result === 'invalid') respond(422, ['error' => 'Invalid order status.']);
            respond(200, ['success' => true]);
        }
        $lookup->execute([$id]);
        if (!$lookup->fetchColumn()) respond(404, ['error' => 'Record not found.']);
        $stmt->execute([$value, $id]);
        respond(200, ['success' => true]);
    }
    respond(404, ['error' => 'Endpoint not found.']);
} catch (Throwable $error) {
    error_log('WearWise admin API: ' . $error->getMessage());
    respond(500, ['error' => 'The request could not be completed.']);
}
