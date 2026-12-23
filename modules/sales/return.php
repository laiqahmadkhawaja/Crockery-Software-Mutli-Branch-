<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/csrf.php';
require_once __DIR__ . '/../../includes/functions.php';
requirePermission('sales');

$conn = getDB();
$invId = (int)($_GET['id'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $invId = (int)($_POST['invoice_id'] ?? 0);
    $retQtys = $_POST['ret_qty'] ?? [];
    $reason = trim($_POST['reason'] ?? 'Customer return');

    $conn->begin_transaction();
    try {
        $inv = $conn->query("SELECT * FROM sales_invoices WHERE id = {$invId} FOR UPDATE")->fetch_assoc();
        if (!$inv || ($inv['status'] ?? 'completed') === 'voided') {
            throw new RuntimeException('Invoice not found or voided.');
        }

        $items = $conn->query("SELECT * FROM sales_invoice_items WHERE invoice_id = {$invId}")->fetch_all(MYSQLI_ASSOC);
        $totalRetAmt = 0.0;
        $totalRetCost = 0.0;
        $retItems = [];
        $allReturned = true;

        foreach ($items as $it) {
            $itemId = (int)$it['id'];
            $soldQty = (int)$it['qty'];
            $rQty = max(0, min($soldQty, (int)($retQtys[$itemId] ?? 0)));
            if ($rQty < $soldQty) $allReturned = false;

            if ($rQty > 0) {
                $rLine = round((float)$it['unit_price'] * $rQty, 2);
                $rCost = round((float)$it['cost_price'] * $rQty, 2);
                $totalRetAmt += $rLine;
                $totalRetCost += $rCost;
                $retItems[] = ['product_id' => (int)$it['product_id'], 'qty' => $rQty, 'unit_price' => (float)$it['unit_price'], 'line_total' => $rLine, 'item_id' => $itemId, 'new_qty' => $soldQty - $rQty];
            }
        }

        if (empty($retItems)) {
            throw new RuntimeException('Enter at least 1 quantity to return.');
        }

        $retNo = 'RET-' . date('ymd') . '-' . mt_rand(100, 999);
        $uid = currentUser()['id'] ?? null;

        $insR = $conn->prepare("INSERT INTO sales_returns (return_no, invoice_id, branch_id, return_amount, reason, created_by) VALUES (?, ?, ?, ?, ?, ?)");
        $insR->bind_param('siidsi', $retNo, $invId, $inv['branch_id'], $totalRetAmt, $reason, $uid);
        $insR->execute();
        $retId = (int)$conn->insert_id;
        $insR->close();

        $insRI = $conn->prepare("INSERT INTO sales_return_items (return_id, product_id, qty, unit_price, line_total) VALUES (?, ?, ?, ?, ?)");
        foreach ($retItems as $ri) {
            $insRI->bind_param('iiidd', $retId, $ri['product_id'], $ri['qty'], $ri['unit_price'], $ri['line_total']);
            $insRI->execute();

            // Restore returned stock to branch good_qty
            adjustInventory($conn, $ri['product_id'], 'branch', (int)$inv['branch_id'], $ri['qty'], 0, 0, 'SALE_RETURN', $retNo, $reason);

            // Update invoice item remaining qty
            $remTotal = round($ri['unit_price'] * $ri['new_qty'], 2);
            $conn->query("UPDATE sales_invoice_items SET qty = {$ri['new_qty']}, line_total = {$remTotal} WHERE id = {$ri['item_id']}");
        }
        $insRI->close();

        // Update invoice totals so salesman commission & P&L reflect the return
        $retProfit = round($totalRetAmt - $totalRetCost, 2);
        $newStatus = $allReturned ? 'returned' : 'completed';
        $conn->query("UPDATE sales_invoices SET total_amount = GREATEST(0, total_amount - {$totalRetAmt}), total_cost = GREATEST(0, total_cost - {$totalRetCost}), total_profit = total_profit - {$retProfit}, status = '{$newStatus}' WHERE id = {$invId}");

        // Reduce customer balance if credit/partial, else log cash refund
        if (!empty($inv['customer_id']) && (int)$inv['customer_id'] > 1) {
            $conn->query("UPDATE customers SET balance = GREATEST(0, balance - {$totalRetAmt}) WHERE id = " . (int)$inv['customer_id']);
        }

        $txn = $conn->prepare("INSERT INTO transactions (ref_no, branch_id, txn_type, debit_account, credit_account, amount, party_type, party_id, party_name, description, created_by) VALUES (?, ?, 'Sale Return', 'Sales Returns', 'Cash', ?, 'customer', ?, 'Customer Return', ?, ?)");
        $desc = "Return {$retNo} against {$inv['invoice_no']}";
        $txn->bind_param('sidisi', $retNo, $inv['branch_id'], $totalRetAmt, $inv['customer_id'], $desc, $uid);
        $txn->execute();
        $txn->close();

        logAudit($conn, 'SALE_RETURN', "Processed {$retNo} (" . money($totalRetAmt) . ") for {$inv['invoice_no']}");
        $conn->commit();
        setFlash('success', "Return {$retNo} processed (" . money($totalRetAmt) . "). Stock restored.");
        header('Location: index.php');
        exit;
    } catch (Throwable $e) {
        $conn->rollback();
        setFlash('error', $e->getMessage());
    }
}

$inv = $conn->query("SELECT * FROM sales_invoices WHERE id = {$invId}")->fetch_assoc();
if (!$inv || ($inv['status'] ?? 'completed') === 'voided') {
    setFlash('error', 'Invoice not found or voided.');
    header('Location: index.php');
    exit;
}

$items = $conn->query("SELECT ii.*, p.name AS product_name, p.sku FROM sales_invoice_items ii JOIN products p ON p.id = ii.product_id WHERE ii.invoice_id = {$invId} AND ii.qty > 0")->fetch_all(MYSQLI_ASSOC);

$pageTitle = 'Sales Return - ' . $inv['invoice_no'];
require_once __DIR__ . '/../../includes/header.php';
?>

<div class="card border-0 shadow-sm">
    <div class="card-header bg-white d-flex justify-content-between align-items-center">
        <span class="fw-bold">Return Items from Invoice #<?= h($inv['invoice_no']) ?></span>
        <a href="index.php" class="btn btn-sm btn-outline-secondary">← Back</a>
    </div>
    <div class="card-body">
        <form method="POST">
            <?= csrfField() ?>
            <input type="hidden" name="invoice_id" value="<?= $invId ?>">
            <div class="table-responsive mb-3">
                <table class="table table-bordered align-middle small mb-0">
                    <thead class="table-light">
                        <tr><th>SKU</th><th>Product</th><th class="text-center">Sold Qty</th><th class="text-end">Unit Price</th><th style="width:130px;">Return Qty</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($items as $it): ?>
                        <tr>
                            <td class="fw-bold"><?= h($it['sku']) ?></td>
                            <td><?= h($it['product_name']) ?></td>
                            <td class="text-center fw-semibold"><?= (int)$it['qty'] ?></td>
                            <td class="text-end"><?= money($it['unit_price']) ?></td>
                            <td><input type="number" min="0" max="<?= (int)$it['qty'] ?>" name="ret_qty[<?= (int)$it['id'] ?>]" value="0" class="form-control form-control-sm"></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <div class="row g-3 small align-items-end">
                <div class="col-md-6">
                    <label class="form-label fw-semibold">Return Reason</label>
                    <input type="text" name="reason" class="form-control form-control-sm" value="Customer returned item">
                </div>
                <div class="col-md-6 text-md-end">
                    <button type="submit" class="btn btn-warning fw-bold btn-sm px-4">Process Return & Restore Stock</button>
                </div>
            </div>
        </form>
    </div>
</div>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
