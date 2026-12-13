<?php
require __DIR__ . '/includes/layout.php';
require_signed_in();
$addresses = user_addresses();
$editing = null;
foreach ($addresses as $address) {
    if ((int) $address['address_id'] === (int) ($_GET['edit'] ?? 0)) $editing = $address;
}
$editing ??= ['address_id' => '', 'contact_name' => '', 'phone' => '+60', 'unit_number' => '', 'address_line' => '', 'address_line_2' => '', 'city' => '', 'postcode' => '', 'state' => '', 'is_default' => 0];
page_head('My Addresses');
?>
<main class="page account-page">
  <div class="account-layout">
    <aside class="account-sidebar account-panel">
      <div class="account-orbit"><div class="avatar"><?= h(strtoupper(substr($_SESSION['user']['name'], 0, 1))) ?></div></div>
      <p class="account-tier">WEARWISE MEMBER</p><h2><?= h($_SESSION['user']['name']) ?></h2><p><?= h($_SESSION['user']['email']) ?></p>
      <div class="account-facts">
        <span>Joined <?= h(date('d M Y', strtotime($_SESSION['user']['joined_on']))) ?></span>
        <span>Birthday <?= h(date('d M', strtotime('2000-' . $_SESSION['user']['birthday_mmdd']))) ?></span>
      </div>
      <nav class="account-nav" aria-label="Account sections">
        <a href="profile.php"><span>Account overview</span><b>→</b></a>
        <a href="orders.php"><span>Orders</span><b>→</b></a>
        <a class="active" href="addresses.php"><span>My Addresses</span><b>→</b></a>
        <a href="payment-cards.php"><span>My Payment Cards</span><b>→</b></a>
      </nav>
      <form class="logout-form" method="post" action="actions.php"><input type="hidden" name="action" value="logout"><button type="submit">Log out</button></form>
    </aside>
    <section class="account-content">
      <header class="account-hero"><div><p class="eyebrow">Delivery details</p><h1 class="profile-title">My Addresses</h1><p>Keep your delivery contacts and addresses in one place.</p></div></header>
      <?php if (isset($_GET['saved'])): ?><p class="notice notice-success" role="status">Your address has been saved.</p><?php endif; ?>
      <?php if (isset($_GET['error'])): ?><p class="notice" role="alert">Please check all fields. Enter 9–10 digits after +60 and a 5-digit postcode.</p><?php endif; ?>
      <div class="address-list">
        <?php foreach ($addresses as $address): ?>
        <article class="profile-box address-card">
          <div><strong><?= h($address['contact_name']) ?></strong> <span>· <?= h($address['phone']) ?></span><?php if ($address['is_default']): ?> <span class="address-default">Default</span><?php endif; ?>
          <p><?php if (!empty($address['unit_number'])): ?><?= h($address['unit_number']) ?><br><?php endif; ?><?= h($address['address_line']) ?><br><?php if (!empty($address['address_line_2'])): ?><?= h($address['address_line_2']) ?><br><?php endif; ?><?= h($address['postcode'] . ' ' . $address['city'] . ', ' . $address['state']) ?><br>Malaysia</p></div>
          <div class="address-actions"><a href="addresses.php?edit=<?= (int) $address['address_id'] ?>#address-form">Edit</a><?php if (!$address['is_default']): ?><form method="post" action="actions.php"><input type="hidden" name="action" value="default_address"><input type="hidden" name="address_id" value="<?= (int) $address['address_id'] ?>"><button type="submit">Set as default</button></form><?php endif; ?></div>
        </article>
        <?php endforeach; ?>
      </div>
      <form id="address-form" class="profile-box form-stack" method="post" action="actions.php">
        <input type="hidden" name="action" value="save_address"><input type="hidden" name="address_id" value="<?= h((string) $editing['address_id']) ?>">
        <div class="profile-box-heading"><div><p class="eyebrow">Delivery contact</p><h2><?= $editing['address_id'] ? 'Edit address' : 'Add a new address' ?></h2></div></div>
        <div class="profile-grid">
          <div class="form-field"><label for="contact-name">CONTACT NAME</label><input id="contact-name" name="contact_name" maxlength="150" required value="<?= h($editing['contact_name']) ?>"></div>
          <div class="form-field"><label for="address-phone">PHONE NUMBER</label><div class="phone-input"><span aria-hidden="true">+60</span><input id="address-phone" name="phone_number" type="tel" inputmode="numeric" required pattern="[0-9]{9,10}" minlength="9" maxlength="10" title="Enter 9–10 digits after +60" aria-describedby="phone-hint" value="<?= h(str_starts_with($editing['phone'], '+60') ? substr($editing['phone'], 3) : $editing['phone']) ?>"></div><small id="phone-hint">+60 is fixed. Enter 9–10 digits after the prefix.</small></div>
        </div>
        <div class="form-field"><label for="unit-number">UNIT NUMBER</label><input id="unit-number" name="unit_number" maxlength="100" value="<?= h((string) ($editing['unit_number'] ?? '')) ?>"><small>Optional</small></div>
        <div class="form-field"><label for="address-line">ADDRESS LINE 1</label><input id="address-line" name="address_line" maxlength="255" required value="<?= h($editing['address_line']) ?>"></div>
        <div class="form-field"><label for="address-line-2">ADDRESS LINE 2</label><input id="address-line-2" name="address_line_2" maxlength="255" value="<?= h((string) ($editing['address_line_2'] ?? '')) ?>"><small>Optional</small></div>
        <div class="profile-grid">
          <div class="form-field"><label for="address-city">CITY</label><input id="address-city" name="city" maxlength="100" required value="<?= h($editing['city']) ?>"></div>
          <div class="form-field"><label for="address-postcode">POSTCODE</label><input id="address-postcode" name="postcode" inputmode="numeric" pattern="[0-9]{5}" maxlength="5" required value="<?= h($editing['postcode']) ?>"></div>
        </div>
        <div class="form-field"><label for="address-state">STATE / FEDERAL TERRITORY</label><select id="address-state" name="state" required><option value="">Select a state</option><?php foreach (malaysia_states() as $state): ?><option value="<?= h($state) ?>" <?= $state === $editing['state'] ? 'selected' : '' ?>><?= h($state) ?></option><?php endforeach; ?></select></div>
        <label><input type="checkbox" name="is_default" value="1" <?= $editing['is_default'] ? 'checked' : '' ?>> Set as default address</label>
        <div class="button-row address-form-buttons"><button class="button" type="submit">Save address</button><?php if ($editing['address_id']): ?><a class="button-outline" href="addresses.php">Cancel editing</a><?php endif; ?></div>
      </form>
    </section>
  </div>
</main>
<?php page_end(); ?>
