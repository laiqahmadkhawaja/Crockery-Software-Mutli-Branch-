<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/csrf.php';
require_once __DIR__ . '/../includes/functions.php';

header('Content-Type: application/json');

if (!currentUser() || !canAccess('pos')) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'Unauthorized']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Method not allowed']);
    exit;
}

$token = $_POST['csrf_token'] ?? '';
if (!hash_equals(csrfToken(), $token)) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'Invalid CSRF token']);
    exit;
}

$name = trim($_POST['name'] ?? '');
$phone = trim($_POST['phone'] ?? '');
$type = ($_POST['customer_type'] ?? 'retail') === 'wholesale' ? 'wholesale' : 'retail';

if ($name === '') {
    echo json_encode(['ok' => false, 'error' => 'Customer name is required.']);
    exit;
}

$conn = getDB();
$user = currentUser();
$branchId = !empty($user['branch_id']) ? (int)$user['branch_id'] : (!empty($_SESSION['active_branch_id']) ? (int)$_SESSION['active_branch_id'] : null);
$stmt = $conn->prepare("INSERT INTO customers (name, phone, customer_type, branch_id, balance, is_active) VALUES (?, ?, ?, ?, 0.00, 1)");
$stmt->bind_param('sssi', $name, $phone, $type, $branchId);
$stmt->execute();
$newId = (int)$conn->insert_id;
$stmt->close();

echo json_encode([
    'ok' => true,
    'id' => $newId,
    'name' => $name,
    'phone' => $phone,
    'label' => $name . ($phone !== '' ? ' (' . $phone . ')' : ''),
]);
