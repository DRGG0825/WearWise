<?php
require __DIR__ . '/includes/layout.php';
$order = order_by_number($_SESSION['last_order'] ?? '') ?? ($_SESSION['orders'][0] ?? null);
if (!$order) { header('Location: orders.php'); exit; }
$orderDate = new DateTimeImmutable($order['date'], new DateTimeZone('Asia/Kuala_Lumpur'));
$express = ($order['delivery_method'] ?? 'standard') === 'express';
$earliest = $orderDate->modify($express ? '+1 weekday' : '+3 weekdays');
$latest = $orderDate->modify($express ? '+2 weekdays' : '+5 weekdays');
page_head('Order confirmed');
?>
<main class="page success-page">
  <div class="success-icon">
    ✓
  </div>
  <h1>
    Your order is confirmed
  </h1>
  <p>
    Thank you for choosing with intention. You can track this order in your account.
  </p>
  <section class="delivery-card">
    <header>
      <div>
        <small>
          ORDER NUMBER
        </small>
        <h2>
          <?= h($order['number']) ?>
        </h2>
      </div>
      <strong>
        <?= money($order['total']) ?>
      </strong>
    </header>
    <div class="progress-line">
      <div class="step done">
        <span class="dot">
        </span>
        Confirmed
      </div>
      <div class="step">
        <span class="dot">
        </span>
        Packed
      </div>
      <div class="step">
        <span class="dot">
        </span>
        On its way
      </div>
      <div class="step">
        <span class="dot">
        </span>
        Delivered
      </div>
    </div>
    <p>
      Estimated delivery:
      <strong>
        <?= h($earliest->format('j M') . ' – ' . $latest->format('j M Y')) ?>
      </strong>
    </p>
  </section>
  <div class="button-row" style="justify-content:center">
    <a class="button" href="orders.php">
      View order
    </a>
    <a class="button-outline" href="index.php">
      Keep browsing
    </a>
  </div>
</main>
<?php page_end(); ?>
