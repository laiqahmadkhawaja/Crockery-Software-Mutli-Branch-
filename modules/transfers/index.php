<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/csrf.php';
require_once __DIR__ . '/../../includes/functions.php';
requirePermission('transfers');

$conn = getDB();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'dispatch') {
        $productId = (int)($_POST['product_id'] ?? 0);
        $fromRaw = $_POST['from_location'] ?? '';
        $toRaw = $_POST['to_location'] ?? '';
        $qty = max(1, (int)($_POST['qty'] ?? 1));
        $note = trim($_POST['note'] ?? '');

        if ($productId > 0 && $fromRaw !== '' && $toRaw !== '' && $fromRaw !== $toRaw) {
            [$fromType, $fromId] = explode('_', $fromRaw);
            [$toType, $toId] = explode('_', $toRaw);
            $fromId = (int)$fromId;
            $toId = (int)$toId;

            $conn->begin_transaction();
            try {
                $stmt = $conn->prepare("SELECT good_qty FROM inventory_stock WHERE product_id=? AND location_type=? AND location_id=? FOR UPDATE");
                $stmt->bind_param('isi', $productId, $fromType, $fromId);
                $stmt->execute();
                $avail = (int)($stmt->get_result()->fetch_assoc()['good_qty'] ?? 0);
                $stmt->close();

                if ($avail < $qty) {
                    throw new RuntimeException("Insufficient stock at source (Available: {$avail}).");
                }

                $trNo = 'TRF-' . date('ymd') . '-' . mt_rand(100, 999);
                $uid = currentUser()['id'] ?? null;
                $ins = $conn->prepare("INSERT INTO stock_transfers (transfer_no, from_type, from_id, to_type, to_id, status, note, created_by) VALUES (?, ?, ?, ?, ?, 'dispatched', ?, ?)");
                $ins->bind_param('ssiiisi', $trNo, $fromType, $fromId, $toType, $toId, $note, $uid);
                // fix bind types: s, s, i, s, i, s, i -> 'ssisisi'
                $ins->close();
                $ins = $conn->prepare("INSERT INTO stock_transfers (transfer_no, from_type, from_id, to_type, to_id, status, note, created_by) VALUES (?, ?, ?, ?, ?, 'dispatched', ?, ?)");
                $ins->bind_param('ssisisi', $trNo, $fromType, $fromId, $toType, $toId, $note, $uid);
                $ins->execute();
                $trId = (int)$conn->insert_id;
                $ins->close();

                $it = $conn->prepare("INSERT INTO stock_transfer_items (transfer_id, product_id, qty) VALUES (?, ?, ?)");
                $it->bind_param('iii', $trId, $productId, $qty);
                $it->execute();
                $it->close();

                // Deduct source good_qty & add destination in_transit_qty
                adjustInventory($conn, $productId, $fromType, $fromId, -$qty, 0, 0, 'TRANSFER_OUT', $trNo, 'Dispatched to ' . getLocationName($conn, $toType, $toId));
                adjustInventory($conn, $productId, $toType, $toId, 0, $qty, 0, 'IN_TRANSIT', $trNo, 'In-transit from ' . getLocationName($conn, $fromType, $fromId));

                $conn->commit();
                setFlash('success', "Transfer {$trNo} dispatched ({$qty} units in-transit).");
            } catch (Throwable $e) {
                $conn->rollback();
                setFlash('error', $e->getMessage());
            }
        } else {
            setFlash('error', 'Source and destination must be different.');
        }
    } elseif ($action === 'receive') {
        $trId = (int)($_POST['transfer_id'] ?? 0);
        $conn->begin_transaction();
        try {
            $tr = $conn->query("SELECT * FROM stock_transfers WHERE id = {$trId} AND status = 'dispatched' FOR UPDATE")->fetch_assoc();
            if (!$tr) throw new RuntimeException('Transfer already received or not found.');

            $items = $conn->query("SELECT * FROM stock_transfer_items WHERE transfer_id = {$trId}")->fetch_all(MYSQLI_ASSOC);
            foreach ($items as $item) {
                adjustInventory($conn, (int)$item['product_id'], $tr['to_type'], (int)$tr['to_id'], (int)$item['qty'], -(int)$item['qty'], 0, 'TRANSFER_IN', $tr['transfer_no'], 'Received transfer');
            }
            $conn->query("UPDATE stock_transfers SET status = 'received', received_at = NOW() WHERE id = {$trId}");
            $conn->commit();
            setFlash('success', "Transfer {$tr['transfer_no']} received and added to stock.");
        } catch (Throwable $e) {
            $conn->rollback();
            setFlash('error', $e->getMessage());
        }
    }
    header('Location: index.php');
    exit;
}

$pageTitle = 'Stock Transfers (In-Transit Tracking)';
require_once __DIR__ . '/../../includes/header.php';

