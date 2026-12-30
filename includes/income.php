<?php
/**
 * User income / commission report helpers
 */
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/sniper_plan.php';

/** Reversed Direct income stays in admin, and stays off member income lists. */
function income_hide_reversed_direct_sql(string $alias = ''): string
{
    $p = $alias !== '' ? $alias . '.' : '';
    return "NOT ({$p}status = 'cancelled' AND {$p}type = 'referral' AND {$p}description LIKE 'Direct income day %')";
}

/** Full catalog of income types (for historical filters / meta lookup). */
function income_types_catalog(): array
{
    return [
        'binary' => [
            'key' => 'binary',
            'label' => 'Binary Income',
            'short' => 'Binary',
            'file' => 'income-binary.php',
            'kicker' => 'Pair matching',
            'desc' => 'Earnings from left/right binary pairs in your team.',
            'tone' => 'blue',
        ],
        'referral' => [
            'key' => 'referral',
            'label' => 'Referral/Direct Income',
            'short' => 'Referral/Direct',
            'file' => 'income-referral.php',
            'kicker' => 'Direct sponsor',
            'desc' => 'Bonus credited when your direct members activate a package.',
            'tone' => 'green',
        ],
        'matching' => [
            'key' => 'matching',
            'label' => 'Matching Income',
            'short' => 'Matching',
            'file' => 'income-matching.php',
            'kicker' => 'Team match',
            'desc' => 'Matching bonus on binary income earned by your downline.',
            'tone' => 'orange',
        ],
        'level' => [
            'key' => 'level',
            'label' => 'Level Income',
            'short' => 'Level',
            'file' => 'income-level.php',
            'kicker' => 'Generation',
            'desc' => 'Level-wise income from deeper generations in your network.',
            'tone' => 'purple',
        ],
        'trade_margin' => [
            'key' => 'trade_margin',
            'label' => 'Daily ROI',
            'short' => 'Daily ROI',
            'file' => 'income-trade.php',
            'kicker' => 'Daily ROI',
            'desc' => 'Daily ROI credited to your Daily ROI Wallet.',
            'tone' => 'blue',
        ],
        'salary' => [
            'key' => 'salary',
            'label' => 'Salary Income',
            'short' => 'Salary',
            'file' => 'income-salary.php',
            'kicker' => 'Rank salary',
            'desc' => 'Weekly salary from qualified team and business slabs.',
            'tone' => 'gold',
        ],
        'other' => [
            'key' => 'other',
            'label' => 'Other Income',
            'short' => 'Other',
            'file' => 'income-other.php',
            'kicker' => 'Adjustments',
            'desc' => 'Manual credits, rewards, and other special income entries.',
            'tone' => 'gold',
        ],
    ];
}

/** Enabled income types for the current plan / feature flags (+ always other). */
function income_types(): array
{
    $all = income_types_catalog();
    $out = [];
    if (feature_enabled('feature_binary_income') && plan_uses_binary()) {
        $out['binary'] = $all['binary'];
    }
    if (feature_enabled('feature_referral_income')) {
        $out['referral'] = $all['referral'];
    }
    if (feature_enabled('feature_matching_income') && plan_uses_binary()) {
        $out['matching'] = $all['matching'];
    }
    if (feature_enabled('feature_level_income') && plan_uses_level()) {
        $out['level'] = $all['level'];
    }
    if (function_exists('sniper_plan_enabled') && sniper_plan_enabled()) {
        $out['trade_margin'] = $all['trade_margin'];
        $out['salary'] = $all['salary'];
        if (isset($all['referral'])) {
            $out['referral'] = $all['referral'];
            $out['referral']['label'] = 'Direct Income';
            $out['referral']['short'] = 'Direct';
            $out['referral']['kicker'] = 'Direct members';
            $out['referral']['desc'] = '0.50% daily for 40 days (20% total) from direct joining.';
        }
        if (isset($out['level'])) {
            $out['level']['desc'] = 'ROI-to-ROI share of downline Daily ROI across open levels.';
        }
    }
    $out['other'] = $all['other'];
    return $out;
}

function income_type_meta(string $type): ?array
{
    $types = income_types();
    if (isset($types[$type])) {
        return $types[$type];
    }
    $catalog = income_types_catalog();
    return $catalog[$type] ?? null;
}

