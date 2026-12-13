<?php require __DIR__ . '/includes/layout.php'; page_head('Create account', true, false); ?>
<main class="auth-layout">
  <?php $authPanelMode = 'register'; require __DIR__ . '/includes/auth-panel.php'; ?>
  <section class="auth-form-wrap">
    <p class="eyebrow">
      Create account
    </p>
    <h1>
      Join WearWise
    </h1>
    <p>
      Your personalised wardrobe starts here.
    </p>
    <?php if (isset($_GET['error'])): ?>
      <p class="notice" role="alert">
        <?= $_GET['error'] === 'password' ? 'Passwords do not match. Please try again.' : ($_GET['error'] === 'duplicate' ? 'This email already has an account.' : 'Please complete every field correctly.') ?>
      </p>
    <?php endif; ?>
    <form class="form-stack" method="post" action="actions.php" data-register-form>
      <input type="hidden" name="action" value="register">
      <div class="form-field">
        <label>
          FIRST NAME
        </label>
        <input name="first_name" required>
      </div>
      <div class="form-field">
        <label>
          LAST NAME
        </label>
        <input name="last_name" required>
      </div>
      <div class="form-field">
        <label>
          EMAIL ADDRESS
        </label>
        <input type="email" name="email" autocomplete="email" required>
      </div>
      <div class="form-field">
        <label>
          BIRTHDAY
        </label>
        <input id="birthday" type="date" name="birthday_date" max="<?= h((new DateTimeImmutable('today', new DateTimeZone('Asia/Kuala_Lumpur')))->format('Y-m-d')) ?>" autocomplete="bday" required>
        <small class="password-match-hint">Choose your birthday from the calendar. Only the month and day are saved.</small>
      </div>
      <div class="form-field">
        <label>
          PASSWORD
        </label>
        <input id="register-password" type="password" name="password" autocomplete="new-password" minlength="8" required>
      </div>
      <div class="form-field">
        <label>
          CONFIRM PASSWORD
        </label>
        <input id="confirm-password" type="password" name="confirm_password" autocomplete="new-password" minlength="8" required>
        <small class="password-match-hint" data-password-match-hint>Enter the same password again.</small>
      </div>
      <button class="button" type="submit">
        Create account &amp; choose my style →
      </button>
    </form>
    <p class="form-note">
      Already have an account?
      <a href="login.php">
        Sign in
      </a>
    </p>
  </section>
</main>
<?php page_end(true); ?>
