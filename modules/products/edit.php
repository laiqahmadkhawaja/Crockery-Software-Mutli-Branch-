<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/csrf.php';
require_once __DIR__ . '/../../includes/functions.php';
requirePermission('products');

$conn = getDB();
$prodId = (int)($_GET['id'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $prodId = (int)($_POST['product_id'] ?? 0);
    $sku = trim($_POST['sku'] ?? '');
    $barcode = trim($_POST['barcode'] ?? '');
    $name = trim($_POST['name'] ?? '');
    $catId = (int)($_POST['category_id'] ?? 0);
    $subId = (int)($_POST['sub_category_id'] ?? 0);
    $supId = !empty($_POST['supplier_id']) ? (int)$_POST['supplier_id'] : null;
    $unit = trim($_POST['unit'] ?? 'Pc');
    $purchasePrice = (float)($_POST['purchase_price'] ?? 0);
    $retailPrice = (float)($_POST['retail_price'] ?? 0);
    $wholesalePrice = (float)($_POST['wholesale_price'] ?? 0);
    $minStock = (int)($_POST['min_stock'] ?? 5);
    $isActive = isset($_POST['is_active']) ? 1 : 0;

    $curr = $conn->query("SELECT image_path FROM products WHERE id = {$prodId}")->fetch_assoc();
    if (!$curr) {
        setFlash('error', 'Product not found.');
        header('Location: index.php');
        exit;
    }

    $imagePath = $curr['image_path'];
    if (!empty($_FILES['image']['name']) && $_FILES['image']['error'] === UPLOAD_ERR_OK) {
        $ext = strtolower(pathinfo($_FILES['image']['name'], PATHINFO_EXTENSION));
        if (in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'svg'], true)) {
            $dir = __DIR__ . '/../../uploads/products';
            if (!is_dir($dir)) mkdir($dir, 0775, true);
            $fname = 'prod_' . time() . '_' . mt_rand(100, 999) . '.' . $ext;
            if (move_uploaded_file($_FILES['image']['tmp_name'], $dir . '/' . $fname)) {
                $imagePath = 'uploads/products/' . $fname;
            }
        }
    }

    if ($sku !== '' && $name !== '' && $catId > 0 && $subId > 0) {
        $stmt = $conn->prepare("UPDATE products SET sku=?, barcode=?, name=?, category_id=?, sub_category_id=?, supplier_id=?, unit=?, image_path=?, purchase_price=?, retail_price=?, wholesale_price=?, min_stock=?, is_active=? WHERE id=?");
        $stmt->bind_param('sssiiissdddiii', $sku, $barcode, $name, $catId, $subId, $supId, $unit, $imagePath, $purchasePrice, $retailPrice, $wholesalePrice, $minStock, $isActive, $prodId);
        $stmt->execute();
        $stmt->close();
        logAudit($conn, 'EDIT_PRODUCT', "Updated product [{$sku}] {$name}");
        setFlash('success', "Product '{$name}' updated.");
        header('Location: index.php');
        exit;
    } else {
        setFlash('error', 'Please fill required fields.');
    }
}

$prod = $conn->query("SELECT * FROM products WHERE id = {$prodId}")->fetch_assoc();
if (!$prod) {
    setFlash('error', 'Product not found.');
    header('Location: index.php');
    exit;
}

$pageTitle = 'Edit Product';
require_once __DIR__ . '/../../includes/header.php';
$cats = $conn->query("SELECT * FROM categories ORDER BY name")->fetch_all(MYSQLI_ASSOC);
$subs = $conn->query("SELECT * FROM sub_categories ORDER BY name")->fetch_all(MYSQLI_ASSOC);
$sups = $conn->query("SELECT * FROM suppliers ORDER BY name")->fetch_all(MYSQLI_ASSOC);
?>

