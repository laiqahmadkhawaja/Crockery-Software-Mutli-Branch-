<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/csrf.php';
require_once __DIR__ . '/../../includes/functions.php';
requirePermission('bad-stock');

$conn = getDB();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = $_POST['action'] ?? '';
    if ($action === 'log_bad') {
        $productId = (int)($_POST['product_id'] ?? 0);
        $locRaw = $_POST['location'] ?? 'branch_1';
        [$locType, $locId] = explode('_', $locRaw);
        $locId = (int)$locId;
        $qty = max(1, (int)($_POST['qty'] ?? 1));
        $reason = trim($_POST['reason'] ?? 'Breakage / Damage');

        $photoPath = '';
        if (!empty($_FILES['photo']['name']) && $_FILES['photo']['error'] === UPLOAD_ERR_OK) {
            $ext = strtolower(pathinfo($_FILES['photo']['name'], PATHINFO_EXTENSION));
            if (in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
                $dir = __DIR__ . '/../../uploads/bad-stock';
                if (!is_dir($dir)) mkdir($dir, 0775, true);
                $fname = 'bad_' . time() . '_' . mt_rand(100, 999) . '.' . $ext;
                if (move_uploaded_file($_FILES['photo']['tmp_name'], $dir . '/' . $fname)) {
                    $photoPath = 'uploads/bad-stock/' . $fname;
                }
            }
        }

        $prod = $conn->query("SELECT * FROM products WHERE id = {$productId}")->fetch_assoc();
        if ($prod) {
            $conn->begin_transaction();
            try {
                $claimNo = 'CLM-' . date('ymd') . '-' . mt_rand(100, 999);
                $uid = currentUser()['id'] ?? null;
                adjustInventory($conn, $productId, $locType, $locId, -$qty, 0, $qty, 'BAD_STOCK', $claimNo, $reason);

                $ins = $conn->prepare("INSERT INTO bad_stock_logs (claim_no, product_id, location_type, location_id, supplier_id, qty, unit_cost, reason, photo_path, status, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending', ?)");
                $ins->bind_param('sisiiidssi', $claimNo, $productId, $locType, $locId, $prod['supplier_id'], $qty, $prod['purchase_price'], $reason, $photoPath, $uid);
                $ins->execute();
                $ins->close();

                $conn->commit();
                setFlash('success', "Claim {$claimNo} logged for {$qty} × {$prod['name']}.");
            } catch (Throwable $e) {
                $conn->rollback();
                setFlash('error', $e->getMessage());
            }
        }
    } elseif ($action === 'settle') {
        $logId = (int)($_POST['log_id'] ?? 0);
        $type = $_POST['settlement_type'] ?? 'replaced';
        $log = $conn->query("SELECT b.*, p.name AS prod_name, s.name AS sup_name FROM bad_stock_logs b JOIN products p ON p.id = b.product_id LEFT JOIN suppliers s ON s.id = b.supplier_id WHERE b.id = {$logId} AND b.status = 'pending'")->fetch_assoc();

        if ($log) {
            $conn->begin_transaction();
            try {
                $val = round((float)$log['unit_cost'] * (int)$log['qty'], 2);
                adjustInventory($conn, (int)$log['product_id'], $log['location_type'], (int)$log['location_id'], 0, 0, -(int)$log['qty'], 'CLAIM_CLEAR', $log['claim_no'], 'Claim settled: ' . $type);

                if ($type === 'replaced') {
                    adjustInventory($conn, (int)$log['product_id'], $log['location_type'], (int)$log['location_id'], (int)$log['qty'], 0, 0, 'CLAIM_REPLACE', $log['claim_no'], 'Vendor replacement received');
                } elseif ($type === 'credited' && !empty($log['supplier_id'])) {
                    $conn->query("UPDATE suppliers SET balance = GREATEST(0, balance - {$val}) WHERE id = " . (int)$log['supplier_id']);
                    $uid = currentUser()['id'] ?? null;
                    $brId = ($log['location_type'] === 'branch') ? (int)$log['location_id'] : null;
                    $txn = $conn->prepare("INSERT INTO transactions (ref_no, branch_id, txn_type, debit_account, credit_account, amount, party_type, party_id, party_name, description, created_by) VALUES (?, ?, 'Vendor Claim', 'Accounts Payable', 'Bad Stock Recovery', ?, 'supplier', ?, ?, ?, ?)");
                    $desc = "Credit note for {$log['claim_no']}";
                    $txn->bind_param('sidissi', $log['claim_no'], $brId, $val, $log['supplier_id'], $log['sup_name'], $desc, $uid);
                    $txn->execute();
                    $txn->close();
                }

                $upd = $conn->prepare("UPDATE bad_stock_logs SET status = ?, settled_at = NOW() WHERE id = ?");
                $upd->bind_param('si', $type, $logId);
                $upd->execute();
                $upd->close();

                $conn->commit();
                setFlash('success', "Claim {$log['claim_no']} settled as " . strtoupper($type) . ".");
            } catch (Throwable $e) {
                $conn->rollback();
                setFlash('error', $e->getMessage());
            }
        }
    }
    header('Location: index.php');
    exit;
}

