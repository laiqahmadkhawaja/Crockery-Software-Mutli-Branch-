<?php
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/constants.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/permissions.php';

function currentUser(): ?array
{
    return $_SESSION['user'] ?? null;
}

function requireLogin(): void
{
    if (!currentUser()) {
        header('Location: ' . BASE_URL . '/login.php');
        exit;
    }
}

function hasRole(array $allowedRoles): bool
{
    $user = currentUser();
    if (!$user) return false;
    return in_array((int)$user['role_id'], $allowedRoles, true);
}

function logAudit(mysqli $conn, string $action, string $details = ''): void
{
    $uid = currentUser()['id'] ?? null;
    $stmt = $conn->prepare("INSERT INTO audit_logs (user_id, action, details) VALUES (?, ?, ?)");
    $stmt->bind_param('iss', $uid, $action, $details);
    $stmt->execute();
    $stmt->close();
}
