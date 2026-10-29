<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/product_orders.php';
$pageTitle = 'Product Orders';

product_orders_ensure_tables($pdo);

$viewId = (int) ($_GET['id'] ?? 0);
$slipId = (int) ($_GET['slip'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'update_delivery') {
    $oid = (int) ($_POST['order_id'] ?? 0);
    $postedStatus = trim((string) ($_POST['next_status'] ?? ''));
    if ($postedStatus === '') {
        $postedStatus = (string) ($_POST['delivery_status'] ?? 'pending');
    }
    $res = product_orders_admin_update_fulfillment($pdo, $oid, [
        'delivery_status' => $postedStatus,
        'courier_name' => (string) ($_POST['courier_name'] ?? ''),
        'tracking_no' => (string) ($_POST['tracking_no'] ?? ''),
        'delivery_note' => (string) ($_POST['delivery_note'] ?? ''),
    ]);
    if ($res['ok']) {
        flash('success', 'Delivery status updated for order #' . $oid . '.');
    } else {
        flash('error', $res['error'] ?? 'Update failed.');
    }
    header('Location: product-orders.php?id=' . $oid);
    exit;
}

$q = trim((string) ($_GET['q'] ?? ''));
$status = trim((string) ($_GET['status'] ?? ''));
$delivery = trim((string) ($_GET['delivery'] ?? ''));
$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = list_per_page();
$offset = ($page - 1) * $perPage;

$company = setting('company_name', 'Binary MLM');
$supportPhone = setting('contact_phone', '');
$supportEmail = setting('support_email', setting('contact_email', ''));
$signatureUrl = company_signature_url();

$slipOrder = null;
$slipItems = [];
$slipMember = [];
if ($slipId > 0) {
    $slipOrder = product_order_get($pdo, $slipId);
    if ($slipOrder) {
        $slipItems = product_order_items($pdo, $slipId);
        $mem = $pdo->prepare('SELECT member_id, full_name, username, phone, email FROM members WHERE id = ? LIMIT 1');
        $mem->execute([(int) $slipOrder['member_id']]);
        $slipMember = $mem->fetch() ?: [];
        $pageTitle = 'Address Slip · ' . ($slipOrder['invoice_no'] ?? '');
    }
}

$viewOrder = null;
$viewItems = [];
if ($viewId > 0 && $slipId < 1) {
    $viewOrder = product_order_get($pdo, $viewId);
    if ($viewOrder) {
        $viewItems = product_order_items($pdo, $viewId);
        $mem = $pdo->prepare('SELECT member_id, full_name, username, phone, email FROM members WHERE id = ? LIMIT 1');
        $mem->execute([(int) $viewOrder['member_id']]);
        $viewOrder['_member'] = $mem->fetch() ?: [];
        $pageTitle = 'Order ' . (string) ($viewOrder['invoice_no'] ?? ('#' . $viewId));
    } else {
        $pageTitle = 'Order not found';
    }
}

$deliveryMap = product_delivery_statuses();
require_once __DIR__ . '/../includes/header.php';

if ($slipOrder):
    $cityLine = trim(implode(', ', array_filter([
        (string) ($slipOrder['shipping_city'] ?? ''),
        (string) ($slipOrder['shipping_state'] ?? ''),
    ])));
    if (!empty($slipOrder['shipping_pincode'])) {
        $cityLine = trim($cityLine . ' - ' . $slipOrder['shipping_pincode'], ' -');
    }
    $qtyTotal = 0;
    foreach ($slipItems as $it) {
        $qtyTotal += (int) ($it['qty'] ?? 0);
    }
?>
<style>
.po-slip-wrap { max-width: 720px; margin: 0 auto 1.5rem; }
.po-slip-actions { display:flex; gap:0.5rem; flex-wrap:wrap; margin-bottom:1rem; }
.po-slip {
    background:#fff;
    border:2px solid #0f172a;
    border-radius:8px;
    overflow:hidden;
    box-shadow:0 10px 28px rgba(15,23,42,.08);
}
.po-slip-bar {
    background:#0f172a;
    color:#fff;
    padding:0.65rem 0.9rem;
    display:flex;
    justify-content:space-between;
    align-items:center;
    gap:0.75rem;
    flex-wrap:wrap;
}
.po-slip-bar strong { font-size:1rem; letter-spacing:0.04em; text-transform:uppercase; }
.po-slip-bar span { font-size:0.82rem; opacity:.9; }
.po-slip-body { padding:1rem 1.1rem 1.15rem; }
.po-slip-fromto {
    display:grid;
    grid-template-columns:1fr 1.4fr;
    gap:0.85rem;
    margin-bottom:0.9rem;
}
.po-slip-box {
    border:1.5px solid #cbd5e1;
    border-radius:6px;
    padding:0.75rem 0.85rem;
    min-height:120px;
}
.po-slip-box.is-to {
    border-width:2.5px;
    border-color:#0f172a;
    background:#f8fafc;
}
.po-slip-box .lbl {
    display:block;
    font-size:0.68rem;
    font-weight:800;
    letter-spacing:0.08em;
    text-transform:uppercase;
    color:#64748b;
    margin-bottom:0.35rem;
}
.po-slip-box.is-to .lbl { color:#0f172a; }
.po-slip-box .name {
    display:block;
    font-size:1.2rem;
    font-weight:800;
    color:#0f172a;
    line-height:1.25;
    margin-bottom:0.35rem;
}
.po-slip-box p { margin:0.15rem 0; color:#334155; font-size:0.95rem; line-height:1.45; }
.po-slip-box .phone {
    margin-top:0.45rem;
    font-size:1.05rem;
    font-weight:800;
    color:#0f172a;
}
.po-slip-meta {
    display:grid;
    grid-template-columns:repeat(3,minmax(0,1fr));
    gap:0.55rem;
    margin-bottom:0.85rem;
}
.po-slip-meta div {
    border:1px solid #e2e8f0;
    border-radius:6px;
    padding:0.5rem 0.65rem;
}
.po-slip-meta span {
    display:block;
    font-size:0.65rem;
    font-weight:700;
    text-transform:uppercase;
    letter-spacing:0.05em;
    color:#94a3b8;
}
.po-slip-meta strong {
    display:block;
    margin-top:0.15rem;
    font-size:0.88rem;
    color:#0f172a;
    word-break:break-word;
}
.po-slip-items {
    width:100%;
    border-collapse:collapse;
    font-size:0.82rem;
}
.po-slip-items th,
.po-slip-items td {
    border-bottom:1px solid #e2e8f0;
    padding:0.4rem 0.35rem;
    text-align:left;
}
.po-slip-items th {
    background:#f1f5f9;
    font-size:0.68rem;
    text-transform:uppercase;
    letter-spacing:0.04em;
    color:#64748b;
}
.po-slip-foot {
    margin-top:0.75rem;
    padding-top:0.55rem;
    border-top:1px dashed #cbd5e1;
    display:flex;
    justify-content:space-between;
    align-items:flex-end;
    gap:0.75rem;
    flex-wrap:wrap;
    font-size:0.78rem;
    color:#64748b;
}
.po-slip-foot strong { color:#0f172a; }
.po-slip-sign {
    text-align:right;
    min-width:120px;
}
.po-slip-sign img {
    display:block;
    max-width:130px;
    max-height:48px;
    margin:0 0 0.2rem auto;
    object-fit:contain;
}
.po-slip-sign span {
    display:block;
    font-size:0.65rem;
    text-transform:uppercase;
    letter-spacing:0.05em;
    color:#94a3b8;
}
.po-slip-sign strong {
    display:block;
    margin-top:0.1rem;
    font-size:0.78rem;
}
@media (max-width:640px) {
    .po-slip-fromto, .po-slip-meta { grid-template-columns:1fr; }
}
@media print {
    @page { size: A6 portrait; margin: 6mm; }
    body { background:#fff !important; }
    .sidebar, .topbar, .flash, .alert,
    .page-banner, .breadcrumbs, .stats-grid, .panel,
    .po-slip-actions, .no-print { display:none !important; }
    .main, .content, .page-content, main, .wrapper {
        margin:0 !important;
        padding:0 !important;
        width:100% !important;
        max-width:none !important;
    }
    .po-slip-wrap { max-width:none; margin:0; }
    .po-slip {
        box-shadow:none;
        border-radius:0;
        border-width:2px;
        -webkit-print-color-adjust:exact;
        print-color-adjust:exact;
    }
    .po-slip-bar {
        background:#0f172a !important;
        color:#fff !important;
        -webkit-print-color-adjust:exact;
        print-color-adjust:exact;
    }
}
</style>

<div class="po-slip-wrap">
    <div class="po-slip-actions no-print">
        <button type="button" class="btn btn-primary" onclick="window.print()">Print Address Slip</button>
        <a href="product-orders.php?id=<?= (int) $slipOrder['id'] ?>" class="btn btn-outline">Back to order</a>
        <a href="product-orders.php" class="btn btn-outline">All orders</a>
    </div>

    <div class="po-slip" id="poAddressSlip">
        <div class="po-slip-bar">
            <strong>Shipping Address Slip</strong>
            <span><?= e((string) $slipOrder['invoice_no']) ?></span>
        </div>
        <div class="po-slip-body">
            <div class="po-slip-fromto">
                <div class="po-slip-box">
                    <span class="lbl">From</span>
                    <span class="name"><?= e($company) ?></span>
                    <?php if ($supportPhone !== ''): ?><p><?= e($supportPhone) ?></p><?php endif; ?>
                    <?php if ($supportEmail !== ''): ?><p><?= e($supportEmail) ?></p><?php endif; ?>
                </div>
                <div class="po-slip-box is-to">
                    <span class="lbl">Deliver To / Ship To</span>
                    <span class="name"><?= e((string) ($slipOrder['shipping_name'] ?? ($slipMember['full_name'] ?? ''))) ?></span>
                    <p><?= nl2br(e((string) ($slipOrder['shipping_address'] ?? ''))) ?></p>
                    <?php if ($cityLine !== ''): ?><p><strong><?= e($cityLine) ?></strong></p><?php endif; ?>
                    <?php if (!empty($slipOrder['shipping_phone'])): ?>
                        <div class="phone">☎ <?= e((string) $slipOrder['shipping_phone']) ?></div>
                    <?php endif; ?>
                </div>
            </div>

            <div class="po-slip-meta">
                <div>
                    <span>Invoice</span>
                    <strong><?= e((string) $slipOrder['invoice_no']) ?></strong>
                </div>
                <div>
                    <span>Member</span>
                    <strong><?= e((string) ($slipMember['member_id'] ?? '—')) ?></strong>
                </div>
                <div>
                    <span>Qty / Amount</span>
                    <strong><?= (int) $qtyTotal ?> pcs · <?= currency((float) $slipOrder['total_amount']) ?></strong>
                </div>
            </div>

            <?php if ($slipItems): ?>
            <table class="po-slip-items">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Product</th>
                        <th>Qty</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($slipItems as $i => $it): ?>
                    <tr>
                        <td><?= $i + 1 ?></td>
                        <td><?= e((string) $it['product_name']) ?></td>
                        <td><?= (int) $it['qty'] ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <?php endif; ?>

            <div class="po-slip-foot">
                <div>
                    Stick this slip on the package · Handle with care<br>
                    Order date: <strong><?= !empty($slipOrder['created_at']) ? e(date('d M Y', strtotime((string) $slipOrder['created_at']))) : '—' ?></strong>
                </div>
                <div class="po-slip-sign">
                    <?php if ($signatureUrl): ?>
                        <img src="<?= e($signatureUrl) ?>" alt="Authorized signature">
                    <?php endif; ?>
                    <span>Authorized Signatory</span>
                    <strong><?= e($company) ?></strong>
                </div>
            </div>
        </div>
    </div>
</div>
<script>
window.addEventListener('load', function () {
    if (new URLSearchParams(window.location.search).get('autoprint') === '1') {
        setTimeout(function () { window.print(); }, 250);
    }
});
</script>
<?php
    require_once __DIR__ . '/../includes/footer.php';
    exit;
endif;

if ($viewId > 0):
    if (!$viewOrder):
?>
<div class="panel">
    <div class="panel-body">
        <div class="alert alert-error">This order was not found. It may have been removed.</div>
        <a href="product-orders.php" class="btn btn-outline">Back to all orders</a>
    </div>
</div>
<?php
        require_once __DIR__ . '/../includes/footer.php';
        exit;
    endif;

    $m = $viewOrder['_member'] ?? [];
    $ds = (string) ($viewOrder['delivery_status'] ?? 'pending');
    if ($ds === '') {
        $ds = 'pending';
    }
    $guide = product_delivery_admin_guide($ds);
    $stepIdx = product_delivery_step_index($ds);
    $timelineSteps = product_delivery_timeline_steps();
    $viewGst = product_order_gst_summary($viewItems);
    $qtyTotal = 0;
    foreach ($viewItems as $it) {
        $qtyTotal += (int) ($it['qty'] ?? 0);
    }
    $cityLine = trim(implode(', ', array_filter([
        (string) ($viewOrder['shipping_city'] ?? ''),
        (string) ($viewOrder['shipping_state'] ?? ''),
    ])));
    if (!empty($viewOrder['shipping_pincode'])) {
        $cityLine = trim($cityLine . ' — ' . $viewOrder['shipping_pincode'], ' —');
    }
    $addrText = trim(implode("\n", array_filter([
        (string) ($viewOrder['shipping_name'] ?? ''),
        (string) ($viewOrder['shipping_phone'] ?? ''),
        (string) ($viewOrder['shipping_address'] ?? ''),
        $cityLine,
    ])));
    $isCancelled = $ds === 'cancelled';
    $isDone = $ds === 'delivered' || $isCancelled;
    $tone = $isCancelled ? 'bad' : ($ds === 'delivered' ? 'ok' : ($stepIdx >= 2 ? 'ship' : 'wait'));
?>
<div class="po-od">
    <div class="po-od-nav">
        <a href="product-orders.php" class="po-od-back">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M15 18l-6-6 6-6"/></svg>
            All orders
        </a>
        <span>Order workspace</span>
    </div>

    <header class="po-od-hero">
        <div class="po-od-hero-main">
            <p class="po-od-kicker">Invoice</p>
            <h1><?= e((string) $viewOrder['invoice_no']) ?></h1>
            <p class="po-od-meta">
                Placed <?= e(date('d M Y, h:i A', strtotime((string) $viewOrder['created_at']))) ?>
                · <?= (int) $qtyTotal ?> <?= $qtyTotal === 1 ? 'item' : 'items' ?>
                · <?= currency((float) $viewOrder['total_amount']) ?>
            </p>
            <div class="po-od-pills">
                <span class="po-od-pill is-pay">Paid: <?= e(ucfirst((string) $viewOrder['status'])) ?></span>
                <span class="po-od-pill is-<?= e($tone) ?>">Delivery: <?= e(product_delivery_label($ds)) ?></span>
            </div>
        </div>
        <div class="po-od-hero-actions">
            <a href="product-orders.php?slip=<?= (int) $viewOrder['id'] ?>&autoprint=1" class="btn btn-primary" target="_blank">Print address slip</a>
            <a href="product-orders.php?slip=<?= (int) $viewOrder['id'] ?>" class="btn btn-outline" target="_blank">Preview slip</a>
        </div>
    </header>

    <section class="po-od-next is-<?= e($tone) ?>">
        <div class="po-od-next-step"><?= $guide['step'] > 0 ? 'Step ' . (int) $guide['step'] . ' of ' . (int) $guide['of'] : 'Closed' ?></div>
        <h2><?= e($guide['title']) ?></h2>
        <p><?= e($guide['body']) ?></p>
        <?php if (!$isDone && $guide['next']):
            $needCourier = in_array($guide['next'], ['shipped', 'out_for_delivery'], true)
                && trim((string) ($viewOrder['courier_name'] ?? '')) === '';
        ?>
        <?php if ($needCourier): ?>
        <p class="po-od-next-form">
            <a href="#poOdUpdate" class="btn btn-primary">Add courier details below</a>
            <span class="po-od-next-hint">Fill courier and tracking, then <?= e(strtolower((string) $guide['next_label'])) ?>.</span>
        </p>
        <?php else: ?>
        <form method="post" class="po-od-next-form">
            <input type="hidden" name="action" value="update_delivery">
            <input type="hidden" name="order_id" value="<?= (int) $viewOrder['id'] ?>">
            <input type="hidden" name="courier_name" value="<?= e((string) ($viewOrder['courier_name'] ?? '')) ?>">
            <input type="hidden" name="tracking_no" value="<?= e((string) ($viewOrder['tracking_no'] ?? '')) ?>">
            <input type="hidden" name="delivery_note" value="<?= e((string) ($viewOrder['delivery_note'] ?? '')) ?>">
            <button type="submit" name="next_status" value="<?= e((string) $guide['next']) ?>" class="btn btn-primary"><?= e((string) $guide['next_label']) ?></button>
            <span class="po-od-next-hint">Or change any field in the form below and save.</span>
        </form>
        <?php endif; endif; ?>
    </section>

    <ol class="po-od-track" aria-label="Delivery progress">
        <?php foreach ($timelineSteps as $i => $key):
            $cls = $isCancelled ? '' : ($i < $stepIdx ? 'is-done' : ($i === $stepIdx ? 'is-now' : ''));
        ?>
        <li class="<?= $cls ?>">
            <span class="po-od-track-dot"><?= $i < $stepIdx && !$isCancelled ? '✓' : (string) ($i + 1) ?></span>
            <strong><?= e($deliveryMap[$key] ?? $key) ?></strong>
        </li>
        <?php endforeach; ?>
    </ol>

    <div class="po-od-grid">
        <div class="po-od-col">
            <article class="po-od-card">
                <div class="po-od-card-head">
                    <h3>Ship to this address</h3>
                    <?php if ($addrText !== ''): ?>
                    <button type="button" class="btn btn-outline btn-sm" data-po-copy="<?= e($addrText) ?>">Copy address</button>
                    <?php endif; ?>
                </div>
                <div class="po-od-addr">
                    <strong><?= e((string) ($viewOrder['shipping_name'] ?? '—')) ?></strong>
                    <?php if (!empty($viewOrder['shipping_phone'])): ?>
                        <a href="tel:<?= e((string) $viewOrder['shipping_phone']) ?>"><?= e((string) $viewOrder['shipping_phone']) ?></a>
                    <?php endif; ?>
                    <p><?= nl2br(e((string) ($viewOrder['shipping_address'] ?? 'No address saved'))) ?></p>
                    <?php if ($cityLine !== ''): ?><p class="po-od-city"><?= e($cityLine) ?></p><?php endif; ?>
                </div>
            </article>

            <article class="po-od-card">
                <div class="po-od-card-head">
                    <h3>Member</h3>
                    <?php if (!empty($viewOrder['member_id'])): ?>
                    <a class="btn btn-outline btn-sm" href="member-view.php?id=<?= (int) $viewOrder['member_id'] ?>">Open profile</a>
                    <?php endif; ?>
                </div>
                <dl class="po-od-kv">
                    <div><dt>Member ID</dt><dd><?= e((string) ($m['member_id'] ?? '—')) ?></dd></div>
                    <div><dt>Name</dt><dd><?= e((string) ($m['full_name'] ?? '—')) ?></dd></div>
                    <div><dt>Phone</dt><dd><?= !empty($m['phone']) ? '<a href="tel:' . e((string) $m['phone']) . '">' . e((string) $m['phone']) . '</a>' : '—' ?></dd></div>
                    <div><dt>Email</dt><dd><?= e((string) ($m['email'] ?? '—')) ?></dd></div>
                </dl>
            </article>

            <article class="po-od-card">
                <div class="po-od-card-head">
                    <h3>Products to pack</h3>
                    <span><?= (int) $qtyTotal ?> pcs</span>
                </div>
                <div class="table-wrap">
                    <table class="data">
                        <thead>
                            <tr><th>Product</th><th>Qty</th><th>GST (incl.)</th><th>Amount</th></tr>
                        </thead>
                        <tbody>
                        <?php if (!$viewItems): ?>
                            <tr><td colspan="4">No items on this order.</td></tr>
                        <?php else: foreach ($viewItems as $it): $itRate = (float) ($it['gst_percent'] ?? 0); ?>
                            <tr>
                                <td>
                                    <strong><?= e($it['product_name']) ?></strong>
                                    <?= !empty($it['sku']) ? '<br><small>' . e($it['sku']) . '</small>' : '' ?>
                                    <?= !empty($it['hsn_code']) ? '<br><small class="muted">HSN ' . e($it['hsn_code']) . '</small>' : '' ?>
                                </td>
                                <td><?= (int) $it['qty'] ?></td>
                                <td><?= $itRate > 0 ? currency((float) $it['gst_amount']) . ' <small>@ ' . e(gst_rate_label($itRate)) . '%</small>' : '<span class="muted">—</span>' ?></td>
                                <td><?= currency((float) $it['line_total']) ?></td>
                            </tr>
                        <?php endforeach; endif; ?>
                        </tbody>
                    </table>
                </div>
                <div class="po-od-totals">
                    <?php if ($viewGst['has_gst']): ?>
                    <div><span>Taxable</span><strong><?= currency($viewGst['taxable_total']) ?></strong></div>
                    <div><span>GST</span><strong><?= currency($viewGst['gst_total']) ?></strong></div>
                    <?php endif; ?>
                    <div class="is-grand"><span>Order total</span><strong><?= currency((float) $viewOrder['total_amount']) ?></strong></div>
                </div>
            </article>
        </div>

        <aside class="po-od-col">
            <article class="po-od-card po-od-update" id="poOdUpdate">
                <div class="po-od-card-head">
                    <h3>Update delivery</h3>
                </div>
                <p class="po-od-form-lead">Change status after you pack, dispatch, or deliver. Courier details are shown to the member.</p>
                <form method="post" class="po-od-form">
                    <input type="hidden" name="action" value="update_delivery">
                    <input type="hidden" name="order_id" value="<?= (int) $viewOrder['id'] ?>">

                    <div class="form-group">
                        <label>Delivery status</label>
                        <select name="delivery_status" required>
                            <?php foreach ($deliveryMap as $k => $lab): ?>
                            <option value="<?= e($k) ?>" <?= $ds === $k ? 'selected' : '' ?>><?= e($lab) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <small>Use the step buttons above for the next action, or pick any status here.</small>
                    </div>
                    <div class="form-group">
                        <label>Courier name</label>
                        <input type="text" name="courier_name" value="<?= e((string) ($viewOrder['courier_name'] ?? '')) ?>" placeholder="Delhivery, BlueDart, India Post…">
                        <small>Required when you mark the order Shipped.</small>
                    </div>
                    <div class="form-group">
                        <label>Tracking / AWB no.</label>
                        <input type="text" name="tracking_no" value="<?= e((string) ($viewOrder['tracking_no'] ?? '')) ?>" placeholder="e.g. 1234 5678 9012">
                        <small>Member can track with this number.</small>
                    </div>
                    <div class="form-group">
                        <label>Note for member (optional)</label>
                        <input type="text" name="delivery_note" value="<?= e((string) ($viewOrder['delivery_note'] ?? '')) ?>" placeholder="Shown on invoice / tracking">
                    </div>
                    <button type="submit" class="btn btn-primary">Save delivery details</button>
                </form>
                <?php if (!empty($viewOrder['shipped_at']) || !empty($viewOrder['delivered_at'])): ?>
                <dl class="po-od-kv po-od-kv-tight">
                    <?php if (!empty($viewOrder['shipped_at'])): ?>
                    <div><dt>Shipped</dt><dd><?= e(date('d M Y, h:i A', strtotime((string) $viewOrder['shipped_at']))) ?></dd></div>
                    <?php endif; ?>
                    <?php if (!empty($viewOrder['delivered_at'])): ?>
                    <div><dt>Delivered</dt><dd><?= e(date('d M Y, h:i A', strtotime((string) $viewOrder['delivered_at']))) ?></dd></div>
                    <?php endif; ?>
                </dl>
                <?php endif; ?>
            </article>
        </aside>
    </div>
</div>
<script>
(function () {
    document.querySelectorAll('[data-po-copy]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var text = btn.getAttribute('data-po-copy') || '';
            if (!text) return;
            var done = function () {
                var old = btn.textContent;
                btn.textContent = 'Copied';
                setTimeout(function () { btn.textContent = old; }, 1400);
            };
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(text).then(done).catch(function () {});
            }
        });
    });
})();
</script>
<?php
    require_once __DIR__ . '/../includes/footer.php';
    exit;
endif;

$total = product_orders_admin_count($pdo, $q, $status, $delivery);
$totalPages = max(1, (int) ceil($total / $perPage));
$rows = product_orders_admin_list($pdo, $perPage, $offset, $q, $status, $delivery);
$stats = product_orders_admin_stats($pdo);
?>

<div class="stats-grid no-print">
    <div class="stat-card accent"><div class="label">All Orders</div><div class="value"><?= (int) $stats['order_count'] ?></div></div>
    <div class="stat-card"><div class="label">Paid Total</div><div class="value" style="font-size:1.25rem"><?= currency((float) $stats['paid_total']) ?></div></div>
    <div class="stat-card"><div class="label">Awaiting Ship</div><div class="value"><?= (int) $stats['pending_ship'] ?></div></div>
    <div class="stat-card"><div class="label">In Transit</div><div class="value"><?= (int) $stats['in_transit'] ?></div></div>
    <div class="stat-card"><div class="label">Delivered</div><div class="value"><?= (int) $stats['delivered_count'] ?></div></div>
</div>

<div class="panel">
    <div class="panel-header">
        <div>
            <h2>Product Orders (<?= $total ?>)</h2>
            <p class="members-sub">Manage shipping &amp; delivery · print address slip for packages</p>
        </div>
    </div>
    <div class="panel-body">
        <form class="filters" method="get">
            <div class="form-group">
                <label>Search</label>
                <input type="text" name="q" value="<?= e($q) ?>" placeholder="Invoice / member / tracking">
            </div>
            <div class="form-group">
                <label>Payment</label>
                <select name="status">
                    <option value="">All</option>
                    <?php foreach (['pending', 'paid', 'cancelled', 'refunded'] as $s): ?>
                    <option value="<?= $s ?>" <?= $status === $s ? 'selected' : '' ?>><?= ucfirst($s) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label>Delivery</label>
                <select name="delivery">
                    <option value="">All</option>
                    <?php foreach ($deliveryMap as $k => $lab): ?>
                    <option value="<?= e($k) ?>" <?= $delivery === $k ? 'selected' : '' ?>><?= e($lab) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <button type="submit" class="btn btn-primary">Filter</button>
        </form>
    </div>
    <div class="table-wrap">
        <table class="data">
            <thead>
                <tr>
                    <th>Invoice</th>
                    <th>Member</th>
                    <th>Total</th>
                    <th>GST (incl.)</th>
                    <th>Ship to</th>
                    <th>Payment</th>
                    <th>Delivery</th>
                    <th>Date</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
            <?php if (!$rows): ?>
                <tr><td colspan="9" class="empty-state">No product orders found.</td></tr>
            <?php else: foreach ($rows as $r):
                $ds = (string) ($r['delivery_status'] ?? 'pending');
            ?>
                <tr>
                    <td><strong><?= e((string) $r['invoice_no']) ?></strong></td>
                    <td>
                        <a href="member-view.php?id=<?= (int) $r['member_id'] ?>"><?= e($r['mid'] . ' — ' . $r['full_name']) ?></a>
                    </td>
                    <td><?= currency((float) $r['total_amount']) ?></td>
                    <td><?= (float) ($r['gst_total'] ?? 0) > 0 ? currency((float) $r['gst_total']) : '—' ?></td>
                    <td>
                        <?= e((string) ($r['shipping_name'] ?? '—')) ?>
                        <?php if (!empty($r['shipping_city'])): ?>
                            <br><small><?= e((string) $r['shipping_city']) ?></small>
                        <?php endif; ?>
                    </td>
                    <td><span class="badge"><?= e(ucfirst((string) $r['status'])) ?></span></td>
                    <td><span class="badge"><?= e(product_delivery_label($ds)) ?></span></td>
                    <td><?= e(date('d M Y H:i', strtotime((string) $r['created_at']))) ?></td>
                    <td style="white-space:nowrap">
                        <a class="btn btn-outline btn-sm" href="product-orders.php?id=<?= (int) $r['id'] ?>">Manage</a>
                        <a class="btn btn-primary btn-sm" href="product-orders.php?slip=<?= (int) $r['id'] ?>&autoprint=1" target="_blank" title="Print shipping address slip">Address Slip</a>
                    </td>
                </tr>
            <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
    <?php list_pager($page, $totalPages); ?>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
