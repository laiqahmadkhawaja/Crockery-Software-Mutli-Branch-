<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/csrf.php';
require_once __DIR__ . '/../../includes/functions.php';
requirePermission('products');

$conn = getDB();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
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
    $initQty = (int)($_POST['init_qty'] ?? 0);
    $locRaw = $_POST['init_location'] ?? 'warehouse_1';
    [$locType, $locId] = explode('_', $locRaw);

    $imagePath = 'uploads/products/dinner_set.svg';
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
        $conn->begin_transaction();
        try {
            $stmt = $conn->prepare("INSERT INTO products (sku, barcode, name, category_id, sub_category_id, supplier_id, unit, image_path, purchase_price, retail_price, wholesale_price, min_stock) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            $stmt->bind_param('sssiiissdddi', $sku, $barcode, $name, $catId, $subId, $supId, $unit, $imagePath, $purchasePrice, $retailPrice, $wholesalePrice, $minStock);
            $stmt->execute();
            $pid = (int)$conn->insert_id;
            $stmt->close();

            if ($initQty > 0) {
                adjustInventory($conn, $pid, $locType, (int)$locId, $initQty, 0, 0, 'OPENING_STOCK', $sku, 'Opening stock');
            }
            $conn->commit();
            setFlash('success', "Product '{$name}' added successfully.");
            header('Location: index.php');
            exit;
        } catch (Throwable $e) {
            $conn->rollback();
            setFlash('error', $e->getMessage());
        }
    } else {
        setFlash('error', 'Please fill required fields.');
    }
}

$pageTitle = 'Add New Product';
require_once __DIR__ . '/../../includes/header.php';
$cats = $conn->query("SELECT * FROM categories ORDER BY name")->fetch_all(MYSQLI_ASSOC);
$subs = $conn->query("SELECT * FROM sub_categories ORDER BY name")->fetch_all(MYSQLI_ASSOC);
$sups = $conn->query("SELECT * FROM suppliers ORDER BY name")->fetch_all(MYSQLI_ASSOC);
$whs = $conn->query("SELECT * FROM warehouses ORDER BY id")->fetch_all(MYSQLI_ASSOC);
?>

<div class="card border-0 shadow-sm">
    <div class="card-header bg-white d-flex justify-content-between align-items-center">
        <span class="fw-bold">Product Details</span>
        <a href="index.php" class="btn btn-sm btn-outline-secondary">Back to Catalog</a>
    </div>
    <div class="card-body">
        <form method="POST" enctype="multipart/form-data" class="row g-3">
            <?= csrfField() ?>
            <div class="col-md-3">
                <label class="form-label small fw-semibold">SKU *</label>
                <input type="text" name="sku" class="form-control form-control-sm" required>
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-semibold">Barcode</label>
                <input type="text" name="barcode" class="form-control form-control-sm">
            </div>
            <div class="col-md-6">
                <label class="form-label small fw-semibold">Product Name *</label>
                <input type="text" name="name" class="form-control form-control-sm" required>
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-semibold">Main Category *</label>
                <select name="category_id" class="form-select form-select-sm" required>
                    <?php foreach ($cats as $c): ?>
                        <option value="<?= (int)$c['id'] ?>"><?= h($c['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-semibold">Sub-Category *</label>
                <select name="sub_category_id" class="form-select form-select-sm" required>
                    <?php foreach ($subs as $s): ?>
                        <option value="<?= (int)$s['id'] ?>"><?= h($s['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-semibold">Supplier</label>
                <select name="supplier_id" class="form-select form-select-sm">
                    <?php foreach ($sups as $sup): ?>
                        <option value="<?= (int)$sup['id'] ?>"><?= h($sup['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-semibold">Unit</label>
                <input type="text" name="unit" class="form-control form-control-sm" value="Pc">
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-semibold">Purchase Price (Rs.) *</label>
                <input type="number" step="0.01" name="purchase_price" class="form-control form-control-sm" required>
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-semibold">Retail Price (Rs.) *</label>
                <input type="number" step="0.01" name="retail_price" class="form-control form-control-sm" required>
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-semibold">Wholesale Price (Rs.) *</label>
                <input type="number" step="0.01" name="wholesale_price" class="form-control form-control-sm" required>
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-semibold">Min Stock Alert</label>
                <input type="number" name="min_stock" class="form-control form-control-sm" value="5">
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-semibold">Opening Stock Qty</label>
                <input type="number" name="init_qty" class="form-control form-control-sm" value="10">
            </div>
            <div class="col-md-4">
                <label class="form-label small fw-semibold">Opening Location</label>
                <select name="init_location" class="form-select form-select-sm">
                    <?php foreach ($whs as $w): ?>
                        <option value="warehouse_<?= (int)$w['id'] ?>">Warehouse: <?= h($w['name']) ?></option>
                    <?php endforeach; ?>
                    <?php foreach ($branches as $b): ?>
                        <option value="branch_<?= (int)$b['id'] ?>">Branch: <?= h($b['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-5">
                <label class="form-label small fw-semibold">Product Image</label>
                <input type="file" name="image" accept="image/*" class="form-control form-control-sm">
            </div>
            <div class="col-12">
                <button type="submit" class="btn btn-dark btn-sm px-4">Save Product</button>
            </div>
        </form>
    </div>
</div>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
