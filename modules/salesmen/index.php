<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/csrf.php';
require_once __DIR__ . '/../../includes/functions.php';
requirePermission('salesmen');

$conn = getDB();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = $_POST['action'] ?? '';
    if ($action === 'save_settings') {
        $threshold = (float)($_POST['target_threshold'] ?? 150000);
        $targetPct = (float)($_POST['target_commission_pct'] ?? 1.0);
        $profitPct = (float)($_POST['profit_bonus_pct'] ?? 5.0);
        $commScope = $_POST['commission_scope'] === 'above_threshold' ? 'above_threshold' : 'full_sales';
        $profScope = $_POST['profit_bonus_scope'] === 'after_target' ? 'after_target' : 'all_sales';
        $autoSaveCust = isset($_POST['auto_save_pos_customer']) ? 1 : 0;

        $stmt = $conn->prepare("UPDATE commission_settings SET target_threshold=?, target_commission_pct=?, profit_bonus_pct=?, commission_scope=?, profit_bonus_scope=?, auto_save_pos_customer=? WHERE id=1");
        $stmt->bind_param('dddssi', $threshold, $targetPct, $profitPct, $commScope, $profScope, $autoSaveCust);
        $stmt->execute();
        $stmt->close();
        setFlash('success', 'Commission settings updated.');
    } elseif ($action === 'add_salesman') {
        $name = trim($_POST['name'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        $branchId = (int)($_POST['branch_id'] ?? 1);
        $basic = (float)($_POST['basic_salary'] ?? 25000);
        if ($name !== '') {
            $stmt = $conn->prepare("INSERT INTO salesmen (name, phone, branch_id, basic_salary) VALUES (?, ?, ?, ?)");
            $stmt->bind_param('ssid', $name, $phone, $branchId, $basic);
            $stmt->execute();
            $stmt->close();
            setFlash('success', "Salesman '{$name}' added.");
        }
    }
    header('Location: index.php');
    exit;
}

$pageTitle = 'Salesmen & Commission Settings';
require_once __DIR__ . '/../../includes/header.php';

$settings = getCommissionSettings($conn);
$where = $activeBranchId > 0 ? "WHERE s.branch_id = " . (int)$activeBranchId : "";
$salesmen = $conn->query("
    SELECT s.*, b.code AS branch_code, b.name AS branch_name,
           COALESCE(SUM(i.total_amount),0) AS total_sales,
           COALESCE(SUM(i.total_profit),0) AS total_profit
    FROM salesmen s
    JOIN branches b ON b.id = s.branch_id
    LEFT JOIN sales_invoices i ON i.salesman_id = s.id
    {$where}
    GROUP BY s.id
    ORDER BY s.branch_id, s.name
")->fetch_all(MYSQLI_ASSOC);
?>

<div class="row g-3 mb-4">
    <div class="col-lg-7">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-header bg-white fw-bold">Configurable Commission Settings</div>
            <div class="card-body">
                <form method="POST" class="row g-2 small">
                    <?= csrfField() ?>
                    <input type="hidden" name="action" value="save_settings">
                    <div class="col-md-4">
                        <label class="form-label fw-semibold">Sales Target (Rs.)</label>
                        <input type="number" step="0.01" name="target_threshold" class="form-control form-control-sm" value="<?= (float)$settings['target_threshold'] ?>" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-semibold">Target Comm. (%)</label>
                        <input type="number" step="0.01" name="target_commission_pct" class="form-control form-control-sm" value="<?= (float)$settings['target_commission_pct'] ?>" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-semibold">Profit Bonus (%)</label>
                        <input type="number" step="0.01" name="profit_bonus_pct" class="form-control form-control-sm" value="<?= (float)$settings['profit_bonus_pct'] ?>" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Target Commission Scope</label>
                        <select name="commission_scope" class="form-select form-select-sm">
                            <option value="full_sales" <?= $settings['commission_scope'] === 'full_sales' ? 'selected' : '' ?>>Full Monthly Sales (once target met)</option>
                            <option value="above_threshold" <?= $settings['commission_scope'] === 'above_threshold' ? 'selected' : '' ?>>Only Above Target Threshold</option>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Profit Bonus Scope</label>
                        <select name="profit_bonus_scope" class="form-select form-select-sm">
                            <option value="all_sales" <?= $settings['profit_bonus_scope'] === 'all_sales' ? 'selected' : '' ?>>All Eligible Sales (Day 1)</option>
                            <option value="after_target" <?= $settings['profit_bonus_scope'] === 'after_target' ? 'selected' : '' ?>>Only After Target Met</option>
                        </select>
                    </div>
                    <div class="col-12 mt-2">
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" name="auto_save_pos_customer" id="autoSaveCust" <?= !empty($settings['auto_save_pos_customer']) ? 'checked' : '' ?>>
                            <label class="form-check-label fw-semibold" for="autoSaveCust">Auto-save Walk-in Customer details as Regular Customer on POS</label>
                        </div>
                    </div>
                    <div class="col-12 mt-2">
                        <button class="btn btn-dark btn-sm">Update Settings</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    <div class="col-lg-5">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-header bg-white fw-bold">Add Salesman</div>
            <div class="card-body">
                <form method="POST" class="row g-2 small">
                    <?= csrfField() ?>
                    <input type="hidden" name="action" value="add_salesman">
                    <div class="col-6">
                        <label class="form-label fw-semibold">Name *</label>
                        <input type="text" name="name" class="form-control form-control-sm" required>
                    </div>
                    <div class="col-6">
                        <label class="form-label fw-semibold">Phone</label>
                        <input type="text" name="phone" class="form-control form-control-sm">
                    </div>
                    <div class="col-6">
                        <label class="form-label fw-semibold">Branch</label>
                        <select name="branch_id" class="form-select form-select-sm">
                            <?php foreach ($branches as $b): ?>
                                <option value="<?= (int)$b['id'] ?>"><?= h($b['code']) ?> - <?= h($b['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-6">
                        <label class="form-label fw-semibold">Basic Salary (Rs.)</label>
                        <input type="number" step="0.01" name="basic_salary" class="form-control form-control-sm" value="25000" required>
                    </div>
                    <div class="col-12 mt-2">
                        <button class="btn btn-warning btn-sm fw-semibold w-100">Add Salesman</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<div class="card border-0 shadow-sm">
    <div class="card-header bg-white fw-bold">Salesmen Directory (<?= count($salesmen) ?>)</div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0 small">
            <thead class="table-light">
                <tr><th>Name</th><th>Branch</th><th>Phone</th><th class="text-end">Basic Salary</th><th class="text-end">Total Sales</th><th class="text-end">Total Profit</th></tr>
            </thead>
            <tbody>
                <?php foreach ($salesmen as $sm): ?>
                <tr>
                    <td class="fw-semibold"><?= h($sm['name']) ?></td>
                    <td><span class="badge bg-secondary"><?= h($sm['branch_code']) ?></span></td>
                    <td><?= h($sm['phone']) ?></td>
                    <td class="text-end"><?= money($sm['basic_salary']) ?></td>
                    <td class="text-end fw-semibold"><?= money($sm['total_sales']) ?></td>
                    <td class="text-end text-success fw-semibold"><?= money($sm['total_profit']) ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
