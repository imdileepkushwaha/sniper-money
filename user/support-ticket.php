<?php
$pageTitle = 'Support Ticket';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/../includes/support.php';
require_user();

$tkUid = (int) $_SESSION['user_id'];
$ticketId = (int) ($_GET['id'] ?? $_POST['ticket_id'] ?? 0);
$ticket = $ticketId > 0 ? support_get_ticket($pdo, $ticketId, $tkUid) : null;
if (!$ticket) {
    flash('error', 'Ticket not found.');
    header('Location: support.php');
    exit;
}

$tkErrors = [];
$replyText = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string) ($_POST['action'] ?? '');
    if (!csrf_verify()) {
        $tkErrors[] = 'Your session expired. Please reload the page and try again.';
    } elseif ($action === 'reply') {
        $replyText = (string) ($_POST['message'] ?? '');
        $res = support_add_reply($pdo, $ticket, 'member', null, $replyText, $_FILES['attachment'] ?? []);
        if ($res['ok']) {
            flash('success', 'Reply sent.');
            header('Location: support-ticket.php?id=' . $ticketId);
            exit;
        }
        $tkErrors[] = $res['error'];
    } elseif ($action === 'close' && $ticket['status'] !== 'closed') {
        support_set_status($pdo, $ticketId, 'closed', 'member');
        flash('success', 'Ticket closed. You can rate the support below.');
        header('Location: support-ticket.php?id=' . $ticketId);
        exit;
    } elseif ($action === 'rate') {
        support_rate($pdo, $ticketId, $tkUid, (int) ($_POST['rating'] ?? 0));
        flash('success', 'Thanks for your feedback.');
        header('Location: support-ticket.php?id=' . $ticketId);
        exit;
    }
}

if (!empty($ticket['member_unread'])) {
    support_mark_read($pdo, $ticketId, 'member');
}
$replies = support_replies($pdo, $ticketId, false);
$isClosed = $ticket['status'] === 'closed';
$canReply = !$isClosed || (!empty($ticket['closed_at']) && strtotime((string) $ticket['closed_at']) >= time() - 7 * 86400);

require_once __DIR__ . '/includes/header.php';
$tkFlash = get_flash();
?>
<?php
$status = (string) $ticket['status'];
$staffName = setting('company_name', 'Binary MLM') . ' Support';
$fmt = static fn ($d) => $d ? app_datetime($d, 'd M Y, h:i A') : '—';
$icons = [
    'category' => '<path d="M4 6h16M4 12h10M4 18h7"/>',
    'ref' => '<path d="M10 13a5 5 0 007.54.54l3-3a5 5 0 00-7.07-7.07l-1.72 1.71"/><path d="M14 11a5 5 0 00-7.54-.54l-3 3a5 5 0 007.07 7.07l1.71-1.71"/>',
    'raised' => '<rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/>',
    'update' => '<circle cx="12" cy="12" r="10"/><path d="M12 6v6l4 2"/>',
    'closed' => '<rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0110 0v4"/>',
    'msgs' => '<path d="M21 15a2 2 0 01-2 2H7l-4 4V5a2 2 0 012-2h14a2 2 0 012 2z"/>',
];
$row = static function (string $ico, string $label, string $value) use ($icons): string {
    return '<div class="tkv-row"><span class="tkv-row-ico"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">'
        . $icons[$ico] . '</svg></span><span class="tkv-row-label">' . e($label) . '</span><strong>' . e($value) . '</strong></div>';
};
?>
<div class="spm tkm">
    <div class="spm-top">
        <a href="support.php" class="spm-back" aria-label="Back to support">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M15 18l-6-6 6-6"/></svg>
        </a>
        <h1>Ticket</h1>
        <span class="spm-top-spacer" aria-hidden="true"></span>
    </div>

    <section class="spm-hero">
        <span class="spm-hero-ico" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M21 15a2 2 0 01-2 2H7l-4 4V5a2 2 0 012-2h14a2 2 0 012 2z"/></svg>
        </span>
        <div class="spm-hero-copy">
            <strong><?= e(support_ticket_label($ticket['ticket_no'])) ?></strong>
            <small><?= e(support_label(support_statuses(), $status)) ?> · <?= e(support_label(support_priorities(), $ticket['priority'])) ?></small>
            <p><?= e((string) $ticket['subject']) ?></p>
        </div>
    </section>

    <?php if (!$isClosed): ?>
    <form method="post" class="tkm-close" onsubmit="return confirm('Close this ticket? Use this when your issue is solved.');">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="close">
        <input type="hidden" name="ticket_id" value="<?= $ticketId ?>">
        <button type="submit">Close Ticket</button>
    </form>
    <?php endif; ?>

<?php if ($tkFlash): ?>
    <div class="up-alert up-alert-<?= $tkFlash['type'] === 'error' ? 'err' : 'ok' ?>"><?= e($tkFlash['message']) ?></div>
<?php endif; ?>
<?php foreach ($tkErrors as $err): ?>
    <div class="up-alert up-alert-err"><?= e($err) ?></div>
<?php endforeach; ?>

