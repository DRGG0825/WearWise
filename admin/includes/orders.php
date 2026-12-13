<?php
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/includes/order_status.php';

$allowedStatuses = ['Processing', 'Packed', 'On its way', 'Delivered'];

// Handle POST status update
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'update_status') {
  $orderId   = (int)($_POST['order_id'] ?? 0);
  $newStatus = trim($_POST['status'] ?? '');
  if ($orderId > 0 && in_array($newStatus, $allowedStatuses)) {
    $result = update_order_status_forward($pdo, $orderId, $newStatus);
    if ($result === 'updated') setFlash("✓ Order status updated to '$newStatus'.");
    elseif ($result === 'unchanged') setFlash('Order status is unchanged.');
    elseif ($result === 'backward') setFlash('This order has already moved forward. Earlier statuses cannot be selected.');
    else setFlash('Order not found or invalid status.');
  }
  $keepStatus = $_POST['keep_status'] ?? 'all';
  $keepDate   = $_POST['keep_date'] ?? '';
  $keepMonth  = $_POST['keep_month'] ?? '';
  $keepPage   = max(1, (int)($_POST['keep_page'] ?? 1));

  $redirectParams = array_filter([
    'status' => $keepStatus,
    'date'   => $keepDate,
    'month'  => $keepMonth,
    'page'   => $keepPage,
  ], fn($v) => $v !== '');

  header("Location: orders.php?" . http_build_query($redirectParams));
  exit();
}

$activePage = 'orders';
$pageTitle  = 'Orders Management';
$breadcrumb = 'Admin → Orders Management';

$statusFilter = trim($_GET['status'] ?? 'all');
$dateFilter   = trim($_GET['date'] ?? '');
$monthFilter  = trim($_GET['month'] ?? '');
$perPage      = 10;
$page         = max(1, (int)($_GET['page'] ?? 1));

// Fetch distinct months from Orders for the month dropdown (newest first)
$availableMonths = $pdo->query("
    SELECT DISTINCT DATE_FORMAT(order_date, '%Y-%m') AS ym
    FROM Orders
    WHERE order_date IS NOT NULL AND TRIM(order_date) != ''
    ORDER BY ym DESC
")->fetchAll(PDO::FETCH_COLUMN);

// Build filter WHERE clause
$whereClauses = [];
$params       = [];

if ($statusFilter !== '' && strtolower($statusFilter) !== 'all') {
  $whereClauses[] = "LOWER(TRIM(order_status)) = LOWER(?)";
  $params[]       = $statusFilter;
}

if ($dateFilter !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFilter)) {
  $whereClauses[] = "DATE(order_date) = ?";
  $params[]       = $dateFilter;
} elseif ($monthFilter !== '' && preg_match('/^\d{4}-\d{2}$/', $monthFilter)) {
  $whereClauses[] = "DATE_FORMAT(order_date, '%Y-%m') = ?";
  $params[]       = $monthFilter;
}

$whereSql = !empty($whereClauses) ? ('WHERE ' . implode(' AND ', $whereClauses)) : '';

// Count total matching orders for pagination
$countStmt = $pdo->prepare("SELECT COUNT(*) FROM Orders $whereSql");
$countStmt->execute($params);
$totalOrders = (int)$countStmt->fetchColumn();
$totalPages  = max(1, (int)ceil($totalOrders / $perPage));
if ($page > $totalPages) $page = $totalPages;
$offset = ($page - 1) * $perPage;

// Fetch current page of orders
$stmt = $pdo->prepare("SELECT Orders.*, order_number AS order_ref, (SELECT full_name FROM users WHERE users.user_id = Orders.user_id) AS customer_name, (SELECT email FROM users WHERE users.user_id = Orders.user_id) AS customer_email FROM Orders $whereSql ORDER BY order_date DESC LIMIT $perPage OFFSET $offset");
$stmt->execute($params);
$orders = $stmt->fetchAll(PDO::FETCH_ASSOC);

