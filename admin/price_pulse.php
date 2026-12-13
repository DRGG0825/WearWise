<?php
require_once __DIR__ . '/db.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && ($_POST['action'] ?? '') === 'edit_reason') {
    $id = filter_var($_POST['history_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $productId = filter_var($_POST['product_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $reason = trim((string)($_POST['reason'] ?? ''));
    $type = (string)($_POST['history_type'] ?? '');
    try {
        if (!$id || !$productId || $reason === '' || mb_strlen($reason) > 255 || !in_array($type, ['base', 'effective'], true)) throw new RuntimeException('Invalid input');
        if ($type === 'base') {
            $sql = 'UPDATE price_history ph JOIN stock_keeping_unit s ON s.sku_id=ph.sku_id SET ph.change_reason=? WHERE ph.price_history_id=? AND s.product_id=? AND ph.effective_date <= NOW() AND ph.effective_date > DATE_SUB(NOW(), INTERVAL 3 DAY)';
        } else {
            $sql = 'UPDATE effective_price_history SET reason=? WHERE id=? AND product_id=? AND observed_at <= NOW() AND observed_at > DATE_SUB(NOW(), INTERVAL 3 DAY)';
        }
        $statement = $pdo->prepare($sql);
        $statement->execute([$reason, $id, $productId]);
        setFlash($statement->rowCount() ? 'Reason updated.' : 'No change was made, or the three-day editing period has expired.');
    } catch (Throwable $error) {
        error_log('Price reason update: ' . $error->getMessage());
        setFlash('Unable to update the reason.');
    }
    header('Location: price_pulse.php?product_id=' . (int)$productId);
    exit;
}

$activePage = 'price_pulse';
$pageTitle  = 'Price Pulse';
$breadcrumb = 'Admin → Price Pulse';

$products = $pdo->query("SELECT product_id, product_name, base_price FROM Products ORDER BY product_id")->fetchAll(PDO::FETCH_ASSOC);
$prodId   = isset($_GET['product_id']) ? (int)$_GET['product_id'] : (!empty($products) ? (int)$products[0]['product_id'] : 0);
$monthsCount = isset($_GET['months']) ? (int)$_GET['months'] : 6;
if (!in_array($monthsCount, [3, 6, 12])) $monthsCount = 6;

$selectedProd = null;
foreach ($products as $pr) {
    if ((int)$pr['product_id'] === $prodId) { $selectedProd = $pr; break; }
}
if (!$selectedProd && !empty($products)) {
    $selectedProd = $products[0];
    $prodId = (int)$selectedProd['product_id'];
}

$labels = [];
$prices = [];
$units  = [];
$eventFlags = [];
$historyRows = [];
$effectiveRows = [];

if ($selectedProd) {
    $currentPrice = (float)$pdo->query("SELECT current_price FROM Stock_Keeping_Unit WHERE product_id = $prodId LIMIT 1")->fetchColumn();
    if (!$currentPrice) $currentPrice = (float)$selectedProd['base_price'];

    // Chronological months (oldest -> current month)
    $baseDate = new DateTime('first day of this month');
    $months = [];
    for ($i = $monthsCount - 1; $i >= 0; $i--) {
        $d = clone $baseDate;
        if ($i > 0) $d->modify("-$i months");
        $months[] = $d->format('Y-m');
    }

    $windowStart = $months[0] . '-01';
    $phRows = $pdo->query("
        SELECT ph.effective_date, ph.new_price, (ph.new_price - ph.old_price) / NULLIF(ph.old_price, 0) * 100 AS change_pct, ph.change_reason
        FROM Price_History ph
        JOIN Stock_Keeping_Unit s ON s.sku_id = ph.sku_id
        WHERE s.product_id = $prodId AND ph.effective_date >= '$windowStart'
        ORDER BY ph.effective_date ASC
    ")->fetchAll(PDO::FETCH_ASSOC);

    $runningPrice = $currentPrice;
    $beforeRow = $pdo->query("
        SELECT ph.new_price
        FROM Price_History ph
        JOIN Stock_Keeping_Unit s ON s.sku_id = ph.sku_id
        WHERE s.product_id = $prodId AND ph.effective_date < '$windowStart'
        ORDER BY ph.effective_date DESC LIMIT 1
    ")->fetch(PDO::FETCH_ASSOC);
    if ($beforeRow) {
        $runningPrice = (float)$beforeRow['new_price'];
    } elseif (!empty($phRows)) {
        $runningPrice = (float)$selectedProd['base_price'];
    }

    $eventsByMonth = [];
    foreach ($phRows as $ph) {
        $eventsByMonth[substr($ph['effective_date'], 0, 7)][] = $ph;
    }

    foreach ($months as $ym) {
        $monthStart = $ym . '-01';
        $monthEnd   = date('Y-m-t', strtotime($monthStart));
        $labels[]   = ($monthsCount === 12) ? date("M 'y", strtotime($monthStart)) : date('M Y', strtotime($monthStart));

        $hasEvent = false;
        if (isset($eventsByMonth[$ym])) {
            $last = end($eventsByMonth[$ym]);
            $runningPrice = (float)$last['new_price'];
            $hasEvent = true;
        }
        $prices[] = round($runningPrice, 2);
        $eventFlags[] = $hasEvent;

        $u = (int)$pdo->query("
            SELECT COALESCE(SUM(oi.quantity), 0)
            FROM Order_Items oi
            JOIN Orders o ON o.order_id = oi.order_id
            JOIN Stock_Keeping_Unit s ON s.sku_id = oi.sku_id
            WHERE s.product_id = $prodId AND DATE(o.order_date) BETWEEN '$monthStart' AND '$monthEnd'
        ")->fetchColumn();
        $units[] = $u;
    }

    // Price Edit Audit Trail
    $stmt = $pdo->prepare("
        SELECT ph.price_history_id, ph.effective_date, (ph.effective_date <= NOW() AND ph.effective_date > DATE_SUB(NOW(), INTERVAL 3 DAY)) AS can_edit, GREATEST(TIMESTAMPDIFF(SECOND, NOW(), DATE_ADD(ph.effective_date, INTERVAL 3 DAY)), 0) AS edit_seconds, p.product_name, s.sku_code,
               ph.old_price, ph.new_price, (ph.new_price - ph.old_price) / NULLIF(ph.old_price, 0) * 100 AS change_pct, ph.change_reason
        FROM Price_History ph
        JOIN Stock_Keeping_Unit s ON s.sku_id = ph.sku_id
        JOIN Products p ON p.product_id = s.product_id
        WHERE p.product_id = ?
        ORDER BY ph.effective_date DESC
    ");
    $stmt->execute([$prodId]);
    $historyRows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    foreach ($historyRows as &$historyRow) { $historyRow['history_type'] = 'base'; $historyRow['history_id'] = $historyRow['price_history_id']; $historyRow['event_label'] = 'Price adjustment'; $historyRow['base_snapshot'] = null; $historyRow['discount_snapshot'] = null; }
    unset($historyRow);
    $stmt = $pdo->prepare('SELECT id, price, reason, promotional, previous_price, base_price_snapshot, discount_percent_snapshot, event_type, observed_at, (observed_at <= NOW() AND observed_at > DATE_SUB(NOW(), INTERVAL 3 DAY)) AS can_edit, GREATEST(TIMESTAMPDIFF(SECOND, NOW(), DATE_ADD(observed_at, INTERVAL 3 DAY)), 0) AS edit_seconds FROM effective_price_history WHERE product_id=? ORDER BY observed_at ASC, id ASC');
    $stmt->execute([$prodId]);
    $effectiveRows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $previousEffective = null;
    $labelsByType = ['promotion_started' => 'Promotion started', 'promotion_updated' => 'Promotion updated', 'promotion_ended' => 'Promotion ended', 'effective_adjustment' => 'Effective price adjustment', 'observed' => 'Price observed'];
    foreach ($effectiveRows as $row) {
        $oldPrice = $row['previous_price'] !== null ? (float)$row['previous_price'] : null;
        $reliablePrevious = $previousEffective !== null;
        if ($reliablePrevious) {
            foreach ($historyRows as $baseRow) {
                if ($baseRow['history_type'] === 'base' && $baseRow['effective_date'] >= $previousEffective['observed_at'] && $baseRow['effective_date'] <= $row['observed_at']) { $reliablePrevious = false; break; }
            }
        }
        if ($oldPrice === null && $row['event_type'] === null && $reliablePrevious) $oldPrice = (float)$previousEffective['price'];
        $eventLabel = $labelsByType[$row['event_type'] ?? ''] ?? 'Price observed';
        if ($row['event_type'] === null && $reliablePrevious) {
            $wasPromo = (bool)$previousEffective['promotional']; $isPromo = (bool)$row['promotional'];
            $eventLabel = !$wasPromo && $isPromo ? 'Promotion started' : ($wasPromo && !$isPromo ? 'Promotion ended' : ($isPromo ? 'Promotion updated' : 'Effective price adjustment'));
        }
        $change = $oldPrice !== null && $oldPrice > 0 ? ((float)$row['price'] - $oldPrice) / $oldPrice * 100 : null;
        $historyRows[] = ['history_type'=>'effective', 'history_id'=>$row['id'], 'effective_date'=>$row['observed_at'], 'can_edit'=>$row['can_edit'], 'edit_seconds'=>$row['edit_seconds'], 'product_name'=>$selectedProd['product_name'], 'sku_code'=>'All variants', 'old_price'=>$oldPrice, 'new_price'=>$row['price'], 'change_pct'=>$change, 'change_reason'=>$row['reason'], 'event_label'=>$eventLabel, 'base_snapshot'=>$row['base_price_snapshot'], 'discount_snapshot'=>$row['discount_percent_snapshot']];
        $previousEffective = $row;
    }
    usort($historyRows, fn($a, $b) => strcmp($b['effective_date'], $a['effective_date']));
}

include __DIR__ . '/includes/header.php';
?>

<div class="view-intro">
  <div class="view-intro-text">
    <span class="section-label">4.7.2 · Price Pulse</span>
    <p>Historical Price Visualizer — overlaying price edits against unit sales velocity across products.</p>
  </div>
  <form method="GET" action="price_pulse.php" class="view-controls">
    <input class="select-control" type="search" placeholder="Search products" aria-label="Search products" data-filter-select="price-product-select">
    <select class="select-control" id="price-product-select" name="product_id" onchange="this.form.submit()">
      <?php foreach ($products as $pr): ?>
        <option value="<?= (int)$pr['product_id'] ?>" <?= (int)$pr['product_id'] === $prodId ? 'selected' : '' ?>>
          <?= esc($pr['product_name']) ?>
        </option>
      <?php endforeach; ?>
    </select>
    <select class="select-control" name="months" onchange="this.form.submit()">
      <option value="3"  <?= $monthsCount === 3  ? 'selected' : '' ?>>Last 3 Months</option>
      <option value="6"  <?= $monthsCount === 6  ? 'selected' : '' ?>>Last 6 Months</option>
      <option value="12" <?= $monthsCount === 12 ? 'selected' : '' ?>>Last 12 Months</option>
    </select>
  </form>
</div>

<div class="card wide" style="margin-bottom:24px;">
  <div class="card-header">
    <div>
      <div class="card-label">Multi-Axis View (Last <?= $monthsCount ?> Months)</div>
      <div class="card-title">Price History vs. Sales Velocity — <?= esc($selectedProd['product_name'] ?? 'Product') ?></div>
    </div>
    <div class="card-actions">
      <button type="button" class="chip active" onclick="toggleSeries('both', this)">Both</button>
      <button type="button" class="chip" onclick="toggleSeries('price', this)">Price Only</button>
      <button type="button" class="chip" onclick="toggleSeries('sales', this)">Sales Only</button>
    </div>
  </div>
  <div style="height:280px;position:relative;">
    <canvas id="pricePulseChart"></canvas>
  </div>
  <div class="chart-legend" style="margin-top:12px;padding-top:12px;border-top:1px solid #F0EAE0;">
    <span class="legend-item"><span class="legend-dot" style="background:#C9A96E"></span>Unit Price (RM) — Left Axis</span>
    <span class="legend-item"><span class="legend-dot" style="background:#4A3F35;opacity:0.6"></span>Units Sold — Right Axis</span>
    <span class="legend-item"><span class="legend-dot" style="background:#C49A3A"></span>Price Edit Event</span>
  </div>
</div>

<div class="card wide">
  <div class="card-header">
    <div>
      <div class="card-label">Audit Trail</div>
      <div class="card-title">Price Edit History</div>
    </div>
    <button type="button" class="btn-secondary" onclick="exportTableCSV('priceHistoryTable', 'price-history.csv')">Export CSV</button>
  </div>
  <div style="overflow-x:auto">
  <table class="data-table" id="priceHistoryTable">
    <thead>
      <tr>
        <th>Date</th><th>Product</th><th>Type</th><th>SKU</th><th>Old Price</th><th>New Price</th><th>Change</th><th>Base Price</th><th>Promotion Discount</th><th>Reason</th>
      </tr>
    </thead>
    <tbody>
      <?php if (empty($historyRows)): ?>
        <tr><td colspan="10" style="text-align:center;color:#B8A99A;padding:20px;">No price history records found for this product.</td></tr>
      <?php else: foreach ($historyRows as $r):
        $isUp = $r['old_price'] !== null && (float)$r['new_price'] >= (float)$r['old_price'];
        $pct  = $r['change_pct'] !== null ? (float)$r['change_pct'] : null;
      ?>
        <tr>
          <td><?= esc(date('d M Y H:i', strtotime($r['effective_date']))) ?></td>
          <td><?= esc($r['product_name']) ?></td>
          <td><?= esc($r['event_label']) ?></td>
          <td><?= esc($r['sku_code']) ?></td>
          <td><?= $r['old_price'] !== null ? esc(fmtRM($r['old_price'])) : '—' ?></td>
          <td class="<?= $isUp ? 'price-up' : 'price-down' ?>"><?= esc(fmtRM($r['new_price'])) ?></td>
          <td><?php if ($pct !== null): ?><span class="<?= $isUp ? 'badge-up' : 'badge-down' ?>"><?= ($pct >= 0 ? '+' : '') . number_format($pct, 1) ?>%</span><?php else: ?>—<?php endif; ?></td>
          <td><?= $r['base_snapshot'] !== null ? esc(fmtRM($r['base_snapshot'])) : '—' ?></td>
          <td><?= $r['discount_snapshot'] !== null ? esc(number_format((float)$r['discount_snapshot'], 2)) . '%' : '—' ?></td>
          <td><?php if ($r['can_edit']): ?><form method="post" data-reason-form data-edit-seconds="<?= (int)$r['edit_seconds'] ?>"><input type="hidden" name="csrf" value="<?= esc($_SESSION['admin_csrf']) ?>"><input type="hidden" name="action" value="edit_reason"><input type="hidden" name="history_type" value="<?= esc($r['history_type']) ?>"><input type="hidden" name="history_id" value="<?= (int)$r['history_id'] ?>"><input type="hidden" name="product_id" value="<?= (int)$prodId ?>"><input class="select-control" name="reason" maxlength="255" value="<?= esc($r['change_reason'] ?? '') ?>" required><button class="btn-secondary" type="submit" disabled>Save reason</button></form><?php else: ?><?= esc($r['change_reason'] ?? '—') ?><?php endif; ?></td>
        </tr>
      <?php endforeach; endif; ?>
    </tbody>
  </table>
  </div>
</div>

<style>[data-reason-form] button:disabled { opacity:.45; cursor:not-allowed; }</style>
<script>
document.querySelectorAll('[data-reason-form]').forEach((form) => {
  const input = form.querySelector('input[name="reason"]');
  const save = form.querySelector('button[type="submit"]');
  const original = input.value;
  input.addEventListener('input', () => { save.disabled = !input.value.trim() || input.value.trim() === original.trim(); });
  const milliseconds = Math.max(0, Number(form.dataset.editSeconds)) * 1000;
  setTimeout(() => { form.replaceWith(document.createTextNode(original || '—')); }, milliseconds);
});
const ppLabels = <?= json_encode($labels) ?>;
const ppPrices = <?= json_encode($prices) ?>;
const ppUnits  = <?= json_encode($units) ?>;
const ppEvents = <?= json_encode($eventFlags) ?>;

const ppChart = window.Chart ? new Chart(document.getElementById('pricePulseChart').getContext('2d'), {
  data: {
    labels: ppLabels,
    datasets: [
      {
        type: 'line',
        label: 'Unit Price (RM)',
        data: ppPrices,
        borderColor: '#C9A96E',
        borderWidth: 2.5,
        pointRadius: ppEvents.map(e => e ? 7 : 4),
        pointBackgroundColor: ppEvents.map(e => e ? '#C49A3A' : '#C9A96E'),
        fill: false,
        tension: 0.3,
        yAxisID: 'yPrice'
      },
      {
        type: 'bar',
        label: 'Units Sold',
        data: ppUnits,
        backgroundColor: 'rgba(74,63,53,0.4)',
        borderRadius: 3,
        yAxisID: 'yUnits'
      }
    ]
  },
  options: {
    responsive: true,
    maintainAspectRatio: false,
    interaction: { mode: 'index', intersect: false },
    plugins: { legend: { display: false } },
    scales: {
      x: { grid: { color: 'rgba(184,169,154,0.12)' } },
      yPrice: { type: 'linear', position: 'left', ticks: { callback: v => 'RM ' + v } },
      yUnits: { type: 'linear', position: 'right', grid: { display: false }, ticks: { callback: v => v + 'u' } }
    }
  }
}) : null;

function toggleSeries(mode, btn) {
  if (!ppChart) return;
  btn.parentElement.querySelectorAll('.chip').forEach(c => c.classList.remove('active'));
  btn.classList.add('active');
  ppChart.data.datasets[0].hidden = (mode === 'sales');
  ppChart.data.datasets[1].hidden = (mode === 'price');
  ppChart.update();
}

function exportTableCSV(tableId, filename) {
  const rows = [...document.querySelectorAll('#' + tableId + ' tr')];
  const csv = rows.map(r => [...r.querySelectorAll('th,td')].map(c => '"' + c.textContent.trim().replace(/"/g, '""') + '"').join(',')).join('\n');
  const a = document.createElement('a');
  a.href = URL.createObjectURL(new Blob([csv], { type: 'text/csv;charset=utf-8;' }));
  a.download = filename;
  a.click();
}
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>