<div class="card border-0 shadow-sm">
    <div class="card-header bg-white d-flex justify-content-between align-items-center">
        <span class="fw-bold">Edit Product: <?= h($prod['name']) ?></span>
        <a href="index.php" class="btn btn-sm btn-outline-secondary">← Back to Catalog</a>
    </div>
    <div class="card-body">
        <form method="POST" enctype="multipart/form-data" class="row g-3">
            <?= csrfField() ?>
            <input type="hidden" name="product_id" value="<?= (int)$prod['id'] ?>">
            <div class="col-md-3">
                <label class="form-label small fw-semibold">SKU *</label>
                <input type="text" name="sku" class="form-control form-control-sm" value="<?= h($prod['sku']) ?>" required>
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-semibold">Barcode</label>
                <input type="text" name="barcode" class="form-control form-control-sm" value="<?= h($prod['barcode']) ?>">
            </div>
            <div class="col-md-6">
                <label class="form-label small fw-semibold">Product Name *</label>
                <input type="text" name="name" class="form-control form-control-sm" value="<?= h($prod['name']) ?>" required>
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-semibold">Main Category *</label>
                <select name="category_id" class="form-select form-select-sm" required>
                    <?php foreach ($cats as $c): ?>
                        <option value="<?= (int)$c['id'] ?>" <?= (int)$c['id'] === (int)$prod['category_id'] ? 'selected' : '' ?>><?= h($c['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-semibold">Sub-Category *</label>
                <select name="sub_category_id" class="form-select form-select-sm" required>
                    <?php foreach ($subs as $s): ?>
                        <option value="<?= (int)$s['id'] ?>" <?= (int)$s['id'] === (int)$prod['sub_category_id'] ? 'selected' : '' ?>><?= h($s['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-semibold">Supplier</label>
                <select name="supplier_id" class="form-select form-select-sm">
                    <option value="">None</option>
                    <?php foreach ($sups as $sup): ?>
                        <option value="<?= (int)$sup['id'] ?>" <?= (int)$sup['id'] === (int)$prod['supplier_id'] ? 'selected' : '' ?>><?= h($sup['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-semibold">Unit</label>
                <input type="text" name="unit" class="form-control form-control-sm" value="<?= h($prod['unit']) ?>">
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-semibold">Purchase Price (Rs.) *</label>
                <input type="number" step="0.01" name="purchase_price" class="form-control form-control-sm" value="<?= (float)$prod['purchase_price'] ?>" required>
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-semibold">Retail Price (Rs.) *</label>
                <input type="number" step="0.01" name="retail_price" class="form-control form-control-sm" value="<?= (float)$prod['retail_price'] ?>" required>
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-semibold">Wholesale Price (Rs.) *</label>
                <input type="number" step="0.01" name="wholesale_price" class="form-control form-control-sm" value="<?= (float)$prod['wholesale_price'] ?>" required>
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-semibold">Min Stock Alert</label>
                <input type="number" name="min_stock" class="form-control form-control-sm" value="<?= (int)$prod['min_stock'] ?>">
            </div>
            <div class="col-md-6 d-flex align-items-center gap-3">
                <img src="<?= BASE_URL . '/' . h($prod['image_path']) ?>?v=2" alt="" style="width:64px;height:64px;" class="object-fit-contain bg-light border rounded p-1">
                <div class="flex-grow-1">
                    <label class="form-label small fw-semibold">Replace Image (Optional)</label>
                    <input type="file" name="image" accept="image/*" class="form-control form-control-sm">
                </div>
            </div>
            <div class="col-md-3 d-flex align-items-center">
                <div class="form-check mt-3">
                    <input class="form-check-input" type="checkbox" name="is_active" id="prodActive" <?= $prod['is_active'] ? 'checked' : '' ?>>
                    <label class="form-check-label small fw-semibold" for="prodActive">Active Product</label>
                </div>
            </div>
            <div class="col-12">
                <button type="submit" class="btn btn-primary btn-sm px-4 fw-semibold">Save Changes</button>
            </div>
        </form>
    </div>
</div>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
