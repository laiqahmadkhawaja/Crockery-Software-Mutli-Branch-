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
    <div class="btn-group btn-group-sm">
        <a href="index.php" class="btn <?= $catFilter === 0 ? 'btn-dark' : 'btn-outline-secondary' ?>">All</a>
        <?php foreach ($categories as $c): ?>
            <a href="?cat=<?= (int)$c['id'] ?>" class="btn <?= $catFilter === (int)$c['id'] ? 'btn-warning fw-semibold' : 'btn-outline-secondary' ?>"><?= h($c['name']) ?></a>
        <?php endforeach; ?>
    </div>
    <a href="create.php" class="btn btn-dark btn-sm"><i class="bi bi-plus-lg"></i> Add Product</a>
</div>

<div class="row g-3">
    <?php foreach ($products as $p):
        $pid = (int)$p['id'];
        $locs = $stockMap[$pid] ?? [];
    ?>
    <div class="col-12 col-md-6 col-xl-4">
        <div class="card border-0 shadow-sm h-100">
            <div class="bg-light border-bottom p-2 text-center position-relative" style="height:170px;">
                <img src="<?= BASE_URL . '/' . h($p['image_path']) ?>?v=2" alt="<?= h($p['name']) ?>" class="h-100 mw-100 object-fit-contain">
                <span class="badge bg-dark position-absolute top-0 start-0 m-2"><?= h($p['sku']) ?></span>
                <span class="badge bg-warning text-dark position-absolute top-0 end-0 m-2"><?= h($p['cat_name']) ?> › <?= h($p['sub_name']) ?></span>
            </div>
            <div class="card-body d-flex flex-column">
                <div class="d-flex justify-content-between align-items-start gap-2 mb-1">
                    <h6 class="fw-bold mb-0"><?= h($p['name']) ?></h6>
                    <a href="edit.php?id=<?= $pid ?>" class="btn btn-sm btn-outline-primary py-0 px-2" style="font-size:0.75rem;">Edit</a>
                </div>
                <div class="text-muted small mb-2">Barcode: <?= h($p['barcode']) ?> • Unit: <?= h($p['unit']) ?><?= !$p['is_active'] ? ' • <span class="text-danger fw-semibold">Inactive</span>' : '' ?></div>
                <div class="row g-1 text-center bg-light rounded p-2 mb-2 small">
                    <div class="col-4"><div class="text-muted" style="font-size:0.7rem;">Purchase</div><strong><?= money($p['purchase_price']) ?></strong></div>
                    <div class="col-4"><div class="text-muted" style="font-size:0.7rem;">Retail</div><strong class="text-dark"><?= money($p['retail_price']) ?></strong></div>
                    <div class="col-4"><div class="text-muted" style="font-size:0.7rem;">Wholesale</div><strong class="text-primary"><?= money($p['wholesale_price']) ?></strong></div>
                </div>
                <div class="mt-auto small">
                    <div class="fw-semibold text-muted mb-1" style="font-size:0.75rem;">Stock Locations:</div>
                    <div class="row g-1">
                        <?php foreach ($branches as $b):
                            if ($activeBranchId > 0 && (int)$b['id'] !== $activeBranchId) continue;
                            $st = $locs['branch_' . $b['id']] ?? ['good_qty' => 0, 'in_transit_qty' => 0, 'bad_qty' => 0];
                        ?>
                        <div class="col-6">
                            <div class="bg-primary-subtle text-primary-emphasis px-2 py-1 rounded d-flex justify-content-between" style="font-size:0.75rem;">
                                <span><?= h($b['code']) ?></span>
                                <strong><?= (int)$st['good_qty'] ?></strong>
                            </div>
                        </div>
                        <?php endforeach; ?>
                        <?php foreach ($warehouses as $w):
                            $st = $locs['warehouse_' . $w['id']] ?? ['good_qty' => 0, 'in_transit_qty' => 0, 'bad_qty' => 0];
                        ?>
                        <div class="col-6">
                            <div class="bg-warning-subtle text-warning-emphasis px-2 py-1 rounded d-flex justify-content-between" style="font-size:0.75rem;">
                                <span><?= h($w['code']) ?></span>
                                <strong><?= (int)$st['good_qty'] ?></strong>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <?php endforeach; ?>
</div>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
