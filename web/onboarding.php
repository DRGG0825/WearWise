<?php require __DIR__ . '/includes/layout.php'; require_signed_in(); $database = database_connection(); $styleChoices = $database ? $database->query("SELECT id,name,example_product_id,(image_data IS NOT NULL) AS has_image FROM preference_options WHERE option_type='style' AND is_active=1 ORDER BY id")->fetchAll() : []; $selectedStyles = $_SESSION['onboarding_selection'] ?? $_SESSION['user']['styles']; unset($_SESSION['onboarding_selection']); page_head('Choose your style', true); ?>
<main class="onboarding">
  <header class="onboarding-head">
    <a class="brand" href="index.php">
      WearWise
    </a>
    <strong>
      STEP 2 OF 3 · YOUR STYLE
    </strong>
  </header>
  <section class="onboarding-title">
    <p class="eyebrow">
      Make it yours
    </p>
    <h1>
      Which styles feel most like you?
    </h1>
    <p>
      Choose at least 3. You can change these anytime.
    </p>
  </section>
  <form method="post" action="actions.php" data-onboarding-form>
    <input type="hidden" name="action" value="save_onboarding">
    <p class="notice" data-onboarding-error role="alert" <?= ($_GET['error'] ?? '') === 'styles' ? '' : 'hidden' ?>>Please choose at least 3 styles to continue.</p>
    <div class="style-picker">
      <?php foreach ($styleChoices as $choice): $name = $choice['name']; $id = (int)$choice['example_product_id']; $checked = in_array($name, $selectedStyles, true); ?>
        <button type="button" class="style-card <?= $checked ? 'is-selected' : '' ?>" data-selectable>
          <?php if ($choice['has_image']): ?><img class="preference-style-image" src="style-image.php?id=<?= (int)$choice['id'] ?>" alt=""><?php elseif (isset($products[$id])): product_art($products[$id]); endif; ?>
          <span>
            <?= h($name) ?>
            <input type="checkbox" name="styles[]" value="<?= h($name) ?>" <?= $checked ? 'checked' : '' ?>>
          </span>
        </button>
      <?php endforeach; ?>
    </div>
    <button class="button" type="submit">
      Build my personalised feed →
    </button>
  </form>
</main>
<?php page_end(true); ?>
