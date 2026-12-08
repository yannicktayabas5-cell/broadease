<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/csrf.php';
require_role('admin');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? '')) {
        set_flash('danger', 'Invalid request.');
        redirect('admin/owners/index.php');
    }

    $action = (string) ($_POST['action'] ?? '');
    if ($action === 'assign_house') {
        $houseId = (int) ($_POST['house_id'] ?? 0);
        $ownerId = (int) ($_POST['owner_user_id'] ?? 0);
        $ownerCheck = db()->prepare('SELECT COUNT(*) FROM users WHERE id = :id AND role = "owner" AND email_verified_at IS NOT NULL');
        $ownerCheck->execute([':id' => $ownerId]);
        if ($houseId <= 0 || (int) $ownerCheck->fetchColumn() !== 1) {
            set_flash('danger', 'Choose an existing boarding house and a verified owner account.');
            redirect('admin/owners/index.php');
        }

        $assign = db()->prepare('UPDATE boarding_houses SET owner_user_id = :owner_id WHERE id = :house_id AND owner_user_id IS NULL');
        $assign->execute([':owner_id' => $ownerId, ':house_id' => $houseId]);
        if ($assign->rowCount() === 1) {
            set_flash('success', 'Existing boarding house assigned to its owner. Only that owner can now manage it.');
        } else {
            set_flash('danger', 'That boarding house is no longer unowned and was not changed.');
        }
        redirect('admin/owners/index.php');
    }

    $id = (int) ($_POST['id'] ?? 0);
    if ($action === 'create') {
        set_flash('danger', 'Owner accounts must be created by the owner through self-registration.');
        redirect('register.php');
    }

    if ($action === 'update') {
        $name = trim((string) ($_POST['name'] ?? ''));
        $email = strtolower(trim((string) ($_POST['email'] ?? '')));
        $password = (string) ($_POST['password'] ?? '');
        $passwordConfirmation = (string) ($_POST['password_confirmation'] ?? '');
        $existingOwner = db()->prepare('SELECT email FROM users WHERE id = :id AND role = "owner" LIMIT 1');
        $existingOwner->execute([':id' => $id]);
        $existingEmail = $existingOwner->fetchColumn();
        if ($existingEmail === false) {
            set_flash('danger', 'Owner account not found.');
            redirect('admin/owners/index.php');
        }
        if ($name === '' || strlen($name) > 100 || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 120
            || ($password !== '' && (strlen($password) < 10 || $password !== $passwordConfirmation))
            || ($password === '' && $passwordConfirmation !== '')) {
            set_flash('danger', 'Enter a name and valid email. If resetting the password, provide matching passwords of at least 10 characters.');
            redirect('admin/owners/index.php');
        }

        $emailChanged = strtolower((string) $existingEmail) !== $email;
        if ($emailChanged && !smtp_mail_is_configured()) {
            set_flash('danger', 'Configure email delivery before changing an owner email address.');
            redirect('admin/owners/index.php');
        }
        $verificationToken = $emailChanged ? bin2hex(random_bytes(32)) : null;
        $pdo = db();
        try {
            $sql = 'UPDATE users SET name = :name, email = :email';
            $params = [':name' => $name, ':email' => $email, ':id' => $id];
            if ($emailChanged) {
                $sql .= ', email_verified_at = NULL, email_verification_token_hash = :token_hash,
                    email_verification_expires_at = :expires_at';
                $params[':token_hash'] = hash('sha256', (string) $verificationToken);
                $params[':expires_at'] = time() + 86400;
            }
            if ($password !== '') {
                $sql .= ', password = :password, password_reset_required = 1';
                $params[':password'] = password_hash($password, PASSWORD_DEFAULT);
            }
            if ($emailChanged || $password !== '') {
                $sql .= ', session_version = session_version + 1';
            }
            $sql .= ' WHERE id = :id AND role = "owner"';
            $pdo->beginTransaction();
            $pdo->prepare($sql)->execute($params);
            if ($emailChanged || $password !== '') {
                $pdo->prepare('DELETE FROM password_reset_tokens WHERE user_id = :id')->execute([':id' => $id]);
            }
            $pdo->commit();
        } catch (PDOException $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if ($exception->getCode() === '23000' || (string) $exception->getCode() === '19') {
                set_flash('danger', 'That email address is already used by another account.');
                redirect('admin/owners/index.php');
            }
            throw $exception;
        }
        if ($emailChanged && !send_owner_verification_email($email, (string) $verificationToken)) {
            set_flash('danger', 'Owner details were saved, but the verification message could not be sent. The owner must use the resend verification page.'
                . ($password !== '' ? ' The temporary password was set and must be changed at next sign-in; existing sessions were revoked.' : ''));
        } elseif ($emailChanged) {
            set_flash('success', 'Owner email updated. The owner must verify the new address before signing in.'
                . ($password !== '' ? ' The temporary password must be changed at next sign-in; existing sessions were revoked.' : ''));
        } elseif ($password !== '') {
            set_flash('success', 'Owner details updated. The temporary password must be changed at next sign-in; existing sessions were revoked.');
        } else {
            set_flash('success', 'Owner account updated.');
        }
        redirect('admin/owners/index.php');
    }

    if ($action === 'delete') {
        $houseCheck = db()->prepare('SELECT COUNT(*) FROM boarding_houses WHERE owner_user_id = :id');
        $houseCheck->execute([':id' => $id]);
        if ((int) $houseCheck->fetchColumn() > 0) {
            set_flash('danger', 'This owner still has boarding houses. The owner must remove their property records before the account can be deleted.');
            redirect('admin/owners/index.php');
        }

        $stmt = db()->prepare('DELETE FROM users WHERE id = :id AND role = "owner"');
        $stmt->execute([':id' => $id]);
        if ($stmt->rowCount() > 0) {
            set_flash('success', 'Owner account removed.');
        } else {
            set_flash('danger', 'Owner account not found.');
        }
        redirect('admin/owners/index.php');
    }

    set_flash('danger', 'Choose a valid owner account action.');
    redirect('admin/owners/index.php');
}