$pageTitle = 'Bad Stock & Vendor Claims';
require_once __DIR__ . '/../../includes/header.php';
$whBr = $activeBranchId > 0 ? "AND (branch_id = {$activeBranchId} OR branch_id IS NULL)" : "";
$badBr = $activeBranchId > 0 ? "WHERE b.location_type='branch' AND b.location_id={$activeBranchId}" : "";
$warehouses = $conn->query("SELECT * FROM warehouses WHERE is_active=1 {$whBr} ORDER BY id")->fetch_all(MYSQLI_ASSOC);
$products = $conn->query("SELECT id, sku, name FROM products WHERE is_active=1 ORDER BY name")->fetch_all(MYSQLI_ASSOC);
$logs = $conn->query("
    SELECT b.*, p.name AS product_name, p.sku, p.image_path, s.name AS supplier_name
    FROM bad_stock_logs b
    JOIN products p ON p.id = b.product_id
    LEFT JOIN suppliers s ON s.id = b.supplier_id
    {$badBr}
    ORDER BY FIELD(b.status,'pending','replaced','credited','written_off'), b.id DESC
")->fetch_all(MYSQLI_ASSOC);
?>

<div class="row g-3">
    <div class="col-lg-4">
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white fw-bold">Record Damaged / Bad Stock</div>
            <div class="card-body">
                <form method="POST" enctype="multipart/form-data">
                    <?= csrfField() ?>
                    <input type="hidden" name="action" value="log_bad">
                    <div class="mb-2">
                        <label class="form-label small fw-semibold">Product *</label>
                        <select name="product_id" class="form-select form-select-sm" required>
                            <?php foreach ($products as $p): ?>
                                <option value="<?= (int)$p['id'] ?>">[<?= h($p['sku']) ?>] <?= h($p['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-semibold">Location *</label>
                        <select name="location" class="form-select form-select-sm" required>
                            <?php foreach ($branches as $b):
                                if ($activeBranchId > 0 && (int)$b['id'] !== $activeBranchId) continue;
                            ?>
                                <option value="branch_<?= (int)$b['id'] ?>"><?= h($b['code']) ?> - <?= h($b['name']) ?></option>
                            <?php endforeach; ?>
                            <?php foreach ($warehouses as $w): ?>
                                <option value="warehouse_<?= (int)$w['id'] ?>"><?= h($w['code']) ?> - <?= h($w['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-semibold">Quantity *</label>
                        <input type="number" name="qty" min="1" value="1" class="form-control form-control-sm" required>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-semibold">Damage Reason *</label>
                        <input type="text" name="reason" class="form-control form-control-sm" required placeholder="e.g. Broken during transit">
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Damage Photo (Optional)</label>
                        <input type="file" name="photo" accept="image/*" class="form-control form-control-sm">
                    </div>
                    <button class="btn btn-danger btn-sm w-100">Log Bad Stock</button>
                </form>
            </div>
        </div>
    </div>

    <div class="col-lg-8">
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white fw-bold">Vendor Claims & Settlements</div>
            <div class="list-group list-group-flush">
                <?php foreach ($logs as $l):
                    $val = (float)$l['unit_cost'] * (int)$l['qty'];
                    $img = $l['photo_path'] ?: $l['image_path'];
                ?>
                <div class="list-group-item d-flex flex-wrap justify-content-between align-items-center gap-3 py-3">
                    <div class="d-flex align-items-center gap-3">
                        <img src="<?= BASE_URL . '/' . h($img) ?>" alt="" style="width:52px; height:52px;" class="object-fit-contain bg-light border rounded p-1">
                        <div>
                            <div class="fw-bold small">
                                <?= h($l['claim_no']) ?> — <?= h($l['product_name']) ?>
                                <span class="badge ms-1 <?= $l['status'] === 'pending' ? 'bg-danger' : 'bg-success' ?>"><?= strtoupper(h($l['status'])) ?></span>
                            </div>
                            <div class="text-muted small">
                                Qty: <strong><?= (int)$l['qty'] ?></strong> • Value: <strong><?= money($val) ?></strong> • Vendor: <?= h($l['supplier_name'] ?? 'N/A') ?>
                            </div>
                            <div class="text-muted" style="font-size:0.75rem;"><?= h(getLocationName($conn, $l['location_type'], (int)$l['location_id'])) ?> • <?= h($l['reason']) ?></div>
                        </div>
                    </div>
                    <?php if ($l['status'] === 'pending'): ?>
                        <form method="POST" class="d-flex gap-1">
                            <?= csrfField() ?>
                            <input type="hidden" name="action" value="settle">
                            <input type="hidden" name="log_id" value="<?= (int)$l['id'] ?>">
                            <button name="settlement_type" value="replaced" class="btn btn-sm btn-success">Replace</button>
                            <button name="settlement_type" value="credited" class="btn btn-sm btn-primary">Credit Note</button>
                            <button name="settlement_type" value="written_off" class="btn btn-sm btn-outline-secondary">Write Off</button>
                        </form>
                    <?php endif; ?>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
</div>
<?php include __DIR__ . '/../../includes/footer.php'; ?>
