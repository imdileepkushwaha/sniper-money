<?php
$pageTitle = 'Topup Wallet';
require_once __DIR__ . '/../includes/wallet_topup.php';
require_once __DIR__ . '/../includes/sniper_plan.php';
require_once __DIR__ . '/includes/auth.php';
require_user();
if (sniper_plan_enabled()) {
    sniper_plan_ensure_schema($pdo);
}
feature_guard_user_page('wallet-topup');

$user = current_user($pdo);
if (!$user || ($user['status'] ?? '') === 'blocked') {
    unset($_SESSION['user_id'], $_SESSION['user_name'], $_SESSION['user_code']);
    header('Location: login.php');
    exit;
}

wallet_topup_ensure_requests_table($pdo);
$uid = (int) $user['id'];
$errors = [];
$openAdd = isset($_GET['add']) || isset($_POST['add']);

$depositNetwork = wallet_topup_deposit_network();
$depositAddress = wallet_topup_deposit_address();
$depositReady = wallet_topup_deposit_ready();
$depositMode = wallet_topup_deposit_mode_label();
$depositQrUrl = wallet_topup_deposit_qr_url();

$form = [
    'amount' => $_POST['amount'] ?? '',
    'payment_mode' => $depositMode,
    'utr_reference' => $_POST['utr_reference'] ?? '',
    'note' => $_POST['note'] ?? '',
];

$next = (string) ($_GET['next'] ?? $_POST['next'] ?? '');
if (!in_array($next, ['shop', 'checkout', 'invest'], true)) {
    $next = '';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'add_money') {
    $openAdd = true;
    $amount = function_exists('app_parse_money') ? app_parse_money($_POST['amount'] ?? 0) : (float) ($_POST['amount'] ?? 0);
    $mode = $depositMode;
    $utr = trim((string) ($_POST['utr_reference'] ?? ''));
    $note = trim((string) ($_POST['note'] ?? ''));
    $proofPath = null;

    $up = wallet_topup_store_proof($_FILES['payment_proof'] ?? [], $uid);
    if (!$up['ok']) {
        $errors[] = $up['error'] ?? 'Proof upload failed.';
    } else {
        $proofPath = $up['path'];
    }

    if (!$errors) {
        $res = wallet_topup_submit_request($pdo, $uid, $amount, $mode, $utr, $proofPath, $note !== '' ? $note : null);
        if ($res['ok']) {
            flash('success', 'Add Money request submitted. Amount shows in Topup Wallet after admin approval. Then you can invest.');
            $back = 'wallet-topup.php';
            if ($next === 'invest') {
                $back = 'invest-fund.php';
            } elseif (in_array($next, ['shop', 'checkout'], true)) {
                $back = 'wallet-topup.php?next=' . rawurlencode($next);
            }
            header('Location: ' . $back);
            exit;
        }
        if ($proofPath) {
            $orphan = BASE_PATH . DIRECTORY_SEPARATOR . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $proofPath);
            if (is_file($orphan)) {
                @unlink($orphan);
            }
        }
        $errors[] = $res['error'] ?? 'Could not submit request.';
    }

    $form['amount'] = $_POST['amount'] ?? '';
    $form['payment_mode'] = $mode;
    $form['utr_reference'] = $utr;
    $form['note'] = $note;
}

$balances = wallet_get_balances($pdo, $uid);
$balance = (float) ($balances['topup'] ?? 0);
$pendingSum = wallet_topup_member_pending_sum($pdo, $uid);
$requests = wallet_topup_member_requests($pdo, $uid, 100000);
$pendingCount = 0;
foreach ($requests as $rq) {
    if (($rq['status'] ?? '') === 'pending') {
        $pendingCount++;
    }
}
[$requests, $reqPage, $reqPages] = list_slice($requests);
$lTotal = wallet_ledger_count($pdo, $uid, 'topup');
$lPages = list_page_count($lTotal);
$lpage = list_page_clamp($lTotal, null, 'lpage');
$ledgerRows = wallet_ledger_rows($pdo, $uid, 'topup', list_per_page(), ($lpage - 1) * list_per_page());
$sniperOn = sniper_plan_enabled();
$types = wallet_types();
$meta = $types['topup'] ?? ['label' => 'Topup Wallet', 'desc' => 'Add money by USDT scan. Use only for invest.'];

