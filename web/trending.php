<?php
require __DIR__ . '/includes/layout.php';
$ranked = [];
$db = database_connection();
if ($db) {
    $sales = $db->query("SELECT sku.product_id, SUM(oi.quantity) AS units_sold FROM order_items oi JOIN orders o ON o.order_id=oi.order_id JOIN stock_keeping_unit sku ON sku.sku_id=oi.sku_id WHERE o.order_status IN ('Processing','Packed','On its way','Delivered') AND sku.product_id <> 30 GROUP BY sku.product_id ORDER BY units_sold DESC, sku.product_id ASC")->fetchAll();
    foreach ($sales as $row) { if (isset($products[(int)$row['product_id']]) && product_is_active($products[(int)$row['product_id']])) $ranked[] = ['product' => $products[(int)$row['product_id']], 'units' => (int)$row['units_sold']]; }
}
$featured = array_slice($ranked, 0, 5);
if (count($featured) === 5 && !array_filter($featured, fn($entry) => $entry['product']['category'] === 'Accessories')) {
    foreach ($ranked as $entry) { if ($entry['product']['category'] === 'Accessories') { $featured[4] = $entry; break; } }
}
page_head('Trending and outfits');
?>
<main class="page trending-page classic-trending">
  <div class="classic-trending-intro">
    <div>
      <p class="eyebrow">WearWise edit</p>
      <h1 class="page-title">Trending &amp; outfits</h1>
      <p class="page-subtitle">Discover popular pieces ranked by quantities ordered, including a favourite accessory.</p>
    </div>
    <p class="classic-trending-note"><span>CURATED WEEKLY</span>Pieces with shape, texture and a reason to stay in your wardrobe.</p>
  </div>
  <nav class="trending-tabs" aria-label="Trending"><span class="active">Trending now</span></nav>
  <?php if ($featured): $first = $featured[0]; ?>
  <section class="trending-feature">
    <a href="product.php?id=<?= (int)$first['product']['id'] ?>" class="feature-card">
      <?php product_art($first['product']); ?>
      <span class="feature-label"><?= h($first['product']['name']) ?><small><?= $first['units'] ?> sold · <?= money((float)$first['product']['price']) ?></small></span>
    </a>
    <div class="trending-small-grid">
      <?php foreach (array_slice($featured, 1) as $entry): ?>
        <a href="product.php?id=<?= (int)$entry['product']['id'] ?>" class="small-look-card"><?php product_art($entry['product']); ?><span><?= h($entry['product']['name']) ?> · <?= $entry['units'] ?> sold</span></a>
      <?php endforeach; ?>
    </div>
  </section>
  <?php else: ?><p class="empty-state">No sales yet. Popular items will appear here when orders are placed.</p><?php endif; ?>
  <section class="classic-saved-section">
    <header>
      <div><p class="eyebrow">Most saved this week</p><h2 class="section-title">Pieces worth keeping close</h2></div>
      <a class="button-outline" href="search.php">See the full edit</a>
    </header>
    <div class="product-grid">
      <?php foreach ([25, 28, 31, 32] as $id) { if (isset($products[$id]) && product_is_active($products[$id])) product_card($products[$id], 'trending.php'); } ?>
    </div>
  </section>
</main>
<?php page_end(); ?>
