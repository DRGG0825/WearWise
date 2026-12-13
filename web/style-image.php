<?php
declare(strict_types=1);
require __DIR__ . '/includes/config.php';
$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if (!$id) { http_response_code(404); exit; }
try {
    $c = wearwise_config()['database'];
    $db = new PDO('mysql:host='.$c['host'].';dbname='.$c['name'].';charset=utf8mb4', $c['user'], $c['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $q = $db->prepare("SELECT image_data, image_mime FROM preference_options WHERE id=? AND option_type='style'");
    $q->execute([$id]); $row = $q->fetch(PDO::FETCH_ASSOC);
    if (!$row || !$row['image_data'] || !in_array($row['image_mime'], ['image/jpeg','image/png','image/webp'], true)) { http_response_code(404); exit; }
    header('Content-Type: '.$row['image_mime']);
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, max-age=3600');
    echo $row['image_data'];
} catch (Throwable $error) { http_response_code(500); }
