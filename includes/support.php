<?php
/**
 * Support tickets: members raise tickets from their ID, admin replies from the admin panel.
 */

const SUPPORT_MAX_OPEN = 5;
const SUPPORT_MAX_PER_DAY = 10;
const SUPPORT_MAX_MESSAGE = 3000;

function support_ensure_tables(PDO $pdo): void
{
    static $done = false;
    if ($done) {
        return;
    }
    try {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS support_tickets (
                id INT AUTO_INCREMENT PRIMARY KEY,
                ticket_no VARCHAR(20) NULL,
                member_id INT NOT NULL,
                type VARCHAR(20) NOT NULL DEFAULT 'support',
                category VARCHAR(30) NOT NULL DEFAULT 'other',
                priority ENUM('low','medium','high') NOT NULL DEFAULT 'medium',
                subject VARCHAR(150) NOT NULL,
                reference VARCHAR(100) NULL,
                status ENUM('open','in_progress','answered','closed') NOT NULL DEFAULT 'open',
                last_reply_by ENUM('member','admin') NOT NULL DEFAULT 'member',
                member_unread TINYINT(1) NOT NULL DEFAULT 0,
                admin_unread TINYINT(1) NOT NULL DEFAULT 1,
                rating TINYINT NULL,
                closed_by ENUM('member','admin') NULL,
                closed_at DATETIME NULL,
                created_at DATETIME NOT NULL,
                updated_at DATETIME NOT NULL,
                UNIQUE KEY uq_st_no (ticket_no),
                KEY idx_st_member (member_id),
                KEY idx_st_status (status),
                KEY idx_st_updated (updated_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS support_ticket_replies (
                id INT AUTO_INCREMENT PRIMARY KEY,
                ticket_id INT NOT NULL,
                sender ENUM('member','admin') NOT NULL,
                admin_id INT NULL,
                message TEXT NOT NULL,
                attachment VARCHAR(120) NULL,
                is_internal TINYINT(1) NOT NULL DEFAULT 0,
                created_at DATETIME NOT NULL,
                KEY idx_str_ticket (ticket_id),
                KEY idx_str_attach (attachment)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
        $chk = $pdo->query("SHOW COLUMNS FROM support_ticket_replies LIKE 'attachment_name'");
        if ($chk && !$chk->fetch()) {
            $pdo->exec('ALTER TABLE support_ticket_replies ADD COLUMN attachment_name VARCHAR(150) NULL AFTER attachment');
        }
    } catch (Throwable $e) {
        // ignore during install
    }
    $done = true;
}

/** Every type label (includes retired ones so old tickets still show a name). */
function support_types(): array
{
    return support_type_options() + ['enquiry' => 'General Enquiry'];
}

/** Types a member can pick when raising a ticket. */
function support_type_options(): array
{
    return [
        'complaint' => 'Complaint',
        'support' => 'Support / Help',
        'feedback' => 'Feedback / Suggestion',
    ];
}

function support_categories(): array
{
    return [
        'activation' => 'Activation / Upgrade',
        'withdrawal' => 'Withdrawal / Payout',
        'income' => 'Income / Commission',
        'wallet' => 'Wallet / Topup / Transfer',
        'kyc' => 'KYC / Bank Details',
        'product' => 'Product / Order / Delivery',
        'account' => 'Account / Login / Profile',
        'team' => 'Team / Placement / Tree',
        'technical' => 'Website / Technical Issue',
        'other' => 'Other',
    ];
}

function support_priorities(): array
{
    return ['low' => 'Low', 'medium' => 'Medium', 'high' => 'High'];
}

function support_statuses(): array
{
    return [
        'open' => 'Open',
        'in_progress' => 'In Progress',
        'answered' => 'Answered',
        'closed' => 'Closed',
    ];
}

/** "TKT000012" → "TKT-000012" for display. */
function support_ticket_label(?string $no): string
{
    return (string) preg_replace('/^([A-Z]+)(\d+)$/', '$1-$2', (string) $no);
}

function support_label(array $map, ?string $key): string
{
    return $map[(string) $key] ?? ucwords(str_replace('_', ' ', (string) $key));
}

/** Admin-panel badge class for a status / priority. */
function support_admin_badge(string $value): string
{
    return match ($value) {
        'open' => 'badge-new',
        'in_progress' => 'badge-in_progress',
        'answered' => 'badge-replied',
        'closed' => 'badge-read',
        'high' => 'badge-cancelled',
        'medium' => 'badge-pending',
        default => 'badge-read',
    };
}

function support_upload_dir(): string
{
    return BASE_PATH . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'support';
}

/** @return array{ok:bool,error:?string,name:?string} */
function support_store_attachment(array $file): array
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return ['ok' => true, 'error' => null, 'name' => null];
    }
    if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK || !is_uploaded_file((string) ($file['tmp_name'] ?? ''))) {
        return ['ok' => false, 'error' => 'Attachment upload failed. Try again.', 'name' => null];
    }
    if (($file['size'] ?? 0) > 3 * 1024 * 1024) {
        return ['ok' => false, 'error' => 'Attachment must be under 3MB.', 'name' => null];
    }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'application/pdf' => 'pdf'];
    if (!isset($allowed[$mime])) {
        return ['ok' => false, 'error' => 'Attachment must be JPG, PNG, WebP or PDF.', 'name' => null];
    }
    $dir = support_upload_dir();
    if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
        return ['ok' => false, 'error' => 'Could not create upload folder.', 'name' => null];
    }
    $htaccess = $dir . DIRECTORY_SEPARATOR . '.htaccess';
    if (!is_file($htaccess)) {
        @file_put_contents($htaccess, "Options -Indexes\n<IfModule mod_authz_core.c>\n    Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n    Order allow,deny\n    Deny from all\n</IfModule>\n");
    }
    $name = 'st_' . date('YmdHis') . '_' . bin2hex(random_bytes(6)) . '.' . $allowed[$mime];
    if (!move_uploaded_file($file['tmp_name'], $dir . DIRECTORY_SEPARATOR . $name)) {
        return ['ok' => false, 'error' => 'Could not save attachment.', 'name' => null];
    }
    $original = preg_replace('/[^\w.\- ()]+/u', '_', basename((string) ($file['name'] ?? '')));
    $original = mb_substr(trim((string) $original), 0, 150);
    return ['ok' => true, 'error' => null, 'name' => $name, 'original' => $original !== '' ? $original : $name];
}

