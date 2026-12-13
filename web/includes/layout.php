<?php
require_once __DIR__ . '/bootstrap.php';

function page_head(string $title, bool $auth = false, bool $showBack = true): void
{
    if (!$auth) {
        require_signed_in();
    }

    $scriptVersion = (string) filemtime(__DIR__ . '/../assets/app.js');
    $styleVersion = (string) filemtime(__DIR__ . '/../assets/styles.css');
    $motionVersion = (string) filemtime(__DIR__ . '/../assets/motion.css');
    $bagNotice = $_SESSION['bag_notice'] ?? null;
    $backUrl = $title === 'Shopping bag' ? ($_SESSION['cart_back_url'] ?? 'index.php') : null;
    unset($_SESSION['bag_notice']);
    ?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= h($title) ?> | WearWise</title>
  <link rel="stylesheet" href="assets/styles.css?v=<?= $styleVersion ?>">
  <link rel="stylesheet" href="assets/motion.css?v=<?= $motionVersion ?>">
  <script defer src="assets/app.js?v=<?= $scriptVersion ?>"></script>
</head>
<body class="<?= $auth ? 'auth-body' : '' ?>">
<?php if (!$auth) { site_header(); } ?>
<?php if ($showBack): ?>
<button class="global-back" type="button" data-go-back<?= $backUrl ? ' data-back-url="' . h($backUrl) . '"' : '' ?> aria-label="Go back to the previous page">
  <span>←</span>
  <span>Back</span>
</button>
<?php endif; ?>
<div class="bag-toast<?= $bagNotice !== null ? ' is-visible' : '' ?>" data-bag-toast role="status" aria-live="polite"<?= $bagNotice === null ? ' hidden' : '' ?>>
  <span class="bag-toast-icon">✓</span>
  <span data-bag-toast-message>Added to bag<?= $bagNotice !== null ? ' · ' . (int) $bagNotice . ' item' . ((int) $bagNotice === 1 ? '' : 's') . ' in your bag' : '' ?></span>
  <a href="cart.php">View bag</a>
  <button type="button" data-close-bag-toast aria-label="Close notification">×</button>
</div>
<?php
}

function site_header(): void
{
    ?>
  <div class="delivery-bar">FREE DELIVERY IN MALAYSIA FOR ORDERS ABOVE RM250</div>
  <header class="site-header">
    <a class="brand" href="index.php">Wear<span>Wise</span></a>
    <nav class="main-nav" aria-label="Primary navigation">
      <a class="home-nav" href="index.php" aria-label="Back to main page"><span>MAIN PAGE</span></a>
      <a href="search.php?sort=newest">NEW IN</a>
      <a href="search.php?audience=Women">WOMEN</a>
      <a href="search.php?audience=Men">MEN</a>
      <a href="search.php?category=Accessories">ACCESSORIES</a>
      <a href="trending.php">TRENDING &amp; LOOKS</a>
    </nav>
    <nav class="utility-nav" aria-label="Account navigation">
      <a class="utility-link" href="search.php">
        <span class="utility-icon" aria-hidden="true">⌕</span>
        <span>Search</span>
      </a>
      <a class="utility-link" href="wishlist.php">
        <span class="utility-icon" aria-hidden="true">♡</span>
        <span>Saved</span>
      </a>
      <a class="utility-link" href="profile.php">
        <span class="utility-icon" aria-hidden="true">♙</span>
        <span>Account</span>
      </a>
      <a class="utility-link bag-link" href="cart.php">
        <span class="utility-icon" aria-hidden="true">▢</span>
        <span>Bag</span>
        <b><?= cart_count() ?></b>
      </a>
    </nav>
  </header>
<?php
}

function site_footer(): void
{
    ?>
  <footer class="site-footer">
    <a class="brand brand-light" href="index.php">WearWise</a>
    <p>Style made personal. Prices made transparent.</p>
    <p>© 2026</p>
  </footer>
<?php
}

