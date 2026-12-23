<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/csrf.php';
require_once __DIR__ . '/../../includes/functions.php';
requirePermission('payroll');

$conn = getDB();
$settings = getCommissionSettings($conn);
$month = $_GET['month'] ?? date('Y-m');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = $_POST['action'] ?? '';
    if ($action === 'add_advance') {
        $smId = (int)($_POST['salesman_id'] ?? 0);
        $amt = (float)($_POST['amount'] ?? 0);
        $note = trim($_POST['note'] ?? 'Cash advance');
        if ($smId > 0 && $amt > 0) {
            $sm = $conn->query("SELECT name, branch_id FROM salesmen WHERE id = {$smId}")->fetch_assoc();
            if ($sm) {
                $conn->begin_transaction();
                try {
                    $stmt = $conn->prepare("INSERT INTO salesmen_advances (salesman_id, branch_id, amount, note) VALUES (?, ?, ?, ?)");
                    $stmt->bind_param('iids', $smId, $sm['branch_id'], $amt, $note);
                    $stmt->execute();
                    $stmt->close();

                    $ref = 'ADV-' . date('ymd') . '-' . mt_rand(100, 999);
                    $uid = currentUser()['id'] ?? null;
                    $txn = $conn->prepare("INSERT INTO transactions (ref_no, branch_id, txn_type, debit_account, credit_account, amount, party_type, party_id, party_name, description, created_by) VALUES (?, ?, 'Salary Advance', 'Staff Advances', 'Cash', ?, 'staff', ?, ?, ?, ?)");
                    $txn->bind_param('sidissi', $ref, $sm['branch_id'], $amt, $smId, $sm['name'], $note, $uid);
                    $txn->execute();
                    $txn->close();
                    $conn->commit();
                    setFlash('success', "Advance of " . money($amt) . " recorded for {$sm['name']}.");
                } catch (Throwable $e) {
                    $conn->rollback();
                    setFlash('error', $e->getMessage());
                }
            }
        }
    } elseif ($action === 'generate_payroll') {
        $payMonth = $_POST['payroll_month'] ?? date('Y-m');
        $smId = (int)($_POST['salesman_id'] ?? 0);
        $salesmenList = $conn->query("SELECT * FROM salesmen WHERE id = {$smId}")->fetch_all(MYSQLI_ASSOC);
        foreach ($salesmenList as $sm) {
            $inv = $conn->query("SELECT COALESCE(SUM(total_amount),0) AS s, COALESCE(SUM(total_profit),0) AS p FROM sales_invoices WHERE salesman_id = {$sm['id']} AND DATE_FORMAT(created_at, '%Y-%m') = '{$conn->real_escape_string($payMonth)}'")->fetch_assoc();
            $adv = (float)$conn->query("SELECT COALESCE(SUM(amount),0) FROM salesmen_advances WHERE salesman_id = {$sm['id']} AND is_settled = 0")->fetch_row()[0];
            $calc = calculateSalesmanPay($sm, (float)$inv['s'], (float)$inv['p'], $adv, $settings);

            $conn->begin_transaction();
            try {
                $uid = currentUser()['id'] ?? null;
                $ins = $conn->prepare("INSERT INTO payroll (payroll_month, salesman_id, branch_id, total_sales, total_profit, basic_salary, sales_commission, profit_bonus, advances_deducted, net_salary, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE net_salary=VALUES(net_salary)");
                $ins->bind_param('siidddddddi', $payMonth, $sm['id'], $sm['branch_id'], $inv['s'], $inv['p'], $sm['basic_salary'], $calc['target_commission'], $calc['profit_bonus'], $adv, $calc['net_salary'], $uid);
                $ins->execute();
                $ins->close();

                $conn->query("UPDATE salesmen_advances SET is_settled = 1 WHERE salesman_id = {$sm['id']} AND is_settled = 0");
                $ref = 'PAY-' . $payMonth . '-' . $sm['id'];
                $txn = $conn->prepare("INSERT INTO transactions (ref_no, branch_id, txn_type, debit_account, credit_account, amount, party_type, party_id, party_name, description, created_by) VALUES (?, ?, 'Payroll', 'Salaries & Commission', 'Cash', ?, 'staff', ?, ?, ?, ?)");
                $desc = "Payroll {$payMonth}";
                $txn->bind_param('sidissi', $ref, $sm['branch_id'], $calc['net_salary'], $sm['id'], $sm['name'], $desc, $uid);
                $txn->execute();
                $txn->close();
                $conn->commit();
                setFlash('success', "Payroll finalized for {$sm['name']} ({$payMonth}).");
            } catch (Throwable $e) {
                $conn->rollback();
                setFlash('error', $e->getMessage());
            }
        }
    } elseif ($action === 'delete_payroll') {
        $delId = (int)($_POST['payroll_id'] ?? 0);
        $conn->begin_transaction();
        try {
            $row = $conn->query("SELECT p.*, s.name AS sm_name FROM payroll p JOIN salesmen s ON s.id = p.salesman_id WHERE p.id = {$delId} FOR UPDATE")->fetch_assoc();
            if (!$row) throw new RuntimeException('Payroll record not found.');

            $ref = 'PAY-' . $row['payroll_month'] . '-' . $row['salesman_id'];
            $conn->query("DELETE FROM transactions WHERE ref_no = '{$conn->real_escape_string($ref)}' AND txn_type = 'Payroll'");
            if ((float)$row['advances_deducted'] > 0) {
                $conn->query("UPDATE salesmen_advances SET is_settled = 0 WHERE salesman_id = " . (int)$row['salesman_id']);
            }
            $conn->query("DELETE FROM payroll WHERE id = {$delId}");
            logAudit($conn, 'DELETE_PAYROLL', "Deleted payroll {$ref} ({$row['sm_name']}): Net " . money($row['net_salary']));
            $conn->commit();
            setFlash('success', "Payroll {$ref} deleted and advances restored.");
        } catch (Throwable $e) {
            $conn->rollback();
            setFlash('error', $e->getMessage());
        }
    }
    header('Location: index.php?month=' . urlencode($month));
    exit;
}

