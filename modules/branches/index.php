<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/csrf.php';
require_once __DIR__ . '/../../includes/functions.php';
requirePermission('branches');

$conn = getDB();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = $_POST['action'] ?? '';
    if ($action === 'save') {
        $id = (int)($_POST['id'] ?? 0);
        $name = trim($_POST['name'] ?? '');
        $code = strtoupper(trim($_POST['code'] ?? ''));
        $address = trim($_POST['address'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        $active = isset($_POST['is_active']) ? 1 : 0;

        if ($name !== '' && $code !== '') {
            if ($id > 0) {
                $stmt = $conn->prepare("UPDATE branches SET name=?, code=?, address=?, phone=?, is_active=? WHERE id=?");
                $stmt->bind_param('ssssii', $name, $code, $address, $phone, $active, $id);
                $stmt->execute();
                $stmt->close();
                setFlash('success', "Branch '{$name}' updated.");
            } else {
                $totalBranches = (int)$conn->query("SELECT COUNT(*) FROM branches")->fetch_row()[0];
                if ($totalBranches >= MAX_BRANCHES) {
                    setFlash('error', 'Branch limit reached (Max ' . MAX_BRANCHES . ' branches). Contact support to add more branches.');
                } else {
                    $stmt = $conn->prepare("INSERT INTO branches (name, code, address, phone, is_active) VALUES (?, ?, ?, ?, 1)");
                    $stmt->bind_param('ssss', $name, $code, $address, $phone);
                    $stmt->execute();
                    $stmt->close();
                    setFlash('success', "Branch '{$name}' created.");
                }
            }
        }
    } elseif ($action === 'toggle') {
        $id = (int)($_POST['id'] ?? 0);
        $conn->query("UPDATE branches SET is_active = IF(is_active=1, 0, 1) WHERE id = " . $id);
        setFlash('success', 'Branch status updated.');
    }
    header('Location: index.php');
    exit;
}

$editRow = null;
if (isset($_GET['edit'])) {
    $stmt = $conn->prepare("SELECT * FROM branches WHERE id = ?");
    $eid = (int)$_GET['edit'];
    $stmt->bind_param('i', $eid);
    $stmt->execute();
    $editRow = $stmt->get_result()->fetch_assoc();
    $stmt->close();
}

$pageTitle = 'Branches Management';
require_once __DIR__ . '/../../includes/header.php';
$rows = $conn->query("SELECT b.*, (SELECT COUNT(*) FROM salesmen s WHERE s.branch_id = b.id) AS staff_count FROM branches b ORDER BY b.id")->fetch_all(MYSQLI_ASSOC);
$branchCount = count($rows);
?>
<div class="row g-3">
    <div class="col-lg-4">
        <?php if ($editRow || $branchCount < MAX_BRANCHES): ?>
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white fw-bold"><?= $editRow ? 'Edit Branch' : 'Add New Branch' ?></div>
            <div class="card-body">
                <form method="POST">
                    <?= csrfField() ?>
                    <input type="hidden" name="action" value="save">
                    <input type="hidden" name="id" value="<?= (int)($editRow['id'] ?? 0) ?>">
                    <div class="mb-2">
                        <label class="form-label small fw-semibold">Branch Code *</label>
                        <input type="text" name="code" class="form-control form-control-sm" required value="<?= h($editRow['code'] ?? '') ?>" placeholder="BR-03">
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-semibold">Branch Name *</label>
                        <input type="text" name="name" class="form-control form-control-sm" required value="<?= h($editRow['name'] ?? '') ?>">
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-semibold">Phone</label>
                        <input type="text" name="phone" class="form-control form-control-sm" value="<?= h($editRow['phone'] ?? '') ?>">
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-semibold">Address</label>
                        <input type="text" name="address" class="form-control form-control-sm" value="<?= h($editRow['address'] ?? '') ?>">
                    </div>
                    <?php if ($editRow): ?>
                        <div class="form-check mb-3">
                            <input class="form-check-input" type="checkbox" name="is_active" id="brActive" <?= $editRow['is_active'] ? 'checked' : '' ?>>
                            <label class="form-check-label small" for="brActive">Active</label>
                        </div>
                    <?php endif; ?>
                    <button class="btn btn-dark btn-sm w-100"><?= $editRow ? 'Update Branch' : 'Add Branch' ?></button>
                    <?php if ($editRow): ?>
                        <a href="index.php" class="btn btn-outline-secondary btn-sm w-100 mt-2">Cancel</a>
                    <?php endif; ?>
                </form>
            </div>
        </div>
        <?php else: ?>
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white fw-bold">Add New Branch</div>
            <div class="card-body small text-muted">
                <p class="mb-0">To add more branches, please contact your software provider.</p>
            </div>
        </div>
        <?php endif; ?>
    </div>
    <div class="col-lg-8">
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white fw-bold">All Branches</div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 small">
                    <thead class="table-light">
                        <tr><th>Code</th><th>Name</th><th>Phone</th><th>Staff</th><th>Status</th><th class="text-end">Action</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($rows as $r): ?>
                        <tr>
                            <td class="fw-bold"><?= h($r['code']) ?></td>
                            <td>
                                <div class="fw-semibold"><?= h($r['name']) ?></div>
                                <div class="text-muted" style="font-size:0.75rem;"><?= h($r['address']) ?></div>
                            </td>
                            <td><?= h($r['phone']) ?></td>
                            <td><?= (int)$r['staff_count'] ?></td>
                            <td><span class="badge <?= $r['is_active'] ? 'bg-success' : 'bg-secondary' ?>"><?= $r['is_active'] ? 'Active' : 'Inactive' ?></span></td>
                            <td class="text-end">
                                <a href="?edit=<?= (int)$r['id'] ?>" class="btn btn-sm btn-outline-primary">Edit</a>
                                <form method="POST" class="d-inline">
                                    <?= csrfField() ?>
                                    <input type="hidden" name="action" value="toggle">
                                    <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                                    <button class="btn btn-sm btn-outline-secondary"><?= $r['is_active'] ? 'Deactivate' : 'Activate' ?></button>
                                </form>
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
