<?php require __DIR__ . '/includes/layout.php'; page_head('Sign in', true, false); ?>
<main class="auth-layout">
  <?php $authPanelMode = 'login'; require __DIR__ . '/includes/auth-panel.php'; ?>
  <section class="auth-form-wrap">
    <p class="eyebrow">
      Welcome back
    </p>
    <h1>
      Sign in to WearWise
    </h1>
    <p>
      Continue your personalised shopping journey.
    </p>
    <?php if (isset($_GET['error'])): ?>
      <p class="notice" role="alert">Email or password is not correct.</p>
    <?php endif; ?>
    <form class="form-stack" method="post" action="actions.php">
      <input type="hidden" name="action" value="login">
      <div class="form-field">
        <label for="email">
          EMAIL ADDRESS
        </label>
        <input id="email" type="email" name="email" autocomplete="email" required>
      </div>
      <div class="form-field">
        <label for="password">
          PASSWORD
        </label>
        <input id="password" type="password" name="password" autocomplete="current-password" required>
      </div>
      <button class="button" type="submit">
        Sign in
      </button>
    </form>
    <p class="form-note">
      New to WearWise?
      <a href="register.php">
        Create an account
      </a>
    </p>
  </section>
</main>
<?php page_end(true); ?>
