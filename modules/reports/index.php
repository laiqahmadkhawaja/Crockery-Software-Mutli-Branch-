<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/functions.php';
requirePermission('reports');

$pageTitle = 'Reports & Analytics';
require_once __DIR__ . '/../../includes/header.php';

$from = $_GET['from'] ?? date('Y-m-01');
$to = $_GET['to'] ?? date('Y-m-d');
$filterBranch = isset($_GET['branch_id']) ? (int)$_GET['branch_id'] : $activeBranchId;

$fEsc = $conn->real_escape_string($from);
$tEsc = $conn->real_escape_string($to);
$brSqlInv = $filterBranch > 0 ? " AND i.branch_id = {$filterBranch}" : "";
$brSqlTxn = $filterBranch > 0 ? " AND t.branch_id = {$filterBranch}" : "";
$settings = getCommissionSettings($conn);

// 1. Branch-wise P&L
$pnl = $conn->query("
    SELECT b.id, b.code, b.name,
           COALESCE((SELECT COUNT(*) FROM sales_invoices i WHERE i.branch_id=b.id AND DATE(i.created_at) BETWEEN '{$fEsc}' AND '{$tEsc}'),0) AS inv_count,
           COALESCE((SELECT SUM(total_amount) FROM sales_invoices i WHERE i.branch_id=b.id AND DATE(i.created_at) BETWEEN '{$fEsc}' AND '{$tEsc}'),0) AS sales,
           COALESCE((SELECT SUM(total_cost) FROM sales_invoices i WHERE i.branch_id=b.id AND DATE(i.created_at) BETWEEN '{$fEsc}' AND '{$tEsc}'),0) AS cogs,
           COALESCE((SELECT SUM(total_profit) FROM sales_invoices i WHERE i.branch_id=b.id AND DATE(i.created_at) BETWEEN '{$fEsc}' AND '{$tEsc}'),0) AS gross_profit,
           COALESCE((SELECT SUM(amount) FROM transactions t WHERE t.branch_id=b.id AND t.txn_type IN ('Expense','Payroll','Salary') AND DATE(t.created_at) BETWEEN '{$fEsc}' AND '{$tEsc}'),0) AS expenses
    FROM branches b
    WHERE b.is_active=1 " . ($filterBranch > 0 ? "AND b.id={$filterBranch}" : "") . "
")->fetch_all(MYSQLI_ASSOC);

$totSales = 0; $totCogs = 0; $totGross = 0; $totExp = 0;
foreach ($pnl as $r) {
    $totSales += (float)$r['sales'];
    $totCogs += (float)$r['cogs'];
    $totGross += (float)$r['gross_profit'];
    $totExp += (float)$r['expenses'];
}
$totNet = $totGross - $totExp;
$marginPct = $totSales > 0 ? round(($totGross / $totSales) * 100, 1) : 0;

// 2. Daily Sales & Profit Trend (Chart 1)
$dailyRows = $conn->query("
    SELECT DATE(i.created_at) AS dt, SUM(i.total_amount) AS sales, SUM(i.total_profit) AS profit
    FROM sales_invoices i
    WHERE DATE(i.created_at) BETWEEN '{$fEsc}' AND '{$tEsc}' {$brSqlInv}
    GROUP BY DATE(i.created_at)
    ORDER BY dt ASC
")->fetch_all(MYSQLI_ASSOC);

// 3. Category-wise Sales (Chart 2)
$catRows = $conn->query("
    SELECT c.name AS cat_name, COALESCE(SUM(ii.line_total),0) AS sales, COALESCE(SUM(ii.line_profit),0) AS profit
    FROM categories c
    LEFT JOIN products p ON p.category_id = c.id
    LEFT JOIN sales_invoice_items ii ON ii.product_id = p.id
    LEFT JOIN sales_invoices i ON i.id = ii.invoice_id AND DATE(i.created_at) BETWEEN '{$fEsc}' AND '{$tEsc}' {$brSqlInv}
    GROUP BY c.id
    ORDER BY sales DESC
")->fetch_all(MYSQLI_ASSOC);

// 4. Salesman Performance
$smRows = $conn->query("
    SELECT s.*, b.code AS branch_code,
           COALESCE(COUNT(i.id),0) AS bills,
           COALESCE(SUM(i.total_amount),0) AS sales,
           COALESCE(SUM(i.total_profit),0) AS profit
    FROM salesmen s
    JOIN branches b ON b.id = s.branch_id
    LEFT JOIN sales_invoices i ON i.salesman_id = s.id AND DATE(i.created_at) BETWEEN '{$fEsc}' AND '{$tEsc}'
    " . ($filterBranch > 0 ? "WHERE s.branch_id = {$filterBranch}" : "") . "
    GROUP BY s.id
    ORDER BY sales DESC
")->fetch_all(MYSQLI_ASSOC);

// 5. Product Profitability
$prodProf = $conn->query("
    SELECT p.sku, p.name, c.name AS cat_name, sc.name AS sub_name,
           COALESCE(SUM(ii.qty),0) AS qty_sold,
           COALESCE(SUM(ii.line_total),0) AS revenue,
           COALESCE(SUM(ii.line_profit),0) AS profit
    FROM products p
    JOIN categories c ON c.id = p.category_id
    JOIN sub_categories sc ON sc.id = p.sub_category_id
    LEFT JOIN sales_invoice_items ii ON ii.product_id = p.id
    LEFT JOIN sales_invoices i ON i.id = ii.invoice_id AND DATE(i.created_at) BETWEEN '{$fEsc}' AND '{$tEsc}' {$brSqlInv}
    GROUP BY p.id
    ORDER BY revenue DESC
")->fetch_all(MYSQLI_ASSOC);

// 6. Low Stock & Dead Stock
$lowStock = $conn->query("
    SELECT p.sku, p.name, p.min_stock, s.location_type, s.location_id, s.good_qty
    FROM inventory_stock s
    JOIN products p ON p.id = s.product_id
    WHERE s.good_qty <= p.min_stock
    ORDER BY s.good_qty ASC
")->fetch_all(MYSQLI_ASSOC);

$deadStock = $conn->query("
    SELECT p.sku, p.name, c.name AS cat_name,
           COALESCE(SUM(s.good_qty),0) AS total_stock,
           COALESCE(SUM(s.good_qty * p.purchase_price),0) AS stock_val
    FROM products p
    JOIN categories c ON c.id = p.category_id
    LEFT JOIN inventory_stock s ON s.product_id = p.id
    WHERE p.id NOT IN (
        SELECT DISTINCT ii.product_id FROM sales_invoice_items ii
        JOIN sales_invoices i ON i.id = ii.invoice_id
        WHERE DATE(i.created_at) BETWEEN '{$fEsc}' AND '{$tEsc}'
    )
    GROUP BY p.id
    HAVING total_stock > 0
")->fetch_all(MYSQLI_ASSOC);

// 7. Customer & Supplier Outstanding
$custDue = $conn->query("SELECT * FROM customers WHERE balance > 0 ORDER BY balance DESC")->fetch_all(MYSQLI_ASSOC);
$supDue = $conn->query("SELECT * FROM suppliers WHERE balance > 0 ORDER BY balance DESC")->fetch_all(MYSQLI_ASSOC);

// 8. Bad Stock & Vendor Claims Summary
$badSummary = $conn->query("
    SELECT COALESCE(sup.name, 'Unassigned') AS supplier_name,
           SUM(CASE WHEN b.status='pending' THEN b.qty ELSE 0 END) AS pending_qty,
           SUM(CASE WHEN b.status='pending' THEN b.qty * b.unit_cost ELSE 0 END) AS pending_val,
           SUM(CASE WHEN b.status='replaced' THEN b.qty * b.unit_cost ELSE 0 END) AS replaced_val,
           SUM(CASE WHEN b.status='credited' THEN b.qty * b.unit_cost ELSE 0 END) AS credited_val,
           SUM(CASE WHEN b.status='written_off' THEN b.qty * b.unit_cost ELSE 0 END) AS writeoff_val
    FROM bad_stock_logs b
    LEFT JOIN suppliers sup ON sup.id = b.supplier_id
    GROUP BY b.supplier_id
")->fetch_all(MYSQLI_ASSOC);
$pendingClaimTotal = array_sum(array_column($badSummary, 'pending_val'));
?>

<!-- Filter Bar -->
<form method="GET" class="no-print card border-0 shadow-sm mb-3">
    <div class="card-body py-2 d-flex flex-wrap align-items-center gap-2 small">
        <label class="fw-semibold">From:</label>
        <input type="date" name="from" value="<?= h($from) ?>" class="form-control form-control-sm" style="width:auto;">
        <label class="fw-semibold">To:</label>
        <input type="date" name="to" value="<?= h($to) ?>" class="form-control form-control-sm" style="width:auto;">
        <?php if (empty($user['branch_id'])): ?>
            <label class="fw-semibold ms-1">Branch:</label>
            <select name="branch_id" class="form-select form-select-sm" style="width:auto;">
                <option value="0">All Branches</option>
                <?php foreach ($branches as $b): ?>
                    <option value="<?= (int)$b['id'] ?>" <?= $filterBranch === (int)$b['id'] ? 'selected' : '' ?>><?= h($b['code']) ?> - <?= h($b['name']) ?></option>
                <?php endforeach; ?>
            </select>
        <?php endif; ?>
        <button class="btn btn-sm btn-dark">Apply Filter</button>
        <button type="button" onclick="window.print()" class="btn btn-sm btn-outline-secondary ms-auto"><i class="bi bi-printer"></i> Print Report</button>
    </div>
</form>

<!-- Executive KPIs -->
<div class="row g-3 mb-4">
    <div class="col-6 col-xl">
        <div class="card border-0 shadow-sm h-100"><div class="card-body p-3">
            <div class="text-muted small fw-semibold">Total Sales</div>
            <div class="fs-5 fw-bold text-dark mt-1"><?= money($totSales) ?></div>
        </div></div>
    </div>
    <div class="col-6 col-xl">
        <div class="card border-0 shadow-sm h-100"><div class="card-body p-3">
            <div class="text-muted small fw-semibold">Gross Profit (<?= $marginPct ?>%)</div>
            <div class="fs-5 fw-bold text-success mt-1"><?= money($totGross) ?></div>
        </div></div>
    </div>
    <div class="col-6 col-xl">
        <div class="card border-0 shadow-sm h-100"><div class="card-body p-3">
            <div class="text-muted small fw-semibold">Expenses & Payroll</div>
            <div class="fs-5 fw-bold text-danger mt-1"><?= money($totExp) ?></div>
        </div></div>
    </div>
    <div class="col-6 col-xl">
        <div class="card border-0 shadow-sm h-100"><div class="card-body p-3">
            <div class="text-muted small fw-semibold">Net Profit</div>
            <div class="fs-5 fw-bold <?= $totNet >= 0 ? 'text-primary' : 'text-danger' ?> mt-1"><?= money($totNet) ?></div>
        </div></div>
    </div>
    <div class="col-12 col-xl">
        <div class="card border-0 shadow-sm border-start border-warning border-4 h-100"><div class="card-body p-3">
            <div class="text-muted small fw-semibold">Pending Bad Claims</div>
            <div class="fs-5 fw-bold text-warning-emphasis mt-1"><?= money($pendingClaimTotal) ?></div>
        </div></div>
    </div>
</div>

<!-- Charts Row -->
<div class="no-print row g-3 mb-4">
    <div class="col-lg-8">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-header bg-white fw-bold small">Daily Sales & Profit Trend</div>
            <div class="card-body"><canvas id="dailyChart" height="100"></canvas></div>
        </div>
    </div>
    <div class="col-lg-4">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-header bg-white fw-bold small">Category-wise Sales</div>
            <div class="card-body"><canvas id="catChart" height="180"></canvas></div>
        </div>
    </div>
</div>

<!-- Multi-Tab Detailed Reports -->
<ul class="no-print nav nav-tabs mb-3" id="repTabs" role="tablist">
    <li class="nav-item"><button class="nav-link active fw-semibold small" data-bs-toggle="tab" data-bs-target="#tab-pnl" type="button">Profit & Loss</button></li>
    <li class="nav-item"><button class="nav-link fw-semibold small" data-bs-toggle="tab" data-bs-target="#tab-salesmen" type="button">Salesmen Leaderboard</button></li>
    <li class="nav-item"><button class="nav-link fw-semibold small" data-bs-toggle="tab" data-bs-target="#tab-products" type="button">Product Profitability</button></li>
    <li class="nav-item"><button class="nav-link fw-semibold small" data-bs-toggle="tab" data-bs-target="#tab-stock" type="button">Low & Dead Stock</button></li>
    <li class="nav-item"><button class="nav-link fw-semibold small" data-bs-toggle="tab" data-bs-target="#tab-khata" type="button">Khata Outstanding</button></li>
    <li class="nav-item"><button class="nav-link fw-semibold small" data-bs-toggle="tab" data-bs-target="#tab-claims" type="button">Bad Stock & Claims</button></li>
</ul>

<div class="tab-content">
    <!-- Tab 1: P&L -->
    <div class="tab-pane fade show active" id="tab-pnl">
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white fw-bold">Branch-wise Profit & Loss Statement</div>
            <div class="table-responsive">
                <table class="table table-bordered align-middle mb-0 small">
                    <thead class="table-light">
                        <tr><th>Branch</th><th class="text-center">Invoices</th><th class="text-end">Sales</th><th class="text-end">COGS</th><th class="text-end">Gross Profit</th><th class="text-end">Expenses & Payroll</th><th class="text-end">Net Profit</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($pnl as $r):
                            $net = (float)$r['gross_profit'] - (float)$r['expenses'];
                        ?>
                        <tr>
                            <td class="fw-semibold"><?= h($r['code']) ?> - <?= h($r['name']) ?></td>
                            <td class="text-center"><?= (int)$r['inv_count'] ?></td>
                            <td class="text-end"><?= money($r['sales']) ?></td>
                            <td class="text-end text-muted"><?= money($r['cogs']) ?></td>
                            <td class="text-end text-success fw-semibold"><?= money($r['gross_profit']) ?></td>
                            <td class="text-end text-danger"><?= money($r['expenses']) ?></td>
                            <td class="text-end fw-bold"><?= money($net) ?></td>
                        </tr>
                        <?php endforeach; ?>
                        <tr class="table-dark fw-bold">
                            <td colspan="2">Consolidated Total</td>
                            <td class="text-end"><?= money($totSales) ?></td>
                            <td class="text-end"><?= money($totCogs) ?></td>
                            <td class="text-end"><?= money($totGross) ?></td>
                            <td class="text-end"><?= money($totExp) ?></td>
                            <td class="text-end"><?= money($totNet) ?></td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Tab 2: Salesmen -->
    <div class="tab-pane fade" id="tab-salesmen">
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white fw-bold">Salesmen Performance & Commission Breakdown</div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 small">
                    <thead class="table-light">
                        <tr><th>Salesman</th><th>Branch</th><th class="text-center">Bills</th><th class="text-end">Total Sales</th><th class="text-end">Profit</th><th>Target</th><th class="text-end">1% Comm.</th><th class="text-end">5% Bonus</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($smRows as $sm):
                            $calc = calculateSalesmanPay($sm, (float)$sm['sales'], (float)$sm['profit'], 0, $settings);
                        ?>
                        <tr>
                            <td class="fw-semibold"><?= h($sm['name']) ?></td>
                            <td><span class="badge bg-secondary"><?= h($sm['branch_code']) ?></span></td>
                            <td class="text-center"><?= (int)$sm['bills'] ?></td>
                            <td class="text-end fw-semibold"><?= money($sm['sales']) ?></td>
                            <td class="text-end text-success"><?= money($sm['profit']) ?></td>
                            <td><span class="badge <?= $calc['target_unlocked'] ? 'bg-success' : 'bg-danger' ?>"><?= $calc['progress_pct'] ?>%</span></td>
                            <td class="text-end fw-semibold"><?= money($calc['target_commission']) ?></td>
                            <td class="text-end text-primary fw-semibold"><?= money($calc['profit_bonus']) ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Tab 3: Product Profitability -->
    <div class="tab-pane fade" id="tab-products">
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white fw-bold">Product-wise Sales & Profitability</div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 small">
                    <thead class="table-light">
                        <tr><th>SKU</th><th>Product</th><th>Category</th><th class="text-center">Qty Sold</th><th class="text-end">Revenue</th><th class="text-end">Profit</th><th class="text-end">Margin %</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($prodProf as $pp):
                            $m = (float)$pp['revenue'] > 0 ? round(((float)$pp['profit'] / (float)$pp['revenue']) * 100, 1) : 0;
                        ?>
                        <tr>
                            <td class="fw-bold"><?= h($pp['sku']) ?></td>
                            <td><?= h($pp['name']) ?></td>
                            <td class="text-muted"><?= h($pp['cat_name']) ?> › <?= h($pp['sub_name']) ?></td>
                            <td class="text-center fw-semibold"><?= (int)$pp['qty_sold'] ?></td>
                            <td class="text-end"><?= money($pp['revenue']) ?></td>
                            <td class="text-end text-success fw-semibold"><?= money($pp['profit']) ?></td>
                            <td class="text-end"><?= $m ?>%</td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Tab 4: Low & Dead Stock -->
    <div class="tab-pane fade" id="tab-stock">
        <div class="row g-3">
            <div class="col-lg-6">
                <div class="card border-0 shadow-sm h-100">
                    <div class="card-header bg-white fw-bold text-danger">Low Stock Alerts</div>
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0 small">
                            <thead class="table-light"><tr><th>SKU</th><th>Product</th><th>Location</th><th class="text-end">Qty</th><th class="text-end">Min</th></tr></thead>
                            <tbody>
                                <?php if (empty($lowStock)): ?>
                                    <tr><td colspan="5" class="text-center text-muted py-3">All stock levels are healthy.</td></tr>
                                <?php else: foreach ($lowStock as $ls): ?>
                                    <tr>
                                        <td class="fw-bold"><?= h($ls['sku']) ?></td>
                                        <td><?= h($ls['name']) ?></td>
                                        <td><?= h(getLocationName($conn, $ls['location_type'], (int)$ls['location_id'])) ?></td>
                                        <td class="text-end text-danger fw-bold"><?= (int)$ls['good_qty'] ?></td>
                                        <td class="text-end"><?= (int)$ls['min_stock'] ?></td>
                                    </tr>
                                <?php endforeach; endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
            <div class="col-lg-6">
                <div class="card border-0 shadow-sm h-100">
                    <div class="card-header bg-white fw-bold">Dead Stock (0 Sales in Selected Period)</div>
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0 small">
                            <thead class="table-light"><tr><th>SKU</th><th>Product</th><th>Category</th><th class="text-end">Stock</th><th class="text-end">Blocked Value</th></tr></thead>
                            <tbody>
                                <?php if (empty($deadStock)): ?>
                                    <tr><td colspan="5" class="text-center text-muted py-3">No dead stock found.</td></tr>
                                <?php else: foreach ($deadStock as $ds): ?>
                                    <tr>
                                        <td class="fw-bold"><?= h($ds['sku']) ?></td>
                                        <td><?= h($ds['name']) ?></td>
                                        <td><?= h($ds['cat_name']) ?></td>
                                        <td class="text-end"><?= (int)$ds['total_stock'] ?></td>
                                        <td class="text-end text-danger fw-semibold"><?= money($ds['stock_val']) ?></td>
                                    </tr>
                                <?php endforeach; endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Tab 5: Khata Outstanding -->
    <div class="tab-pane fade" id="tab-khata">
        <div class="row g-3">
            <div class="col-lg-6">
                <div class="card border-0 shadow-sm h-100">
                    <div class="card-header bg-white fw-bold">Customer Receivables</div>
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0 small">
                            <thead class="table-light"><tr><th>Customer</th><th>Phone</th><th>Type</th><th class="text-end">Receivable</th></tr></thead>
                            <tbody>
                                <?php if (empty($custDue)): ?>
                                    <tr><td colspan="4" class="text-center text-muted py-3">No pending customer receivables.</td></tr>
                                <?php else: foreach ($custDue as $cd): ?>
                                    <tr>
                                        <td class="fw-semibold"><?= h($cd['name']) ?></td>
                                        <td><?= h($cd['phone']) ?></td>
                                        <td><?= ucfirst(h($cd['customer_type'])) ?></td>
                                        <td class="text-end text-primary fw-bold"><?= money($cd['balance']) ?></td>
                                    </tr>
                                <?php endforeach; endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
            <div class="col-lg-6">
                <div class="card border-0 shadow-sm h-100">
                    <div class="card-header bg-white fw-bold">Supplier Payables</div>
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0 small">
                            <thead class="table-light"><tr><th>Supplier</th><th>Phone</th><th>City</th><th class="text-end">Payable</th></tr></thead>
                            <tbody>
                                <?php if (empty($supDue)): ?>
                                    <tr><td colspan="4" class="text-center text-muted py-3">No pending supplier payables.</td></tr>
                                <?php else: foreach ($supDue as $sd): ?>
                                    <tr>
                                        <td class="fw-semibold"><?= h($sd['name']) ?></td>
                                        <td><?= h($sd['phone']) ?></td>
                                        <td><?= h($sd['city']) ?></td>
                                        <td class="text-end text-danger fw-bold"><?= money($sd['balance']) ?></td>
                                    </tr>
                                <?php endforeach; endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Tab 6: Bad Stock & Claims -->
    <div class="tab-pane fade" id="tab-claims">
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white fw-bold">Supplier-wise Bad Stock & Claim Settlement Report</div>
            <div class="table-responsive">
                <table class="table table-bordered align-middle mb-0 small">
                    <thead class="table-light">
                        <tr><th>Supplier</th><th class="text-center">Pending Qty</th><th class="text-end">Pending Value</th><th class="text-end">Replaced</th><th class="text-end">Credited</th><th class="text-end">Written Off</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($badSummary as $bs): ?>
                        <tr>
                            <td class="fw-semibold"><?= h($bs['supplier_name']) ?></td>
                            <td class="text-center fw-bold text-danger"><?= (int)$bs['pending_qty'] ?></td>
                            <td class="text-end text-danger fw-semibold"><?= money($bs['pending_val']) ?></td>
                            <td class="text-end text-success"><?= money($bs['replaced_val']) ?></td>
                            <td class="text-end text-primary"><?= money($bs['credited_val']) ?></td>
                            <td class="text-end text-muted"><?= money($bs['writeoff_val']) ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
<script>
const dailyData = <?= json_encode($dailyRows) ?>;
new Chart(document.getElementById('dailyChart'), {
    type: 'bar',
    data: {
        labels: dailyData.map(r => r.dt),
        datasets: [
            { label: 'Sales (Rs.)', data: dailyData.map(r => parseFloat(r.sales)), backgroundColor: '#111827' },
            { label: 'Profit (Rs.)', data: dailyData.map(r => parseFloat(r.profit)), backgroundColor: '#10b981' }
        ]
    },
    options: { responsive: true, plugins: { legend: { position: 'bottom' } } }
});

const catData = <?= json_encode($catRows) ?>;
new Chart(document.getElementById('catChart'), {
    type: 'doughnut',
    data: {
        labels: catData.map(r => r.cat_name),
        datasets: [{
            data: catData.map(r => parseFloat(r.sales)),
            backgroundColor: ['#f59e0b', '#111827', '#3b82f6', '#10b981']
        }]
    },
    options: { responsive: true, plugins: { legend: { position: 'bottom' } } }
});
</script>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
