<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/csrf.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? '')) {
        set_flash('danger', 'Invalid request. Reload the page and try again.');
        redirect('forgot-password.php');
    }

    $email = strtolower(trim((string) ($_POST['email'] ?? '')));
    $emailForLimit = substr($email, 0, 120);
    $rateLimitKey = 'password-reset:' . $emailForLimit;

    if (!login_is_throttled($rateLimitKey)) {
        record_login_failure($rateLimitKey);

        if (filter_var($email, FILTER_VALIDATE_EMAIL) && strlen($email) <= 120 && smtp_mail_is_configured()) {
            $ownerStmt = db()->prepare('SELECT id FROM users
                WHERE email = :email AND role = "owner" AND email_verified_at IS NOT NULL LIMIT 1');
            $ownerStmt->execute([':email' => $email]);
            $ownerId = (int) $ownerStmt->fetchColumn();

            if ($ownerId > 0) {
                $token = bin2hex(random_bytes(32));
                $tokenHash = hash('sha256', $token);
                $pdo = db();
                $pdo->beginTransaction();
                $lockClause = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite' ? '' : ' FOR UPDATE';
                $ownerLock = $pdo->prepare('SELECT id FROM users
                    WHERE id = :id AND role = "owner" AND email_verified_at IS NOT NULL LIMIT 1' . $lockClause);
                $ownerLock->execute([':id' => $ownerId]);
                if ($ownerLock->fetchColumn() !== false) {
                    $now = time();
                    $pdo->prepare('DELETE FROM password_reset_tokens WHERE expires_at < :now OR user_id = :user_id')
                        ->execute([':now' => $now, ':user_id' => $ownerId]);
                    $pdo->prepare('INSERT INTO password_reset_tokens (user_id, token_hash, expires_at, created_at)
                        VALUES (:user_id, :token_hash, :expires_at, :created_at)')
                        ->execute([
                            ':user_id' => $ownerId,
                            ':token_hash' => $tokenHash,
                            ':expires_at' => $now + 3600,
                            ':created_at' => $now,
                        ]);
                    $pdo->commit();

                    if (!send_owner_password_reset_email($email, $token)) {
                        $pdo->prepare('DELETE FROM password_reset_tokens WHERE token_hash = :token_hash')
                            ->execute([':token_hash' => $tokenHash]);
                    }
                } else {
                    $pdo->rollBack();
                }
            }
        } elseif (!smtp_mail_is_configured()) {
            error_log('BoardEase password reset request received while SMTP is not configured.');
        }
    }

    set_flash('info', 'If a verified owner account matches that email, password reset instructions will be sent.');
    redirect('forgot-password.php');
}

$pageTitle = 'Forgot password';
require_once __DIR__ . '/includes/header.php';
?>

<main class="page-section auth-page">
    <div class="container">
        <section class="auth-layout">
            <div class="auth-story">
                <span class="auth-mark"><i class="bi bi-house-heart-fill" aria-hidden="true"></i> <?= e(site_setting('site_name', APP_NAME)) ?></span>
                <p class="section-kicker">Account recovery</p>
                <h1>Let’s get you back in.</h1>
                <p>Request a secure password reset link for your owner account.</p>
                <span class="auth-location"><i class="bi bi-geo-alt" aria-hidden="true"></i> <?= e(campus_name()) ?> community</span>
            </div>
            <div class="auth-form-panel">
                <span class="section-kicker">Forgot your password?</span>
                <h2>Reset your password</h2>
                <p class="text-muted mb-4">Enter the email address linked to your verified owner account. If it matches, we’ll send a reset link that expires in one hour.</p>
                <?php if (!smtp_mail_is_configured()): ?>
                    <div class="alert alert-warning" role="status">Password reset email is not configured. Please contact the site administrator.</div>
                <?php endif; ?>
                <form method="post" action="forgot-password.php">
                    <?= csrf_field() ?>
                    <div class="mb-4">
                        <label class="form-label" for="email">Email address</label>
                        <input type="email" class="form-control" id="email" name="email" maxlength="120" autocomplete="email" required>
                    </div>
                    <button type="submit" class="btn btn-primary w-100">Send reset link</button>
                </form>
                <a class="auth-back-link" href="<?= rtrim(BASE_URL, '/') ?>/login.php">Back to sign in</a>
            </div>
        </section>
    </div>
</main>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
