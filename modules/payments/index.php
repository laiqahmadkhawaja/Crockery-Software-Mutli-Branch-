<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/csrf.php';
require_once __DIR__ . '/../../includes/functions.php';
requirePermission('payments');

$conn = getDB();
$user = currentUser();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = $_POST['action'] ?? '';
    $uid = $user['id'] ?? null;
    $branchId = !empty($user['branch_id']) ? (int)$user['branch_id'] : ($activeBranchId > 0 ? $activeBranchId : null);
    $method = ($_POST['method'] ?? 'Cash') === 'Bank' ? 'Bank' : 'Cash';
    $note = trim($_POST['note'] ?? '');

    if ($action === 'pay_supplier') {
        $supId = (int)($_POST['supplier_id'] ?? 0);
        $amt = (float)($_POST['amount'] ?? 0);
        if ($supId > 0 && $amt > 0) {
            $supName = $conn->query("SELECT name FROM suppliers WHERE id = {$supId}")->fetch_assoc()['name'] ?? 'Supplier';
            $conn->begin_transaction();
            try {
                $conn->query("UPDATE suppliers SET balance = GREATEST(0, balance - {$amt}) WHERE id = {$supId}");
                $ref = 'SPAY-' . date('ymd') . '-' . mt_rand(100, 999);
                $desc = ($note ?: 'Payment to supplier') . " ({$method})";
                $stmt = $conn->prepare("INSERT INTO transactions (ref_no, branch_id, txn_type, debit_account, credit_account, amount, party_type, party_id, party_name, description, created_by) VALUES (?, ?, 'Supplier Payment', 'Accounts Payable', ?, ?, 'supplier', ?, ?, ?, ?)");
                $stmt->bind_param('sisdissi', $ref, $branchId, $method, $amt, $supId, $supName, $desc, $uid);
                $stmt->execute();
                $stmt->close();
                logAudit($conn, 'SUPPLIER_PAYMENT', "{$ref}: Paid " . money($amt) . " to {$supName}");
                $conn->commit();
                setFlash('success', "Payment {$ref} (" . money($amt) . ") to {$supName} recorded.");
            } catch (Throwable $e) {
                $conn->rollback();
                setFlash('error', $e->getMessage());
            }
        }
    } elseif ($action === 'receive_customer') {
        $custId = (int)($_POST['customer_id'] ?? 0);
        $amt = (float)($_POST['amount'] ?? 0);
        if ($custId > 0 && $amt > 0) {
            $custName = $conn->query("SELECT name FROM customers WHERE id = {$custId}")->fetch_assoc()['name'] ?? 'Customer';
            $conn->begin_transaction();
            try {
                $conn->query("UPDATE customers SET balance = GREATEST(0, balance - {$amt}) WHERE id = {$custId}");
                $ref = 'CREC-' . date('ymd') . '-' . mt_rand(100, 999);
                $desc = ($note ?: 'Recovery from customer') . " ({$method})";
                $stmt = $conn->prepare("INSERT INTO transactions (ref_no, branch_id, txn_type, debit_account, credit_account, amount, party_type, party_id, party_name, description, created_by) VALUES (?, ?, 'Customer Receipt', ?, 'Accounts Receivable', ?, 'customer', ?, ?, ?, ?)");
                $stmt->bind_param('sisdissi', $ref, $branchId, $method, $amt, $custId, $custName, $desc, $uid);
                $stmt->execute();
                $stmt->close();
                logAudit($conn, 'CUSTOMER_RECEIPT', "{$ref}: Received " . money($amt) . " from {$custName}");
                $conn->commit();
                setFlash('success', "Receipt {$ref} (" . money($amt) . ") from {$custName} recorded.");
            } catch (Throwable $e) {
                $conn->rollback();
                setFlash('error', $e->getMessage());
            }
        }
    } elseif ($action === 'delete_payment') {
        $delId = (int)($_POST['payment_id'] ?? 0);
        $conn->begin_transaction();
        try {
            $row = $conn->query("SELECT * FROM transactions WHERE id = {$delId} AND txn_type IN ('Supplier Payment','Customer Receipt') FOR UPDATE")->fetch_assoc();
            if (!$row) throw new RuntimeException('Payment record not found.');

            $amt = (float)$row['amount'];
            if (!empty($row['party_id'])) {
                if ($row['txn_type'] === 'Supplier Payment') {
                    $conn->query("UPDATE suppliers SET balance = balance + {$amt} WHERE id = " . (int)$row['party_id']);
                } else {
                    $conn->query("UPDATE customers SET balance = balance + {$amt} WHERE id = " . (int)$row['party_id']);
                }
            }
            $conn->query("DELETE FROM transactions WHERE id = {$delId}");
            logAudit($conn, 'DELETE_PAYMENT', "Deleted {$row['ref_no']} ({$row['party_name']}): " . money($amt));
            $conn->commit();
            setFlash('success', "Payment {$row['ref_no']} deleted and party Khata restored.");
        } catch (Throwable $e) {
            $conn->rollback();
            setFlash('error', $e->getMessage());
        }
    }
    header('Location: index.php');
    exit;
}