function page_end(bool $auth = false): void
{
    if (!$auth) {
        site_footer();
    }
    ?>
</body>
</html>
<?php
}

function product_image_url(array $product, ?string $colour = null): ?string
{
    if (empty($product['id'])) return null;
    $displayColour = $colour ?? $product['colour'];
    $imageColour = $product['image_colour'] ?? $product['colour'];
    if (($product['image_path'] ?? '') === 'db-product-image' && mb_strtolower($displayColour) === mb_strtolower($imageColour)) {
        return 'product-image.php?id=' . (int)$product['id'];
    }
    if (!empty($product['image_path']) && mb_strtolower($displayColour) === mb_strtolower($imageColour) && preg_match('~^assets/product-images/[a-zA-Z0-9._/-]+$~D', $product['image_path'])) {
        $custom = __DIR__ . '/../' . $product['image_path'];
        if (is_file($custom)) return $product['image_path'] . '?v=' . filemtime($custom);
    }
    $slug = static fn(string $value): string => trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($value)), '-');
    $filename = $slug($product['name']) . '-' . $slug($colour ?? $product['colour']) . '.png';
    $path = __DIR__ . '/../assets/product-images/' . $filename;
    return is_file($path) ? 'assets/product-images/' . $filename . '?v=' . filemtime($path) : null;
}

function product_art(array $product, string $size = '', ?string $colour = null): void
{
    $image = product_image_url($product, $colour);
    ?>
  <div
    class="product-art art-<?= h($product['type']) ?> <?= h($size) ?><?= $image ? ' has-product-image' : '' ?>"
    aria-label="<?= h($product['name']) ?>"
  >
    <?php if ($image): ?>
    <img class="product-photo" src="<?= h($image) ?>" alt="<?= h($product['name'] . ' · ' . ($colour ?? $product['colour'])) ?>" loading="lazy">
    <?php else: ?>
    <span class="garment"></span>
    <?php endif; ?>
  </div>
<?php
}

function wishlist_button(int $id, string $returnUrl): void
{
    ?>
  <form class="heart-form" method="post" action="actions.php" onsubmit="toggleWishlist(event, this); return false;">
    <input type="hidden" name="action" value="toggle_wishlist">
    <input type="hidden" name="id" value="<?= $id ?>">
    <input type="hidden" name="return" value="<?= h($returnUrl) ?>">
    <button
      class="heart <?= wishlist_has($id) ? 'saved' : '' ?>"
      type="submit"
      aria-pressed="<?= wishlist_has($id) ? 'true' : 'false' ?>"
      aria-label="Save <?= h(product_by_id($id)['name']) ?>"
    >
      <?= wishlist_has($id) ? '♥' : '♡' ?>
    </button>
  </form>
<?php
}

function product_card(array $product, string $returnUrl, bool $compact = false): void
{
    ?>
  <article class="product-card <?= $compact ? 'compact-card' : '' ?>">
    <a class="product-link" href="product.php?id=<?= $product['id'] ?>">
      <?php product_art($product); ?>
      <span class="match-badge"><?= $product['match'] ?>% MATCH</span>
    </a>
    <?php wishlist_button((int) $product['id'], $returnUrl); ?>
    <div class="card-copy">
      <a href="product.php?id=<?= $product['id'] ?>">
        <h3><?= h($product['name']) ?></h3>
      </a>
      <?php $cardAudience = product_audience((int) $product['id']); ?>
      <p><?= h($cardAudience) ?> · Contemporary</p>
      <div class="card-price">
        <strong><?= money((float) $product['price']) ?></strong>
        <?php if ($product['on_sale']): ?>
          <del><?= money((float) $product['old_price']) ?></del>
        <?php endif; ?>
      </div>
      <?php if ($product['on_sale']): ?>
        <span class="price-signal">↓ <?= h($product['campaign']['campaign_name']) ?></span>
      <?php endif; ?>
    </div>
  </article>
<?php
}
