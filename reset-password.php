<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/csrf.php';

header('Cache-Control: no-store, private');
header('Referrer-Policy: no-referrer');

$token = is_string($_POST['token'] ?? null)
    ? trim($_POST['token'])
    : (is_string($_GET['token'] ?? null) ? trim($_GET['token']) : '');
$tokenIsValid = preg_match('/^[a-f0-9]{64}$/i', $token) === 1;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? '')) {
        set_flash('danger', 'Invalid request. Reload the reset link and try again.');
        redirect('forgot-password.php');
    }

    $password = (string) ($_POST['password'] ?? '');
    $confirmation = (string) ($_POST['password_confirmation'] ?? '');
    if (strlen($password) < 10 || strlen($password) > 72 || $password !== $confirmation) {
        set_flash('danger', 'Enter matching passwords between 10 and 72 characters.');
        redirect('reset-password.php?token=' . rawurlencode($token));
    }

    if ($tokenIsValid) {
        $pdo = db();
        $pdo->beginTransaction();
        $lockClause = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite' ? '' : ' FOR UPDATE';
        $tokenStmt = $pdo->prepare('SELECT prt.user_id FROM password_reset_tokens prt
            INNER JOIN users owner ON owner.id = prt.user_id
            WHERE prt.token_hash = :token_hash AND prt.expires_at >= :now
            AND owner.role = "owner" AND owner.email_verified_at IS NOT NULL LIMIT 1' . $lockClause);
        $tokenStmt->execute([':token_hash' => hash('sha256', $token), ':now' => time()]);
        $ownerId = (int) $tokenStmt->fetchColumn();

        if ($ownerId > 0) {
            $deleteToken = $pdo->prepare('DELETE FROM password_reset_tokens
                WHERE token_hash = :token_hash AND expires_at >= :now');
            $deleteToken->execute([':token_hash' => hash('sha256', $token), ':now' => time()]);

            if ($deleteToken->rowCount() === 1) {
                $updateOwner = $pdo->prepare('UPDATE users SET password = :password,
                    password_reset_required = 0, session_version = session_version + 1
                    WHERE id = :id AND role = "owner" AND email_verified_at IS NOT NULL');
                $updateOwner->execute([
                    ':password' => password_hash($password, PASSWORD_DEFAULT),
                    ':id' => $ownerId,
                ]);

                if ($updateOwner->rowCount() === 1) {
                    $pdo->prepare('DELETE FROM password_reset_tokens WHERE user_id = :user_id')
                        ->execute([':user_id' => $ownerId]);
                    $pdo->commit();
                    set_flash('success', 'Your password has been reset. You can now sign in with your new password.');
                    redirect('login.php');
                }
            }
        }

        $pdo->rollBack();
        $tokenIsValid = false;
    }
}

if ($tokenIsValid) {
    $tokenStmt = db()->prepare('SELECT prt.id FROM password_reset_tokens prt
        INNER JOIN users owner ON owner.id = prt.user_id
        WHERE prt.token_hash = :token_hash AND prt.expires_at >= :now
        AND owner.role = "owner" AND owner.email_verified_at IS NOT NULL LIMIT 1');
    $tokenStmt->execute([':token_hash' => hash('sha256', $token), ':now' => time()]);
    $tokenIsValid = $tokenStmt->fetchColumn() !== false;
}

$pageTitle = 'Reset password';
require_once __DIR__ . '/includes/header.php';
?>

<main class="page-section auth-page">
    <div class="container">
        <section class="auth-layout">
            <div class="auth-story">
                <span class="auth-mark"><i class="bi bi-house-heart-fill" aria-hidden="true"></i> <?= e(site_setting('site_name', APP_NAME)) ?></span>
                <p class="section-kicker">Account recovery</p>
                <h1>Choose a new password.</h1>
                <p>Set a new password to securely return to your owner workspace.</p>
                <span class="auth-location"><i class="bi bi-geo-alt" aria-hidden="true"></i> <?= e(campus_name()) ?> community</span>
            </div>
            <div class="auth-form-panel">
                <span class="section-kicker">Password reset</span>
                <?php if ($tokenIsValid): ?>
                    <h2>Create a new password</h2>
                    <p class="text-muted mb-4">Choose a password between 10 and 72 characters. This reset link can only be used once.</p>
                    <form method="post" action="reset-password.php">
                        <?= csrf_field() ?>
                        <input type="hidden" name="token" value="<?= e($token) ?>">
                        <div class="mb-3">
                            <label class="form-label" for="password">New password</label>
                            <input type="password" class="form-control" id="password" name="password" minlength="10" maxlength="72" autocomplete="new-password" required>
                        </div>
                        <div class="mb-4">
                            <label class="form-label" for="password_confirmation">Confirm new password</label>
                            <input type="password" class="form-control" id="password_confirmation" name="password_confirmation" minlength="10" maxlength="72" autocomplete="new-password" required>
                        </div>
                        <button type="submit" class="btn btn-primary w-100">Save new password</button>
                    </form>
                <?php else: ?>
                    <h2>This reset link is invalid or expired</h2>
                    <p class="text-muted mb-4">Request a new password reset link to continue.</p>
                    <a class="btn btn-primary w-100" href="<?= rtrim(BASE_URL, '/') ?>/forgot-password.php">Request another reset link</a>
                <?php endif; ?>
                <a class="auth-back-link" href="<?= rtrim(BASE_URL, '/') ?>/login.php">Back to sign in</a>
            </div>
        </section>
    </div>
</main>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
