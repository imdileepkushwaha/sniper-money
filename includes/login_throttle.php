<?php
/**
 * Failed-login throttling for all panels.
 * Lock is per login ID + IP (so an attacker cannot lock out the real user from
 * another network), plus a looser per-IP cap against password spraying.
 */

const LOGIN_MAX_FAILS = 5;
const LOGIN_IP_MAX_FAILS = 20;
const LOGIN_WINDOW_MINUTES = 15;

function login_throttle_ensure(PDO $pdo): void
{
    static $done = false;
    if ($done) {
        return;
    }
    try {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS login_attempts (
                id INT AUTO_INCREMENT PRIMARY KEY,
                scope VARCHAR(20) NOT NULL,
                identifier VARCHAR(190) NOT NULL,
                ip VARCHAR(45) NOT NULL,
                attempted_at DATETIME NOT NULL,
                KEY idx_la_ident (scope, identifier, ip, attempted_at),
                KEY idx_la_ip (scope, ip, attempted_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
        if (random_int(1, 50) === 1) {
            $pdo->exec('DELETE FROM login_attempts WHERE attempted_at < DATE_SUB(NOW(), INTERVAL 1 DAY)');
        }
    } catch (Throwable $e) {
        // table may be unavailable during install
    }
    $done = true;
}

function login_throttle_ip(): string
{
    return substr((string) ($_SERVER['REMOTE_ADDR'] ?? 'cli'), 0, 45);
}

function login_throttle_ident(string $identifier): string
{
    return substr(strtolower(trim($identifier)), 0, 190);
}

/** Minutes the caller must wait, or 0 when a login attempt is allowed. */
function login_throttle_wait_minutes(PDO $pdo, string $scope, string $identifier): int
{
    login_throttle_ensure($pdo);
    $ip = login_throttle_ip();
    $window = LOGIN_WINDOW_MINUTES;
    try {
        $checks = [
            ['SELECT COUNT(*) AS c, TIMESTAMPDIFF(SECOND, NOW(), DATE_ADD(MIN(attempted_at), INTERVAL ' . $window . ' MINUTE)) AS remain FROM login_attempts WHERE scope = ? AND identifier = ? AND ip = ? AND attempted_at > DATE_SUB(NOW(), INTERVAL ' . $window . ' MINUTE)', [$scope, login_throttle_ident($identifier), $ip], LOGIN_MAX_FAILS],
            ['SELECT COUNT(*) AS c, TIMESTAMPDIFF(SECOND, NOW(), DATE_ADD(MIN(attempted_at), INTERVAL ' . $window . ' MINUTE)) AS remain FROM login_attempts WHERE scope = ? AND ip = ? AND attempted_at > DATE_SUB(NOW(), INTERVAL ' . $window . ' MINUTE)', [$scope, $ip], LOGIN_IP_MAX_FAILS],
        ];
        $wait = 0;
        foreach ($checks as [$sql, $params, $max]) {
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: ['c' => 0, 'remain' => 0];
            if ((int) $row['c'] >= $max) {
                $secs = (int) ($row['remain'] ?? 0);
                $wait = max($wait, (int) ceil(max(60, $secs) / 60));
            }
        }
        return $wait;
    } catch (Throwable $e) {
        return 0;
    }
}

function login_throttle_fail(PDO $pdo, string $scope, string $identifier): void
{
    login_throttle_ensure($pdo);
    try {
        $pdo->prepare('INSERT INTO login_attempts (scope, identifier, ip, attempted_at) VALUES (?, ?, ?, NOW())')
            ->execute([$scope, login_throttle_ident($identifier), login_throttle_ip()]);
    } catch (Throwable $e) {
        // ignore
    }
}

function login_throttle_clear(PDO $pdo, string $scope, string $identifier): void
{
    login_throttle_ensure($pdo);
    try {
        $pdo->prepare('DELETE FROM login_attempts WHERE scope = ? AND identifier = ? AND ip = ?')
            ->execute([$scope, login_throttle_ident($identifier), login_throttle_ip()]);
    } catch (Throwable $e) {
        // ignore
    }
}

function login_throttle_message(int $minutes): string
{
    return 'Too many failed login attempts. Please try again after ' . $minutes . ' minute(s).';
}
