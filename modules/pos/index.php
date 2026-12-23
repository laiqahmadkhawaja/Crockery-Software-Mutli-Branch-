<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/csrf.php';
require_once __DIR__ . '/../../includes/functions.php';
requirePermission('pos');

$conn = getDB();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'checkout') {
    verifyCsrf();
    $user = currentUser();
    $branchId = !empty($user['branch_id']) ? (int)$user['branch_id'] : (int)($_POST['branch_id'] ?? 1);
    $customerId = !empty($_POST['customer_id']) ? (int)$_POST['customer_id'] : 1;
    $walkinName = trim($_POST['walkin_name'] ?? '');
    $walkinPhone = trim($_POST['walkin_phone'] ?? '');
    $salesmanId = (int)($_POST['salesman_id'] ?? 0);
    $accountId = (int)($_POST['account_id'] ?? 0);
    $saleType = ($_POST['sale_type'] ?? 'retail') === 'wholesale' ? 'wholesale' : 'retail';
    $paymentMethod = $_POST['payment_method'] ?? 'Cash';
    $discount = max(0.0, (float)($_POST['discount'] ?? 0));
    $paidAmountInput = (float)($_POST['paid_amount'] ?? 0);
    $cart = json_decode($_POST['cart_json'] ?? '[]', true);

    if ($salesmanId <= 0 || empty($cart) || !is_array($cart)) {
        setFlash('error', 'Select a salesman and add at least one product.');
        header('Location: index.php');
        exit;
    }

    $conn->begin_transaction();
    try {
        $subtotal = 0.0;
        $totalCost = 0.0;
        $lineItems = [];

        $stmtP = $conn->prepare("SELECT * FROM products WHERE id = ? AND is_active = 1");
        foreach ($cart as $c) {
            $pid = (int)($c['id'] ?? 0);
            $qty = max(1, (int)($c['qty'] ?? 1));
            $stmtP->bind_param('i', $pid);
            $stmtP->execute();
            $prod = $stmtP->get_result()->fetch_assoc();
            if (!$prod) continue;

            // Server-side price & profit calculation (supports real-time counter price adjustment)
            $defaultPrice = ($saleType === 'wholesale') ? (float)$prod['wholesale_price'] : (float)$prod['retail_price'];
            $unitPrice = (isset($c['price']) && is_numeric($c['price']) && (float)$c['price'] >= 0)
                ? round((float)$c['price'], 2)
                : $defaultPrice;
            $costPrice = (float)$prod['purchase_price'];
            $lineTotal = round($unitPrice * $qty, 2);
            $lineCost = round($costPrice * $qty, 2);
            $lineProfit = round($lineTotal - $lineCost, 2);

            $subtotal += $lineTotal;
            $totalCost += $lineCost;
            $lineItems[] = [
                'product_id' => $pid,
                'qty' => $qty,
                'unit_price' => $unitPrice,
                'cost_price' => $costPrice,
                'line_total' => $lineTotal,
                'line_profit' => $lineProfit,
            ];
        }
        $stmtP->close();

        if (empty($lineItems)) {
            throw new RuntimeException('No valid products in cart.');
        }

        $totalAmount = max(0.0, round($subtotal - $discount, 2));
        $totalProfit = round($totalAmount - $totalCost, 2);
        $paidAmount = ($paymentMethod === 'Credit') ? 0.0 : (($paymentMethod === 'Partial') ? min($totalAmount, max(0.0, $paidAmountInput)) : $totalAmount);

        $invNo = 'INV-' . date('ym') . '-' . mt_rand(1000, 9999);
        $uid = currentUser()['id'] ?? null;

        // If Setting "auto_save_pos_customer" is ON and user typed walk-in name, save as regular customer
        $posSettings = getCommissionSettings($conn);
        if ($customerId === 1 && $walkinName !== '' && !empty($posSettings['auto_save_pos_customer'])) {
            $insC = $conn->prepare("INSERT INTO customers (name, phone, customer_type, balance, is_active) VALUES (?, ?, ?, 0.00, 1)");
            $insC->bind_param('sss', $walkinName, $walkinPhone, $saleType);
            $insC->execute();
            $customerId = (int)$conn->insert_id;
            $insC->close();
            $walkinName = '';
            $walkinPhone = '';
        }

        $ins = $conn->prepare("INSERT INTO sales_invoices (invoice_no, branch_id, customer_id, walkin_name, walkin_phone, salesman_id, sale_type, payment_method, subtotal, discount, total_amount, paid_amount, total_cost, total_profit, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $ins->bind_param('siississddddddi', $invNo, $branchId, $customerId, $walkinName, $walkinPhone, $salesmanId, $saleType, $paymentMethod, $subtotal, $discount, $totalAmount, $paidAmount, $totalCost, $totalProfit, $uid);
        $ins->execute();
        $invId = (int)$conn->insert_id;
        $ins->close();

        $insIt = $conn->prepare("INSERT INTO sales_invoice_items (invoice_id, product_id, qty, unit_price, cost_price, line_total, line_profit) VALUES (?, ?, ?, ?, ?, ?, ?)");
        foreach ($lineItems as $li) {
            $insIt->bind_param('iiidddd', $invId, $li['product_id'], $li['qty'], $li['unit_price'], $li['cost_price'], $li['line_total'], $li['line_profit']);
            $insIt->execute();
            adjustInventory($conn, $li['product_id'], 'branch', $branchId, -$li['qty'], 0, 0, 'SALE', $invNo, 'POS Sale');
        }
        $insIt->close();

        // Update customer khata if credit/partial
        $due = round($totalAmount - $paidAmount, 2);
        if ($due > 0 && $customerId > 0) {
            $updC = $conn->prepare("UPDATE customers SET balance = balance + ? WHERE id = ?");
            $updC->bind_param('di', $due, $customerId);
            $updC->execute();
            $updC->close();
        }

        // Credit selected Cash/Bank account if paidAmount > 0
        $debitAcc = ($paymentMethod === 'Bank') ? 'Bank' : (($due > 0) ? 'Accounts Receivable' : 'Cash');
        if ($paidAmount > 0 && $accountId > 0) {
            $updAcc = $conn->prepare("UPDATE cash_bank_accounts SET balance = balance + ? WHERE id = ?");
            $updAcc->bind_param('di', $paidAmount, $accountId);
            $updAcc->execute();
            $updAcc->close();
            $accRow = $conn->query("SELECT account_name FROM cash_bank_accounts WHERE id = {$accountId}")->fetch_assoc();
            if ($accRow) $debitAcc = $accRow['account_name'];
        }

        $custName = $walkinName !== '' ? $walkinName : ($conn->query("SELECT name FROM customers WHERE id = {$customerId}")->fetch_assoc()['name'] ?? 'Walk-in Customer');
        $txn = $conn->prepare("INSERT INTO transactions (ref_no, branch_id, txn_type, debit_account, credit_account, amount, party_type, party_id, party_name, description, created_by) VALUES (?, ?, 'Sale', ?, 'Sales Revenue', ?, 'customer', ?, ?, ?, ?)");
        $desc = ucfirst($saleType) . " Invoice {$invNo}";
        $txn->bind_param('sisdissi', $invNo, $branchId, $debitAcc, $totalAmount, $customerId, $custName, $desc, $uid);
        $txn->execute();
        $txn->close();

        $conn->commit();
        $cashTendered = (float)($_POST['cash_received'] ?? 0);
        $extra = ($paymentMethod === 'Cash' && $cashTendered > $totalAmount) ? ('&tendered=' . urlencode((string)$cashTendered)) : '';
        header('Location: receipt.php?id=' . $invId . $extra);
        exit;
    } catch (Throwable $e) {
        $conn->rollback();
        setFlash('error', $e->getMessage());
        header('Location: index.php');
        exit;
    }
}

$pageTitle = 'POS & Billing';
require_once __DIR__ . '/../../includes/header.php';

$selectedBranch = $activeBranchId > 0 ? $activeBranchId : (int)($branches[0]['id'] ?? 1);
$categories = $conn->query("SELECT * FROM categories ORDER BY name")->fetch_all(MYSQLI_ASSOC);
$custWhere = "WHERE is_active=1 AND (branch_id = {$selectedBranch} OR branch_id IS NULL)";
$accWhere = "WHERE is_active=1 AND (branch_id = {$selectedBranch} OR branch_id IS NULL)";
$smWhere = !empty($user['branch_id']) ? "AND s.branch_id = " . (int)$user['branch_id'] : "";

$customers = $conn->query("SELECT * FROM customers {$custWhere} ORDER BY id")->fetch_all(MYSQLI_ASSOC);
$accounts = $conn->query("SELECT * FROM cash_bank_accounts {$accWhere} ORDER BY account_type, id")->fetch_all(MYSQLI_ASSOC);
$salesmen = $conn->query("SELECT s.*, b.code AS branch_code FROM salesmen s JOIN branches b ON b.id = s.branch_id WHERE s.is_active=1 {$smWhere} ORDER BY s.branch_id, s.name")->fetch_all(MYSQLI_ASSOC);
$prodJoin = !empty($user['branch_id'])
    ? "JOIN inventory_stock st ON st.product_id=p.id AND st.location_type='branch' AND st.location_id={$selectedBranch}"
    : "";
$products = $conn->query("
    SELECT p.*, c.name AS cat_name, sc.name AS sub_name,
           COALESCE((SELECT good_qty FROM inventory_stock st2 WHERE st2.product_id=p.id AND st2.location_type='branch' AND st2.location_id={$selectedBranch}), 0) AS branch_stock
    FROM products p
    JOIN categories c ON c.id = p.category_id
    JOIN sub_categories sc ON sc.id = p.sub_category_id
    {$prodJoin}
    WHERE p.is_active=1
    ORDER BY p.name
")->fetch_all(MYSQLI_ASSOC);
?>

<div class="row g-3">
    <div class="col-lg-8">
        <div class="card border-0 shadow-sm mb-3">
            <div class="card-body p-2 d-flex flex-wrap gap-2">
                <input type="text" id="posSearch" onkeyup="filterPos()" class="form-control form-control-sm flex-grow-1" style="min-width:180px;" placeholder="Scan Barcode, SKU, or Product Name...">
                <select id="posCat" onchange="filterPos()" class="form-select form-select-sm" style="width:auto;">
                    <option value="">All Categories</option>
                    <?php foreach ($categories as $c): ?>
                        <option value="<?= h($c['name']) ?>"><?= h($c['name']) ?></option>
                    <?php endforeach; ?>
                </select>
                <select id="saleTypeToggle" onchange="onSaleTypeChange()" class="form-select form-select-sm fw-semibold" style="width:auto;">
                    <option value="retail">Retail Price</option>
                    <option value="wholesale">Wholesale Price</option>
                </select>
            </div>
        </div>

        <div class="row g-2" id="posGrid">
            <?php foreach ($products as $p): ?>
            <div class="col-6 col-md-4 pos-card"
                 data-search="<?= h(strtolower($p['name'] . ' ' . $p['sku'] . ' ' . $p['barcode'])) ?>"
                 data-cat="<?= h($p['cat_name']) ?>">
                <div class="card border-0 shadow-sm h-100" style="cursor:pointer;"
                     onclick='addToCart(<?= json_encode([
                         "id" => (int)$p["id"],
                         "name" => $p["name"],
                         "retail" => (float)$p["retail_price"],
                         "wholesale" => (float)$p["wholesale_price"]
                     ]) ?>)'>
                    <div class="bg-light p-2 text-center position-relative" style="height:105px;">
                        <img src="<?= BASE_URL . '/' . h($p['image_path']) ?>?v=2" class="h-100 mw-100 object-fit-contain" alt="">
                        <span class="badge <?= $p['branch_stock'] > 0 ? 'bg-success' : 'bg-danger' ?> position-absolute top-0 end-0 m-1" style="font-size:0.65rem;">
                            <?= (int)$p['branch_stock'] ?>
                        </span>
                    </div>
                    <div class="card-body p-2">
                        <div class="text-muted" style="font-size:0.7rem;"><?= h($p['cat_name']) ?> › <?= h($p['sub_name']) ?></div>
                        <div class="fw-semibold small text-truncate"><?= h($p['name']) ?></div>
                        <div class="fw-bold text-dark small mt-1 price-label" data-retail="<?= (float)$p['retail_price'] ?>" data-wholesale="<?= (float)$p['wholesale_price'] ?>">
                            <?= money($p['retail_price']) ?>
                        </div>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>

    <div class="col-lg-4">
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white fw-bold">Current Invoice</div>
            <div class="card-body">
                <form method="POST" onsubmit="return submitPos()">
                    <?= csrfField() ?>
                    <input type="hidden" name="action" value="checkout">
                    <input type="hidden" name="cart_json" id="cartJson">
                    <input type="hidden" name="sale_type" id="formSaleType" value="retail">

                    <div class="mb-2">
                        <label class="form-label small fw-semibold mb-1">Branch</label>
                        <select name="branch_id" id="billBranch" onchange="filterSalesmen()" class="form-select form-select-sm" <?= !empty($user['branch_id']) ? 'readonly' : '' ?>>
                            <?php foreach ($branches as $b):
                                if (!empty($user['branch_id']) && (int)$b['id'] !== (int)$user['branch_id']) continue;
                            ?>
                                <option value="<?= (int)$b['id'] ?>" <?= (int)$b['id'] === $selectedBranch ? 'selected' : '' ?>><?= h($b['code']) ?> - <?= h($b['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-semibold mb-1">Salesperson *</label>
                        <select name="salesman_id" id="billSalesman" class="form-select form-select-sm" required>
                            <?php foreach ($salesmen as $sm): ?>
                                <option value="<?= (int)$sm['id'] ?>" data-branch="<?= (int)$sm['branch_id'] ?>"><?= h($sm['name']) ?> (<?= h($sm['branch_code']) ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="row g-2 mb-2">
                        <div class="col-6">
                            <label class="form-label small fw-semibold mb-1">Customer</label>
                            <select name="customer_id" id="customerSelect" onchange="toggleWalkinFields()" class="form-select form-select-sm">
                                <?php foreach ($customers as $cu): ?>
                                    <option value="<?= (int)$cu['id'] ?>"><?= h($cu['name']) ?><?= !empty($cu['phone']) ? ' (' . h($cu['phone']) . ')' : '' ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-6">
                            <label class="form-label small fw-semibold mb-1">Payment</label>
                            <select name="payment_method" id="payMethod" onchange="togglePaidInput()" class="form-select form-select-sm">
                                <option value="Cash">Cash</option>
                                <option value="Bank">Bank</option>
                                <option value="Credit">Credit (Khata)</option>
                                <option value="Partial">Partial</option>
                            </select>
                        </div>
                    </div>
                    <div class="mb-2" id="accountBox">
                        <label class="form-label small fw-semibold mb-1">Deposit To Account</label>
                        <select name="account_id" id="accountSelect" class="form-select form-select-sm">
                            <?php foreach ($accounts as $ac): ?>
                                <option value="<?= (int)$ac['id'] ?>" data-type="<?= h($ac['account_type']) ?>" data-branch="<?= (int)($ac['branch_id'] ?? 0) ?>">
                                    <?= h($ac['account_name']) ?> (<?= h($ac['account_type']) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div id="walkinBox" class="bg-light border rounded p-2 mb-2">
                        <div class="row g-1 align-items-center">
                            <div class="col-6">
                                <input type="text" name="walkin_name" id="walkinName" class="form-control form-control-sm" placeholder="Customer Name (optional)">
                            </div>
                            <div class="col-6">
                                <input type="text" name="walkin_phone" id="walkinPhone" class="form-control form-control-sm" placeholder="Phone # (optional)">
                            </div>
                            <div class="col-12 d-flex justify-content-between align-items-center mt-1">
                                <span id="saveCustStatus" class="text-success" style="font-size:0.72rem;"></span>
                                <button type="button" onclick="saveCustomerAjax()" class="btn btn-outline-dark btn-sm py-0 px-2" style="font-size:0.75rem;">
                                    <i class="bi bi-person-plus"></i> Save Customer
                                </button>
                            </div>
                        </div>
                    </div>

                    <div id="cartItems" class="border-top border-bottom py-2 my-2" style="max-height:220px; overflow-y:auto;">
                        <div class="text-center text-muted small py-3">Select products to add</div>
                    </div>

                    <div class="row g-2 mb-2 small">
                        <div class="col-6">
                            <label class="form-label mb-0">Discount (Rs.)</label>
                            <input type="number" step="0.01" min="0" name="discount" id="billDiscount" value="0" oninput="renderCart()" class="form-control form-control-sm">
                        </div>
                        <div class="col-6" id="paidBox" style="display:none;">
                            <label class="form-label mb-0">Paid Now (Rs.)</label>
                            <input type="number" step="0.01" min="0" name="paid_amount" value="0" class="form-control form-control-sm">
                        </div>
                    </div>

                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <span class="fw-semibold">Net Total:</span>
                        <strong class="fs-5 text-dark" id="cartTotal">Rs. 0.00</strong>
                    </div>

                    <div id="cashChangeBox" class="bg-light border rounded p-2 mb-3 small">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <label class="fw-semibold mb-0" for="cashReceived">Cash Received:</label>
                            <input type="number" step="1" min="0" name="cash_received" id="cashReceived" oninput="calcChange()" class="form-control form-control-sm text-end fw-bold" style="width:130px;" placeholder="0">
                        </div>
                        <div class="d-flex justify-content-between align-items-center">
                            <span class="text-muted">Change (Baqaya):</span>
                            <strong id="changeReturn" class="fs-6 text-success">Rs. 0.00</strong>
                        </div>
                    </div>

                    <button type="submit" class="btn btn-warning fw-bold w-100">Save & Print Invoice</button>
                </form>
            </div>
        </div>
    </div>
</div>

<script>
let cart = [];

function getSaleType() {
    return document.getElementById('saleTypeToggle').value;
}

function onSaleTypeChange() {
    const t = getSaleType();
    document.getElementById('formSaleType').value = t;
    document.querySelectorAll('.price-label').forEach(el => {
        const val = parseFloat(t === 'wholesale' ? el.dataset.wholesale : el.dataset.retail);
        el.innerText = 'Rs. ' + val.toLocaleString(undefined, {minimumFractionDigits: 2, maximumFractionDigits: 2});
    });
    cart.forEach(c => {
        if (!c.custom) {
            c.price = (t === 'wholesale') ? c.wholesale : c.retail;
        }
    });
    renderCart();
}

function addToCart(item) {
    const t = getSaleType();
    const defaultPrice = (t === 'wholesale') ? item.wholesale : item.retail;
    const found = cart.find(c => c.id === item.id);
    if (found) found.qty += 1;
    else cart.push({...item, qty: 1, price: defaultPrice, custom: false});
    renderCart();
}

function updatePrice(id, val) {
    const item = cart.find(c => c.id === id);
    if (!item) return;
    const p = parseFloat(val);
    if (!isNaN(p) && p >= 0) {
        item.price = p;
        item.custom = true;
    }
    renderCart();
}

function updateQty(id, delta) {
    const idx = cart.findIndex(c => c.id === id);
    if (idx === -1) return;
    cart[idx].qty += delta;
    if (cart[idx].qty <= 0) cart.splice(idx, 1);
    renderCart();
}

function renderCart() {
    const box = document.getElementById('cartItems');
    if (cart.length === 0) {
        box.innerHTML = '<div class="text-center text-muted small py-3">Select products to add</div>';
        document.getElementById('cartTotal').innerText = 'Rs. 0.00';
        return;
    }
    let sub = 0, html = '';
    cart.forEach(c => {
        const line = c.price * c.qty;
        sub += line;
        html += `<div class="py-1.5 border-bottom small">
            <div class="d-flex justify-content-between align-items-center mb-1">
                <strong class="text-truncate me-2" style="max-width:165px;">${c.name}</strong>
                <span class="fw-bold text-dark">Rs. ${line.toLocaleString()}</span>
            </div>
            <div class="d-flex justify-content-between align-items-center gap-2">
                <div class="input-group input-group-sm" style="width:125px;">
                    <span class="input-group-text py-0 px-1.5">Rs.</span>
                    <input type="number" step="0.01" min="0" value="${c.price}" onchange="updatePrice(${c.id}, this.value)" class="form-control form-control-sm py-0 px-1.5" title="Edit unit price">
                </div>
                <div class="btn-group btn-group-sm">
                    <button type="button" class="btn btn-outline-secondary py-0" onclick="updateQty(${c.id},-1)">-</button>
                    <span class="btn btn-light py-0 disabled text-dark">${c.qty}</span>
                    <button type="button" class="btn btn-outline-secondary py-0" onclick="updateQty(${c.id},1)">+</button>
                </div>
            </div>
        </div>`;
    });
    const disc = parseFloat(document.getElementById('billDiscount').value) || 0;
    const net = Math.max(0, sub - disc);
    box.innerHTML = html;
    document.getElementById('cartTotal').innerText = 'Rs. ' + net.toLocaleString(undefined, {minimumFractionDigits: 2, maximumFractionDigits: 2});
    window.currentNetTotal = net;
    calcChange();
}

function calcChange() {
    const net = window.currentNetTotal || 0;
    const rec = parseFloat(document.getElementById('cashReceived').value) || 0;
    const el = document.getElementById('changeReturn');
    if (rec <= 0) {
        el.className = 'fs-6 text-muted';
        el.innerText = 'Rs. 0.00';
        return;
    }
    const diff = rec - net;
    if (diff >= 0) {
        el.className = 'fs-6 text-success fw-bold';
        el.innerText = 'Rs. ' + diff.toLocaleString(undefined, {minimumFractionDigits: 2, maximumFractionDigits: 2});
    } else {
        el.className = 'fs-6 text-danger fw-bold';
        el.innerText = 'Short: Rs. ' + Math.abs(diff).toLocaleString(undefined, {minimumFractionDigits: 2, maximumFractionDigits: 2});
    }
}

function togglePaidInput() {
    const pm = document.getElementById('payMethod').value;
    document.getElementById('paidBox').style.display = (pm === 'Partial') ? 'block' : 'none';
    document.getElementById('cashChangeBox').style.display = (pm === 'Cash') ? 'block' : 'none';
    document.getElementById('accountBox').style.display = (pm === 'Credit') ? 'none' : 'block';
}

function submitPos() {
    if (cart.length === 0) { alert('Add at least one item.'); return false; }
    document.getElementById('cartJson').value = JSON.stringify(cart);
    return true;
}

function filterPos() {
    const q = document.getElementById('posSearch').value.toLowerCase();
    const cat = document.getElementById('posCat').value;
    document.querySelectorAll('.pos-card').forEach(el => {
        const ok = el.dataset.search.includes(q) && (!cat || el.dataset.cat === cat);
        el.style.display = ok ? 'block' : 'none';
    });
}

function filterSalesmen() {
    const br = document.getElementById('billBranch').value;
    const sel = document.getElementById('billSalesman');
    let first = null;
    Array.from(sel.options).forEach(opt => {
        const show = opt.dataset.branch === br;
        opt.hidden = !show;
        opt.disabled = !show;
        if (show && !first) first = opt.value;
    });
    if (first) sel.value = first;
    if (sel.tomselect) {
        sel.tomselect.clearOptions();
        Array.from(sel.options).forEach(opt => {
            if (!opt.hidden) sel.tomselect.addOption({ value: opt.value, text: opt.text });
        });
        if (first) sel.tomselect.setValue(first, true);
    }
}

function toggleWalkinFields() {
    const sel = document.getElementById('customerSelect');
    document.getElementById('walkinBox').style.display = (sel.value === '1') ? 'block' : 'none';
}

async function saveCustomerAjax() {
    const nameEl = document.getElementById('walkinName');
    const phoneEl = document.getElementById('walkinPhone');
    const statusEl = document.getElementById('saveCustStatus');
    const name = nameEl.value.trim();
    const phone = phoneEl.value.trim();
    if (!name) {
        statusEl.className = 'text-danger';
        statusEl.innerText = 'Enter customer name first.';
        return;
    }
    const csrf = document.querySelector('input[name="csrf_token"]').value;
    const body = new URLSearchParams({
        csrf_token: csrf,
        name: name,
        phone: phone,
        customer_type: getSaleType()
    });
    try {
        const res = await fetch('<?= BASE_URL ?>/ajax/save-customer.php', {
            method: 'POST',
            headers: {'Content-Type': 'application/x-www-form-urlencoded'},
            body: body.toString()
        });
        const data = await res.json();
        if (data.ok) {
            const sel = document.getElementById('customerSelect');
            const opt = document.createElement('option');
            opt.value = data.id;
            opt.text = data.label;
            opt.selected = true;
            sel.appendChild(opt);
            if (sel.tomselect) {
                sel.tomselect.addOption({ value: String(data.id), text: data.label });
                sel.tomselect.setValue(String(data.id), true);
            }
            nameEl.value = '';
            phoneEl.value = '';
            statusEl.className = 'text-success';
            statusEl.innerText = 'Saved as regular customer!';
            toggleWalkinFields();
        } else {
            statusEl.className = 'text-danger';
            statusEl.innerText = data.error || 'Failed to save.';
        }
    } catch (e) {
        statusEl.className = 'text-danger';
        statusEl.innerText = 'Network error.';
    }
}
filterSalesmen();
toggleWalkinFields();
</script>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
