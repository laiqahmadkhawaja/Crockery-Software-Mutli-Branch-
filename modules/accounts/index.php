<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/csrf.php';
require_once __DIR__ . '/../../includes/functions.php';
requirePermission('accounts');

$conn = getDB();
$user = currentUser();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = $_POST['action'] ?? '';
    $uid = $user['id'] ?? null;

    if ($action === 'add_account') {
        $name = trim($_POST['account_name'] ?? '');
        $type = ($_POST['account_type'] ?? 'Cash') === 'Bank' ? 'Bank' : 'Cash';
        $branchId = !empty($_POST['branch_id']) ? (int)$_POST['branch_id'] : null;
        $accNo = trim($_POST['account_number'] ?? '');
        $bal = (float)($_POST['balance'] ?? 0);

        if ($name !== '') {
            $stmt = $conn->prepare("INSERT INTO cash_bank_accounts (account_name, account_type, branch_id, account_number, balance) VALUES (?, ?, ?, ?, ?)");
            $stmt->bind_param('ssisd', $name, $type, $branchId, $accNo, $bal);
            $stmt->execute();
            $stmt->close();
            logAudit($conn, 'ADD_ACCOUNT', "Created {$type} account: {$name}");
            setFlash('success', "Account '{$name}' created.");
        }
    } elseif ($action === 'transfer_funds') {
        $fromId = (int)($_POST['from_account_id'] ?? 0);
        $toId = (int)($_POST['to_account_id'] ?? 0);
        $amt = (float)($_POST['amount'] ?? 0);
        $note = trim($_POST['note'] ?? 'Internal fund transfer');

        if ($fromId > 0 && $toId > 0 && $fromId !== $toId && $amt > 0) {
            $conn->begin_transaction();
            try {
                $fromAcc = $conn->query("SELECT * FROM cash_bank_accounts WHERE id = {$fromId} FOR UPDATE")->fetch_assoc();
                $toAcc = $conn->query("SELECT * FROM cash_bank_accounts WHERE id = {$toId} FOR UPDATE")->fetch_assoc();
                if (!$fromAcc || !$toAcc) throw new RuntimeException('Invalid account selected.');
                if ((float)$fromAcc['balance'] < $amt) throw new RuntimeException('Insufficient balance in source account.');

                $conn->query("UPDATE cash_bank_accounts SET balance = balance - {$amt} WHERE id = {$fromId}");
                $conn->query("UPDATE cash_bank_accounts SET balance = balance + {$amt} WHERE id = {$toId}");

                $ref = 'FTR-' . date('ymd') . '-' . mt_rand(100, 999);
                $desc = "{$fromAcc['account_name']} → {$toAcc['account_name']} ({$note})";
                $txn = $conn->prepare("INSERT INTO transactions (ref_no, branch_id, txn_type, debit_account, credit_account, amount, party_type, party_name, description, created_by) VALUES (?, NULL, 'Fund Transfer', ?, ?, ?, 'other', 'Internal Transfer', ?, ?)");
                $txn->bind_param('sssdsi', $ref, $toAcc['account_name'], $fromAcc['account_name'], $amt, $desc, $uid);
                $txn->execute();
                $txn->close();

                logAudit($conn, 'FUND_TRANSFER', "{$ref}: " . money($amt) . " {$desc}");
                $conn->commit();
                setFlash('success', "Transferred " . money($amt) . " successfully ({$ref}).");
            } catch (Throwable $e) {
                $conn->rollback();
                setFlash('error', $e->getMessage());
            }
        } else {
            setFlash('error', 'Select different source and destination accounts with a valid amount.');
        }
    }
    header('Location: index.php');
    exit;
}

$pageTitle = 'Cash & Bank Accounts';
require_once __DIR__ . '/../../includes/header.php';

$accBrWhere = $activeBranchId > 0 ? "AND (a.branch_id = {$activeBranchId} OR a.branch_id IS NULL)" : "";
$accounts = $conn->query("SELECT a.*, b.code AS branch_code FROM cash_bank_accounts a LEFT JOIN branches b ON b.id = a.branch_id WHERE a.is_active = 1 {$accBrWhere} ORDER BY a.account_type, a.id")->fetch_all(MYSQLI_ASSOC);
$totalCash = 0.0; $totalBank = 0.0;
foreach ($accounts as $a) {
    if ($a['account_type'] === 'Cash') $totalCash += (float)$a['balance'];
    else $totalBank += (float)$a['balance'];
}

$transfers = $conn->query("SELECT * FROM transactions WHERE txn_type = 'Fund Transfer' ORDER BY id DESC LIMIT 20")->fetch_all(MYSQLI_ASSOC);
?>

