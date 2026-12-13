<?php
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/includes/price_observation.php';
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $id = filter_var($_POST['product_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $action = (string) ($_POST['action'] ?? '');
    try {
        if ($id === false) throw new RuntimeException('Invalid product.');
        if (!in_array($action, ['clearance_save', 'clearance_disable'], true)) throw new RuntimeException('Invalid action.');
        $pdo->beginTransaction();
        $lock = $pdo->prepare('SELECT product_id FROM products WHERE product_id = ? FOR UPDATE');
        $lock->execute([$id]);
        if (!$lock->fetchColumn()) throw new RuntimeException('Product not found.');
        $before = current_effective_price($pdo, $id);
        record_effective_price($pdo, $id, $before['price'], $before['reason'], $before['promotional'], true);
        if ($action === 'clearance_save') {
            $pct = filter_var($_POST['discount_percent'] ?? null, FILTER_VALIDATE_FLOAT);
            $start = (string) ($_POST['start_date'] ?? '');
            $end = (string) ($_POST['end_date'] ?? '');
            $reason = trim((string)($_POST['change_reason'] ?? ''));
            $validDate = static function (string $value): bool {
                $date = DateTime::createFromFormat('!Y-m-d', $value);
                return $date && $date->format('Y-m-d') === $value;
            };
            if ($pct === false || $pct <= 0 || $pct >= 100 || !$validDate($start) || !$validDate($end) || $end < $start || $reason === '' || mb_strlen($reason) > 255) throw new RuntimeException('Invalid clearance details.');
            $stmt = $pdo->prepare('INSERT INTO product_clearance (product_id,discount_percent,start_date,end_date,is_active,reason) VALUES (?,?,?,?,1,?) ON DUPLICATE KEY UPDATE discount_percent=VALUES(discount_percent),start_date=VALUES(start_date),end_date=VALUES(end_date),is_active=1,reason=VALUES(reason)');
            $stmt->execute([$id,$pct,$start,$end,$reason]);
            setFlash('Clearance saved. The larger discount applies when a site event overlaps.');
        } elseif ($action === 'clearance_disable') {
            $pdo->prepare('UPDATE product_clearance SET is_active=0 WHERE product_id=?')->execute([$id]);
            setFlash('Clearance disabled.');
        }
        $after = current_effective_price($pdo, $id);
        record_effective_price($pdo, $id, $after['price'], $after['reason'], $after['promotional'], false, $before);
        $pdo->commit();
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('Admin clearance: ' . $error->getMessage());
        setFlash('Could not save clearance. Check the product, dates and discount.');
    }
    $returnPages = [];
    foreach (['clearance_page', 'campaign_page', 'slow_page'] as $key) {
        if (isset($_GET[$key]) && is_scalar($_GET[$key])) $returnPages[$key] = max(1, (int)$_GET[$key]);
    }
    if (isset($_GET['q']) && is_string($_GET['q']) && trim($_GET['q']) !== '') $returnPages['q'] = mb_substr(trim($_GET['q']), 0, 150);
    header('Location: clearance.php' . ($returnPages ? '?' . http_build_query($returnPages) : ''));
    exit;
}
$activePage = 'clearance';
$pageTitle = 'Campaigns & inventory';
$campaigns = $pdo->query('SELECT campaign_name, start_date, end_date, discount_percent, active FROM campaigns ORDER BY start_date DESC')->fetchAll();
$products = $pdo->query('SELECT p.product_id, p.product_name, p.base_price, pc.discount_percent, pc.start_date, pc.end_date, pc.is_active, pc.reason FROM products p JOIN product_details d ON d.product_id=p.product_id LEFT JOIN product_clearance pc ON pc.product_id=p.product_id WHERE d.is_active=1 ORDER BY p.product_name')->fetchAll();
$slow = $pdo->query('SELECT p.product_name, p.base_price, COALESCE(s.stock, 0) AS stock, x.last_sold FROM products p JOIN product_details d ON d.product_id=p.product_id LEFT JOIN (SELECT sku.product_id, SUM(sku.stock_quantity) AS stock FROM stock_keeping_unit sku JOIN product_details details ON details.product_id=sku.product_id WHERE JSON_CONTAINS(details.colours_json, JSON_QUOTE(sku.color))=1 GROUP BY sku.product_id) s ON s.product_id = p.product_id LEFT JOIN (SELECT sku.product_id, MAX(o.order_date) AS last_sold FROM orders o JOIN order_items oi ON oi.order_id = o.order_id JOIN stock_keeping_unit sku ON sku.sku_id = oi.sku_id GROUP BY sku.product_id) x ON x.product_id = p.product_id WHERE d.is_active=1 AND COALESCE(s.stock, 0) > 0 AND (x.last_sold IS NULL OR x.last_sold < DATE_SUB(NOW(), INTERVAL 30 DAY)) ORDER BY x.last_sold, p.product_name')->fetchAll();
$search = isset($_GET['q']) && is_string($_GET['q']) ? trim(mb_substr($_GET['q'], 0, 150)) : '';
if ($search !== '') {
    $products = array_values(array_filter($products, static fn($row) => mb_stripos($row['product_name'], $search) !== false));
    $campaigns = array_values(array_filter($campaigns, static fn($row) => mb_stripos($row['campaign_name'], $search) !== false));
    $slow = array_values(array_filter($slow, static fn($row) => mb_stripos($row['product_name'], $search) !== false));
}
$pageSizes = 10;
$pageTotals = ['clearance_page' => count($products), 'campaign_page' => count($campaigns), 'slow_page' => count($slow)];
$pages = [];
foreach ($pageTotals as $key => $total) {
    $maxPage = max(1, (int)ceil($total / $pageSizes));
    $pages[$key] = min($maxPage, max(1, (int)($_GET[$key] ?? 1)));
}
$products = array_slice($products, ($pages['clearance_page'] - 1) * $pageSizes, $pageSizes);
$campaigns = array_slice($campaigns, ($pages['campaign_page'] - 1) * $pageSizes, $pageSizes);
$slow = array_slice($slow, ($pages['slow_page'] - 1) * $pageSizes, $pageSizes);
function campaign_pagination(string $key, string $label, array $pages, array $totals, int $size, string $search): void
{
    $page = $pages[$key]; $total = $totals[$key]; $maxPage = max(1, (int)ceil($total / $size));
    $first = $total ? ($page - 1) * $size + 1 : 0; $last = min($page * $size, $total);
    $url = static function (int $target) use ($pages, $key, $search): string { $params = $pages; $params[$key] = $target; if ($search !== '') $params['q'] = $search; return 'clearance.php?' . http_build_query($params) . '#' . $key; };
    $start = max(1, $page - 2); $end = min($maxPage, $page + 2);
    ?>
    <nav class="table-footer" aria-label="<?= esc($label) ?> pages"><span class="table-info">Showing <?= $first ?>–<?= $last ?> of <?= $total ?></span><div class="pagination" style="flex-wrap:wrap">
    <?php if ($page > 1): ?><a class="page-btn" style="text-decoration:none" href="<?= esc($url($page-1)) ?>" aria-label="Previous page">‹</a><?php endif; ?>
    <?php if ($start > 1): ?><a class="page-btn" style="text-decoration:none" href="<?= esc($url(1)) ?>">1</a><?php if ($start > 2): ?><span>…</span><?php endif; ?><?php endif; ?>
    <?php for ($p=$start; $p<=$end; $p++): ?><a class="page-btn <?= $p === $page ? 'active' : '' ?>" style="text-decoration:none" href="<?= esc($url($p)) ?>" <?= $p === $page ? 'aria-current="page"' : '' ?>><?= $p ?></a><?php endfor; ?>
    <?php if ($end < $maxPage): ?><?php if ($end < $maxPage-1): ?><span>…</span><?php endif; ?><a class="page-btn" style="text-decoration:none" href="<?= esc($url($maxPage)) ?>"><?= $maxPage ?></a><?php endif; ?>
    <?php if ($page < $maxPage): ?><a class="page-btn" style="text-decoration:none" href="<?= esc($url($page+1)) ?>" aria-label="Next page">›</a><?php endif; ?>
    <form method="get" action="clearance.php#<?= esc($key) ?>" style="display:flex;align-items:center;gap:6px;margin-left:8px"><?php foreach ($pages as $otherKey => $otherPage): if ($otherKey !== $key): ?><input type="hidden" name="<?= esc($otherKey) ?>" value="<?= (int)$otherPage ?>"><?php endif; endforeach; ?><input type="hidden" name="q" value="<?= esc($search) ?>"><label class="table-info" for="jump-<?= esc($key) ?>">Go to</label><input class="select-control" id="jump-<?= esc($key) ?>" style="width:64px;height:28px;padding:3px 6px" type="number" name="<?= esc($key) ?>" min="1" max="<?= $maxPage ?>" placeholder="Page" required><button class="page-btn" style="width:auto;padding:0 9px" type="submit">Go</button></form>
    </div></nav>
    <?php
}
include __DIR__ . '/includes/header.php';
?>
<div class="view-intro"><div class="view-intro-text"><span class="section-label">Management · Promotions</span><p>Set a dated clearance discount for a product. When a site event overlaps, the larger discount applies; discounts are not stacked.</p></div></div>
<form method="get" action="clearance.php" class="product-search-wrap" data-campaign-search><label for="campaign-search">SEARCH CAMPAIGNS &amp; INVENTORY</label><div class="product-search-field"><svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><circle cx="10.5" cy="10.5" r="6.5"></circle><path d="m15.5 15.5 4 4"></path></svg><input id="campaign-search" name="q" type="search" maxlength="150" value="<?= esc($search) ?>" placeholder="Search products or campaigns" autocomplete="off"><button type="submit" class="btn-secondary">Search</button></div><p data-campaign-search-status aria-live="polite">Search as you type.</p></form>
<div id="clearance_page" class="card wide" style="margin-bottom:24px"><div class="card-title">Product clearance</div><table class="data-table"><thead><tr><th>Product</th><th>Base price</th><th>Clearance</th></tr></thead><tbody>
<?php foreach ($products as $product): ?><tr><td><?= esc($product['product_name']) ?></td><td><?= esc(fmtRM($product['base_price'])) ?></td><td><form method="post" style="display:flex;flex-wrap:wrap;gap:8px" data-clearance-form><input type="hidden" name="csrf" value="<?= esc($_SESSION['admin_csrf']) ?>"><input type="hidden" name="product_id" value="<?= (int)$product['product_id'] ?>"><input class="select-control" type="number" name="discount_percent" min="0.01" max="99.99" step="0.01" value="<?= esc($product['discount_percent'] ?? '10') ?>" aria-label="Discount percent" required><input class="select-control" type="date" name="start_date" value="<?= esc($product['start_date'] ?? date('Y-m-d')) ?>" aria-label="Start date" required><input class="select-control" type="date" name="end_date" value="<?= esc($product['end_date'] ?? date('Y-m-d')) ?>" aria-label="End date" required><input class="select-control" type="text" name="change_reason" maxlength="255" value="<?= esc($product['reason'] ?? '') ?>" placeholder="Reason for clearance" aria-label="Reason for clearance" required><button class="btn-secondary" name="action" value="clearance_save" disabled>Save</button><?php if ($product['is_active'] ?? false): ?><button class="btn-secondary" name="action" value="clearance_disable" formnovalidate>Disable</button><?php endif; ?></form></td></tr><?php endforeach; ?></tbody></table><?php campaign_pagination('clearance_page', 'Product clearance', $pages, $pageTotals, $pageSizes, $search); ?></div>
<div id="campaign_page" class="card wide"><div class="card-header"><div><div class="card-label">Promotions</div><div class="card-title">Campaigns</div></div></div><table class="data-table"><thead><tr><th>Campaign</th><th>Start</th><th>End</th><th>Discount</th><th>Enabled</th></tr></thead><tbody><?php foreach ($campaigns as $campaign): ?><tr><td><?= esc($campaign['campaign_name']) ?></td><td><?= esc($campaign['start_date']) ?></td><td><?= esc($campaign['end_date']) ?></td><td><?= esc($campaign['discount_percent']) ?>%</td><td><?= $campaign['active'] ? 'Yes' : 'No' ?></td></tr><?php endforeach; ?></tbody></table><?php campaign_pagination('campaign_page', 'Campaigns', $pages, $pageTotals, $pageSizes, $search); ?></div>
<div id="slow_page" class="card wide" style="margin-top:24px"><div class="card-header"><div><div class="card-label">Inventory</div><div class="card-title">No recorded sale in 30 days</div></div></div><table class="data-table"><thead><tr><th>Product</th><th>Base price</th><th>Stock</th><th>Last sale</th></tr></thead><tbody><?php foreach ($slow as $product): ?><tr><td><?= esc($product['product_name']) ?></td><td><?= esc(fmtRM($product['base_price'])) ?></td><td><?= (int) $product['stock'] ?></td><td><?= esc($product['last_sold'] ?: 'No sale recorded') ?></td></tr><?php endforeach; ?></tbody></table><?php campaign_pagination('slow_page', 'Inventory', $pages, $pageTotals, $pageSizes, $search); ?></div>
<style>[data-clearance-form] button[value="clearance_save"]:disabled { opacity:.45; cursor:not-allowed; }</style>
<script>
(() => {
  const fields = ['discount_percent', 'start_date', 'end_date', 'change_reason'];
  const drafts = new Map();
  const formValues = (form) => Object.fromEntries(fields.map((name) => [name, form.elements[name].value]));
  const updateSave = (form) => {
    const save = form.querySelector('button[value="clearance_save"]');
    const changed = fields.some((name) => form.elements[name].value !== form.elements[name].defaultValue);
    save.disabled = !changed;
    const id = form.elements.product_id.value;
    if (changed) drafts.set(id, formValues(form)); else drafts.delete(id);
  };
  ['input', 'change'].forEach((eventName) => document.addEventListener(eventName, (event) => {
    const form = event.target.closest('form[data-clearance-form]');
    if (form && fields.includes(event.target.name)) updateSave(form);
  }));
  const searchForm = document.querySelector('[data-campaign-search]');
  const input = searchForm.querySelector('input[name="q"]');
  const status = searchForm.querySelector('[data-campaign-search-status]');
  let controller;
  input.addEventListener('input', async () => {
    if (controller) controller.abort();
    controller = new AbortController();
    const activeController = controller;
    const url = new URL(searchForm.action, window.location.href);
    if (input.value.trim()) url.searchParams.set('q', input.value.trim());
    status.textContent = 'Searching…';
    try {
      const response = await fetch(url, { signal: activeController.signal, credentials: 'same-origin', cache: 'no-store' });
      if (!response.ok) throw new Error('Search failed');
      const html = await response.text();
      if (activeController.signal.aborted) return;
      const page = new DOMParser().parseFromString(html, 'text/html');
      const ids = ['clearance_page', 'campaign_page', 'slow_page'];
      const replacements = ids.map((id) => [document.getElementById(id), page.getElementById(id)]);
      if (replacements.some(([current, next]) => !current || !next)) throw new Error('Search response incomplete');
      replacements.forEach(([current, next]) => current.replaceWith(next));
      document.querySelectorAll('[data-clearance-form]').forEach((form) => {
        const draft = drafts.get(form.elements.product_id.value);
        if (draft) { fields.forEach((name) => { form.elements[name].value = draft[name]; }); updateSave(form); }
      });
      history.replaceState(null, '', url);
      status.textContent = 'Search results updated.';
    } catch (error) {
      if (error.name !== 'AbortError') status.textContent = 'Search unavailable. Press Search to retry.';
    }
  });
})();
</script>
<?php include __DIR__ . '/includes/footer.php'; ?>
