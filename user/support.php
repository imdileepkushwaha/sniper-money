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
$companyName = setting('company_name', 'Binary MLM');
$needsActivation = empty($user['package_id']);
$canUpgrade = !$needsActivation && activation_can_upgrade($pdo, $user);
$upgradePending = false;
if (!$needsActivation) {
    $upPending = activation_pending_request($pdo, (int) $user['id']);
    $upgradePending = $upPending && (($upPending['request_type'] ?? '') === 'upgrade');
}
$showUpgradeTile = $canUpgrade || $upgradePending;
?>
<div class="up-page-head">
    <div>
        <h1>Support</h1>
        <p>Raise a ticket from your ID — our team replies right here. Activation, payout, KYC, wallet or any complaint.</p>
    </div>
    <div class="team-head-actions">
        <a href="support.php?new=1#new-ticket" class="up-btn up-btn-primary">+ Raise Ticket</a>
        <a href="index.php" class="up-btn up-btn-outline">Dashboard</a>
    </div>
</div>

<?php if ($tkFlash): ?>
    <div class="up-alert up-alert-<?= $tkFlash['type'] === 'error' ? 'err' : 'ok' ?>"><?= e($tkFlash['message']) ?></div>
<?php endif; ?>

<div class="tk-stats">
    <a href="support.php" class="tk-stat<?= $tkStatus === '' ? ' is-active' : '' ?>"><span>All Tickets</span><strong><?= count($tkAll) ?></strong></a>
    <a href="support.php?status=open" class="tk-stat is-blue<?= $tkStatus === 'open' ? ' is-active' : '' ?>"><span>Open</span><strong><?= (int) $tkCounts['open'] ?></strong></a>
    <a href="support.php?status=answered" class="tk-stat is-green<?= $tkStatus === 'answered' ? ' is-active' : '' ?>"><span>Answered</span><strong><?= (int) $tkCounts['answered'] ?></strong></a>
    <a href="support.php?status=closed" class="tk-stat is-grey<?= $tkStatus === 'closed' ? ' is-active' : '' ?>"><span>Closed</span><strong><?= (int) $tkCounts['closed'] ?></strong></a>
</div>