$pageTitle = 'Payroll & Commission Register';
require_once __DIR__ . '/../../includes/header.php';

$where = $activeBranchId > 0 ? "WHERE s.branch_id = " . (int)$activeBranchId : "";
$salesmen = $conn->query("
    SELECT s.*, b.code AS branch_code,
           COALESCE((SELECT SUM(i.total_amount) FROM sales_invoices i WHERE i.salesman_id = s.id AND DATE_FORMAT(i.created_at, '%Y-%m') = '{$conn->real_escape_string($month)}'), 0) AS total_sales,
           COALESCE((SELECT SUM(i.total_profit) FROM sales_invoices i WHERE i.salesman_id = s.id AND DATE_FORMAT(i.created_at, '%Y-%m') = '{$conn->real_escape_string($month)}'), 0) AS total_profit,
           COALESCE((SELECT SUM(a.amount) FROM salesmen_advances a WHERE a.salesman_id = s.id AND a.is_settled = 0), 0) AS advances
    FROM salesmen s
    JOIN branches b ON b.id = s.branch_id
    {$where}
    ORDER BY s.branch_id, total_sales DESC
")->fetch_all(MYSQLI_ASSOC);
?>

<div class="no-print row g-3 mb-3">
    <div class="col-md-6">
        <form method="GET" class="d-flex gap-2 align-items-center">
            <label class="small fw-semibold">Month:</label>
            <input type="month" name="month" value="<?= h($month) ?>" class="form-control form-control-sm" style="width:170px;">
            <button class="btn btn-sm btn-dark">Filter</button>
            <button type="button" onclick="window.print()" class="btn btn-sm btn-outline-secondary">Print</button>
        </form>
    </div>
    <div class="col-md-6">
        <form method="POST" class="d-flex gap-2 justify-content-md-end">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="add_advance">
            <select name="salesman_id" class="form-select form-select-sm" style="max-width:180px;">
                <?php foreach ($salesmen as $sm): ?>
                    <option value="<?= (int)$sm['id'] ?>"><?= h($sm['name']) ?></option>
                <?php endforeach; ?>
            </select>
            <input type="number" step="0.01" name="amount" class="form-control form-control-sm" style="max-width:120px;" placeholder="Advance Rs." required>
            <button class="btn btn-sm btn-warning fw-semibold">Add Advance</button>
        </form>
    </div>
</div>

<div class="card border-0 shadow-sm">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0 small">
            <thead class="table-light">
                <tr>
                    <th>Salesman</th>
                    <th>Branch</th>
                    <th class="text-end">Basic</th>
                    <th class="text-end">Sales</th>
                    <th>Target (<?= money($settings['target_threshold']) ?>)</th>
                    <th class="text-end">Sales Comm.</th>
                    <th class="text-end">Profit Bonus</th>
                    <th class="text-end">Advances</th>
                    <th class="text-end">Net Salary</th>
                    <th class="no-print text-end">Action</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($salesmen as $sm):
                    $calc = calculateSalesmanPay($sm, (float)$sm['total_sales'], (float)$sm['total_profit'], (float)$sm['advances'], $settings);
                ?>
                <tr>
                    <td class="fw-semibold"><?= h($sm['name']) ?></td>
                    <td><span class="badge bg-secondary"><?= h($sm['branch_code']) ?></span></td>
                    <td class="text-end"><?= money($sm['basic_salary']) ?></td>
                    <td class="text-end fw-semibold"><?= money($sm['total_sales']) ?></td>
                    <td>
                        <div class="progress" style="height:6px; width:90px;">
                            <div class="progress-bar <?= $calc['target_unlocked'] ? 'bg-success' : 'bg-warning' ?>" style="width:<?= $calc['progress_pct'] ?>%"></div>
                        </div>
                        <small class="text-muted"><?= $calc['progress_pct'] ?>%</small>
                    </td>
                    <td class="text-end fw-semibold <?= $calc['target_unlocked'] ? 'text-success' : 'text-muted' ?>"><?= money($calc['target_commission']) ?></td>
                    <td class="text-end text-primary fw-semibold"><?= money($calc['profit_bonus']) ?></td>
                    <td class="text-end text-danger"><?= money($sm['advances']) ?></td>
                    <td class="text-end fw-bold bg-light"><?= money($calc['net_salary']) ?></td>
                    <td class="no-print text-end">
                        <form method="POST" class="d-inline" onsubmit="return confirm('Finalize payroll for <?= h($sm['name']) ?>?')">
                            <?= csrfField() ?>
                            <input type="hidden" name="action" value="generate_payroll">
                            <input type="hidden" name="payroll_month" value="<?= h($month) ?>">
                            <input type="hidden" name="salesman_id" value="<?= (int)$sm['id'] ?>">
                            <button class="btn btn-sm btn-dark">Pay</button>
                        </form>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php
$payHistory = $conn->query("
    SELECT p.*, s.name AS sm_name, b.code AS branch_code
    FROM payroll p
    JOIN salesmen s ON s.id = p.salesman_id
    JOIN branches b ON b.id = p.branch_id
    WHERE p.payroll_month = '{$conn->real_escape_string($month)}' " . ($activeBranchId > 0 ? "AND p.branch_id = {$activeBranchId}" : "") . "
    ORDER BY p.id DESC
")->fetch_all(MYSQLI_ASSOC);
?>
<div class="card border-0 shadow-sm mt-4">
    <div class="card-header bg-white fw-bold">Finalized Payroll History (<?= h($month) ?>)</div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0 small">
            <thead class="table-light">
                <tr><th>Staff</th><th>Branch</th><th class="text-end">Basic</th><th class="text-end">Sales Comm.</th><th class="text-end">Profit Bonus</th><th class="text-end">Advances</th><th class="text-end">Net Paid</th><th class="no-print text-end">Actions</th></tr>
            </thead>
            <tbody>
                <?php if (empty($payHistory)): ?>
                    <tr><td colspan="8" class="text-center text-muted py-3">No payroll finalized for <?= h($month) ?> yet.</td></tr>
                <?php else: foreach ($payHistory as $ph): ?>
                <tr>
                    <td class="fw-semibold"><?= h($ph['sm_name']) ?></td>
                    <td><span class="badge bg-secondary"><?= h($ph['branch_code']) ?></span></td>
                    <td class="text-end"><?= money($ph['basic_salary']) ?></td>
                    <td class="text-end text-success"><?= money($ph['sales_commission']) ?></td>
                    <td class="text-end text-primary"><?= money($ph['profit_bonus']) ?></td>
                    <td class="text-end text-danger"><?= money($ph['advances_deducted']) ?></td>
                    <td class="text-end fw-bold"><?= money($ph['net_salary']) ?></td>
                    <td class="no-print text-end text-nowrap">
                        <a href="edit.php?id=<?= (int)$ph['id'] ?>" class="btn btn-sm btn-outline-primary py-0 px-2">Edit</a>
                        <form method="POST" class="d-inline" onsubmit="return confirm('Delete payroll for <?= h($ph['sm_name']) ?>?')">
                            <?= csrfField() ?>
                            <input type="hidden" name="action" value="delete_payroll">
                            <input type="hidden" name="payroll_id" value="<?= (int)$ph['id'] ?>">
                            <button class="btn btn-sm btn-outline-danger py-0 px-2">Delete</button>
                        </form>
                    </td>
                </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
