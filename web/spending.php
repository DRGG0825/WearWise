<?php require __DIR__ . '/includes/layout.php'; page_head('Spending details');

$orders = $_SESSION['orders'];
$totalSpent = array_sum(array_column($orders, 'total'));
$itemCount = array_sum(array_map(fn($order) => array_sum(array_column($order['items'], 'qty')), $orders));
?>
<main class="page spending-page">
  <p class="eyebrow">
    Payment history
  </p>
  <header class="spending-intro">
    <div>
      <h1 class="page-title">
        Considered spending
      </h1>
      <p class="page-subtitle">
        A clear record of every piece you chose, when you bought it, and what it cost.
      </p>
    </div>
    <a class="button-outline" href="orders.php">
      View orders
    </a>
  </header>
  <section class="spending-summary" aria-label="Spending summary">
    <div>
      <span>
        Order total
      </span>
      <strong>
        <?= money($totalSpent) ?>
      </strong>
    </div>
    <div>
      <span>
        Orders
      </span>
      <strong>
        <?= count($orders) ?>
      </strong>
    </div>
    <div>
      <span>
        Pieces chosen
      </span>
      <strong>
        <?= $itemCount ?>
      </strong>
    </div>
  </section>
  <section class="spending-list" aria-label="Payment details">
    <?php foreach ($orders as $order): ?>
    <article class="spending-order">
      <header class="spending-order-header">
        <div>
          <p class="eyebrow">
            Ordered on <?= h($order['date']) ?>
          </p>
          <h2>
            <?= h($order['number']) ?>
          </h2>
          <p>
            <?= count($order['items']) ?> style<?= count($order['items']) === 1 ? '' : 's' ?> · <?= array_sum(array_column($order['items'], 'qty')) ?> item<?= array_sum(array_column($order['items'], 'qty')) === 1 ? '' : 's' ?>
          </p>
        </div>
        <div class="spending-total">
          <span>
            Order total
          </span>
          <strong>
            <?= money($order['total']) ?>
          </strong>
          <em>
            <?= h($order['status']) ?>
          </em>
        </div>
      </header>
      <div class="spending-items">
        <?php foreach ($order['items'] as $item): $product = product_by_id($item['id']); ?>
        <div class="spending-item">
          <?php product_art($product, '', $item['colour']); ?>
          <div>
            <h3>
              <?= h($product['name']) ?>
            </h3>
            <p>
              <?= h($product['category']) ?> · Qty <?= (int) $item['qty'] ?>
            </p>
          </div>
          <strong>
            <?= money($item['price'] * $item['qty']) ?>
          </strong>
        </div>
        <?php endforeach; ?>
      </div>
      <?php if ($order['delivery_fee'] !== null): ?>
        <p>Delivery: <?= h(ucfirst($order['delivery_method'])) ?> · <?= $order['delivery_fee'] == 0 ? 'Free' : money($order['delivery_fee']) ?></p>
      <?php endif; ?>
      <p>Payment method: <?= h(match ($order['payment_method'] ?? null) { 'cash_on_delivery' => 'Cash on delivery', 'card' => 'Card', default => 'Not recorded' }) ?></p>
      <a class="text-action" href="order-detail.php?number=<?= urlencode($order['number']) ?>">
        Open order details
        <span>
          →
        </span>
      </a>
    </article>
    <?php endforeach; ?>
  </section>
</main>
<?php page_end(); ?>
