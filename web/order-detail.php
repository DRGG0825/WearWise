<?php
require __DIR__ . '/includes/layout.php';
$order = order_by_number($_GET['number'] ?? '');
if (!$order) { header('Location: orders.php'); exit; }
$ratingNotice = $_SESSION['rating_notice'] ?? null;
unset($_SESSION['rating_notice']);
$progressSteps = ['Processing' => 0, 'Packed' => 1, 'On its way' => 2, 'Delivered' => 3];
$progress = $progressSteps[$order['status']] ?? 0;
$progressMessages = [
  'Processing' => 'Your pieces are being prepared',
  'Packed' => 'Your pieces have been packed',
  'On its way' => 'Your pieces are on their way',
  'Delivered' => 'Your pieces have been delivered',
];
page_head('Order ' . $order['number']);
?>
<main class="page">
  <p class="page-subtitle">
    <a href="orders.php">
      ← Back to orders
    </a>
  </p>
  <div class="order-top" style="border:1px solid var(--line)">
    <div>
      <span>
        ORDER NUMBER
      </span>
      <strong>
        <?= h($order['number']) ?>
      </strong>
    </div>
    <div>
      <span>
        ORDER DATE
      </span>
      <strong>
        <?= h($order['date']) ?>
      </strong>
    </div>
    <div>
      <span>
        STATUS
      </span>
      <strong class="status">
        <?= h($order['status']) ?>
      </strong>
    </div>
    <strong>
      <?= money($order['total']) ?>
    </strong>
  </div>
  <?php if ($order['status'] === 'Delivered'): ?><p class="page-subtitle">Delivered: <?= $order['delivered_at'] ? h((new DateTimeImmutable($order['delivered_at'], new DateTimeZone('Asia/Kuala_Lumpur')))->format('d M Y, h:i A')) : 'Not recorded' ?></p><?php endif; ?>
  <p class="page-subtitle">Payment method: <?= h(match ($order['payment_method'] ?? null) { 'cash_on_delivery' => 'Cash on delivery', 'card' => 'Card', default => 'Not recorded' }) ?></p>
  <?php if ($order['delivery_fee'] !== null): ?>
    <p class="page-subtitle">Delivery: <?= h(ucfirst($order['delivery_method'])) ?> · <?= $order['delivery_fee'] == 0 ? 'Free' : money($order['delivery_fee']) ?></p>
  <?php endif; ?>
  <?php if (is_array($order['shipping_address'] ?? null)): $shipping = $order['shipping_address']; ?>
    <section class="checkout-box order-shipping"><h2>Delivery address</h2><p><strong><?= h($shipping['contact_name']) ?></strong> · <?= h($shipping['phone']) ?><br><?php if (!empty($shipping['unit_number'])): ?><?= h($shipping['unit_number']) ?><br><?php endif; ?><?= h($shipping['address_line']) ?><br><?php if (!empty($shipping['address_line_2'])): ?><?= h($shipping['address_line_2']) ?><br><?php endif; ?><?= h($shipping['postcode'] . ' ' . $shipping['city'] . ', ' . $shipping['state']) ?>, Malaysia</p></section>
  <?php endif; ?>
  <section class="delivery-card" style="max-width:none">
    <header>
      <div>
        <p class="eyebrow">
          Delivery progress
        </p>
        <h2>
          <?= h($progressMessages[$order['status']] ?? $progressMessages['Processing']) ?>
        </h2>
      </div>
      <strong class="status">
        <?= h($order['status']) ?>
      </strong>
    </header>
    <div class="progress-line">
      <div class="step done">
        <span class="dot">
        </span>
        Confirmed
      </div>
      <div class="step <?= $progress >= 1 ? 'done' : '' ?>">
        <span class="dot">
        </span>
        Packed
      </div>
      <div class="step <?= $progress >= 2 ? 'done' : '' ?>">
        <span class="dot">
        </span>
        On its way
      </div>
      <div class="step <?= $progress >= 3 ? 'done' : '' ?>">
        <span class="dot">
        </span>
        Delivered
      </div>
    </div>
  </section>
  <h2 class="section-title">
    Items in this order
  </h2>
  <section class="cart-lines">
      <?php foreach ($order['items'] as $line): $p = product_by_id($line['id']); $myRating = user_rating_for_order_item((int) $line['order_item_id']); ?>
      <article class="cart-line">
        <?php product_art($p, '', $line['colour']); ?>
        <div>
          <h3>
            <?= h($p['name']) ?>
          </h3>
          <p>
            <?= h($line['colour']) ?> · Size <?= h($line['size']) ?> · Qty <?= $line['quantity'] ?>
          </p>
          <?php if ($order['status'] === 'Delivered' && $myRating > 0): ?>
            <div class="rating-locked" aria-label="Your final rating: <?= $myRating ?> out of 5 stars">
              <span><?= str_repeat('★', $myRating) . str_repeat('☆', 5 - $myRating) ?></span>
              <div><strong>Your <?= $myRating ?>-star rating is saved</strong><small>Final rating · cannot be changed</small></div>
            </div>
          <?php elseif ($order['status'] === 'Delivered'): ?>
            <form class="rating-form" method="post" action="actions.php">
              <input type="hidden" name="action" value="rate_order_item">
              <input type="hidden" name="order_item_id" value="<?= (int) $line['order_item_id'] ?>">
              <input type="hidden" name="return" value="order-detail.php?number=<?= urlencode($order['number']) ?>">
              <span>Rate this piece · final submission</span>
              <?php for ($star = 1; $star <= 5; $star++): ?>
                <button type="submit" name="rating" value="<?= $star ?>" aria-label="Give <?= $star ?> stars" class="rating-choice"><i aria-hidden="true">★</i><b><?= $star ?></b></button>
              <?php endfor; ?>
            </form>
          <?php endif; ?>
        </div>
        <strong>
          <?= money($line['price'] * $line['quantity']) ?>
        </strong>
      </article>
    <?php endforeach; ?>
  </section>
</main>
<?php if ($ratingNotice): ?>
  <div class="rating-success-modal" data-rating-modal role="dialog" aria-modal="true" aria-labelledby="rating-success-title">
    <div class="rating-success-card">
      <span class="rating-success-stars"><?= str_repeat('★', (int) $ratingNotice['rating']) . str_repeat('☆', 5 - (int) $ratingNotice['rating']) ?></span>
      <h2 id="rating-success-title">Rating received</h2>
      <p>Thank you — your <?= (int) $ratingNotice['rating'] ?>-star rating has been saved successfully.</p>
      <small>This final rating cannot be changed.</small>
      <button class="button" type="button" data-close-rating-modal>Done</button>
    </div>
  </div>
<?php endif; ?>
<?php page_end(); ?>
