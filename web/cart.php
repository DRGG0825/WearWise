<?php
require __DIR__ . '/includes/layout.php';

$referrer = $_SERVER['HTTP_REFERER'] ?? '';
$referrerPath = (string) parse_url($referrer, PHP_URL_PATH);
$referrerQuery = (string) parse_url($referrer, PHP_URL_QUERY);
$referrerPage = basename($referrerPath);
$allowedBackPages = ['index.php', 'search.php', 'product.php', 'trending.php', 'wishlist.php', 'profile.php'];

if (in_array($referrerPage, $allowedBackPages, true)) {
  $_SESSION['cart_back_url'] = $referrerPage . ($referrerQuery !== '' ? '?' . $referrerQuery : '');
}

$_SESSION['cart_back_url'] ??= 'index.php';

page_head('Shopping bag');
?>
<main class="page">
  <p class="eyebrow">
    Your edit
  </p>
  <h1 class="page-title">
    Shopping bag
  </h1>
  <?php if (($_GET['error'] ?? '') === 'stock'): ?>
    <p class="notice" role="alert">Some selected items are unavailable or do not have enough stock. Please adjust your bag before checking out.</p>
  <?php elseif (($_GET['error'] ?? '') === 'checkout'): ?>
    <p class="notice" role="alert">We could not place your order. Please try again.</p>
  <?php endif; ?>
  <p class="page-subtitle">
    <?= cart_count() ?> pieces selected for your considered wardrobe.
  </p>
  <?php $lines = cart_lines(); ?>
  <div class="cart-layout">
    <section>
      <?php if ($lines): ?>
        <div class="cart-lines">
          <?php foreach ($lines as $line): $p = $line['product']; ?>
            <article class="cart-line">
              <?php product_art($p, '', $line['colour']); ?>
              <div>
                <h3>
                  <?= h($p['name']) ?>
                </h3>
                <p>
                  <?= h($line['colour']) ?> · Size <?= h($line['size']) ?>
                </p>
                <div class="cart-item-controls">
                <div class="quantity-control">
                  <form method="post" action="actions.php">
                    <input type="hidden" name="action" value="update_cart">
                    <input type="hidden" name="key" value="<?= h($line['key']) ?>">
                    <input type="hidden" name="change" value="-1">
                    <button type="submit">
                      −
                    </button>
                  </form>
                  <span>
                    <?= $line['quantity'] ?>
                  </span>
                  <form method="post" action="actions.php">
                    <input type="hidden" name="action" value="update_cart">
                    <input type="hidden" name="key" value="<?= h($line['key']) ?>">
                    <input type="hidden" name="change" value="1">
                    <button type="submit">
                      +
                    </button>
                  </form>
                </div>
                <form method="post" action="actions.php">
                  <input type="hidden" name="action" value="remove_cart">
                  <input type="hidden" name="key" value="<?= h($line['key']) ?>">
                  <button class="cart-remove" type="submit" aria-label="Remove <?= h($p['name']) ?>, <?= h($line['colour']) ?>, size <?= h($line['size']) ?> from bag">Delete</button>
                </form>
                </div>
              </div>
              <strong>
                <?= money($p['price'] * $line['quantity']) ?>
              </strong>
            </article>
          <?php endforeach; ?>
        </div>
      <?php else: ?>
        <div class="empty-state">
          <h2 class="section-title">
            Your bag is empty
          </h2>
          <p>
            Find pieces that earn a place in your wardrobe.
          </p>
          <a class="button" href="search.php">
            Browse pieces
          </a>
        </div>
      <?php endif; ?>
      <aside class="smart-bag">
        <strong>
          WearWise tip
        </strong>
        These items work well with the saved pieces in your wardrobe. Keep an eye on price history before you commit.
      </aside>
    </section>
    <aside class="summary-box">
      <h2>
        Order summary
      </h2>
      <div class="summary-row">
        <span>
          Subtotal
        </span>
        <strong>
          <?= money(cart_subtotal()) ?>
        </strong>
      </div>
      <div class="summary-row">
        <span>
          Estimated tax
        </span>
        <strong>
          <?= money(cart_tax()) ?>
        </strong>
      </div>
      <div class="summary-row">
        <span>
          Delivery
        </span>
        <strong>
          <?= delivery_fee() === 0.0 ? 'Free' : money(delivery_fee()) ?>
        </strong>
      </div>
      <div class="summary-row summary-total">
        <span>
          Total
        </span>
        <strong>
          <?= money(cart_total()) ?>
        </strong>
      </div>
      <?php if ($lines): ?>
        <a class="button" href="checkout.php">
          Checkout securely
        </a>
      <?php endif; ?>
      <p class="secure-copy">
        Secure checkout · Returns accepted within 30 days
      </p>
    </aside>
  </div>
</main>
<?php page_end(); ?>
