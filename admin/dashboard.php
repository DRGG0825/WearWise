<?php
require_once __DIR__ . '/db.php';

$activePage = 'dashboard';
$pageTitle  = 'Control Panel';
$breadcrumb = 'Admin → Control Panel';

// 1. KPI Queries
$firstDayThisMonth = date('Y-m-01 00:00:00');
$firstDayLastMonth = date('Y-m-01 00:00:00', strtotime('first day of last month'));
$sameDayLastMonth  = date('Y-m-d H:i:s', strtotime('-1 month'));

$revMtd = (float)$pdo->query("SELECT COALESCE(SUM(total_amount),0) FROM Orders WHERE order_date >= '$firstDayThisMonth'")->fetchColumn();
$ordMtd = (int)$pdo->query("SELECT COUNT(*) FROM Orders WHERE order_date >= '$firstDayThisMonth'")->fetchColumn();
$revLm  = (float)$pdo->query("SELECT COALESCE(SUM(total_amount),0) FROM Orders WHERE order_date >= '$firstDayLastMonth' AND order_date <= '$sameDayLastMonth'")->fetchColumn();
$ordLm  = (int)$pdo->query("SELECT COUNT(*) FROM Orders WHERE order_date >= '$firstDayLastMonth' AND order_date <= '$sameDayLastMonth'")->fetchColumn();

$revDelta = $revLm > 0 ? round((($revMtd - $revLm) / $revLm) * 100, 1) : 0.0;
$ordDelta = $ordLm > 0 ? round((($ordMtd - $ordLm) / $ordLm) * 100, 1) : 0.0;

$activeSkus   = (int)$pdo->query("SELECT COUNT(*) FROM stock_keeping_unit s JOIN product_details d ON d.product_id=s.product_id WHERE d.is_active=1 AND s.stock_quantity>0 AND JSON_CONTAINS(d.colours_json, JSON_QUOTE(s.color))=1")->fetchColumn();
$flaggedCount = (int)$pdo->query("SELECT COUNT(*) FROM Clearance WHERE status = 'Pending'")->fetchColumn();

// 2. Sales Overview (7d | 30d | 90d)
$range = isset($_GET['range']) ? strtolower(trim($_GET['range'])) : '7d';
if (!in_array($range, ['7d', '30d', '90d'])) $range = '7d';

