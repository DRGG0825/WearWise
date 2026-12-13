<?php
require_once __DIR__ . '/db.php';

$activePage = 'heatmap';
$pageTitle  = 'Inventory Heatmap';
$breadcrumb = 'Admin → Inventory Heatmap';

$products = $pdo->query("SELECT product_id, product_name FROM Products ORDER BY product_id")->fetchAll(PDO::FETCH_ASSOC);
$prodId   = isset($_GET['product_id']) ? (int)$_GET['product_id'] : (!empty($products) ? (int)$products[0]['product_id'] : 0);
$metric   = isset($_GET['metric']) && $_GET['metric'] === 'stock_remaining' ? 'stock_remaining' : 'units_sold';
$showRetired = ($_GET['show_retired'] ?? '') === '1';
$saleCondition = $showRetired ? '1=1' : 'JSON_CONTAINS(d.colours_json, JSON_QUOTE(s.color)) = 1';

$variants = $pdo->prepare("SELECT DISTINCT s.size, s.color FROM stock_keeping_unit s JOIN product_details d ON d.product_id=s.product_id WHERE s.product_id = ? AND $saleCondition ORDER BY s.size, s.color");
$variants->execute([$prodId]);
$variantRows = $variants->fetchAll();
$sizes = array_values(array_unique(array_column($variantRows, 'size'))) ?: ['—'];
$names = array_values(array_unique(array_column($variantRows, 'color'))) ?: ['—'];
$colors = array_map(fn($name) => ['name' => $name, 'hex' => '#d8c9b5', 'border' => true], $names);
$colorNames = array_column($colors, 'name');

$matrix = array_fill(0, count($sizes), array_fill(0, count($colorNames), 0));
$where  = $prodId > 0 ? "AND s.product_id = $prodId" : "";

