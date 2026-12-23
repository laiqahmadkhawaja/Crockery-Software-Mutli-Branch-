<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/csrf.php';
require_once __DIR__ . '/../../includes/functions.php';
requirePermission('sales');

if (!hasRole([ROLE_OWNER, ROLE_BRANCH_MANAGER])) {
    setFlash('error', 'Only Owner or Branch Manager can edit invoices.');
    header('Location: index.php');
    exit;
}

$conn = getDB();
$invId = (int)($_GET['id'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $invId = (int)($_POST['invoice_id'] ?? 0);
    $salesmanId = (int)($_POST['salesman_id'] ?? 0);
    $discount = max(0.0, (float)($_POST['discount'] ?? 0));
    $paidAmount = max(0.0, (float)($_POST['paid_amount'] ?? 0));
    $paymentMethod = $_POST['payment_method'] ?? 'Cash';
    $walkinName = trim($_POST['walkin_name'] ?? '');
    $walkinPhone = trim($_POST['walkin_phone'] ?? '');
    $qtys = $_POST['qty'] ?? [];
    $prices = $_POST['unit_price'] ?? [];

    $conn->begin_transaction();
    try {
        $inv = $conn->query("SELECT * FROM sales_invoices WHERE id = {$invId} FOR UPDATE")->fetch_assoc();
        if (!$inv || ($inv['status'] ?? 'completed') === 'voided') {
            throw new RuntimeException('Invoice cannot be edited.');
        }

        $oldItems = $conn->query("SELECT * FROM sales_invoice_items WHERE invoice_id = {$invId}")->fetch_all(MYSQLI_ASSOC);
        $oldDue = max(0.0, (float)$inv['total_amount'] - (float)$inv['paid_amount']);

        $subtotal = 0.0;
        $totalCost = 0.0;

        foreach ($oldItems as $oi) {
            $itemId = (int)$oi['id'];
            $oldQty = (int)$oi['qty'];
            $newQty = max(1, (int)($qtys[$itemId] ?? $oldQty));
            $newPrice = max(0.0, (float)($prices[$itemId] ?? $oi['unit_price']));
            $costPrice = (float)$oi['cost_price'];

            $qtyDelta = $newQty - $oldQty; // positive = sold more, negative = sold less
            if ($qtyDelta !== 0) {
                adjustInventory($conn, (int)$oi['product_id'], 'branch', (int)$inv['branch_id'], -$qtyDelta, 0, 0, 'SALE_EDIT', $inv['invoice_no'], "Edited qty {$oldQty} -> {$newQty}");
            }

            $lineTotal = round($newPrice * $newQty, 2);
            $lineProfit = round($lineTotal - ($costPrice * $newQty), 2);
            $subtotal += $lineTotal;
            $totalCost += round($costPrice * $newQty, 2);

            $updIt = $conn->prepare("UPDATE sales_invoice_items SET qty=?, unit_price=?, line_total=?, line_profit=? WHERE id=?");
            $updIt->bind_param('idddi', $newQty, $newPrice, $lineTotal, $lineProfit, $itemId);
            $updIt->execute();
            $updIt->close();
        }

        $totalAmount = max(0.0, round($subtotal - $discount, 2));
        $totalProfit = round($totalAmount - $totalCost, 2);
        $newPaid = ($paymentMethod === 'Credit') ? 0.0 : min($totalAmount, $paidAmount);
        $newDue = max(0.0, $totalAmount - $newPaid);

        $updInv = $conn->prepare("UPDATE sales_invoices SET salesman_id=?, walkin_name=?, walkin_phone=?, payment_method=?, subtotal=?, discount=?, total_amount=?, paid_amount=?, total_cost=?, total_profit=? WHERE id=?");
        $updInv->bind_param('isssddddddi', $salesmanId, $walkinName, $walkinPhone, $paymentMethod, $subtotal, $discount, $totalAmount, $newPaid, $totalCost, $totalProfit, $invId);
        $updInv->execute();
        $updInv->close();

        // Adjust customer balance delta
        $dueDelta = round($newDue - $oldDue, 2);
        if ($dueDelta != 0 && !empty($inv['customer_id'])) {
            $updC = $conn->prepare("UPDATE customers SET balance = GREATEST(0, balance + ?) WHERE id = ?");
            $updC->bind_param('di', $dueDelta, $inv['customer_id']);
            $updC->execute();
            $updC->close();
        }

        logAudit($conn, 'EDIT_INVOICE', "Safely edited {$inv['invoice_no']} (Total: " . money($totalAmount) . ")");
        $conn->commit();
        setFlash('success', "Invoice {$inv['invoice_no']} updated safely with stock & ledger sync.");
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

$items = $conn->query("SELECT ii.*, p.name AS product_name, p.sku FROM sales_invoice_items ii JOIN products p ON p.id = ii.product_id WHERE ii.invoice_id = {$invId}")->fetch_all(MYSQLI_ASSOC);
$salesmen = $conn->query("SELECT id, name FROM salesmen WHERE branch_id = " . (int)$inv['branch_id'] . " ORDER BY name")->fetch_all(MYSQLI_ASSOC);

$pageTitle = 'Safe Edit Invoice ' . $inv['invoice_no'];
require_once __DIR__ . '/../../includes/header.php';
?>

<div class="card border-0 shadow-sm">
    <div class="card-header bg-white d-flex justify-content-between align-items-center">
        <span class="fw-bold">Edit Invoice #<?= h($inv['invoice_no']) ?></span>
        <a href="index.php" class="btn btn-sm btn-outline-secondary">← Back</a>
    </div>
    <div class="card-body">
        <form method="POST">
            <?= csrfField() ?>
            <input type="hidden" name="invoice_id" value="<?= $invId ?>">
            <div class="row g-3 mb-3 small">
                <div class="col-md-3">
                    <label class="form-label fw-semibold">Salesperson</label>
                    <select name="salesman_id" class="form-select form-select-sm">
                        <?php foreach ($salesmen as $sm): ?>
                            <option value="<?= (int)$sm['id'] ?>" <?= (int)$sm['id'] === (int)$inv['salesman_id'] ? 'selected' : '' ?>><?= h($sm['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label fw-semibold">Payment Method</label>
                    <select name="payment_method" class="form-select form-select-sm">
                        <?php foreach (['Cash','Bank','Credit','Partial'] as $pm): ?>
                            <option value="<?= $pm ?>" <?= $inv['payment_method'] === $pm ? 'selected' : '' ?>><?= $pm ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label fw-semibold">Walk-in Name</label>
                    <input type="text" name="walkin_name" value="<?= h($inv['walkin_name'] ?? '') ?>" class="form-control form-control-sm">
                </div>
                <div class="col-md-3">
                    <label class="form-label fw-semibold">Walk-in Phone</label>
                    <input type="text" name="walkin_phone" value="<?= h($inv['walkin_phone'] ?? '') ?>" class="form-control form-control-sm">
                </div>
            </div>

            <div class="table-responsive mb-3">
                <table class="table table-bordered align-middle small mb-0">
                    <thead class="table-light">
                        <tr><th>SKU</th><th>Product</th><th style="width:110px;">Qty</th><th style="width:150px;">Unit Price (Rs.)</th><th class="text-end">Current Total</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($items as $it): ?>
                        <tr>
                            <td class="fw-bold"><?= h($it['sku']) ?></td>
                            <td><?= h($it['product_name']) ?></td>
                            <td><input type="number" min="1" name="qty[<?= (int)$it['id'] ?>]" value="<?= (int)$it['qty'] ?>" class="form-control form-control-sm"></td>
                            <td><input type="number" step="0.01" min="0" name="unit_price[<?= (int)$it['id'] ?>]" value="<?= (float)$it['unit_price'] ?>" class="form-control form-control-sm"></td>
                            <td class="text-end fw-semibold"><?= money($it['line_total']) ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <div class="row g-3 small align-items-end">
                <div class="col-md-3">
                    <label class="form-label fw-semibold">Discount (Rs.)</label>
                    <input type="number" step="0.01" min="0" name="discount" value="<?= (float)$inv['discount'] ?>" class="form-control form-control-sm">
                </div>
                <div class="col-md-3">
                    <label class="form-label fw-semibold">Paid Amount (Rs.)</label>
                    <input type="number" step="0.01" min="0" name="paid_amount" value="<?= (float)$inv['paid_amount'] ?>" class="form-control form-control-sm">
                </div>
                <div class="col-md-6 text-md-end">
                    <button type="submit" class="btn btn-primary btn-sm px-4 fw-semibold">Save Changes & Sync Stock/Ledger</button>
                </div>
            </div>
        </form>
    </div>
</div>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
