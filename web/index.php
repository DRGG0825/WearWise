<?php
require __DIR__ . '/includes/layout.php';

$campaign = active_campaign();
$visibleProducts = array_filter($products, 'product_is_active');
uasort($visibleProducts, static function (array $left, array $right): int {
    $byMatch = (int)($right['match'] ?? 0) <=> (int)($left['match'] ?? 0);
    return $byMatch !== 0 ? $byMatch : (int)$left['id'] <=> (int)$right['id'];
});
$picks = array_slice($visibleProducts, 0, 4, true);
$heroProducts = array_values(array_slice($visibleProducts, 0, 2, true));

page_head('Home');
?>
<main class="page">
  <?php if ($campaign): ?>
    <section class="event-ticker" aria-label="Current WearWise event">
      <div class="event-ticker-label">LIVE EVENT</div>
      <div class="event-viewport">
        <div class="event-track">
          <div class="event-group">
            <a href="search.php?sort=newest">✦ <?= h($campaign['campaign_name']) ?> · <?= h((string) $campaign['discount_percent']) ?>% off until <?= h(date('d M', strtotime($campaign['end_date']))) ?></a>
            <a href="trending.php">◌ New trend report · Warm-weather workwear</a>
            <a href="wishlist.php">↗ Revisit your saved pieces</a>
          </div>
          <div class="event-group" aria-hidden="true">
            <a href="search.php?sort=newest">✦ <?= h($campaign['campaign_name']) ?> · <?= h((string) $campaign['discount_percent']) ?>% off until <?= h(date('d M', strtotime($campaign['end_date']))) ?></a>
            <a href="trending.php">◌ New trend report · Warm-weather workwear</a>
            <a href="wishlist.php">↗ Revisit your saved pieces</a>
          </div>
        </div>
      </div>
    </section>
  <?php endif; ?>

  <section class="home-hero">
    <div class="home-copy">
      <p class="eyebrow">
        <?= $campaign ? h($campaign['campaign_name']) . ' · limited time' : 'Your considered edit' ?>
      </p>
      <h1>Better matches.<br>Smarter prices.</h1>
      <p>Curated for your <?= h(implode(', ', $_SESSION['user']['styles'])) ?> preferences—ranked by how well each piece fits your taste.</p>
      <p class="home-sale-note">
        <?= $campaign ? h($campaign['announcement']) : 'Regular prices are active now. Price history stays transparent, even between events.' ?>
      </p>
      <div class="button-row">
        <a class="button" href="search.php"><?= $campaign ? 'Shop ' . h($campaign['campaign_name']) : 'Shop latest pieces' ?></a>
        <a class="button-outline" href="trending.php">Explore trending</a>
      </div>
    </div>
    <div class="hero-products">
      <div class="product-link"><?php if (isset($heroProducts[0])) product_art($heroProducts[0]); ?></div>
      <div class="product-link">
        <?php if (isset($heroProducts[1])) product_art($heroProducts[1]); ?>
        <?php if (isset($heroProducts[1]) && user_is_signed_in()): ?><div class="home-match"><strong><?= (int)$heroProducts[1]['match'] ?>% style match</strong><small>Based on your preferences</small></div><?php endif; ?>
      </div>
    </div>
  </section>

  <section class="home-picks">
    <p class="eyebrow">Picked for <?= h(trim($_SESSION['user']['first_name'] ?? '') ?: $_SESSION['user']['name']) ?></p>
    <h2 class="section-title">Your highest matches</h2>
    <div class="product-grid">
      <?php foreach ($picks as $product): ?>
        <?php product_card($product, 'index.php'); ?>
      <?php endforeach; ?>
    </div>
  </section>
</main>
<?php page_end(); ?>
