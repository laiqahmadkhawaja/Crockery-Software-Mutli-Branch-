<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/functions.php';
requirePermission('products');

$pageTitle = 'Products & Visual Catalog';
require_once __DIR__ . '/../../includes/header.php';

$catFilter = (int)($_GET['cat'] ?? 0);
$sql = "
    SELECT p.*, c.name AS cat_name, sc.name AS sub_name, sup.name AS supplier_name
    FROM products p
    JOIN categories c ON c.id = p.category_id
    JOIN sub_categories sc ON sc.id = p.sub_category_id
    LEFT JOIN suppliers sup ON sup.id = p.supplier_id
    " . ($catFilter > 0 ? "WHERE p.category_id = " . $catFilter : "") . "
    ORDER BY p.id DESC
";
$products = $conn->query($sql)->fetch_all(MYSQLI_ASSOC);
$categories = $conn->query("SELECT * FROM categories ORDER BY name")->fetch_all(MYSQLI_ASSOC);
$whBr = $activeBranchId > 0 ? "WHERE (branch_id = {$activeBranchId} OR branch_id IS NULL)" : "";
$warehouses = $conn->query("SELECT * FROM warehouses {$whBr} ORDER BY id")->fetch_all(MYSQLI_ASSOC);

$stockRows = $conn->query("SELECT * FROM inventory_stock")->fetch_all(MYSQLI_ASSOC);
$stockMap = [];
foreach ($stockRows as $sr) {
    $stockMap[$sr['product_id']][$sr['location_type'] . '_' . $sr['location_id']] = $sr;
}
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div class="d-flex flex-wrap align-items-center gap-2">
        <div class="btn-group btn-group-sm">
            <a href="index.php" class="btn <?= $catFilter === 0 ? 'btn-dark' : 'btn-outline-secondary' ?>">All</a>
            <?php foreach ($categories as $c): ?>
                <a href="?cat=<?= (int)$c['id'] ?>" class="btn <?= $catFilter === (int)$c['id'] ? 'btn-warning fw-semibold' : 'btn-outline-secondary' ?>"><?= h($c['name']) ?></a>
            <?php endforeach; ?>
        </div>
        <input type="text" id="prodSearch" onkeyup="filterProducts()" class="form-control form-control-sm" style="width:220px;" placeholder="Search SKU, barcode, name...">
    </div>
    <a href="create.php" class="btn btn-dark btn-sm"><i class="bi bi-plus-lg"></i> Add Product</a>
</div>

<div class="card border-0 shadow-sm">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0 small" id="prodTable">
            <thead class="table-light">
                <tr>
                    <th style="width:56px;">Image</th>
                    <th>SKU / Barcode</th>
                    <th>Product Name</th>
                    <th>Category</th>
                    <th class="text-end">Purchase</th>
                    <th class="text-end">Retail</th>
                    <th class="text-end">Wholesale</th>
                    <th>Stock Locations</th>
                    <th>Status</th>
                    <th class="text-end">Action</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($products)): ?>
                    <tr><td colspan="10" class="text-center text-muted py-4">No products found.</td></tr>
                <?php else: foreach ($products as $p):
                    $pid = (int)$p['id'];
                    $locs = $stockMap[$pid] ?? [];
                ?>
                <tr class="prod-row" data-search="<?= h(strtolower($p['sku'] . ' ' . $p['barcode'] . ' ' . $p['name'] . ' ' . $p['cat_name'] . ' ' . $p['sub_name'])) ?>">
                    <td>
                        <img src="<?= BASE_URL . '/' . h($p['image_path']) ?>?v=2" alt="" style="width:44px;height:44px;" class="object-fit-contain bg-light rounded border p-0.5">
                    </td>
                    <td>
                        <div class="fw-bold"><?= h($p['sku']) ?></div>
                        <div class="text-muted" style="font-size:0.75rem;"><?= h($p['barcode']) ?></div>
                    </td>
                    <td>
                        <div class="fw-semibold text-dark"><?= h($p['name']) ?></div>
                        <div class="text-muted" style="font-size:0.75rem;">Unit: <?= h($p['unit']) ?></div>
                    </td>
                    <td>
                        <span class="badge bg-warning-subtle text-warning-emphasis"><?= h($p['cat_name']) ?> › <?= h($p['sub_name']) ?></span>
                    </td>
                    <td class="text-end"><?= money($p['purchase_price']) ?></td>
                    <td class="text-end fw-semibold"><?= money($p['retail_price']) ?></td>
                    <td class="text-end text-primary fw-semibold"><?= money($p['wholesale_price']) ?></td>
                    <td>
                        <div class="d-flex flex-wrap gap-1">
                            <?php foreach ($branches as $b):
                                if ($activeBranchId > 0 && (int)$b['id'] !== $activeBranchId) continue;
                                $st = $locs['branch_' . $b['id']] ?? ['good_qty' => 0];
                            ?>
                                <span class="badge bg-primary-subtle text-primary-emphasis"><?= h($b['code']) ?>: <?= (int)$st['good_qty'] ?></span>
                            <?php endforeach; ?>
                            <?php foreach ($warehouses as $w):
                                $st = $locs['warehouse_' . $w['id']] ?? ['good_qty' => 0];
                            ?>
                                <span class="badge bg-warning-subtle text-warning-emphasis"><?= h($w['code']) ?>: <?= (int)$st['good_qty'] ?></span>
                            <?php endforeach; ?>
                        </div>
                    </td>
                    <td>
                        <span class="badge <?= $p['is_active'] ? 'bg-success' : 'bg-secondary' ?>"><?= $p['is_active'] ? 'Active' : 'Inactive' ?></span>
                    </td>
                    <td class="text-end">
                        <?php if (canFeature('products', 'edit')): ?>
                            <a href="edit.php?id=<?= $pid ?>" class="btn btn-sm btn-outline-primary py-0 px-2">Edit</a>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>

<script>
function filterProducts() {
    const q = document.getElementById('prodSearch').value.toLowerCase();
    document.querySelectorAll('.prod-row').forEach(tr => {
        tr.style.display = tr.dataset.search.includes(q) ? '' : 'none';
    });
}
</script>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