$warehouses = $conn->query("SELECT * FROM warehouses WHERE is_active=1 ORDER BY id")->fetch_all(MYSQLI_ASSOC);
$products = $conn->query("SELECT id, sku, name FROM products WHERE is_active=1 ORDER BY name")->fetch_all(MYSQLI_ASSOC);
$transfers = $conn->query("
    SELECT t.*, ti.qty, p.sku, p.name AS product_name, p.image_path
    FROM stock_transfers t
    JOIN stock_transfer_items ti ON ti.transfer_id = t.id
    JOIN products p ON p.id = ti.product_id
    ORDER BY t.id DESC LIMIT 30
")->fetch_all(MYSQLI_ASSOC);
?>

<div class="row g-3">
    <div class="col-lg-4">
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white fw-bold">Dispatch Stock Transfer</div>
            <div class="card-body">
                <form method="POST">
                    <?= csrfField() ?>
                    <input type="hidden" name="action" value="dispatch">
                    <div class="mb-2">
                        <label class="form-label small fw-semibold">Product *</label>
                        <select name="product_id" class="form-select form-select-sm" required>
                            <?php foreach ($products as $p): ?>
                                <option value="<?= (int)$p['id'] ?>">[<?= h($p['sku']) ?>] <?= h($p['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-semibold">From (Source) *</label>
                        <select name="from_location" class="form-select form-select-sm" required>
                            <?php foreach ($warehouses as $w): ?>
                                <option value="warehouse_<?= (int)$w['id'] ?>">Warehouse: <?= h($w['code']) ?> - <?= h($w['name']) ?></option>
                            <?php endforeach; ?>
                            <?php foreach ($branches as $b): ?>
                                <option value="branch_<?= (int)$b['id'] ?>">Branch: <?= h($b['code']) ?> - <?= h($b['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-semibold">To (Destination) *</label>
                        <select name="to_location" class="form-select form-select-sm" required>
                            <?php foreach ($branches as $b): ?>
                                <option value="branch_<?= (int)$b['id'] ?>">Branch: <?= h($b['code']) ?> - <?= h($b['name']) ?></option>
                            <?php endforeach; ?>
                            <?php foreach ($warehouses as $w): ?>
                                <option value="warehouse_<?= (int)$w['id'] ?>">Warehouse: <?= h($w['code']) ?> - <?= h($w['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-semibold">Quantity *</label>
                        <input type="number" name="qty" min="1" value="5" class="form-control form-control-sm" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Note</label>
                        <input type="text" name="note" class="form-control form-control-sm" placeholder="Gate pass / remarks">
                    </div>
                    <button class="btn btn-dark btn-sm w-100">Dispatch Transfer</button>
                </form>
            </div>
        </div>
    </div>
    <div class="col-lg-8">
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white fw-bold">Transfer Register</div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 small">
                    <thead class="table-light">
                        <tr><th>Transfer #</th><th>Product</th><th>From</th><th>To</th><th class="text-end">Qty</th><th>Status</th><th class="text-end">Action</th></tr>
                    </thead>
                    <tbody>
                        <?php if (empty($transfers)): ?>
                            <tr><td colspan="7" class="text-center text-muted py-4">No transfers yet.</td></tr>
                        <?php else: ?>
                            <?php foreach ($transfers as $t): ?>
                            <tr>
                                <td class="fw-bold"><?= h($t['transfer_no']) ?></td>
                                <td>
                                    <div class="d-flex align-items-center gap-2">
                                        <img src="<?= BASE_URL . '/' . h($t['image_path']) ?>?v=2" alt="" style="width:32px;height:32px;" class="object-fit-contain bg-light rounded border p-0.5">
                                        <span><?= h($t['product_name']) ?></span>
                                    </div>
                                </td>
                                <td><?= h(getLocationName($conn, $t['from_type'], (int)$t['from_id'])) ?></td>
                                <td><?= h(getLocationName($conn, $t['to_type'], (int)$t['to_id'])) ?></td>
                                <td class="text-end fw-bold"><?= (int)$t['qty'] ?></td>
                                <td>
                                    <span class="badge <?= $t['status'] === 'received' ? 'bg-success' : 'bg-warning text-dark' ?>">
                                        <?= $t['status'] === 'received' ? 'Received' : 'In-Transit' ?>
                                    </span>
                                </td>
                                <td class="text-end">
                                    <?php if ($t['status'] === 'dispatched'): ?>
                                        <form method="POST" class="d-inline">
                                            <?= csrfField() ?>
                                            <input type="hidden" name="action" value="receive">
                                            <input type="hidden" name="transfer_id" value="<?= (int)$t['id'] ?>">
                                            <button class="btn btn-sm btn-success">Confirm Receive</button>
                                        </form>
                                    <?php else: ?>
                                        <span class="text-muted"><?= h(substr($t['received_at'] ?? '', 0, 10)) ?></span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
<?php include __DIR__ . '/../../includes/footer.php'; ?>
