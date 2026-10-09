<?php
/**
 * Member transaction password (separate from login password).
 * Used to authorise member-to-member (P2P) wallet transfers.
 *
 * Until a member sets their own, the current login password is the transaction
 * password (txn_pwd_custom = 0), so a login password change carries over automatically.
 */

const TXN_PWD_MAX_FAILS = 5;
const TXN_PWD_LOCK_MINUTES = 30;
const TXN_PWD_MIN_LENGTH = 6;
const TXN_PWD_SET_MAX_FAILS = 5;
const TXN_PWD_SET_LOCK_MINUTES = 15;

function txn_pwd_enabled(): bool
{
    return feature_enabled('feature_txn_password_enabled');
}

function txn_pwd_ensure_schema(PDO $pdo): void
{
    static $done = false;
    if ($done || $pdo->inTransaction()) {
        return;
    }
    $added = [];
    foreach ([
        'txn_password' => 'VARCHAR(255) NULL',
        'txn_pwd_custom' => 'TINYINT(1) NOT NULL DEFAULT 0',
        'txn_pwd_fail_count' => 'INT NOT NULL DEFAULT 0',
        'txn_pwd_locked_until' => 'DATETIME NULL',
        'txn_set_fail_count' => 'INT NOT NULL DEFAULT 0',
        'txn_set_locked_until' => 'DATETIME NULL',
    ] as $col => $def) {
        try {
            $chk = $pdo->query('SHOW COLUMNS FROM members LIKE ' . $pdo->quote($col));
            if ($chk && !$chk->fetch()) {
                $pdo->exec("ALTER TABLE members ADD COLUMN {$col} {$def}");
                $added[] = $col;
            }
        } catch (Throwable $e) {
            // ignore
        }
    }
    if (in_array('txn_pwd_custom', $added, true)) {
        try {
            // Older installs copied the login hash into txn_password; anything different was set by the member.
            $pdo->exec("UPDATE members SET txn_pwd_custom = 1 WHERE txn_password IS NOT NULL AND txn_password <> '' AND txn_password <> password");
            $pdo->exec('UPDATE members SET txn_password = NULL WHERE txn_pwd_custom = 0');
        } catch (Throwable $e) {
            // ignore
        }
    }
    $done = true;
}

