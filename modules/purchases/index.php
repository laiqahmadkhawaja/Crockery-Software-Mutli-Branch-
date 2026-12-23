<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/csrf.php';
require_once __DIR__ . '/../../includes/functions.php';
requirePermission('purchases');

$conn = getDB();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $supplierId = (int)($_POST['supplier_id'] ?? 0);
    $productId = (int)($_POST['product_id'] ?? 0);
    $locRaw = $_POST['location'] ?? 'warehouse_1';
    [$locType, $locId] = explode('_', $locRaw);
    $locId = (int)$locId;
    $qty = max(1, (int)($_POST['qty'] ?? 1));
    $unitCost = (float)($_POST['unit_cost'] ?? 0);
    $paidAmount = (float)($_POST['paid_amount'] ?? 0);
    $total = round($qty * $unitCost, 2);

    $conn->begin_transaction();
    try {
        $grnNo = 'GRN-' . date('ymd') . '-' . mt_rand(100, 999);
        $uid = currentUser()['id'] ?? null;
        $stmt = $conn->prepare("INSERT INTO purchase_invoices (grn_no, supplier_id, location_type, location_id, total_amount, paid_amount, created_by) VALUES (?, ?, ?, ?, ?, ?, ?)");
        $stmt->bind_param('sisiddi', $grnNo, $supplierId, $locType, $locId, $total, $paidAmount, $uid);
        $stmt->execute();
        $pid = (int)$conn->insert_id;
        $stmt->close();

        $it = $conn->prepare("INSERT INTO purchase_invoice_items (purchase_id, product_id, qty, unit_cost, line_total) VALUES (?, ?, ?, ?, ?)");
        $it->bind_param('iiidd', $pid, $productId, $qty, $unitCost, $total);
        $it->execute();
        $it->close();

        // Weighted Average Cost (WAC) update on products.purchase_price
        $oldQty = (int)$conn->query("SELECT COALESCE(SUM(good_qty),0) FROM inventory_stock WHERE product_id = {$productId}")->fetch_row()[0];
        $oldCost = (float)($conn->query("SELECT purchase_price FROM products WHERE id = {$productId}")->fetch_row()[0] ?? 0);
        if ($oldQty + $qty > 0) {
            $newAvgCost = $oldQty > 0
                ? round((($oldQty * $oldCost) + ($qty * $unitCost)) / ($oldQty + $qty), 2)
                : round($unitCost, 2);
            $updCost = $conn->prepare("UPDATE products SET purchase_price = ? WHERE id = ?");
            $updCost->bind_param('di', $newAvgCost, $productId);
            $updCost->execute();
            $updCost->close();
        }

        adjustInventory($conn, $productId, $locType, $locId, $qty, 0, 0, 'PURCHASE_GRN', $grnNo, 'Stock received from supplier');

        $due = $total - $paidAmount;
        if ($due != 0) {
            $upd = $conn->prepare("UPDATE suppliers SET balance = balance + ? WHERE id = ?");
            $upd->bind_param('di', $due, $supplierId);
            $upd->execute();
            $upd->close();
        }

        $supName = $conn->query("SELECT name FROM suppliers WHERE id = {$supplierId}")->fetch_assoc()['name'] ?? 'Supplier';
        $brId = ($locType === 'branch') ? $locId : null;
        $txn = $conn->prepare("INSERT INTO transactions (ref_no, branch_id, txn_type, debit_account, credit_account, amount, party_type, party_id, party_name, description, created_by) VALUES (?, ?, 'Purchase', 'Inventory', 'Accounts Payable', ?, 'supplier', ?, ?, ?, ?)");
        $desc = "GRN {$grnNo} ({$qty} units)";
        $txn->bind_param('sidissi', $grnNo, $brId, $total, $supplierId, $supName, $desc, $uid);
        $txn->execute();
        $txn->close();

        $conn->commit();
        setFlash('success', "Purchase {$grnNo} recorded (" . money($total) . ").");
    } catch (Throwable $e) {
        $conn->rollback();
        setFlash('error', $e->getMessage());
    }
    header('Location: index.php');
    exit;
}

