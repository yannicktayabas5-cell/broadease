<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/csrf.php';
require_owner();

$roomId = (int) ($_GET['room_id'] ?? $_POST['room_id'] ?? 0);
require_room_access($roomId, 'admin/rooms/index.php');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if (!verify_csrf($_POST['csrf_token'] ?? '')) {
        set_flash('danger', 'Invalid request.');
        redirect('admin/rooms/index.php');
    }

    $roomId = (int) ($_POST['room_id'] ?? 0);
    $action = $_POST['action'];

    if ($action === 'upload') {
        $existingCountStmt = db()->prepare('SELECT COUNT(*) FROM room_images WHERE room_id = :room_id');
        $existingCountStmt->execute([':room_id' => $roomId]);
        $existingCount = (int) $existingCountStmt->fetchColumn();

        if (!isset($_FILES['images']) || empty($_FILES['images']['name'])) {
            set_flash('danger', 'Choose at least one image to upload.');
            redirect('admin/rooms/images.php?room_id=' . $roomId);
        }

        $incomingCount = 0;
        foreach ((array) ($_FILES['images']['name'] ?? []) as $incomingName) {
            if (is_string($incomingName) && $incomingName !== '') $incomingCount++;
        }
        if ($existingCount + $incomingCount > 3) {
            set_flash('danger', 'A room can have up to 3 photos. Delete a photo before uploading more.');
            redirect('admin/rooms/images.php?room_id=' . $roomId);
        }

        $uploadedFiles = [];
        try {
            ensure_upload_dirs();
            foreach ($_FILES['images']['name'] as $index => $name) {
                if ($name === '') {
                    continue;
                }
                $file = [
                    'name' => $_FILES['images']['name'][$index],
                    'type' => $_FILES['images']['type'][$index],
                    'tmp_name' => $_FILES['images']['tmp_name'][$index],
                    'error' => $_FILES['images']['error'][$index],
                    'size' => $_FILES['images']['size'][$index],
                ];
                $uploadedFiles[] = handle_image_upload($file, __DIR__ . '/../../uploads/rooms');
            }
        } catch (InvalidArgumentException | RuntimeException $exception) {
            foreach ($uploadedFiles as $uploadedFile) {
                delete_file_if_exists(__DIR__ . '/../../uploads/rooms/' . $uploadedFile);
            }
            set_flash('danger', $exception->getMessage());
            redirect('admin/rooms/images.php?room_id=' . $roomId);
        }

        foreach ($uploadedFiles as $fileName) {
            db()->prepare('INSERT INTO room_images (room_id, file_name, is_cover) VALUES (:room_id, :file_name, 0)')->execute([':room_id' => $roomId, ':file_name' => $fileName]);
        }

        $firstImage = db()->prepare('SELECT id FROM room_images WHERE room_id = :room_id ORDER BY is_cover DESC, id ASC LIMIT 1');
        $firstImage->execute([':room_id' => $roomId]);
        $coverImageId = (int) $firstImage->fetchColumn();
        if ($coverImageId > 0) {
            $coverCheck = db()->prepare('SELECT COUNT(*) FROM room_images WHERE room_id = :room_id AND is_cover = 1');
            $coverCheck->execute([':room_id' => $roomId]);
            if ((int) $coverCheck->fetchColumn() === 0) {
                db()->prepare('UPDATE room_images SET is_cover = 1 WHERE id = :id AND room_id = :room_id')->execute([':id' => $coverImageId, ':room_id' => $roomId]);
            }
        }
        set_flash('success', 'Room photos uploaded.');
    }

    if ($action === 'set_cover') {
        $imageId = (int) ($_POST['image_id'] ?? 0);
        if ($imageId > 0) {
            db()->prepare('UPDATE room_images SET is_cover = 0 WHERE room_id = :room_id')->execute([':room_id' => $roomId]);
            db()->prepare('UPDATE room_images SET is_cover = 1 WHERE id = :id AND room_id = :room_id')->execute([':id' => $imageId, ':room_id' => $roomId]);
            set_flash('success', 'Cover image updated.');
        }
    }

    if ($action === 'delete') {
        $imageId = (int) ($_POST['image_id'] ?? 0);
        $image = db()->prepare('SELECT file_name FROM room_images WHERE id = :id AND room_id = :room_id LIMIT 1');
        $image->execute([':id' => $imageId, ':room_id' => $roomId]);
        $row = $image->fetch();
        if ($row) {
            delete_file_if_exists(__DIR__ . '/../../uploads/rooms/' . $row['file_name']);
            db()->prepare('DELETE FROM room_images WHERE id = :id AND room_id = :room_id')->execute([':id' => $imageId, ':room_id' => $roomId]);
            set_flash('success', 'Room photo deleted.');
        }
    }

    redirect('admin/rooms/images.php?room_id=' . $roomId);
}

