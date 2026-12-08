<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/csrf.php';
require_role('admin');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? '')) {
        set_flash('danger', 'Invalid request.');
        redirect('admin/settings.php');
    }

    $action = (string) ($_POST['action'] ?? '');
    if ($action === 'save_site') {
        $siteName = trim((string) ($_POST['site_name'] ?? ''));
        $campusName = trim((string) ($_POST['campus_name'] ?? ''));
        $latitude = trim((string) ($_POST['campus_latitude'] ?? ''));
        $longitude = trim((string) ($_POST['campus_longitude'] ?? ''));
        $heroEyebrow = trim((string) ($_POST['hero_eyebrow'] ?? ''));
        $heroTitle = trim((string) ($_POST['hero_title'] ?? ''));
        $heroDescription = trim((string) ($_POST['hero_description'] ?? ''));
        $publicEmail = strtolower(trim((string) ($_POST['public_email'] ?? '')));
        $publicPhone = trim((string) ($_POST['public_phone'] ?? ''));

        if ($siteName === '' || strlen($siteName) > 100 || $campusName === '' || strlen($campusName) > 150
            || $heroEyebrow === '' || strlen($heroEyebrow) > 120 || $heroTitle === '' || strlen($heroTitle) > 160
            || $heroDescription === '' || strlen($heroDescription) > 300 || strlen($publicPhone) > 30
            || ($publicEmail !== '' && !filter_var($publicEmail, FILTER_VALIDATE_EMAIL))) {
            set_flash('danger', 'Check the site text and contact details, then try again.');
            redirect('admin/settings.php');
        }
        if (!is_numeric($latitude) || (float) $latitude < -90 || (float) $latitude > 90
            || !is_numeric($longitude) || (float) $longitude < -180 || (float) $longitude > 180) {
            set_flash('danger', 'Enter valid latitude and longitude coordinates.');
            redirect('admin/settings.php');
        }

        $newImage = null;
        if (isset($_FILES['hero_image']) && $_FILES['hero_image']['error'] !== UPLOAD_ERR_NO_FILE) {
            try {
                ensure_upload_dirs();
                $newImage = handle_image_upload($_FILES['hero_image'], __DIR__ . '/../uploads/site');
            } catch (InvalidArgumentException | RuntimeException $exception) {
                set_flash('danger', $exception->getMessage());
                redirect('admin/settings.php');
            }
        }

        $settings = [
            'site_name' => $siteName,
            'campus_name' => $campusName,
            'campus_latitude' => (string) (float) $latitude,
            'campus_longitude' => (string) (float) $longitude,
            'hero_eyebrow' => $heroEyebrow,
            'hero_title' => $heroTitle,
            'hero_description' => $heroDescription,
            'public_email' => $publicEmail,
            'public_phone' => $publicPhone,
        ];
        if ($newImage !== null) {
            $settings['hero_image'] = $newImage;
        }

        $pdo = db();
        $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        $upsert = $driver === 'sqlite'
            ? 'INSERT INTO app_settings (setting_key, setting_value) VALUES (:key, :value)
                ON CONFLICT(setting_key) DO UPDATE SET setting_value = excluded.setting_value'
            : 'INSERT INTO app_settings (setting_key, setting_value) VALUES (:key, :value)
                ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)';
        $stmt = $pdo->prepare($upsert);
        $oldImage = site_setting('hero_image');
        try {
            $pdo->beginTransaction();
            foreach ($settings as $key => $value) {
                $stmt->execute([':key' => $key, ':value' => $value]);
            }
            $pdo->commit();
        } catch (PDOException $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if ($newImage !== null) {
                delete_file_if_exists(__DIR__ . '/../uploads/site/' . $newImage);
            }
            throw $exception;
        }
        if ($newImage !== null && $oldImage !== '') {
            delete_file_if_exists(__DIR__ . '/../uploads/site/' . basename($oldImage));
        }
        set_flash('success', 'Public site settings saved.');
        redirect('admin/settings.php');
    }

    if ($action === 'remove_hero') {
        $oldImage = site_setting('hero_image');
        $pdo = db();
        if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') {
            $pdo->prepare('DELETE FROM app_settings WHERE setting_key = :key')->execute([':key' => 'hero_image']);
        } else {
            $pdo->prepare('DELETE FROM app_settings WHERE setting_key = :key')->execute([':key' => 'hero_image']);
        }
        if ($oldImage !== '') {
            delete_file_if_exists(__DIR__ . '/../uploads/site/' . basename($oldImage));
        }
        set_flash('success', 'The home page is using its default background image.');
        redirect('admin/settings.php');
    }

    if ($action === 'change_password') {
        $user = current_user();
        $currentPassword = (string) ($_POST['current_password'] ?? '');
        $newPassword = (string) ($_POST['new_password'] ?? '');
        $confirmation = (string) ($_POST['password_confirmation'] ?? '');
        $passwordStmt = db()->prepare('SELECT password FROM users WHERE id = :id AND role = "admin" LIMIT 1');
        $passwordStmt->execute([':id' => (int) $user['id']]);
        $passwordHash = $passwordStmt->fetchColumn();
        if (!$passwordHash || !password_verify($currentPassword, (string) $passwordHash)) {
            set_flash('danger', 'Your current password is incorrect.');
            redirect('admin/settings.php#account');
        }
        if (strlen($newPassword) < 10 || $newPassword !== $confirmation) {
            set_flash('danger', 'Choose a password with at least 10 characters and enter it the same way twice.');
            redirect('admin/settings.php#account');
        }
        db()->prepare('UPDATE users SET password = :password, password_reset_required = 0, session_version = session_version + 1 WHERE id = :id AND role = "admin"')
            ->execute([':password' => password_hash($newPassword, PASSWORD_DEFAULT), ':id' => (int) $user['id']]);
        $_SESSION['user']['password_reset_required'] = false;
        $_SESSION['user']['session_version'] = (int) $_SESSION['user']['session_version'] + 1;
        session_regenerate_id(true);
        unset($_SESSION['csrf_token']);
        set_flash('success', 'Administrator password updated.');
        redirect('admin/settings.php#account');
    }

    set_flash('danger', 'Choose a valid settings action.');
    redirect('admin/settings.php');
}

