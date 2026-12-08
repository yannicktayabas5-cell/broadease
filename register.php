<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/csrf.php';

if (current_user()) {
    redirect('admin/dashboard.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? '')) {
        set_flash('danger', 'Invalid registration request. Reload the page and try again.');
        redirect('register.php');
    }

    $name = trim((string) ($_POST['name'] ?? ''));
    $email = strtolower(trim((string) ($_POST['email'] ?? '')));
    $password = (string) ($_POST['password'] ?? '');
    $passwordConfirmation = (string) ($_POST['password_confirmation'] ?? '');

    if ($name === '' || strlen($name) > 100 || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 120
        || strlen($password) < 10 || strlen($password) > 72 || $password !== $passwordConfirmation) {
        set_flash('danger', 'Enter your name, a valid email address, and a matching password between 10 and 72 characters.');
        redirect('register.php');
    }

    $rateLimitKey = 'registration:' . $email;
    if (login_is_throttled($rateLimitKey)) {
        set_flash('warning', 'Too many registration attempts. Wait 15 minutes before trying again.');
        redirect('register.php');
    }
    record_login_failure($rateLimitKey);

    if (!smtp_mail_is_configured()) {
        set_flash('danger', 'Email verification is not configured yet. Please contact the site administrator.');
        redirect('register.php');
    }

    $token = bin2hex(random_bytes(32));
    try {
        $stmt = db()->prepare('INSERT INTO users
            (name, email, password, role, email_verification_token_hash, email_verification_expires_at)
            VALUES (:name, :email, :password, "owner", :token_hash, :expires_at)');
        $stmt->execute([
            ':name' => $name,
            ':email' => $email,
            ':password' => password_hash($password, PASSWORD_DEFAULT),
            ':token_hash' => hash('sha256', $token),
            ':expires_at' => time() + 86400,
        ]);
    } catch (PDOException $exception) {
        if ($exception->getCode() === '23000' || (string) $exception->getCode() === '19') {
            set_flash('info', 'If an owner account can be created for this address, a verification email will be sent.');
            redirect('register.php');
        }
        throw $exception;
    }

    if (!send_owner_verification_email($email, $token)) {
        set_flash('danger', 'Your account was created, but the email service could not send the verification email. Please use the resend link or contact the site administrator.');
        redirect('resend-verification.php');
    }

    set_flash('success', 'Account created. Check your email and verify your address before signing in.');
    redirect('login.php');
}

$pageTitle = 'Owner registration';
require_once __DIR__ . '/includes/header.php';
?>

<main class="page-section auth-page">
    <div class="container">
        <section class="auth-layout">
            <div class="auth-story">
                <span class="auth-mark"><i class="bi bi-house-heart-fill" aria-hidden="true"></i> <?= e(site_setting('site_name', APP_NAME)) ?></span>
                <p class="section-kicker">For boarding house owners</p>
                <h1>Share your place with Cantilan.</h1>
                <p>Create an owner account, verify your email, then publish and manage your boarding-house listings.</p>
                <span class="auth-location"><i class="bi bi-geo-alt" aria-hidden="true"></i> <?= e(campus_name()) ?> community</span>
            </div>
            <div class="auth-form-panel">
                <span class="section-kicker">Owner access</span>
                <h2>Create your account</h2>
                <p class="text-muted mb-4">Use an email address you can open. Verification links expire after 24 hours.</p>
                <?php if (!smtp_mail_is_configured()): ?>
                    <div class="alert alert-warning" role="status">Email verification is unavailable until Gmail SMTP credentials, the sender address, and the site base URL are configured.</div>
                <?php endif; ?>
                <form method="post" action="register.php">
                    <?= csrf_field() ?>
                    <div class="mb-3">
                        <label class="form-label" for="name">Owner name</label>
                        <input class="form-control" id="name" name="name" maxlength="100" autocomplete="name" value="<?= e((string) ($_POST['name'] ?? '')) ?>" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="email">Email address</label>
                        <input type="email" class="form-control" id="email" name="email" maxlength="120" autocomplete="email" value="<?= e((string) ($_POST['email'] ?? '')) ?>" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="password">Password</label>
                        <input type="password" class="form-control" id="password" name="password" minlength="10" maxlength="72" autocomplete="new-password" required>
                        <div class="form-text">Use 10 to 72 characters.</div>
                    </div>
                    <div class="mb-4">
                        <label class="form-label" for="password_confirmation">Confirm password</label>
                        <input type="password" class="form-control" id="password_confirmation" name="password_confirmation" minlength="10" maxlength="72" autocomplete="new-password" required>
                    </div>
                    <button type="submit" class="btn btn-primary w-100">Create owner account</button>
                </form>
                <a class="auth-back-link" href="<?= rtrim(BASE_URL, '/') ?>/login.php">Already registered? Sign in</a>
                <a class="auth-back-link" href="<?= rtrim(BASE_URL, '/') ?>/listing.php"><i class="bi bi-arrow-left" aria-hidden="true"></i> Back to room listings</a>
            </div>
        </section>
    </div>
</main>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
