<?php
require_once __DIR__ . '/db.php';
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    try {
        $action = (string)($_POST['action'] ?? '');
        if ($action === 'add') {
            $type = (string)($_POST['type'] ?? '');
            $name = trim((string)($_POST['name'] ?? ''));
            if (!in_array($type, ['style', 'colour'], true) || $name === '' || mb_strlen($name) > ($type === 'colour' ? 50 : 80)) throw new RuntimeException('Enter a valid name.');
            $hex = null; $data = null; $mime = null;
            if ($type === 'style') {
                $image = $_FILES['image'] ?? null;
                if (!$image || $image['error'] !== UPLOAD_ERR_OK || $image['size'] > 700 * 1024) throw new RuntimeException('Choose a style image up to 700 KB.');
                $info = getimagesize($image['tmp_name']);
                $types = [IMAGETYPE_JPEG => 'image/jpeg', IMAGETYPE_PNG => 'image/png', IMAGETYPE_WEBP => 'image/webp'];
                if (!$info || !isset($types[$info[2]])) throw new RuntimeException('Use a JPG, PNG or WebP image.');
                $mime = $types[$info[2]];
                $data = file_get_contents($image['tmp_name']);
                if ($data === false) throw new RuntimeException('Unable to read the image.');
            } else {
                $hex = (string)($_POST['colour_hex'] ?? '');
                if (!preg_match('/^#[0-9a-fA-F]{6}$/', $hex)) throw new RuntimeException('Choose a valid colour.');
            }
            $stmt = $pdo->prepare('INSERT INTO preference_options (option_type,name,colour_hex,image_data,image_mime) VALUES (?,?,?,?,?)');
            $stmt->execute([$type, $name, $hex, $data, $mime]);
            setFlash(ucfirst($type) . ' added. It is available to customers and in the product form.');
        } elseif ($action === 'toggle') {
            $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if (!$id) throw new RuntimeException('Invalid option.');
            $stmt = $pdo->prepare('UPDATE preference_options SET is_active = 1 - is_active WHERE id = ?');
            $stmt->execute([$id]);
            setFlash('Option status updated; existing products and customer selections remain saved.');
        } else throw new RuntimeException('Invalid action.');
    } catch (Throwable $error) {
        error_log('Preference options: ' . $error->getMessage());
        setFlash($error instanceof PDOException ? 'Unable to save. The name may already exist.' : $error->getMessage());
    }
    header('Location: preference_options.php'); exit;
}
$activePage = 'preferences'; $pageTitle = 'Styles & colours';
$options = $pdo->query('SELECT id,option_type,name,colour_hex,is_active FROM preference_options ORDER BY option_type,id')->fetchAll();
include __DIR__ . '/includes/header.php';
?>
<style>
.preference-options-grid { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:20px; margin-top:20px; align-items:start; }
.preference-options-grid > .card.wide { grid-column:auto; min-width:0; height:630px; display:flex; flex-direction:column; overflow:hidden; }
.preference-option-scroll { flex:1; min-height:0; overflow:auto; border-top:1px solid #eee7dd; }
@media (max-width:760px) { .preference-options-grid { grid-template-columns:1fr; } }
</style>
<div class="view-intro"><p>Manage the choices shown in product creation and customer preferences. Disabling an option keeps existing product and customer records.</p></div>
<label>Search styles and colours <input class="select-control" type="search" placeholder="Search by name" data-filter-table="preferences"></label>
<div class="preference-options-grid"><div class="card wide"><div class="card-title">Add a style</div>
<form method="post" enctype="multipart/form-data" style="display:flex;flex-wrap:wrap;gap:12px;align-items:end">
<input type="hidden" name="csrf" value="<?= esc($_SESSION['admin_csrf']) ?>"><input type="hidden" name="action" value="add"><input type="hidden" name="type" value="style">
<label>Style name <input class="form-input" name="name" maxlength="80" required></label><label>Example image (JPG, PNG or WebP; max 700 KB) <input class="form-input" type="file" name="image" accept="image/jpeg,image/png,image/webp" required></label><button class="btn-primary">Add style</button></form>
<h3 style="margin-top:20px">Styles</h3><div class="preference-option-scroll"><table class="data-table"><thead><tr><th>Style</th><th>Status</th><th>Action</th></tr></thead><tbody>
<?php foreach ($options as $option): if ($option['option_type'] !== 'style') continue; ?><tr data-filter-group="preferences" data-search-text="<?= esc($option['name']) ?>"><td><?= esc($option['name']) ?></td><td><?= $option['is_active'] ? 'Active' : 'Inactive' ?></td><td><form method="post"><input type="hidden" name="csrf" value="<?= esc($_SESSION['admin_csrf']) ?>"><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= (int)$option['id'] ?>"><button class="btn-secondary"><?= $option['is_active'] ? 'Disable' : 'Restore' ?></button></form></td></tr><?php endforeach; ?>
</tbody></table></div></div>
<div class="card wide"><div class="card-title">Add a colour</div>
<form method="post" style="display:flex;flex-wrap:wrap;gap:12px;align-items:end"><input type="hidden" name="csrf" value="<?= esc($_SESSION['admin_csrf']) ?>"><input type="hidden" name="action" value="add"><input type="hidden" name="type" value="colour"><label>Colour name <input class="form-input" name="name" maxlength="50" required></label><label>Colour swatch <input type="color" name="colour_hex" value="#c4b7a6" required></label><button class="btn-primary">Add colour</button></form>
<h3 style="margin-top:20px">Colours</h3><div class="preference-option-scroll"><table class="data-table"><thead><tr><th>Colour</th><th>Status</th><th>Action</th></tr></thead><tbody>
<?php foreach ($options as $option): if ($option['option_type'] !== 'colour') continue; ?><tr data-filter-group="preferences" data-search-text="<?= esc($option['name']) ?>"><td><?= esc($option['name']) ?></td><td><?= $option['is_active'] ? 'Active' : 'Inactive' ?></td><td><form method="post"><input type="hidden" name="csrf" value="<?= esc($_SESSION['admin_csrf']) ?>"><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= (int)$option['id'] ?>"><button class="btn-secondary"><?= $option['is_active'] ? 'Disable' : 'Restore' ?></button></form></td></tr><?php endforeach; ?>
</tbody></table></div></div></div>
<?php include __DIR__ . '/includes/footer.php'; ?>
