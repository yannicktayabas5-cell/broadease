<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/csrf.php';
require_owner();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if (!verify_csrf($_POST['csrf_token'] ?? '')) {
        set_flash('danger', 'Invalid request.');
        redirect('admin/inquiries/index.php');
    }

    $id = (int) ($_POST['id'] ?? 0);
    if ($_POST['action'] === 'answered') {
        $house = db()->prepare('SELECT bh.id FROM inquiries i JOIN rooms r ON r.id = i.room_id JOIN boarding_houses bh ON bh.id = r.boarding_house_id WHERE i.id = :id LIMIT 1');
        $house->execute([':id' => $id]);
        $houseId = $house->fetchColumn();
        if ($houseId === false) {
            set_flash('danger', 'Inquiry not found.');
            redirect('admin/inquiries/index.php');
        }
        require_house_access((int) $houseId, 'admin/inquiries/index.php');
        db()->prepare('UPDATE inquiries SET status = "answered" WHERE id = :id')->execute([':id' => $id]);
        set_flash('success', 'Inquiry marked as answered.');
    }
    if ($_POST['action'] === 'delete') {
        $house = db()->prepare('SELECT bh.id FROM inquiries i JOIN rooms r ON r.id = i.room_id JOIN boarding_houses bh ON bh.id = r.boarding_house_id WHERE i.id = :id LIMIT 1');
        $house->execute([':id' => $id]);
        $houseId = $house->fetchColumn();
        if ($houseId === false) {
            set_flash('danger', 'Inquiry not found.');
            redirect('admin/inquiries/index.php');
        }
        require_house_access((int) $houseId, 'admin/inquiries/index.php');
        db()->prepare('DELETE FROM inquiries WHERE id = :id')->execute([':id' => $id]);
        set_flash('success', 'Inquiry deleted.');
    }
    redirect('admin/inquiries/index.php');
}

$pageTitle = 'Inquiries';
$inquiries = db()->query('SELECT i.*, r.room_number, bh.name AS house_name FROM inquiries i JOIN rooms r ON r.id = i.room_id JOIN boarding_houses bh ON bh.id = r.boarding_house_id WHERE ' . house_scope_sql('bh') . ' ORDER BY i.id DESC')->fetchAll();
require_once __DIR__ . '/../../includes/header.php';
?>

<div class="page-section">
    <div class="container">
        <header class="admin-page-heading">
            <div>
                <span class="section-kicker">Messages from visitors</span>
                <h1>Inquiries</h1>
                <p>Read the message and contact the visitor using the details provided. Then mark it answered; this only updates its status and does not send an in-app reply.</p>
            </div>
        </header>

        <div class="card p-0 overflow-hidden">
            <div class="table-responsive">
                <table class="table table-hover mb-0 align-middle responsive-data-table">
                    <thead>
                        <tr>
                            <th>Name</th>
                            <th>House</th>
                            <th>Room</th>
                            <th>Contact</th>
                            <th>Message</th>
                            <th>Status</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!$inquiries): ?>
                            <tr><td colspan="7" class="admin-table-empty">No inquiries yet. New room questions will appear here.</td></tr>
                        <?php else: ?>
                            <?php foreach ($inquiries as $inquiry): ?>
                                <tr>
                                    <td data-label="Name"><?= e($inquiry['name']) ?></td>
                                    <td data-label="House"><?= e($inquiry['house_name']) ?></td>
                                    <td data-label="Room"><?= e($inquiry['room_number']) ?></td>
                                    <td data-label="Contact">
                                        <?php if (filter_var($inquiry['contact'], FILTER_VALIDATE_EMAIL)): ?>
                                            <a href="mailto:<?= e($inquiry['contact']) ?>"><?= e($inquiry['contact']) ?></a>
                                        <?php elseif (preg_match('/^[+0-9(). -]+$/', $inquiry['contact'])): ?>
                                            <a href="tel:<?= e(preg_replace('/[^+0-9]/', '', $inquiry['contact'])) ?>"><?= e($inquiry['contact']) ?></a>
                                        <?php else: ?>
                                            <?= e($inquiry['contact']) ?>
                                        <?php endif; ?>
                                    </td>
                                    <td class="inquiry-message" data-label="Message"><?= nl2br(e($inquiry['message'] ?? 'No message provided.')) ?></td>
                                    <td data-label="Status"><span class="badge text-bg-<?= $inquiry['status'] === 'new' ? 'primary' : 'secondary' ?>"><?= e(ucfirst($inquiry['status'])) ?></span></td>
                                    <td class="text-end" data-label="Actions">
                                        <div class="table-actions">
                                            <?php if ($inquiry['status'] !== 'answered'): ?>
                                                <form method="post" action="index.php" class="d-inline">
                                                    <?= csrf_field() ?>
                                                    <input type="hidden" name="action" value="answered">
                                                    <input type="hidden" name="id" value="<?= (int) $inquiry['id'] ?>">
                                                    <button class="btn btn-sm btn-outline-success" type="submit">Mark answered</button>
                                                </form>
                                            <?php endif; ?>
                                            <form method="post" action="index.php" class="d-inline">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="action" value="delete">
                                                <input type="hidden" name="id" value="<?= (int) $inquiry['id'] ?>">
                                                <button class="btn btn-sm btn-outline-danger" type="submit" onclick="return confirm('Delete this visitor inquiry?')">Delete inquiry</button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
