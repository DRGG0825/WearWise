<?php require __DIR__ . '/includes/layout.php'; require_signed_in(); if (cart_count() === 0) { header('Location: cart.php'); exit; } $addresses = user_addresses(); $paymentCards = simulated_payment_cards(); page_head('Checkout'); ?>
<main class="page">
  <div class="checkout-progress">
    <span>
      1 · Bag
    </span>
    <span>
      2 · Checkout
    </span>
    <span>
      3 · Complete
    </span>
  </div>
  <h1 class="page-title">
    Checkout
  </h1>
  <div class="checkout-layout">
    <form class="checkout-stack" method="post" action="actions.php" data-checkout-delivery data-subtotal="<?= cart_subtotal() ?>" data-tax="<?= cart_tax() ?>" data-standard-fee="<?= delivery_fee() ?>">
      <input type="hidden" name="action" value="place_order">
      <section class="checkout-box">
        <h2>
          Delivery address
        </h2>
        <?php if ($addresses): ?>
          <?php foreach ($addresses as $index => $address): ?>
            <label class="selected-address checkout-address-option">
              <input type="radio" name="address_id" value="<?= (int) $address['address_id'] ?>" <?= $index === 0 ? 'checked' : '' ?> required>
              <span><strong><?= h($address['contact_name']) ?></strong> · <?= h($address['phone']) ?><?php if ($address['is_default']): ?> <em class="address-default">Default</em><?php endif; ?><br><?php if (!empty($address['unit_number'])): ?><?= h($address['unit_number']) ?><br><?php endif; ?><?= h($address['address_line']) ?><br><?php if (!empty($address['address_line_2'])): ?><?= h($address['address_line_2']) ?><br><?php endif; ?><?= h($address['postcode'] . ' ' . $address['city'] . ', ' . $address['state']) ?>, Malaysia</span>
            </label>
          <?php endforeach; ?>
          <p><a class="address-link" href="addresses.php">Manage addresses</a></p>
        <?php else: ?>
          <p>No delivery address saved. <a class="address-link" href="addresses.php">Add an address</a> before placing your order.</p>
        <?php endif; ?>
      </section>
      <section class="checkout-box payment-section">
        <div class="payment-heading"><div><p class="payment-eyebrow">THE FINAL STEP</p><h2>Payment</h2><p>Choose how you would like to pay.</p></div></div>
        <div class="payment-grid">
          <label class="payment-option">
            <input class="payment-radio" type="radio" name="payment" value="card" <?= !$paymentCards ? 'disabled' : '' ?>>
            <span class="payment-option-body"><span class="payment-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 10h18M7 15h4"/></svg></span><span class="payment-option-copy"><strong>Card</strong><small>Choose a saved card</small></span><span class="payment-indicator" aria-hidden="true"></span></span>
          </label>
          <label class="payment-option">
            <input class="payment-radio" type="radio" name="payment" value="cash_on_delivery" checked>
            <span class="payment-option-body"><span class="payment-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><rect x="2.5" y="6" width="19" height="12" rx="2"/><circle cx="12" cy="12" r="2.5"/><path d="M6 9.5v5M18 9.5v5"/></svg></span><span class="payment-option-copy"><strong>Cash on delivery</strong><small>Pay when it arrives</small></span><span class="payment-indicator" aria-hidden="true"></span></span>
          </label>
        </div>
        <?php if ($paymentCards): ?>
          <div class="saved-card-picker" data-saved-card-picker>
            <div class="saved-card-heading"><label for="checkout-card">Saved card</label><a href="payment-cards.php">Manage cards ↗</a></div>
            <div class="saved-card-select"><select id="checkout-card" name="card_id"><?php foreach ($paymentCards as $card): ?><option value="<?= (int)$card['card_id'] ?>"><?= h($card['bank_name'] . ' · ' . $card['cardholder_name'] . ' · •••• ' . $card['last_four']) ?></option><?php endforeach; ?></select></div>
          </div>
        <?php else: ?><div class="payment-empty">No card saved yet. <a href="payment-cards.php">Add a card ↗</a></div><?php endif; ?>
        <?php if (isset($_GET['payment_error'])): ?><p class="notice" role="alert">Choose a valid payment method and card.</p><?php endif; ?>
      </section>
      <section class="checkout-box">
        <h2>
          Delivery preference
        </h2>
        <label>
          <input type="radio" name="delivery" value="standard" checked>
          Standard · <?= delivery_fee() === 0.0 ? 'Free' : money(delivery_fee()) ?> · 3–5 business days
        </label>
        <br>
        <br>
        <label>
          <input type="radio" name="delivery" value="express">
          Express · RM 18 · 1–2 business days
        </label>
      </section>
      <button class="button" type="submit" data-checkout-submit>
        Place order · <?= money(cart_total()) ?>
      </button>
    </form>
    <aside class="summary-box">
      <h2>
        Your bag
      </h2>
      <?php foreach (cart_lines() as $line): ?>
        <div class="summary-row">
          <span>
            <?= h($line['product']['name']) ?> × <?= $line['quantity'] ?>
          </span>
          <strong>
            <?= money($line['product']['price'] * $line['quantity']) ?>
          </strong>
        </div>
      <?php endforeach; ?>
      <div class="summary-row"><span>Subtotal</span><strong><?= money(cart_subtotal()) ?></strong></div>
      <div class="summary-row"><span>Estimated tax</span><strong><?= money(cart_tax()) ?></strong></div>
      <div class="summary-row"><span>Delivery</span><strong data-checkout-delivery-fee><?= delivery_fee() === 0.0 ? 'Free' : money(delivery_fee()) ?></strong></div>
      <div class="summary-row summary-total">
        <span>
          Total
        </span>
        <strong data-checkout-total>
          <?= money(cart_total()) ?>
        </strong>
      </div>
    </aside>
  </div>
</main>
<?php if (!$addresses || isset($_GET['address_required'])): ?>
  <div class="rating-success-modal" data-address-modal role="dialog" aria-modal="true" aria-labelledby="address-dialog-title">
    <div class="rating-success-card"><h2 id="address-dialog-title">Delivery address needed</h2><p>Please add or select a valid delivery address before placing your order.</p><p><a class="address-link" href="addresses.php">Add an address</a></p><button class="button-outline" type="button" data-close-address-modal>Continue browsing</button></div>
  </div>
<?php endif; ?>
<?php page_end(); ?>
