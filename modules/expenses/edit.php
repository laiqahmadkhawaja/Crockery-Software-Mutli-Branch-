<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/csrf.php';
require_once __DIR__ . '/../../includes/functions.php';
requirePermission('expenses');

$conn = getDB();
$user = currentUser();
$expId = (int)($_GET['id'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $expId = (int)($_POST['expense_id'] ?? 0);
    $branchId = !empty($user['branch_id']) ? (int)$user['branch_id'] : (int)($_POST['branch_id'] ?? 1);
    $category = trim($_POST['category'] ?? 'Other Expense');
    $party = trim($_POST['party_name'] ?? '');
    $amt = (float)($_POST['amount'] ?? 0);
    $desc = trim($_POST['description'] ?? '');

    if ($amt > 0 && $party !== '') {
        $stmt = $conn->prepare("UPDATE transactions SET branch_id=?, debit_account=?, amount=?, party_name=?, description=? WHERE id=? AND txn_type='Expense'");
        $stmt->bind_param('isdssi', $branchId, $category, $amt, $party, $desc, $expId);
        $stmt->execute();
        $stmt->close();
        logAudit($conn, 'EDIT_EXPENSE', "Edited expense #{$expId}: {$party} (" . money($amt) . ")");
        setFlash('success', 'Expense updated safely.');
        header('Location: index.php');
        exit;
    } else {
        setFlash('error', 'Please enter valid title and amount.');
    }
}

$exp = $conn->query("SELECT * FROM transactions WHERE id = {$expId} AND txn_type = 'Expense'")->fetch_assoc();
if (!$exp) {
    setFlash('error', 'Expense not found.');
    header('Location: index.php');
    exit;
}

$pageTitle = 'Edit Expense ' . $exp['ref_no'];
require_once __DIR__ . '/../../includes/header.php';
$expCategories = ['Shop Rent', 'Electricity & Utilities', 'Transport & Freight', 'Tea & Hospitality', 'Shop Maintenance', 'Marketing', 'Other Expense'];
?>

<div class="card border-0 shadow-sm" style="max-width:600px;">
    <div class="card-header bg-white d-flex justify-content-between align-items-center">
        <span class="fw-bold">Edit Expense #<?= h($exp['ref_no']) ?></span>
        <a href="index.php" class="btn btn-sm btn-outline-secondary">← Back</a>
    </div>
    <div class="card-body">
        <form method="POST" class="small">
            <?= csrfField() ?>
            <input type="hidden" name="expense_id" value="<?= (int)$exp['id'] ?>">
            <div class="mb-2">
                <label class="form-label fw-semibold">Branch</label>
                <select name="branch_id" class="form-select form-select-sm" <?= !empty($user['branch_id']) ? 'readonly' : '' ?>>
                    <?php foreach ($branches as $b):
                        if (!empty($user['branch_id']) && (int)$b['id'] !== (int)$user['branch_id']) continue;
                    ?>
                        <option value="<?= (int)$b['id'] ?>" <?= (int)$exp['branch_id'] === (int)$b['id'] ? 'selected' : '' ?>><?= h($b['code']) ?> - <?= h($b['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="mb-2">
                <label class="form-label fw-semibold">Category</label>
                <select name="category" class="form-select form-select-sm">
                    <?php foreach ($expCategories as $ec): ?>
                        <option value="<?= h($ec) ?>" <?= $exp['debit_account'] === $ec ? 'selected' : '' ?>><?= h($ec) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="mb-2">
                <label class="form-label fw-semibold">Paid To / Title *</label>
                <input type="text" name="party_name" class="form-control form-control-sm" value="<?= h($exp['party_name']) ?>" required>
            </div>
            <div class="mb-2">
                <label class="form-label fw-semibold">Amount (Rs.) *</label>
                <input type="number" step="0.01" min="1" name="amount" class="form-control form-control-sm" value="<?= (float)$exp['amount'] ?>" required>
            </div>
            <div class="mb-3">
                <label class="form-label fw-semibold">Description</label>
                <input type="text" name="description" class="form-control form-control-sm" value="<?= h($exp['description']) ?>">
            </div>
            <button class="btn btn-primary btn-sm px-4 fw-semibold">Save Changes</button>
        </form>
    </div>
</div>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
