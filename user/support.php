<?php
$pageTitle = 'Support';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/../includes/support.php';
require_user();

$tkUid = (int) $_SESSION['user_id'];
support_ensure_tables($pdo);
$tkErrors = [];
$tkForm = ['type' => 'support', 'category' => '', 'priority' => 'medium', 'subject' => '', 'reference' => '', 'message' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'create_ticket') {
    foreach ($tkForm as $k => $v) {
        $tkForm[$k] = trim((string) ($_POST[$k] ?? $v));
    }
    if (!csrf_verify()) {
        $tkErrors[] = 'Your session expired. Please reload the page and try again.';
    } else {
        $res = support_create_ticket($pdo, $tkUid, $tkForm, $_FILES['attachment'] ?? []);
        if ($res['ok']) {
            flash('success', 'Ticket ' . support_ticket_label($res['ticket_no']) . ' raised. Our team will reply here soon.');
            header('Location: support-ticket.php?id=' . (int) $res['id']);
            exit;
        }
        $tkErrors[] = $res['error'];
    }
}

$tkStatus = (string) ($_GET['status'] ?? '');
$tkAll = support_member_tickets($pdo, $tkUid, 10000);
$tkCounts = ['open' => 0, 'answered' => 0, 'closed' => 0];
foreach ($tkAll as $t) {
    $key = $t['status'] === 'in_progress' ? 'open' : $t['status'];
    $tkCounts[$key] = ($tkCounts[$key] ?? 0) + 1;
}
$tkRows = array_values(array_filter($tkAll, static function ($t) use ($tkStatus) {
    if ($tkStatus === '') {
        return true;
    }
    return $tkStatus === 'open' ? in_array($t['status'], ['open', 'in_progress'], true) : $t['status'] === $tkStatus;
}));
[$tkRows, $listPage, $listPages] = list_slice($tkRows);
$tkShowForm = $tkErrors || isset($_GET['new']);

require_once __DIR__ . '/includes/header.php';
$tkFlash = get_flash();

