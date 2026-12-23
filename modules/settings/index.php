<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/csrf.php';
require_once __DIR__ . '/../../includes/functions.php';
requirePermission('settings');

$conn = getDB();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'save_business') {
        $bName = trim($_POST['business_name'] ?? 'Crockery & Steel');
        $tagline = trim($_POST['tagline'] ?? 'Multi-Branch ERP');
        $currency = trim($_POST['currency_symbol'] ?? 'Rs.');
        $recMode = ($_POST['default_receipt_mode'] ?? '80mm') === 'a4' ? 'a4' : '80mm';
        $thanks = trim($_POST['receipt_thank_you'] ?? 'Thank you for your business!');
        $footer = trim($_POST['receipt_footer'] ?? 'Exchange within 7 days in original packing.');

        $stmt = $conn->prepare("UPDATE business_settings SET business_name=?, tagline=?, currency_symbol=?, default_receipt_mode=?, receipt_thank_you=?, receipt_footer=? WHERE id=1");
        $stmt->bind_param('ssssss', $bName, $tagline, $currency, $recMode, $thanks, $footer);
        $stmt->execute();
        $stmt->close();
        logAudit($conn, 'UPDATE_BUSINESS_SETTINGS', 'Updated business & receipt settings');
        setFlash('success', 'Business settings updated.');
    } elseif ($action === 'save_pos_commission') {
        $threshold = (float)($_POST['target_threshold'] ?? 150000);
        $targetPct = (float)($_POST['target_commission_pct'] ?? 1.0);
        $profitPct = (float)($_POST['profit_bonus_pct'] ?? 5.0);
        $commScope = $_POST['commission_scope'] === 'above_threshold' ? 'above_threshold' : 'full_sales';
        $profScope = $_POST['profit_bonus_scope'] === 'after_target' ? 'after_target' : 'all_sales';
        $autoSaveCust = isset($_POST['auto_save_pos_customer']) ? 1 : 0;

        $stmt = $conn->prepare("UPDATE commission_settings SET target_threshold=?, target_commission_pct=?, profit_bonus_pct=?, commission_scope=?, profit_bonus_scope=?, auto_save_pos_customer=? WHERE id=1");
        $stmt->bind_param('dddssi', $threshold, $targetPct, $profitPct, $commScope, $profScope, $autoSaveCust);
        $stmt->execute();
        $stmt->close();
        logAudit($conn, 'UPDATE_POS_COMMISSION_SETTINGS', 'Updated POS & commission settings');
        setFlash('success', 'POS & commission settings updated.');
    }
    header('Location: index.php');
    exit;
}

$pageTitle = 'Business Settings';
require_once __DIR__ . '/../../includes/header.php';

$biz = getBusinessSettings($conn);
$comm = getCommissionSettings($conn);
?>

<div class="row g-3">
    <div class="col-lg-6">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-header bg-white fw-bold">General & Invoice Receipt Settings</div>
            <div class="card-body">
                <form method="POST" class="small">
                    <?= csrfField() ?>
                    <input type="hidden" name="action" value="save_business">
                    <div class="mb-2">
                        <label class="form-label fw-semibold">Business Name *</label>
                        <input type="text" name="business_name" class="form-control form-control-sm" value="<?= h($biz['business_name']) ?>" required>
                    </div>
                    <div class="row g-2 mb-2">
                        <div class="col-8">
                            <label class="form-label fw-semibold">Tagline</label>
                            <input type="text" name="tagline" class="form-control form-control-sm" value="<?= h($biz['tagline']) ?>">
                        </div>
                        <div class="col-4">
                            <label class="form-label fw-semibold">Currency</label>
                            <input type="text" name="currency_symbol" class="form-control form-control-sm" value="<?= h($biz['currency_symbol']) ?>" required>
                        </div>
                    </div>
                    <div class="mb-2">
                        <label class="form-label fw-semibold">Default Receipt Format</label>
                        <select name="default_receipt_mode" class="form-select form-select-sm">
                            <option value="80mm" <?= $biz['default_receipt_mode'] === '80mm' ? 'selected' : '' ?>>80mm Thermal Receipt</option>
                            <option value="a4" <?= $biz['default_receipt_mode'] === 'a4' ? 'selected' : '' ?>>A4 Commercial Invoice</option>
                        </select>
                    </div>
                    <div class="mb-2">
                        <label class="form-label fw-semibold">Receipt Thank You Note</label>
                        <input type="text" name="receipt_thank_you" class="form-control form-control-sm" value="<?= h($biz['receipt_thank_you']) ?>">
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Receipt Footer / Return Policy</label>
                        <input type="text" name="receipt_footer" class="form-control form-control-sm" value="<?= h($biz['receipt_footer']) ?>">
                    </div>
                    <button class="btn btn-dark btn-sm px-4">Save Business Settings</button>
                </form>
            </div>
        </div>
    </div>

    <div class="col-lg-6">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-header bg-white fw-bold">POS & Salesman Commission Rules</div>
            <div class="card-body">
                <form method="POST" class="small">
                    <?= csrfField() ?>
                    <input type="hidden" name="action" value="save_pos_commission">
                    <div class="row g-2 mb-2">
                        <div class="col-md-4">
                            <label class="form-label fw-semibold">Sales Target (Rs.)</label>
                            <input type="number" step="0.01" name="target_threshold" class="form-control form-control-sm" value="<?= (float)$comm['target_threshold'] ?>" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-semibold">Target Comm. (%)</label>
                            <input type="number" step="0.01" name="target_commission_pct" class="form-control form-control-sm" value="<?= (float)$comm['target_commission_pct'] ?>" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-semibold">Profit Bonus (%)</label>
                            <input type="number" step="0.01" name="profit_bonus_pct" class="form-control form-control-sm" value="<?= (float)$comm['profit_bonus_pct'] ?>" required>
                        </div>
                    </div>
                    <div class="mb-2">
                        <label class="form-label fw-semibold">Target Commission Scope</label>
                        <select name="commission_scope" class="form-select form-select-sm">
                            <option value="full_sales" <?= $comm['commission_scope'] === 'full_sales' ? 'selected' : '' ?>>Full Monthly Sales (once target met)</option>
                            <option value="above_threshold" <?= $comm['commission_scope'] === 'above_threshold' ? 'selected' : '' ?>>Only Above Target Threshold</option>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Profit Bonus Scope</label>
                        <select name="profit_bonus_scope" class="form-select form-select-sm">
                            <option value="all_sales" <?= $comm['profit_bonus_scope'] === 'all_sales' ? 'selected' : '' ?>>All Eligible Sales (Day 1)</option>
                            <option value="after_target" <?= $comm['profit_bonus_scope'] === 'after_target' ? 'selected' : '' ?>>Only After Target Met</option>
                        </select>
                    </div>
                    <div class="form-check mb-3">
                        <input class="form-check-input" type="checkbox" name="auto_save_pos_customer" id="autoSaveCustSet" <?= !empty($comm['auto_save_pos_customer']) ? 'checked' : '' ?>>
                        <label class="form-check-label fw-semibold" for="autoSaveCustSet">Auto-save Walk-in Customer details as Regular Customer on POS</label>
                    </div>
                    <button class="btn btn-warning fw-semibold btn-sm px-4">Save POS & Commission Settings</button>
                </form>
            </div>
        </div>
    </div>
</div>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
