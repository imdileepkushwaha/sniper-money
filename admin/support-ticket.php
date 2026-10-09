<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/support.php';
$pageTitle = 'Support Ticket';

$ticketId = (int) ($_GET['id'] ?? $_POST['ticket_id'] ?? 0);
$ticket = $ticketId > 0 ? support_get_ticket($pdo, $ticketId) : null;
if (!$ticket) {
    flash('error', 'Ticket not found.');
    header('Location: support-tickets.php');
    exit;
}

$adminId = (int) ($_SESSION['admin_id'] ?? 0);
$errors = [];
$replyText = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string) ($_POST['action'] ?? '');
    if (!csrf_verify()) {
        $errors[] = 'Your session expired. Please reload the page and try again.';
    } elseif ($action === 'reply') {
        $replyText = (string) ($_POST['message'] ?? '');
        $internal = !empty($_POST['internal']);
        $res = support_add_reply($pdo, $ticket, 'admin', $adminId, $replyText, $_FILES['attachment'] ?? [], $internal, (string) ($_POST['after_status'] ?? 'answered'));
        if ($res['ok']) {
            log_activity('support_reply', ($internal ? 'Internal note on ' : 'Replied to ') . $ticket['ticket_no']);
            flash('success', $internal ? 'Internal note added.' : 'Reply sent to member.');
            header('Location: support-ticket.php?id=' . $ticketId);
            exit;
        }
        $errors[] = $res['error'];
    } elseif ($action === 'update') {
        $newStatus = (string) ($_POST['status'] ?? $ticket['status']);
        $newPriority = (string) ($_POST['priority'] ?? $ticket['priority']);
        if ($newStatus !== $ticket['status']) {
            support_set_status($pdo, $ticketId, $newStatus, 'admin');
        }
        support_set_priority($pdo, $ticketId, $newPriority);
        log_activity('support_update', $ticket['ticket_no'] . " status={$newStatus} priority={$newPriority}");
        flash('success', 'Ticket updated.');
        header('Location: support-ticket.php?id=' . $ticketId);
        exit;
    }
}

if (!empty($ticket['admin_unread'])) {
    support_mark_read($pdo, $ticketId, 'admin');
}
$replies = support_replies($pdo, $ticketId, true);

$histStmt = $pdo->prepare('SELECT id, ticket_no, subject, status, created_at FROM support_tickets WHERE member_id = ? AND id <> ? ORDER BY id DESC LIMIT 5');
$histStmt->execute([(int) $ticket['member_id'], $ticketId]);
$history = $histStmt->fetchAll();

$cannedReplies = [
    'Thank you for contacting us. We are checking your issue and will update you shortly.',
    'Your issue has been resolved. Please check and let us know if you need anything else.',
    'Please share the UTR / transaction screenshot so we can verify the payment.',
    'Your withdrawal has been processed. It may take 24–48 working hours to reflect in your bank account.',
    'Please complete your KYC (PAN, Aadhaar and bank details) from the KYC section to continue.',
    'We are closing this ticket as there has been no response. Feel free to reply to reopen it.',
];

$status = (string) $ticket['status'];
$priority = (string) $ticket['priority'];
$fmt = static fn ($d) => $d ? date('d M Y, h:i A', strtotime((string) $d)) : '—';
$publicCount = count(array_filter($replies, static fn ($r) => empty($r['is_internal'])));

require_once __DIR__ . '/../includes/header.php';
?>

<?php foreach ($errors as $err): ?>
    <div class="alert alert-error"><?= e($err) ?></div>
<?php endforeach; ?>

