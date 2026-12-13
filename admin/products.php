<?php
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/includes/price_observation.php';
$styleOptions = $pdo->query("SELECT name FROM preference_options WHERE option_type='style' AND is_active=1 ORDER BY id")->fetchAll(PDO::FETCH_COLUMN);
$sizeOptions = ['XS', 'S', 'M', 'L', 'XL', 'XXL', 'One size', '36', '37', '38', '39', '40', '41', '42', '43', '44', '45', '46'];
$colourOptions = $pdo->query("SELECT name FROM preference_options WHERE option_type='colour' AND is_active=1 ORDER BY id")->fetchAll(PDO::FETCH_COLUMN);
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $uploadedFile = null;
    try {
        if (empty($_POST) && !empty($_SERVER['CONTENT_LENGTH'])) throw new RuntimeException('The upload exceeds the server limit. Choose a smaller image or increase the PHP upload limit.');
        $action = $_POST['action'] ?? '';
        if ($action === 'create') {
            $name = trim((string) ($_POST['name'] ?? ''));
            $category = (int) ($_POST['category_id'] ?? 0);
            $price = filter_var($_POST['base_price'] ?? null, FILTER_VALIDATE_FLOAT);
            $style = trim((string) ($_POST['style'] ?? 'Minimal'));
            $audience = (string) ($_POST['audience'] ?? 'Women');
            $sizes = $_POST['sizes'] ?? [];
            $colours = $_POST['colours'] ?? [];
            if (!is_array($sizes) || !is_array($colours)) throw new RuntimeException('Invalid product.');
            $sizes = array_values(array_unique($sizes));
            $colours = array_values(array_unique($colours));
            if ($name === '' || mb_strlen($name) > 150 || $category < 1 || $price === false || $price <= 0 || $price > 999999 || !in_array($audience, ['Men','Women'], true) || !$sizes || !$colours || count($sizes) > 20 || count($colours) > 20 || !in_array($style, $styleOptions, true) || array_diff($sizes, $sizeOptions) || array_diff($colours, $colourOptions)) throw new RuntimeException('Invalid product.');
            foreach ($sizes as $value) if (mb_strlen($value) > 20) throw new RuntimeException('Invalid size.');
            foreach ($colours as $value) if (mb_strlen($value) > 50) throw new RuntimeException('Invalid colour.');
            $dbCategory = $pdo->prepare('SELECT category_name FROM categories WHERE category_id=?');
            $dbCategory->execute([$category]);
            if (!$dbCategory->fetchColumn()) throw new RuntimeException('Invalid category.');
            $description = trim((string) ($_POST['description'] ?? ''));
            $dbImage = null;
            $imageFile = null;
            $imageMime = null;
            if (!empty($_FILES['image']['name'])) {
                $file = $_FILES['image'];
                if (in_array($file['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) || $file['size'] > 8 * 1024 * 1024) throw new RuntimeException('The image is too large. Choose an image of 8 MB or less and check the server upload limit.');
                if ($file['error'] !== UPLOAD_ERR_OK) throw new RuntimeException('Image upload failed. Please choose the image again.');
                $info = getimagesize($file['tmp_name']);
                $types = [IMAGETYPE_JPEG => 'image/jpeg', IMAGETYPE_PNG => 'image/png', IMAGETYPE_WEBP => 'image/webp'];
                if (!$info || !isset($types[$info[2]])) throw new RuntimeException('Image must be JPG, PNG or WebP.');
                $imageFile = $file;
                $imageMime = $types[$info[2]];
                $dbImage = 'db-product-image';
            }
            $pdo->beginTransaction();
            $pdo->prepare('INSERT INTO products (category_id,product_name,description,base_price) VALUES (?,?,?,?)')->execute([$category,$name,$description,$price]);
            $id = (int) $pdo->lastInsertId();
            $pdo->prepare('INSERT INTO product_details (product_id,style_name,display_type,audience,primary_colour,sizes_json,colours_json,image_path,is_active) VALUES (?,?,?,?,?,?,?,?,1)')->execute([$id,$style,'tee',$audience,$colours[0],json_encode($sizes,JSON_THROW_ON_ERROR),json_encode($colours,JSON_THROW_ON_ERROR),$dbImage]);
            if ($imageFile !== null) {
                $pdo->prepare('INSERT INTO product_images (product_id,mime_type,byte_length) VALUES (?,?,?)')->execute([$id,$imageMime,(int)$imageFile['size']]);
                $chunk = $pdo->prepare('INSERT INTO product_image_chunks (product_id,chunk_index,chunk_data) VALUES (?,?,?)');
                $stream = fopen($imageFile['tmp_name'], 'rb');
                if (!$stream) throw new RuntimeException('Unable to read the uploaded image.');
                try {
                    $index = 0;
                    while (!feof($stream)) {
                        $bytes = fread($stream, 256 * 1024);
                        if ($bytes === false) throw new RuntimeException('Unable to read the uploaded image.');
                        if ($bytes !== '') $chunk->execute([$id,$index++,$bytes]);
                    }
                } finally { fclose($stream); }
            }
            $insert = $pdo->prepare('INSERT INTO stock_keeping_unit (product_id,sku_code,size,color,current_price,stock_quantity,buffer_stock_level,min_velocity_threshold) VALUES (?,?,?,?,?,30,0,0)');
            foreach ($colours as $colour) foreach ($sizes as $size) {
                $skuCode = 'WW' . $id . '-' . strtoupper(substr(hash('sha256', mb_strtolower($colour . '|' . $size)), 0, 16));
                $insert->execute([$id,$skuCode,$size,$colour,$price]);
            }
            $pdo->commit();
            setFlash('Product created with 30 units per size and colour.');
        } elseif ($action === 'colour_visibility') {
            $id = filter_var($_POST['product_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            $colour = trim((string) ($_POST['colour'] ?? ''));
            $enable = ($_POST['enable'] ?? '') === '1';
            if ($id === false || $colour === '' || ($enable && empty($_POST['confirm_stock']))) throw new RuntimeException('Invalid colour or unconfirmed stock.');
            $pdo->beginTransaction();
            $find = $pdo->prepare('SELECT colours_json, primary_colour FROM product_details WHERE product_id=? FOR UPDATE');
            $find->execute([$id]);
            $details = $find->fetch();
            $colours = $details ? json_decode($details['colours_json'], true) : null;
            if (!is_array($colours)) throw new RuntimeException('Product colours unavailable.');
            $skuCheck = $pdo->prepare('SELECT color FROM stock_keeping_unit WHERE product_id=? AND color=? ORDER BY sku_id LIMIT 1');
            $skuCheck->execute([$id, $colour]);
            $canonical = $skuCheck->fetchColumn();
            if ($canonical === false || $canonical !== $colour) throw new RuntimeException('Colour not found.');
            $exists = in_array($canonical, $colours, true);
            if ($enable && !$exists) $colours[] = $canonical;
            if (!$enable && $exists) $colours = array_values(array_filter($colours, static fn($value) => $value !== $canonical));
            if (!$colours) throw new RuntimeException('At least one colour must remain on sale.');
            // Keep the original primary colour so a custom photo is never reassigned to a different colour.
            $pdo->prepare('UPDATE product_details SET colours_json=? WHERE product_id=?')->execute([json_encode($colours, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), $id]);
            $pdo->commit();
            setFlash($enable ? 'Colour returned to sale with its existing stock. Confirm the product photos also match.' : 'Colour discontinued. Stock and order history were retained.');
        } elseif ($action === 'visibility') {
            $id = (int) ($_POST['product_id'] ?? 0);
            $active = ($_POST['active'] ?? '') === '1' ? 1 : 0;
            $pdo->prepare('UPDATE product_details SET is_active=? WHERE product_id=?')->execute([$active,$id]);
            setFlash($active ? 'Product is visible again.' : 'Product is archived; order history is retained.');
        } elseif ($action === 'stock') {
            $id = filter_var($_POST['sku_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            $qty = filter_var($_POST['quantity'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 1000000]]);
            if ($id === false || $qty === false) throw new RuntimeException('Invalid stock.');
            $pdo->prepare('UPDATE stock_keeping_unit SET stock_quantity = ? WHERE sku_id = ?')->execute([$qty, $id]);
            setFlash('Stock saved.');
        } elseif ($action === 'price') {
            $id = filter_var($_POST['product_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            $price = filter_var($_POST['base_price'] ?? null, FILTER_VALIDATE_FLOAT);
            if ($id === false || $price === false || $price <= 0 || $price > 999999) throw new RuntimeException('Invalid price.');
            $reason = trim((string)($_POST['change_reason'] ?? ''));
            if ($reason === '' || mb_strlen($reason) > 255) throw new RuntimeException('A reason of at most 255 characters is required.');
            $pdo->beginTransaction();
            $find = $pdo->prepare('SELECT base_price FROM products WHERE product_id = ? FOR UPDATE');
            $find->execute([$id]);
            $old = $find->fetchColumn();
            if ($old === false) throw new RuntimeException('Product not found.');
            $before = current_effective_price($pdo, $id);
            record_effective_price($pdo, $id, $before['price'], $before['reason'], $before['promotional'], true);
            $pdo->prepare('UPDATE products SET base_price = ? WHERE product_id = ?')->execute([$price, $id]);
            $pdo->prepare('UPDATE stock_keeping_unit SET current_price = ? WHERE product_id = ?')->execute([$price, $id]);
            if (abs((float) $old - $price) >= 0.005) {
                $sku = $pdo->prepare('SELECT sku_id FROM stock_keeping_unit WHERE product_id = ? ORDER BY sku_id LIMIT 1');
                $sku->execute([$id]);
                if ($skuId = $sku->fetchColumn()) $pdo->prepare('INSERT INTO price_history (sku_id, changed_by_user_id, old_price, new_price, change_reason, effective_date) VALUES (?, NULL, ?, ?, ?, NOW())')->execute([$skuId, $old, $price, $reason]);
                $after = current_effective_price($pdo, $id);
                record_effective_price($pdo, $id, $after['price'], $reason, $after['promotional'], false, $before, 'base_adjustment');
            }
            $pdo->commit();
            setFlash('Base price saved. Existing orders keep their original prices.');
        }
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        if ($uploadedFile && is_file($uploadedFile)) unlink($uploadedFile);
        error_log('Admin product update: ' . $error->getMessage());
        $safeMessages = ['At least one colour must remain on sale.' => 'Keep at least one colour on sale, or archive the whole product.', 'The image is too large. Choose an image of 8 MB or less and check the server upload limit.' => 'The image is too large. Choose an image of 8 MB or less and check the server upload limit.', 'The upload exceeds the server limit. Choose a smaller image or increase the PHP upload limit.' => 'The upload exceeds the server limit. Choose a smaller image or increase the PHP upload limit.', 'Image upload failed. Please choose the image again.' => 'Image upload failed. Please choose the image again.', 'Image must be JPG, PNG or WebP.' => 'Image must be JPG, PNG or WebP.', 'Unable to read the uploaded image.' => 'Unable to read the uploaded image.'];
        setFlash($safeMessages[$error->getMessage()] ?? 'Unable to save. Check the product details and server logs.');
    }
    $selected = max(0, (int) ($_POST['product_id'] ?? 0));
    $anchor = $selected && in_array($action ?? '', ['stock', 'colour_visibility'], true) ? '#variants' : '';
    $returnParams = [];
    if (isset($_GET['q']) && is_string($_GET['q']) && $_GET['q'] !== '') $returnParams['q'] = mb_substr($_GET['q'], 0, 150);
    if (isset($_GET['page'])) $returnParams['page'] = max(1, (int)$_GET['page']);
    if ($selected) $returnParams['product_id'] = $selected;
    header('Location: products.php' . ($returnParams ? '?' . http_build_query($returnParams) : '') . $anchor);
    exit;
}
$activePage = 'products';
$pageTitle = 'Products & stock';
$products = $pdo->query('SELECT p.product_id, p.product_name, p.base_price, c.category_name, d.is_active, COALESCE(SUM(CASE WHEN d.is_active=1 AND JSON_CONTAINS(d.colours_json, JSON_QUOTE(s.color)) = 1 THEN s.stock_quantity ELSE 0 END), 0) AS total_stock FROM products p JOIN categories c ON c.category_id = p.category_id JOIN product_details d ON d.product_id=p.product_id LEFT JOIN stock_keeping_unit s ON s.product_id = p.product_id GROUP BY p.product_id, p.product_name, p.base_price, c.category_name, d.is_active ORDER BY p.product_id')->fetchAll();
$search = isset($_GET['q']) && is_string($_GET['q']) ? trim(mb_substr($_GET['q'], 0, 150)) : '';
if ($search !== '') $products = array_values(array_filter($products, static fn($p) => mb_stripos($p['product_name'] . ' ' . $p['category_name'], $search) !== false));
$productCount = count($products);
$perPage = 10;
$totalPages = max(1, (int)ceil($productCount / $perPage));
$page = min($totalPages, max(1, (int)($_GET['page'] ?? 1)));
$firstProduct = $productCount ? ($page - 1) * $perPage + 1 : 0;
$lastProduct = min($page * $perPage, $productCount);
$products = array_slice($products, ($page - 1) * $perPage, $perPage);
$listQuery = ['q' => $search, 'page' => $page];
$categories = $pdo->query('SELECT category_id, category_name FROM categories ORDER BY category_name')->fetchAll();
$selected = max(0, (int) ($_GET['product_id'] ?? 0));
$showRetired = ($_GET['show_retired'] ?? '') === '1';
$variants = [];
$colourGroups = [];
if ($selected) {
    $stmt = $pdo->prepare('SELECT s.sku_id, s.sku_code, s.size, s.color, s.stock_quantity, JSON_CONTAINS(d.colours_json, JSON_QUOTE(s.color)) AS on_sale FROM stock_keeping_unit s JOIN product_details d ON d.product_id=s.product_id WHERE s.product_id = ? ORDER BY s.color, s.size, s.sku_id');
    $stmt->execute([$selected]);
    foreach ($stmt->fetchAll() as $variant) {
        $colourGroups[$variant['color']] ??= ['on_sale' => (bool) $variant['on_sale'], 'stock' => 0];
        $colourGroups[$variant['color']]['stock'] += (int) $variant['stock_quantity'];
        if ($showRetired || $variant['on_sale']) $variants[] = $variant;
    }
}
include __DIR__ . '/includes/header.php';
?>
<div class="view-intro"><div class="view-intro-text"><span class="section-label">Management · Products</span><p>Add products, update prices and stock, or archive products while retaining order history.</p></div></div>
<details class="card wide" style="margin-bottom:20px"><summary class="card-title">Add product</summary>
<form method="post" enctype="multipart/form-data" id="add-product-form" style="display:grid;gap:12px;margin-top:16px"><input type="hidden" name="csrf" value="<?= esc($_SESSION['admin_csrf']) ?>"><input type="hidden" name="action" value="create">
<label>Name <input class="form-input" name="name" maxlength="150" required></label>
<label>Category <select class="form-select" name="category_id" required><option value="" selected disabled>Select a category</option><?php foreach ($categories as $category): ?><option value="<?= (int)$category['category_id'] ?>"><?= esc($category['category_name']) ?></option><?php endforeach; ?></select><small>Choose Clothing for clothes and trousers. Accessories appear in the Accessories page.</small></label>
<label>Audience <select class="form-select" name="audience"><option>Women</option><option>Men</option></select></label>
<label>Style <select class="form-select" name="style" required><?php foreach ($styleOptions as $styleOption): ?><option value="<?= esc($styleOption) ?>"><?= esc($styleOption) ?></option><?php endforeach; ?></select></label>
<label>Price (RM) <input class="form-input" name="base_price" type="number" min="0.01" max="999999" step="0.01" required></label>
<div>Sizes <details class="variant-picker" data-variant-picker><summary class="select-control">Choose sizes</summary><div class="variant-picker-options"><?php foreach ($sizeOptions as $sizeOption): ?><label><input type="checkbox" name="sizes[]" value="<?= esc($sizeOption) ?>"> <?= esc($sizeOption) ?></label><?php endforeach; ?></div></details></div>
<div>Colours <details class="variant-picker" data-variant-picker><summary class="select-control">Choose colours</summary><div class="variant-picker-options"><?php foreach ($colourOptions as $colourOption): ?><label><input type="checkbox" name="colours[]" value="<?= esc($colourOption) ?>"> <?= esc($colourOption) ?></label><?php endforeach; ?></div></details><small>The first colour in the list that you select is the primary colour for the uploaded image.</small></div>
<label>Description <textarea class="form-input" name="description"></textarea></label><label>Product image (optional, JPG/PNG/WebP) <input class="form-input" name="image" type="file" accept="image/jpeg,image/png,image/webp"></label><button class="btn-primary">Create product</button></form></details>
<style>
.variant-picker { margin-top: 6px; max-width: 520px; }
.variant-picker summary { cursor: pointer; width: 100%; }
.variant-picker-options { display: grid; grid-template-columns: repeat(auto-fit, minmax(120px, 1fr)); gap: 10px; padding: 14px; border: 1px solid #ded6ca; background: #fff; max-height: 230px; overflow-y: auto; }
.variant-picker-options label { display: flex; align-items: center; gap: 6px; }
[data-product-price-form] button:disabled, [data-stock-form] button:disabled { opacity:.45; cursor:not-allowed; }
</style>
<script>
document.querySelectorAll('[data-variant-picker]').forEach((picker) => {
  const summary = picker.querySelector('summary');
  const original = summary.textContent;
  picker.addEventListener('change', () => {
    const selected = [...picker.querySelectorAll('input:checked')].map((input) => input.value);
    summary.textContent = selected.length ? selected.join(', ') : original;
  });
});
document.getElementById('add-product-form').addEventListener('submit', (event) => {
  for (const name of ['sizes[]', 'colours[]']) {
    if (!event.currentTarget.querySelector(`input[name="${name}"]:checked`)) {
      event.preventDefault();
      const picker = event.currentTarget.querySelector(`input[name="${name}"]`).closest('details');
      picker.open = true;
      picker.querySelector('input').focus();
      alert(name === 'sizes[]' ? 'Choose at least one size.' : 'Choose at least one colour.');
      return;
    }
  }
});
document.addEventListener('input', (event) => {
  const priceForm = event.target.closest('[data-product-price-form]');
  if (priceForm) {
    const price = priceForm.elements.base_price;
    const reason = priceForm.elements.change_reason;
    const changed = price.value !== '' && Math.abs(Number(price.value) - Number(price.defaultValue)) >= 0.005;
    priceForm.querySelector('button[type="submit"]').disabled = !changed || !price.checkValidity() || !reason.value.trim();
  }
  const stockForm = event.target.closest('[data-stock-form]');
  if (stockForm) {
    const quantity = stockForm.elements.quantity;
    const changed = quantity.value !== '' && Number(quantity.value) !== Number(quantity.defaultValue);
    stockForm.querySelector('button[type="submit"]').disabled = !changed || !quantity.checkValidity();
  }
});
</script>
<div class="card wide"><div class="card-header"><div><div class="card-label">Catalogue</div><div class="card-title">Products</div></div></div>
<form class="product-search-wrap" method="get" action="products.php"><label for="product-search">SEARCH PRODUCTS</label><div class="product-search-field"><svg width="19" height="19" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="10.5" cy="10.5" r="6.5"></circle><path d="m15.5 15.5 4 4"></path></svg><input id="product-search" type="search" name="q" value="<?= esc($search) ?>" placeholder="Search by name or category" autocomplete="off"><button type="submit" class="btn-secondary">Search</button></div><p>Search all products by name or category.</p></form><table class="data-table"><thead><tr><th>Product</th><th>Category</th><th>Base price (RM)</th><th>On-sale stock</th><th>Variants</th><th>Visibility</th></tr></thead><tbody>
<?php foreach ($products as $product): ?><tr data-filter-group="products" data-product-id="<?= (int)$product['product_id'] ?>" data-search-text="<?= esc($product['product_name'] . ' ' . $product['category_name']) ?>"><td><?= esc($product['product_name']) ?></td><td><?= esc($product['category_name']) ?></td><td>
<form method="post" action="products.php?<?= esc(http_build_query($listQuery)) ?>" style="display:flex;gap:8px;align-items:center;flex-wrap:wrap" data-product-price-form><input type="hidden" name="csrf" value="<?= esc($_SESSION['admin_csrf']) ?>"><input type="hidden" name="action" value="price"><input type="hidden" name="product_id" value="<?= (int) $product['product_id'] ?>"><input class="select-control" style="width:100px" type="number" step="0.01" min="0.01" max="999999" name="base_price" value="<?= esc($product['base_price']) ?>" required><input class="select-control" name="change_reason" maxlength="255" placeholder="Reason for change" aria-label="Reason for price change" required><button class="btn-secondary" type="submit" disabled>Save</button></form></td>
<td><?= (int) $product['total_stock'] ?></td><td><a class="btn-secondary" href="?<?= esc(http_build_query($listQuery + ['product_id' => (int)$product['product_id']])) ?>#variants">Manage</a></td><td><form method="post"><input type="hidden" name="csrf" value="<?= esc($_SESSION['admin_csrf']) ?>"><input type="hidden" name="action" value="visibility"><input type="hidden" name="product_id" value="<?= (int)$product['product_id'] ?>"><input type="hidden" name="active" value="<?= $product['is_active'] ? '0' : '1' ?>"><button class="btn-secondary"><?= $product['is_active'] ? 'Archive' : 'Restore' ?></button></form></td></tr><?php endforeach; ?></tbody></table><nav class="table-footer" aria-label="Product pages">
  <span class="table-info">Showing <?= $firstProduct ?>–<?= $lastProduct ?> of <?= number_format($productCount) ?> products</span>
  <div class="pagination" style="flex-wrap:wrap">
    <?php $startPage = max(1, $page - 2); $endPage = min($totalPages, $page + 2); ?>
    <?php if ($page > 1): ?><a class="page-btn" style="text-decoration:none" aria-label="Previous page" href="?<?= esc(http_build_query(['q'=>$search, 'page'=>$page-1])) ?>">‹</a><?php endif; ?>
    <?php if ($startPage > 1): ?><a class="page-btn" style="text-decoration:none" href="?<?= esc(http_build_query(['q'=>$search, 'page'=>1])) ?>">1</a><?php if ($startPage > 2): ?><span>…</span><?php endif; ?><?php endif; ?>
    <?php for ($p = $startPage; $p <= $endPage; $p++): ?><a class="page-btn <?= $p === $page ? 'active' : '' ?>" style="text-decoration:none" <?= $p === $page ? 'aria-current="page"' : '' ?> href="?<?= esc(http_build_query(['q'=>$search, 'page'=>$p])) ?>"><?= $p ?></a><?php endfor; ?>
    <?php if ($endPage < $totalPages): ?><?php if ($endPage < $totalPages-1): ?><span>…</span><?php endif; ?><a class="page-btn" style="text-decoration:none" href="?<?= esc(http_build_query(['q'=>$search, 'page'=>$totalPages])) ?>"><?= $totalPages ?></a><?php endif; ?>
    <?php if ($page < $totalPages): ?><a class="page-btn" style="text-decoration:none" aria-label="Next page" href="?<?= esc(http_build_query(['q'=>$search, 'page'=>$page+1])) ?>">›</a><?php endif; ?>
    <form method="get" action="products.php" style="display:flex;align-items:center;gap:6px;margin-left:8px">
      <input type="hidden" name="q" value="<?= esc($search) ?>">
      <label class="table-info" for="jump-product-page">Go to</label>
      <input id="jump-product-page" class="select-control" style="width:64px;height:28px;padding:3px 6px" type="number" name="page" min="1" max="<?= $totalPages ?>" placeholder="Page" required>
      <button class="page-btn" style="width:auto;padding:0 9px" type="submit">Go</button>
    </form>
  </div>
</nav></div>
<?php if ($selected): ?><div id="variants" class="card wide" style="margin-top:24px"><div class="card-title">Colour availability</div><p>Discontinued colours are hidden from customers and excluded from on-sale stock. Their stock and order history remain available here. Colours can be sold only when the whole product is listed.</p>
<table class="data-table"><thead><tr><th>Colour</th><th>Status</th><th>Recorded stock</th><th>Action</th></tr></thead><tbody>
<?php foreach ($colourGroups as $colour => $group): ?><tr><td><?= esc($colour) ?></td><td><?= $group['on_sale'] ? 'On sale' : 'Discontinued' ?></td><td><?= (int) $group['stock'] ?></td><td><form method="post" style="display:flex;gap:8px;align-items:center"><input type="hidden" name="csrf" value="<?= esc($_SESSION['admin_csrf']) ?>"><input type="hidden" name="action" value="colour_visibility"><input type="hidden" name="product_id" value="<?= $selected ?>"><input type="hidden" name="colour" value="<?= esc($colour) ?>"><input type="hidden" name="enable" value="<?= $group['on_sale'] ? '0' : '1' ?>"><?php if (!$group['on_sale']): ?><label><input type="checkbox" name="confirm_stock" value="1" required> I checked the stock and matching photos</label><?php endif; ?><button class="btn-secondary"><?= $group['on_sale'] ? 'Discontinue colour' : 'Return to sale' ?></button></form></td></tr><?php endforeach; ?></tbody></table>
<div class="card-title" style="margin-top:24px">Variant stock</div><p>By default only on-sale colours are shown. <a href="?<?= esc(http_build_query($listQuery + ['product_id'=>$selected, 'show_retired'=>$showRetired ? '0' : '1'])) ?>#variants"><?= $showRetired ? 'Hide discontinued colours' : 'Show discontinued colours' ?></a></p><table class="data-table"><thead><tr><th>SKU</th><th>Colour</th><th>Size</th><th>Stock</th></tr></thead><tbody>
<?php foreach ($variants as $variant): ?><tr><td><?= esc($variant['sku_code']) ?></td><td><?= esc($variant['color']) ?></td><td><?= esc($variant['size']) ?></td><td><form method="post" style="display:flex;gap:8px" data-stock-form><input type="hidden" name="csrf" value="<?= esc($_SESSION['admin_csrf']) ?>"><input type="hidden" name="action" value="stock"><input type="hidden" name="product_id" value="<?= $selected ?>"><input type="hidden" name="sku_id" value="<?= (int) $variant['sku_id'] ?>"><input class="select-control" style="width:100px" type="number" min="0" max="1000000" name="quantity" value="<?= (int) $variant['stock_quantity'] ?>" required><button class="btn-secondary" type="submit" disabled>Save</button></form></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
<?php include __DIR__ . '/includes/footer.php'; ?>
