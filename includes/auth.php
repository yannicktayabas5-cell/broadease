<?php
require_once __DIR__ . '/../config/config.php';

if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.use_trans_sid', '0');
    $https = strtolower((string) ($_SERVER['HTTPS'] ?? ''));
    $isHttps = ($https !== '' && $https !== 'off' && $https !== '0')
        || (int) ($_SERVER['SERVER_PORT'] ?? 0) === 443;
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

require_once __DIR__ . '/security.php';
require_once __DIR__ . '/security_features.php';

function current_user(): ?array
{
    return $_SESSION['user'] ?? null;
}

function require_login(): void
{
    $user = current_user();
    if (!$user) {
        $_SESSION['flash'] = ['type' => 'danger', 'message' => 'Please log in first.'];
        header('Location: ' . rtrim(BASE_URL, '/') . '/login.php');
        exit;
    }

    $stmt = db()->prepare('SELECT role, totp_enabled, password_reset_required, session_version, email_verified_at FROM users WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => (int) $user['id']]);
    $account = $stmt->fetch();
    if (!$account || (int) $account['session_version'] !== (int) ($user['session_version'] ?? 0)) {
        logout_user();
        header('Location: ' . rtrim(BASE_URL, '/') . '/login.php');
        exit;
    }
    if (!in_array($account['role'], ['admin', 'owner'], true)) {
        logout_user();
        session_start();
        $_SESSION['flash'] = ['type' => 'danger', 'message' => 'This account role is no longer supported. Contact the administrator for help.'];
        header('Location: ' . rtrim(BASE_URL, '/') . '/login.php');
        exit;
    }
    if ($account['role'] === 'owner' && empty($account['email_verified_at'])) {
        logout_user();
        session_start();
        $_SESSION['flash'] = ['type' => 'warning', 'message' => 'Verify your email address before managing boarding houses.'];
        header('Location: ' . rtrim(BASE_URL, '/') . '/resend-verification.php');
        exit;
    }

    $_SESSION['user']['role'] = $account['role'];
    $_SESSION['user']['mfa_enabled'] = (int) $account['totp_enabled'] === 1;
    $_SESSION['user']['password_reset_required'] = (int) $account['password_reset_required'] === 1;
    $scriptPath = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? ''));
    $isMfaPage = substr($scriptPath, -strlen('/admin/mfa.php')) === '/admin/mfa.php';

    if ($account['role'] === 'admin' && (int) $account['totp_enabled'] !== 1 && !$isMfaPage) {
        header('Location: ' . rtrim(BASE_URL, '/') . '/admin/mfa.php');
        exit;
    }
    if ((int) $account['password_reset_required'] === 1
        && basename($scriptPath) !== 'account.php'
        && basename($scriptPath) !== 'mfa.php'
        && basename($scriptPath) !== 'logout.php') {
        header('Location: ' . rtrim(BASE_URL, '/') . '/account.php');
        exit;
    }
}

function require_role(string $role): void
{
    require_login();
    $user = current_user();
    if (($user['role'] ?? null) !== $role) {
        $_SESSION['flash'] = ['type' => 'danger', 'message' => 'You do not have access to this page.'];
        header('Location: ' . rtrim(BASE_URL, '/') . '/login.php');
        exit;
    }
}

function login_user(array $user): void
{
    session_regenerate_id(true);
    unset($_SESSION['csrf_token'], $_SESSION['pending_mfa_user_id'], $_SESSION['pending_mfa_expires_at'], $_SESSION['mfa_enrollment_secret'], $_SESSION['mfa_enrollment_created_at']);
    $_SESSION['user'] = [
        'id' => (int) $user['id'],
        'name' => $user['name'],
        'email' => $user['email'],
        'role' => $user['role'],
        'mfa_enabled' => (int) ($user['totp_enabled'] ?? 0) === 1,
        'password_reset_required' => (int) ($user['password_reset_required'] ?? 0) === 1,
        'session_version' => (int) ($user['session_version'] ?? 0),
    ];
}

function logout_user(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
    }
    session_destroy();
}