/** SVG icon markup for income type / banner (stroke icons). */
function income_type_icon(string $type): string
{
    return match ($type) {
        'binary' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="5" r="2"/><circle cx="5" cy="19" r="2"/><circle cx="19" cy="19" r="2"/><path d="M12 7v4M12 11L5 17M12 11l7 6"/></svg>',
        'referral' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M16 21v-2a4 4 0 00-4-4H6a4 4 0 00-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 11l-3-3 3-3"/></svg>',
        'matching' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M17 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 00-3-3.87M16 3.13a4 4 0 010 7.75"/></svg>',
        'level' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M4 19h16M7 15V9M12 15V5M17 15v-3"/></svg>',
        'other' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M12 2l3 7h7l-5.5 4.5L18 21l-6-4-6 4 1.5-7.5L2 9h7z"/></svg>',
        'salary' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="3" y="6" width="18" height="13" rx="2"/><path d="M3 10h18"/><path d="M8 15h3"/></svg>',
        'trade_margin' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M4 19V9"/><path d="M10 19V5"/><path d="M16 19v-7"/><path d="M22 19V8"/></svg>',
        'summary' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M6 3h12"/><path d="M6 8h12"/><path d="m6 13 8.5 8"/><path d="M6 13h3"/><path d="M9 13c6.667 0 6.667-10 0-10"/></svg>',
        'recent' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="12" r="10"/><path d="M12 6v6l4 2"/></svg>',
        default => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M6 3h12"/><path d="M6 8h12"/><path d="m6 13 8.5 8"/><path d="M6 13h3"/><path d="M9 13c6.667 0 6.667-10 0-10"/></svg>',
    };
}

function income_status_pill(string $status): string
{
    $s = strtolower($status);
    $cls = match ($s) {
        'paid' => 'is-ok',
        'pending' => 'is-wait',
        'cancelled' => 'is-bad',
        default => 'is-muted',
    };
    return '<span class="inc-pill ' . $cls . '">' . e(ucfirst($s)) . '</span>';
}

function income_sum(PDO $pdo, int $memberId, ?string $type = null, ?string $status = null): float
{
    $where = ['member_id = ?'];
    $params = [$memberId];
    if ($type !== null && $type !== '') {
        $where[] = 'type = ?';
        $params[] = $type;
    }
    if ($status !== null && $status !== '') {
        $where[] = 'status = ?';
        $params[] = $status;
    }
    $where[] = income_hide_reversed_direct_sql();
    $sql = 'SELECT COALESCE(SUM(amount), 0) FROM commissions WHERE ' . implode(' AND ', $where);
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return (float) $stmt->fetchColumn();
}

function income_count(PDO $pdo, int $memberId, ?string $type = null, ?string $status = null): int
{
    $where = ['member_id = ?'];
    $params = [$memberId];
    if ($type !== null && $type !== '') {
        $where[] = 'type = ?';
        $params[] = $type;
    }
    if ($status !== null && $status !== '') {
        $where[] = 'status = ?';
        $params[] = $status;
    }
    $where[] = income_hide_reversed_direct_sql();
    $sql = 'SELECT COUNT(*) FROM commissions WHERE ' . implode(' AND ', $where);
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return (int) $stmt->fetchColumn();
}

/**
 * Fetch paginated commission rows for a member.
 * @return array{rows:array,total:int,total_pages:int,page:int}
 */
