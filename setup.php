<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/csrf.php';

$adminCount = (int) db()->query('SELECT COUNT(*) FROM users WHERE role = "admin"')->fetchColumn();
if ($adminCount > 0) {
    redirect('login.php');
}

$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? '')) {
        $errors[] = 'Your request could not be verified. Reload the page and try again.';
    }

    $name = trim((string) ($_POST['name'] ?? ''));
    $email = strtolower(trim((string) ($_POST['email'] ?? '')));
    $password = (string) ($_POST['password'] ?? '');
    $passwordConfirmation = (string) ($_POST['password_confirmation'] ?? '');
    $siteName = trim((string) ($_POST['site_name'] ?? 'BoardEase'));
    $placeName = trim((string) ($_POST['campus_name'] ?? CAMPUS_NAME));
    $latitude = trim((string) ($_POST['campus_latitude'] ?? (string) CAMPUS_LAT));
    $longitude = trim((string) ($_POST['campus_longitude'] ?? (string) CAMPUS_LNG));

    if ($name === '' || strlen($name) > 100) {
        $errors[] = 'Enter your name (up to 100 characters).';
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 120) {
        $errors[] = 'Enter a valid email address.';
    }
    if (strlen($password) < 10) {
        $errors[] = 'Choose a password with at least 10 characters.';
    }
    if ($password !== $passwordConfirmation) {
        $errors[] = 'The password confirmation does not match.';
    }
    if ($siteName === '' || strlen($siteName) > 100 || $placeName === '' || strlen($placeName) > 150) {
        $errors[] = 'Enter a site name and location name within the listed limits.';
    }
    if (!is_numeric($latitude) || (float) $latitude < -90 || (float) $latitude > 90
        || !is_numeric($longitude) || (float) $longitude < -180 || (float) $longitude > 180) {
        $errors[] = 'Enter valid latitude and longitude coordinates.';
    }

    if (!$errors) {
        $pdo = db();
        $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        $pdo->beginTransaction();
        if ($driver === 'sqlite') {
            $pdo->exec("INSERT OR IGNORE INTO app_settings (setting_key, setting_value) VALUES ('bootstrap_lock', '1')");
        } else {
            $pdo->exec("INSERT IGNORE INTO app_settings (setting_key, setting_value) VALUES ('bootstrap_lock', '1')");
            $pdo->query("SELECT setting_value FROM app_settings WHERE setting_key = 'bootstrap_lock' FOR UPDATE")->fetchColumn();
        }

        $adminCheck = $pdo->prepare('SELECT COUNT(*) FROM users WHERE role = :role');
        $adminCheck->execute([':role' => 'admin']);
        if ((int) $adminCheck->fetchColumn() > 0) {
            $pdo->rollBack();
            set_flash('info', 'The first administrator has already been created. Please sign in.');
            redirect('login.php');
        }

        try {
            $userStmt = $pdo->prepare('INSERT INTO users (name, email, password, role, email_verified_at) VALUES (:name, :email, :password, :role, CURRENT_TIMESTAMP)');
            $userStmt->execute([
                ':name' => $name,
                ':email' => $email,
                ':password' => password_hash($password, PASSWORD_DEFAULT),
                ':role' => 'admin',
            ]);
            $upsert = $driver === 'sqlite'
                ? 'INSERT INTO app_settings (setting_key, setting_value) VALUES (:key, :value)
                    ON CONFLICT(setting_key) DO UPDATE SET setting_value = excluded.setting_value'
                : 'INSERT INTO app_settings (setting_key, setting_value) VALUES (:key, :value)
                    ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)';
            $settingStmt = $pdo->prepare($upsert);
            foreach ([
                'site_name' => $siteName,
                'campus_name' => $placeName,
                'campus_latitude' => (string) (float) $latitude,
                'campus_longitude' => (string) (float) $longitude,
            ] as $key => $value) {
                $settingStmt->execute([':key' => $key, ':value' => $value]);
            }
            $pdo->commit();
            set_flash('success', 'Administrator account created. You can now sign in.');
            redirect('login.php');
        } catch (PDOException $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if ($exception->getCode() === '23000' || (string) $exception->getCode() === '19') {
                $errors[] = 'That email address is already in use.';
            } else {
                throw $exception;
            }
        }
    }
}

