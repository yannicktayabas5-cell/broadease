<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/csrf.php';

require_login();
$user = current_user();
if (($user['role'] ?? '') !== 'admin') {
    set_flash('danger', 'Administrator access is required.');
    redirect('login.php');
}

$keyReady = defined('MFA_ENCRYPTION_KEY') && preg_match('/^[a-f0-9]{64}$/i', MFA_ENCRYPTION_KEY);
$recoveryCodes = [];
$setupError = '';
$isEnabled = !empty($user['mfa_enabled']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? '')) {
        http_response_code(403);
        exit('Invalid request token.');
    }

    $action = (string) ($_POST['action'] ?? '');
    if ($action === 'enable' && !$isEnabled) {
        if (login_is_throttled((string) $user['email'])) {
            $setupError = 'Too many unsuccessful verification attempts. Wait 15 minutes before trying again.';
        } elseif (!$keyReady) {
            $setupError = 'Configure MFA_ENCRYPTION_KEY in config/config.php before enabling MFA.';
        } else {
            $secret = (string) ($_SESSION['mfa_enrollment_secret'] ?? '');
            $code = trim((string) ($_POST['code'] ?? ''));
            if ($secret === '' || time() - (int) ($_SESSION['mfa_enrollment_created_at'] ?? 0) > 600
                || !verify_totp_code($secret, $code)) {
                record_login_failure((string) $user['email']);
                $setupError = 'That code is not valid yet. Check the authenticator app time and try again.';
            } else {
                clear_login_failures((string) $user['email']);
                $pdo = db();
                $pdo->beginTransaction();
                try {
                    $pdo->prepare('UPDATE users SET totp_secret = :secret, totp_enabled = 1 WHERE id = :id AND role = "admin"')
                        ->execute([':secret' => encrypt_mfa_secret($secret), ':id' => (int) $user['id']]);
                    $recoveryCodes = create_mfa_recovery_codes((int) $user['id']);
                    $pdo->commit();
                } catch (Throwable $exception) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    throw $exception;
                }
                unset($_SESSION['mfa_enrollment_secret'], $_SESSION['mfa_enrollment_created_at']);
                $_SESSION['user']['mfa_enabled'] = true;
                session_regenerate_id(true);
                unset($_SESSION['csrf_token']);
                $isEnabled = true;
            }
        }
    } elseif ($action === 'rotate_recovery' && $isEnabled) {
        if (login_is_throttled((string) $user['email'])) {
            $setupError = 'Too many unsuccessful verification attempts. Wait 15 minutes before trying again.';
        } else {
            $stored = db()->prepare('SELECT totp_secret FROM users WHERE id = :id AND role = "admin" LIMIT 1');
            $stored->execute([':id' => (int) $user['id']]);
            $encryptedSecret = $stored->fetchColumn();
            $code = trim((string) ($_POST['code'] ?? ''));
            if (!$encryptedSecret || !verify_totp_code(decrypt_mfa_secret((string) $encryptedSecret), $code)) {
                record_login_failure((string) $user['email']);
                $setupError = 'Enter a current authenticator code to replace recovery codes.';
            } else {
                clear_login_failures((string) $user['email']);
                $pdo = db();
                $pdo->beginTransaction();
                try {
                    $recoveryCodes = create_mfa_recovery_codes((int) $user['id']);
                    $pdo->commit();
                } catch (Throwable $exception) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    throw $exception;
                }
            }
        }
    }
}

if (!$isEnabled && (empty($_SESSION['mfa_enrollment_secret'])
    || time() - (int) ($_SESSION['mfa_enrollment_created_at'] ?? 0) > 600)) {
    $_SESSION['mfa_enrollment_secret'] = base32_encode_secret(random_bytes(20));
    $_SESSION['mfa_enrollment_created_at'] = time();
}
$enrollmentSecret = (string) ($_SESSION['mfa_enrollment_secret'] ?? '');
$provisioningUri = $enrollmentSecret === '' ? '' : 'otpauth://totp/'
    . rawurlencode(APP_NAME . ':' . (string) $user['email'])
    . '?secret=' . $enrollmentSecret
    . '&issuer=' . rawurlencode(APP_NAME)
    . '&algorithm=SHA1&digits=6&period=30';

$pageTitle = 'Administrator MFA';
require_once __DIR__ . '/../includes/header.php';
?>
<main class="page-section">
    <div class="container">
        <section class="card p-4 mx-auto" style="max-width: 46rem;">
            <span class="section-kicker">Account security</span>
            <h1 class="h2">Administrator two-step verification</h1>
            <?php if ($setupError !== ''): ?>
                <div class="alert alert-danger" role="alert"><?= e($setupError) ?></div>
            <?php endif; ?>
            <?php if ($recoveryCodes): ?>
                <div class="alert alert-success" role="status">Two-step verification is enabled. Save these recovery codes now; each works once.</div>
                <div class="row g-2 mb-3">
                    <?php foreach ($recoveryCodes as $recoveryCode): ?>
                        <div class="col-6 col-md-4"><code class="d-block p-2 bg-light"><?= e($recoveryCode) ?></code></div>
                    <?php endforeach; ?>
                </div>
                <p class="mb-0">Store these codes somewhere private and separate from your password. They will not be shown again.</p>
            <?php elseif ($isEnabled): ?>
                <p class="text-success">Authenticator-app verification is enabled and required for every administrator sign-in.</p>
                <p>Lost your recovery codes? Verify with the authenticator app to generate a replacement set. Existing codes will stop working.</p>
                <form method="post" action="mfa.php" class="row g-3">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="rotate_recovery">
                    <div class="col-12">
                        <label class="form-label" for="code">Current authenticator code</label>
                        <input class="form-control" id="code" name="code" inputmode="numeric" autocomplete="one-time-code" required>
                    </div>
                    <div class="col-12"><button class="btn btn-outline-primary" type="submit">Replace recovery codes</button></div>
                </form>
            <?php elseif (!$keyReady): ?>
                <div class="alert alert-warning">Before enrolling, set <code>MFA_ENCRYPTION_KEY</code> in the private <code>config/config.php</code> file to 64 random hexadecimal characters. Keep a separate offline copy of this key; without it, authenticator secrets cannot be decrypted.</div>
            <?php else: ?>
                <p>Install any authenticator app and add this account using the secret below, or enter the provisioning URI if the app supports setup links.</p>
                <label class="form-label" for="totp-secret">Setup secret</label>
                <input class="form-control mb-3" id="totp-secret" value="<?= e($enrollmentSecret) ?>" readonly>
                <details class="mb-3">
                    <summary>Show setup URI</summary>
                    <code class="d-block text-break mt-2"><?= e($provisioningUri) ?></code>
                </details>
                <form method="post" action="mfa.php">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="enable">
                    <label class="form-label" for="code">6-digit authenticator code</label>
                    <input class="form-control mb-3" id="code" name="code" inputmode="numeric" autocomplete="one-time-code" required>
                    <button class="btn btn-primary" type="submit">Verify and enable MFA</button>
                </form>
            <?php endif; ?>
        </section>
    </div>
</main>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
