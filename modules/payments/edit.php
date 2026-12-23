<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/csrf.php';
require_once __DIR__ . '/../../includes/functions.php';
requirePermission('payments');

$conn = getDB();
$payId = (int)($_GET['id'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $payId = (int)($_POST['payment_id'] ?? 0);
    $newAmt = (float)($_POST['amount'] ?? 0);
    $method = ($_POST['method'] ?? 'Cash') === 'Bank' ? 'Bank' : 'Cash';
    $desc = trim($_POST['description'] ?? '');

    if ($newAmt > 0) {
        $conn->begin_transaction();
        try {
            $old = $conn->query("SELECT * FROM transactions WHERE id = {$payId} AND txn_type IN ('Supplier Payment','Customer Receipt') FOR UPDATE")->fetch_assoc();
            if (!$old) throw new RuntimeException('Payment record not found.');

            $delta = round($newAmt - (float)$old['amount'], 2);
            if ($delta != 0 && !empty($old['party_id'])) {
                if ($old['txn_type'] === 'Supplier Payment') {
                    $conn->query("UPDATE suppliers SET balance = GREATEST(0, balance - ({$delta})) WHERE id = " . (int)$old['party_id']);
                } else {
                    $conn->query("UPDATE customers SET balance = GREATEST(0, balance - ({$delta})) WHERE id = " . (int)$old['party_id']);
                }
            }

            if ($old['txn_type'] === 'Supplier Payment') {
                $stmt = $conn->prepare("UPDATE transactions SET credit_account=?, amount=?, description=? WHERE id=?");
            } else {
                $stmt = $conn->prepare("UPDATE transactions SET debit_account=?, amount=?, description=? WHERE id=?");
            }
            $stmt->bind_param('sdsi', $method, $newAmt, $desc, $payId);
            $stmt->execute();
            $stmt->close();

            logAudit($conn, 'EDIT_PAYMENT', "Edited {$old['ref_no']} ({$old['party_name']}): " . money($old['amount']) . " -> " . money($newAmt));
            $conn->commit();
            setFlash('success', "Payment {$old['ref_no']} updated and party balance synced.");
            header('Location: index.php');
            exit;
        } catch (Throwable $e) {
            $conn->rollback();
            setFlash('error', $e->getMessage());
        }
    } else {
        setFlash('error', 'Amount must be greater than 0.');
    }
}

$pay = $conn->query("SELECT * FROM transactions WHERE id = {$payId} AND txn_type IN ('Supplier Payment','Customer Receipt')")->fetch_assoc();
if (!$pay) {
    setFlash('error', 'Payment record not found.');
    header('Location: index.php');
    exit;
}
$curMethod = $pay['txn_type'] === 'Supplier Payment' ? $pay['credit_account'] : $pay['debit_account'];

$pageTitle = 'Edit ' . $pay['txn_type'];
require_once __DIR__ . '/../../includes/header.php';
?>

<div class="card border-0 shadow-sm" style="max-width:560px;">
    <div class="card-header bg-white d-flex justify-content-between align-items-center">
        <span class="fw-bold">Edit <?= h($pay['ref_no']) ?> (<?= h($pay['party_name']) ?>)</span>
        <a href="index.php" class="btn btn-sm btn-outline-secondary">← Back</a>
    </div>
    <div class="card-body">
        <form method="POST" class="small">
            <?= csrfField() ?>
            <input type="hidden" name="payment_id" value="<?= (int)$pay['id'] ?>">
            <div class="mb-2">
                <label class="form-label fw-semibold">Method</label>
                <select name="method" class="form-select form-select-sm">
                    <option value="Cash" <?= $curMethod === 'Cash' ? 'selected' : '' ?>>Cash</option>
                    <option value="Bank" <?= $curMethod === 'Bank' ? 'selected' : '' ?>>Bank Transfer</option>
                </select>
            </div>
            <div class="mb-2">
                <label class="form-label fw-semibold">Amount (Rs.) *</label>
                <input type="number" step="0.01" min="1" name="amount" class="form-control form-control-sm" value="<?= (float)$pay['amount'] ?>" required>
            </div>
            <div class="mb-3">
                <label class="form-label fw-semibold">Description / Note</label>
                <input type="text" name="description" class="form-control form-control-sm" value="<?= h($pay['description']) ?>">
            </div>
            <button class="btn btn-primary btn-sm px-4 fw-semibold">Save Changes & Sync Khata</button>
        </form>
    </div>
</div>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
