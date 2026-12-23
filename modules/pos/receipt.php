<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/functions.php';
requirePermission('pos');

$conn = getDB();
$invId = (int)($_GET['id'] ?? 0);
$inv = $conn->query("
    SELECT i.*, b.name AS branch_name, b.code AS branch_code, b.address AS branch_address, b.phone AS branch_phone,
           c.name AS customer_name, c.phone AS customer_phone, s.name AS salesman_name
    FROM sales_invoices i
    JOIN branches b ON b.id = i.branch_id
    LEFT JOIN customers c ON c.id = i.customer_id
    JOIN salesmen s ON s.id = i.salesman_id
    WHERE i.id = {$invId}
")->fetch_assoc();

if (!$inv) {
    setFlash('error', 'Invoice not found.');
    header('Location: index.php');
    exit;
}

$items = $conn->query("
    SELECT ii.*, p.name AS product_name, p.sku, p.unit, p.image_path
    FROM sales_invoice_items ii
    JOIN products p ON p.id = ii.product_id
    WHERE ii.invoice_id = {$invId}
")->fetch_all(MYSQLI_ASSOC);

$bizSettings = getBusinessSettings($conn);
$defaultMode = $bizSettings['default_receipt_mode'] === 'a4' ? 'a4' : '80mm';
$mode = ($_GET['mode'] ?? $defaultMode) === 'a4' ? 'a4' : '80mm';
$totalQty = 0;
foreach ($items as $it) {
    $totalQty += (int)$it['qty'];
}
$balanceDue = max(0.0, (float)$inv['total_amount'] - (float)$inv['paid_amount']);
$tendered = isset($_GET['tendered']) ? (float)$_GET['tendered'] : 0.0;
$changeReturn = $tendered > (float)$inv['total_amount'] ? ($tendered - (float)$inv['total_amount']) : 0.0;
$custDisplayName = !empty($inv['walkin_name']) ? $inv['walkin_name'] : ($inv['customer_name'] ?? 'Walk-in Customer');
$custDisplayPhone = !empty($inv['walkin_phone']) ? $inv['walkin_phone'] : ($inv['customer_phone'] ?? '');

$pageTitle = 'Invoice ' . $inv['invoice_no'];
require_once __DIR__ . '/../../includes/header.php';
?>

<style>
    /* 80mm Thermal Receipt Styling */
    .thermal-sheet {
        width: 80mm;
        max-width: 100%;
        background: #fff;
        color: #000000 !important;
        font-family: 'Courier New', Courier, monospace;
        font-size: 12px;
        font-weight: 600;
        line-height: 1.35;
        padding: 12px 10px;
        margin: 0 auto;
        box-shadow: 0 2px 10px rgba(0,0,0,0.08);
    }
    .thermal-sheet *, .thermal-sheet td, .thermal-sheet th, .thermal-sheet div, .thermal-sheet span {
        color: #000000 !important;
    }
    .thermal-hr {
        border-top: 1px dashed #000000;
        margin: 6px 0;
    }
    .thermal-table {
        width: 100%;
        border-collapse: collapse;
        font-size: 11.5px;
    }
    .thermal-table th {
        border-bottom: 1px dashed #000000;
        padding: 3px 0;
        text-align: left;
        font-weight: 700;
    }
    .thermal-table td {
        padding: 4px 0;
        vertical-align: top;
    }

    /* A4 Commercial Invoice Styling */
    .a4-sheet {
        width: 210mm;
        max-width: 100%;
        background: #fff;
        color: #000000;
        padding: 28px 32px;
        margin: 0 auto;
        box-shadow: 0 2px 12px rgba(0,0,0,0.08);
        border-top: 5px solid #000000;
    }
    .a4-sheet .text-muted {
        color: #000000 !important;
    }

    @media print {
        body { background: #fff !important; margin: 0 !important; padding: 0 !important; }
        main { padding: 0 !important; }
        .thermal-sheet, .a4-sheet {
            box-shadow: none !important;
            margin: 0 !important;
            width: 100% !important;
            border: none !important;
        }
        <?php if ($mode === '80mm'): ?>
        @page { size: 80mm auto; margin: 2mm; }
        <?php else: ?>
        @page { size: A4; margin: 10mm; }
        <?php endif; ?>
    }
</style>

<div class="no-print mb-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
    <a href="index.php" class="btn btn-sm btn-outline-secondary">← Back to POS</a>
    <div class="btn-group btn-group-sm">
        <a href="?id=<?= $invId ?>&mode=80mm" class="btn <?= $mode === '80mm' ? 'btn-dark' : 'btn-outline-dark' ?>">80mm Thermal</a>
        <a href="?id=<?= $invId ?>&mode=a4" class="btn <?= $mode === 'a4' ? 'btn-dark' : 'btn-outline-dark' ?>">A4 Invoice</a>
        <button onclick="window.print()" class="btn btn-warning fw-semibold"><i class="bi bi-printer"></i> Print</button>
    </div>
</div>

<?php if ($mode === '80mm'): ?>
<!-- ==================== 80MM THERMAL RECEIPT ==================== -->
<div class="thermal-sheet">
    <div style="text-align:center;">
        <div style="font-size:16px; font-weight:800; text-transform:uppercase;"><?= h($bizSettings['business_name']) ?></div>
        <div style="font-size:11px;"><?= h($inv['branch_address']) ?></div>
        <div style="font-size:11px;">Tel: <?= h($inv['branch_phone']) ?></div>
        <div style="font-size:11px; font-weight:bold; margin-top:4px;">*** <?= strtoupper(h($inv['sale_type'])) ?> RECEIPT ***</div>
    </div>

    <div class="thermal-hr"></div>

    <div style="font-size:11px;">
        <div style="display:flex; justify-content:space-between;">
            <span>Inv: <strong><?= h($inv['invoice_no']) ?></strong></span>
            <span><?= h(date('d-M-y H:i', strtotime($inv['created_at']))) ?></span>
        </div>
        <div>Branch: <?= h($inv['branch_name']) ?></div>
        <div>Customer: <strong><?= h($custDisplayName) ?></strong><?= $custDisplayPhone !== '' ? ' (' . h($custDisplayPhone) . ')' : '' ?></div>
        <div style="display:flex; justify-content:space-between;">
            <span>Salesman: <?= h($inv['salesman_name']) ?></span>
            <span>Pay: <?= h($inv['payment_method']) ?></span>
        </div>
    </div>

    <div class="thermal-hr"></div>

    <table class="thermal-table">
        <thead>
            <tr>
                <th style="width:48%;">Item</th>
                <th style="width:12%; text-align:center;">Qty</th>
                <th style="width:20%; text-align:right;">Rate</th>
                <th style="width:20%; text-align:right;">Amt</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($items as $it): ?>
            <tr>
                <td style="padding-right:4px;"><?= h($it['product_name']) ?></td>
                <td style="text-align:center;"><?= (int)$it['qty'] ?></td>
                <td style="text-align:right;"><?= number_format((float)$it['unit_price'], 0) ?></td>
                <td style="text-align:right; font-weight:bold;"><?= number_format((float)$it['line_total'], 0) ?></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>

    <div class="thermal-hr"></div>

    <div style="font-size:11.5px;">
        <div style="display:flex; justify-content:space-between;">
            <span>Items: <?= count($items) ?> (Qty: <?= $totalQty ?>)</span>
            <span>Subtotal: <?= number_format((float)$inv['subtotal'], 0) ?></span>
        </div>
        <?php if ((float)$inv['discount'] > 0): ?>
        <div style="display:flex; justify-content:space-between;">
            <span>Discount:</span>
            <span>-<?= number_format((float)$inv['discount'], 0) ?></span>
        </div>
        <?php endif; ?>
        <div style="display:flex; justify-content:space-between; font-size:14px; font-weight:bold; margin-top:4px; border-top:1px solid #000; padding-top:4px;">
            <span>NET TOTAL:</span>
            <span>Rs. <?= number_format((float)$inv['total_amount'], 0) ?></span>
        </div>
        <div style="display:flex; justify-content:space-between; margin-top:2px;">
            <span>Paid:</span>
            <span>Rs. <?= number_format((float)$inv['paid_amount'], 0) ?></span>
        </div>
        <?php if ($tendered > 0): ?>
        <div style="display:flex; justify-content:space-between;">
            <span>Cash Received:</span>
            <span>Rs. <?= number_format($tendered, 0) ?></span>
        </div>
        <div style="display:flex; justify-content:space-between; font-weight:bold;">
            <span>Change Returned:</span>
            <span>Rs. <?= number_format($changeReturn, 0) ?></span>
        </div>
        <?php endif; ?>
        <?php if ($balanceDue > 0): ?>
        <div style="display:flex; justify-content:space-between; font-weight:bold;">
            <span>Balance Due:</span>
            <span>Rs. <?= number_format($balanceDue, 0) ?></span>
        </div>
        <?php endif; ?>
    </div>

    <div class="thermal-hr"></div>
    <div style="text-align:center; font-size:10.5px; margin-top:4px;">
        <div style="font-weight:bold;"><?= h($bizSettings['receipt_thank_you']) ?></div>
        <div><?= h($bizSettings['receipt_footer']) ?></div>
    </div>
</div>

<?php else: ?>
<!-- ==================== A4 COMMERCIAL INVOICE ==================== -->
<div class="a4-sheet">
    <div class="d-flex justify-content-between align-items-start border-bottom pb-3 mb-4">
        <div>
            <h3 class="fw-bold mb-1 text-dark"><?= h($bizSettings['business_name']) ?></h3>
            <div class="text-muted small"><?= h($inv['branch_address']) ?></div>
            <div class="text-muted small">Phone: <?= h($inv['branch_phone']) ?> • Branch: <?= h($inv['branch_name']) ?> (<?= h($inv['branch_code']) ?>)</div>
        </div>
        <div class="text-end">
            <span class="badge bg-dark fs-6 px-3 py-2 mb-2"><?= strtoupper(h($inv['sale_type'])) ?> INVOICE</span>
            <div class="small">Invoice #: <strong><?= h($inv['invoice_no']) ?></strong></div>
            <div class="small text-muted">Date: <?= h(date('d M Y, h:i A', strtotime($inv['created_at']))) ?></div>
        </div>
    </div>

    <div class="row g-3 mb-4 small">
        <div class="col-6">
            <div class="p-3 bg-light rounded border">
                <div class="text-uppercase text-muted fw-bold mb-1" style="font-size:0.7rem;">Bill To</div>
                <div class="fw-bold fs-6 text-dark"><?= h($custDisplayName) ?></div>
                <?php if ($custDisplayPhone !== ''): ?>
                    <div class="text-muted"><?= h($custDisplayPhone) ?></div>
                <?php endif; ?>
            </div>
        </div>
        <div class="col-6">
            <div class="p-3 bg-light rounded border">
                <div class="text-uppercase text-muted fw-bold mb-1" style="font-size:0.7rem;">Sale Details</div>
                <div>Salesperson: <strong><?= h($inv['salesman_name']) ?></strong></div>
                <div>Payment Method: <strong><?= h($inv['payment_method']) ?></strong></div>
                <div>Total Quantity: <strong><?= $totalQty ?></strong></div>
            </div>
        </div>
    </div>

    <table class="table table-bordered align-middle small mb-4">
        <thead class="table-dark">
            <tr>
                <th style="width:40px;" class="text-center">#</th>
                <th style="width:110px;">SKU</th>
                <th>Item Description</th>
                <th style="width:70px;" class="text-center">Qty</th>
                <th style="width:120px;" class="text-end">Unit Price</th>
                <th style="width:130px;" class="text-end">Amount</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($items as $idx => $it): ?>
            <tr>
                <td class="text-center"><?= $idx + 1 ?></td>
                <td class="text-muted"><?= h($it['sku']) ?></td>
                <td class="fw-semibold">
                    <div class="d-flex align-items-center gap-2">
                        <img src="<?= BASE_URL . '/' . h($it['image_path']) ?>?v=2" alt="" style="width:28px;height:28px;" class="object-fit-contain">
                        <span><?= h($it['product_name']) ?></span>
                    </div>
                </td>
                <td class="text-center"><?= (int)$it['qty'] ?> <?= h($it['unit']) ?></td>
                <td class="text-end"><?= money($it['unit_price']) ?></td>
                <td class="text-end fw-bold"><?= money($it['line_total']) ?></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>

    <div class="row align-items-end">
        <div class="col-7 small text-muted">
            <div class="fw-bold text-dark mb-1">Terms & Conditions:</div>
            <div>1. Goods once sold can be exchanged within 7 days in unused, original packing.</div>
            <div>2. Broken crockery or physically damaged items are not returnable after counter check.</div>
            <div class="mt-5 pt-3 border-top d-inline-block px-4 text-dark fw-semibold">Authorized Signature</div>
        </div>
        <div class="col-5">
            <table class="table table-sm table-bordered mb-0 small">
                <tr>
                    <td class="bg-light fw-semibold">Subtotal</td>
                    <td class="text-end"><?= money($inv['subtotal']) ?></td>
                </tr>
                <?php if ((float)$inv['discount'] > 0): ?>
                <tr>
                    <td class="bg-light fw-semibold">Discount</td>
                    <td class="text-end text-danger">-<?= money($inv['discount']) ?></td>
                </tr>
                <?php endif; ?>
                <tr class="table-dark">
                    <td class="fw-bold fs-6">Net Total</td>
                    <td class="text-end fw-bold fs-6"><?= money($inv['total_amount']) ?></td>
                </tr>
                <tr>
                    <td class="bg-light fw-semibold">Paid Amount</td>
                    <td class="text-end text-success fw-semibold"><?= money($inv['paid_amount']) ?></td>
                </tr>
                <?php if ($balanceDue > 0): ?>
                <tr>
                    <td class="bg-light fw-semibold text-danger">Balance Due</td>
                    <td class="text-end text-danger fw-bold"><?= money($balanceDue) ?></td>
                </tr>
                <?php endif; ?>
            </table>
        </div>
    </div>
</div>
<?php endif; ?>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
