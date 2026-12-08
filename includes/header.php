<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/csrf.php';

$currentUser = current_user();
$flash = get_flash();
$currentPage = basename($_SERVER['SCRIPT_NAME'] ?? '');
$scriptPath = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
$isAdminArea = $currentUser
    && in_array($currentUser['role'], ['admin', 'owner'], true)
    && (strpos($scriptPath, '/admin/') !== false || $currentPage === 'account.php');
$isPublicHome = $currentPage === 'index.php' && strpos($scriptPath, '/admin/') === false;
$isPublicPage = !$isAdminArea;
$siteName = site_setting('site_name', APP_NAME);
$baseUrlPath = parse_url(BASE_URL, PHP_URL_PATH);
$basePath = is_string($baseUrlPath) ? rtrim($baseUrlPath, '/') : '';
$ownerUnreadCount = 0;
if ($currentUser && $currentUser['role'] === 'owner') {
    $unreadStmt = db()->prepare('SELECT COALESCE(SUM(cc.owner_unread_count), 0)
        FROM chat_conversations cc
        JOIN boarding_houses bh ON bh.id = cc.house_id AND bh.owner_user_id = cc.owner_user_id
        WHERE cc.owner_user_id = :owner_id');
    $unreadStmt->execute([':owner_id' => (int) $currentUser['id']]);
    $ownerUnreadCount = (int) $unreadStmt->fetchColumn();
}
$adminLinks = [];
if ($currentUser && $currentUser['role'] === 'admin') {
    $adminLinks = [
        ['Dashboard', 'Platform administration', '/admin/dashboard.php', 'bi-grid-1x2'],
        ['Categories', 'Shared guest-policy options', '/admin/categories/index.php', 'bi-tags'],
        ['Owner accounts', 'Manage existing owner accounts', '/admin/owners/index.php', 'bi-person-badge'],
        ['Site settings', 'Location, home page, and account', '/admin/settings.php', 'bi-sliders'],
    ];
} else {
    $adminLinks = [
        ['Dashboard', 'Overview and next steps', '/admin/dashboard.php', 'bi-grid-1x2'],
        ['Boarding houses', 'Properties and locations', '/admin/houses/index.php', 'bi-buildings'],
        ['Rooms', 'Rates, photos, and availability', '/admin/rooms/index.php', 'bi-door-open'],
        ['Messages', 'Live guest conversations', '/admin/messages.php', 'bi-chat-dots'],
    ];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($siteName) ?> | <?= isset($pageTitle) ? e($pageTitle) : 'Find a Room' ?></title>
    <meta name="description" content="<?= e($siteName) ?> helps renters find rooms and boarding houses near <?= e(campus_name()) ?>.">
    <link rel="preconnect" href="https://cdn.jsdelivr.net" crossorigin>
    <link rel="dns-prefetch" href="//cdn.jsdelivr.net">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Crimson+Pro:wght@700&family=Inter:wght@300;400;500;600;700&family=Playfair+Display:ital,wght@0,400;0,700;1,700;1,900&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="<?= rtrim(BASE_URL, '/') ?>/assets/css/style.css?v=<?= filemtime(__DIR__ . '/../assets/css/style.css') ?>">
    <link rel="stylesheet" href="<?= rtrim(BASE_URL, '/') ?>/assets/css/homepage.css?v=<?= filemtime(__DIR__ . '/../assets/css/homepage.css') ?>">
    <?php if ($currentPage === 'houses.php'): ?>
        <link rel="stylesheet" href="<?= rtrim(BASE_URL, '/') ?>/assets/css/house-discovery.css?v=<?= filemtime(__DIR__ . '/../assets/css/house-discovery.css') ?>">
    <?php endif; ?>
    <?php if (in_array($currentPage, ['house.php', 'room.php'], true)): ?>
        <link rel="stylesheet" href="<?= rtrim(BASE_URL, '/') ?>/assets/css/house-profile.css?v=<?= filemtime(__DIR__ . '/../assets/css/house-profile.css') ?>">
    <?php endif; ?>
    <?php if (!empty($hasGuestChat)): ?>
        <link rel="stylesheet" href="<?= rtrim(BASE_URL, '/') ?>/assets/css/guest-chat.css?v=<?= filemtime(__DIR__ . '/../assets/css/guest-chat.css') ?>">
    <?php endif; ?>
    <?php if ($currentPage === 'messages.php'): ?>
        <link rel="stylesheet" href="<?= rtrim(BASE_URL, '/') ?>/assets/css/guest-chat.css?v=<?= filemtime(__DIR__ . '/../assets/css/guest-chat.css') ?>">
    <?php endif; ?>
    <?php if ($isPublicPage): ?>
        <link rel="stylesheet" href="<?= rtrim(BASE_URL, '/') ?>/assets/css/public-transitions.css?v=<?= filemtime(__DIR__ . '/../assets/css/public-transitions.css') ?>">
        <script src="<?= rtrim(BASE_URL, '/') ?>/assets/js/public-navigation.js?v=<?= filemtime(__DIR__ . '/../assets/js/public-navigation.js') ?>" defer></script>
    <?php endif; ?>
</head>
<body id="pageTop" class="<?= $isAdminArea ? 'admin-app' : 'public-site' . ($isPublicHome ? ' homepage-shell' : '') ?>">
    <nav class="navbar navbar-expand-lg<?= $isPublicPage ? ' navbar-public-floating' : ' sticky-top' ?>" aria-label="Main navigation">
        <div class="container">
            <a class="navbar-brand fw-bold" href="<?= e($basePath) ?>/index.php">
                <i class="bi bi-house-heart-fill me-2" aria-hidden="true"></i><?= e($siteName) ?>
            </a>
            <?php if ($isAdminArea): ?>
                <button class="btn workspace-sidebar-toggle d-lg-none" type="button" data-bs-toggle="offcanvas" data-bs-target="#workspaceSidebar" aria-controls="workspaceSidebar" aria-label="Open workspace navigation">
                    <i class="bi bi-list" aria-hidden="true"></i><span>Workspace</span>
                </button>
            <?php else: ?>
                <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#mainNav" aria-controls="mainNav" aria-expanded="false" aria-label="Toggle navigation">
                    <span class="navbar-toggler-icon"></span>
                </button>
            <?php endif; ?>
            <div class="collapse navbar-collapse" id="mainNav">
                <ul class="navbar-nav ms-auto align-items-lg-center gap-lg-2">
                    <?php if ($isAdminArea): ?>
                        <li class="nav-item"><a class="nav-link" href="<?= e($basePath) ?>/index.php"><i class="bi bi-box-arrow-up-right me-1" aria-hidden="true"></i>View public site</a></li>
                    <?php else: ?>
                        <li class="nav-item"><a class="nav-link<?= $isPublicHome ? ' active' : '' ?>" href="<?= e($basePath) ?>/index.php"<?= $isPublicHome ? ' aria-current="page"' : '' ?>>Home</a></li>
                        <li class="nav-item"><a class="nav-link<?= $currentPage === 'houses.php' || $currentPage === 'house.php' ? ' active' : '' ?>" href="<?= e($basePath) ?>/houses.php"<?= $currentPage === 'houses.php' || $currentPage === 'house.php' ? ' aria-current="page"' : '' ?>>Find a House</a></li>
                        <li class="nav-item"><a class="nav-link nav-room-link<?= $currentPage === 'listing.php' || $currentPage === 'room.php' ? ' active' : '' ?>" href="<?= e($basePath) ?>/listing.php"<?= $currentPage === 'listing.php' || $currentPage === 'room.php' ? ' aria-current="page"' : '' ?>>Find a Room</a></li>
                        <li class="nav-item"><a class="nav-link<?= $currentPage === 'map.php' ? ' active' : '' ?>" href="<?= e($basePath) ?>/map.php"<?= $currentPage === 'map.php' ? ' aria-current="page"' : '' ?>>Map</a></li>
                    <?php endif; ?>
                    <?php if ($currentUser && in_array($currentUser['role'], ['admin', 'owner'], true) && !$isAdminArea): ?>
                        <li class="nav-item"><a class="nav-link<?= $currentPage === 'dashboard.php' ? ' active' : '' ?>" href="<?= e($basePath) ?>/admin/dashboard.php"<?= $currentPage === 'dashboard.php' ? ' aria-current="page"' : '' ?>>Dashboard</a></li>
                    <?php endif; ?>
                    <?php if (!$currentUser): ?>
                        <li class="nav-item">
                            <button type="button" class="nav-link border-0 bg-transparent<?= $currentPage === 'login.php' ? ' active' : '' ?>" data-bs-toggle="modal" data-bs-target="#accountModal" data-account-view="login"<?= $currentPage === 'login.php' ? ' aria-current="page"' : '' ?>>Login</button>
                        </li>
                    <?php endif; ?>
                </ul>
            </div>
        </div>
    </nav>

    <?php if (!$currentUser): ?>
        <div class="modal fade account-modal" id="accountModal" tabindex="-1" aria-labelledby="accountModalTitle" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
                <div class="modal-content account-modal-content">
                    <button type="button" class="btn-close account-modal-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    <div class="account-modal-layout">
                        <div class="account-modal-panel">
                            <div class="account-modal-switch" role="tablist" aria-label="Account options">
                                <button type="button" class="account-modal-switch-button active" id="accountLoginTab" role="tab" aria-selected="true" aria-controls="accountLoginPanel" data-account-view="login">Sign in</button>
                                <button type="button" class="account-modal-switch-button" id="accountRegisterTab" role="tab" aria-selected="false" aria-controls="accountRegisterPanel" data-account-view="register">Create account</button>
                            </div>

                            <div class="account-modal-view active" id="accountLoginPanel" role="tabpanel" aria-labelledby="accountLoginTab">
                                <span class="section-kicker">Your account</span>
                                <h1 id="accountModalTitle">Welcome back</h1>
                                <p class="account-modal-intro">Sign in to manage boarding house listings.</p>
                                <form method="post" action="<?= e(rtrim(BASE_URL, '/') . '/login.php') ?>">
                                    <?= csrf_field() ?>
                                    <div class="mb-3">
                                        <label class="form-label" for="accountLoginEmail">Email address</label>
                                        <input type="email" class="form-control" id="accountLoginEmail" name="email" autocomplete="username" required>
                                    </div>
                                    <div class="mb-4">
                                        <label class="form-label" for="accountLoginPassword">Password</label>
                                        <div class="password-input-wrap">
                                            <input type="password" class="form-control" id="accountLoginPassword" name="password" autocomplete="current-password" required>
                                            <button type="button" class="password-toggle" data-password-toggle="accountLoginPassword" aria-label="Show password" aria-pressed="false">
                                                <i class="bi bi-eye" aria-hidden="true"></i>
                                            </button>
                                        </div>
                                    </div>
                                    <button type="submit" class="btn btn-primary account-modal-submit">Sign in<i class="bi bi-arrow-right ms-2" aria-hidden="true"></i></button>
                                </form>
                                <div class="account-modal-links">
                                    <button type="button" data-account-view="forgot">Forgot password?</button>
                                    <button type="button" data-account-view="register">New owner? Create account</button>
                                </div>
                                <?php if ((int) db()->query('SELECT COUNT(*) FROM users WHERE role = "admin"')->fetchColumn() === 0): ?>
                                    <a class="account-modal-fallback" href="<?= e(rtrim(BASE_URL, '/') . '/setup.php') ?>">Set up the first administrator</a>
                                <?php endif; ?>
                            </div>

                            <div class="account-modal-view" id="accountRegisterPanel" role="tabpanel" aria-labelledby="accountRegisterTab" hidden>
                                <span class="section-kicker">Owner access</span>
                                <h1>Create your account</h1>
                                <p class="account-modal-intro">Register to publish and manage your listings.</p>
                                <form method="post" action="<?= e(rtrim(BASE_URL, '/') . '/register.php') ?>">
                                    <?= csrf_field() ?>
                                    <div class="mb-3">
                                        <label class="form-label" for="accountRegisterName">Owner name</label>
                                        <input class="form-control" id="accountRegisterName" name="name" maxlength="100" autocomplete="name" required>
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label" for="accountRegisterEmail">Email address</label>
                                        <input type="email" class="form-control" id="accountRegisterEmail" name="email" maxlength="120" autocomplete="email" required>
                                    </div>
                                    <div class="row g-3 mb-4">
                                        <div class="col-sm-6">
                                            <label class="form-label" for="accountRegisterPassword">Password</label>
                                            <div class="password-input-wrap">
                                                <input type="password" class="form-control" id="accountRegisterPassword" name="password" minlength="10" maxlength="72" autocomplete="new-password" required>
                                                <button type="button" class="password-toggle" data-password-toggle="accountRegisterPassword" aria-label="Show password" aria-pressed="false">
                                                    <i class="bi bi-eye" aria-hidden="true"></i>
                                                </button>
                                            </div>
                                        </div>
                                        <div class="col-sm-6">
                                            <label class="form-label" for="accountRegisterPasswordConfirmation">Confirm password</label>
                                            <div class="password-input-wrap">
                                                <input type="password" class="form-control" id="accountRegisterPasswordConfirmation" name="password_confirmation" minlength="10" maxlength="72" autocomplete="new-password" required>
                                                <button type="button" class="password-toggle" data-password-toggle="accountRegisterPasswordConfirmation" aria-label="Show password" aria-pressed="false">
                                                    <i class="bi bi-eye" aria-hidden="true"></i>
                                                </button>
                                            </div>
                                        </div>
                                    </div>
                                    <button type="submit" class="btn btn-primary account-modal-submit">Create owner account<i class="bi bi-arrow-right ms-2" aria-hidden="true"></i></button>
                                </form>
                                <div class="account-modal-links">
                                    <button type="button" data-account-view="login">Already registered? Sign in</button>
                                </div>
                            </div>

                            <div class="account-modal-view" id="accountForgotPanel" role="tabpanel" hidden>
                                <span class="section-kicker">Account recovery</span>
                                <h1>Reset your password</h1>
                                <p class="account-modal-intro">Enter the email linked to your verified owner account.</p>
                                <?php if (!smtp_mail_is_configured()): ?>
                                    <div class="alert alert-warning py-2 px-3" role="status">Password reset email is not configured.</div>
                                <?php endif; ?>
                                <form method="post" action="<?= e(rtrim(BASE_URL, '/') . '/forgot-password.php') ?>">
                                    <?= csrf_field() ?>
                                    <div class="mb-4">
                                        <label class="form-label" for="accountForgotEmail">Email address</label>
                                        <input type="email" class="form-control" id="accountForgotEmail" name="email" maxlength="120" autocomplete="email" required>
                                    </div>
                                    <button type="submit" class="btn btn-primary account-modal-submit">Send reset link<i class="bi bi-arrow-right ms-2" aria-hidden="true"></i></button>
                                </form>
                                <div class="account-modal-links">
                                    <button type="button" data-account-view="login">Back to sign in</button>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <?php if ($isAdminArea): ?>
        <aside class="workspace-sidebar offcanvas-lg offcanvas-start" id="workspaceSidebar" tabindex="-1" aria-labelledby="workspaceSidebarTitle">
            <div class="workspace-sidebar-header">
                <div>
                    <span class="workspace-sidebar-eyebrow">BoardEase</span>
                    <h2 id="workspaceSidebarTitle"><?= is_admin() ? 'Admin workspace' : 'Owner workspace' ?></h2>
                </div>
                <button type="button" class="btn-close d-lg-none" data-bs-dismiss="offcanvas" aria-label="Close workspace navigation"></button>
            </div>
            <nav class="workspace-sidebar-nav" aria-label="<?= is_admin() ? 'Admin workspace pages' : 'Owner workspace pages' ?>">
                <span class="workspace-sidebar-section-label">Workspace</span>
                <?php foreach ($adminLinks as [$label, $description, $path, $icon]): ?>
                    <?php
                    $isActive = in_array($path, ['/admin/dashboard.php', '/admin/settings.php', '/admin/mfa.php', '/admin/messages.php'], true)
                        ? $scriptPath === $path
                        : strpos($scriptPath, dirname($path) . '/') === 0;
                    ?>
                    <a class="workspace-sidebar-link<?= $isActive ? ' active' : '' ?>" href="<?= rtrim(BASE_URL, '/') . $path ?>"<?= $isActive ? ' aria-current="page"' : '' ?>>
                        <i class="bi <?= e($icon) ?>" aria-hidden="true"></i>
                        <span class="workspace-sidebar-copy">
                            <span class="workspace-sidebar-label">
                                <?= e($label) ?>
                                <?php if ($currentUser && $currentUser['role'] === 'owner' && $path === '/admin/messages.php'): ?>
                                    <span class="workspace-sidebar-unread" data-owner-unread-badge data-api-url="<?= e(rtrim(BASE_URL, '/') . '/api/chat.php') ?>" role="status" aria-live="polite" aria-label="<?= $ownerUnreadCount ?> unread messages"<?= $ownerUnreadCount > 0 ? '' : ' hidden' ?>><?= $ownerUnreadCount > 99 ? '99+' : $ownerUnreadCount ?></span>
                                <?php endif; ?>
                            </span>
                            <small><?= e($description) ?></small>
                        </span>
                    </a>
                <?php endforeach; ?>
                <span class="workspace-sidebar-section-label">Your account</span>
                <a class="workspace-sidebar-link<?= $currentPage === 'account.php' ? ' active' : '' ?>" href="<?= rtrim(BASE_URL, '/') ?>/account.php"<?= $currentPage === 'account.php' ? ' aria-current="page"' : '' ?>>
                    <i class="bi bi-shield-lock" aria-hidden="true"></i>
                    <span class="workspace-sidebar-copy"><span>Account security</span><small>Change your password</small></span>
                </a>
                <?php if (is_admin()): ?>
                    <a class="workspace-sidebar-link<?= $currentPage === 'mfa.php' ? ' active' : '' ?>" href="<?= rtrim(BASE_URL, '/') ?>/admin/mfa.php"<?= $currentPage === 'mfa.php' ? ' aria-current="page"' : '' ?>>
                        <i class="bi bi-shield-lock-fill" aria-hidden="true"></i>
                        <span class="workspace-sidebar-copy"><span>Authenticator MFA</span><small>Secure administrator sign-ins</small></span>
                    </a>
                <?php endif; ?>
            </nav>
            <div class="workspace-sidebar-footer">
                <a class="workspace-sidebar-link" href="<?= rtrim(BASE_URL, '/') ?>/index.php">
                    <i class="bi bi-box-arrow-up-right" aria-hidden="true"></i>
                    <span class="workspace-sidebar-copy"><span>View public site</span><small>Open the visitor experience</small></span>
                </a>
                <form method="post" action="<?= rtrim(BASE_URL, '/') ?>/logout.php" class="m-0">
                    <?= csrf_field() ?>
                    <button type="submit" class="workspace-sidebar-link workspace-sidebar-logout border-0 w-100 text-start">
                        <i class="bi bi-box-arrow-right" aria-hidden="true"></i>
                        <span class="workspace-sidebar-copy"><span>Logout</span><small>Sign out safely</small></span>
                    </button>
                </form>
            </div>
        </aside>
    <?php endif; ?>
    <?php if ($currentUser && $currentUser['role'] === 'owner'): ?>
        <script src="<?= e(rtrim(BASE_URL, '/') . '/assets/js/owner-unread.js') ?>?v=<?= filemtime(__DIR__ . '/../assets/js/owner-unread.js') ?>" defer></script>
    <?php endif; ?>

    <?php if ($flash): ?>
        <div class="container mt-3<?= $isAdminArea ? ' workspace-flash' : '' ?>">
            <div class="alert alert-<?= e($flash['type']) ?> alert-dismissible fade show" role="status">
                <?= e($flash['message']) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        </div>
    <?php endif; ?>
