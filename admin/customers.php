<?php
require_once __DIR__ . '/db.php';

$activePage = 'customers';
$pageTitle = 'Customers';
$search = trim((string) ($_GET['search'] ?? ''));
$perPage = 10;
$page = max(1, (int) ($_GET['page'] ?? 1));
$totalCustomers = (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
$where = $search !== '' ? 'WHERE u.full_name LIKE :name OR u.email LIKE :email' : '';
$parameters = $search !== '' ? ['name' => '%' . $search . '%', 'email' => '%' . $search . '%'] : [];

$countStatement = $pdo->prepare("SELECT COUNT(*) FROM users u $where");
$countStatement->execute($parameters);
$matchingCustomers = (int) $countStatement->fetchColumn();
$totalPages = max(1, (int) ceil($matchingCustomers / $perPage));
$page = min($page, $totalPages);
$offset = ($page - 1) * $perPage;

$statement = $pdo->prepare("SELECT u.user_id, u.full_name, u.email, u.joined_on,
       COALESCE(t.order_count, 0) AS order_count,
       COALESCE(t.total_spent, 0) AS total_spent
    FROM users u
    LEFT JOIN (
      SELECT user_id, COUNT(*) AS order_count, SUM(total_amount) AS total_spent
      FROM orders GROUP BY user_id
    ) t ON t.user_id = u.user_id
    $where
    ORDER BY u.joined_on DESC, u.user_id DESC
    LIMIT $perPage OFFSET $offset");
$statement->execute($parameters);
$customers = $statement->fetchAll();
$pageLink = static fn(int $number): string => 'customers.php?' . http_build_query(array_filter([
    'search' => $search,
    'page' => $number,
], static fn($value) => $value !== ''));

include __DIR__ . '/includes/header.php';
?>
<div class="view-intro">
  <div class="view-intro-text">
    <span class="section-label">Management · Customers</span>
    <p>View customer membership details and order totals.</p>
  </div>
  <form method="get" action="customers.php" class="view-controls" style="display:flex;align-items:center;gap:8px;flex-wrap:wrap">
    <input class="select-control" type="search" name="search" value="<?= esc($search) ?>" placeholder="Search name or email" aria-label="Search customers by name or email">
    <button class="btn-secondary" type="submit">Search</button>
    <?php if ($search !== ''): ?><a class="btn-secondary" href="customers.php">Clear</a><?php endif; ?>
  </form>
</div>

<div class="card wide">
  <div class="card-header">
    <div><div class="card-label">Registered members</div><div class="card-title">Customers (<?= number_format($totalCustomers) ?>)</div></div>
  </div>
  <div style="overflow-x:auto">
    <table class="data-table">
      <thead><tr><th>Customer name</th><th>Email</th><th>Joined</th><th>Orders</th><th>Total spending</th></tr></thead>
      <tbody>
        <?php if (!$customers): ?>
          <tr><td colspan="5"><?= $search !== '' ? 'No customers match your search.' : 'No registered customers yet.' ?></td></tr>
        <?php else: foreach ($customers as $customer): ?>
          <tr>
            <td><strong><?= esc($customer['full_name']) ?></strong></td>
            <td><?= esc($customer['email']) ?></td>
            <td><?= $customer['joined_on'] ? esc(date('d M Y', strtotime($customer['joined_on']))) : 'Not recorded' ?></td>
            <td><?= number_format((int) $customer['order_count']) ?></td>
            <td><strong><?= esc(fmtRM($customer['total_spent'])) ?></strong></td>
          </tr>
        <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>
  <?php if ($matchingCustomers > 0): ?>
    <div class="table-footer" style="gap:12px;flex-wrap:wrap">
      <span class="table-info">Showing <?= $offset + 1 ?>–<?= min($offset + $perPage, $matchingCustomers) ?> of <?= number_format($matchingCustomers) ?> customers</span>
      <nav class="pagination" aria-label="Customer pages">
        <?php if ($page > 1): ?><a class="page-btn" href="<?= esc($pageLink($page - 1)) ?>" aria-label="Previous page">‹</a><?php endif; ?>
        <?php for ($p = max(1, $page - 2); $p <= min($totalPages, $page + 2); $p++): ?>
          <a class="page-btn <?= $p === $page ? 'active' : '' ?>" href="<?= esc($pageLink($p)) ?>" <?= $p === $page ? 'aria-current="page"' : '' ?>><?= $p ?></a>
        <?php endfor; ?>
        <?php if ($page < $totalPages): ?><a class="page-btn" href="<?= esc($pageLink($page + 1)) ?>" aria-label="Next page">›</a><?php endif; ?>
        <form method="get" action="customers.php" style="display:flex;align-items:center;gap:6px;margin-left:8px">
          <?php if ($search !== ''): ?><input type="hidden" name="search" value="<?= esc($search) ?>"><?php endif; ?>
          <label class="table-info" for="jump-customer-page">Go to</label>
          <input id="jump-customer-page" class="select-control" style="width:64px;height:28px;padding:3px 6px" type="number" name="page" min="1" max="<?= $totalPages ?>" required>
          <button class="page-btn" style="width:auto;padding:0 9px" type="submit">Go</button>
        </form>
      </nav>
    </div>
  <?php endif; ?>
</div>
<?php include __DIR__ . '/includes/footer.php'; ?>
