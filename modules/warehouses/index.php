<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/csrf.php';
require_once __DIR__ . '/../../includes/functions.php';
requirePermission('warehouses');

$conn = getDB();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $name = trim($_POST['name'] ?? '');
    $code = strtoupper(trim($_POST['code'] ?? ''));
    $branchId = !empty($_POST['branch_id']) ? (int)$_POST['branch_id'] : null;
    $location = trim($_POST['location'] ?? '');

    if ($name !== '' && $code !== '') {
        $stmt = $conn->prepare("INSERT INTO warehouses (name, code, branch_id, location) VALUES (?, ?, ?, ?)");
        $stmt->bind_param('ssis', $name, $code, $branchId, $location);
        $stmt->execute();
        $stmt->close();
        setFlash('success', "Warehouse '{$name}' added.");
    }
    header('Location: index.php');
    exit;
}

$pageTitle = 'Warehouses & Godowns';
require_once __DIR__ . '/../../includes/header.php';
$warehouses = $conn->query("SELECT w.*, b.name AS branch_name FROM warehouses w LEFT JOIN branches b ON b.id = w.branch_id ORDER BY w.id")->fetch_all(MYSQLI_ASSOC);
?>
<div class="row g-3">
    <div class="col-lg-4">
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white fw-bold">Add Warehouse / Godown</div>
            <div class="card-body">
                <form method="POST">
                    <?= csrfField() ?>
                    <div class="mb-2">
                        <label class="form-label small fw-semibold">Code *</label>
                        <input type="text" name="code" class="form-control form-control-sm" required placeholder="WH-03">
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-semibold">Warehouse Name *</label>
                        <input type="text" name="name" class="form-control form-control-sm" required>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-semibold">Assigned Branch (Optional)</label>
                        <select name="branch_id" class="form-select form-select-sm">
                            <option value="">Central / Shared</option>
                            <?php foreach ($branches as $b): ?>
                                <option value="<?= (int)$b['id'] ?>"><?= h($b['code']) ?> - <?= h($b['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Location</label>
                        <input type="text" name="location" class="form-control form-control-sm">
                    </div>
                    <button class="btn btn-dark btn-sm w-100">Add Warehouse</button>
                </form>
            </div>
        </div>
    </div>
    <div class="col-lg-8">
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white fw-bold">Warehouses / Godowns</div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 small">
                    <thead class="table-light">
                        <tr><th>Code</th><th>Name</th><th>Assigned Branch</th><th>Location</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($warehouses as $w): ?>
                        <tr>
                            <td class="fw-bold"><?= h($w['code']) ?></td>
                            <td class="fw-semibold"><?= h($w['name']) ?></td>
                            <td><?= h($w['branch_name'] ?? 'Central / Shared') ?></td>
                            <td class="text-muted"><?= h($w['location']) ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
<?php include __DIR__ . '/../../includes/footer.php'; ?>