/** Streams an attachment. $memberId limits it to that member's own non-internal replies; null = admin. */
function support_send_file(PDO $pdo, string $name, ?int $memberId): void
{
    $name = basename($name);
    $ok = preg_match('/^st_\d{14}_[a-f0-9]{12}\.(jpg|png|webp|pdf)$/', $name, $m);
    $allowed = false;
    if ($ok) {
        $sql = 'SELECT t.member_id FROM support_ticket_replies r INNER JOIN support_tickets t ON t.id = r.ticket_id WHERE r.attachment = ?';
        if ($memberId !== null) {
            $sql .= ' AND r.is_internal = 0';
        }
        $stmt = $pdo->prepare($sql . ' LIMIT 1');
        $stmt->execute([$name]);
        $owner = $stmt->fetchColumn();
        $allowed = $owner !== false && ($memberId === null || (int) $owner === $memberId);
    }
    $full = support_upload_dir() . DIRECTORY_SEPARATOR . $name;
    if (!$allowed || !is_file($full)) {
        http_response_code(404);
        exit('File not found.');
    }
    $types = ['jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp', 'pdf' => 'application/pdf'];
    header('Content-Type: ' . $types[$m[1]]);
    header('Content-Length: ' . filesize($full));
    header('Content-Disposition: inline; filename="' . $name . '"');
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, no-store');
    readfile($full);
    exit;
}

