<?php
require __DIR__ . '/includes/layout.php';
$category = $_GET['category'] ?? '';
$audience = $_GET['audience'] ?? '';
$sort = $_GET['sort'] ?? 'recommended';
$campaign = active_campaign();
$results = array_filter($products, function (array $product) use ($category, $audience): bool {
    return product_is_active($product) && !(in_array($audience, ['Men', 'Women'], true) && $product['category'] !== 'Clothing')
        && (!$category || $product['category'] === $category)
        && (!$audience || product_audience((int) $product['id']) === $audience);
});
if ($sort === 'newest') { krsort($results); }
$heading = $audience ? $audience . "'s edit" : ($category ?: ($sort === 'newest' ? 'New in' : 'Discover your edit'));
$genderPage = in_array($audience, ['Men', 'Women'], true);
$availableStyles = array_unique(array_column($results, 'style'));
sort($availableStyles);
page_head('Search');
?>
<main class="page">
  <p class="eyebrow">
    <?= $campaign ? 'Shop the ' . h($campaign['campaign_name']) : 'Shop your considered edit' ?>
  </p>
  <h1 class="page-title">
    <?= h($heading) ?>
  </h1>
  <p class="page-subtitle">
    <span data-result-count>
      <?= count($results) ?>
    </span>
    styles found. Use the filters to narrow your edit.
  </p>
  <input class="search-box" data-product-search data-search-filter placeholder="Search items, styles or colours" aria-label="Search products">
  <div class="search-controls" data-sort-controls>
    <button class="pill <?= $sort === 'recommended' ? 'active' : '' ?>" type="button" data-sort="recommended">
      Recommended
    </button>
    <button class="pill" type="button" data-sort="price">
      Price
    </button>
    <button class="pill <?= $sort === 'newest' ? 'active' : '' ?>" type="button" data-sort="newest">
      Newest
    </button>
  </div>
  <div class="search-layout">
    <aside class="filters" data-product-filters>
      <div class="filter-heading">
        <h3>
          FILTERS
        </h3>
        <button type="button" data-clear-filters>
          Clear
        </button>
      </div>
      <?php if (!$genderPage): ?><fieldset>
        <legend>
          CATEGORY
        </legend>
        <label>
          <input type="checkbox" name="category" value="Clothing" checked>
          Clothing
        </label>
        <label>
          <input type="checkbox" name="category" value="Accessories" checked>
          Accessories
        </label>
      </fieldset><?php endif; ?>
      <?php if (!$genderPage): ?>
      <fieldset>
        <legend>
          GENDER
        </legend>
        <label>
          <input type="checkbox" name="audience" value="Women" checked>
          Women
        </label>
        <label>
          <input type="checkbox" name="audience" value="Men" checked>
          Men
        </label>
      </fieldset>
      <?php endif; ?>
      <fieldset>
        <legend>
          STYLE
        </legend>
        <?php if ($genderPage): ?>
          <?php foreach ($availableStyles as $style): ?>
            <label><input type="checkbox" name="style" value="<?= h($style) ?>" checked> <?= h($style) ?></label>
          <?php endforeach; ?>
        <?php else: ?>
        <label>
          <input type="checkbox" name="style" value="Minimal" checked>
          Minimal
        </label>
        <label>
          <input type="checkbox" name="style" value="Smart casual" checked>
          Smart casual
        </label>
        <label>
          <input type="checkbox" name="style" value="Natural" checked>
          Natural
        </label>
        <label>
          <input type="checkbox" name="style" value="Streetwear" checked>
          Streetwear
        </label>
        <label>
          <input type="checkbox" name="style" value="Classic" checked>
          Classic
        </label>
        <label>
          <input type="checkbox" name="style" value="Modern" checked>
          Modern
        </label>
        <label>
          <input type="checkbox" name="style" value="Elegant" checked>
          Elegant
        </label>
        <label>
          <input type="checkbox" name="style" value="Tailored" checked>
          Tailored
        </label>
        <label>
          <input type="checkbox" name="style" value="Romantic" checked>
          Romantic
        </label>
        <label>
          <input type="checkbox" name="style" value="Sporty" checked>
          Sporty
        </label>
        <label>
          <input type="checkbox" name="style" value="Utility" checked>
          Utility
        </label>
        <label>
          <input type="checkbox" name="style" value="Preppy" checked>
          Preppy
        </label>
        <label>
          <input type="checkbox" name="style" value="Vintage" checked>
          Vintage
        </label>
        <?php endif; ?>
      </fieldset>
      <fieldset>
        <legend>
          PRICE RANGE
        </legend>
        <label class="range-label">
          Up to
          <strong data-price-value>
            RM 200
          </strong>
          <input type="range" min="60" max="200" value="200" step="10" data-filter-price>
        </label>
      </fieldset>
      <fieldset>
        <legend>
          SIZE
        </legend>
        <label>
          <input type="checkbox" name="size" value="XS">
          XS
        </label>
        <label>
          <input type="checkbox" name="size" value="S">
          S
        </label>
        <label>
          <input type="checkbox" name="size" value="M">
          M
        </label>
        <label>
          <input type="checkbox" name="size" value="L">
          L
        </label>
        <label>
          <input type="checkbox" name="size" value="XL">
          XL
        </label>
        <?php if (!$genderPage): ?><label>
          <input type="checkbox" name="size" value="One size">
          One size
        </label><?php endif; ?>
      </fieldset>
    </aside>
    <section class="product-grid search-product-grid" data-search-results>
      <?php foreach ($results as $product): ?>
      <div class="search-result-card" data-product-name="<?= h($product['name'] . ' ' . $product['style'] . ' ' . $product['colour']) ?>" data-category="<?= h($product['category']) ?>" data-audience="<?= h(product_audience((int) $product['id'])) ?>" data-style="<?= h($product['style']) ?>" data-price="<?= $product['price'] ?>" data-sizes="<?= h(implode('|', $product['sizes'])) ?>" data-product-id="<?= $product['id'] ?>">
        <?php product_card($product, 'search.php'); ?>
      </div>
      <?php endforeach; ?>
    </section>
    <p class="empty-filter-state" data-filter-empty hidden>
      No pieces match those filters yet. Try clearing one option.
    </p>
    <nav class="listing-pagination search-pagination" data-product-pagination aria-label="Product pages" hidden></nav>
  </div>
</main>
<?php page_end(); ?>