$supportEmail = trim((string) setting('support_email', setting('contact_email', '')));
$supportPhone = trim((string) setting('contact_phone', ''));
$supportWa = preg_replace('/\D+/', '', (string) setting('contact_whatsapp', ''));
$needsActivation = empty($user['package_id']);
$canUpgrade = !$needsActivation && activation_can_upgrade($pdo, $user);
$upgradePending = false;
if (!$needsActivation) {
    $upPending = activation_pending_request($pdo, (int) $user['id']);
    $upgradePending = $upPending && (($upPending['request_type'] ?? '') === 'upgrade');
}
$showUpgradeTile = $canUpgrade || $upgradePending;
$sniperInvest = function_exists('activation_sniper_amount_mode') && activation_sniper_amount_mode();
$activateHref = $sniperInvest ? 'invest-fund.php' : 'activate.php';
?>
<div class="spm">
    <div class="spm-top">
        <a href="settings.php" class="spm-back" aria-label="Back to settings">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M15 18l-6-6 6-6"/></svg>
        </a>
        <h1>Support</h1>
        <span class="spm-top-spacer" aria-hidden="true"></span>
    </div>

    <section class="spm-hero">
        <span class="spm-hero-ico" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M21 15a2 2 0 01-2 2H7l-4 4V5a2 2 0 012-2h14a2 2 0 012 2z"/></svg>
        </span>
        <div class="spm-hero-copy">
            <strong>Help desk</strong>
            <small>Member ID <?= e($user['member_id'] ?? '') ?></small>
            <p>Raise a ticket and our team replies right here.</p>
        </div>
        <a href="support.php?new=1#new-ticket" class="spm-raise">Raise</a>
    </section>

    <?php if ($tkFlash): ?>
        <div class="up-alert up-alert-<?= $tkFlash['type'] === 'error' ? 'err' : 'ok' ?>"><?= e($tkFlash['message']) ?></div>
    <?php endif; ?>

    <div class="spm-stats">
        <a href="support.php" class="spm-stat is-total<?= $tkStatus === '' ? ' is-active' : '' ?>">
            <span class="spm-stat-head">
                <span class="spm-stat-ico" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 19V9"/><path d="M10 19V5"/><path d="M16 19v-7"/><path d="M22 19V8"/></svg>
                </span>
                <span class="spm-stat-label">All</span>
            </span>
            <strong><?= count($tkAll) ?></strong>
            <small>All tickets</small>
        </a>
        <a href="support.php?status=open" class="spm-stat is-pending<?= $tkStatus === 'open' ? ' is-active' : '' ?>">
            <span class="spm-stat-head">
                <span class="spm-stat-ico" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="8"/><path d="M12 8v4l2.5 1.5"/></svg>
                </span>
                <span class="spm-stat-label">Open</span>
            </span>
            <strong><?= (int) $tkCounts['open'] ?></strong>
            <small>Waiting</small>
        </a>
        <a href="support.php?status=answered" class="spm-stat is-paid<?= $tkStatus === 'answered' ? ' is-active' : '' ?>">
            <span class="spm-stat-head">
                <span class="spm-stat-ico" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 6L9 17l-5-5"/></svg>
                </span>
                <span class="spm-stat-label">Answered</span>
            </span>
            <strong><?= (int) $tkCounts['answered'] ?></strong>
            <small>Replied</small>
        </a>
        <a href="support.php?status=closed" class="spm-stat is-wallet<?= $tkStatus === 'closed' ? ' is-active' : '' ?>">
            <span class="spm-stat-head">
                <span class="spm-stat-ico" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="4" y="5" width="16" height="14" rx="2"/><path d="M8 12h8"/></svg>
                </span>
                <span class="spm-stat-label">Closed</span>
            </span>
            <strong><?= (int) $tkCounts['closed'] ?></strong>
            <small>Resolved</small>
        </a>
    </div>

    <section class="spm-card up-match-card" id="new-ticket">
        <?php user_panel_head('coral', 'Support', 'Raise a ticket', 'ticket', '<button type="button" class="spm-toggle" id="tkToggle">' . ($tkShowForm ? 'Hide' : 'Open form') . '</button>'); ?>
        <div class="up-panel-body">
        <div class="spm-form-body" id="tkFormBody"<?= $tkShowForm ? '' : ' hidden' ?>>
            <?php foreach ($tkErrors as $err): ?>
                <div class="up-alert up-alert-err"><?= e($err) ?></div>
            <?php endforeach; ?>
            <form method="post" enctype="multipart/form-data" class="spm-form" autocomplete="off" id="tkForm">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="create_ticket">

                <div class="spm-field">
                    <span class="spm-label">Ticket type <b>*</b></span>
                    <div class="spm-types" role="radiogroup" aria-label="Ticket type">
                        <?php foreach (support_type_options() as $k => $label): ?>
                            <label class="tkf-type spm-type<?= $tkForm['type'] === $k ? ' is-on' : '' ?>">
                                <input type="radio" name="type" value="<?= e($k) ?>" <?= $tkForm['type'] === $k ? 'checked' : '' ?> required>
                                <span><?= e($label) ?></span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                </div>

                <label class="spm-field">
                    <span class="spm-label">Category <b>*</b></span>
                    <select name="category" id="tk_category" required>
                        <option value="">Select category</option>
                        <?php foreach (support_categories() as $k => $label): ?>
                            <option value="<?= e($k) ?>" <?= $tkForm['category'] === $k ? 'selected' : '' ?>><?= e($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label class="spm-field">
                    <span class="spm-label">Priority <b>*</b></span>
                    <select name="priority" id="tk_priority" required>
                        <?php foreach (support_priorities() as $k => $label): ?>
                            <option value="<?= e($k) ?>" <?= $tkForm['priority'] === $k ? 'selected' : '' ?>><?= e($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label class="spm-field">
                    <span class="spm-label">Subject <b>*</b></span>
                    <input type="text" name="subject" id="tk_subject" required minlength="5" maxlength="150" value="<?= e($tkForm['subject']) ?>" placeholder="Short title of your issue">
                </label>
                <label class="spm-field">
                    <span class="spm-label">Reference no. <em>(optional)</em></span>
                    <input type="text" name="reference" id="tk_reference" maxlength="100" value="<?= e($tkForm['reference']) ?>" placeholder="Order invoice / Withdrawal ID / Tx hash">
                </label>
                <label class="spm-field">
                    <span class="spm-label">Message <b>*</b></span>
                    <textarea name="message" id="tk_message" rows="4" required minlength="10" maxlength="<?= SUPPORT_MAX_MESSAGE ?>" placeholder="Describe the issue in detail — dates, amounts, what you expected..."><?= e($tkForm['message']) ?></textarea>
                </label>
                <div class="spm-field">
                    <span class="spm-label">Attachment <em>(optional)</em></span>
                    <?= support_upload_field('', 'attachment', true) ?>
                </div>

                <p class="spm-hint">Up to <?= SUPPORT_MAX_OPEN ?> open tickets at a time.</p>
                <div class="spm-actions">
                    <button type="submit" class="spm-save">Submit Ticket</button>
                    <a href="support.php" class="spm-cancel" id="tkCancel">Cancel</a>
                </div>
            </form>
        </div>
        </div>
    </section>

    <section class="spm-card up-match-card">
        <?php user_panel_head('blue', 'History', 'My tickets', 'list'); ?>
        <div class="up-panel-body">
        <?php if (!$tkRows): ?>
            <div class="spm-empty">
                <strong><?= $tkStatus === '' ? 'No tickets yet' : 'No tickets in this filter' ?></strong>
                <p><?= $tkStatus === '' ? 'Use Raise to contact support.' : 'Try another status filter.' ?></p>
            </div>
        <?php else: ?>
            <div class="spm-tickets">
                <?php foreach ($tkRows as $t): ?>
                    <a href="support-ticket.php?id=<?= (int) $t['id'] ?>" class="spm-ticket<?= !empty($t['member_unread']) ? ' is-unread' : '' ?>">
                        <div class="spm-ticket-top">
                            <strong><?= e(support_ticket_label($t['ticket_no'])) ?></strong>
                            <span class="tk-badge tk-s-<?= e((string) $t['status']) ?>"><?= e(support_label(support_statuses(), $t['status'])) ?></span>
                        </div>
                        <p><?= e((string) $t['subject']) ?></p>
                        <div class="spm-ticket-meta">
                            <span><?= e(support_label(support_categories(), $t['category'])) ?></span>
                            <span class="tk-badge tk-p-<?= e((string) $t['priority']) ?>"><?= e(support_label(support_priorities(), $t['priority'])) ?></span>
                        </div>
                        <small><?= e(app_datetime($t['updated_at'], 'd M Y, h:i A')) ?><?php if (!empty($t['member_unread'])): ?> · New reply<?php endif; ?></small>
                    </a>
                <?php endforeach; ?>
            </div>
            <?php list_pager($listPage, $listPages); ?>
        <?php endif; ?>
        </div>
    </section>

    <section class="spm-card up-match-card">
        <?php user_panel_head('gold', 'Help', 'Contact', 'news'); ?>
        <div class="up-panel-body">
        <div class="spm-contacts">
            <?php if ($supportEmail !== ''): ?>
            <a class="spm-contact" href="mailto:<?= e($supportEmail) ?>">
                <span class="spm-contact-ico" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M4 4h16v16H4z"/><path d="M22 6l-10 7L2 6"/></svg>
                </span>
                <span>
                    <strong>Email</strong>
                    <small><?= e($supportEmail) ?></small>
                </span>
            </a>
            <?php endif; ?>
            <?php if ($supportPhone !== ''): ?>
            <a class="spm-contact" href="tel:<?= e(preg_replace('/\s+/', '', $supportPhone)) ?>">
                <span class="spm-contact-ico" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M22 16.92v3a2 2 0 01-2.18 2 19.79 19.79 0 01-8.63-3.07 19.5 19.5 0 01-6-6 19.79 19.79 0 01-3.07-8.67A2 2 0 014.11 2h3a2 2 0 012 1.72c.13.96.36 1.9.7 2.81a2 2 0 01-.45 2.11L8.09 9.91a16 16 0 006 6l1.27-1.27a2 2 0 012.11-.45c.91.34 1.85.57 2.81.7A2 2 0 0122 16.92z"/></svg>
                </span>
                <span>
                    <strong>Phone</strong>
                    <small><?= e($supportPhone) ?></small>
                </span>
            </a>
            <?php endif; ?>
            <?php if ($supportWa !== ''): ?>
            <a class="spm-contact" href="https://wa.me/<?= e($supportWa) ?>" target="_blank" rel="noopener noreferrer">
                <span class="spm-contact-ico is-wa" aria-hidden="true">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 01-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 01-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 012.893 6.994c-.003 5.45-4.435 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0012.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 005.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 00-3.48-8.413z"/></svg>
                </span>
                <span>
                    <strong>WhatsApp</strong>
                    <small>Chat with support</small>
                </span>
            </a>
            <?php endif; ?>
            <?php if ($needsActivation): ?>
            <a class="spm-contact" href="<?= e($activateHref) ?>">
                <span class="spm-contact-ico" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M13 2L3 14h9l-1 8 10-12h-9l1-8z"/></svg>
                </span>
                <span>
                    <strong><?= $sniperInvest ? 'Invest Fund' : 'Activation' ?></strong>
                    <small><?= $sniperInvest ? 'Enter amount and submit payment' : 'Submit package payment hash' ?></small>
                </span>
            </a>
            <?php elseif ($showUpgradeTile): ?>
            <a class="spm-contact" href="activate.php">
                <span class="spm-contact-ico" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M12 19V5"/><path d="M5 12l7-7 7 7"/></svg>
                </span>
                <span>
                    <strong>Upgrade</strong>
                    <small><?= $upgradePending ? 'View pending upgrade request' : 'Pay only the package difference' ?></small>
                </span>
            </a>
            <?php endif; ?>
        </div>

        <?php if ($supportEmail === '' && $supportPhone === '' && $supportWa === ''): ?>
            <div class="spm-empty">
                <strong>Support contacts not configured</strong>
                <p>Ask admin to set email / phone in Settings → Contact.</p>
            </div>
        <?php endif; ?>

        <div class="spm-tips">
            <h3>Before you write</h3>
            <ul>
                <li>Include your Member ID <strong><?= e($user['member_id'] ?? '') ?></strong> in every message.</li>
                <li>For invest payment, share the USDT transaction hash and the full amount you paid.</li>
                <li>For withdrawals, check <a href="withdrawal-report.php">Withdrawal Report</a> status first.</li>
            </ul>
        </div>
        </div>
    </section>
</div>
<?= support_upload_assets('../assets/') ?>
<script>
(function () {
    var btn = document.getElementById('tkToggle');
    var body = document.getElementById('tkFormBody');
    if (btn && body) {
        btn.addEventListener('click', function () {
            body.hidden = !body.hidden;
            btn.textContent = body.hidden ? 'Open form' : 'Hide';
        });
    }
    document.querySelectorAll('.tkf-type input').forEach(function (r) {
        r.addEventListener('change', function () {
            document.querySelectorAll('.tkf-type').forEach(function (l) { l.classList.toggle('is-on', l.querySelector('input').checked); });
        });
    });
    var cancel = document.getElementById('tkCancel');
    var form = document.getElementById('tkForm');
    if (cancel && form && btn && body) {
        cancel.addEventListener('click', function (e) {
            e.preventDefault();
            form.reset();
            var rm = form.querySelector('.sup-drop-remove');
            if (rm && form.querySelector('.sup-drop.has-file')) rm.click();
            document.querySelectorAll('.tkf-type').forEach(function (l) { l.classList.toggle('is-on', l.querySelector('input').checked); });
            body.hidden = true;
            btn.textContent = 'Open form';
        });
    }
})();
</script>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
