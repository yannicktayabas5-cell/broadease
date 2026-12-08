<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/csrf.php';
require_once __DIR__ . '/includes/functions.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? '')) {
        set_flash('danger', 'Invalid login request.');
        redirect('login.php');
    }

    if (($_POST['action'] ?? '') === 'mfa_challenge') {
        $pendingUserId = (int) ($_SESSION['pending_mfa_user_id'] ?? 0);
        $code = trim((string) ($_POST['code'] ?? ''));
        if ($pendingUserId <= 0 || (int) ($_SESSION['pending_mfa_expires_at'] ?? 0) < time()) {
            unset($_SESSION['pending_mfa_user_id'], $_SESSION['pending_mfa_expires_at']);
            set_flash('danger', 'Your sign-in session expired. Please sign in again.');
            redirect('login.php');
        }
        $userStmt = db()->prepare('SELECT * FROM users WHERE id = :id AND role = "admin" AND totp_enabled = 1 LIMIT 1');
        $userStmt->execute([':id' => $pendingUserId]);
        $user = $userStmt->fetch();
        $validCode = false;
        if ($user && login_is_throttled((string) $user['email'])) {
            set_flash('danger', 'Too many unsuccessful attempts. Wait 15 minutes before trying again.');
            redirect('login.php?step=mfa');
        }
        if ($user && $code !== '') {
            $validCode = verify_totp_code(decrypt_mfa_secret((string) $user['totp_secret']), $code)
                || consume_mfa_recovery_code($pendingUserId, $code);
        }
        if ($user && $validCode) {
            clear_login_failures((string) $user['email']);
            unset($_SESSION['pending_mfa_user_id']);
            login_user($user);
            redirect('admin/dashboard.php');
        }
        if ($user) {
            record_login_failure((string) $user['email']);
        }
        set_flash('danger', 'The verification code was not accepted.');
        redirect('login.php?step=mfa');
    }

    $email = strtolower(trim((string) ($_POST['email'] ?? '')));
    $password = (string) ($_POST['password'] ?? '');
    $throttled = login_is_throttled($email);
    $stmt = db()->prepare('SELECT * FROM users WHERE email = :email LIMIT 1');
    $stmt->execute([':email' => $email]);
    $user = $stmt->fetch();

    if (!$throttled && $user && in_array($user['role'], ['admin', 'owner'], true) && password_verify($password, $user['password'])) {
        if ($user['role'] === 'owner' && empty($user['email_verified_at'])) {
            set_flash('warning', 'Verify your email address before signing in to manage listings.');
            redirect('resend-verification.php');
        }
        if ($user['role'] === 'admin' && (int) $user['totp_enabled'] === 1) {
            session_regenerate_id(true);
            $_SESSION['pending_mfa_user_id'] = (int) $user['id'];
            $_SESSION['pending_mfa_expires_at'] = time() + 300;
            unset($_SESSION['csrf_token']);
            redirect('login.php?step=mfa');
        }
        clear_login_failures($email);
        login_user($user);
        set_flash('success', 'Welcome back!');
        redirect('admin/dashboard.php');
    }

    if (!$throttled) {
        record_login_failure($email);
    }
    set_flash('danger', $throttled
        ? 'Too many unsuccessful attempts. Wait 15 minutes before trying again.'
        : 'Invalid email or password.');
    redirect('login.php');
}

$mfaChallenge = isset($_SESSION['pending_mfa_user_id'])
    && (int) ($_SESSION['pending_mfa_expires_at'] ?? 0) >= time()
    && (string) ($_GET['step'] ?? '') === 'mfa';
$pageTitle = 'Login';
require_once __DIR__ . '/includes/header.php';
?>

<main class="page-section auth-page">
    <div class="container">
        <section class="auth-layout">
            <div class="auth-story">
                <span class="auth-mark"><i class="bi bi-house-heart-fill" aria-hidden="true"></i> <?= e(site_setting('site_name', APP_NAME)) ?></span>
                <p class="section-kicker">A place to feel at home</p>
                <h1>Welcome back.</h1>
                <p>Sign in to manage your boarding house listings.</p>
                <span class="auth-location"><i class="bi bi-geo-alt" aria-hidden="true"></i> <?= e(campus_name()) ?> community</span>
            </div>
            <div class="auth-form-panel">
                <span class="section-kicker">Your account</span>
                <h2><?= $mfaChallenge ? 'Verify your sign-in' : 'Sign in to BoardEase' ?></h2>
                <p class="text-muted mb-4"><?= $mfaChallenge ? 'Enter a current code from your authenticator app or one unused recovery code.' : 'Enter the email and password linked to your account.' ?></p>
                <form method="post" action="login.php">
                    <?= csrf_field() ?>
                    <?php if ($mfaChallenge): ?>
                        <input type="hidden" name="action" value="mfa_challenge">
                        <div class="mb-4">
                            <label class="form-label" for="code">Authenticator or recovery code</label>
                            <input class="form-control" id="code" name="code" inputmode="numeric" autocomplete="one-time-code" required autofocus>
                        </div>
                        <button type="submit" class="btn btn-primary w-100">Verify and continue</button>
                    <?php else: ?>
                        <div class="mb-3">
                            <label class="form-label" for="email">Email address</label>
                            <input type="email" class="form-control" id="email" name="email" autocomplete="username" required>
                        </div>
                        <div class="mb-4">
                            <label class="form-label" for="password">Password</label>
                            <input type="password" class="form-control" id="password" name="password" autocomplete="current-password" required>
                        </div>
                        <button type="submit" class="btn btn-primary w-100"><span>Sign in</span><i class="bi bi-arrow-right ms-2" aria-hidden="true"></i></button>
                    <?php endif; ?>
                </form>
                <nav class="auth-links" aria-label="Account help">
                    <?php if ((int) db()->query('SELECT COUNT(*) FROM users WHERE role = "admin"')->fetchColumn() === 0): ?>
                        <a class="auth-back-link auth-setup-link" href="<?= rtrim(BASE_URL, '/') ?>/setup.php">Set up the first administrator</a>
                    <?php endif; ?>
                    <?php if (!$mfaChallenge): ?>
                        <a class="auth-back-link auth-forgot-link" href="<?= rtrim(BASE_URL, '/') ?>/forgot-password.php">Forgot your password?</a>
                        <div class="auth-secondary-links">
                            <a class="btn btn-primary auth-register-link" href="<?= rtrim(BASE_URL, '/') ?>/register.php">Register as a boarding house owner</a>
                            <a class="auth-back-link auth-verification-link" href="<?= rtrim(BASE_URL, '/') ?>/resend-verification.php">Need a new verification email?</a>
                        </div>
                    <?php endif; ?>
                    <a class="auth-back-link auth-return-link" href="<?= rtrim(BASE_URL, '/') ?>/listing.php"><i class="bi bi-arrow-left" aria-hidden="true"></i> Back to room listings</a>
                </nav>
            </div>
        </section>
    </div>
</main>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