$pageTitle = 'Owner accounts';
$owners = db()->query('SELECT u.id, u.name, u.email, u.email_verified_at, u.created_at, COUNT(bh.id) AS house_count
    FROM users u LEFT JOIN boarding_houses bh ON bh.owner_user_id = u.id
    WHERE u.role = "owner" GROUP BY u.id, u.name, u.email, u.email_verified_at, u.created_at ORDER BY u.name')->fetchAll();
$verifiedOwners = array_values(array_filter($owners, static function (array $owner): bool {
    return !empty($owner['email_verified_at']);
}));
$unownedHouses = db()->query('SELECT bh.id, bh.name, bh.address, c.name AS category_name
    FROM boarding_houses bh LEFT JOIN categories c ON c.id = bh.category_id
    WHERE bh.owner_user_id IS NULL ORDER BY bh.name')->fetchAll();
require_once __DIR__ . '/../../includes/header.php';
?>

<main class="page-section">
    <div class="container">
        <header class="admin-page-heading">
            <div>
                <span class="section-kicker">Access management</span>
                <h1>Owner accounts</h1>
                <p>Owners register and verify their own accounts. Admins can update existing accounts and manage site settings.</p>
            </div>
        </header>

        <section class="card p-4 mb-4" aria-labelledby="owner-registration-heading">
            <h2 class="h4" id="owner-registration-heading">Owners register themselves</h2>
            <p class="text-muted mb-3">Owners can register directly and verify their email before managing or publishing listings.</p>
            <a class="btn btn-outline-primary align-self-start" href="<?= rtrim(BASE_URL, '/') ?>/register.php" target="_blank" rel="noopener noreferrer">Open owner registration</a>
        </section>

        <section class="card p-0 overflow-hidden" aria-label="Owner account list">
            <div class="table-responsive">
                <table class="table table-hover mb-0 align-middle responsive-data-table">
                    <thead><tr><th>Name</th><th>Email</th><th>Email status</th><th>Owned houses</th><th class="text-end">Actions</th></tr></thead>
                    <tbody>
                        <?php if (!$owners): ?>
                            <tr><td colspan="5" class="admin-table-empty">No owner accounts yet.</td></tr>
                        <?php else: ?>
                            <?php foreach ($owners as $owner): ?>
                                <tr>
                                    <td data-label="Name"><?= e($owner['name']) ?></td>
                                    <td data-label="Email"><?= e($owner['email']) ?></td>
                                    <td data-label="Email status"><span class="badge text-bg-<?= $owner['email_verified_at'] ? 'success' : 'warning' ?>"><?= $owner['email_verified_at'] ? 'Verified' : 'Pending verification' ?></span></td>
                                    <td data-label="Owned houses"><?= (int) $owner['house_count'] ?></td>
                                    <td class="text-end" data-label="Actions">
                                        <div class="table-actions">
                                            <button
                                                type="button"
                                                class="btn btn-sm btn-outline-primary"
                                                data-bs-toggle="modal"
                                                data-bs-target="#editOwnerModal"
                                                data-owner-id="<?= (int) $owner['id'] ?>"
                                                data-owner-name="<?= e($owner['name']) ?>"
                                                data-owner-email="<?= e($owner['email']) ?>"
                                            ><i class="bi bi-pencil me-1" aria-hidden="true"></i>Edit account</button>
                                            <form method="post" action="index.php" class="d-inline">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="action" value="delete">
                                                <input type="hidden" name="id" value="<?= (int) $owner['id'] ?>">
                                                <button class="btn btn-sm btn-outline-danger" type="submit" onclick="return confirm('Remove this owner account? Owners with boarding houses cannot be removed.')">Remove account</button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>

        <div class="modal fade" id="editOwnerModal" tabindex="-1" aria-labelledby="editOwnerModalTitle" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content owner-edit-modal">
                    <div class="modal-header">
                        <div>
                            <span class="section-kicker">Owner account</span>
                            <h2 class="modal-title" id="editOwnerModalTitle">Edit account</h2>
                        </div>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <form method="post" action="index.php">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="update">
                        <input type="hidden" name="id" id="edit-owner-id">
                        <div class="modal-body">
                            <p class="owner-edit-modal-help">Changing the email address requires the owner to verify the new address. Password resets sign out existing sessions and require a change at the next sign-in.</p>
                            <div class="mb-3">
                                <label class="form-label" for="edit-owner-name">Owner name</label>
                                <input class="form-control" id="edit-owner-name" name="name" maxlength="100" required>
                            </div>
                            <div class="mb-3">
                                <label class="form-label" for="edit-owner-email">Login email</label>
                                <input type="email" class="form-control" id="edit-owner-email" name="email" maxlength="120" required>
                            </div>
                            <div class="owner-password-reset-fields">
                                <div class="owner-password-reset-heading">
                                    <h3>Reset password <span>Optional</span></h3>
                                    <p>Leave both fields blank to keep the current password.</p>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label" for="edit-owner-password">Temporary password</label>
                                    <input type="password" class="form-control" id="edit-owner-password" name="password" minlength="10" autocomplete="new-password">
                                </div>
                                <div>
                                    <label class="form-label" for="edit-owner-password-confirmation">Confirm temporary password</label>
                                    <input type="password" class="form-control" id="edit-owner-password-confirmation" name="password_confirmation" minlength="10" autocomplete="new-password">
                                </div>
                            </div>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                            <button class="btn btn-primary" type="submit"><i class="bi bi-check2 me-1" aria-hidden="true"></i>Save owner account</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <section class="card p-0 overflow-hidden mt-4" aria-label="Existing unowned houses">
            <div class="card-body">
                <h2 class="h4 mb-1">Existing unowned houses</h2>
                <p class="text-muted mb-0">Use this only to hand off older listings. Admins cannot create, edit, or delete houses. New houses should be created by their verified owners.</p>
            </div>
            <?php if (!$unownedHouses): ?>
                <p class="admin-table-empty mb-0">There are no unowned houses to assign.</p>
            <?php elseif (!$verifiedOwners): ?>
                <p class="admin-table-empty mb-0">A verified owner account is required before assigning an existing house.</p>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-hover mb-0 align-middle responsive-data-table">
                        <thead><tr><th>House</th><th>Category</th><th>Address</th><th>Assign owner</th></tr></thead>
                        <tbody>
                            <?php foreach ($unownedHouses as $house): ?>
                                <tr>
                                    <td data-label="House"><?= e($house['name']) ?></td>
                                    <td data-label="Category"><?= e($house['category_name'] ?: 'General') ?></td>
                                    <td data-label="Address"><?= e($house['address']) ?></td>
                                    <td data-label="Assign owner">
                                        <form method="post" action="index.php" class="d-flex flex-column flex-sm-row gap-2">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="assign_house">
                                            <input type="hidden" name="house_id" value="<?= (int) $house['id'] ?>">
                                            <label class="visually-hidden" for="owner-for-house-<?= (int) $house['id'] ?>">Owner for <?= e($house['name']) ?></label>
                                            <select class="form-select form-select-sm" id="owner-for-house-<?= (int) $house['id'] ?>" name="owner_user_id" required>
                                                <option value="">Choose owner</option>
                                                <?php foreach ($verifiedOwners as $owner): ?>
                                                    <option value="<?= (int) $owner['id'] ?>"><?= e($owner['name'] . ' (' . $owner['email'] . ')') ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                            <button class="btn btn-sm btn-outline-primary text-nowrap" type="submit">Assign</button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>
    </div>
</main>

<script>
    const editOwnerModal = document.getElementById('editOwnerModal');
    if (editOwnerModal) {
        editOwnerModal.addEventListener('show.bs.modal', event => {
            const trigger = event.relatedTarget;
            if (!(trigger instanceof HTMLElement)) {
                return;
            }

            document.getElementById('edit-owner-id').value = trigger.dataset.ownerId || '';
            document.getElementById('edit-owner-name').value = trigger.dataset.ownerName || '';
            document.getElementById('edit-owner-email').value = trigger.dataset.ownerEmail || '';
            document.getElementById('edit-owner-password').value = '';
            document.getElementById('edit-owner-password-confirmation').value = '';
        });

        editOwnerModal.querySelector('form').addEventListener('submit', event => {
            const password = document.getElementById('edit-owner-password').value;
            if (password !== '' && !confirm('Reset this owner’s password and sign out their existing sessions? They will need to change the temporary password at next sign-in.')) {
                event.preventDefault();
            }
        });
    }
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
