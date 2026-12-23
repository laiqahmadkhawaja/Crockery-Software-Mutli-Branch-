<?php
$uri = $_SERVER['REQUEST_URI'];
$menu = [
    ['perm' => 'dashboard',  'url' => BASE_URL . '/dashboard.php', 'label' => 'Dashboard', 'icon' => 'bi-speedometer2'],
    ['perm' => 'pos',        'url' => BASE_URL . '/modules/pos/index.php', 'label' => 'POS & Billing', 'icon' => 'bi-receipt'],
    ['perm' => 'sales',      'url' => BASE_URL . '/modules/sales/index.php', 'label' => 'Sales History', 'icon' => 'bi-clock-history'],
    ['perm' => 'products',   'url' => BASE_URL . '/modules/products/index.php', 'label' => 'Products & Catalog', 'icon' => 'bi-box-seam'],
    ['perm' => 'categories', 'url' => BASE_URL . '/modules/categories/index.php', 'label' => 'Categories', 'icon' => 'bi-tags'],
    ['perm' => 'transfers',  'url' => BASE_URL . '/modules/transfers/index.php', 'label' => 'Stock Transfers', 'icon' => 'bi-truck'],
    ['perm' => 'purchases',  'url' => BASE_URL . '/modules/purchases/index.php', 'label' => 'Purchases & GRN', 'icon' => 'bi-cart-plus'],
    ['perm' => 'salesmen',   'url' => BASE_URL . '/modules/salesmen/index.php', 'label' => 'Salesmen & Rules', 'icon' => 'bi-people'],
    ['perm' => 'payroll',    'url' => BASE_URL . '/modules/payroll/index.php', 'label' => 'Payroll & Slips', 'icon' => 'bi-cash-stack'],
    ['perm' => 'bad-stock',  'url' => BASE_URL . '/modules/bad-stock/index.php', 'label' => 'Bad Stock & Claims', 'icon' => 'bi-exclamation-triangle'],
    ['perm' => 'accounting', 'url' => BASE_URL . '/modules/accounting/index.php', 'label' => 'Accounting & Khata', 'icon' => 'bi-journal-text'],
    ['perm' => 'accounts',   'url' => BASE_URL . '/modules/accounts/index.php', 'label' => 'Cash & Bank Accounts', 'icon' => 'bi-bank'],
    ['perm' => 'expenses',   'url' => BASE_URL . '/modules/expenses/index.php', 'label' => 'Expenses', 'icon' => 'bi-wallet2'],
    ['perm' => 'payments',   'url' => BASE_URL . '/modules/payments/index.php', 'label' => 'Payments & Receipts', 'icon' => 'bi-credit-card'],
    ['perm' => 'reports',    'url' => BASE_URL . '/modules/reports/index.php', 'label' => 'Reports & P&L', 'icon' => 'bi-graph-up'],
    ['perm' => 'branches',   'url' => BASE_URL . '/modules/branches/index.php', 'label' => 'Branches', 'icon' => 'bi-shop'],
    ['perm' => 'warehouses', 'url' => BASE_URL . '/modules/warehouses/index.php', 'label' => 'Warehouses', 'icon' => 'bi-building'],
    ['perm' => 'users',      'url' => BASE_URL . '/modules/users/index.php', 'label' => 'Users & Roles', 'icon' => 'bi-shield-lock'],
    ['perm' => 'settings',   'url' => BASE_URL . '/modules/settings/index.php', 'label' => 'Business Settings', 'icon' => 'bi-gear'],
];
$bizSidebar = getBusinessSettings($conn);
?>
<aside class="no-print erp-sidebar p-3 d-flex flex-column">
    <div class="d-flex align-items-center justify-content-between pb-3 mb-3 border-bottom border-secondary">
        <div>
            <div class="fw-bold text-white"><?= h($bizSidebar['business_name']) ?></div>
            <div class="text-secondary" style="font-size: 0.72rem;"><?= h($bizSidebar['tagline']) ?></div>
        </div>
        <button class="btn btn-sm btn-outline-light d-lg-none" type="button" data-bs-toggle="collapse" data-bs-target="#erpNav">
            <i class="bi bi-list"></i>
        </button>
    </div>
    <div class="collapse d-lg-block flex-grow-1" id="erpNav">
        <ul class="nav flex-column gap-1">
            <?php foreach ($menu as $m):
                if (!canAccess($m['perm'])) continue;
                $active = str_contains($uri, str_replace(BASE_URL, '', $m['url']));
            ?>
                <li class="nav-item">
                    <a href="<?= $m['url'] ?>" class="nav-link <?= $active ? 'active' : '' ?>">
                        <i class="bi <?= $m['icon'] ?>"></i>
                        <span><?= h($m['label']) ?></span>
                    </a>
                </li>
            <?php endforeach; ?>
        </ul>
    </div>
    <div class="d-none d-lg-block pt-3 mt-3 border-top border-secondary small text-secondary">
        <div class="text-light fw-semibold"><?= h(currentUser()['name'] ?? 'Admin') ?></div>
        <div style="font-size: 0.72rem;"><?= h(currentUser()['role_name'] ?? 'Owner') ?></div>
    </div>
</aside>
