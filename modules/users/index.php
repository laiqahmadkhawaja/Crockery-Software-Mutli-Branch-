<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/csrf.php';
require_once __DIR__ . '/../../includes/functions.php';
requirePermission('users');

$conn = getDB();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $name = trim($_POST['name'] ?? '');
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    $roleId = (int)($_POST['role_id'] ?? 4);
    $branchId = !empty($_POST['branch_id']) ? (int)$_POST['branch_id'] : null;

    if ($name !== '' && $username !== '' && $password !== '') {
        $hash = password_hash($password, PASSWORD_DEFAULT);
        $stmt = $conn->prepare("INSERT INTO users (name, username, password_hash, role_id, branch_id) VALUES (?, ?, ?, ?, ?)");
        $stmt->bind_param('sssii', $name, $username, $hash, $roleId, $branchId);
        $stmt->execute();
        $stmt->close();
        setFlash('success', "User '{$username}' created.");
    }
    header('Location: index.php');
    exit;
}

$pageTitle = 'Users & Role Permissions';
require_once __DIR__ . '/../../includes/header.php';
$roles = $conn->query("SELECT * FROM roles ORDER BY id")->fetch_all(MYSQLI_ASSOC);
$users = $conn->query("SELECT u.*, r.name AS role_name, b.code AS branch_code FROM users u JOIN roles r ON r.id = u.role_id LEFT JOIN branches b ON b.id = u.branch_id ORDER BY u.id")->fetch_all(MYSQLI_ASSOC);
?>
<div class="row g-3">
    <div class="col-lg-4">
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white fw-bold">Create User</div>
            <div class="card-body">
                <form method="POST" class="small">
                    <?= csrfField() ?>
                    <div class="mb-2"><label class="form-label fw-semibold">Full Name *</label><input type="text" name="name" class="form-control form-control-sm" required></div>
                    <div class="mb-2"><label class="form-label fw-semibold">Username *</label><input type="text" name="username" class="form-control form-control-sm" required></div>
                    <div class="mb-2"><label class="form-label fw-semibold">Password *</label><input type="password" name="password" class="form-control form-control-sm" required></div>
                    <div class="mb-2">
                        <label class="form-label fw-semibold">Role *</label>
                        <select name="role_id" class="form-select form-select-sm">
                            <?php foreach ($roles as $r): ?>
                                <option value="<?= (int)$r['id'] ?>"><?= h($r['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Assigned Branch (Optional)</label>
                        <select name="branch_id" class="form-select form-select-sm">
                            <option value="">All Branches (Head Office)</option>
                            <?php foreach ($branches as $b): ?>
                                <option value="<?= (int)$b['id'] ?>"><?= h($b['code']) ?> - <?= h($b['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <button class="btn btn-dark btn-sm w-100">Create User</button>
                </form>
            </div>
        </div>
    </div>
    <div class="col-lg-8">
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white fw-bold">System Users</div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 small">
                    <thead class="table-light"><tr><th>Name</th><th>Username</th><th>Role</th><th>Branch</th><th>Access</th><th class="text-end">Action</th></tr></thead>
                    <tbody>
                        <?php foreach ($users as $u): ?>
                        <tr>
                            <td class="fw-semibold"><?= h($u['name']) ?></td>
                            <td><code><?= h($u['username']) ?></code></td>
                            <td><?= h($u['role_name']) ?></td>
                            <td><?= h($u['branch_code'] ?? 'All') ?></td>
                            <td>
                                <span class="badge <?= $u['has_custom_permissions'] ? 'bg-warning text-dark' : 'bg-light text-dark border' ?>">
                                    <?= $u['has_custom_permissions'] ? 'Custom' : 'Role Default' ?>
                                </span>
                            </td>
                            <td class="text-end">
                                <a href="permissions.php?id=<?= (int)$u['id'] ?>" class="btn btn-sm btn-outline-dark py-0 px-2">Permissions</a>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
<?php include __DIR__ . '/../../includes/footer.php'; ?>