<div class="row g-3 mb-4">
    <div class="col-md-4">
        <div class="card border-0 shadow-sm h-100"><div class="card-body">
            <div class="text-muted small fw-semibold text-uppercase">Total Cash in Hand</div>
            <div class="fs-4 fw-bold text-success mt-1"><?= money($totalCash) ?></div>
        </div></div>
    </div>
    <div class="col-md-4">
        <div class="card border-0 shadow-sm h-100"><div class="card-body">
            <div class="text-muted small fw-semibold text-uppercase">Total Bank Balance</div>
            <div class="fs-4 fw-bold text-primary mt-1"><?= money($totalBank) ?></div>
        </div></div>
    </div>
    <div class="col-md-4">
        <div class="card border-0 shadow-sm h-100"><div class="card-body">
            <div class="text-muted small fw-semibold text-uppercase">Total Liquid Funds</div>
            <div class="fs-4 fw-bold text-dark mt-1"><?= money($totalCash + $totalBank) ?></div>
        </div></div>
    </div>
</div>

<div class="row g-3 mb-4">
    <div class="col-lg-7">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-header bg-white fw-bold">Active Cash & Bank Accounts</div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 small">
                    <thead class="table-light">
                        <tr><th>Account Name</th><th>Type</th><th>Branch</th><th>Account #</th><th class="text-end">Balance</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($accounts as $a): ?>
                        <tr>
                            <td class="fw-semibold"><?= h($a['account_name']) ?></td>
                            <td><span class="badge <?= $a['account_type'] === 'Cash' ? 'bg-success' : 'bg-primary' ?>"><?= h($a['account_type']) ?></span></td>
                            <td><?= h($a['branch_code'] ?? 'HO') ?></td>
                            <td class="text-muted"><?= h($a['account_number'] ?: '-') ?></td>
                            <td class="text-end fw-bold"><?= money($a['balance']) ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="col-lg-5">
        <div class="card border-0 shadow-sm mb-3">
            <div class="card-header bg-white fw-bold">Transfer Funds (Cash ↔ Bank)</div>
            <div class="card-body">
                <form method="POST" class="row g-2 small">
                    <?= csrfField() ?>
                    <input type="hidden" name="action" value="transfer_funds">
                    <div class="col-6">
                        <label class="form-label fw-semibold">From Account</label>
                        <select name="from_account_id" class="form-select form-select-sm" required>
                            <?php foreach ($accounts as $a): ?>
                                <option value="<?= (int)$a['id'] ?>"><?= h($a['account_name']) ?> (<?= money($a['balance']) ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-6">
                        <label class="form-label fw-semibold">To Account</label>
                        <select name="to_account_id" class="form-select form-select-sm" required>
                            <?php foreach ($accounts as $a): ?>
                                <option value="<?= (int)$a['id'] ?>"><?= h($a['account_name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-5">
                        <label class="form-label fw-semibold">Amount (Rs.)</label>
                        <input type="number" step="0.01" min="1" name="amount" class="form-control form-control-sm" required>
                    </div>
                    <div class="col-7">
                        <label class="form-label fw-semibold">Note</label>
                        <input type="text" name="note" class="form-control form-control-sm" placeholder="e.g. Daily bank deposit">
                    </div>
                    <div class="col-12 mt-2">
                        <button class="btn btn-warning fw-semibold btn-sm w-100">Transfer Funds</button>
                    </div>
                </form>
            </div>
        </div>

        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white fw-bold">Add Cash / Bank Account</div>
            <div class="card-body">
                <form method="POST" class="row g-2 small">
                    <?= csrfField() ?>
                    <input type="hidden" name="action" value="add_account">
                    <div class="col-7"><input type="text" name="account_name" class="form-control form-control-sm" placeholder="Account Name *" required></div>
                    <div class="col-5">
                        <select name="account_type" class="form-select form-select-sm">
                            <option value="Cash">Cash</option>
                            <option value="Bank">Bank</option>
                        </select>
                    </div>
                    <div class="col-6"><input type="text" name="account_number" class="form-control form-control-sm" placeholder="Bank A/C # (optional)"></div>
                    <div class="col-6"><input type="number" step="0.01" name="balance" class="form-control form-control-sm" value="0" placeholder="Opening Balance"></div>
                    <div class="col-12 mt-2"><button class="btn btn-dark btn-sm w-100">Create Account</button></div>
                </form>
            </div>
        </div>
    </div>
</div>

<div class="card border-0 shadow-sm">
    <div class="card-header bg-white fw-bold">Recent Fund Transfers</div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0 small">
            <thead class="table-light"><tr><th>Date</th><th>Ref #</th><th>From (Credit)</th><th>To (Debit)</th><th>Details</th><th class="text-end">Amount</th></tr></thead>
            <tbody>
                <?php if (empty($transfers)): ?>
                    <tr><td colspan="6" class="text-center text-muted py-3">No fund transfers recorded yet.</td></tr>
                <?php else: foreach ($transfers as $t): ?>
                <tr>
                    <td class="text-muted"><?= h(substr($t['created_at'], 0, 16)) ?></td>
                    <td class="fw-bold"><?= h($t['ref_no']) ?></td>
                    <td><?= h($t['credit_account']) ?></td>
                    <td><?= h($t['debit_account']) ?></td>
                    <td class="text-muted"><?= h($t['description']) ?></td>
                    <td class="text-end fw-bold"><?= money($t['amount']) ?></td>
                </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
