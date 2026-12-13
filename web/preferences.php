<?php
require __DIR__ . '/includes/layout.php';

$user = $_SESSION['user'];
$database = database_connection();
$styleCards = $database ? $database->query("SELECT id,name,example_product_id,(image_data IS NOT NULL) AS has_image FROM preference_options WHERE option_type='style' AND is_active=1 ORDER BY id")->fetchAll() : [];
$colourOptions = $database ? $database->query("SELECT name,colour_hex FROM preference_options WHERE option_type='colour' AND is_active=1 ORDER BY id")->fetchAll() : [];
page_head('Style preferences');
?>
<main class="page preferences">
  <p class="eyebrow">Your WearWise profile</p>
  <h1 class="page-title">Style preferences</h1>
  <p class="page-subtitle">Choose what feels like you. WearWise uses these choices to refresh your match scores and recommended order.</p>
  <?php if (isset($_GET['updated'])): ?>
    <p class="notice notice-success" role="status">Your preferences are saved. Your product matches have been refreshed.</p>
  <?php endif; ?>
  <form method="post" action="actions.php" class="preference-form">
    <input type="hidden" name="action" value="save_preferences">
    <section class="preference-section">
      <div class="preference-heading"><h2>Your style direction</h2><p>Select every style you would like to see more often.</p></div>
      <div class="style-picker">
        <?php foreach ($styleCards as $style): $name = $style['name']; $productId = (int)$style['example_product_id']; ?>
          <button class="style-card <?= in_array($name, $user['styles'], true) ? 'is-selected' : '' ?>" type="button" data-selectable>
            <input type="checkbox" name="styles[]" value="<?= h($name) ?>" <?= in_array($name, $user['styles'], true) ? 'checked' : '' ?>>
            <?php if ($style['has_image']): ?><img class="preference-style-image" src="style-image.php?id=<?= (int)$style['id'] ?>" alt=""><?php elseif (isset($products[$productId])): product_art($products[$productId]); endif; ?>
            <span><?= h($name) ?></span>
          </button>
        <?php endforeach; ?>
      </div>
    </section>
    <div class="preference-bottom preference-columns">
      <section class="preference-box fit-preference-box">
        <h2>Fit preference</h2><p>Save your preferred clothing fit: relaxed, regular or tailored.</p>
        <input type="hidden" name="fit" value="<?= h($user['fit']) ?>">
        <div class="option-row">
          <?php foreach (['Relaxed', 'Regular', 'Tailored'] as $fit): ?>
            <button type="button" class="<?= $user['fit'] === $fit ? 'active' : '' ?>" data-choice="fit" data-value="<?= $fit ?>"><?= $fit ?></button>
          <?php endforeach; ?>
        </div>
      </section>
      <section class="preference-box">
        <h2>Colour palette</h2><p>Tap the shades that belong in your everyday wardrobe.</p>
        <div class="colour-choice-grid">
          <?php foreach ($colourOptions as $colour): $name = $colour['name']; $hex = $colour['colour_hex']; ?>
            <label class="colour-choice"><input type="checkbox" name="colours[]" value="<?= h($name) ?>" <?= in_array($name, $user['colours'], true) ? 'checked' : '' ?>><span style="background:<?= h($hex) ?>"></span><?= h($name) ?></label>
          <?php endforeach; ?>
        </div>
      </section>
    </div>
    <button class="button" type="submit" style="margin-top:28px">Save preferences</button>
  </form>
</main>
<?php page_end(); ?>
