<?php
require __DIR__ . '/includes/layout.php';
require_signed_in();
$_SESSION['payment_csrf'] ??= bin2hex(random_bytes(32));
$cards = simulated_payment_cards();
page_head('My Payment Cards');
?>
<main class="page account-page">
  <div class="account-layout">
    <aside class="account-sidebar account-panel">
      <div class="account-orbit"><div class="avatar"><?= h(strtoupper(substr($_SESSION['user']['name'], 0, 1))) ?></div></div>
      <p class="account-tier">WEARWISE MEMBER</p><h2><?= h($_SESSION['user']['name']) ?></h2><p><?= h($_SESSION['user']['email']) ?></p>
      <div class="account-facts"><span>Joined <?= h(date('d M Y', strtotime($_SESSION['user']['joined_on']))) ?></span><span>Birthday <?= h(date('d M', strtotime('2000-' . $_SESSION['user']['birthday_mmdd']))) ?></span></div>
      <nav class="account-nav" aria-label="Account sections"><a href="profile.php"><span>Account overview</span><b>→</b></a><a href="orders.php"><span>Orders</span><b>→</b></a><a href="addresses.php"><span>My Addresses</span><b>→</b></a><a class="active" href="payment-cards.php"><span>My Payment Cards</span><b>→</b></a></nav>
      <form class="logout-form" method="post" action="actions.php"><input type="hidden" name="action" value="logout"><button type="submit">Log out</button></form>
    </aside>
    <section class="account-content">
      <header class="account-hero"><div><p class="eyebrow">Payment details</p><h1 class="profile-title">My Payment Cards</h1><p>Save up to two cards for checkout.</p></div></header>
      <?php if (isset($_GET['saved'])): ?><p class="notice notice-success" role="status">Your card has been saved.</p><?php endif; ?>
      <?php if (isset($_GET['deleted'])): ?><p class="notice notice-success" role="status">Your card has been removed.</p><?php endif; ?>
      <?php if (isset($_GET['error'])): ?><p class="notice" role="alert"><?= ($_GET['error'] === 'limit') ? 'You can save up to two cards.' : 'Unable to save the card. Check the details and try again.' ?></p><?php endif; ?>
      <div class="address-list">
        <?php foreach ($cards as $card): ?><article class="profile-box address-card"><div><strong><?= h($card['bank_name']) ?></strong><p><?= h($card['cardholder_name']) ?> · •••• <?= h($card['last_four']) ?></p></div><div class="address-actions"><form method="post" action="actions.php"><input type="hidden" name="action" value="delete_simulated_card"><input type="hidden" name="csrf" value="<?= h($_SESSION['payment_csrf']) ?>"><input type="hidden" name="card_id" value="<?= (int)$card['card_id'] ?>"><button type="submit">Remove</button></form></div></article><?php endforeach; ?>
      </div>
      <?php if (count($cards) < 2): ?>
      <form class="profile-box form-stack" method="post" action="actions.php" data-simulated-card-form>
        <input type="hidden" name="action" value="save_simulated_card"><input type="hidden" name="csrf" value="<?= h($_SESSION['payment_csrf']) ?>"><input type="hidden" name="last_four" value="" data-card-last-four>
        <div class="profile-box-heading"><div><p class="eyebrow">Payment details</p><h2>Add a card</h2></div></div>
        <div class="form-field"><label for="cardholder-name">CARDHOLDER NAME</label><input id="cardholder-name" name="cardholder_name" maxlength="150" required></div>
        <div class="form-field"><label for="card-bank">BANK</label><select id="card-bank" name="bank_name" required><option value="">Select a bank</option><?php foreach (['Maybank','CIMB Bank','Public Bank','RHB Bank','Hong Leong Bank'] as $bank): ?><option value="<?= h($bank) ?>"><?= h($bank) ?></option><?php endforeach; ?></select></div>
        <div class="form-field"><label for="test-card-number">12-DIGIT CARD NUMBER</label><input id="test-card-number" type="text" inputmode="numeric" pattern="[0-9]{12}" minlength="12" maxlength="12" autocomplete="off" required><small>Only the last four digits are saved.</small></div>
        <div class="form-field"><label for="test-security-code">3-DIGIT SECURITY CODE</label><input id="test-security-code" type="password" inputmode="numeric" pattern="[0-9]{3}" minlength="3" maxlength="3" autocomplete="off" required><small>This code is not stored or sent to the server.</small></div>
        <button class="button" type="submit">Save card</button>
      </form>
      <script>
        document.querySelector('[data-simulated-card-form]').addEventListener('submit', (event) => {
          const form = event.currentTarget;
          const number = form.querySelector('#test-card-number').value;
          const code = form.querySelector('#test-security-code').value;
          if (!/^[0-9]{12}$/.test(number) || !/^[0-9]{3}$/.test(code)) { event.preventDefault(); return; }
          form.querySelector('[data-card-last-four]').value = number.slice(-4);
        });
      </script>
      <?php else: ?><p>Two cards saved. Remove one to add another.</p><?php endif; ?>
    </section>
  </div>
</main>
<?php page_end(); ?>
