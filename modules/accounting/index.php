<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/csrf.php';
require_once __DIR__ . '/../../includes/functions.php';
requirePermission('accounting');

$conn = getDB();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = $_POST['action'] ?? '';
    $uid = currentUser()['id'] ?? null;

    if ($action === 'add_expense') {
        $branchId = (int)($_POST['branch_id'] ?? 1);
        $party = trim($_POST['party_name'] ?? 'Shop Expense');
        $amt = (float)($_POST['amount'] ?? 0);
        $desc = trim($_POST['description'] ?? '');
        if ($amt > 0) {
            $ref = 'EXP-' . date('ymd') . '-' . mt_rand(100, 999);
            $stmt = $conn->prepare("INSERT INTO transactions (ref_no, branch_id, txn_type, debit_account, credit_account, amount, party_type, party_name, description, created_by) VALUES (?, ?, 'Expense', 'Operating Expense', 'Cash', ?, 'expense', ?, ?, ?)");
            $stmt->bind_param('sidssi', $ref, $branchId, $amt, $party, $desc, $uid);
            $stmt->execute();
            $stmt->close();
            setFlash('success', "Expense {$ref} recorded.");
        }
    } elseif ($action === 'pay_supplier') {
        $supId = (int)($_POST['supplier_id'] ?? 0);
        $amt = (float)($_POST['amount'] ?? 0);
        if ($supId > 0 && $amt > 0) {
            $supName = $conn->query("SELECT name FROM suppliers WHERE id = {$supId}")->fetch_assoc()['name'] ?? 'Supplier';
            $conn->begin_transaction();
            try {
                $conn->query("UPDATE suppliers SET balance = GREATEST(0, balance - {$amt}) WHERE id = {$supId}");
                $ref = 'SPAY-' . date('ymd') . '-' . mt_rand(100, 999);
                $stmt = $conn->prepare("INSERT INTO transactions (ref_no, branch_id, txn_type, debit_account, credit_account, amount, party_type, party_id, party_name, description, created_by) VALUES (?, NULL, 'Supplier Payment', 'Accounts Payable', 'Cash', ?, 'supplier', ?, ?, 'Payment to supplier', ?)");
                $stmt->bind_param('sdisi', $ref, $amt, $supId, $supName, $uid);
                $stmt->execute();
                $stmt->close();
                $conn->commit();
                setFlash('success', "Paid " . money($amt) . " to {$supName}.");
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
                $stmt = $conn->prepare("INSERT INTO transactions (ref_no, branch_id, txn_type, debit_account, credit_account, amount, party_type, party_id, party_name, description, created_by) VALUES (?, NULL, 'Customer Receipt', 'Cash', 'Accounts Receivable', ?, 'customer', ?, ?, 'Recovery from customer', ?)");
                $stmt->bind_param('sdisi', $ref, $amt, $custId, $custName, $uid);
                $stmt->execute();
                $stmt->close();
                $conn->commit();
                setFlash('success', "Received " . money($amt) . " from {$custName}.");
            } catch (Throwable $e) {
                $conn->rollback();
                setFlash('error', $e->getMessage());
            }
        }
    }
    header('Location: index.php');
    exit;
}

$pageTitle = 'Accounting, Khata & Cashbook';
require_once __DIR__ . '/../../includes/header.php';

$supBr = $activeBranchId > 0 ? "WHERE (branch_id = {$activeBranchId} OR branch_id IS NULL)" : "";
$custBr = $activeBranchId > 0 ? "AND (branch_id = {$activeBranchId} OR branch_id IS NULL)" : "";
$suppliers = $conn->query("SELECT * FROM suppliers {$supBr} ORDER BY balance DESC")->fetch_all(MYSQLI_ASSOC);
$customers = $conn->query("SELECT * FROM customers WHERE (id > 1 OR balance > 0) {$custBr} ORDER BY balance DESC")->fetch_all(MYSQLI_ASSOC);
$where = $activeBranchId > 0 ? "WHERE t.branch_id = " . (int)$activeBranchId : "";
$txns = $conn->query("SELECT t.*, b.code AS branch_code FROM transactions t LEFT JOIN branches b ON b.id = t.branch_id {$where} ORDER BY t.id DESC LIMIT 40")->fetch_all(MYSQLI_ASSOC);
?>

