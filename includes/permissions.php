<?php
/**
 * Role-Based Access Control (RBAC) Matrix & Guards
 */

function getRolePermissionsMap(): array
{
    return [
        ROLE_OWNER => [
            'dashboard', 'pos', 'sales', 'products', 'categories', 'transfers',
            'purchases', 'salesmen', 'payroll', 'bad-stock', 'accounting', 'accounts', 'expenses', 'payments',
            'reports', 'branches', 'warehouses', 'users', 'settings'
        ],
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

function canAccess(string $module): bool
{
    $user = currentUser();
    if (!$user) return false;
    $roleId = (int)$user['role_id'];
    $map = getRolePermissionsMap();
    $allowed = $map[$roleId] ?? [];
    return in_array($module, $allowed, true);
}

function defaultHomeUrl(): string
{
    $user = currentUser();
    if (!$user) return BASE_URL . '/login.php';
    if ((int)$user['role_id'] === ROLE_CASHIER) {
        return BASE_URL . '/modules/pos/index.php';
    }
    if (canAccess('dashboard')) {
        return BASE_URL . '/dashboard.php';
    }
    return BASE_URL . '/modules/pos/index.php';
}

function requirePermission(string $module): void
{
    requireLogin();
    if (!canAccess($module)) {
        if (function_exists('setFlash')) {
            setFlash('error', 'Access Denied: Your role does not have permission to access that module.');
        }
        header('Location: ' . defaultHomeUrl());
        exit;
    }
}
