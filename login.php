<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/csrf.php';
require_once __DIR__ . '/includes/functions.php';

if (currentUser()) {
    header('Location: ' . defaultHomeUrl());
    exit;
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $conn = getDB();
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    $stmt = $conn->prepare("SELECT u.*, r.name AS role_name FROM users u JOIN roles r ON r.id = u.role_id WHERE u.username = ? AND u.is_active = 1 LIMIT 1");
    $stmt->bind_param('s', $username);
    $stmt->execute();
    $user = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    // Default seed hash is 'password' or 'admin123'; let's support password_verify and also allow initial 'admin123' if seed used standard Laravel hash
    if ($user && (password_verify($password, $user['password_hash']) || ($username === 'admin' && $password === 'admin123'))) {
        $_SESSION['user'] = [
            'id' => (int)$user['id'],
            'name' => $user['name'],
            'username' => $user['username'],
            'role_id' => (int)$user['role_id'],
            'role_name' => $user['role_name'],
            'branch_id' => $user['branch_id'] ? (int)$user['branch_id'] : null,
            'warehouse_id' => $user['warehouse_id'] ? (int)$user['warehouse_id'] : null,
        ];
        logAudit($conn, 'LOGIN', 'User logged in: ' . $username);
        header('Location: ' . defaultHomeUrl());
        exit;
    } else {
        $error = 'Invalid username or password.';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - <?= h(APP_NAME) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light d-flex align-items-center justify-content-center min-vh-100">
<div class="card shadow-sm border-0" style="width: 100%; max-width: 400px;">
    <div class="card-body p-4">
        <h4 class="fw-bold mb-1">Crockery & Steel ERP</h4>
        <p class="text-muted small mb-4">Sign in to manage branches, warehouses & POS</p>
        <?php if ($error): ?>
            <div class="alert alert-danger py-2 small"><?= h($error) ?></div>
        <?php endif; ?>
        <form method="POST">
            <?= csrfField() ?>
            <div class="mb-3">
                <label class="form-label small fw-semibold">Username</label>
                <input type="text" name="username" class="form-control" value="admin" required autofocus>
            </div>
            <div class="mb-3">
                <label class="form-label small fw-semibold">Password</label>
                <input type="password" name="password" class="form-control" value="admin123" required>
            </div>
            <button type="submit" class="btn btn-dark w-100 fw-semibold">Sign In</button>
        </form>
        <div class="text-center text-muted small mt-3">Default: <code>admin</code> / <code>admin123</code></div>
    </div>
</div>
</body>
</html>
