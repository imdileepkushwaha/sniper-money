<?php
/**
 * Daily Sniper plan payouts (trade margin, sponsor, level ROI, salary).
 * Direct income for a calendar day is credited on the next morning run.
 *
 * HTTP:  POST /cron/daily-sniper.php with header X-Cron-Token
 * CLI:   php cron/daily-sniper.php
 *        php cron/daily-sniper.php --date=2026-12-21
 */

if (PHP_SAPI === 'cli' && empty($_SERVER['HTTP_HOST'])) {
    $_SERVER['HTTP_HOST'] = 'localhost';
}

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/sniper_plan.php';

if (!headers_sent()) {
    header('Content-Type: text/plain; charset=utf-8');
}

$isCli = PHP_SAPI === 'cli';
$tokenOk = false;
$earnDate = date('Y-m-d');

if ($isCli) {
    $tokenOk = true;
    global $argv;
    foreach ($argv ?? [] as $arg) {
        if (str_starts_with((string) $arg, '--date=')) {
            $cand = substr((string) $arg, 7);
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $cand)) {
                $earnDate = $cand;
            }
        }
    }
} else {
    $expected = setting('closing_auto_cron_token', '');
    if ($expected === '') {
        $expected = setting('sniper_cron_token', '');
    }
    if (cron_token_ok($expected)) {
        $tokenOk = true;
    }
    $cand = (string) ($_GET['date'] ?? $_POST['date'] ?? '');
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $cand)) {
        $earnDate = $cand;
    }
}

if (!$tokenOk) {
    http_response_code(403);
    echo "Forbidden\n";
    exit;
}

if (!sniper_plan_enabled()) {
    echo "SKIP sniper plan disabled\n";
    exit(0);
}

try {
    $stats = sniper_plan_run_daily($pdo, $earnDate);
    feature_save($pdo, 'sniper_daily_last_run_at', date('Y-m-d H:i:s'));
    feature_save($pdo, 'sniper_daily_last_date', $earnDate);
    feature_save(
        $pdo,
        'sniper_daily_last_message',
        'trade=' . $stats['trade']
        . ' sponsor=' . $stats['sponsor']
        . ' level=' . $stats['level']
        . ' salary=' . $stats['salary']
        . ' members=' . $stats['members']
        . ' direct=' . (sniper_plan_direct_income_enabled() ? 'on' : 'off')
    );
    echo 'OK date=' . $earnDate
        . ' trade=' . $stats['trade']
        . ' sponsor=' . $stats['sponsor']
        . ' level=' . $stats['level']
        . ' salary=' . $stats['salary']
        . ' members=' . $stats['members']
        . ' direct=' . (sniper_plan_direct_income_enabled() ? 'on' : 'off')
        . "\n";
    exit(0);
} catch (Throwable $e) {
    http_response_code(500);
    echo 'ERROR ' . $e->getMessage() . "\n";
    exit(1);
}
