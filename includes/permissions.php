<?php
/**
 * Role-Based & Per-User Page/Feature Access Control (RBAC)
 */

function getAllModulesList(): array
{
    return [
        'dashboard'  => 'Dashboard',
        'pos'        => 'POS & Billing',
        'sales'      => 'Sales History & Returns',
        'products'   => 'Products & Catalog',
        'categories' => 'Categories',
        'transfers'  => 'Stock Transfers',
        'purchases'  => 'Purchases & GRN',
        'salesmen'   => 'Salesmen & Rules',
        'payroll'    => 'Payroll & Slips',
        'bad-stock'  => 'Bad Stock & Claims',
        'accounting' => 'Accounting & Khata',
        'accounts'   => 'Cash & Bank Accounts',
        'expenses'   => 'Expenses',
        'payments'   => 'Payments & Receipts',
        'reports'    => 'Reports & P&L',
        'branches'   => 'Branches',
        'warehouses' => 'Warehouses',
        'users'      => 'Users & Roles',
        'settings'   => 'Business Settings',
    ];
}

function getRolePermissionsMap(): array
{
    return [
        ROLE_OWNER => array_keys(getAllModulesList()),
        ROLE_BRANCH_MANAGER => [
            'dashboard', 'pos', 'sales', 'products', 'categories', 'transfers',
            'purchases', 'salesmen', 'payroll', 'bad-stock', 'accounting', 'accounts', 'expenses', 'payments', 'reports'
        ],
        ROLE_WAREHOUSE_MANAGER => [
            'dashboard', 'products', 'categories', 'transfers', 'purchases', 'bad-stock'
        ],
        ROLE_CASHIER => [
            'pos', 'sales'
        ],
        ROLE_SALESMAN => [
            'pos', 'sales', 'salesmen', 'payroll'
        ],
        ROLE_ACCOUNTANT => [
            'dashboard', 'sales', 'purchases', 'payroll', 'accounting', 'accounts', 'expenses', 'payments', 'reports'
        ],
    ];
}

function getUserEffectivePermissions(int $userId, int $roleId): array
{
    static $cache = [];
    if (isset($cache[$userId])) {
        return $cache[$userId];
    }

    $conn = getDB();
    $uRow = $conn->query("SELECT has_custom_permissions FROM users WHERE id = {$userId}")->fetch_assoc();
    $hasCustom = !empty($uRow['has_custom_permissions']);

    if ($hasCustom) {
        $rows = $conn->query("SELECT * FROM user_permissions WHERE user_id = {$userId}")->fetch_all(MYSQLI_ASSOC);
        $perms = [];
        foreach ($rows as $r) {
            $perms[$r['module_key']] = [
                'view'   => (bool)$r['can_view'],
                'create' => (bool)$r['can_create'],
                'edit'   => (bool)$r['can_edit'],
                'delete' => (bool)$r['can_delete'],
                'print'  => (bool)$r['can_print'],
            ];
        }
        $cache[$userId] = $perms;
        return $perms;
    }

    // Default Role-based permissions
    $map = getRolePermissionsMap();
    $allowed = $map[$roleId] ?? [];
    $isManagerOrOwner = in_array($roleId, [ROLE_OWNER, ROLE_BRANCH_MANAGER, ROLE_ACCOUNTANT], true);
    $perms = [];
    foreach ($allowed as $mod) {
        $perms[$mod] = [
            'view'   => true,
            'create' => true,
            'edit'   => $isManagerOrOwner || $roleId === ROLE_WAREHOUSE_MANAGER,
            'delete' => in_array($roleId, [ROLE_OWNER, ROLE_BRANCH_MANAGER], true),
            'print'  => true,
        ];
    }
    $cache[$userId] = $perms;
    return $perms;
}

function canAccess(string $module): bool
{
    $user = currentUser();
    if (!$user) return false;
    $perms = getUserEffectivePermissions((int)($user['id'] ?? 0), (int)$user['role_id']);
    return !empty($perms[$module]['view']);
}

function canFeature(string $module, string $action): bool
{
    $user = currentUser();
    if (!$user) return false;
    $perms = getUserEffectivePermissions((int)($user['id'] ?? 0), (int)$user['role_id']);
    return !empty($perms[$module][$action]);
}

function defaultHomeUrl(): string
{
    $user = currentUser();
    if (!$user) return BASE_URL . '/login.php';
    if (canAccess('pos') && !canAccess('dashboard')) {
        return BASE_URL . '/modules/pos/index.php';
    }
    if (canAccess('dashboard')) {
        return BASE_URL . '/dashboard.php';
    }
    foreach (array_keys(getAllModulesList()) as $mod) {
        if (canAccess($mod)) {
            $paths = [
                'pos' => '/modules/pos/index.php',
                'sales' => '/modules/sales/index.php',
                'products' => '/modules/products/index.php',
                'categories' => '/modules/categories/index.php',
                'transfers' => '/modules/transfers/index.php',
                'purchases' => '/modules/purchases/index.php',
                'salesmen' => '/modules/salesmen/index.php',
                'payroll' => '/modules/payroll/index.php',
                'bad-stock' => '/modules/bad-stock/index.php',
                'accounting' => '/modules/accounting/index.php',
                'accounts' => '/modules/accounts/index.php',
                'expenses' => '/modules/expenses/index.php',
                'payments' => '/modules/payments/index.php',
                'reports' => '/modules/reports/index.php',
                'branches' => '/modules/branches/index.php',
                'warehouses' => '/modules/warehouses/index.php',
                'users' => '/modules/users/index.php',
                'settings' => '/modules/settings/index.php',
            ];
            if (isset($paths[$mod])) return BASE_URL . $paths[$mod];
        }
    }
    return BASE_URL . '/logout.php';
}

function requirePermission(string $module): void
{
    requireLogin();
    if (!canAccess($module)) {
        if (function_exists('setFlash')) {
            setFlash('error', 'Access Denied: You do not have permission to access that module.');
        }
        header('Location: ' . defaultHomeUrl());
        exit;
    }
}
