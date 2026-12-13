<?php
declare(strict_types=1);
require __DIR__ . '/includes/config.php';
$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if (!$id) { http_response_code(404); exit; }
try {
    $c = wearwise_config()['database'];
    $db = new PDO('mysql:host='.$c['host'].';dbname='.$c['name'].';charset=utf8mb4', $c['user'], $c['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $q = $db->prepare('SELECT mime_type,byte_length FROM product_images WHERE product_id=?');
    $q->execute([$id]); $row = $q->fetch(PDO::FETCH_ASSOC);
    if (!$row || !in_array($row['mime_type'], ['image/jpeg','image/png','image/webp'], true)) { http_response_code(404); exit; }
    $q = $db->prepare('SELECT chunk_data FROM product_image_chunks WHERE product_id=? ORDER BY chunk_index');
    $q->execute([$id]);
    header('Content-Type: '.$row['mime_type']);
    header('Content-Length: '.(int)$row['byte_length']);
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, max-age=3600');
    while ($chunk = $q->fetchColumn()) echo $chunk;
} catch (Throwable $error) { error_log('Product image: '.$error->getMessage()); http_response_code(500); }
