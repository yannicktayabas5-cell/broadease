<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

$token = is_string($_GET['token'] ?? null) ? trim($_GET['token']) : '';
if (!preg_match('/^[a-f0-9]{64}$/i', $token)) {
    set_flash('danger', 'This verification link is invalid or has expired. Request a new one to continue.');
    redirect('resend-verification.php');
}

$tokenHash = hash('sha256', $token);
$emailStmt = db()->prepare('SELECT email FROM users WHERE role = "owner"
    AND email_verification_token_hash = :token_hash AND email_verification_expires_at >= :now
    AND email_verified_at IS NULL LIMIT 1');
$emailStmt->execute([':token_hash' => $tokenHash, ':now' => time()]);
$email = $emailStmt->fetchColumn();
if ($email === false) {
    set_flash('danger', 'This verification link is invalid or has expired. Request a new one to continue.');
    redirect('resend-verification.php');
}

$update = db()->prepare('UPDATE users SET email_verified_at = CURRENT_TIMESTAMP,
    email_verification_token_hash = NULL, email_verification_expires_at = NULL
    WHERE role = "owner" AND email_verification_token_hash = :token_hash
    AND email_verification_expires_at >= :now AND email_verified_at IS NULL');
$update->execute([':token_hash' => $tokenHash, ':now' => time()]);
if ($update->rowCount() !== 1) {
    set_flash('danger', 'This verification link is invalid or has expired. Request a new one to continue.');
    redirect('resend-verification.php');
}

clear_login_failures('registration:' . strtolower((string) $email));
clear_login_failures('verification-resend:' . strtolower((string) $email));
set_flash('success', 'Your email is verified. You can now sign in and publish your boarding-house listings.');
redirect('login.php');
