<?php
// ============================================================
// WearWise Admin: local XAMPP MySQL connection.
// ============================================================

$sessionDir = __DIR__ . '/sessions';
if (!is_dir($sessionDir)) {
    @mkdir($sessionDir, 0777, true);
}
if (is_dir($sessionDir) && is_writable($sessionDir)) {
    session_save_path($sessionDir);
}
if (session_status() === PHP_SESSION_NONE) {
    @session_start();
}

// Until a real admin login is implemented, do not expose the dashboard to the LAN.
if (PHP_SAPI !== 'cli' && !in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true)) {
    http_response_code(403);
    exit('The admin dashboard is restricted to this computer.');
}
$settings = require __DIR__ . '/config.php';
$pdo = new PDO(
    'mysql:host=' . $settings['host'] . ';dbname=' . $settings['name'] . ';charset=utf8mb4',
    $settings['user'],
    $settings['password'],
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
);
$_SESSION['admin_csrf'] ??= bin2hex(random_bytes(32));
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST'
    && !hash_equals($_SESSION['admin_csrf'], (string) ($_POST['csrf'] ?? ''))) {
    http_response_code(403);
    exit('Invalid form token.');
}

// Helper functions
function esc($str) {
    return htmlspecialchars((string)$str, ENT_QUOTES, 'UTF-8');
}

function fmtRM($val) {
    return 'RM ' . number_format((float)$val, 2);
}

function fmtCompact($val) {
    $n = (float)$val;
    if ($n >= 1000000) return 'RM ' . number_format($n / 1000000, 1) . 'M';
    if ($n >= 1000)    return 'RM ' . number_format($n / 1000, 1) . 'K';
    return 'RM ' . number_format($n, 0);
}

function timeAgo($datetime) {
    $ts = strtotime((string)$datetime);
    if (!$ts) return '';
    $diff = time() - $ts;
    if ($diff < 60)    return max(0, $diff) . " sec ago";
    if ($diff < 3600)  return floor($diff / 60) . " min ago";
    if ($diff < 86400) return floor($diff / 3600) . " hr ago";
    $days = floor($diff / 86400);
    return $days . ($days == 1 ? " day ago" : " days ago");
}

// Flash toast helpers
function setFlash($msg) {
    $_SESSION['ww_flash'] = $msg;
}

function getFlash() {
    if (!empty($_SESSION['ww_flash'])) {
        $m = $_SESSION['ww_flash'];
        unset($_SESSION['ww_flash']);
        return $m;
    }
    return '';
}