if ($metric === 'stock_remaining') {
    $rows = $pdo->query("
        SELECT s.size, s.color, COALESCE(SUM(s.stock_quantity), 0) AS val
        FROM Stock_Keeping_Unit s
        JOIN product_details d ON d.product_id=s.product_id
        WHERE $saleCondition $where
        GROUP BY s.size, s.color
    ")->fetchAll(PDO::FETCH_ASSOC);
} else {
    $hasLegacyTable = (bool) $pdo->query("SHOW TABLES LIKE 'legacy_order_items'")->fetchColumn();
    $legacyJoin = $hasLegacyTable ? 'LEFT JOIN legacy_order_items legacy ON legacy.order_item_id = oi.order_item_id' : '';
    $legacyCondition = $hasLegacyTable ? 'legacy.order_item_id IS NULL' : '1=1';
    $rows = $pdo->query("
        SELECT s.size, s.color, COALESCE(SUM(oi.quantity), 0) AS val
        FROM Order_Items oi
        JOIN Stock_Keeping_Unit s ON s.sku_id = oi.sku_id
        JOIN product_details d ON d.product_id=s.product_id
        $legacyJoin
        WHERE $legacyCondition AND $saleCondition $where
        GROUP BY s.size, s.color
    ")->fetchAll(PDO::FETCH_ASSOC);
}

$maxVal = 0;
$hotVal = -1; $coldVal = PHP_INT_MAX;
$hotLabel = '—'; $coldLabel = '—';
$colorTotals = array_fill(0, count($colorNames), 0);
$sizeTotals  = array_fill(0, count($sizes), 0);

foreach ($rows as $r) {
    $si = array_search($r['size'], $sizes);
    $ci = array_search($r['color'], $colorNames);
    if ($si !== false && $ci !== false) {
        $matrix[$si][$ci] = (int)$r['val'];
    }
}

foreach ($sizes as $si => $sz) {
    foreach ($colorNames as $ci => $col) {
        $v = $matrix[$si][$ci];
        if ($v > $maxVal) $maxVal = $v;
        if ($v > $hotVal)  { $hotVal  = $v; $hotLabel  = "$col × $sz — $v"; }
        if ($v < $coldVal) { $coldVal = $v; $coldLabel = "$col × $sz — $v"; }
        $colorTotals[$ci] += $v;
        $sizeTotals[$si]  += $v;
    }
}
$maxColorTotal = max(1, max($colorTotals));
$maxSizeTotal  = max(1, max($sizeTotals));

include __DIR__ . '/includes/header.php';
?>

<div class="view-intro">
  <div class="view-intro-text">
    <span class="section-label">4.7.3 · Size-Color Inventory Heatmap</span>
    <p>Visual matrix where colour intensity reflects sales volume or remaining stock across each size–colour variant. Old orders without reliable size records are excluded from size sales.</p>
  </div>
  <form method="GET" action="heatmap.php" class="view-controls">
    <input class="select-control" type="search" placeholder="Search products" aria-label="Search products" data-filter-select="heatmap-product-select">
    <select class="select-control" id="heatmap-product-select" name="product_id" onchange="this.form.submit()">
      <?php foreach ($products as $pr): ?>
        <option value="<?= (int)$pr['product_id'] ?>" <?= (int)$pr['product_id'] === $prodId ? 'selected' : '' ?>>
          <?= esc($pr['product_name']) ?>
        </option>
      <?php endforeach; ?>
    </select>
    <select class="select-control" name="metric" onchange="this.form.submit()">
      <option value="units_sold"      <?= $metric === 'units_sold'      ? 'selected' : '' ?>>Units Sold (all time)</option>
      <option value="stock_remaining" <?= $metric === 'stock_remaining' ? 'selected' : '' ?>>Stock Remaining</option>
    </select>
    <label><input type="checkbox" name="show_retired" value="1" <?= $showRetired ? 'checked' : '' ?> onchange="this.form.submit()"> Include discontinued colours</label>
  </form>
</div>

<div class="card wide" style="margin-bottom:24px;">
  <div class="card-header">
    <div>
      <div class="card-label">Demand Matrix</div>
      <div class="card-title">Size × Colour — <?= $metric === 'stock_remaining' ? 'Stock Remaining' : 'Units Sold (all time)' ?></div>
    </div>
    <div class="heatmap-scale">
      <span style="font-size:10px;color:#B8A99A;">Low</span>
      <div class="scale-bar"></div>
      <span style="font-size:10px;color:#B8A99A;">High</span>
    </div>
  </div>

  <div class="heatmap-container">
    <div class="heatmap-table-wrap">
      <table class="heatmap-table">
        <thead>
          <tr>
            <th class="hm-corner">Size \ Colour</th>
            <?php foreach ($colors as $c): ?>
              <th>
                <div class="color-swatch-label">
                  <span class="color-swatch" style="background:<?= $c['hex'] ?>;<?= $c['border'] ? 'border:1px solid #ddd;' : '' ?>"></span>
                  <?= esc($c['name']) ?>
                </div>
              </th>
            <?php endforeach; ?>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($sizes as $si => $sz): ?>
            <tr>
              <th style="text-align:left;font-weight:600;font-size:12px;color:#4A3F35;padding:8px 12px;"><?= esc($sz) ?></th>
              <?php foreach ($colorNames as $ci => $col):
                $val = $matrix[$si][$ci];
                $intensity = $maxVal > 0 ? ($val / $maxVal) : 0;
                $bg = $intensity > 0 ? sprintf('rgba(201,169,110,%.2f)', 0.12 + $intensity * 0.78) : '#F5F2EE';
                $fg = $intensity > 0.6 ? '#2C2416' : ($intensity > 0.2 ? '#4A3F35' : '#B8A99A');
              ?>
                <td style="background:<?= $bg ?>;color:<?= $fg ?>;" title="<?= esc("$sz × $col: $val") ?>"><?= $val ?></td>
              <?php endforeach; ?>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>

  <div class="heatmap-insights">
    <div class="insight-chip hot">🔥 Highest: <?= esc($hotLabel) ?> units</div>
    <div class="insight-chip cold">❄ Lowest: <?= esc($coldLabel) ?> units</div>
  </div>
</div>

<div class="dashboard-grid" style="margin-top:0;">
  <div class="card">
    <div class="card-header"><div><div class="card-label">Colour Performance</div><div class="card-title">Breakdown by Colour</div></div></div>
    <div class="category-list">
      <?php foreach ($colors as $ci => $c):
        $pct = round(($colorTotals[$ci] / $maxColorTotal) * 100);
      ?>
        <div class="category-row">
          <div class="category-name">
            <span class="color-swatch-sm" style="background:<?= $c['hex'] ?>;<?= $c['border'] ? 'border:1px solid #ddd;' : '' ?>"></span>
            <?= esc($c['name']) ?>
          </div>
          <div class="category-bar-wrap"><div class="category-bar" style="width:<?= $pct ?>%"></div></div>
          <div class="category-pct"><?= $colorTotals[$ci] ?></div>
        </div>
      <?php endforeach; ?>
    </div>
  </div>

  <div class="card">
    <div class="card-header"><div><div class="card-label">Size Performance</div><div class="card-title">Breakdown by Size</div></div></div>
    <div class="category-list">
      <?php foreach ($sizes as $si => $sz):
        $pct = round(($sizeTotals[$si] / $maxSizeTotal) * 100);
      ?>
        <div class="category-row">
          <div class="category-name"><?= esc($sz) ?></div>
          <div class="category-bar-wrap"><div class="category-bar" style="width:<?= $pct ?>%"></div></div>
          <div class="category-pct"><?= $sizeTotals[$si] ?></div>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