$pageTitle = 'Purchases & GRN';
require_once __DIR__ . '/../../includes/header.php';
$suppliers = $conn->query("SELECT * FROM suppliers ORDER BY name")->fetch_all(MYSQLI_ASSOC);
$products = $conn->query("SELECT id, sku, name, purchase_price FROM products WHERE is_active=1 ORDER BY name")->fetch_all(MYSQLI_ASSOC);
$warehouses = $conn->query("SELECT * FROM warehouses WHERE is_active=1 ORDER BY id")->fetch_all(MYSQLI_ASSOC);
$purchases = $conn->query("SELECT p.*, s.name AS supplier_name FROM purchase_invoices p JOIN suppliers s ON s.id = p.supplier_id ORDER BY p.id DESC LIMIT 25")->fetch_all(MYSQLI_ASSOC);
?>
<div class="row g-3">
    <div class="col-lg-4">
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white fw-bold">Receive Stock (GRN)</div>
            <div class="card-body">
                <form method="POST">
                    <?= csrfField() ?>
                    <div class="mb-2">
                        <label class="form-label small fw-semibold">Supplier *</label>
                        <select name="supplier_id" class="form-select form-select-sm" required>
                            <?php foreach ($suppliers as $s): ?>
                                <option value="<?= (int)$s['id'] ?>"><?= h($s['name']) ?> (Bal: <?= money($s['balance']) ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-semibold">Product *</label>
                        <select name="product_id" class="form-select form-select-sm" required>
                            <?php foreach ($products as $p): ?>
                                <option value="<?= (int)$p['id'] ?>">[<?= h($p['sku']) ?>] <?= h($p['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-semibold">Receiving Location *</label>
                        <select name="location" class="form-select form-select-sm" required>
                            <?php foreach ($warehouses as $w): ?>
                                <option value="warehouse_<?= (int)$w['id'] ?>">Warehouse: <?= h($w['name']) ?></option>
                            <?php endforeach; ?>
                            <?php foreach ($branches as $b): ?>
                                <option value="branch_<?= (int)$b['id'] ?>">Branch: <?= h($b['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="row g-2 mb-2">
                        <div class="col-6">
                            <label class="form-label small fw-semibold">Qty *</label>
                            <input type="number" name="qty" min="1" value="10" class="form-control form-control-sm" required>
                        </div>
                        <div class="col-6">
                            <label class="form-label small fw-semibold">Unit Cost *</label>
                            <input type="number" step="0.01" name="unit_cost" min="1" value="4200" class="form-control form-control-sm" required>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Paid Now (Rs.)</label>
                        <input type="number" step="0.01" name="paid_amount" value="0" class="form-control form-control-sm">
                    </div>
                    <button class="btn btn-dark btn-sm w-100">Save GRN & Update Stock</button>
                </form>
            </div>
        </div>
    </div>
    <div class="col-lg-8">
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white fw-bold">Purchase & GRN History</div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 small">
                    <thead class="table-light">
                        <tr><th>GRN #</th><th>Supplier</th><th>Location</th><th class="text-end">Total</th><th class="text-end">Paid</th><th>Date</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($purchases as $p): ?>
                        <tr>
                            <td class="fw-bold"><?= h($p['grn_no']) ?></td>
                            <td><?= h($p['supplier_name']) ?></td>
                            <td><?= h(getLocationName($conn, $p['location_type'], (int)$p['location_id'])) ?></td>
                            <td class="text-end fw-semibold"><?= money($p['total_amount']) ?></td>
                            <td class="text-end text-success"><?= money($p['paid_amount']) ?></td>
                            <td class="text-muted"><?= h(substr($p['created_at'], 0, 10)) ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
<?php include __DIR__ . '/../../includes/footer.php'; ?>