function income_fetch_rows(PDO $pdo, int $memberId, string $type, string $statusFilter = '', int $page = 1, int $perPage = 15): array
{
    $page = max(1, $page);
    $perPage = max(5, min(50, $perPage));
    $offset = ($page - 1) * $perPage;

    $where = ['c.member_id = ?', 'c.type = ?'];
    $params = [$memberId, $type];
    if (in_array($statusFilter, ['pending', 'paid', 'cancelled'], true)) {
        $where[] = 'c.status = ?';
        $params[] = $statusFilter;
    }
    $where[] = income_hide_reversed_direct_sql('c');
    $whereSql = implode(' AND ', $where);

    $countStmt = $pdo->prepare("SELECT COUNT(*) FROM commissions c WHERE $whereSql");
    $countStmt->execute($params);
    $total = (int) $countStmt->fetchColumn();
    $totalPages = max(1, (int) ceil($total / $perPage));

    $stmt = $pdo->prepare("
        SELECT c.*,
               fm.member_id AS from_mid,
               fm.full_name AS from_name,
               fm.username AS from_username
        FROM commissions c
        LEFT JOIN members fm ON fm.id = c.from_member_id
        WHERE $whereSql
        ORDER BY c.id DESC
        LIMIT $perPage OFFSET $offset
    ");
    $stmt->execute($params);

    return [
        'rows' => $stmt->fetchAll(),
        'total' => $total,
        'total_pages' => $totalPages,
        'page' => $page,
    ];
}

/** Types shown on a report page. Salary and trade margin stay separate. */
function income_report_types(string $type): array
{
    return [$type];
}

/** Income switch links. Other income stays hidden. */
function income_nav_links(): array
{
    $links = [
        ['href' => 'income-summary.php', 'label' => 'Summary', 'page' => 'income-summary'],
        ['href' => 'income-referral.php', 'label' => (function_exists('sniper_plan_enabled') && sniper_plan_enabled()) ? 'Direct' : 'Referral', 'page' => 'income-referral'],
        ['href' => 'income-level.php', 'label' => 'Level', 'page' => 'income-level'],
    ];
    if (function_exists('sniper_plan_enabled') && sniper_plan_enabled()) {
        $links[] = ['href' => 'salary-rank.php', 'label' => 'Rank', 'page' => 'salary-rank'];
        $links[] = ['href' => 'income-salary.php', 'label' => 'Salary', 'page' => 'income-salary'];
        $links[] = ['href' => 'income-trade.php', 'label' => 'Daily ROI', 'page' => 'income-trade'];
    }
    return $links;
}

/** Show stored trade-margin wording as Daily ROI on user screens. */
function income_display_text(?string $text): string
{
    $text = trim((string) $text);
    if ($text === '') {
        return '';
    }
    $text = (string) preg_replace('/daily\s+trade\s+margin/i', 'Daily ROI', $text);
    $text = (string) preg_replace('/trade\s+margin\s+wallet/i', 'previous wallet', $text);
    $text = (string) preg_replace('/trade\s+margin/i', 'Daily ROI', $text);
    return (string) preg_replace('/sponsor\s+income/i', 'Direct income', $text);
}

function income_sum_types(PDO $pdo, int $memberId, array $types, ?string $status = null): float
{
    $total = 0.0;
    foreach ($types as $type) {
        $total += income_sum($pdo, $memberId, (string) $type, $status);
    }
    return $total;
}

function income_count_types(PDO $pdo, int $memberId, array $types, ?string $status = null): int
{
    $total = 0;
    foreach ($types as $type) {
        $total += income_count($pdo, $memberId, (string) $type, $status);
    }
    return $total;
}

/**
 * @return array{rows:array,total:int,total_pages:int,page:int}
 */
function income_fetch_rows_types(PDO $pdo, int $memberId, array $types, string $statusFilter = '', int $page = 1, int $perPage = 15): array
{
    $types = array_values(array_filter(array_map('strval', $types)));
    if (count($types) === 1) {
        return income_fetch_rows($pdo, $memberId, $types[0], $statusFilter, $page, $perPage);
    }
    if (!$types) {
        return ['rows' => [], 'total' => 0, 'total_pages' => 1, 'page' => 1];
    }

    $page = max(1, $page);
    $perPage = max(5, min(50, $perPage));
    $offset = ($page - 1) * $perPage;
    $placeholders = implode(',', array_fill(0, count($types), '?'));
    $where = ['c.member_id = ?', "c.type IN ($placeholders)"];
    $params = array_merge([$memberId], $types);
    if (in_array($statusFilter, ['pending', 'paid', 'cancelled'], true)) {
        $where[] = 'c.status = ?';
        $params[] = $statusFilter;
    }
    $where[] = income_hide_reversed_direct_sql('c');
    $whereSql = implode(' AND ', $where);

    $countStmt = $pdo->prepare("SELECT COUNT(*) FROM commissions c WHERE $whereSql");
    $countStmt->execute($params);
    $total = (int) $countStmt->fetchColumn();
    $totalPages = max(1, (int) ceil($total / $perPage));
    if ($page > $totalPages) {
        $page = $totalPages;
        $offset = ($page - 1) * $perPage;
    }

    $stmt = $pdo->prepare("
        SELECT c.*,
               fm.member_id AS from_mid,
               fm.full_name AS from_name,
               fm.username AS from_username
        FROM commissions c
        LEFT JOIN members fm ON fm.id = c.from_member_id
        WHERE $whereSql
        ORDER BY c.id DESC
        LIMIT $perPage OFFSET $offset
    ");
    $stmt->execute($params);

    return [
        'rows' => $stmt->fetchAll(),
        'total' => $total,
        'total_pages' => $totalPages,
        'page' => $page,
    ];
}