<div class="tkv-layout">
    <section class="tkv-chat">
        <div class="tkv-thread">
            <?php foreach ($replies as $r): $mine = $r['sender'] === 'member'; ?>
                <div class="tkv-msg <?= $mine ? 'is-me' : 'is-staff' ?>">
                    <div class="tkv-msg-head">
                        <strong><?= $mine ? 'You' : e($staffName) ?></strong>
                        <small><?= e($fmt($r['created_at'])) ?></small>
                    </div>
                    <div class="tkv-msg-body"><?= nl2br(e((string) $r['message'])) ?></div>
                    <?= support_attachment_html('support-file.php', $r['attachment'] ?? null, $r['attachment_name'] ?? null, true) ?>
                </div>
            <?php endforeach; ?>
        </div>

        <?php if ($canReply): ?>
        <form method="post" enctype="multipart/form-data" class="tkv-reply">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="reply">
            <input type="hidden" name="ticket_id" value="<?= $ticketId ?>">
            <?php if ($isClosed): ?>
                <div class="tkv-notice">This ticket is closed. Sending a reply will re-open it.</div>
            <?php endif; ?>
            <label for="tk_reply">Your reply</label>
            <textarea name="message" id="tk_reply" rows="3" required maxlength="<?= SUPPORT_MAX_MESSAGE ?>" placeholder="Type your message..."><?= e($replyText) ?></textarea>
            <div class="tkv-reply-bar">
                <div class="tkv-reply-upload"><?= support_upload_field('', 'attachment', true) ?></div>
                <button type="submit" class="tkv-send">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M22 2L11 13"/><path d="M22 2l-7 20-4-9-9-4 20-7z"/></svg>
                    <?= $isClosed ? 'Reopen &amp; Send' : 'Send Reply' ?>
                </button>
            </div>
        </form>
        <?php else: ?>
            <div class="tkv-reply">
                <div class="tkv-notice">This ticket was closed more than 7 days ago. Please <a href="support.php?new=1#new-ticket">raise a new ticket</a> for further help.</div>
            </div>
        <?php endif; ?>

        <?php if ($isClosed): ?>
        <div class="tkv-rate">
            <?php if (!empty($ticket['rating'])): ?>
                <span>Your rating</span>
                <strong class="tkv-stars"><?= str_repeat('★', (int) $ticket['rating']) ?><em><?= str_repeat('★', 5 - (int) $ticket['rating']) ?></em></strong>
            <?php else: ?>
                <form method="post" class="tkv-rate-form">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="rate">
                    <input type="hidden" name="ticket_id" value="<?= $ticketId ?>">
                    <span>How was our support?</span>
                    <span class="tkv-star-pick">
                        <?php for ($i = 5; $i >= 1; $i--): ?>
                            <button type="submit" name="rating" value="<?= $i ?>" title="<?= $i ?> star<?= $i > 1 ? 's' : '' ?>">★</button>
                        <?php endfor; ?>
                    </span>
                </form>
            <?php endif; ?>
        </div>
        <?php endif; ?>
    </section>

    <aside class="tkv-side">
        <div class="tkv-side-head up-panel-head is-blue">
            <div class="up-panel-head-main">
            <span class="up-panel-head-ico tkv-side-ico" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M3 9a3 3 0 000 6v3a2 2 0 002 2h14a2 2 0 002-2v-3a3 3 0 010-6V6a2 2 0 00-2-2H5a2 2 0 00-2 2z"/><path d="M13 6v2M13 11v2M13 16v2"/></svg>
            </span>
            <div>
                <span class="up-panel-kicker tkv-side-kicker">Ticket</span>
                <h2>Ticket details</h2>
            </div>
            </div>
        </div>
        <div class="tkv-side-body">
            <div class="tkv-no-card">
                <span>Ticket no.</span>
                <strong><?= e(support_ticket_label($ticket['ticket_no'])) ?></strong>
                <div class="tkv-tags">
                    <span class="tkv-pill tkv-s-<?= e($status) ?>"><?= e(support_label(support_statuses(), $status)) ?></span>
                    <span class="tkv-pill tkv-p-<?= e((string) $ticket['priority']) ?>"><i></i><?= e(support_label(support_priorities(), $ticket['priority'])) ?></span>
                    <span class="tkv-pill tkv-type"><?= e(support_label(support_types(), $ticket['type'])) ?></span>
                </div>
            </div>
            <?= $row('category', 'Category', support_label(support_categories(), $ticket['category'])) ?>
            <?php if (!empty($ticket['reference'])): ?>
                <?= $row('ref', 'Reference', (string) $ticket['reference']) ?>
            <?php endif; ?>
            <?= $row('raised', 'Raised on', $fmt($ticket['created_at'])) ?>
            <?= $row('update', 'Last update', $fmt($ticket['updated_at'])) ?>
            <?php if ($isClosed): ?>
                <?= $row('closed', 'Closed on', $fmt($ticket['closed_at'])) ?>
            <?php endif; ?>
            <?= $row('msgs', 'Messages', (string) count($replies)) ?>
            <div class="tkv-side-note">
                <?php if ($isClosed): ?>
                    This ticket is closed. Reply within 7 days to re-open it.
                <?php elseif ($status === 'answered'): ?>
                    Support has replied. Reply if you need more help, or close the ticket if solved.
                <?php else: ?>
                    Our team is looking into this. You will see the reply here.
                <?php endif; ?>
            </div>
        </div>
    </aside>
</div>
</div>
<?= support_upload_assets('../assets/') ?>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
