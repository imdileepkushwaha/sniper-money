<?php
/**
 * Franchise Add Wallet Balance — form left, bank/UPI details right 1/3.
 */
$pageTitle = 'Add Wallet Balance';
require_once __DIR__ . '/includes/auth.php';

$currentFranchise = franchise_require_auth($pdo);
$frId = (int) $currentFranchise['id'];
$errors = [];

if (empty($_SESSION['fr_wallet_nonce']) || !is_string($_SESSION['fr_wallet_nonce'])) {
    $_SESSION['fr_wallet_nonce'] = bin2hex(random_bytes(8));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postedNonce = (string) ($_POST['wallet_nonce'] ?? '');
    $sessionNonce = (string) ($_SESSION['fr_wallet_nonce'] ?? '');
    if ($postedNonce === '' || !hash_equals($sessionNonce, $postedNonce)) {
        $errors[] = 'This request was already submitted or expired. Refresh and try again.';
    } else {
        $_SESSION['fr_wallet_nonce'] = bin2hex(random_bytes(8));
        $amount = (float) ($_POST['amount'] ?? 0);
        $mode = (string) ($_POST['payment_mode'] ?? 'upi');
        $utr = trim((string) ($_POST['utr_reference'] ?? ''));
        $note = trim((string) ($_POST['note'] ?? ''));
        $result = franchise_wallet_submit($pdo, $frId, $amount, $mode, $utr, $note, $_FILES['proof'] ?? []);
        if ($result['ok']) {
            flash('success', 'Wallet request submitted. Admin will approve and credit the amount.');
            header('Location: wallet.php');
            exit;
        }
        $errors[] = $result['error'] ?? 'Could not submit request.';
    }
}

require_once __DIR__ . '/includes/header.php';

franchise_wallet_close_duplicate_pendings($pdo);
$currentFranchise = franchise_get($pdo, $frId) ?: $currentFranchise;
$joiningNeed = franchise_joining_amount($currentFranchise);
$joiningDue = franchise_joining_required($currentFranchise);
$history = franchise_wallet_history($pdo, $frId);
$walletBal = (float) ($currentFranchise['wallet_balance'] ?? 0);
$postedAmount = $joiningDue ? number_format($joiningNeed, 2, '.', '') : (string) ($_POST['amount'] ?? '');
$postedMode = strtolower((string) ($_POST['payment_mode'] ?? 'upi'));
if (!in_array($postedMode, ['online', 'upi', 'cash'], true)) {
    $postedMode = 'upi';
}
$postedUtr = (string) ($_POST['utr_reference'] ?? '');
$postedNote = (string) ($_POST['note'] ?? '');

