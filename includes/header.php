<?php
$conn = getDB();
requireLogin();
$user = currentUser();
$activeBranchId = getActiveBranchId();
$branches = $conn->query("SELECT * FROM branches WHERE is_active = 1 ORDER BY id")->fetch_all(MYSQLI_ASSOC);
$flash = getFlash();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= h($pageTitle ?? APP_NAME) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/tom-select@2.3.1/dist/css/tom-select.bootstrap5.min.css" rel="stylesheet">
    <style>
        body { background-color: #f4f6f9; overflow-x: hidden; }
        .erp-sidebar { width: 250px; background: #111827; color: #e5e7eb; flex-shrink: 0; }
        .erp-sidebar .nav-link { color: #cbd5e1; border-radius: 6px; padding: 8px 12px; font-size: 0.9rem; display: flex; align-items: center; gap: 10px; }
        .erp-sidebar .nav-link:hover { background: #1f2937; color: #fff; }
        .erp-sidebar .nav-link.active { background: #f59e0b; color: #111827; font-weight: 600; }
        /* Tom Select + Bootstrap 5 alignment fix */
        .ts-wrapper.form-select { padding: 0 !important; border: none !important; background-image: none !important; background: transparent !important; min-width: 175px; box-shadow: none !important; }
        .ts-wrapper.single .ts-control { padding: 0.3rem 2.1rem 0.3rem 0.65rem !important; min-height: 32px; display: flex; align-items: center; border: 1px solid #ced4da !important; border-radius: 0.375rem !important; background-color: #fff !important; }
        .ts-wrapper.single .ts-control .item { white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .ts-dropdown { z-index: 1080 !important; }
        @media (min-width: 992px) {
            .erp-wrapper { height: 100vh; overflow: hidden; }
            .erp-sidebar { height: 100vh; overflow-y: auto; }
            .erp-main-wrap { height: 100vh; overflow: hidden; }
            .erp-main-content { overflow-y: auto; min-height: 0; }
        }
        @media (max-width: 991.98px) {
            .erp-sidebar { width: 100%; min-height: auto; }
        }
        @media print {
            .no-print { display: none !important; }
            body { background: #fff !important; }
            .erp-wrapper, .erp-main-wrap, .erp-main-content { height: auto !important; overflow: visible !important; }
        }
    </style>
</head>
<body>
<div class="d-flex flex-column flex-lg-row min-vh-100 erp-wrapper">
    <?php include __DIR__ . '/sidebar.php'; ?>
    <div class="flex-grow-1 d-flex flex-column min-w-0 erp-main-wrap">
        <header class="no-print bg-white border-bottom px-3 px-md-4 py-2 d-flex flex-wrap align-items-center justify-content-between gap-2">
            <h5 class="mb-0 fw-bold text-dark"><?= h($pageTitle ?? 'Dashboard') ?></h5>
            <div class="d-flex flex-wrap align-items-center gap-2">
                <span class="small text-muted">Branch:</span>
                <?php if (empty($user['branch_id'])): ?>
                    <div class="btn-group btn-group-sm" role="group">
                        <a href="?set_branch=0" class="btn <?= $activeBranchId === 0 ? 'btn-dark' : 'btn-outline-secondary' ?>">All</a>
                        <?php foreach ($branches as $br): ?>
                            <a href="?set_branch=<?= (int)$br['id'] ?>" class="btn <?= $activeBranchId === (int)$br['id'] ? 'btn-warning fw-semibold' : 'btn-outline-secondary' ?>">
                                <?= h($br['code']) ?>
                            </a>
                        <?php endforeach; ?>
                    </div>
                <?php else:
                    $assignedBr = array_values(array_filter($branches, fn($b) => (int)$b['id'] === (int)$user['branch_id']))[0] ?? null;
                ?>
                    <span class="badge bg-warning text-dark px-2.5 py-1.5">
                        <?= h($assignedBr ? ($assignedBr['code'] . ' - ' . $assignedBr['name']) : ('Branch #' . $user['branch_id'])) ?>
                    </span>
                <?php endif; ?>
                <a href="<?= BASE_URL ?>/logout.php" class="btn btn-sm btn-outline-danger ms-2"><i class="bi bi-box-arrow-right"></i> Logout</a>
            </div>
        </header>
        <main class="p-3 p-md-4 flex-grow-1 erp-main-content">
            <?php if ($flash): ?>
                <div class="no-print alert alert-<?= $flash['type'] === 'error' ? 'danger' : 'success' ?> alert-dismissible fade show py-2 small" role="alert">
                    <?= h($flash['msg']) ?>
                    <button type="button" class="btn-close py-2" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>