require_once __DIR__ . '/includes/header.php';
$flash = get_flash();
$walletIco = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20"/></svg>';
?>
<div class="wm wtp">
    <div class="wm-top">
        <a href="<?= $next === 'invest' ? 'invest-fund.php' : 'wallet.php' ?>" class="wm-back" aria-label="Back">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M15 18l-6-6 6-6"/></svg>
        </a>
        <h1>Topup Wallet</h1>
        <span class="wm-top-spacer" aria-hidden="true"></span>
    </div>

    <?php if ($flash): ?>
        <div class="up-alert up-alert-<?= $flash['type'] === 'error' ? 'err' : 'ok' ?>"><?= e($flash['message']) ?></div>
    <?php endif; ?>

    <section class="wm-hero">
        <span class="wm-hero-ico" aria-hidden="true"><?= $walletIco ?></span>
        <div class="wm-hero-copy">
            <small><?= e($user['member_id']) ?> · Topup Wallet</small>
            <strong><?= currency($balance) ?></strong>
            <p><?= e((string) ($meta['desc'] ?? 'Scan USDT, add to Topup, then invest.')) ?></p>
        </div>
    </section>

    <div class="wm-stats">
        <article class="wm-stat is-total">
            <div class="wm-stat-head">
                <span class="wm-stat-ico" aria-hidden="true"><?= $walletIco ?></span>
                <span class="wm-stat-label">Balance</span>
            </div>
            <strong><?= currency($balance) ?></strong>
            <small>Ready to invest</small>
        </article>
        <article class="wm-stat is-count">
            <div class="wm-stat-head">
                <span class="wm-stat-ico" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>
                </span>
                <span class="wm-stat-label">Pending</span>
            </div>
            <strong><?= currency($pendingSum) ?></strong>
            <small><?= (int) $pendingCount ?> awaiting approval</small>
        </article>
    </div>

    <p class="wm-note">Scan USDT and submit the hash. After admin approval the amount shows here. Invest only after Topup Wallet is credited.</p>

    <div class="wm-actions">
        <a href="#wtpAdd" class="is-primary">Scan &amp; Add</a>
        <?php if ($sniperOn): ?>
        <a href="invest-fund.php">Invest Fund</a>
        <?php if (false): // Wallet-to-wallet transfer hidden ?>
        <a href="wallet-transfer.php?to=topup">Transfer</a>
        <?php endif; ?>
        <?php endif; ?>
        <a href="wallet.php">All wallets</a>
    </div>

    <section class="wm-card up-match-card" id="wtpAdd">
        <?php user_panel_head('gold', 'USDT scan', 'Scan & Add Money', 'wallet'); ?>
        <div class="up-panel-body">
            <?php if ($errors): ?>
            <div class="up-alert up-alert-err" role="alert">
                <?php foreach ($errors as $err): ?>
                    <p><?= e($err) ?></p>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>

            <?php if ($depositReady): ?>
            <div class="wal-usdt-card">
                <div class="wal-usdt-net">
                    <span><?= e($depositMode) ?></span>
                    <small>Scan QR in your USDT wallet app</small>
                </div>
                <div class="wal-upi-qr-wrap">
                    <?php if ($depositQrUrl): ?>
                        <img src="<?= e($depositQrUrl) ?>" alt="USDT wallet QR" class="wal-pay-qr">
                    <?php else: ?>
                        <div class="wal-usdt-qr" data-usdt-qr="<?= e($depositAddress) ?>"></div>
                    <?php endif; ?>
                    <span>Scan to pay</span>
                </div>
                <div class="wal-usdt-addr">
                    <small>Wallet address</small>
                    <strong><?= e($depositAddress) ?></strong>
                    <button type="button" class="wal-bank-copy" data-wal-copy="<?= e($depositAddress) ?>">Copy address</button>
                </div>
                <p class="wal-usdt-hint">Send only <?= e($depositMode) ?> to this address. Then paste the transaction hash and upload the screenshot.</p>
            </div>
            <?php else: ?>
            <div class="wm-empty">
                <strong>USDT address not set</strong>
                <p>Ask admin to add the company USDT address.</p>
            </div>
            <?php endif; ?>

            <form method="post" enctype="multipart/form-data" class="wtp-form" id="wtpAddForm">
                <input type="hidden" name="action" value="add_money">
                <input type="hidden" name="add" value="1">
                <?php if ($next !== ''): ?><input type="hidden" name="next" value="<?= e($next) ?>"><?php endif; ?>
                <input type="hidden" name="payment_mode" value="<?= e($depositMode) ?>">
                <div class="up-field">
                    <label for="amount">Amount (USDT)</label>
                    <input type="number" name="amount" id="amount" min="1" step="0.01" required value="<?= e((string) $form['amount']) ?>" placeholder="Enter USDT amount">
                </div>
                <div class="up-field">
                    <label for="utr_reference">USDT transaction hash</label>
                    <input type="text" name="utr_reference" id="utr_reference" maxlength="100" required value="<?= e($form['utr_reference']) ?>" placeholder="Paste transaction hash">
                </div>
                <div class="up-field">
                    <label>Payment proof</label>
                    <label class="wal-upbox">
                        <input type="file" name="payment_proof" id="payment_proof" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp" required>
                        <span class="wal-upbox-ico" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M21 15v4a2 2 0 01-2 2H5a2 2 0 01-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" y1="3" x2="12" y2="15"/></svg>
                        </span>
                        <span class="wal-upbox-text">
                            <strong>Upload screenshot</strong>
                            <span>JPG, PNG or WebP · max 3MB</span>
                            <span data-wal-file-name class="wal-upbox-file"></span>
                        </span>
                    </label>
                </div>
                <div class="up-field">
                    <label for="note">Note (optional)</label>
                    <input type="text" name="note" id="note" maxlength="200" value="<?= e($form['note']) ?>" placeholder="Optional remark">
                </div>
                <button type="submit" class="wtp-submit"<?= $depositReady ? '' : ' disabled' ?>>Submit Request</button>
            </form>
        </div>
    </section>

    <section class="wm-card up-match-card">
        <?php user_panel_head('blue', (int) $pendingCount . ' pending', 'Add money requests', 'list'); ?>
        <div class="up-panel-body">
        <?php if (!$requests): ?>
            <div class="wm-empty">
                <strong>No topup requests yet</strong>
                <p>Scan USDT above and submit the hash. Credit comes after admin approval.</p>
            </div>
        <?php else: ?>
            <div class="wm-list">
                <?php foreach ($requests as $r):
                    $st = (string) ($r['status'] ?? 'pending');
                    $proofUrl = wallet_topup_proof_url($r['payment_proof'] ?? null);
                    $rowClass = $st === 'approved' ? ' is-in' : ($st === 'rejected' ? ' is-out' : '');
                    ?>
                    <article class="wm-row<?= $rowClass ?>">
                        <div class="wm-row-top">
                            <div>
                                <strong><?= currency((float) $r['amount']) ?></strong>
                                <span><?= e($r['payment_mode'] ?? 'USDT') ?> · <?= e($r['utr_reference'] ?? '—') ?></span>
                            </div>
                            <b><?= e(ucfirst($st)) ?></b>
                        </div>
                        <div class="wm-row-foot">
                            <time><?= e(app_datetime($r['created_at'], 'd M Y, h:i A')) ?></time>
                            <span>
                                <?php if ($proofUrl): ?>
                                    <a href="<?= e($proofUrl) ?>" target="_blank" rel="noopener">Proof</a>
                                <?php else: ?>
                                    <?= e($r['admin_note'] ?: '—') ?>
                                <?php endif; ?>
                            </span>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
            <?php list_pager($reqPage, $reqPages); ?>
        <?php endif; ?>
        </div>
    </section>

    <section class="wm-card up-match-card">
        <?php user_panel_head('gold', (int) $lTotal . ' entr' . ((int) $lTotal === 1 ? 'y' : 'ies'), 'Topup ledger', 'list'); ?>
        <div class="up-panel-body">
        <?php if (!$ledgerRows): ?>
            <div class="wm-empty">
                <strong>No ledger entries yet</strong>
                <p>Approved add money, admin credit and invest debits will show here.</p>
            </div>
        <?php else: ?>
            <div class="wm-list">
                <?php foreach ($ledgerRows as $row):
                    $isCredit = ($row['direction'] ?? '') === 'credit';
                    ?>
                    <article class="wm-row<?= $isCredit ? ' is-in' : ' is-out' ?>">
                        <div class="wm-row-top">
                            <div>
                                <strong><?= e(wallet_ref_label((string) $row['ref_type'])) ?></strong>
                                <span><?= e($row['note'] ?: '—') ?></span>
                            </div>
                            <b class="<?= $isCredit ? 'is-in' : 'is-out' ?>"><?= $isCredit ? '+' : '−' ?><?= currency((float) $row['amount']) ?></b>
                        </div>
                        <div class="wm-row-foot">
                            <time><?= e(app_datetime($row['created_at'], 'd M Y, h:i A')) ?></time>
                            <span>Bal <?= currency((float) $row['balance_after']) ?></span>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
            <?php list_pager($lpage, $lPages, null, 'lpage'); ?>
        <?php endif; ?>
        </div>
    </section>