<div class="row g-3 mb-4">
    <div class="col-lg-4">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-header bg-white fw-bold">Record Expense</div>
            <div class="card-body">
                <form method="POST" class="small">
                    <?= csrfField() ?>
                    <input type="hidden" name="action" value="add_expense">
                    <div class="mb-2">
                        <select name="branch_id" class="form-select form-select-sm">
                            <?php foreach ($branches as $b): ?>
                                <option value="<?= (int)$b['id'] ?>"><?= h($b['code']) ?> - <?= h($b['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-2"><input type="text" name="party_name" class="form-control form-control-sm" placeholder="Expense Head (Rent, Electricity)" required></div>
                    <div class="mb-2"><input type="number" step="0.01" name="amount" class="form-control form-control-sm" placeholder="Amount (Rs.)" required></div>
                    <div class="mb-2"><input type="text" name="description" class="form-control form-control-sm" placeholder="Note"></div>
                    <button class="btn btn-dark btn-sm w-100">Save Expense</button>
                </form>
            </div>
        </div>
    </div>

    <div class="col-lg-4">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-header bg-white fw-bold">Supplier Khata (Payables)</div>
            <div class="card-body">
                <form method="POST" class="d-flex gap-1 mb-3">
                    <?= csrfField() ?>
                    <input type="hidden" name="action" value="pay_supplier">
                    <select name="supplier_id" class="form-select form-select-sm">
                        <?php foreach ($suppliers as $s): ?>
                            <option value="<?= (int)$s['id'] ?>"><?= h($s['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <input type="number" step="0.01" name="amount" class="form-control form-control-sm" style="max-width:100px;" placeholder="Pay" required>
                    <button class="btn btn-warning btn-sm fw-semibold">Pay</button>
                </form>
                <ul class="list-group list-group-flush small">
                    <?php foreach ($suppliers as $s): ?>
                        <li class="list-group-item d-flex justify-content-between align-items-center px-0 py-1.5">
                            <span><?= h($s['name']) ?></span>
                            <span>
                                <strong class="text-danger me-2"><?= money($s['balance']) ?></strong>
                                <a href="ledger.php?type=supplier&id=<?= (int)$s['id'] ?>" class="btn btn-sm btn-outline-dark py-0 px-1.5" style="font-size:0.72rem;">Ledger</a>
                            </span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>
        </div>
    </div>

    <div class="col-lg-4">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-header bg-white fw-bold">Customer Khata (Receivables)</div>
            <div class="card-body">
                <form method="POST" class="d-flex gap-1 mb-3">
                    <?= csrfField() ?>
                    <input type="hidden" name="action" value="receive_customer">
                    <select name="customer_id" class="form-select form-select-sm">
                        <?php foreach ($customers as $c): ?>
                            <option value="<?= (int)$c['id'] ?>"><?= h($c['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <input type="number" step="0.01" name="amount" class="form-control form-control-sm" style="max-width:100px;" placeholder="Recv" required>
                    <button class="btn btn-success btn-sm">Receive</button>
                </form>
                <ul class="list-group list-group-flush small">
                    <?php foreach ($customers as $c): ?>
                        <li class="list-group-item d-flex justify-content-between align-items-center px-0 py-1.5">
                            <span><?= h($c['name']) ?></span>
                            <span>
                                <strong class="text-primary me-2"><?= money($c['balance']) ?></strong>
                                <a href="ledger.php?type=customer&id=<?= (int)$c['id'] ?>" class="btn btn-sm btn-outline-dark py-0 px-1.5" style="font-size:0.72rem;">Ledger</a>
                            </span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>
        </div>
    </div>
</div>

<div class="card border-0 shadow-sm">
    <div class="card-header bg-white fw-bold">Double-Entry Journal & Cashbook</div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0 small">
            <thead class="table-light">
                <tr><th>Ref #</th><th>Branch</th><th>Type</th><th>Debit</th><th>Credit</th><th>Party</th><th class="text-end">Amount</th><th>Date</th></tr>
            </thead>
            <tbody>
                <?php foreach ($txns as $t): ?>
                <tr>
                    <td class="fw-bold"><?= h($t['ref_no']) ?></td>
                    <td><?= h($t['branch_code'] ?? 'HO') ?></td>
                    <td><span class="badge bg-light text-dark border"><?= h($t['txn_type']) ?></span></td>
                    <td class="text-success"><?= h($t['debit_account']) ?></td>
                    <td class="text-danger"><?= h($t['credit_account']) ?></td>
                    <td><?= h($t['party_name']) ?></td>
                    <td class="text-end fw-bold"><?= money($t['amount']) ?></td>
                    <td class="text-muted"><?= h(substr($t['created_at'], 0, 16)) ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
