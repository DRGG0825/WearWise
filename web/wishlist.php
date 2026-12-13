<?php require __DIR__ . '/includes/layout.php'; $saved = array_filter($products, fn($product) => product_is_active($product) && wishlist_has($product['id'])); page_head('My favourites'); ?>
<main class="page">
  <p class="eyebrow">
    Saved for later
  </p>
  <h1 class="page-title">
    My favourites
  </h1>
  <p class="page-subtitle">
    <?= count($saved) ?> saved pieces · Your feedback improves future recommendations.
  </p>
  <?php if ($saved): ?>
    <section class="product-grid wishlist-grid">
      <?php foreach ($saved as $product) { ?>
      <div>
        <?php product_card($product, 'wishlist.php'); ?>
      </div>
      <?php } ?>
    </section>
  <?php else: ?>
    <div class="empty-state">
      <h2 class="section-title">
        Nothing saved yet
      </h2>
      <p>
        Keep the pieces you like close by and return to them anytime.
      </p>
      <a class="button" href="search.php">
        Discover pieces
      </a>
    </div>
  <?php endif; ?>
</main>
<?php page_end(); ?>
