<?php
require_once __DIR__ . '/../config/db.php';

function login_attempt_hash(string $email): string
{
    $ipAddress = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
    return hash('sha256', strtolower(trim($email)) . "\0" . $ipAddress);
}

function login_is_throttled(string $email): bool
{
    $stmt = db()->prepare('SELECT locked_until FROM login_attempts WHERE identifier_hash = :hash LIMIT 1');
    $stmt->execute([':hash' => login_attempt_hash($email)]);
    $lockedUntil = $stmt->fetchColumn();
    return $lockedUntil !== false && $lockedUntil !== null && (int) $lockedUntil > time();
}

function record_login_failure(string $email): void
{
    $pdo = db();
    $identifierHash = login_attempt_hash($email);
    $now = time();
    $isSqlite = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite';

    if ($isSqlite) {
        $pdo->exec('BEGIN IMMEDIATE');
    } else {
        $pdo->beginTransaction();
    }

    try {
        $pdo->prepare('DELETE FROM login_attempts WHERE updated_at < :cutoff')
            ->execute([':cutoff' => $now - 86400]);
        $sql = 'SELECT attempts, window_started_at, locked_until FROM login_attempts WHERE identifier_hash = :hash'
            . ($isSqlite ? '' : ' FOR UPDATE');
        $stmt = $pdo->prepare($sql);
        $stmt->execute([':hash' => $identifierHash]);
        $attempt = $stmt->fetch();
        if (!$attempt) {
            $pdo->prepare('INSERT INTO login_attempts (identifier_hash, attempts, window_started_at, locked_until, updated_at)
                VALUES (:hash, 1, :now, NULL, :updated)')
                ->execute([':hash' => $identifierHash, ':now' => $now, ':updated' => $now]);
        } else {
            $expired = $now - (int) $attempt['window_started_at'] >= 900
                || ($attempt['locked_until'] !== null && (int) $attempt['locked_until'] <= $now);
            $attempts = $expired ? 1 : (int) $attempt['attempts'] + 1;
            $windowStartedAt = $expired ? $now : (int) $attempt['window_started_at'];
            $lockedUntil = $attempts >= 5 ? $now + 900 : null;
            $pdo->prepare('UPDATE login_attempts SET attempts = :attempts, window_started_at = :started,
                locked_until = :locked, updated_at = :updated WHERE identifier_hash = :hash')
                ->execute([
                    ':attempts' => $attempts,
                    ':started' => $windowStartedAt,
                    ':locked' => $lockedUntil,
                    ':updated' => $now,
                    ':hash' => $identifierHash,
                ]);
        }
        if ($isSqlite) {
            $pdo->exec('COMMIT');
        } else {
            $pdo->commit();
        }
    } catch (Throwable $exception) {
        if ($isSqlite) {
            $pdo->exec('ROLLBACK');
        } elseif ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $exception;
    }
}

function clear_login_failures(string $email): void
{
    db()->prepare('DELETE FROM login_attempts WHERE identifier_hash = :hash')
        ->execute([':hash' => login_attempt_hash($email)]);
}

function mfa_encryption_key(): string
{
    if (!defined('MFA_ENCRYPTION_KEY') || !preg_match('/^[a-f0-9]{64}$/i', MFA_ENCRYPTION_KEY)) {
        throw new RuntimeException('Set MFA_ENCRYPTION_KEY to 64 random hexadecimal characters in config/config.php before enabling administrator MFA.');
    }
    if (!function_exists('openssl_encrypt')) {
        throw new RuntimeException('The PHP OpenSSL extension is required for administrator MFA.');
    }
    return hex2bin(MFA_ENCRYPTION_KEY);
}

function encrypt_mfa_secret(string $secret): string
{
    $key = mfa_encryption_key();
    $iv = random_bytes(12);
    $tag = '';
    $ciphertext = openssl_encrypt($secret, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag);
    if ($ciphertext === false) {
        throw new RuntimeException('Could not protect the authenticator secret.');
    }
    return base64_encode($iv . $tag . $ciphertext);
}

function decrypt_mfa_secret(string $encrypted): string
{
    $payload = base64_decode($encrypted, true);
    if ($payload === false || strlen($payload) < 29) {
        throw new RuntimeException('The saved authenticator secret is invalid.');
    }
    $secret = openssl_decrypt(substr($payload, 28), 'aes-256-gcm', mfa_encryption_key(), OPENSSL_RAW_DATA, substr($payload, 0, 12), substr($payload, 12, 16));
    if ($secret === false) {
        throw new RuntimeException('Could not decrypt the authenticator secret. Check MFA_ENCRYPTION_KEY in config/config.php.');
    }
    return $secret;
}

function base32_encode_secret(string $value): string
{
    $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $bits = '';
    foreach (str_split($value) as $character) {
        $bits .= str_pad(decbin(ord($character)), 8, '0', STR_PAD_LEFT);
    }
    $encoded = '';
    foreach (str_split($bits, 5) as $chunk) {
        if (strlen($chunk) === 5) {
            $encoded .= $alphabet[bindec($chunk)];
        }
    }
    return $encoded;
}

function base32_decode_secret(string $value): string
{
    $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $bits = '';
    foreach (str_split(strtoupper(rtrim($value, '='))) as $character) {
        $position = strpos($alphabet, $character);
        if ($position === false) {
            throw new RuntimeException('The authenticator secret is invalid.');
        }
        $bits .= str_pad(decbin($position), 5, '0', STR_PAD_LEFT);
    }
    $decoded = '';
    foreach (str_split($bits, 8) as $chunk) {
        if (strlen($chunk) === 8) {
            $decoded .= chr(bindec($chunk));
        }
    }
    return $decoded;
}

function verify_totp_code(string $secret, string $code): bool
{
    if (!preg_match('/^\d{6}$/', $code)) {
        return false;
    }
    $key = base32_decode_secret($secret);
    $counter = (int) floor(time() / 30);
    for ($offset = -1; $offset <= 1; $offset++) {
        $counterBytes = pack('N2', 0, $counter + $offset);
        $hash = hash_hmac('sha1', $counterBytes, $key, true);
        $position = ord($hash[19]) & 0x0f;
        $number = ((ord($hash[$position]) & 0x7f) << 24)
            | ((ord($hash[$position + 1]) & 0xff) << 16)
            | ((ord($hash[$position + 2]) & 0xff) << 8)
            | (ord($hash[$position + 3]) & 0xff);
        if (hash_equals(str_pad((string) ($number % 1000000), 6, '0', STR_PAD_LEFT), $code)) {
            return true;
        }
    }
    return false;
}

function create_mfa_recovery_codes(int $userId): array
{
    $pdo = db();
    $pdo->prepare('DELETE FROM mfa_recovery_codes WHERE user_id = :user_id')->execute([':user_id' => $userId]);
    $insert = $pdo->prepare('INSERT INTO mfa_recovery_codes (user_id, code_hash) VALUES (:user_id, :code_hash)');
    $codes = [];
    for ($index = 0; $index < 10; $index++) {
        $code = strtoupper(bin2hex(random_bytes(6)));
        $insert->execute([':user_id' => $userId, ':code_hash' => password_hash($code, PASSWORD_DEFAULT)]);
        $codes[] = $code;
    }
    return $codes;
}

function consume_mfa_recovery_code(int $userId, string $code): bool
{
    $pdo = db();
    $stmt = $pdo->prepare('SELECT id, code_hash FROM mfa_recovery_codes WHERE user_id = :user_id AND used_at IS NULL');
    $stmt->execute([':user_id' => $userId]);
    foreach ($stmt->fetchAll() as $row) {
        if (password_verify(strtoupper(trim($code)), $row['code_hash'])) {
            $update = $pdo->prepare('UPDATE mfa_recovery_codes SET used_at = :used_at WHERE id = :id AND used_at IS NULL');
            $update->execute([':used_at' => time(), ':id' => (int) $row['id']]);
            return $update->rowCount() === 1;
        }
    }
    return false;
}