$pageTitle = 'Payments & Receipts';
require_once __DIR__ . '/../../includes/header.php';

$supBr = $activeBranchId > 0 ? "WHERE (branch_id = {$activeBranchId} OR branch_id IS NULL)" : "";
$custBr = $activeBranchId > 0 ? "AND (branch_id = {$activeBranchId} OR branch_id IS NULL)" : "";
$suppliers = $conn->query("SELECT * FROM suppliers {$supBr} ORDER BY balance DESC, name")->fetch_all(MYSQLI_ASSOC);
$customers = $conn->query("SELECT * FROM customers WHERE (id > 1 OR balance > 0) {$custBr} ORDER BY balance DESC, name")->fetch_all(MYSQLI_ASSOC);

$from = $_GET['from'] ?? date('Y-m-01');
$to = $_GET['to'] ?? date('Y-m-d');
$fEsc = $conn->real_escape_string($from);
$tEsc = $conn->real_escape_string($to);

$payments = $conn->query("
    SELECT t.*, b.code AS branch_code
    FROM transactions t
    LEFT JOIN branches b ON b.id = t.branch_id
    WHERE t.txn_type IN ('Supplier Payment', 'Customer Receipt') AND DATE(t.created_at) BETWEEN '{$fEsc}' AND '{$tEsc}'
    ORDER BY t.id DESC
")->fetch_all(MYSQLI_ASSOC);
?>

<div class="row g-3 mb-4 no-print">
    <div class="col-lg-6">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-header bg-white fw-bold">Supplier Payment (Cash / Bank Out)</div>
            <div class="card-body">
                <form method="POST" class="row g-2 small">
                    <?= csrfField() ?>
                    <input type="hidden" name="action" value="pay_supplier">
                    <div class="col-md-7">
                        <label class="form-label fw-semibold">Supplier *</label>
                        <select name="supplier_id" class="form-select form-select-sm" required>
                            <?php foreach ($suppliers as $s): ?>
                                <option value="<?= (int)$s['id'] ?>"><?= h($s['name']) ?> (Due: <?= money($s['balance']) ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-5">
                        <label class="form-label fw-semibold">Method</label>
                        <select name="method" class="form-select form-select-sm">
                            <option value="Cash">Cash</option>
                            <option value="Bank">Bank Transfer</option>
                        </select>
                    </div>
                    <div class="col-md-5">
                        <label class="form-label fw-semibold">Amount (Rs.) *</label>
                        <input type="number" step="0.01" min="1" name="amount" class="form-control form-control-sm" required>
                    </div>
                    <div class="col-md-7">
                        <label class="form-label fw-semibold">Reference / Note</label>
                        <input type="text" name="note" class="form-control form-control-sm" placeholder="Cheque # or remark">
                    </div>
                    <div class="col-12 mt-2">
                        <button class="btn btn-warning fw-semibold btn-sm w-100">Record Supplier Payment</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="col-lg-6">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-header bg-white fw-bold">Customer Receipt (Cash / Bank In)</div>
            <div class="card-body">
                <form method="POST" class="row g-2 small">
                    <?= csrfField() ?>
                    <input type="hidden" name="action" value="receive_customer">
                    <div class="col-md-7">
                        <label class="form-label fw-semibold">Customer *</label>
                        <select name="customer_id" class="form-select form-select-sm" required>
                            <?php foreach ($customers as $c): ?>
                                <option value="<?= (int)$c['id'] ?>"><?= h($c['name']) ?> (Due: <?= money($c['balance']) ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-5">
                        <label class="form-label fw-semibold">Method</label>
                        <select name="method" class="form-select form-select-sm">
                            <option value="Cash">Cash</option>
                            <option value="Bank">Bank Transfer</option>
                        </select>
                    </div>
                    <div class="col-md-5">
                        <label class="form-label fw-semibold">Amount (Rs.) *</label>
                        <input type="number" step="0.01" min="1" name="amount" class="form-control form-control-sm" required>
                    </div>
                    <div class="col-md-7">
                        <label class="form-label fw-semibold">Reference / Note</label>
                        <input type="text" name="note" class="form-control form-control-sm" placeholder="Slip # or remark">
                    </div>
                    <div class="col-12 mt-2">
                        <button class="btn btn-success fw-semibold btn-sm w-100">Record Customer Receipt</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<form method="GET" class="no-print card border-0 shadow-sm mb-3">
    <div class="card-body py-2 d-flex flex-wrap align-items-center gap-2 small">
        <label class="fw-semibold">From:</label>
        <input type="date" name="from" value="<?= h($from) ?>" class="form-control form-control-sm" style="width:auto;">
        <label class="fw-semibold">To:</label>
        <input type="date" name="to" value="<?= h($to) ?>" class="form-control form-control-sm" style="width:auto;">
        <button class="btn btn-sm btn-dark">Filter</button>
        <button type="button" onclick="window.print()" class="btn btn-sm btn-outline-secondary ms-auto"><i class="bi bi-printer"></i> Print</button>
    </div>
</form>

<div class="card border-0 shadow-sm">
    <div class="card-header bg-white fw-bold">Payments & Receipts Register (<?= count($payments) ?>)</div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0 small">
            <thead class="table-light">
                <tr><th>Date</th><th>Ref #</th><th>Type</th><th>Party</th><th>Description</th><th class="text-end">Amount</th><th class="no-print text-end">Ledger</th></tr>
            </thead>
            <tbody>
                <?php if (empty($payments)): ?>
                    <tr><td colspan="7" class="text-center text-muted py-4">No payments or receipts in this period.</td></tr>
                <?php else: foreach ($payments as $p):
                    $isRec = $p['txn_type'] === 'Customer Receipt';
                ?>
                <tr>
                    <td class="text-muted"><?= h(substr($p['created_at'], 0, 16)) ?></td>
                    <td class="fw-bold"><?= h($p['ref_no']) ?></td>
                    <td><span class="badge <?= $isRec ? 'bg-success' : 'bg-warning text-dark' ?>"><?= h($p['txn_type']) ?></span></td>
                    <td class="fw-semibold"><?= h($p['party_name']) ?></td>
                    <td class="text-muted"><?= h($p['description']) ?></td>
                    <td class="text-end fw-bold <?= $isRec ? 'text-success' : 'text-danger' ?>"><?= money($p['amount']) ?></td>
                    <td class="no-print text-end text-nowrap">
                        <?php if (!empty($p['party_id'])): ?>
                            <a href="<?= BASE_URL ?>/modules/accounting/ledger.php?type=<?= h($p['party_type']) ?>&id=<?= (int)$p['party_id'] ?>" class="btn btn-sm btn-outline-dark py-0 px-2">Ledger</a>
                        <?php endif; ?>
                        <?php if (canFeature('payments', 'edit')): ?>
                            <a href="edit.php?id=<?= (int)$p['id'] ?>" class="btn btn-sm btn-outline-primary py-0 px-2">Edit</a>
                        <?php endif; ?>
                        <?php if (canFeature('payments', 'delete')): ?>
                            <form method="POST" class="d-inline" onsubmit="return confirm('Delete <?= h($p['ref_no']) ?> and restore party balance?')">
                                <?= csrfField() ?>
                                <input type="hidden" name="action" value="delete_payment">
                                <input type="hidden" name="payment_id" value="<?= (int)$p['id'] ?>">
                                <button class="btn btn-sm btn-outline-danger py-0 px-2">Delete</button>
                            </form>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
