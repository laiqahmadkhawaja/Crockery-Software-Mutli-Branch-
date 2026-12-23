<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/csrf.php';
require_once __DIR__ . '/../../includes/functions.php';
requirePermission('sales');

$conn = getDB();
$user = currentUser();
$canEditSale = canFeature('sales', 'edit');
$canDeleteSale = canFeature('sales', 'delete');

// Safe Void / Delete Invoice (reverses stock, khata, and logs reversal)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'void_invoice') {
    verifyCsrf();
    if (!$canDeleteSale) {
        setFlash('error', 'You do not have permission to void/delete an invoice.');
        header('Location: index.php');
        exit;
    }

    $invId = (int)($_POST['invoice_id'] ?? 0);
    $conn->begin_transaction();
    try {
        $inv = $conn->query("SELECT * FROM sales_invoices WHERE id = {$invId} FOR UPDATE")->fetch_assoc();
        if (!$inv || $inv['status'] === 'voided') {
            throw new RuntimeException('Invoice not found or already voided.');
        }

        // 1. Restore sold items back to branch good_qty
        $items = $conn->query("SELECT * FROM sales_invoice_items WHERE invoice_id = {$invId}")->fetch_all(MYSQLI_ASSOC);
        foreach ($items as $it) {
            adjustInventory($conn, (int)$it['product_id'], 'branch', (int)$inv['branch_id'], (int)$it['qty'], 0, 0, 'SALE_VOID', $inv['invoice_no'], 'Invoice voided / deleted');
        }

        // 2. Reverse customer balance if any due existed
        $oldDue = max(0.0, (float)$inv['total_amount'] - (float)$inv['paid_amount']);
        if ($oldDue > 0 && !empty($inv['customer_id'])) {
            $updC = $conn->prepare("UPDATE customers SET balance = GREATEST(0, balance - ?) WHERE id = ?");
            $updC->bind_param('di', $oldDue, $inv['customer_id']);
            $updC->execute();
            $updC->close();
        }

        // 3. Log reversal transaction (never erase financial audit trail)
        $uid = $user['id'] ?? null;
        $ref = 'VOID-' . $inv['invoice_no'];
        $txn = $conn->prepare("INSERT INTO transactions (ref_no, branch_id, txn_type, debit_account, credit_account, amount, party_type, party_id, party_name, description, created_by) VALUES (?, ?, 'Sale Void', 'Sales Returns', 'Cash', ?, 'customer', ?, 'Voided Invoice', ?, ?)");
        $desc = "Voided {$inv['invoice_no']} (Original: " . money($inv['total_amount']) . ")";
        $txn->bind_param('sidisi', $ref, $inv['branch_id'], $inv['total_amount'], $inv['customer_id'], $desc, $uid);
        $txn->execute();
        $txn->close();

        // 4. Mark invoice voided & zero out commissionable totals
        $conn->query("UPDATE sales_invoices SET status = 'voided', total_amount = 0, paid_amount = 0, total_cost = 0, total_profit = 0 WHERE id = {$invId}");
        logAudit($conn, 'VOID_INVOICE', "Voided invoice {$inv['invoice_no']}");

        $conn->commit();
        setFlash('success', "Invoice {$inv['invoice_no']} safely voided; stock & ledger reversed.");
    } catch (Throwable $e) {
        $conn->rollback();
        setFlash('error', $e->getMessage());
    }
    header('Location: index.php');
    exit;
}

$pageTitle = 'Sales History & Returns';
require_once __DIR__ . '/../../includes/header.php';

$from = $_GET['from'] ?? date('Y-m-01');
$to = $_GET['to'] ?? date('Y-m-d');
$q = trim($_GET['q'] ?? '');

$fEsc = $conn->real_escape_string($from);
$tEsc = $conn->real_escape_string($to);
$brWhere = $activeBranchId > 0 ? " AND i.branch_id = {$activeBranchId}" : "";
$qWhere = $q !== '' ? " AND (i.invoice_no LIKE '%" . $conn->real_escape_string($q) . "%' OR i.walkin_name LIKE '%" . $conn->real_escape_string($q) . "%' OR c.name LIKE '%" . $conn->real_escape_string($q) . "%')" : "";

