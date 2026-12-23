<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/functions.php';
requirePermission('accounting');

$conn = getDB();
$partyType = ($_GET['type'] ?? 'supplier') === 'customer' ? 'customer' : 'supplier';
$partyId = (int)($_GET['id'] ?? 0);

$brIdx = !empty(currentUser()['branch_id']) ? (int)currentUser()['branch_id'] : getActiveBranchId();
$supBr = $brIdx > 0 ? "WHERE (branch_id = {$brIdx} OR branch_id IS NULL)" : "";
$custBr = $brIdx > 0 ? "AND (branch_id = {$brIdx} OR branch_id IS NULL)" : "";
$suppliers = $conn->query("SELECT id, name, phone, balance FROM suppliers {$supBr} ORDER BY name")->fetch_all(MYSQLI_ASSOC);
$customers = $conn->query("SELECT id, name, phone, balance FROM customers WHERE (id > 1 OR balance > 0) {$custBr} ORDER BY name")->fetch_all(MYSQLI_ASSOC);

if ($partyId <= 0) {
    $partyId = $partyType === 'supplier' ? (int)($suppliers[0]['id'] ?? 0) : (int)($customers[0]['id'] ?? 0);
}

$party = null;
if ($partyId > 0) {
    $tbl = $partyType === 'supplier' ? 'suppliers' : 'customers';
    $party = $conn->query("SELECT * FROM {$tbl} WHERE id = {$partyId}")->fetch_assoc();
}

$entries = [];
if ($party) {
    $entries = $conn->query("
        SELECT * FROM transactions
        WHERE party_type = '{$partyType}' AND party_id = {$partyId}
        ORDER BY created_at ASC, id ASC
    ")->fetch_all(MYSQLI_ASSOC);
}

$pageTitle = ucfirst($partyType) . ' Ledger';
require_once __DIR__ . '/../../includes/header.php';
?>

<div class="no-print card border-0 shadow-sm mb-3">
    <div class="card-body py-2 d-flex flex-wrap align-items-center justify-content-between gap-2 small">
        <form method="GET" class="d-flex flex-wrap align-items-center gap-2">
            <a href="index.php" class="btn btn-sm btn-outline-secondary">← Accounting</a>
            <select name="type" onchange="this.form.submit()" class="form-select form-select-sm" style="width:auto;">
                <option value="supplier" <?= $partyType === 'supplier' ? 'selected' : '' ?>>Supplier Ledger</option>
                <option value="customer" <?= $partyType === 'customer' ? 'selected' : '' ?>>Customer Ledger</option>
            </select>
            <select name="id" onchange="this.form.submit()" class="form-select form-select-sm" style="width:auto; min-width:220px;">
                <?php $list = $partyType === 'supplier' ? $suppliers : $customers; ?>
                <?php foreach ($list as $item): ?>
                    <option value="<?= (int)$item['id'] ?>" <?= (int)$item['id'] === $partyId ? 'selected' : '' ?>>
                        <?= h($item['name']) ?> (<?= money($item['balance']) ?>)
                    </option>
                <?php endforeach; ?>
            </select>
        </form>
        <button onclick="window.print()" class="btn btn-sm btn-dark"><i class="bi bi-printer"></i> Print Ledger</button>
    </div>
</div>

<?php if ($party): ?>
<div class="card border-0 shadow-sm">
    <div class="card-header bg-white d-flex flex-wrap justify-content-between align-items-center py-3">
        <div>
            <h5 class="fw-bold mb-0"><?= h($party['name']) ?></h5>
            <div class="text-muted small"><?= ucfirst($partyType) ?> Statement • Phone: <?= h($party['phone'] ?: 'N/A') ?></div>
        </div>
        <div class="text-end">
            <div class="text-muted small">Current Balance</div>
            <div class="fs-5 fw-bold <?= $partyType === 'supplier' ? 'text-danger' : 'text-primary' ?>"><?= money($party['balance']) ?></div>
        </div>
    </div>
    <div class="table-responsive">
        <table class="table table-bordered table-hover align-middle mb-0 small">
            <thead class="table-light">
                <tr>
                    <th>Date</th>
                    <th>Ref #</th>
                    <th>Type</th>
                    <th>Description</th>
                    <th class="text-end">Debit</th>
                    <th class="text-end">Credit</th>
                    <th class="text-end">Running Balance</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($entries)): ?>
                    <tr><td colspan="7" class="text-center text-muted py-4">No ledger transactions found for this <?= h($partyType) ?>.</td></tr>
                <?php else:
                    $running = 0.0;
                    $totDr = 0.0;
                    $totCr = 0.0;
                    foreach ($entries as $e):
                        $amt = (float)$e['amount'];
                        $dr = 0.0;
                        $cr = 0.0;
                        if ($partyType === 'supplier') {
                            // Purchase increases payable (Credit); Payment / Vendor Claim reduces payable (Debit)
                            if (in_array($e['txn_type'], ['Purchase'], true)) {
                                $cr = $amt;
                                $running += $amt;
                            } else {
                                $dr = $amt;
                                $running -= $amt;
                            }
                        } else {
                            // Sale increases receivable (Debit); Receipt / Return / Void reduces receivable (Credit)
                            if (in_array($e['txn_type'], ['Sale'], true)) {
                                $dr = $amt;
                                $running += $amt;
                            } else {
                                $cr = $amt;
                                $running -= $amt;
                            }
                        }
                        $totDr += $dr;
                        $totCr += $cr;
                ?>
                <tr>
                    <td class="text-muted"><?= h(substr($e['created_at'], 0, 16)) ?></td>
                    <td class="fw-bold"><?= h($e['ref_no']) ?></td>
                    <td><span class="badge bg-light text-dark border"><?= h($e['txn_type']) ?></span></td>
                    <td><?= h($e['description']) ?></td>
                    <td class="text-end"><?= $dr > 0 ? money($dr) : '-' ?></td>
                    <td class="text-end"><?= $cr > 0 ? money($cr) : '-' ?></td>
                    <td class="text-end fw-bold"><?= money($running) ?></td>
                </tr>
                <?php endforeach; ?>
                <tr class="table-dark fw-bold">
                    <td colspan="4">Totals</td>
                    <td class="text-end"><?= money($totDr) ?></td>
                    <td class="text-end"><?= money($totCr) ?></td>
                    <td class="text-end"><?= money($running) ?></td>
                </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?php else: ?>
    <div class="alert alert-info small">No <?= h($partyType) ?> found.</div>
<?php endif; ?>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
