<?php
require __DIR__ . '/includes/layout.php';

page_head('Orders');
?>
<main class="page account-page">
  <div class="account-layout">
    <aside class="account-sidebar account-panel">
      <div class="account-orbit">
        <div class="avatar">
          <?= h(strtoupper(substr($_SESSION['user']['name'], 0, 1))) ?>
        </div>
      </div>

      <p class="account-tier">WEARWISE MEMBER</p>
      <h2><?= h($_SESSION['user']['name']) ?></h2>
      <p><?= h($_SESSION['user']['email']) ?></p>

      <div class="account-facts">
        <span>Joined <?= h(date('d M Y', strtotime($_SESSION['user']['joined_on']))) ?></span>
        <span>Birthday <?= h(date('d M', strtotime('2000-' . $_SESSION['user']['birthday_mmdd']))) ?></span>
      </div>

      <nav class="account-nav" aria-label="Account sections">
        <a href="profile.php"><span>Account overview</span><b>→</b></a>
        <a class="active" href="orders.php"><span>Orders</span><b>→</b></a>
        <a href="addresses.php"><span>My Addresses</span><b>→</b></a>
        <a href="payment-cards.php"><span>My Payment Cards</span><b>→</b></a>
      </nav>

      <form class="logout-form" method="post" action="actions.php">
        <input type="hidden" name="action" value="logout">
        <button type="submit">Log out</button>
      </form>
    </aside>

    <section class="account-content">
      <header class="account-hero">
        <div>
          <p class="eyebrow">Purchase history</p>
          <h1 class="profile-title">Your orders</h1>
          <p>Every item you chose, together with its latest delivery status.</p>
        </div>
        <a class="account-edit-link" href="spending.php">Payment details <span>↗</span></a>
      </header>

      <div class="tab-row" data-order-tabs>
        <button class="pill active" type="button" data-tab-target="all">All orders</button>
        <button class="pill" type="button" data-tab-target="processing">Processing</button>
        <button class="pill" type="button" data-tab-target="packed">Packed</button>
        <button class="pill" type="button" data-tab-target="on its way">On its way</button>
        <button class="pill" type="button" data-tab-target="delivered">Delivered</button>
      </div>

      <section class="orders-list account-orders-list">
        <?php if ($_SESSION['orders']): ?>
          <?php foreach ($_SESSION['orders'] as $order): ?>
            <?php $first = $order['items'][0]; ?>
            <?php $product = product_by_id($first['id']); ?>
            <article class="order-card" data-tab-item="<?= strtolower($order['status']) ?>">
              <header class="order-top">
                <div>
                  <span>ORDER PLACED</span>
                  <strong><?= h($order['date']) ?></strong>
                </div>
                <div>
                  <span>TOTAL</span>
                  <strong><?= money($order['total']) ?></strong>
                </div>
                <div>
                  <span>STATUS</span>
                  <strong class="status"><?= h($order['status']) ?></strong>
                  <?php if ($order['status'] === 'Delivered'): ?><small>Delivered: <?= $order['delivered_at'] ? h((new DateTimeImmutable($order['delivered_at'], new DateTimeZone('Asia/Kuala_Lumpur')))->format('d M Y, h:i A')) : 'Not recorded' ?></small><?php endif; ?>
                </div>
                <a class="button-outline" href="order-detail.php?number=<?= urlencode($order['number']) ?>">
                  View order
                </a>
              </header>
              <div class="order-product">
                <?php product_art($product, '', $first['colour']); ?>
                <div>
                  <h2><?= h($product['name']) ?></h2>
                  <p>Order <?= h($order['number']) ?> · <?= count($order['items']) ?> item(s)</p>
                </div>
              </div>
            </article>
          <?php endforeach; ?>
        <?php else: ?>
          <div class="empty-state" data-orders-empty>
            <h2 class="section-title">No orders yet</h2>
            <p>Your future purchases will appear here.</p>
            <a class="button" href="search.php">Explore pieces</a>
          </div>
        <?php endif; ?>
      </section>
      <?php if ($_SESSION['orders']): ?>
        <p class="empty-state" data-orders-filter-empty hidden>No orders in this status yet.</p>
        <nav class="listing-pagination" data-orders-pagination aria-label="Order pages" hidden></nav>
      <?php endif; ?>
    </section>
  </div>
</main>
<?php page_end(); ?>