/** @return array{password:string,txn_password:?string,txn_pwd_custom:int,txn_pwd_fail_count:int,lock_secs:int,set_lock_secs:int,txn_set_fail_count:int}|null */
function txn_pwd_row(PDO $pdo, int $memberId): ?array
{
    txn_pwd_ensure_schema($pdo);
    $stmt = $pdo->prepare('SELECT password, txn_password, txn_pwd_custom, txn_pwd_fail_count, txn_pwd_locked_until, txn_set_fail_count,
            GREATEST(0, COALESCE(TIMESTAMPDIFF(SECOND, NOW(), txn_pwd_locked_until), 0)) AS lock_secs,
            GREATEST(0, COALESCE(TIMESTAMPDIFF(SECOND, NOW(), txn_set_locked_until), 0)) AS set_lock_secs
        FROM members WHERE id = ? LIMIT 1');
    $stmt->execute([$memberId]);
    $row = $stmt->fetch();
    return $row ?: null;
}

/** Hash the transaction password is checked against. */
function txn_pwd_effective_hash(?array $row): string
{
    if (!$row) {
        return '';
    }
    if ((int) ($row['txn_pwd_custom'] ?? 0) === 1 && !empty($row['txn_password'])) {
        return (string) $row['txn_password'];
    }
    return (string) ($row['password'] ?? '');
}

/** True while the login password is still used as the transaction password. */
function txn_pwd_is_default(?array $row): bool
{
    return $row !== null && (int) ($row['txn_pwd_custom'] ?? 0) !== 1;
}

function txn_pwd_is_set(PDO $pdo, int $memberId): bool
{
    return txn_pwd_effective_hash(txn_pwd_row($pdo, $memberId)) !== '';
}

/** Minutes left on the transfer lock, or 0 when not locked. */
function txn_pwd_lock_minutes_left(?array $row): int
{
    $secs = (int) ($row['lock_secs'] ?? 0);
    return $secs > 0 ? (int) ceil($secs / 60) : 0;
}

/**
 * Create or reset the transaction password. Always requires the login password.
 * Wrong login passwords are throttled separately from the transfer lock.
 * @return array{ok:bool,error:?string}
 */
function txn_pwd_set(PDO $pdo, int $memberId, string $loginPassword, string $new, string $confirm): array
{
    $row = txn_pwd_row($pdo, $memberId);
    if (!$row) {
        return ['ok' => false, 'error' => 'Member not found.'];
    }
    $setLock = (int) ($row['set_lock_secs'] ?? 0);
    if ($setLock > 0) {
        return ['ok' => false, 'error' => 'Too many wrong login passwords. Try again after ' . (int) ceil($setLock / 60) . ' minute(s).'];
    }
    if ($loginPassword === '' || $new === '' || $confirm === '') {
        return ['ok' => false, 'error' => 'All fields are required.'];
    }
    if (!password_verify($loginPassword, (string) $row['password'])) {
        $fails = (int) ($row['txn_set_fail_count'] ?? 0) + 1;
        if ($fails >= TXN_PWD_SET_MAX_FAILS) {
            $pdo->prepare('UPDATE members SET txn_set_fail_count = 0, txn_set_locked_until = DATE_ADD(NOW(), INTERVAL ' . TXN_PWD_SET_LOCK_MINUTES . ' MINUTE) WHERE id = ?')
                ->execute([$memberId]);
            return ['ok' => false, 'error' => 'Login password is incorrect. Locked for ' . TXN_PWD_SET_LOCK_MINUTES . ' minutes.'];
        }
        $pdo->prepare('UPDATE members SET txn_set_fail_count = ? WHERE id = ?')->execute([$fails, $memberId]);
        return ['ok' => false, 'error' => 'Login password is incorrect. ' . (TXN_PWD_SET_MAX_FAILS - $fails) . ' attempt(s) left.'];
    }
    if (strlen($new) < TXN_PWD_MIN_LENGTH) {
        return ['ok' => false, 'error' => 'Transaction password must be at least ' . TXN_PWD_MIN_LENGTH . ' characters.'];
    }
    if ($new !== $confirm) {
        return ['ok' => false, 'error' => 'Transaction password and confirmation do not match.'];
    }
    $pdo->prepare('UPDATE members SET txn_password = ?, txn_pwd_custom = 1, txn_pwd_fail_count = 0, txn_pwd_locked_until = NULL,
            txn_set_fail_count = 0, txn_set_locked_until = NULL WHERE id = ?')
        ->execute([password_hash($new, PASSWORD_DEFAULT), $memberId]);
    return ['ok' => true, 'error' => null];
}

/**
 * Check the transaction password. Locks after TXN_PWD_MAX_FAILS wrong tries.
 * @return array{ok:bool,error:?string}
 */
function txn_pwd_verify(PDO $pdo, int $memberId, string $input): array
{
    $row = txn_pwd_row($pdo, $memberId);
    $hash = txn_pwd_effective_hash($row);
    if ($hash === '') {
        return ['ok' => false, 'error' => 'Create your transaction password first.'];
    }
    $lockLeft = txn_pwd_lock_minutes_left($row);
    if ($lockLeft > 0) {
        return ['ok' => false, 'error' => 'Too many wrong attempts. Try again after ' . $lockLeft . ' minute(s).'];
    }
    if ($input !== '' && password_verify($input, $hash)) {
        if ((int) $row['txn_pwd_fail_count'] > 0 || !empty($row['txn_pwd_locked_until'])) {
            $pdo->prepare('UPDATE members SET txn_pwd_fail_count = 0, txn_pwd_locked_until = NULL WHERE id = ?')->execute([$memberId]);
        }
        return ['ok' => true, 'error' => null];
    }

    $fails = (int) $row['txn_pwd_fail_count'] + 1;
    if ($fails >= TXN_PWD_MAX_FAILS) {
        $pdo->prepare('UPDATE members SET txn_pwd_fail_count = 0, txn_pwd_locked_until = DATE_ADD(NOW(), INTERVAL ' . TXN_PWD_LOCK_MINUTES . ' MINUTE) WHERE id = ?')
            ->execute([$memberId]);
        return ['ok' => false, 'error' => 'Wrong transaction password. Transfers are locked for ' . TXN_PWD_LOCK_MINUTES . ' minutes.'];
    }
    $pdo->prepare('UPDATE members SET txn_pwd_fail_count = ? WHERE id = ?')->execute([$fails, $memberId]);
    $left = TXN_PWD_MAX_FAILS - $fails;
    return ['ok' => false, 'error' => 'Wrong transaction password. ' . $left . ' attempt(s) left.'];
}