$hasLegacyTable = (bool) $pdo->query("SHOW TABLES LIKE 'legacy_order_items'")->fetchColumn();
$sizeExpression = $hasLegacyTable ? "CASE WHEN legacy.order_item_id IS NOT NULL THEN 'Not recorded' ELSE s.size END" : 's.size';
$legacyJoin = $hasLegacyTable ? 'LEFT JOIN legacy_order_items legacy ON legacy.order_item_id = oi.order_item_id' : '';
$itemStmt = $pdo->prepare("
    SELECT oi.quantity, oi.unit_price, oi.subtotal, $sizeExpression AS size, s.color, p.product_name
    FROM Order_Items oi
    JOIN Stock_Keeping_Unit s ON s.sku_id = oi.sku_id
    JOIN Products p ON p.product_id = s.product_id
    $legacyJoin
    WHERE oi.order_id = ?
");

// Base query params for pagination links
$baseFilterQuery = array_filter([
  'status' => $statusFilter,
  'date'   => $dateFilter,
  'month'  => $monthFilter,
], fn($v) => $v !== '');

// Dynamic card subtitle label
$filterSubtitle = 'Upcoming & Recent Orders';
if ($dateFilter !== '') {
  $filterSubtitle = 'Orders on ' . date('d M Y', strtotime($dateFilter));
} elseif ($monthFilter !== '') {
  $filterSubtitle = 'Orders in ' . date('F Y', strtotime($monthFilter . '-01'));
}

include __DIR__ . '/includes/header.php';
?>

<div class="view-intro">
  <div class="view-intro-text">
    <span class="section-label">Management · Orders</span>
    <p>Track incoming customer orders and update fulfillment status from Processing to Delivered.</p>
  </div>
  <form method="GET" action="orders.php" id="orderFilterForm" class="view-controls" style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
    <!-- Specific Date Calendar Picker -->
    <input
      type="date"
      class="select-control"
      name="date"
      id="filterDateInput"
      value="<?= esc($dateFilter) ?>"
      title="Filter by specific date"
      onchange="document.getElementById('filterMonthSelect').value = ''; this.form.submit();" />

    <!-- Month Dropdown -->
    <select
      class="select-control"
      name="month"
      id="filterMonthSelect"
      onchange="document.getElementById('filterDateInput').value = ''; this.form.submit();">
      <option value="">All Months</option>
      <?php foreach ($availableMonths as $ym):
        $monthLabel = date('F Y', strtotime($ym . '-01'));
      ?>
        <option value="<?= esc($ym) ?>" <?= $monthFilter === $ym ? 'selected' : '' ?>>
          <?= esc($monthLabel) ?>
        </option>
      <?php endforeach; ?>
    </select>

    <!-- Status Dropdown -->
    <select class="select-control" name="status" onchange="this.form.submit()">
      <option value="all" <?= strtolower($statusFilter) === 'all' ? 'selected' : '' ?>>All Statuses</option>
      <?php foreach ($allowedStatuses as $st): ?>
        <option value="<?= esc($st) ?>" <?= strcasecmp($statusFilter, $st) === 0 ? 'selected' : '' ?>><?= esc($st) ?></option>
      <?php endforeach; ?>
    </select>

    <?php if ($dateFilter !== '' || $monthFilter !== '' || strtolower($statusFilter) !== 'all'): ?>
      <a href="orders.php" class="btn-secondary" style="text-decoration:none;padding:8px 14px;">Reset</a>
    <?php endif; ?>
  </form>
</div>

<div class="card wide">
  <div class="card-header">
    <div>
      <div class="card-label">Fulfillment</div>
      <div class="card-title"><?= esc($filterSubtitle) ?> (<?= number_format($totalOrders) ?>)</div>
    </div>
  </div>
  <table class="data-table">
    <thead>
      <tr>
        <th>Order Code</th>
        <th>Customer Details</th>
        <th>Items Ordered</th>
        <th>Total</th>
        <th>Payment method</th>
        <th>Date</th>
        <th>Status</th>
      </tr>
    </thead>
    <tbody>
      <?php if (empty($orders)): ?>
        <tr>
          <td colspan="7" class="pm-loading">No orders found for the selected filter.</td>
        </tr>
        <?php else: foreach ($orders as $o):
          $itemStmt->execute([$o['order_id']]);
          $items = $itemStmt->fetchAll(PDO::FETCH_ASSOC);
          $currentStatus = in_array($o['order_status'], $allowedStatuses) ? $o['order_status'] : 'Processing';
          $shipping = json_decode($o['shipping_address_json'] ?? '', true) ?: [];
          $shippingText = implode(', ', array_filter([$shipping['unit_number'] ?? '', $shipping['address_line'] ?? '', $shipping['address_line_2'] ?? '', $shipping['city'] ?? '', $shipping['postcode'] ?? '', $shipping['state'] ?? '']));
        ?>
          <tr>
            <td><strong><?= esc($o['order_ref']) ?></strong></td>
            <td>
              <div><strong><?= esc($o['customer_name'] ?: 'Guest') ?></strong></div>
              <div style="font-size:12px;color:#8A7E72;"><?= esc($o['customer_email'] ?: '—') ?></div>
              <div style="font-size:12px;color:#8A7E72;"><?= esc($shippingText ?: '—') ?></div>
            </td>
            <td>
              <?php foreach ($items as $it): ?>
                <div><?= esc($it['product_name']) ?> (<?= esc($it['size']) ?>, <?= esc($it['color']) ?>) × <?= (int)$it['quantity'] ?></div>
              <?php endforeach; ?>
            </td>
            <td><strong><?= esc(fmtRM($o['total_amount'])) ?></strong></td>
            <td><?= esc(match ($o['payment_method'] ?? null) { 'cash_on_delivery' => 'Cash on delivery', 'card' => 'Card (simulation)', default => 'Not recorded' }) ?></td>
            <td><?= esc($o['order_date']) ?></td>
            <td>
              <form method="POST" action="orders.php" style="margin:0;display:flex;gap:8px;align-items:center;" data-order-status-form>
                <input type="hidden" name="csrf" value="<?= esc($_SESSION['admin_csrf']) ?>" />
                <input type="hidden" name="action" value="update_status" />
                <input type="hidden" name="order_id" value="<?= (int)$o['order_id'] ?>" />
                <input type="hidden" name="keep_status" value="<?= esc($statusFilter) ?>" />
                <input type="hidden" name="keep_date" value="<?= esc($dateFilter) ?>" />
                <input type="hidden" name="keep_month" value="<?= esc($monthFilter) ?>" />
                <input type="hidden" name="keep_page" value="<?= $page ?>" />
                <select class="select-control" name="status" <?= $currentStatus === 'Delivered' ? 'disabled' : '' ?> aria-label="Order status">
                  <?php foreach ($allowedStatuses as $st): ?>
                    <option value="<?= esc($st) ?>" <?= $st === $currentStatus ? 'selected' : '' ?> <?= array_search($st, $allowedStatuses, true) < array_search($currentStatus, $allowedStatuses, true) ? 'disabled' : '' ?>><?= esc($st) ?></option>
                  <?php endforeach; ?>
                </select>
                <?php if ($currentStatus !== 'Delivered'): ?><button class="btn-secondary" type="submit" disabled>Save</button><?php endif; ?>
              </form>
              <?php if ($currentStatus === 'Delivered'): ?><div style="font-size:12px;color:#766b5d;margin-top:6px">Delivered: <?= $o['delivered_at'] ? esc((new DateTimeImmutable($o['delivered_at'], new DateTimeZone('Asia/Kuala_Lumpur')))->format('d M Y, h:i A')) : 'Not recorded' ?></div><?php endif; ?>
            </td>
          </tr>
      <?php endforeach;
      endif; ?>
    </tbody>
  </table>

  <?php if ($totalOrders > 0):
    $startItem = $offset + 1;
    $endItem   = min($offset + $perPage, $totalOrders);
    $startPage = max(1, $page - 2);
    $endPage   = min($totalPages, $page + 2);
  ?>
    <div class="table-footer">
      <span class="table-info">Showing <?= $startItem ?>–<?= $endItem ?> of <?= number_format($totalOrders) ?> orders</span>
      <div class="pagination">
        <?php if ($page > 1): ?>
          <a class="page-btn" style="text-decoration:none;" href="orders.php?<?= esc(http_build_query($baseFilterQuery + ['page' => $page - 1])) ?>">‹</a>
        <?php endif; ?>

        <?php if ($startPage > 1): ?>
          <a class="page-btn" style="text-decoration:none;" href="orders.php?<?= esc(http_build_query($baseFilterQuery + ['page' => 1])) ?>">1</a>
          <?php if ($startPage > 2): ?><span>…</span><?php endif; ?>
        <?php endif; ?>

        <?php for ($p = $startPage; $p <= $endPage; $p++): ?>
          <a class="page-btn <?= $p === $page ? 'active' : '' ?>" style="text-decoration:none;" href="orders.php?<?= esc(http_build_query($baseFilterQuery + ['page' => $p])) ?>"><?= $p ?></a>
        <?php endfor; ?>

        <?php if ($endPage < $totalPages): ?>
          <?php if ($endPage < $totalPages - 1): ?><span>…</span><?php endif; ?>
          <a class="page-btn" style="text-decoration:none;" href="orders.php?<?= esc(http_build_query($baseFilterQuery + ['page' => $totalPages])) ?>"><?= $totalPages ?></a>
        <?php endif; ?>

        <?php if ($page < $totalPages): ?>
          <a class="page-btn" style="text-decoration:none;" href="orders.php?<?= esc(http_build_query($baseFilterQuery + ['page' => $page + 1])) ?>">›</a>
        <?php endif; ?>
        <form method="get" action="orders.php" style="display:flex;align-items:center;gap:6px;margin-left:8px">
          <?php foreach ($baseFilterQuery as $key => $value): ?><input type="hidden" name="<?= esc($key) ?>" value="<?= esc($value) ?>"><?php endforeach; ?>
          <label class="table-info" for="jump-order-page">Go to</label>
          <input id="jump-order-page" class="select-control" style="width:64px;height:28px;padding:3px 6px" type="number" name="page" min="1" max="<?= $totalPages ?>" placeholder="Page" required>
          <button class="page-btn" style="width:auto;padding:0 9px" type="submit">Go</button>
        </form>
      </div>
    </div>
  <?php endif; ?>
</div>
<style>[data-order-status-form] button:disabled { opacity:.45; cursor:not-allowed; }</style>
<script>
document.querySelectorAll('[data-order-status-form]').forEach((form) => {
  const select = form.querySelector('select[name="status"]');
  const save = form.querySelector('button[type="submit"]');
  if (!select || !save) return;
  const original = select.value;
  select.addEventListener('change', () => { save.disabled = select.value === original; });
});
</script>
<?php include __DIR__ . '/includes/footer.php'; ?>
