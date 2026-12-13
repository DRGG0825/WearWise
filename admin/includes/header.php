<?php
$navigation = [
    'dashboard' => ['dashboard.php', 'Dashboard'],
    'products' => ['products.php', 'Products & stock'],
    'preferences' => ['preference_options.php', 'Styles & colours'],
    'orders' => ['orders.php', 'Orders'],
    'customers' => ['customers.php', 'Customers'],
    'heatmap' => ['heatmap.php', 'Inventory heatmap'],
    'price_pulse' => ['price_pulse.php', 'Price pulse'],
    'clearance' => ['clearance.php', 'Campaigns'],
];
?>
<!doctype html>
<html lang="en">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title><?= esc($pageTitle ?? 'Admin') ?> · WearWise</title>
    <link rel="stylesheet" href="style.css">
    <script defer src="admin-search.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
</head>

<body>
    <aside class="sidebar">
        <div class="sidebar-brand"><span class="brand-text">Wear<em>Wise</em></span><span class="brand-badge">Admin</span></div>
        <div class="sidebar-section-label">Management</div>
        <nav class="sidebar-nav">
            <?php foreach ($navigation as $key => [$url, $label]): ?>
                <a class="nav-item <?= ($activePage ?? '') === $key ? 'active' : '' ?>" href="<?= esc($url) ?>"><?= esc($label) ?></a>
            <?php endforeach; ?>
        </nav>
    </aside>
    <main class="main-content">
        <header class="topbar">
            <div class="topbar-left">
                <div class="page-title"><?= esc($pageTitle ?? 'Admin') ?></div>
            </div>
        </header>
        <div style="padding:24px;">
            <?php if ($flash = getFlash()): ?><div class="card" style="margin-bottom:16px"><?= esc($flash) ?></div><?php endif; ?>