$payBanks = [];
try {
    bank_accounts_ensure_columns($pdo);
    $payBanks = $pdo->query("
        SELECT a.account_name, a.account_number, a.ifsc_code, a.branch_name, a.account_type,
               a.upi_id, a.qr_code, b.name AS bank_name
        FROM bank_accounts a
        JOIN banks b ON b.id = a.bank_id
        WHERE a.status = 'active'
        ORDER BY a.id ASC
        LIMIT 5
    ")->fetchAll();
} catch (Throwable $e) {
    $payBanks = [];
}
?>

<div class="fr-wallet">
    <div class="fr-wallet-hero">
        <div class="fr-wallet-hero-copy">
            <span>Current wallet balance</span>
            <strong>₹<?= number_format($walletBal, 2) ?></strong>
        </div>
        <?php if ($joiningDue): ?>
            <div class="fr-wallet-hero-note">
                First deposit must be exactly <b>₹<?= number_format($joiningNeed, 2) ?></b>
            </div>
        <?php endif; ?>
    </div>

    <?php if ($joiningDue): ?>
    <div class="alert alert-danger">
        First wallet deposit of <strong>₹<?= number_format($joiningNeed, 2) ?></strong> is required for this franchise type.
        After admin approval you can buy stock / use the panel normally.
    </div>
    <?php endif; ?>

    <div class="panel fr-wallet-panel">
        <div class="panel-header">
            <div>
                <h2>Add Wallet Balance</h2>
                <p class="fr-wallet-sub">Pay company account, then submit transaction reference and proof. Admin approval credits your wallet.</p>
            </div>
        </div>
        <div class="panel-body">
            <?php if ($errors): ?>
                <div class="alert alert-danger" style="margin-bottom:1.1rem"><?= e(implode(' ', $errors)) ?></div>
            <?php endif; ?>

            <div class="fr-wallet-split">
                <form method="post" enctype="multipart/form-data" id="frWalletForm" class="fr-wallet-form">
                    <input type="hidden" name="wallet_nonce" value="<?= e((string) $_SESSION['fr_wallet_nonce']) ?>">

                    <div class="form-group">
                        <label for="frAmount">Amount *</label>
                        <input type="number" step="0.01" min="1" name="amount" id="frAmount" required
                            value="<?= e($postedAmount) ?>"
                            <?= $joiningDue ? 'readonly' : '' ?>
                            placeholder="Enter amount">
                    </div>

                    <div class="form-group">
                        <label>Payment Mode *</label>
                        <div class="fr-mode-grid" data-fr-mode-grid>
                            <?php
                            $modes = [
                                'online' => ['Online', 'Bank transfer'],
                                'upi' => ['UPI', 'Scan & pay'],
                                'cash' => ['Cash', 'Office deposit'],
                            ];
                            foreach ($modes as $k => [$label, $hint]):
                            ?>
                            <label class="fr-mode-chip<?= $postedMode === $k ? ' is-on' : '' ?>">
                                <input type="radio" name="payment_mode" value="<?= e($k) ?>" <?= $postedMode === $k ? 'checked' : '' ?> data-fr-mode>
                                <strong><?= e($label) ?></strong>
                                <small><?= e($hint) ?></small>
                            </label>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <div class="form-group" id="frUtrWrap">
                        <label for="frUtr">Transaction reference *</label>
                        <input type="text" name="utr_reference" id="frUtr" value="<?= e($postedUtr) ?>" placeholder="Transaction ID" autocomplete="off">
                    </div>

                    <div class="form-group" id="frProofWrap">
                        <label for="frProofInput">Payment Proof *</label>
                        <input type="file" name="proof" id="frProofInput" accept="image/jpeg,image/png,image/webp">
                        <small style="color:#64748b">JPG, PNG or WebP · max 3MB</small>
                    </div>

                    <div class="form-group" id="frCashNote" hidden>
                        <div class="alert" style="margin:0;background:#f0fdf4;border:1px solid #bbf7d0;color:#166534">
                            Cash top-up: pay at company / collector, then submit. Transaction reference and payment proof are not required.
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="frNote">Note</label>
                        <textarea name="note" id="frNote" rows="3" placeholder="Optional remark"><?= e($postedNote) ?></textarea>
                    </div>

                    <div class="fr-wallet-actions">
                        <button type="submit" class="btn btn-primary" id="frWalletSubmit">Submit Top-up Request</button>
                    </div>
                </form>

                <aside class="fr-wallet-pay" aria-label="Company payment details">
                    <div class="fr-wallet-pay-online" data-fr-pay-online<?= $postedMode === 'online' ? '' : ' hidden' ?>>
                        <h3>Bank account details</h3>
                        <?php if ($payBanks): ?>
                            <?php foreach ($payBanks as $ba):
                                $acctNo = trim((string) ($ba['account_number'] ?? ''));
                                $ifsc = trim((string) ($ba['ifsc_code'] ?? ''));
                                $holder = trim((string) ($ba['account_name'] ?? ''));
                                $branch = trim((string) ($ba['branch_name'] ?? ''));
                            ?>
                            <article class="fr-pay-card">
                                <strong><?= e($ba['bank_name'] ?? 'Bank') ?></strong>
                                <?php if ($holder !== ''): ?><div><span>Name</span><b><?= e($holder) ?></b></div><?php endif; ?>
                                <?php if ($acctNo !== ''): ?><div><span>A/C</span><b><?= e($acctNo) ?></b>
                                    <button type="button" class="btn btn-outline btn-sm" data-fr-copy="<?= e($acctNo) ?>">Copy</button>
                                </div><?php endif; ?>
                                <?php if ($ifsc !== ''): ?><div><span>IFSC</span><b><?= e($ifsc) ?></b>
                                    <button type="button" class="btn btn-outline btn-sm" data-fr-copy="<?= e($ifsc) ?>">Copy</button>
                                </div><?php endif; ?>
                                <?php if ($branch !== ''): ?><div><span>Branch</span><b><?= e($branch) ?></b></div><?php endif; ?>
                            </article>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <p class="fr-pay-empty">No bank details configured. Ask admin to add active bank accounts.</p>
                        <?php endif; ?>
                    </div>

                    <div class="fr-wallet-pay-upi" data-fr-pay-upi<?= $postedMode === 'upi' ? '' : ' hidden' ?>>
                        <h3>UPI payment</h3>
                        <?php
                        $upiShown = false;
                        foreach ($payBanks as $ba):
                            $upiId = trim((string) ($ba['upi_id'] ?? ''));
                            $qrUrl = function_exists('bank_qr_url') ? bank_qr_url($ba['qr_code'] ?? null) : null;
                            if ($upiId === '' && !$qrUrl) {
                                continue;
                            }
                            $upiShown = true;
                        ?>
                        <article class="fr-pay-card">
                            <?php if ($qrUrl): ?>
                                <img src="<?= e($qrUrl) ?>" alt="UPI QR" class="fr-pay-qr">
                            <?php endif; ?>
                            <?php if ($upiId !== ''): ?>
                                <div><span>UPI ID</span><b><?= e($upiId) ?></b>
                                    <button type="button" class="btn btn-outline btn-sm" data-fr-copy="<?= e($upiId) ?>">Copy</button>
                                </div>
                            <?php endif; ?>
                            <?php $upiHolder = trim((string) ($ba['account_name'] ?? '')); ?>
                            <small><?= e($ba['bank_name'] ?? '') ?><?= $upiHolder !== '' ? ' · ' . e($upiHolder) : '' ?></small>
                        </article>
                        <?php endforeach; ?>
                        <?php if (!$upiShown): ?>
                            <p class="fr-pay-empty"><?= $payBanks ? 'No UPI ID / QR configured on bank accounts.' : 'No bank details added.' ?></p>
                        <?php endif; ?>
                    </div>

                    <div class="fr-wallet-pay-cash" data-fr-pay-cash<?= $postedMode === 'cash' ? '' : ' hidden' ?>>
                        <h3>Cash deposit</h3>
                        <p class="fr-pay-empty">Deposit cash at the company office / authorised collector, then submit this form without a transaction reference.</p>
                    </div>
                </aside>
            </div>
        </div>
    </div>

    <div class="panel fr-wallet-panel">
        <div class="panel-header"><h2>Wallet History</h2></div>
        <div class="table-wrap">
            <table class="data">
                <thead>
                    <tr>
                        <th>Date</th>
                        <th>Particulars</th>
                        <th>Reference</th>
                        <th>Amount</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                <?php if (!$history): ?>
                    <tr><td colspan="5">No wallet entries yet.</td></tr>
                <?php else: foreach ($history as $h): ?>
                    <tr>
                        <td><?= e($h['at']) ?></td>
                        <td><?= e($h['label']) ?></td>
                        <td><small><?= e($h['ref']) ?></small></td>
                        <td style="font-weight:700;color:#047857">+₹<?= number_format((float) $h['amount'], 2) ?></td>
                        <td><?= status_badge($h['status']) ?></td>
                    </tr>
                <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
<script>
(function () {
    var form = document.getElementById('frWalletForm');
    var submitBtn = document.getElementById('frWalletSubmit');
    if (form && submitBtn) {
        form.addEventListener('submit', function () {
            submitBtn.disabled = true;
            submitBtn.textContent = 'Submitting...';
        });
    }

    var modeInputs = document.querySelectorAll('[data-fr-mode]');
    var chips = document.querySelectorAll('.fr-mode-chip');
    var utrWrap = document.getElementById('frUtrWrap');
    var proofWrap = document.getElementById('frProofWrap');
    var cashNote = document.getElementById('frCashNote');
    var utrInput = document.getElementById('frUtr');
    var proofInput = document.getElementById('frProofInput');
    var onlineBox = document.querySelector('[data-fr-pay-online]');
    var upiBox = document.querySelector('[data-fr-pay-upi]');
    var cashBox = document.querySelector('[data-fr-pay-cash]');

    function currentMode() {
        var checked = document.querySelector('[data-fr-mode]:checked');
        return checked ? checked.value : 'upi';
    }

    function syncMode() {
        var mode = currentMode();
        var cash = mode === 'cash';
        chips.forEach(function (chip) {
            var inp = chip.querySelector('input');
            chip.classList.toggle('is-on', !!(inp && inp.checked));
        });
        if (utrWrap) utrWrap.style.display = cash ? 'none' : '';
        if (proofWrap) proofWrap.style.display = cash ? 'none' : '';
        if (cashNote) cashNote.hidden = !cash;
        if (utrInput) {
            utrInput.required = !cash;
            if (cash) utrInput.value = '';
        }
        if (proofInput) proofInput.required = !cash;
        if (onlineBox) onlineBox.hidden = mode !== 'online';
        if (upiBox) upiBox.hidden = mode !== 'upi';
        if (cashBox) cashBox.hidden = mode !== 'cash';
    }

    modeInputs.forEach(function (el) { el.addEventListener('change', syncMode); });
    syncMode();

    document.querySelectorAll('[data-fr-copy]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var value = btn.getAttribute('data-fr-copy') || '';
            if (!value || !navigator.clipboard) return;
            navigator.clipboard.writeText(value).then(function () {
                var prev = btn.textContent;
                btn.textContent = 'Copied';
                setTimeout(function () { btn.textContent = prev; }, 1200);
            });
        });
    });
})();
</script>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