<section class="wal-panel tk-new" id="new-ticket">
    <div class="wal-banner is-blue">
        <div class="wal-banner-main">
            <span class="wal-banner-ico" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M12 5v14M5 12h14"/></svg>
            </span>
            <div>
                <span class="wal-kicker">New ticket</span>
                <h2>Raise a ticket</h2>
                <!-- <p>Choose the type, describe the issue and attach a screenshot if needed</p> -->
            </div>
        </div>
        <button type="button" class="up-btn team-btn-ghost" id="tkToggle"><?= $tkShowForm ? 'Hide' : 'Open form' ?></button>
    </div>
    <div class="wal-form-body" id="tkFormBody"<?= $tkShowForm ? '' : ' hidden' ?>>
        <?php foreach ($tkErrors as $err): ?>
            <div class="up-alert up-alert-err"><?= e($err) ?></div>
        <?php endforeach; ?>
        <form method="post" enctype="multipart/form-data" class="tkf" autocomplete="off" id="tkForm">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="create_ticket">

            <div class="tkf-field">
                <span class="tkf-label">Ticket type <b>*</b></span>
                <div class="tkf-types" role="radiogroup" aria-label="Ticket type">
                    <?php foreach (support_type_options() as $k => $label): ?>
                        <label class="tkf-type<?= $tkForm['type'] === $k ? ' is-on' : '' ?>">
                            <input type="radio" name="type" value="<?= e($k) ?>" <?= $tkForm['type'] === $k ? 'checked' : '' ?> required>
                            <span><?= e($label) ?></span>
                        </label>
                    <?php endforeach; ?>
                </div>
            </div>

            <div class="tkf-grid">
                <div class="tkf-field">
                    <label class="tkf-label" for="tk_category">Category <b>*</b></label>
                    <select name="category" id="tk_category" required>
                        <option value="">Select category</option>
                        <?php foreach (support_categories() as $k => $label): ?>
                            <option value="<?= e($k) ?>" <?= $tkForm['category'] === $k ? 'selected' : '' ?>><?= e($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="tkf-field">
                    <label class="tkf-label" for="tk_priority">Priority <b>*</b></label>
                    <select name="priority" id="tk_priority" required>
                        <?php foreach (support_priorities() as $k => $label): ?>
                            <option value="<?= e($k) ?>" <?= $tkForm['priority'] === $k ? 'selected' : '' ?>><?= e($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="tkf-field">
                    <label class="tkf-label" for="tk_subject">Subject <b>*</b></label>
                    <input type="text" name="subject" id="tk_subject" required minlength="5" maxlength="150" value="<?= e($tkForm['subject']) ?>" placeholder="Short title of your issue">
                </div>
                <div class="tkf-field">
                    <label class="tkf-label" for="tk_reference">Reference no. <em>(optional)</em></label>
                    <input type="text" name="reference" id="tk_reference" maxlength="100" value="<?= e($tkForm['reference']) ?>" placeholder="Order invoice / Withdrawal ID / UTR">
                </div>
            </div>

            <div class="tkf-field">
                <label class="tkf-label" for="tk_message">Message <b>*</b></label>
                <textarea name="message" id="tk_message" rows="4" required minlength="10" maxlength="<?= SUPPORT_MAX_MESSAGE ?>" placeholder="Describe the issue in detail — dates, amounts, what you expected..."><?= e($tkForm['message']) ?></textarea>
            </div>

            <div class="tkf-field">
                <span class="tkf-label">Attachment <em>(optional)</em></span>
                <?= support_upload_field('', 'attachment', true) ?>
            </div>

            <div class="tkf-actions">
                <span class="tkf-hint">Up to <?= SUPPORT_MAX_OPEN ?> open tickets at a time.</span>
                <a href="support.php" class="tkf-cancel" id="tkCancel">Cancel</a>
                <button type="submit" class="tkf-submit">Submit Ticket</button>
            </div>
        </form>
    </div>
</section>

<section class="wal-panel tk-new">
    <div class="wal-banner is-navy">
        <div class="wal-banner-main">
            <span class="wal-banner-ico" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8z"/><path d="M14 2v6h6"/></svg>
            </span>
            <div>
                <span class="wal-kicker">History</span>
                <h2>My tickets</h2>
                <!-- <p>Click a ticket to see replies or respond</p> -->
            </div>
        </div>
    </div>
    <div class="wal-table-wrap">
        <table class="wal-table">
            <thead>
                <tr>
                    <th>Ticket</th>
                    <th>Subject</th>
                    <th>Type / Category</th>
                    <th>Priority</th>
                    <th>Status</th>
                    <th>Last update</th>
                    <th class="tk-col-action">Action</th>
                </tr>
            </thead>
            <tbody>
            <?php if (!$tkRows): ?>
                <tr><td colspan="7" class="wal-empty">No tickets yet. Use “Raise Ticket” to contact support.</td></tr>
            <?php else: foreach ($tkRows as $t): ?>
                <tr class="tk-row<?= !empty($t['member_unread']) ? ' is-unread' : '' ?>" onclick="location.href='support-ticket.php?id=<?= (int) $t['id'] ?>'">
                    <td><a href="support-ticket.php?id=<?= (int) $t['id'] ?>"><strong><?= e(support_ticket_label($t['ticket_no'])) ?></strong></a><?php if (!empty($t['member_unread'])): ?> <span class="tk-new-dot">New reply</span><?php endif; ?></td>
                    <td><?= e((string) $t['subject']) ?></td>
                    <td><?= e(support_label(support_types(), $t['type'])) ?><br><small><?= e(support_label(support_categories(), $t['category'])) ?></small></td>
                    <td><span class="tk-badge tk-p-<?= e((string) $t['priority']) ?>"><?= e(support_label(support_priorities(), $t['priority'])) ?></span></td>
                    <td><span class="tk-badge tk-s-<?= e((string) $t['status']) ?>"><?= e(support_label(support_statuses(), $t['status'])) ?></span></td>
                    <td><?= e(date('d M Y, h:i A', strtotime((string) $t['updated_at']))) ?></td>
                    <td class="tk-col-action">
                        <a class="tk-view-btn" href="support-ticket.php?id=<?= (int) $t['id'] ?>" title="View ticket">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                            View
                        </a>
                    </td>
                </tr>
            <?php endforeach; endif; ?>
            </tbody>
        </table>
        <?php list_pager($listPage, $listPages); ?>
    </div>
</section>

<section class="up-card up-panel-card up-support-panel">
    <div class="up-panel-head is-blue">
        <div class="up-panel-head-main">
            <span class="up-panel-head-ico" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M21 15a2 2 0 01-2 2H7l-4 4V5a2 2 0 012-2h14a2 2 0 012 2z"/></svg>
            </span>
            <div>
                <span class="up-panel-kicker">Help desk</span>
                <h2>Contact channels</h2>
                <p>Use the official contacts below — reply times may vary on weekends.</p>
            </div>
        </div>
    </div>
    <div class="up-support-body">
        <div class="up-support-grid">
            <?php if ($supportEmail !== ''): ?>
            <a class="up-support-tile" href="mailto:<?= e($supportEmail) ?>">
                <span class="up-support-ico" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M4 4h16v16H4z"/><path d="M22 6l-10 7L2 6"/></svg>
                </span>
                <strong>Email</strong>
                <small><?= e($supportEmail) ?></small>
            </a>
            <?php endif; ?>
            <?php if ($supportPhone !== ''): ?>
            <a class="up-support-tile" href="tel:<?= e(preg_replace('/\s+/', '', $supportPhone)) ?>">
                <span class="up-support-ico" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M22 16.92v3a2 2 0 01-2.18 2 19.79 19.79 0 01-8.63-3.07 19.5 19.5 0 01-6-6 19.79 19.79 0 01-3.07-8.67A2 2 0 014.11 2h3a2 2 0 012 1.72c.13.96.36 1.9.7 2.81a2 2 0 01-.45 2.11L8.09 9.91a16 16 0 006 6l1.27-1.27a2 2 0 012.11-.45c.91.34 1.85.57 2.81.7A2 2 0 0122 16.92z"/></svg>
                </span>
                <strong>Phone</strong>
                <small><?= e($supportPhone) ?></small>
            </a>
            <?php endif; ?>
            <?php if ($supportWa !== ''): ?>
            <a class="up-support-tile" href="https://wa.me/<?= e($supportWa) ?>" target="_blank" rel="noopener noreferrer">
                <span class="up-support-ico is-wa" aria-hidden="true">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 01-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 01-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 012.893 6.994c-.003 5.45-4.435 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0012.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 005.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 00-3.48-8.413z"/></svg>
                </span>
                <strong>WhatsApp</strong>
                <small>Chat with support</small>
            </a>
            <?php endif; ?>
            <?php if ($needsActivation): ?>
            <a class="up-support-tile" href="activate.php">
                <span class="up-support-ico" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M13 2L3 14h9l-1 8 10-12h-9l1-8z"/></svg>
                </span>
                <strong>Activation</strong>
                <small>Submit package payment UTR</small>
            </a>
            <?php elseif ($showUpgradeTile): ?>
            <a class="up-support-tile" href="activate.php">
                <span class="up-support-ico" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M12 19V5"/><path d="M5 12l7-7 7 7"/></svg>
                </span>
                <strong>Upgrade</strong>
                <small><?= $upgradePending ? 'View pending upgrade request' : 'Pay only the package difference' ?></small>
            </a>
            <?php endif; ?>
        </div>

        <?php if ($supportEmail === '' && $supportPhone === '' && $supportWa === ''): ?>
            <div class="up-news-empty">
                <strong>Support contacts not configured</strong>
                <p>Ask admin to set email / phone in Settings → Contact.</p>
            </div>
        <?php endif; ?>

        <div class="up-support-tips">
            <h3>Before you write</h3>
            <ul>
                <li>Include your Member ID <strong><?= e($user['member_id'] ?? '') ?></strong> in every message.</li>
                <li>For activation, share the UTR and the full package amount you paid.</li>
                <li>For upgrade, pay only the difference (new package − current) and share that UTR with the target plan name.</li>
                <li>For withdrawals, check <a href="withdrawal-report.php">Withdrawal Report</a> status first.</li>
            </ul>
        </div>
    </div>
</section>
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
