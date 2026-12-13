<?php
require __DIR__ . '/includes/layout.php';
if ((int) ($_GET['id'] ?? 0) === 30) { header('Location: search.php?category=Accessories'); exit; }
$product = product_by_id((int) ($_GET['id'] ?? 3));
if (!$product || !product_is_active($product)) { http_response_code(404); exit('This product is unavailable.'); }
$campaign = $product['campaign'];
require_once __DIR__ . '/includes/price_observation.php';
if ($database = database_connection()) {
    try {
        $observedPrice = current_effective_price($database, (int)$product['id']);
        record_effective_price($database, (int)$product['id'], $observedPrice['price'], $observedPrice['reason'], $observedPrice['promotional']);
    } catch (Throwable $error) {
        error_log('Price history observation: ' . $error->getMessage());
    }
}
$history = price_history_for_product((int) $product['id'], (float) $product['base_price']);
$lastHistoryPoint = end($history);
if ($product['on_sale'] && abs((float) $lastHistoryPoint['price'] - (float) $product['price']) >= 0.005) {
    $history[] = [
        'label' => 'Current promotional price',
        'price' => (float) $product['price'],
        'reason' => $campaign['campaign_name'] . ' is active now',
    ];
}
$recordedHistory = array_values(array_filter($history, fn($point) => $point['label'] !== 'Current price'));
$highest = $lowest = null;
foreach ($recordedHistory as $point) {
    if ($highest === null || $point['price'] >= $highest['price']) $highest = $point;
    if ($lowest === null || $point['price'] <= $lowest['price']) $lowest = $point;
}
$prices = array_column($history, 'price');
$minPrice = min($prices);
$maxPrice = max($prices);
$range = max($maxPrice - $minPrice, 1);
$points = [];
foreach ($history as $index => $point) {
    $x = count($history) > 1 ? 500 * $index / (count($history) - 1) : 250;
    $y = 108 - (($point['price'] - $minPrice) / $range * 80);
    $points[] = number_format($x, 1, '.', '') . ',' . number_format($y, 1, '.', '');
}
$historyJson = h((string) json_encode($history, JSON_HEX_APOS | JSON_HEX_QUOT));
$rating = rating_summary_for_product((int) $product['id']);
$ratingStars = $rating['count'] ? str_repeat('★', (int) round($rating['average'])) . str_repeat('☆', 5 - (int) round($rating['average'])) : '☆☆☆☆☆';
$colours = available_colours_for_product((int) $product['id']);
$selectedColour = $colours[0] ?? ['name' => $product['colour'], 'hex' => '#dac5a0'];
$variantStock = [];
if ($database = database_connection()) {
    $stockQuery = $database->prepare('SELECT color, size, stock_quantity FROM stock_keeping_unit WHERE product_id = ? ORDER BY sku_id');
    $stockQuery->execute([$product['id']]);
    foreach ($stockQuery->fetchAll() as $row) {
        if (!isset($variantStock[$row['color']][$row['size']])) $variantStock[$row['color']][$row['size']] = (int) $row['stock_quantity'];
    }
}
page_head($product['name']);
?>
<main class="page">
  <p class="page-subtitle">
    Home / Women / Trousers / <?= h($product['name']) ?>
  </p>
  <section class="product-detail">
    <div>
      <div data-product-art><?php product_art($product, 'detail-art'); ?></div>
    </div>
    <div class="product-detail-copy">
      <p class="eyebrow">
        WearWise essentials
      </p>
      <h1>
        <?= h($product['name']) ?>
      </h1>
      <p class="stars">
        <?= $ratingStars ?>
        <span>
          <?= $rating['count'] ? number_format($rating['average'], 1) . ' · ' . $rating['count'] . ' rating' . ($rating['count'] === 1 ? '' : 's') : 'No ratings yet' ?>
        </span>
      </p>
      <div class="price-block">
        <strong>
          <?= money($product['price']) ?>
        </strong>
        <?php if ($product['on_sale']): ?>
          <del><?= money($product['old_price']) ?></del>
        <?php endif; ?>
      </div>
      <?php if ($product['on_sale']): ?>
        <p class="price-drop">
          <?= h($campaign['campaign_name']) ?> · <?= money($product['old_price'] - $product['price']) ?> off today
        </p>
        <div class="sale-callout">
          <span><?= h((string) $campaign['discount_percent']) ?>%</span>
          <div>
            <strong><?= h($campaign['campaign_name']) ?></strong>
            <small>Ends <?= h(date('d M Y', strtotime($campaign['end_date']))) ?> · while stock lasts</small>
          </div>
        </div>
      <?php endif; ?>
      <p class="detail-description">
        <?= h($product['description']) ?>
      </p>
      <p class="choice-label">
        COLOUR:
        <span id="colour-label">
          <?= h($selectedColour['name']) ?>
        </span>
      </p>
      <div class="swatches">
        <?php foreach ($colours as $index => $colour): ?>
          <button class="swatch <?= $index === 0 ? 'active' : '' ?>" style="background:<?= h($colour['hex']) ?>" type="button" data-choice="colour" data-value="<?= h($colour['name']) ?>" data-image="<?= h(product_image_url($product, $colour['name']) ?? '') ?>" aria-label="<?= h($colour['name']) ?>" aria-pressed="<?= $index === 0 ? 'true' : 'false' ?>"></button>
        <?php endforeach; ?>
      </div>
      <p class="choice-label">
        SIZE
      </p>
      <form id="add-to-cart" method="post" action="actions.php" data-add-to-bag data-variant-stock="<?= h((string) json_encode($variantStock, JSON_HEX_APOS | JSON_HEX_QUOT)) ?>">
        <input type="hidden" name="action" value="add_cart">
        <input type="hidden" name="id" value="<?= $product['id'] ?>">
        <input type="hidden" name="colour" value="<?= h($selectedColour['name']) ?>">
        <input type="hidden" name="return" value="product.php?id=<?= $product['id'] ?>#add-to-cart">
        <?php $initialSize = in_array('M', $product['sizes'], true) ? 'M' : $product['sizes'][0]; ?>
        <input type="hidden" name="size" value="<?= h($initialSize) ?>">
        <div class="size-buttons">
          <?php foreach ($product['sizes'] as $size): ?>
            <button class="<?= $size === $initialSize ? 'active' : '' ?>" type="button" data-choice="size" data-value="<?= h($size) ?>">
              <?= h($size) ?>
            </button>
          <?php endforeach; ?>
        </div>
      </form>
      <p class="choice-label" data-stock-message aria-live="polite"></p>
      <div class="detail-actions">
        <button class="button" type="submit" form="add-to-cart">
          Add to bag · <?= money($product['price']) ?>
        </button>
        <?php wishlist_button((int) $product['id'], 'product.php?id=' . $product['id']); ?>
      </div>
      <section class="price-history">
        <header>
          <div>
            <h2>
              Price history
            </h2>
            <small>
              Recorded price changes · from WearWise database
            </small>
          </div>
          <span class="<?= $product['on_sale'] ? 'good' : 'regular-price-status' ?>">
            <?= $product['on_sale'] ? h($campaign['campaign_name']) . ' active' : 'Regular price active' ?>
          </span>
        </header>
        <div class="line-chart" data-price-chart="<?= $historyJson ?>">
          <svg viewBox="0 0 500 130" preserveAspectRatio="none" aria-label="Price history chart">
            <polyline points="<?= h(implode(' ', $points)) ?>" fill="none" stroke="#9c753d" stroke-width="4"/>
            <?php foreach ($points as $index => $point): $coordinates = explode(',', $point); ?>
              <circle class="price-point" cx="<?= $coordinates[0] ?>" cy="<?= $coordinates[1] ?>" r="4.8" data-index="<?= $index ?>" fill="white" stroke="#9c753d" stroke-width="3"/>
            <?php endforeach; ?>
          </svg>
          <div class="price-tooltip" aria-live="polite">
          </div>
        </div>
        <p class="chart-hint">
          Move over the line to see the date and price.
        </p>
        <?php if ($product['on_sale']): ?>
          <p class="chart-hint">The current promotional price is shown while the offer is active.</p>
        <?php endif; ?>
        <div class="price-extremes" aria-label="Recorded price range">
          <?php foreach (['Highest shown' => $highest, 'Lowest shown' => $lowest] as $title => $extreme): ?>
            <div class="price-extreme">
              <span><?= h($title) ?></span>
              <?php if ($extreme): ?>
                <strong><?= money($extreme['price']) ?></strong>
                <small><?= h($extreme['label'] === 'Current promotional price' ? 'Active now · start time not recorded' : $extreme['label']) ?></small>
              <?php else: ?>
                <strong>No record</strong>
                <small>No price changes recorded yet</small>
              <?php endif; ?>
            </div>
          <?php endforeach; ?>
        </div>
      </section>
    </div>
  </section>
</main>
<?php page_end(); ?>