<div class="stv-layout">
    <section class="stv-main">
        <div class="stv-head">
            <div>
                <h2><?= e(support_ticket_label($ticket['ticket_no'])) ?> · <?= e((string) $ticket['subject']) ?></h2>
                <div class="stv-head-meta">
                    <span class="stv-pill stv-s-<?= e($status) ?>"><?= e(support_label(support_statuses(), $status)) ?></span>
                    <span class="stv-cat"><?= e(support_label(support_types(), $ticket['type'])) ?> · <?= e(support_label(support_categories(), $ticket['category'])) ?></span>
                    <span class="stv-pill stv-p-<?= e($priority) ?>"><i></i><?= e(support_label(support_priorities(), $priority)) ?></span>
                    <?php if (!empty($ticket['reference'])): ?>
                        <span class="stv-cat">Ref: <strong><?= e((string) $ticket['reference']) ?></strong></span>
                    <?php endif; ?>
                </div>
            </div>
            <a href="support-tickets.php" class="stv-btn">&larr; All tickets</a>
        </div>

        <div class="stv-thread">
            <?php foreach ($replies as $r):
                $isAdmin = $r['sender'] === 'admin';
                $isNote = !empty($r['is_internal']);
                $cls = $isNote ? 'is-internal' : ($isAdmin ? 'is-admin' : 'is-member');
            ?>
                <div class="stv-msg <?= $cls ?>">
                    <div class="stv-msg-head">
                        <strong>
                            <?php if ($isNote): ?>Internal note · <?= e((string) ($r['admin_name'] ?: 'Admin')) ?>
                            <?php elseif ($isAdmin): ?><?= e((string) ($r['admin_name'] ?: 'Admin')) ?>
                            <?php else: ?><?= e((string) $ticket['member_name']) ?><?php endif; ?>
                        </strong>
                        <small><?= e($fmt($r['created_at'])) ?></small>
                    </div>
                    <div class="stv-msg-body"><?= nl2br(e((string) $r['message'])) ?></div>
                    <?= support_attachment_html('support-file.php', $r['attachment'] ?? null, $r['attachment_name'] ?? null, true) ?>
                </div>
            <?php endforeach; ?>
        </div>

        <form method="post" enctype="multipart/form-data" class="stv-reply">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="reply">
            <input type="hidden" name="ticket_id" value="<?= $ticketId ?>">

            <div class="stv-reply-top">
                <label for="stMessage">Reply to member</label>
                <select id="stCanned" class="stv-canned" aria-label="Insert a saved reply">
                    <option value="">Quick reply…</option>
                    <?php foreach ($cannedReplies as $c): ?>
                        <option value="<?= e($c) ?>"><?= e(mb_strimwidth($c, 0, 70, '…')) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <textarea name="message" id="stMessage" rows="4" required maxlength="<?= SUPPORT_MAX_MESSAGE ?>" placeholder="Type your reply — the member sees it in their Support page."><?= e($replyText) ?></textarea>

            <div class="stv-reply-bar">
                <div class="stv-reply-upload">
                    <span class="stv-label">Attachment <em>(optional)</em></span>
                    <?= support_upload_field('', 'attachment', true) ?>
                </div>
                <div class="stv-reply-status">
                    <label for="stAfter" class="stv-label">After reply, mark as</label>
                    <span class="stv-status-select" data-status="answered">
                        <i></i>
                        <select name="after_status" id="stAfter">
                            <option value="answered">Answered</option>
                            <option value="in_progress">In Progress</option>
                            <option value="closed">Closed</option>
                        </select>
                    </span>
                </div>
                <button type="submit" class="stv-send">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M22 2L11 13"/><path d="M22 2l-7 20-4-9-9-4 20-7z"/></svg>
                    Send Reply
                </button>
            </div>
            <label class="stv-check"><input type="checkbox" name="internal" value="1" id="stInternal"> Internal note only — member will not see this</label>
        </form>
    </section>

    <aside class="stv-side">
        <div class="stv-card">
            <div class="stv-card-head">Member</div>
            <div class="stv-card-body">
                <div class="stv-kv"><span>Name</span><a href="member-view.php?id=<?= (int) $ticket['member_id'] ?>" class="is-accent"><?= e((string) $ticket['member_name']) ?></a></div>
                <div class="stv-kv"><span>Member ID</span><strong><?= e((string) $ticket['member_code']) ?></strong></div>
                <?php if (!empty($ticket['member_phone'])): ?>
                    <div class="stv-kv"><span>Phone</span><a href="tel:<?= e((string) $ticket['member_phone']) ?>"><?= e((string) $ticket['member_phone']) ?></a></div>
                <?php endif; ?>
                <?php if (!empty($ticket['member_email'])): ?>
                    <div class="stv-kv"><span>Email</span><strong><?= e((string) $ticket['member_email']) ?></strong></div>
                <?php endif; ?>
            </div>
        </div>

        <div class="stv-card">
            <div class="stv-card-head">Ticket</div>
            <div class="stv-card-body">
                <div class="stv-kv"><span>Raised on</span><strong><?= e($fmt($ticket['created_at'])) ?></strong></div>
                <div class="stv-kv"><span>Messages</span><strong><?= $publicCount ?></strong></div>
                <?php if (!empty($ticket['closed_at'])): ?>
                    <div class="stv-kv"><span>Closed</span><strong><?= e($fmt($ticket['closed_at'])) ?> by <?= e((string) $ticket['closed_by']) ?></strong></div>
                <?php endif; ?>
                <?php if (!empty($ticket['rating'])): ?>
                    <div class="stv-kv"><span>Rating</span><strong class="stv-stars"><?= str_repeat('★', (int) $ticket['rating']) ?><em><?= str_repeat('★', 5 - (int) $ticket['rating']) ?></em></strong></div>
                <?php endif; ?>

                <form method="post" class="stv-update">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="update">
                    <input type="hidden" name="ticket_id" value="<?= $ticketId ?>">
                    <label for="stStatus">Status</label>
                    <select name="status" id="stStatus">
                        <?php foreach (support_statuses() as $k => $label): ?>
                            <option value="<?= e($k) ?>" <?= $status === $k ? 'selected' : '' ?>><?= e($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <label for="stPriority">Priority</label>
                    <select name="priority" id="stPriority">
                        <?php foreach (support_priorities() as $k => $label): ?>
                            <option value="<?= e($k) ?>" <?= $priority === $k ? 'selected' : '' ?>><?= e($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <button type="submit" class="stv-btn is-block">Update ticket</button>
                </form>
            </div>
        </div>

        <?php if ($history): ?>
        <div class="stv-card">
            <div class="stv-card-head">Other tickets</div>
            <div class="stv-card-body">
                <?php foreach ($history as $h): ?>
                    <a class="stv-hist" href="support-ticket.php?id=<?= (int) $h['id'] ?>">
                        <span><strong><?= e(support_ticket_label($h['ticket_no'])) ?></strong> · <?= e(date('d M Y', strtotime((string) $h['created_at']))) ?></span>
                        <span class="stv-hist-sub"><?= e(mb_strimwidth((string) $h['subject'], 0, 34, '…')) ?></span>
                        <span class="stv-pill stv-s-<?= e((string) $h['status']) ?>"><?= e(support_label(support_statuses(), $h['status'])) ?></span>
                    </a>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>
    </aside>
</div>

<?= support_upload_assets('../assets/') ?>
<script>
(function () {
    var canned = document.getElementById('stCanned');
    var ta = document.getElementById('stMessage');
    canned.addEventListener('change', function () {
        if (!this.value) return;
        ta.value = ta.value ? ta.value.replace(/\s*$/, '') + '\n\n' + this.value : this.value;
        this.value = '';
        ta.focus();
    });
    var after = document.getElementById('stAfter');
    var wrap = after.closest('.stv-status-select');
    after.addEventListener('change', function () { wrap.setAttribute('data-status', after.value); });
    var internal = document.getElementById('stInternal');
    var sendBtn = document.querySelector('.stv-send');
    internal.addEventListener('change', function () {
        sendBtn.lastChild.textContent = internal.checked ? ' Save Note' : ' Send Reply';
        document.querySelector('.stv-reply-status').style.visibility = internal.checked ? 'hidden' : '';
    });
})();
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