$invoices = $conn->query("
    SELECT i.*, b.code AS branch_code, c.name AS customer_name, s.name AS salesman_name
    FROM sales_invoices i
    JOIN branches b ON b.id = i.branch_id
    LEFT JOIN customers c ON c.id = i.customer_id
    JOIN salesmen s ON s.id = i.salesman_id
    WHERE DATE(i.created_at) BETWEEN '{$fEsc}' AND '{$tEsc}' {$brWhere} {$qWhere}
    ORDER BY i.id DESC
    LIMIT 100
")->fetch_all(MYSQLI_ASSOC);
?>

<form method="GET" class="card border-0 shadow-sm mb-3">
    <div class="card-body py-2 d-flex flex-wrap align-items-center gap-2 small">
        <label class="fw-semibold">From:</label>
        <input type="date" name="from" value="<?= h($from) ?>" class="form-control form-control-sm" style="width:auto;">
        <label class="fw-semibold">To:</label>
        <input type="date" name="to" value="<?= h($to) ?>" class="form-control form-control-sm" style="width:auto;">
        <input type="text" name="q" value="<?= h($q) ?>" class="form-control form-control-sm flex-grow-1" style="max-width:240px;" placeholder="Invoice # or Customer...">
        <button class="btn btn-sm btn-dark">Filter</button>
    </div>
</form>

<div class="card border-0 shadow-sm">
    <div class="card-header bg-white d-flex justify-content-between align-items-center">
        <span class="fw-bold">Sales Invoices (<?= count($invoices) ?>)</span>
        <a href="<?= BASE_URL ?>/modules/pos/index.php" class="btn btn-sm btn-warning fw-semibold">+ New Sale</a>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0 small">
            <thead class="table-light">
                <tr>
                    <th>Invoice #</th>
                    <th>Date</th>
                    <th>Branch</th>
                    <th>Customer</th>
                    <th>Salesman</th>
                    <th>Payment</th>
                    <th class="text-end">Total</th>
                    <th>Status</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($invoices)): ?>
                    <tr><td colspan="9" class="text-center text-muted py-4">No invoices found for the selected filter.</td></tr>
                <?php else: foreach ($invoices as $inv):
                    $cust = !empty($inv['walkin_name']) ? $inv['walkin_name'] : ($inv['customer_name'] ?? 'Walk-in');
                    $st = $inv['status'] ?? 'completed';
                    $badge = $st === 'completed' ? 'bg-success' : ($st === 'returned' ? 'bg-warning text-dark' : 'bg-secondary');
                ?>
                <tr>
                    <td class="fw-bold"><?= h($inv['invoice_no']) ?></td>
                    <td class="text-muted"><?= h(substr($inv['created_at'], 0, 16)) ?></td>
                    <td><span class="badge bg-light text-dark border"><?= h($inv['branch_code']) ?></span></td>
                    <td><?= h($cust) ?></td>
                    <td><?= h($inv['salesman_name']) ?></td>
                    <td><?= h($inv['payment_method']) ?></td>
                    <td class="text-end fw-bold"><?= money($inv['total_amount']) ?></td>
                    <td><span class="badge <?= $badge ?>"><?= strtoupper(h($st)) ?></span></td>
                    <td class="text-end text-nowrap">
                        <a href="<?= BASE_URL ?>/modules/pos/receipt.php?id=<?= (int)$inv['id'] ?>" class="btn btn-sm btn-outline-dark" title="Print Receipt"><i class="bi bi-printer"></i></a>
                        <?php if ($st !== 'voided'): ?>
                            <a href="return.php?id=<?= (int)$inv['id'] ?>" class="btn btn-sm btn-outline-warning text-dark fw-semibold">Return</a>
                            <?php if ($canEditSale): ?>
                                <a href="edit.php?id=<?= (int)$inv['id'] ?>" class="btn btn-sm btn-outline-primary">Edit</a>
                            <?php endif; ?>
                            <?php if ($canDeleteSale): ?>
                                <form method="POST" class="d-inline" onsubmit="return confirm('Void invoice <?= h($inv['invoice_no']) ?>? Stock and ledger balances will be safely reversed.')">
                                    <?= csrfField() ?>
                                    <input type="hidden" name="action" value="void_invoice">
                                    <input type="hidden" name="invoice_id" value="<?= (int)$inv['id'] ?>">
                                    <button class="btn btn-sm btn-outline-danger">Void</button>
                                </form>
                            <?php endif; ?>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
