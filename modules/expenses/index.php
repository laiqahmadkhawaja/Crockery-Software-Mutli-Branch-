<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/csrf.php';
require_once __DIR__ . '/../../includes/functions.php';
requirePermission('expenses');

$conn = getDB();
$user = currentUser();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'add_expense') {
    verifyCsrf();
    $branchId = !empty($user['branch_id']) ? (int)$user['branch_id'] : (int)($_POST['branch_id'] ?? 1);
    $category = trim($_POST['category'] ?? 'General');
    $party = trim($_POST['party_name'] ?? '');
    $amt = (float)($_POST['amount'] ?? 0);
    $desc = trim($_POST['description'] ?? '');

    if ($amt > 0 && $party !== '') {
        $ref = 'EXP-' . date('ymd') . '-' . mt_rand(100, 999);
        $uid = $user['id'] ?? null;
        $fullDesc = '[' . $category . '] ' . ($desc ?: $party);
        $stmt = $conn->prepare("INSERT INTO transactions (ref_no, branch_id, txn_type, debit_account, credit_account, amount, party_type, party_name, description, created_by) VALUES (?, ?, 'Expense', ?, 'Cash', ?, 'expense', ?, ?, ?)");
        $stmt->bind_param('sisdssi', $ref, $branchId, $category, $amt, $party, $fullDesc, $uid);
        $stmt->execute();
        $stmt->close();
        logAudit($conn, 'ADD_EXPENSE', "{$ref}: {$party} (" . money($amt) . ")");
        setFlash('success', "Expense {$ref} (" . money($amt) . ") recorded.");
    } else {
        setFlash('error', 'Please enter expense title and valid amount.');
    }
    header('Location: index.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete_expense') {
    verifyCsrf();
    $delId = (int)($_POST['expense_id'] ?? 0);
    $row = $conn->query("SELECT * FROM transactions WHERE id = {$delId} AND txn_type = 'Expense'")->fetch_assoc();
    if ($row) {
        $conn->begin_transaction();
        try {
            $conn->query("DELETE FROM transactions WHERE id = {$delId} AND txn_type = 'Expense'");
            logAudit($conn, 'DELETE_EXPENSE', "Deleted {$row['ref_no']}: {$row['party_name']} (" . money($row['amount']) . ")");
            $conn->commit();
            setFlash('success', "Expense {$row['ref_no']} deleted and logged.");
        } catch (Throwable $e) {
            $conn->rollback();
            setFlash('error', $e->getMessage());
        }
    }
    header('Location: index.php');
    exit;
}

$pageTitle = 'Expenses Management';
require_once __DIR__ . '/../../includes/header.php';

$from = $_GET['from'] ?? date('Y-m-01');
$to = $_GET['to'] ?? date('Y-m-d');
$fEsc = $conn->real_escape_string($from);
$tEsc = $conn->real_escape_string($to);
$brWhere = $activeBranchId > 0 ? " AND t.branch_id = {$activeBranchId}" : "";

$expenses = $conn->query("
    SELECT t.*, b.code AS branch_code
    FROM transactions t
    LEFT JOIN branches b ON b.id = t.branch_id
    WHERE t.txn_type = 'Expense' AND DATE(t.created_at) BETWEEN '{$fEsc}' AND '{$tEsc}' {$brWhere}
    ORDER BY t.id DESC
")->fetch_all(MYSQLI_ASSOC);

$totalExp = array_sum(array_column($expenses, 'amount'));
$expCategories = ['Shop Rent', 'Electricity & Utilities', 'Transport & Freight', 'Tea & Hospitality', 'Shop Maintenance', 'Marketing', 'Other Expense'];
?>

<div class="row g-3">
    <div class="col-lg-4 no-print">
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white fw-bold">Record New Expense</div>
            <div class="card-body">
                <form method="POST" class="small">
                    <?= csrfField() ?>
                    <input type="hidden" name="action" value="add_expense">
                    <div class="mb-2">
                        <label class="form-label fw-semibold">Branch</label>
                        <select name="branch_id" class="form-select form-select-sm" <?= !empty($user['branch_id']) ? 'readonly' : '' ?>>
                            <?php foreach ($branches as $b):
                                if (!empty($user['branch_id']) && (int)$b['id'] !== (int)$user['branch_id']) continue;
                            ?>
                                <option value="<?= (int)$b['id'] ?>" <?= $activeBranchId === (int)$b['id'] ? 'selected' : '' ?>><?= h($b['code']) ?> - <?= h($b['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-2">
                        <label class="form-label fw-semibold">Expense Category *</label>
                        <select name="category" class="form-select form-select-sm" required>
                            <?php foreach ($expCategories as $ec): ?>
                                <option value="<?= h($ec) ?>"><?= h($ec) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-2">
                        <label class="form-label fw-semibold">Paid To / Title *</label>
                        <input type="text" name="party_name" class="form-control form-control-sm" required placeholder="e.g. WAPDA, Landlord, Rickshaw">
                    </div>
                    <div class="mb-2">
                        <label class="form-label fw-semibold">Amount (Rs.) *</label>
                        <input type="number" step="0.01" min="1" name="amount" class="form-control form-control-sm" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Description / Note</label>
                        <input type="text" name="description" class="form-control form-control-sm" placeholder="Optional details">
                    </div>
                    <button class="btn btn-dark btn-sm w-100">Save Expense</button>
                </form>
            </div>
        </div>
    </div>

    <div class="col-lg-8">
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
            <div class="card-header bg-white d-flex justify-content-between align-items-center">
                <span class="fw-bold">Expense Register (<?= count($expenses) ?>)</span>
                <span class="fw-bold text-danger">Total: <?= money($totalExp) ?></span>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 small">
                    <thead class="table-light">
                        <tr><th>Date</th><th>Ref #</th><th>Branch</th><th>Category</th><th>Paid To</th><th>Description</th><th class="text-end">Amount</th><th class="no-print text-end">Actions</th></tr>
                    </thead>
                    <tbody>
                        <?php if (empty($expenses)): ?>
                            <tr><td colspan="8" class="text-center text-muted py-4">No expenses recorded in this period.</td></tr>
                        <?php else: foreach ($expenses as $e): ?>
                        <tr>
                            <td class="text-muted"><?= h(substr($e['created_at'], 0, 16)) ?></td>
                            <td class="fw-bold"><?= h($e['ref_no']) ?></td>
                            <td><span class="badge bg-light text-dark border"><?= h($e['branch_code'] ?? 'HO') ?></span></td>
                            <td><?= h($e['debit_account']) ?></td>
                            <td class="fw-semibold"><?= h($e['party_name']) ?></td>
                            <td class="text-muted"><?= h($e['description']) ?></td>
                            <td class="text-end fw-bold text-danger"><?= money($e['amount']) ?></td>
                            <td class="no-print text-end text-nowrap">
                                <?php if (canFeature('expenses', 'edit')): ?>
                                    <a href="edit.php?id=<?= (int)$e['id'] ?>" class="btn btn-sm btn-outline-primary py-0 px-2">Edit</a>
                                <?php endif; ?>
                                <?php if (canFeature('expenses', 'delete')): ?>
                                    <form method="POST" class="d-inline" onsubmit="return confirm('Delete expense <?= h($e['ref_no']) ?>?')">
                                        <?= csrfField() ?>
                                        <input type="hidden" name="action" value="delete_expense">
                                        <input type="hidden" name="expense_id" value="<?= (int)$e['id'] ?>">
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
    </div>
</div>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