$pageTitle = 'First-time setup';
require_once __DIR__ . '/includes/header.php';
?>

<main class="page-section auth-page setup-page">
    <div class="container">
        <section class="auth-layout setup-layout">
            <div class="auth-story setup-story">
                <span class="auth-mark"><i class="bi bi-house-heart-fill" aria-hidden="true"></i> <?= e(site_setting('site_name', APP_NAME)) ?></span>
                <div class="setup-story-copy">
                    <p class="section-kicker">First-time setup</p>
                    <h1>Set up your platform.</h1>
                    <p>Create the first administrator account and choose the place your listings are measured from. This setup closes once an administrator exists.</p>
                </div>
            </div>
            <div class="auth-form-panel setup-form-panel">
                <h2>Create administrator</h2>
                <p class="text-muted mb-4">Use a strong password and keep it private.</p>
                <?php if ($errors): ?>
                    <div class="alert alert-danger" role="alert">
                        <ul class="mb-0"><?php foreach ($errors as $error): ?><li><?= e($error) ?></li><?php endforeach; ?></ul>
                    </div>
                <?php endif; ?>
                <form method="post" action="setup.php">
                    <?= csrf_field() ?>
                    <label class="form-label" for="name">Administrator name</label>
                    <input class="form-control mb-3" id="name" name="name" maxlength="100" value="<?= e((string) ($_POST['name'] ?? '')) ?>" required>
                    <label class="form-label" for="email">Email address</label>
                    <input type="email" class="form-control mb-3" id="email" name="email" maxlength="120" autocomplete="username" value="<?= e((string) ($_POST['email'] ?? '')) ?>" required>
                    <label class="form-label" for="password">Password</label>
                    <input type="password" class="form-control mb-3" id="password" name="password" minlength="10" autocomplete="new-password" required>
                    <label class="form-label" for="password_confirmation">Confirm password</label>
                    <input type="password" class="form-control mb-4" id="password_confirmation" name="password_confirmation" minlength="10" autocomplete="new-password" required>
                    <hr>
                    <h3 class="h5">Public site and location</h3>
                    <label class="form-label" for="site_name">Site name</label>
                    <input class="form-control mb-3" id="site_name" name="site_name" maxlength="100" value="<?= e((string) ($_POST['site_name'] ?? APP_NAME)) ?>" required>
                    <label class="form-label" for="campus_name">Campus or reference place</label>
                    <input class="form-control mb-3" id="campus_name" name="campus_name" maxlength="150" value="<?= e((string) ($_POST['campus_name'] ?? CAMPUS_NAME)) ?>" required>
                    <div class="row g-3 mb-4">
                        <div class="col-sm-6">
                            <label class="form-label" for="campus_latitude">Latitude</label>
                            <input type="number" step="any" min="-90" max="90" class="form-control" id="campus_latitude" name="campus_latitude" value="<?= e((string) ($_POST['campus_latitude'] ?? CAMPUS_LAT)) ?>" required>
                        </div>
                        <div class="col-sm-6">
                            <label class="form-label" for="campus_longitude">Longitude</label>
                            <input type="number" step="any" min="-180" max="180" class="form-control" id="campus_longitude" name="campus_longitude" value="<?= e((string) ($_POST['campus_longitude'] ?? CAMPUS_LNG)) ?>" required>
                        </div>
                    </div>
                    <button class="btn btn-primary w-100" type="submit">Create administrator</button>
                </form>
            </div>
        </section>
    </div>
</main>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
