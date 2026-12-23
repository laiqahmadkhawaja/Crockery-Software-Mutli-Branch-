<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';
requirePermission('dashboard');

$pageTitle = 'Owner Dashboard';
require_once __DIR__ . '/includes/header.php';

$whereBranch = $activeBranchId > 0 ? " WHERE branch_id = " . (int)$activeBranchId : "";
$salesStats = $conn->query("SELECT COALESCE(SUM(total_amount),0) AS total_sales, COALESCE(SUM(total_profit),0) AS total_profit, COUNT(*) AS inv_count FROM sales_invoices" . $whereBranch)->fetch_assoc();

$stockWhere = $activeBranchId > 0 ? " WHERE s.location_type='branch' AND s.location_id=" . (int)$activeBranchId : "";
$stockStats = $conn->query("SELECT COALESCE(SUM(s.good_qty * p.purchase_price),0) AS good_val, COALESCE(SUM(s.good_qty),0) AS good_qty, COALESCE(SUM(s.in_transit_qty),0) AS transit_qty FROM inventory_stock s JOIN products p ON p.id = s.product_id" . $stockWhere)->fetch_assoc();

$badWhere = $activeBranchId > 0 ? " AND location_type='branch' AND location_id=" . (int)$activeBranchId : "";
$badStats = $conn->query("SELECT COALESCE(SUM(qty),0) AS bad_qty, COALESCE(SUM(qty * unit_cost),0) AS bad_val FROM bad_stock_logs WHERE status='pending'" . $badWhere)->fetch_assoc();

$settings = getCommissionSettings($conn);
$smWhere = $activeBranchId > 0 ? " WHERE s.branch_id = " . (int)$activeBranchId : "";
$salesmen = $conn->query("
    SELECT s.*, b.code AS branch_code,
           COALESCE(SUM(i.total_amount),0) AS total_sales,
           COALESCE(SUM(i.total_profit),0) AS total_profit,
           COALESCE((SELECT SUM(a.amount) FROM salesmen_advances a WHERE a.salesman_id = s.id AND a.is_settled = 0), 0) AS advances
    FROM salesmen s
    JOIN branches b ON b.id = s.branch_id
    LEFT JOIN sales_invoices i ON i.salesman_id = s.id
    {$smWhere}
    GROUP BY s.id
    ORDER BY total_sales DESC
    LIMIT 6
")->fetch_all(MYSQLI_ASSOC);

// Chart.js Data: Branch Sales
$branchChartRows = $conn->query("
    SELECT b.code, b.name, COALESCE(SUM(i.total_amount),0) AS sales, COALESCE(SUM(i.total_profit),0) AS profit
    FROM branches b
    LEFT JOIN sales_invoices i ON i.branch_id = b.id
    WHERE b.is_active = 1
    GROUP BY b.id
")->fetch_all(MYSQLI_ASSOC);
?>

<div class="row g-3 mb-4">
    <div class="col-6 col-xl-3">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-body">
                <div class="text-muted small text-uppercase fw-semibold">Total Sales</div>
                <div class="fs-4 fw-bold text-dark mt-1"><?= money($salesStats['total_sales']) ?></div>
                <div class="small text-success mt-1"><?= (int)$salesStats['inv_count'] ?> Invoices</div>
            </div>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-body">
                <div class="text-muted small text-uppercase fw-semibold">Gross Profit</div>
                <div class="fs-4 fw-bold text-success mt-1"><?= money($salesStats['total_profit']) ?></div>
                <div class="small text-muted mt-1">Server-verified margin</div>
            </div>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-body">
                <div class="text-muted small text-uppercase fw-semibold">Inventory Value</div>
                <div class="fs-4 fw-bold text-dark mt-1"><?= money($stockStats['good_val']) ?></div>
                <div class="small text-muted mt-1"><?= (int)$stockStats['good_qty'] ?> units (<?= (int)$stockStats['transit_qty'] ?> in-transit)</div>
            </div>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="card border-0 shadow-sm border-start border-danger border-4 h-100">
            <div class="card-body">
                <div class="text-muted small text-uppercase fw-semibold">Pending Claims</div>
                <div class="fs-4 fw-bold text-danger mt-1"><?= money($badStats['bad_val']) ?></div>
                <div class="small text-muted mt-1"><?= (int)$badStats['bad_qty'] ?> damaged items</div>
            </div>
        </div>
    </div>
</div>

<div class="row g-3">
    <div class="col-lg-7">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-header bg-white d-flex justify-content-between align-items-center py-3">
                <h6 class="mb-0 fw-bold">Salesmen Performance & Commission</h6>
                <a href="<?= BASE_URL ?>/modules/salesmen/index.php" class="btn btn-sm btn-outline-dark">View All</a>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 small">
                    <thead class="table-light">
                        <tr>
                            <th>Salesman</th>
                            <th>Branch</th>
                            <th class="text-end">Sales</th>
                            <th>Target</th>
                            <th class="text-end">Comm.</th>
                            <th class="text-end">Profit Bonus</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($salesmen as $sm):
                            $calc = calculateSalesmanPay($sm, (float)$sm['total_sales'], (float)$sm['total_profit'], (float)$sm['advances'], $settings);
                        ?>
                        <tr>
                            <td class="fw-semibold"><?= h($sm['name']) ?></td>
                            <td><span class="badge bg-secondary"><?= h($sm['branch_code']) ?></span></td>
                            <td class="text-end"><?= money($sm['total_sales']) ?></td>
                            <td>
                                <span class="badge <?= $calc['target_unlocked'] ? 'bg-success' : 'bg-danger' ?>">
                                    <?= $calc['progress_pct'] ?>%
                                </span>
                            </td>
                            <td class="text-end fw-semibold"><?= money($calc['target_commission']) ?></td>
                            <td class="text-end text-primary fw-semibold"><?= money($calc['profit_bonus']) ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="col-lg-5">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-header bg-white py-3">
                <h6 class="mb-0 fw-bold">Branch-wise Sales & Profit</h6>
            </div>
            <div class="card-body">
                <canvas id="branchChart" height="200"></canvas>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
<script>
const branchData = <?= json_encode($branchChartRows) ?>;
new Chart(document.getElementById('branchChart'), {
    type: 'bar',
    data: {
        labels: branchData.map(r => r.code + ' (' + r.name + ')'),
        datasets: [
            { label: 'Sales (Rs.)', data: branchData.map(r => parseFloat(r.sales)), backgroundColor: '#111827' },
            { label: 'Profit (Rs.)', data: branchData.map(r => parseFloat(r.profit)), backgroundColor: '#f59e0b' }
        ]
    },
    options: { responsive: true, plugins: { legend: { position: 'bottom' } } }
});
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>
