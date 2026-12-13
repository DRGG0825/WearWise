<?php
require __DIR__ . '/includes/layout.php';

page_head('Profile');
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
      <h2>
        <?= h($_SESSION['user']['name']) ?>
      </h2>
      <p>
        <?= h($_SESSION['user']['email']) ?>
      </p>
      <div class="account-facts">
        <span>
          Joined <?= h(date('d M Y', strtotime($_SESSION['user']['joined_on']))) ?>
        </span>
        <span>
          Birthday <?= h(date('d M', strtotime('2000-' . $_SESSION['user']['birthday_mmdd']))) ?>
        </span>
      </div>
      <nav class="account-nav" aria-label="Account sections">
        <a class="active" href="profile.php">
          <span>
            Account overview
          </span>
          <b>
            →
          </b>
        </a>
        <a href="orders.php">
          <span>
            Orders
          </span>
          <b>
            →
          </b>
        </a>
        <a href="addresses.php"><span>My Addresses</span><b>→</b></a>
        <a href="payment-cards.php"><span>My Payment Cards</span><b>→</b></a>
      </nav>
      <form class="logout-form" method="post" action="actions.php">
        <input type="hidden" name="action" value="logout">
        <button type="submit">
          Log out
        </button>
      </form>
    </aside>
    <section class="account-content">
      <header class="account-hero">
        <div>
          <p class="eyebrow">
            Account overview
          </p>
          <h1 class="profile-title">
            Hello, <?= h(trim($_SESSION['user']['first_name'] ?? '') ?: $_SESSION['user']['name']) ?>
          </h1>
          <p>
            Everything that makes your edit more personal, in one place.
          </p>
        </div>
        <a class="account-edit-link" href="preferences.php">
          Tune your style
          <span>
            ↗
          </span>
        </a>
      </header>
      <?php if (isset($_GET['updated'])): ?>
      <p class="notice notice-success" role="status">
        Your profile has been updated.
      </p>
      <?php endif; ?>
      <div class="stats">
        <a class="stat stat-link" href="orders.php">
          <strong>
            <?= count($_SESSION['orders']) ?>
          </strong>
          <span>
            Orders placed
          </span>
          <small>
            View history →
          </small>
        </a>
        <a class="stat stat-link" href="wishlist.php">
          <strong>
            <?= count($_SESSION['wishlist']) ?>
          </strong>
          <span>
            Saved pieces
          </span>
          <small>
            View saved pieces →
          </small>
        </a>
        <a class="stat stat-link" href="spending.php">
          <strong>
            RM <?= number_format(array_sum(array_column($_SESSION['orders'], 'total')), 0) ?>
          </strong>
          <span>
            Considered spending
          </span>
          <small>
            View payment details →
          </small>
        </a>
      </div>
      <form class="profile-box form-stack" method="post" action="actions.php">
        <input type="hidden" name="action" value="update_profile">
        <div class="profile-box-heading">
          <div>
            <p class="eyebrow">
              Your details
            </p>
            <h2>
              Personal details
            </h2>
          </div>
          <span>
            Private
          </span>
        </div>
        <div class="profile-grid">
          <div class="form-field">
            <label for="profile-first-name">FIRST NAME</label>
            <input id="profile-first-name" name="first_name" maxlength="150" value="<?= h($_SESSION['user']['first_name'] ?? '') ?>" placeholder="Enter your first name">
          </div>
          <div class="form-field">
            <label>
              FULL NAME
            </label>
            <input name="name" value="<?= h($_SESSION['user']['name']) ?>">
          </div>
          <div class="form-field">
            <label>
              EMAIL
            </label>
            <input type="email" name="email" value="<?= h($_SESSION['user']['email']) ?>">
          </div>
        </div>
        <button class="button" type="submit">
          Save changes
        </button>
      </form>
      <section class="profile-box style-signal-box">
        <div>
          <p class="eyebrow">
            Your edit
          </p>
          <h2>
            Your style signals
          </h2>
          <p>
            WearWise uses these to rank your most useful pieces first.
          </p>
        </div>
        <div>
          <div class="chips">
            <?php foreach ($_SESSION['user']['styles'] as $style): ?>
            <span class="chip">
              <?= h($style) ?>
            </span>
            <?php endforeach; ?>
          </div>
          <a class="text-action" href="preferences.php">
            Edit your preferences
            <span>
              →
            </span>
          </a>
        </div>
      </section>
      <form class="logout-mobile" method="post" action="actions.php">
        <input type="hidden" name="action" value="logout">
        <button class="button-outline" type="submit">
          Log out
        </button>
      </form>
    </section>
  </div>
</main>
<?php page_end(); ?>