$salesData = [];
if ($range === '7d') {
  $dayNames = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];
  $cutoff = date('Y-m-d', strtotime('-6 days'));
  $rows = $pdo->query("
        SELECT DATE(o.order_date) AS day,
               COALESCE(SUM(o.total_amount), 0) AS revenue,
               COALESCE(SUM(oi.quantity), 0) AS units_sold
        FROM Orders o
        LEFT JOIN (SELECT order_id, SUM(quantity) AS quantity FROM Order_Items GROUP BY order_id) oi
               ON oi.order_id = o.order_id
        WHERE DATE(o.order_date) >= '$cutoff'
        GROUP BY DATE(o.order_date)
    ")->fetchAll(PDO::FETCH_ASSOC);

  $byDate = [];
  foreach ($rows as $r) $byDate[$r['day']] = $r;
  for ($i = 6; $i >= 0; $i--) {
    $date = date('Y-m-d', strtotime("-$i days"));
    $salesData[] = [
      'label'      => $dayNames[date('w', strtotime($date))],
      'revenue'    => isset($byDate[$date]) ? (float)$byDate[$date]['revenue'] : 0.0,
      'units_sold' => isset($byDate[$date]) ? (int)$byDate[$date]['units_sold'] : 0,
    ];
  }
} else {
  $numWeeks  = ($range === '90d') ? 12 : 4;
  $totalDays = $numWeeks * 7;
  for ($w = $numWeeks; $w >= 1; $w--) {
    $startDate = date('Y-m-d', strtotime("-{$totalDays} days + " . (($numWeeks - $w) * 7) . " days"));
    $endDate   = date('Y-m-d', strtotime($startDate . " +6 days"));
    $r = $pdo->query("
            SELECT COALESCE(SUM(o.total_amount), 0) AS revenue,
                   COALESCE(SUM(oi.quantity), 0) AS units_sold
            FROM Orders o
            LEFT JOIN (SELECT order_id, SUM(quantity) AS quantity FROM Order_Items GROUP BY order_id) oi
                   ON oi.order_id = o.order_id
            WHERE DATE(o.order_date) BETWEEN '$startDate' AND '$endDate'
        ")->fetch(PDO::FETCH_ASSOC);
    $wkNum = $numWeeks - $w + 1;
    $salesData[] = [
      'label'      => "Wk $wkNum",
      'revenue'    => (float)($r['revenue'] ?? 0),
      'units_sold' => (int)($r['units_sold'] ?? 0),
    ];
  }
}

// 3. Top Categories
$catRows = $pdo->query("
    SELECT c.category_name AS name, COALESCE(SUM(oi.quantity), 0) AS units_sold
    FROM Categories c
    LEFT JOIN Products p ON p.category_id = c.category_id
    LEFT JOIN Stock_Keeping_Unit s ON s.product_id = p.product_id
    LEFT JOIN Order_Items oi ON oi.sku_id = s.sku_id
    GROUP BY c.category_id
    ORDER BY units_sold DESC
")->fetchAll(PDO::FETCH_ASSOC);
$maxCatUnits = !empty($catRows) ? (int)$catRows[0]['units_sold'] : 0;

// 4. Live Feed — grouped by order, shows qty & RM total
$activityRows = $pdo->query("
    SELECT o.order_id, o.order_number AS order_ref, o.order_date, o.total_amount,
           GREATEST(TIMESTAMPDIFF(SECOND, o.order_date, NOW()), 0) AS age_seconds,
           SUM(oi.quantity) AS total_qty,
           GROUP_CONCAT(CONCAT(p.product_name, ' (', s.size, ', ', s.color, ') ×', oi.quantity) SEPARATOR ', ') AS items_summary
    FROM Orders o
    JOIN Order_Items oi       ON oi.order_id  = o.order_id
    JOIN Stock_Keeping_Unit s ON s.sku_id     = oi.sku_id
    JOIN Products p           ON p.product_id = s.product_id
    GROUP BY o.order_id
    ORDER BY o.order_date DESC
    LIMIT 10
")->fetchAll(PDO::FETCH_ASSOC);
$activityAgeLabel = static function (int $seconds): string {
  if ($seconds < 60) return $seconds . ' sec ago';
  if ($seconds < 3600) return intdiv($seconds, 60) . ' min ago';
  if ($seconds < 86400) return intdiv($seconds, 3600) . ' hr ago';
  $days = intdiv($seconds, 86400);
  return $days . ($days === 1 ? ' day ago' : ' days ago');
};

include __DIR__ . '/includes/header.php';
?>

<div class="kpi-grid">
  <div class="kpi-card">
    <div class="kpi-label">Total Revenue (MTD)</div>
    <div class="kpi-value"><?= esc(fmtCompact($revMtd)) ?></div>
    <div class="kpi-delta <?= $revDelta >= 0 ? 'positive' : 'negative' ?>">
      <?= $revDelta >= 0 ? '▲' : '▼' ?> <?= number_format(abs($revDelta), 1) ?>% vs last month
    </div>
  </div>
  <div class="kpi-card">
    <div class="kpi-label">Orders This Month</div>
    <div class="kpi-value"><?= number_format($ordMtd) ?></div>
    <div class="kpi-delta <?= $ordDelta >= 0 ? 'positive' : 'negative' ?>">
      <?= $ordDelta >= 0 ? '▲' : '▼' ?> <?= number_format(abs($ordDelta), 1) ?>% vs last month
    </div>
  </div>
  <div class="kpi-card">
    <div class="kpi-label">Active SKUs</div>
    <div class="kpi-value"><?= number_format($activeSkus) ?></div>
    <div class="kpi-delta neutral">Active SKUs in catalogue</div>
  </div>
  <div class="kpi-card">
    <div class="kpi-label">Flagged for Clearance</div>
    <div class="kpi-value"><?= number_format($flaggedCount) ?></div>
    <div class="kpi-delta negative">Variants flagged for clearance</div>
  </div>
</div>

<div class="dashboard-grid">
  <!-- Sales Overview Chart -->
  <div class="card wide">
    <div class="card-header">
      <div>
        <div class="card-label">Sales Overview</div>
        <div class="card-title">Revenue &amp; Units Sold (<?= strtoupper($range) ?>)</div>
      </div>
      <div class="card-actions">
        <a href="dashboard.php?range=7d" class="chip <?= $range === '7d'  ? 'active' : '' ?>" style="text-decoration:none;">7D</a>
        <a href="dashboard.php?range=30d" class="chip <?= $range === '30d' ? 'active' : '' ?>" style="text-decoration:none;">30D</a>
        <a href="dashboard.php?range=90d" class="chip <?= $range === '90d' ? 'active' : '' ?>" style="text-decoration:none;">90D</a>
      </div>
    </div>
    <div class="chart-area">
      <canvas id="salesChart"></canvas>
      <div class="chart-legend">
        <span class="legend-item"><span class="legend-dot" style="background:#C9A96E"></span>Revenue (RM)</span>
        <span class="legend-item"><span class="legend-dot" style="background:#4A3F35;opacity:0.5"></span>Units Sold</span>
      </div>
    </div>
  </div>

  <!-- Top Categories -->
  <div class="card">
    <div class="card-header">
      <div>
        <div class="card-label">Breakdown</div>
        <div class="card-title">Top Categories</div>
      </div>
    </div>
    <div class="category-list">
      <?php if (empty($catRows)): ?>
        <div style="padding:16px;color:#B8A99A;font-size:13px;">No category data available.</div>
        <?php else: foreach ($catRows as $cr):
          $sold = (int)$cr['units_sold'];
          $pct  = ($maxCatUnits > 0 && $sold > 0) ? max(1, (int)round(($sold / $maxCatUnits) * 100)) : 0;
        ?>
          <div class="category-row">
            <div class="category-name"><?= esc($cr['name']) ?></div>
            <div class="category-bar-wrap">
              <div class="category-bar" style="width:<?= $pct ?>%"></div>
            </div>
            <div class="category-pct"><?= $pct ?>%</div>
          </div>
      <?php endforeach;
      endif; ?>
    </div>
  </div>

  <!-- Recent Activity (Live Feed) -->
  <div class="card">
    <div class="card-header">
      <div>
        <div class="card-label">Live Feed</div>
        <div class="card-title">Recent Activity</div>
      </div>
      <span class="live-badge">● LIVE</span>
    </div>
    <div class="activity-list">
      <?php if (empty($activityRows)): ?>
        <div style="padding:16px;color:#B8A99A;font-size:13px;">No recent orders yet.</div>
        <?php else: foreach ($activityRows as $o):
          $qty = (int)$o['total_qty'];
          $unitLabel = $qty === 1 ? 'unit' : 'units';
        ?>
          <div class="activity-item">
            <div class="activity-dot green"></div>
            <div class="activity-content">
              <div class="activity-text">
                Order #<?= esc($o['order_ref']) ?> — <strong><?= $qty ?> <?= $unitLabel ?> (<?= esc(fmtRM($o['total_amount'])) ?>)</strong> · <?= esc($o['items_summary']) ?>
              </div>
              <div class="activity-time" data-activity-age="<?= (int)$o['age_seconds'] ?>"><?= esc($activityAgeLabel((int)$o['age_seconds'])) ?></div>
            </div>
          </div>
      <?php endforeach;
      endif; ?>
    </div>
  </div>
</div>

<script>
  (() => {
    const entries = [...document.querySelectorAll('[data-activity-age]')];
    const started = performance.now();
    const formatAge = (seconds) => {
      if (seconds < 60) return `${seconds} sec ago`;
      if (seconds < 3600) return `${Math.floor(seconds / 60)} min ago`;
      if (seconds < 86400) return `${Math.floor(seconds / 3600)} hr ago`;
      const days = Math.floor(seconds / 86400);
      return `${days} ${days === 1 ? 'day' : 'days'} ago`;
    };
    const update = () => {
      const elapsed = Math.floor((performance.now() - started) / 1000);
      entries.forEach((entry) => {
        entry.textContent = formatAge(Number(entry.dataset.activityAge) + elapsed);
      });
    };
    update();
    if (entries.length) setInterval(update, 1000);
  })();
  const salesData = <?= json_encode($salesData) ?>;
  if (window.Chart) new Chart(document.getElementById('salesChart').getContext('2d'), {
    data: {
      labels: salesData.map(r => r.label),
      datasets: [{
          type: 'line',
          label: 'Revenue (RM)',
          data: salesData.map(r => r.revenue),
          borderColor: '#C9A96E',
          backgroundColor: 'rgba(201,169,110,0.08)',
          borderWidth: 2,
          pointRadius: 4,
          pointBackgroundColor: '#C9A96E',
          fill: true,
          tension: 0.4,
          yAxisID: 'yRevenue'
        },
        {
          type: 'bar',
          label: 'Units Sold',
          data: salesData.map(r => r.units_sold),
          backgroundColor: 'rgba(74,63,53,0.45)',
          borderRadius: 4,
          yAxisID: 'yUnits'
        }
      ]
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      interaction: {
        mode: 'index',
        intersect: false
      },
      plugins: {
        legend: {
          display: false
        }
      },
      scales: {
        x: {
          grid: {
            color: 'rgba(184,169,154,0.12)'
          }
        },
        yRevenue: {
          type: 'linear',
          position: 'left',
          grid: {
            color: 'rgba(184,169,154,0.12)'
          }
        },
        yUnits: {
          type: 'linear',
          position: 'right',
          grid: {
            display: false
          }
        }
      }
    }
  });
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>