$pageTitle = 'Site settings';
$heroImage = site_hero_image_url();
require_once __DIR__ . '/../includes/header.php';
?>

<main class="page-section">
    <div class="container">
        <header class="admin-page-heading">
            <div>
                <span class="section-kicker">Platform administrator</span>
                <h1>Site settings</h1>
                <p>Adapt the public site to your community. Your location is used for map pins and distance calculations.</p>
            </div>
        </header>

        <section class="card p-4 mb-4" aria-labelledby="public-site-heading">
            <h2 class="h4" id="public-site-heading">Public site and location</h2>
            <form method="post" action="settings.php" enctype="multipart/form-data">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="save_site">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label" for="site_name">Site name</label>
                        <input class="form-control" id="site_name" name="site_name" maxlength="100" value="<?= e(site_setting('site_name', APP_NAME)) ?>" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="campus_name">Campus or reference place</label>
                        <input class="form-control" id="campus_name" name="campus_name" maxlength="150" value="<?= e(campus_name()) ?>" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="campus_latitude">Reference latitude</label>
                        <input type="number" step="any" min="-90" max="90" class="form-control" id="campus_latitude" name="campus_latitude" value="<?= e((string) campus_latitude()) ?>" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="campus_longitude">Reference longitude</label>
                        <input type="number" step="any" min="-180" max="180" class="form-control" id="campus_longitude" name="campus_longitude" value="<?= e((string) campus_longitude()) ?>" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="hero_eyebrow">Home page short heading</label>
                        <input class="form-control" id="hero_eyebrow" name="hero_eyebrow" maxlength="120" value="<?= e(site_setting('hero_eyebrow', 'Rooms near ' . campus_name())) ?>" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="hero_title">Home page main heading</label>
                        <input class="form-control" id="hero_title" name="hero_title" maxlength="160" value="<?= e(site_setting('hero_title', 'Find a room near your place.')) ?>" required>
                    </div>
                    <div class="col-12">
                        <label class="form-label" for="hero_description">Home page description</label>
                        <textarea class="form-control" id="hero_description" name="hero_description" rows="2" maxlength="300" required><?= e(site_setting('hero_description', 'View nearby boarding houses, then browse room details and rates.')) ?></textarea>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="public_email">Public contact email</label>
                        <input type="email" class="form-control" id="public_email" name="public_email" maxlength="120" value="<?= e(site_setting('public_email')) ?>">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="public_phone">Public contact number</label>
                        <input class="form-control" id="public_phone" name="public_phone" maxlength="30" value="<?= e(site_setting('public_phone')) ?>">
                    </div>
                    <div class="col-12">
                        <label class="form-label" for="hero_image">Home page background image</label>
                        <input type="file" class="form-control" id="hero_image" name="hero_image" accept="image/jpeg,image/png,image/webp">
                        <div class="form-text">JPG, PNG, or WebP, up to <?= IMAGE_UPLOAD_MAX_MB ?> MB. Leave empty to keep the current image. The hosting server may have a lower limit.</div>
                        <?php if ($heroImage): ?>
                            <div class="mt-3">
                                <img src="<?= e($heroImage) ?>" alt="Current home page background" class="img-thumbnail" style="max-width: 22rem; max-height: 12rem; object-fit: cover;">
                                <button class="btn btn-outline-danger ms-2" type="submit" form="remove-hero-form">Remove image</button>
                            </div>
                        <?php endif; ?>
                    </div>
                    <div class="col-12 d-grid d-sm-flex justify-content-sm-end">
                        <button class="btn btn-primary" type="submit">Save public settings</button>
                    </div>
                </div>
            </form>
            <form id="remove-hero-form" method="post" action="settings.php" class="d-none">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="remove_hero">
            </form>
        </section>

        <section class="card p-4" id="account" aria-labelledby="account-heading">
            <h2 class="h4" id="account-heading">Administrator password</h2>
            <p class="text-muted">Confirm your current password before setting a new one.</p>
            <form method="post" action="settings.php">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="change_password">
                <div class="row g-3">
                    <div class="col-md-4">
                        <label class="form-label" for="current_password">Current password</label>
                        <input type="password" class="form-control" id="current_password" name="current_password" autocomplete="current-password" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="new_password">New password</label>
                        <input type="password" class="form-control" id="new_password" name="new_password" minlength="10" autocomplete="new-password" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="password_confirmation">Confirm new password</label>
                        <input type="password" class="form-control" id="password_confirmation" name="password_confirmation" minlength="10" autocomplete="new-password" required>
                    </div>
                    <div class="col-12 d-grid d-sm-flex justify-content-sm-end">
                        <button class="btn btn-outline-primary" type="submit">Update password</button>
                    </div>
                </div>
            </form>
        </section>
    </div>
</main>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