</div>

<script src="../assets/js/qrcode-generator.js?v=<?= (int) @filemtime(__DIR__ . '/../assets/js/qrcode-generator.js') ?>"></script>
<script src="../assets/js/usdt-qr.js?v=<?= (int) @filemtime(__DIR__ . '/../assets/js/usdt-qr.js') ?>"></script>
<script>
(function () {
    var proofInput = document.getElementById('payment_proof');
    var fileName = document.querySelector('[data-wal-file-name]');
    if (proofInput && fileName) {
        var upbox = proofInput.closest('.wal-upbox');
        proofInput.addEventListener('change', function () {
            var name = proofInput.files && proofInput.files[0] ? proofInput.files[0].name : '';
            fileName.textContent = name;
            if (upbox) upbox.classList.toggle('has-file', !!name);
        });
    }
    document.querySelectorAll('[data-wal-copy]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var value = btn.getAttribute('data-wal-copy') || '';
            if (!value || !navigator.clipboard) return;
            navigator.clipboard.writeText(value).then(function () {
                var prev = btn.textContent;
                btn.textContent = 'Copied';
                btn.classList.add('is-copied');
                setTimeout(function () {
                    btn.textContent = prev;
                    btn.classList.remove('is-copied');
                }, 1200);
            });
        });
    });
    <?php if ($openAdd || $errors): ?>
    var addCard = document.getElementById('wtpAdd');
    if (addCard) {
        try { addCard.scrollIntoView({ block: 'start', behavior: 'smooth' }); } catch (e) {}
    }
    <?php endif; ?>
})();
</script>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
