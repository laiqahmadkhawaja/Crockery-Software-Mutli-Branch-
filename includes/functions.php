<?php
function h(?string $str): string
{
    return htmlspecialchars((string)$str, ENT_QUOTES, 'UTF-8');
}

function money(float|int|string $amount): string
{
    return CURRENCY_SYMBOL . ' ' . number_format((float)$amount, 2);
}

function setFlash(string $type, string $msg): void
{
    $_SESSION['flash'] = ['type' => $type, 'msg' => $msg];
}

function getFlash(): ?array
{
    if (!empty($_SESSION['flash'])) {
        $f = $_SESSION['flash'];
        unset($_SESSION['flash']);
        return $f;
    }
    return null;
}

function getActiveBranchId(): int
{
    if (isset($_GET['set_branch'])) {
        $_SESSION['active_branch_id'] = (int)$_GET['set_branch'];
        $cleanUrl = strtok($_SERVER['REQUEST_URI'], '?');
        header('Location: ' . $cleanUrl);
        exit;
    }
    $user = currentUser();
    if ($user && !empty($user['branch_id'])) {
        return (int)$user['branch_id'];
    }
    return (int)($_SESSION['active_branch_id'] ?? 0);
}

function getCommissionSettings(mysqli $conn): array
{
    $res = $conn->query("SELECT * FROM commission_settings WHERE id = 1 LIMIT 1");
    $row = $res->fetch_assoc();
    if (!$row) {
        return [
            'target_threshold' => 150000.00,
            'target_commission_pct' => 1.00,
            'profit_bonus_pct' => 5.00,
            'commission_scope' => 'full_sales',
            'profit_bonus_scope' => 'all_sales',
            'auto_save_pos_customer' => 0,
        ];
    }
    return $row;
}

function getBusinessSettings(mysqli $conn): array
{
    $res = $conn->query("SELECT * FROM business_settings WHERE id = 1 LIMIT 1");
    $row = $res ? $res->fetch_assoc() : null;
    if (!$row) {
        return [
            'business_name' => 'Crockery & Steel',
            'tagline' => 'Multi-Branch ERP',
            'currency_symbol' => 'Rs.',
            'default_receipt_mode' => '80mm',
            'receipt_thank_you' => 'Thank you for your business!',
            'receipt_footer' => 'Exchange within 7 days in original packing.',
        ];
    }
    return $row;
}

function calculateSalesmanPay(array $salesman, float $totalSales, float $totalProfit, float $advances, array $settings): array
{
    $threshold = (float)$settings['target_threshold'];
    $targetPct = (float)$settings['target_commission_pct'];
    $profitPct = (float)$settings['profit_bonus_pct'];
    $basic = (float)$salesman['basic_salary'];

    $targetUnlocked = $totalSales >= $threshold;
    $targetCommission = 0.0;
    if ($targetUnlocked) {
        $base = ($settings['commission_scope'] === 'above_threshold') ? max(0.0, $totalSales - $threshold) : $totalSales;
        $targetCommission = round($base * ($targetPct / 100.0), 2);
    }

    $profitBonus = 0.0;
    if ($totalProfit > 0) {
        if ($settings['profit_bonus_scope'] === 'all_sales' || $targetUnlocked) {
            $profitBonus = round($totalProfit * ($profitPct / 100.0), 2);
        }
    }

    $netSalary = round($basic + $targetCommission + $profitBonus - $advances, 2);
    $progressPct = $threshold > 0 ? min(100, round(($totalSales / $threshold) * 100, 1)) : 100;

    return [
        'target_unlocked' => $targetUnlocked,
        'target_commission' => $targetCommission,
        'profit_bonus' => $profitBonus,
        'net_salary' => $netSalary,
        'progress_pct' => $progressPct,
        'shortfall' => max(0.0, $threshold - $totalSales),
    ];
}

function getLocationName(mysqli $conn, string $type, int $id): string
{
    static $cache = [];
    $key = $type . '_' . $id;
    if (isset($cache[$key])) return $cache[$key];

    $table = ($type === 'warehouse') ? 'warehouses' : 'branches';
    $stmt = $conn->prepare("SELECT name, code FROM {$table} WHERE id = ?");
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    $cache[$key] = $row ? ($row['code'] . ' - ' . $row['name']) : ucfirst($type) . ' #' . $id;
    return $cache[$key];
}

function adjustInventory(mysqli $conn, int $productId, string $locType, int $locId, int $goodDelta, int $transitDelta, int $badDelta, string $movType, string $refNo = '', string $note = ''): void
{
    $stmt = $conn->prepare("SELECT id, good_qty, in_transit_qty, bad_qty FROM inventory_stock WHERE product_id = ? AND location_type = ? AND location_id = ? FOR UPDATE");
    $stmt->bind_param('isi', $productId, $locType, $locId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($row) {
        $newGood = max(0, (int)$row['good_qty'] + $goodDelta);
        $newTransit = max(0, (int)$row['in_transit_qty'] + $transitDelta);
        $newBad = max(0, (int)$row['bad_qty'] + $badDelta);
        $upd = $conn->prepare("UPDATE inventory_stock SET good_qty = ?, in_transit_qty = ?, bad_qty = ? WHERE id = ?");
        $upd->bind_param('iiii', $newGood, $newTransit, $newBad, $row['id']);
        $upd->execute();
        $upd->close();
    } else {
        $g = max(0, $goodDelta);
        $t = max(0, $transitDelta);
        $b = max(0, $badDelta);
        $ins = $conn->prepare("INSERT INTO inventory_stock (product_id, location_type, location_id, good_qty, in_transit_qty, bad_qty) VALUES (?, ?, ?, ?, ?, ?)");
        $ins->bind_param('isiiii', $productId, $locType, $locId, $g, $t, $b);
        $ins->execute();
        $ins->close();
    }

    if ($goodDelta !== 0) {
        $uid = currentUser()['id'] ?? null;
        $mov = $conn->prepare("INSERT INTO stock_movements (product_id, location_type, location_id, movement_type, qty_change, reference_no, note, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
        $mov->bind_param('isisissi', $productId, $locType, $locId, $movType, $goodDelta, $refNo, $note, $uid);
        $mov->execute();
        $mov->close();
    }
}
