<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/csrf.php';
require_login();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? '')) {
        set_flash('danger', 'Invalid request.');
        redirect('account.php');
    }

    $user = current_user();
    $currentPassword = (string) ($_POST['current_password'] ?? '');
    $newPassword = (string) ($_POST['new_password'] ?? '');
    $confirmation = (string) ($_POST['password_confirmation'] ?? '');
    $passwordStmt = db()->prepare('SELECT password FROM users WHERE id = :id LIMIT 1');
    $passwordStmt->execute([':id' => (int) $user['id']]);
    $passwordHash = $passwordStmt->fetchColumn();
    if (!$passwordHash || !password_verify($currentPassword, (string) $passwordHash)) {
        set_flash('danger', 'Your current password is incorrect.');
        redirect('account.php');
    }
    if (strlen($newPassword) < 10 || $newPassword !== $confirmation) {
        set_flash('danger', 'Choose a password with at least 10 characters and enter it the same way twice.');
        redirect('account.php');
    }

    db()->prepare('UPDATE users SET password = :password, password_reset_required = 0, session_version = session_version + 1 WHERE id = :id')
        ->execute([':password' => password_hash($newPassword, PASSWORD_DEFAULT), ':id' => (int) $user['id']]);
    $_SESSION['user']['password_reset_required'] = false;
    $_SESSION['user']['session_version'] = (int) $_SESSION['user']['session_version'] + 1;
    session_regenerate_id(true);
    unset($_SESSION['csrf_token']);
    set_flash('success', 'Your password has been updated.');
    redirect('account.php');
}

$pageTitle = 'Account security';
require_once __DIR__ . '/includes/header.php';
?>

<main class="page-section">
    <div class="container">
        <section class="card p-4 mx-auto" style="max-width: 48rem;">
            <span class="section-kicker">Account security</span>
            <h1 class="h2">Change your password</h1>
            <p class="text-muted">Use a password with at least 10 characters. Your current password is required to save a new one.</p>
            <form method="post" action="account.php">
                <?= csrf_field() ?>
                <div class="row g-3">
                    <div class="col-12">
                        <label class="form-label" for="current_password">Current password</label>
                        <input type="password" class="form-control" id="current_password" name="current_password" autocomplete="current-password" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="new_password">New password</label>
                        <input type="password" class="form-control" id="new_password" name="new_password" minlength="10" autocomplete="new-password" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="password_confirmation">Confirm new password</label>
                        <input type="password" class="form-control" id="password_confirmation" name="password_confirmation" minlength="10" autocomplete="new-password" required>
                    </div>
                    <div class="col-12 d-grid d-sm-flex justify-content-sm-end">
                        <button class="btn btn-primary" type="submit">Update password</button>
                    </div>
                </div>
            </form>
        </section>
    </div>
</main>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
