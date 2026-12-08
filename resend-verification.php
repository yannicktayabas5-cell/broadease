<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/csrf.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? '')) {
        set_flash('danger', 'Invalid request. Reload the page and try again.');
        redirect('resend-verification.php');
    }

    $email = strtolower(trim((string) ($_POST['email'] ?? '')));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 120) {
        set_flash('info', 'If an unverified owner account exists for this address, a verification link will be sent.');
        redirect('resend-verification.php');
    }

    $rateLimitKey = 'verification-resend:' . $email;
    if (login_is_throttled($rateLimitKey)) {
        set_flash('warning', 'Too many requests. Wait 15 minutes before requesting another verification email.');
        redirect('resend-verification.php');
    }
    record_login_failure($rateLimitKey);

    if (!smtp_mail_is_configured()) {
        set_flash('danger', 'The verification email could not be sent. Please contact the site administrator.');
        redirect('resend-verification.php');
    }

    $stmt = db()->prepare('SELECT id FROM users WHERE email = :email AND role = "owner" AND email_verified_at IS NULL LIMIT 1');
    $stmt->execute([':email' => $email]);
    $ownerId = (int) $stmt->fetchColumn();
    if ($ownerId > 0) {
        $token = bin2hex(random_bytes(32));
        db()->prepare('UPDATE users SET email_verification_token_hash = :token_hash,
            email_verification_expires_at = :expires_at WHERE id = :id AND email_verified_at IS NULL')
            ->execute([
                ':token_hash' => hash('sha256', $token),
                ':expires_at' => time() + 86400,
                ':id' => $ownerId,
            ]);
        if (!send_owner_verification_email($email, $token)) {
            set_flash('danger', 'The verification email could not be sent. Please contact the site administrator.');
            redirect('resend-verification.php');
        }
    }

    set_flash('info', 'If an unverified owner account exists for this address, a verification link has been sent.');
    redirect('login.php');
}

$pageTitle = 'Resend verification email';
require_once __DIR__ . '/includes/header.php';
?>

<main class="page-section auth-page">
    <div class="container">
        <section class="auth-layout">
            <div class="auth-story">
                <span class="auth-mark"><i class="bi bi-house-heart-fill" aria-hidden="true"></i> <?= e(site_setting('site_name', APP_NAME)) ?></span>
                <p class="section-kicker">Email verification</p>
                <h1>One quick step to get started.</h1>
                <p>Verify your email address to activate owner access and manage your boarding-house listings.</p>
                <span class="auth-location"><i class="bi bi-geo-alt" aria-hidden="true"></i> <?= e(campus_name()) ?> community</span>
            </div>
            <div class="auth-form-panel">
                <span class="section-kicker">Account activation</span>
                <h2>Resend your link</h2>
                <p class="text-muted mb-4">Enter the email address used when registering. If an unverified account matches, we will send a fresh link.</p>
                <?php if (!smtp_mail_is_configured()): ?>
                    <div class="alert alert-warning" role="status">Email verification is unavailable until Gmail SMTP credentials, the sender address, and the site base URL are configured.</div>
                <?php endif; ?>
                <form method="post" action="resend-verification.php">
                    <?= csrf_field() ?>
                    <div class="mb-4">
                        <label class="form-label" for="email">Email address</label>
                        <input type="email" class="form-control" id="email" name="email" maxlength="120" autocomplete="email" required>
                    </div>
                    <button type="submit" class="btn btn-primary w-100">Send verification email</button>
                </form>
                <a class="auth-back-link" href="<?= rtrim(BASE_URL, '/') ?>/login.php">Back to sign in</a>
            </div>
        </section>
    </div>
</main>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
