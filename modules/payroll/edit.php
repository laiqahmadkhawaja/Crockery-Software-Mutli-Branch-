<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/csrf.php';
require_once __DIR__ . '/../../includes/functions.php';
requirePermission('payroll');

$conn = getDB();
$payId = (int)($_GET['id'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $payId = (int)($_POST['payroll_id'] ?? 0);
    $basic = max(0.0, (float)($_POST['basic_salary'] ?? 0));
    $salesComm = max(0.0, (float)($_POST['sales_commission'] ?? 0));
    $profitBonus = max(0.0, (float)($_POST['profit_bonus'] ?? 0));
    $advances = max(0.0, (float)($_POST['advances_deducted'] ?? 0));
    $netSalary = round($basic + $salesComm + $profitBonus - $advances, 2);

    $conn->begin_transaction();
    try {
        $old = $conn->query("SELECT p.*, s.name AS sm_name FROM payroll p JOIN salesmen s ON s.id = p.salesman_id WHERE p.id = {$payId} FOR UPDATE")->fetch_assoc();
        if (!$old) throw new RuntimeException('Payroll record not found.');

        $stmt = $conn->prepare("UPDATE payroll SET basic_salary=?, sales_commission=?, profit_bonus=?, advances_deducted=?, net_salary=? WHERE id=?");
        $stmt->bind_param('dddddi', $basic, $salesComm, $profitBonus, $advances, $netSalary, $payId);
        $stmt->execute();
        $stmt->close();

        $ref = 'PAY-' . $old['payroll_month'] . '-' . $old['salesman_id'];
        $updT = $conn->prepare("UPDATE transactions SET amount=? WHERE ref_no=? AND txn_type='Payroll'");
        $updT->bind_param('ds', $netSalary, $ref);
        $updT->execute();
        $updT->close();

        logAudit($conn, 'EDIT_PAYROLL', "Edited payroll {$ref} ({$old['sm_name']}): Net " . money($netSalary));
        $conn->commit();
        setFlash('success', "Payroll updated for {$old['sm_name']} (Net: " . money($netSalary) . ").");
        header('Location: index.php?month=' . urlencode($old['payroll_month']));
        exit;
    } catch (Throwable $e) {
        $conn->rollback();
        setFlash('error', $e->getMessage());
    }
}

$pay = $conn->query("SELECT p.*, s.name AS sm_name FROM payroll p JOIN salesmen s ON s.id = p.salesman_id WHERE p.id = {$payId}")->fetch_assoc();
if (!$pay) {
    setFlash('error', 'Payroll record not found.');
    header('Location: index.php');
    exit;
}

$pageTitle = 'Edit Payroll - ' . $pay['sm_name'];
require_once __DIR__ . '/../../includes/header.php';
?>

<div class="card border-0 shadow-sm" style="max-width:560px;">
    <div class="card-header bg-white d-flex justify-content-between align-items-center">
        <span class="fw-bold">Edit Payroll (<?= h($pay['sm_name']) ?> • <?= h($pay['payroll_month']) ?>)</span>
        <a href="index.php?month=<?= h($pay['payroll_month']) ?>" class="btn btn-sm btn-outline-secondary">← Back</a>
    </div>
    <div class="card-body">
        <form method="POST" class="row g-2 small">
            <?= csrfField() ?>
            <input type="hidden" name="payroll_id" value="<?= (int)$pay['id'] ?>">
            <div class="col-6">
                <label class="form-label fw-semibold">Basic Salary (Rs.)</label>
                <input type="number" step="0.01" min="0" name="basic_salary" class="form-control form-control-sm" value="<?= (float)$pay['basic_salary'] ?>" required>
            </div>
            <div class="col-6">
                <label class="form-label fw-semibold">Sales Commission (Rs.)</label>
                <input type="number" step="0.01" min="0" name="sales_commission" class="form-control form-control-sm" value="<?= (float)$pay['sales_commission'] ?>" required>
            </div>
            <div class="col-6">
                <label class="form-label fw-semibold">Profit Bonus (Rs.)</label>
                <input type="number" step="0.01" min="0" name="profit_bonus" class="form-control form-control-sm" value="<?= (float)$pay['profit_bonus'] ?>" required>
            </div>
            <div class="col-6">
                <label class="form-label fw-semibold">Advances Deducted (Rs.)</label>
                <input type="number" step="0.01" min="0" name="advances_deducted" class="form-control form-control-sm" value="<?= (float)$pay['advances_deducted'] ?>" required>
            </div>
            <div class="col-12 mt-3">
                <button class="btn btn-primary btn-sm px-4 fw-semibold">Save Payroll & Sync Ledger</button>
            </div>
        </form>
    </div>
</div>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
