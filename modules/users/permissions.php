<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/csrf.php';
require_once __DIR__ . '/../../includes/functions.php';
requirePermission('users');

$conn = getDB();
$targetUserId = (int)($_GET['id'] ?? 0);
$allModules = getAllModulesList();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $targetUserId = (int)($_POST['user_id'] ?? 0);
    $action = $_POST['action'] ?? '';

    if ($action === 'reset_default') {
        $conn->query("DELETE FROM user_permissions WHERE user_id = {$targetUserId}");
        $conn->query("UPDATE users SET has_custom_permissions = 0 WHERE id = {$targetUserId}");
        logAudit($conn, 'RESET_USER_PERMS', "Reset user #{$targetUserId} to role default permissions");
        setFlash('success', 'User permissions reset to Role Default.');
    } elseif ($action === 'save_custom') {
        $posted = $_POST['perms'] ?? [];
        $conn->begin_transaction();
        try {
            $conn->query("DELETE FROM user_permissions WHERE user_id = {$targetUserId}");
            $ins = $conn->prepare("INSERT INTO user_permissions (user_id, module_key, can_view, can_create, can_edit, can_delete, can_print) VALUES (?, ?, ?, ?, ?, ?, ?)");
            foreach (array_keys($allModules) as $modKey) {
                $p = $posted[$modKey] ?? [];
                $v = isset($p['view']) ? 1 : 0;
                $c = isset($p['create']) ? 1 : 0;
                $e = isset($p['edit']) ? 1 : 0;
                $d = isset($p['delete']) ? 1 : 0;
                $pr = isset($p['print']) ? 1 : 0;
                if ($v || $c || $e || $d || $pr) {
                    if (!$v) $v = 1; // Any feature permission implies view access
                    $ins->bind_param('isiiiii', $targetUserId, $modKey, $v, $c, $e, $d, $pr);
                    $ins->execute();
                }
            }
            $ins->close();
            $conn->query("UPDATE users SET has_custom_permissions = 1 WHERE id = {$targetUserId}");
            logAudit($conn, 'UPDATE_USER_PERMS', "Saved custom page & feature permissions for user #{$targetUserId}");
            $conn->commit();
            setFlash('success', 'Custom page & feature permissions saved.');
        } catch (Throwable $e) {
            $conn->rollback();
            setFlash('error', $e->getMessage());
        }
    }
    header('Location: permissions.php?id=' . $targetUserId);
    exit;
}

$targetUser = $conn->query("SELECT u.*, r.name AS role_name FROM users u JOIN roles r ON r.id = u.role_id WHERE u.id = {$targetUserId}")->fetch_assoc();
if (!$targetUser) {
    setFlash('error', 'User not found.');
    header('Location: index.php');
    exit;
}

$currentPerms = getUserEffectivePermissions($targetUserId, (int)$targetUser['role_id']);

$pageTitle = 'User Permissions - ' . $targetUser['name'];
require_once __DIR__ . '/../../includes/header.php';
?>

<div class="card border-0 shadow-sm">
    <div class="card-header bg-white d-flex flex-wrap justify-content-between align-items-center gap-2 py-3">
        <div>
            <h6 class="mb-0 fw-bold">
                <?= h($targetUser['name']) ?> (<code><?= h($targetUser['username']) ?></code>)
                <span class="badge bg-secondary ms-1"><?= h($targetUser['role_name']) ?></span>
                <?php if ($targetUser['has_custom_permissions']): ?>
                    <span class="badge bg-warning text-dark ms-1">Custom Assigned</span>
                <?php else: ?>
                    <span class="badge bg-light text-dark border ms-1">Role Default</span>
                <?php endif; ?>
            </h6>
        </div>
        <div class="d-flex gap-2">
            <a href="index.php" class="btn btn-sm btn-outline-secondary">← Back to Users</a>
            <form method="POST" class="d-inline" onsubmit="return confirm('Reset to role default permissions?')">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="reset_default">
                <input type="hidden" name="user_id" value="<?= $targetUserId ?>">
                <button class="btn btn-sm btn-outline-danger">Reset to Role Default</button>
            </form>
        </div>
    </div>

    <div class="card-body">
        <form method="POST">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="save_custom">
            <input type="hidden" name="user_id" value="<?= $targetUserId ?>">

            <div class="d-flex justify-content-end gap-2 mb-2">
                <button type="button" onclick="toggleAll(true)" class="btn btn-sm btn-outline-dark">Select All</button>
                <button type="button" onclick="toggleAll(false)" class="btn btn-sm btn-outline-secondary">Unselect All</button>
            </div>

            <div class="table-responsive">
                <table class="table table-bordered table-hover align-middle small mb-3">
                    <thead class="table-light">
                        <tr>
                            <th>Module / Page</th>
                            <th class="text-center" style="width:110px;">View Page</th>
                            <th class="text-center" style="width:110px;">Create / Add</th>
                            <th class="text-center" style="width:110px;">Edit</th>
                            <th class="text-center" style="width:110px;">Delete / Void</th>
                            <th class="text-center" style="width:110px;">Print</th>
                            <th class="text-center" style="width:90px;">Row</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($allModules as $key => $label):
                            $p = $currentPerms[$key] ?? ['view'=>false,'create'=>false,'edit'=>false,'delete'=>false,'print'=>false];
                        ?>
                        <tr class="perm-row">
                            <td class="fw-semibold"><?= h($label) ?></td>
                            <?php foreach (['view','create','edit','delete','print'] as $act): ?>
                            <td class="text-center">
                                <input class="form-check-input perm-cb" type="checkbox" name="perms[<?= h($key) ?>][<?= $act ?>]" <?= !empty($p[$act]) ? 'checked' : '' ?>>
                            </td>
                            <?php endforeach; ?>
                            <td class="text-center">
                                <button type="button" onclick="toggleRow(this)" class="btn btn-sm btn-light border py-0 px-2" style="font-size:0.72rem;">Toggle</button>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <button type="submit" class="btn btn-primary btn-sm px-4 fw-semibold">Save Custom Permissions</button>
        </form>
    </div>
</div>

<script>
function toggleAll(checked) {
    document.querySelectorAll('.perm-cb').forEach(cb => cb.checked = checked);
}
function toggleRow(btn) {
    const row = btn.closest('.perm-row');
    const cbs = row.querySelectorAll('.perm-cb');
    const allChecked = Array.from(cbs).every(cb => cb.checked);
    cbs.forEach(cb => cb.checked = !allChecked);
}
</script>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