/** @return array{ok:bool,error:?string,id?:int,ticket_no?:string} */
function support_create_ticket(PDO $pdo, int $memberId, array $in, array $file): array
{
    support_ensure_tables($pdo);
    $type = (string) ($in['type'] ?? '');
    $category = (string) ($in['category'] ?? '');
    $priority = (string) ($in['priority'] ?? 'medium');
    $subject = trim((string) ($in['subject'] ?? ''));
    $reference = trim((string) ($in['reference'] ?? ''));
    $message = trim((string) ($in['message'] ?? ''));

    if (!isset(support_type_options()[$type])) {
        return ['ok' => false, 'error' => 'Please choose a ticket type.'];
    }
    if (!isset(support_categories()[$category])) {
        return ['ok' => false, 'error' => 'Please choose a category.'];
    }
    if (!isset(support_priorities()[$priority])) {
        $priority = 'medium';
    }
    if (mb_strlen($subject) < 5 || mb_strlen($subject) > 150) {
        return ['ok' => false, 'error' => 'Subject must be 5 to 150 characters.'];
    }
    if (mb_strlen($reference) > 100) {
        return ['ok' => false, 'error' => 'Reference must be under 100 characters.'];
    }
    if (mb_strlen($message) < 10 || mb_strlen($message) > SUPPORT_MAX_MESSAGE) {
        return ['ok' => false, 'error' => 'Please describe the issue in 10 to ' . SUPPORT_MAX_MESSAGE . ' characters.'];
    }

    $cnt = $pdo->prepare("SELECT
            SUM(status <> 'closed') AS open_cnt,
            SUM(created_at > DATE_SUB(NOW(), INTERVAL 1 DAY)) AS day_cnt
        FROM support_tickets WHERE member_id = ?");
    $cnt->execute([$memberId]);
    $c = $cnt->fetch() ?: [];
    if ((int) ($c['open_cnt'] ?? 0) >= SUPPORT_MAX_OPEN) {
        return ['ok' => false, 'error' => 'You already have ' . SUPPORT_MAX_OPEN . ' open tickets. Please wait for a reply or close one first.'];
    }
    if ((int) ($c['day_cnt'] ?? 0) >= SUPPORT_MAX_PER_DAY) {
        return ['ok' => false, 'error' => 'Daily ticket limit reached. Please try again tomorrow.'];
    }

    $up = support_store_attachment($file);
    if (!$up['ok']) {
        return ['ok' => false, 'error' => $up['error']];
    }

    try {
        $pdo->beginTransaction();
        $pdo->prepare("INSERT INTO support_tickets
                (member_id, type, category, priority, subject, reference, status, last_reply_by, member_unread, admin_unread, created_at, updated_at)
                VALUES (?, ?, ?, ?, ?, ?, 'open', 'member', 0, 1, NOW(), NOW())")
            ->execute([$memberId, $type, $category, $priority, $subject, $reference !== '' ? $reference : null]);
        $id = (int) $pdo->lastInsertId();
        $no = 'TKT' . str_pad((string) $id, 6, '0', STR_PAD_LEFT);
        $pdo->prepare('UPDATE support_tickets SET ticket_no = ? WHERE id = ?')->execute([$no, $id]);
        $pdo->prepare("INSERT INTO support_ticket_replies (ticket_id, sender, message, attachment, attachment_name, created_at) VALUES (?, 'member', ?, ?, ?, NOW())")
            ->execute([$id, $message, $up['name'], $up['original'] ?? null]);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        if ($up['name']) {
            @unlink(support_upload_dir() . DIRECTORY_SEPARATOR . $up['name']);
        }
        return ['ok' => false, 'error' => 'Could not create the ticket. Please try again.'];
    }
    return ['ok' => true, 'error' => null, 'id' => $id, 'ticket_no' => $no];
}

function support_get_ticket(PDO $pdo, int $id, ?int $memberId = null): ?array
{
    support_ensure_tables($pdo);
    $sql = 'SELECT t.*, m.member_id AS member_code, m.full_name AS member_name, m.phone AS member_phone, m.email AS member_email
            FROM support_tickets t INNER JOIN members m ON m.id = t.member_id WHERE t.id = ?';
    $params = [$id];
    if ($memberId !== null) {
        $sql .= ' AND t.member_id = ?';
        $params[] = $memberId;
    }
    $stmt = $pdo->prepare($sql . ' LIMIT 1');
    $stmt->execute($params);
    return $stmt->fetch() ?: null;
}

function support_replies(PDO $pdo, int $ticketId, bool $withInternal): array
{
    $sql = 'SELECT r.*, a.full_name AS admin_name FROM support_ticket_replies r
            LEFT JOIN admins a ON a.id = r.admin_id WHERE r.ticket_id = ?';
    if (!$withInternal) {
        $sql .= ' AND r.is_internal = 0';
    }
    $stmt = $pdo->prepare($sql . ' ORDER BY r.id ASC');
    $stmt->execute([$ticketId]);
    return $stmt->fetchAll();
}

/**
 * Member reply re-opens the ticket; admin reply marks it answered (unless a status is chosen).
 * Internal notes are visible to admins only and do not notify the member.
 */
function support_add_reply(PDO $pdo, array $ticket, string $sender, ?int $adminId, string $message, array $file, bool $internal = false, ?string $newStatus = null): array
{
    $message = trim($message);
    if (mb_strlen($message) < 2 || mb_strlen($message) > SUPPORT_MAX_MESSAGE) {
        return ['ok' => false, 'error' => 'Reply must be 2 to ' . SUPPORT_MAX_MESSAGE . ' characters.'];
    }
    if ($sender === 'member' && ($ticket['status'] ?? '') === 'closed' && !empty($ticket['closed_at'])
        && strtotime((string) $ticket['closed_at']) < time() - 7 * 86400) {
        return ['ok' => false, 'error' => 'This ticket was closed more than 7 days ago. Please raise a new ticket.'];
    }
    $up = support_store_attachment($file);
    if (!$up['ok']) {
        return ['ok' => false, 'error' => $up['error']];
    }

    $id = (int) $ticket['id'];
    $pdo->prepare('INSERT INTO support_ticket_replies (ticket_id, sender, admin_id, message, attachment, attachment_name, is_internal, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, NOW())')
        ->execute([$id, $sender, $adminId, $message, $up['name'], $up['original'] ?? null, $internal ? 1 : 0]);

    if ($sender === 'member') {
        $pdo->prepare("UPDATE support_tickets SET status = 'open', last_reply_by = 'member', admin_unread = 1,
                closed_at = NULL, closed_by = NULL, updated_at = NOW() WHERE id = ?")
            ->execute([$id]);
    } elseif ($internal) {
        $pdo->prepare('UPDATE support_tickets SET updated_at = NOW() WHERE id = ?')->execute([$id]);
    } else {
        $status = isset(support_statuses()[(string) $newStatus]) ? $newStatus : 'answered';
        $pdo->prepare("UPDATE support_tickets SET status = ?, last_reply_by = 'admin', member_unread = 1, admin_unread = 0,
                closed_at = IF(? = 'closed', NOW(), NULL), closed_by = IF(? = 'closed', 'admin', NULL), updated_at = NOW() WHERE id = ?")
            ->execute([$status, $status, $status, $id]);
    }
    return ['ok' => true, 'error' => null];
}

function support_set_status(PDO $pdo, int $id, string $status, string $by): bool
{
    if (!isset(support_statuses()[$status])) {
        return false;
    }
    $closed = $status === 'closed';
    $pdo->prepare('UPDATE support_tickets SET status = ?, closed_at = ?, closed_by = ?, updated_at = NOW()'
            . ($by === 'admin' ? ', member_unread = 1' : '') . ' WHERE id = ?')
        ->execute([$status, $closed ? date('Y-m-d H:i:s') : null, $closed ? $by : null, $id]);
    return true;
}

function support_set_priority(PDO $pdo, int $id, string $priority): bool
{
    if (!isset(support_priorities()[$priority])) {
        return false;
    }
    $pdo->prepare('UPDATE support_tickets SET priority = ? WHERE id = ?')->execute([$priority, $id]);
    return true;
}

function support_rate(PDO $pdo, int $id, int $memberId, int $rating): bool
{
    if ($rating < 1 || $rating > 5) {
        return false;
    }
    $stmt = $pdo->prepare("UPDATE support_tickets SET rating = ? WHERE id = ? AND member_id = ? AND status = 'closed'");
    $stmt->execute([$rating, $id, $memberId]);
    return $stmt->rowCount() > 0;
}

function support_mark_read(PDO $pdo, int $id, string $side): void
{
    $col = $side === 'admin' ? 'admin_unread' : 'member_unread';
    $pdo->prepare("UPDATE support_tickets SET {$col} = 0 WHERE id = ?")->execute([$id]);
}

function support_member_tickets(PDO $pdo, int $memberId, int $limit = 50): array
{
    support_ensure_tables($pdo);
    $limit = max(1, min(10000, $limit));
    $stmt = $pdo->prepare("SELECT * FROM support_tickets WHERE member_id = ? ORDER BY (status = 'closed'), updated_at DESC LIMIT {$limit}");
    $stmt->execute([$memberId]);
    return $stmt->fetchAll();
}

function support_member_unread_count(PDO $pdo, int $memberId): int
{
    try {
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM support_tickets WHERE member_id = ? AND member_unread = 1');
        $stmt->execute([$memberId]);
        return (int) $stmt->fetchColumn();
    } catch (Throwable $e) {
        return 0;
    }
}

/** Tickets waiting on admin (new or member replied). */
function support_admin_pending_count(PDO $pdo): int
{
    try {
        return (int) $pdo->query("SELECT COUNT(*) FROM support_tickets WHERE status IN ('open','in_progress') AND admin_unread = 1")->fetchColumn();
    } catch (Throwable $e) {
        return 0;
    }
}

function support_file_link(string $base, ?string $name): ?string
{
    return $name ? $base . '?f=' . rawurlencode($name) : null;
}

/** Drag-and-drop upload box (styles/JS in assets/css|js/support-upload.*). */
function support_upload_field(string $label = 'Attachment (optional)', string $name = 'attachment', bool $compact = false): string
{
    $id = 'sup_' . preg_replace('/[^a-z0-9_]/i', '', $name) . '_' . bin2hex(random_bytes(3));
    $ico = '<span class="sup-drop-ico" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M21 15v4a2 2 0 01-2 2H5a2 2 0 01-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" y1="3" x2="12" y2="15"/></svg></span>';
    $emptyInner = $compact
        ? $ico . '<span class="sup-drop-copy"><strong class="sup-drop-link">Click to upload</strong><span>or drag &amp; drop</span><small>JPG, PNG, WebP or PDF · max 3MB</small></span>'
        : $ico . '<strong>Drag &amp; drop a file here or <span class="sup-drop-link">browse</span></strong>'
            . '<small>JPG, PNG, WebP or PDF · max 3MB · you can also paste a screenshot (Ctrl+V)</small>';
    return '<div class="sup-field' . ($compact ? ' is-compact' : '') . '">'
        . ($label !== '' ? '<label for="' . $id . '">' . e($label) . '</label>' : '')
        . '<div class="sup-drop' . ($compact ? ' is-compact' : '') . '" data-sup-drop data-max="' . (3 * 1024 * 1024) . '" tabindex="0" role="button" aria-label="Upload attachment">'
        . '<input type="file" id="' . $id . '" name="' . e($name) . '" class="sup-drop-input" accept="image/jpeg,image/png,image/webp,application/pdf">'
        . '<div class="sup-drop-empty">' . $emptyInner . '</div>'
        . '<div class="sup-drop-preview" hidden>'
        . '<span class="sup-drop-thumb"><img alt="" hidden><span class="sup-drop-pdf" hidden>PDF</span></span>'
        . '<span class="sup-drop-meta"><strong class="sup-drop-name"></strong><small class="sup-drop-size"></small></span>'
        . '<button type="button" class="sup-drop-change">Change</button>'
        . '<button type="button" class="sup-drop-remove" aria-label="Remove file">&times;</button>'
        . '</div>'
        . '</div>'
        . '<p class="sup-drop-error" hidden></p>'
        . '</div>';
}

/** Attachment shown inside a ticket message: image thumbnail or PDF chip. */
function support_attachment_html(string $base, ?string $name, ?string $displayName = null, bool $chip = false): string
{
    $link = support_file_link($base, $name);
    if ($link === null) {
        return '';
    }
    if ($chip) {
        return '<a class="sup-att-chip" href="' . e($link) . '" target="_blank" rel="noopener">'
            . '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M21.44 11.05l-9.19 9.19a6 6 0 01-8.49-8.49l9.19-9.19a4 4 0 015.66 5.66l-9.2 9.19a2 2 0 01-2.83-2.83l8.49-8.48"/></svg>'
            . '<span>' . e($displayName ?: (string) $name) . '</span></a>';
    }
    if (preg_match('/\.pdf$/i', (string) $name)) {
        return '<a class="sup-att sup-att-pdf" href="' . e($link) . '" target="_blank" rel="noopener">'
            . '<span class="sup-att-pdf-ico">PDF</span><span>Open PDF attachment</span></a>';
    }
    return '<a class="sup-att sup-att-img" href="' . e($link) . '" target="_blank" rel="noopener" title="Open full image">'
        . '<img src="' . e($link) . '" alt="Attachment" loading="lazy"></a>';
}

/** <link>/<script> tags for the upload box; $assetBase is the path to the root assets folder. */
function support_upload_assets(string $assetBase): string
{
    $root = dirname(__DIR__) . '/assets/';
    return '<link rel="stylesheet" href="' . e($assetBase) . 'css/support-upload.css?v=' . (int) @filemtime($root . 'css/support-upload.css') . '">'
        . '<script src="' . e($assetBase) . 'js/support-upload.js?v=' . (int) @filemtime($root . 'js/support-upload.js') . '" defer></script>';
}