$room = db()->prepare('SELECT r.*, bh.name AS house_name FROM rooms r JOIN boarding_houses bh ON bh.id = r.boarding_house_id WHERE r.id = :id LIMIT 1');
$room->execute([':id' => $roomId]);
$room = $room->fetch();
if (!$room) {
    set_flash('danger', 'Room not found.');
    redirect('admin/rooms/index.php');
}

$images = db()->prepare('SELECT * FROM room_images WHERE room_id = :room_id ORDER BY is_cover DESC, id ASC');
$images->execute([':room_id' => $roomId]);
$images = $images->fetchAll();

$pageTitle = 'Room Photos';
require_once __DIR__ . '/../../includes/header.php';
?>

<div class="page-section">
    <div class="container">
        <header class="admin-page-heading">
            <div>
                <span class="section-kicker">Room inventory</span>
                <h1>Room photos</h1>
                <p><?= e($room['house_name']) ?> / <?= e($room['room_number']) ?></p>
            </div>
            <a href="<?= rtrim(BASE_URL, '/') ?>/admin/rooms/index.php" class="btn btn-outline-primary">Back to rooms</a>
        </header>

        <div class="card p-4 mb-4">
            <h2 class="h5">Upload room photos</h2>
            <form method="post" action="images.php?room_id=<?= (int) $roomId ?>" enctype="multipart/form-data">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="upload">
                <input type="hidden" name="room_id" value="<?= (int) $roomId ?>">
                <div class="row g-3 align-items-end">
                    <div class="col-md-10">
                        <label class="form-label" for="images">Select images</label>
                        <input type="file" class="form-control" id="images" name="images[]" accept="image/jpeg,image/png,image/webp" multiple required>
                        <div class="form-text">JPG, PNG, or WebP; 1–3 photos per room; up to <?= IMAGE_UPLOAD_MAX_MB ?> MB each. You can upload <?php echo max(0, 3 - count($images)); ?> more. The server may limit total size per upload.</div>
                        <div id="room-image-preview" class="row g-2 mt-2" aria-live="polite"></div>
                    </div>
                    <div class="col-md-2 d-grid">
                        <button class="btn btn-primary" type="submit">Upload</button>
                    </div>
                </div>
            </form>
        </div>

        <div class="row g-4">
            <?php if (empty($images)): ?>
                <div class="col-12">
                    <div class="empty-state card">
                        <span class="empty-state-icon"><i class="bi bi-images" aria-hidden="true"></i></span>
                        <h2>No photos yet</h2>
                        <p>Upload a few clear photos to help visitors get a feel for this room.</p>
                    </div>
                </div>
            <?php else: ?>
                <?php foreach ($images as $image): ?>
                    <div class="col-md-4 col-xl-3">
                        <div class="card h-100 overflow-hidden">
                            <?php
                            $imageFile = basename((string) $image['file_name']);
                            $imagePath = __DIR__ . '/../../uploads/rooms/' . $imageFile;
                            $imageUrl = is_file($imagePath)
                                ? rtrim(BASE_URL, '/') . '/uploads/rooms/' . rawurlencode($imageFile)
                                : rtrim(BASE_URL, '/') . '/assets/img/placeholder-room.svg';
                            ?>
                            <img src="<?= e($imageUrl) ?>" alt="Room photo" class="img-fluid room-card-image">
                            <div class="card-body">
                                <?php if ((int) $image['is_cover'] === 1): ?>
                                    <span class="badge text-bg-success mb-2">Cover</span>
                                <?php endif; ?>
                                <div class="d-grid gap-2">
                                    <form method="post" action="images.php?room_id=<?= (int) $roomId ?>">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="set_cover">
                                        <input type="hidden" name="image_id" value="<?= (int) $image['id'] ?>">
                                        <input type="hidden" name="room_id" value="<?= (int) $roomId ?>">
                                        <button class="btn btn-outline-primary btn-sm w-100" type="submit">Set as cover</button>
                                    </form>
                                    <form method="post" action="images.php?room_id=<?= (int) $roomId ?>">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="image_id" value="<?= (int) $image['id'] ?>">
                                        <input type="hidden" name="room_id" value="<?= (int) $roomId ?>">
                                        <button class="btn btn-outline-danger btn-sm w-100" type="submit" onclick="return confirm('Delete this photo?')">Delete</button>
                                    </form>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>
</div>

<script>
    document.getElementById('images').addEventListener('change', event => {
        const preview = document.getElementById('room-image-preview');
        preview.querySelectorAll('img').forEach(image => URL.revokeObjectURL(image.src));
        preview.replaceChildren();
        for (const file of event.target.files) {
            if (!file.type.startsWith('image/')) {
                continue;
            }
            const column = document.createElement('div');
            column.className = 'col-6 col-md-4 col-xl-3';
            const image = document.createElement('img');
            image.src = URL.createObjectURL(file);
            image.alt = `Preview: ${file.name}`;
            image.className = 'img-fluid rounded';
            image.style.aspectRatio = '4 / 3';
            image.style.objectFit = 'cover';
            column.append(image);
            preview.append(column);
        }
    });
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
