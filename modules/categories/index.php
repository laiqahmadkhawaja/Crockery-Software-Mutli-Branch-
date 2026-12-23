<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/csrf.php';
require_once __DIR__ . '/../../includes/functions.php';
requirePermission('categories');

$conn = getDB();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = $_POST['action'] ?? '';
    if ($action === 'add_cat') {
        $name = trim($_POST['name'] ?? '');
        if ($name !== '') {
            $stmt = $conn->prepare("INSERT INTO categories (name) VALUES (?)");
            $stmt->bind_param('s', $name);
            $stmt->execute();
            $stmt->close();
            setFlash('success', "Main category '{$name}' added.");
        }
    } elseif ($action === 'add_sub') {
        $catId = (int)($_POST['category_id'] ?? 0);
        $name = trim($_POST['name'] ?? '');
        if ($catId > 0 && $name !== '') {
            $stmt = $conn->prepare("INSERT INTO sub_categories (category_id, name) VALUES (?, ?)");
            $stmt->bind_param('is', $catId, $name);
            $stmt->execute();
            $stmt->close();
            setFlash('success', "Sub-category '{$name}' added.");
        }
    }
    header('Location: index.php');
    exit;
}

$pageTitle = 'Categories & Sub-Categories';
require_once __DIR__ . '/../../includes/header.php';
$cats = $conn->query("SELECT * FROM categories ORDER BY name")->fetch_all(MYSQLI_ASSOC);
$subs = $conn->query("SELECT sc.*, c.name AS cat_name FROM sub_categories sc JOIN categories c ON c.id = sc.category_id ORDER BY c.name, sc.name")->fetch_all(MYSQLI_ASSOC);
?>
<div class="row g-3">
    <div class="col-md-5">
        <div class="card border-0 shadow-sm mb-3">
            <div class="card-header bg-white fw-bold">Add Main Category</div>
            <div class="card-body">
                <form method="POST" class="d-flex gap-2">
                    <?= csrfField() ?>
                    <input type="hidden" name="action" value="add_cat">
                    <input type="text" name="name" class="form-control form-control-sm" required placeholder="e.g. Melamine">
                    <button class="btn btn-dark btn-sm">Add</button>
                </form>
            </div>
        </div>
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white fw-bold">Add Sub-Category</div>
            <div class="card-body">
                <form method="POST">
                    <?= csrfField() ?>
                    <input type="hidden" name="action" value="add_sub">
                    <div class="mb-2">
                        <select name="category_id" class="form-select form-select-sm" required>
                            <?php foreach ($cats as $c): ?>
                                <option value="<?= (int)$c['id'] ?>"><?= h($c['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="d-flex gap-2">
                        <input type="text" name="name" class="form-control form-control-sm" required placeholder="e.g. Soup Bowls">
                        <button class="btn btn-warning btn-sm fw-semibold">Add</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    <div class="col-md-7">
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white fw-bold">Category Hierarchy</div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 small">
                    <thead class="table-light"><tr><th>Main Category</th><th>Sub-Category</th></tr></thead>
                    <tbody>
                        <?php foreach ($subs as $s): ?>
                        <tr>
                            <td class="fw-bold"><?= h($s['cat_name']) ?></td>
                            <td><?= h($s['name']) ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
<?php include __DIR__ . '/../../includes/footer.php'; ?>
