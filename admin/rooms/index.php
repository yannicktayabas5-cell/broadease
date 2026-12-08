<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/csrf.php';
require_owner();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if (!verify_csrf($_POST['csrf_token'] ?? '')) {
        set_flash('danger', 'Invalid request.');
        redirect('admin/rooms/index.php');
    }

    $action = $_POST['action'];
    if ($action === 'create' || $action === 'update') {
        $id = (int) ($_POST['id'] ?? 0);
        if ($id > 0) {
            require_room_access($id);
        }
        $boardingHouseId = (int) ($_POST['boarding_house_id'] ?? 0);
        $roomNumber = trim((string) ($_POST['room_number'] ?? ''));
        $roomType = trim((string) ($_POST['room_type'] ?? 'bedspace'));
        $monthlyRateInput = trim((string) ($_POST['monthly_rate'] ?? ''));
        $capacity = (int) ($_POST['capacity'] ?? 1);
        $status = trim((string) ($_POST['status'] ?? 'vacant'));
        $monthlyRate = is_numeric($monthlyRateInput) ? (float) $monthlyRateInput : 0;
        $roomTypes = ['bedspace', 'shared', 'solo', 'studio'];
        $statuses = ['vacant', 'occupied'];
        $amenityColumns = ['has_own_cr', 'has_wifi', 'water_electricity_included', 'allows_cooking', 'has_aircon'];
        $amenities = [];
        foreach ($amenityColumns as $column) {
            $amenities[$column] = isset($_POST[$column]) ? 1 : 0;
        }
        $inclusions = trim((string) ($_POST['inclusions'] ?? ''));

        if ($boardingHouseId <= 0 || $roomNumber === '' || !in_array($roomType, $roomTypes, true)
            || !in_array($status, $statuses, true) || $monthlyRate <= 0 || $capacity < 1) {
            set_flash('danger', 'Enter a valid house, room number, room type, positive rate, and capacity.');
            redirect('admin/rooms/index.php');
        }

        require_house_access($boardingHouseId);

        if ($id > 0) {
            $roomExists = db()->prepare('SELECT COUNT(*) FROM rooms WHERE id = :id');
            $roomExists->execute([':id' => $id]);
            if ((int) $roomExists->fetchColumn() !== 1) {
                set_flash('danger', 'Room not found.');
                redirect('admin/rooms/index.php');
            }
        }

        if ($id > 0) {
            $stmt = db()->prepare('UPDATE rooms SET boarding_house_id = :house, room_number = :room_number, room_type = :room_type, monthly_rate = :monthly_rate, capacity = :capacity, status = :status, has_own_cr = :has_own_cr, has_wifi = :has_wifi, water_electricity_included = :water_electricity_included, allows_cooking = :allows_cooking, has_aircon = :has_aircon, inclusions = :inclusions WHERE id = :id');
            $stmt->execute([
                ':house' => $boardingHouseId, ':room_number' => $roomNumber, ':room_type' => $roomType,
                ':monthly_rate' => $monthlyRate, ':capacity' => $capacity, ':status' => $status,
                ':has_own_cr' => $amenities['has_own_cr'], ':has_wifi' => $amenities['has_wifi'],
                ':water_electricity_included' => $amenities['water_electricity_included'],
                ':allows_cooking' => $amenities['allows_cooking'], ':has_aircon' => $amenities['has_aircon'],
                ':inclusions' => $inclusions, ':id' => $id,
            ]);
            set_flash('success', 'Room updated.');
        } else {
            $pdo = db();
            $uploadedFiles = [];
            $pdo->beginTransaction();
            try {
                $stmt = $pdo->prepare('INSERT INTO rooms (boarding_house_id, room_number, room_type, monthly_rate, capacity, status, has_own_cr, has_wifi, water_electricity_included, allows_cooking, has_aircon, inclusions) VALUES (:house, :room_number, :room_type, :monthly_rate, :capacity, :status, :has_own_cr, :has_wifi, :water_electricity_included, :allows_cooking, :has_aircon, :inclusions)');
                $stmt->execute([
                    ':house' => $boardingHouseId, ':room_number' => $roomNumber, ':room_type' => $roomType,
                    ':monthly_rate' => $monthlyRate, ':capacity' => $capacity, ':status' => $status,
                    ':has_own_cr' => $amenities['has_own_cr'], ':has_wifi' => $amenities['has_wifi'],
                    ':water_electricity_included' => $amenities['water_electricity_included'],
                    ':allows_cooking' => $amenities['allows_cooking'], ':has_aircon' => $amenities['has_aircon'],
                    ':inclusions' => $inclusions,
                ]);
                $roomId = (int) $pdo->lastInsertId();

                try {
                    if (isset($_FILES['images'])) {
                        $imageUpload = $_FILES['images'];
                        $incomingImageCount = 0;
                        foreach ((array) ($imageUpload['name'] ?? []) as $incomingName) {
                            if (is_string($incomingName) && $incomingName !== '') $incomingImageCount++;
                        }
                        if ($incomingImageCount > 3) {
                            throw new InvalidArgumentException('Choose up to 3 room photos only.');
                        }
                        if (!is_array($imageUpload)
                            || !isset($imageUpload['name'], $imageUpload['type'], $imageUpload['tmp_name'], $imageUpload['error'], $imageUpload['size'])
                            || !is_array($imageUpload['name']) || !is_array($imageUpload['type'])
                            || !is_array($imageUpload['tmp_name']) || !is_array($imageUpload['error'])
                            || !is_array($imageUpload['size'])) {
                            throw new InvalidArgumentException('Choose valid room photo files.');
                        }

                        ensure_upload_dirs();
                        foreach ($imageUpload['name'] as $index => $name) {
                            if (!isset($imageUpload['type'][$index], $imageUpload['tmp_name'][$index], $imageUpload['error'][$index], $imageUpload['size'][$index])
                                || !is_string($name)) {
                                throw new InvalidArgumentException('Choose valid room photo files.');
                            }
                            if ($name === '' && $imageUpload['error'][$index] === UPLOAD_ERR_NO_FILE) {
                                continue;
                            }

                            $uploadedFiles[] = handle_image_upload([
                                'name' => $name,
                                'type' => $imageUpload['type'][$index],
                                'tmp_name' => $imageUpload['tmp_name'][$index],
                                'error' => $imageUpload['error'][$index],
                                'size' => $imageUpload['size'][$index],
                            ], __DIR__ . '/../../uploads/rooms');
                        }
                    }
                } catch (InvalidArgumentException | RuntimeException $exception) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    foreach ($uploadedFiles as $uploadedFile) {
                        delete_file_if_exists(__DIR__ . '/../../uploads/rooms/' . $uploadedFile);
                    }
                    set_flash('danger', $exception->getMessage());
                    redirect('admin/rooms/index.php');
                }

                $imageStmt = $pdo->prepare('INSERT INTO room_images (room_id, file_name, is_cover) VALUES (:room_id, :file_name, :is_cover)');
                foreach ($uploadedFiles as $index => $fileName) {
                    $imageStmt->execute([
                        ':room_id' => $roomId,
                        ':file_name' => $fileName,
                        ':is_cover' => $index === 0 ? 1 : 0,
                    ]);
                }
                $pdo->commit();
            } catch (Throwable $exception) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                foreach ($uploadedFiles as $uploadedFile) {
                    delete_file_if_exists(__DIR__ . '/../../uploads/rooms/' . $uploadedFile);
                }
                throw $exception;
            }
            set_flash('success', $uploadedFiles
                ? 'Room created with ' . count($uploadedFiles) . ' photo' . (count($uploadedFiles) === 1 ? '.' : 's.')
                : 'Room created.');
        }
    }
    if ($action === 'delete') {
        $id = (int) ($_POST['id'] ?? 0);
        if ($id > 0) {
            require_room_access($id);
            $images = db()->prepare('SELECT file_name FROM room_images WHERE room_id = :room_id');
            $images->execute([':room_id' => $id]);
            foreach ($images->fetchAll() as $image) {
                delete_file_if_exists(__DIR__ . '/../../uploads/rooms/' . basename((string) $image['file_name']));
            }
            db()->prepare('DELETE FROM rooms WHERE id = :id')->execute([':id' => $id]);
            set_flash('success', 'Room deleted.');
        }
    }
    redirect('admin/rooms/index.php');
}

$pageTitle = 'Rooms';
$rooms = db()->query('SELECT r.*, bh.name AS house_name FROM rooms r JOIN boarding_houses bh ON bh.id = r.boarding_house_id WHERE ' . house_scope_sql('bh') . ' ORDER BY r.id DESC')->fetchAll();
$houses = db()->query('SELECT * FROM boarding_houses bh WHERE ' . house_scope_sql('bh') . ' ORDER BY name ASC')->fetchAll();
$editRoom = null;
$preselectedHouseId = (int) ($_GET['house_id'] ?? 0);
if (isset($_GET['edit'])) {
    require_room_access((int) $_GET['edit']);
    $stmt = db()->prepare('SELECT * FROM rooms WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => (int) $_GET['edit']]);
    $editRoom = $stmt->fetch();
}
require_once __DIR__ . '/../../includes/header.php';
?>

<div class="page-section">
    <div class="container">
        <header class="admin-page-heading">
            <div>
                <span class="section-kicker">Room inventory</span>
                <h1>Rooms</h1>
                <p>Each room belongs to a boarding house. Set a monthly rate, capacity, availability, and amenities visitors can filter by.</p>
            </div>
            <?php if (!$editRoom): ?><button class="btn btn-primary" type="button" data-bs-toggle="modal" data-bs-target="#roomFormModal"><i class="bi bi-plus-lg me-2" aria-hidden="true"></i>Add room</button><?php endif; ?>
        </header>

        <div class="modal fade guided-form-modal" id="roomFormModal" tabindex="-1" aria-labelledby="roomFormModalTitle" aria-hidden="true">
            <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
                <div class="modal-content">
                    <form method="post" action="index.php" enctype="multipart/form-data" id="room-guided-form">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="<?= $editRoom ? 'update' : 'create' ?>">
                        <?php if ($editRoom): ?><input type="hidden" name="id" value="<?= (int) $editRoom['id'] ?>"><?php endif; ?>
                        <div class="modal-header guided-form-header"><div class="guided-form-heading"><span class="guided-form-icon"><i class="bi bi-door-open-fill" aria-hidden="true"></i></span><div><h2 class="modal-title" id="roomFormModalTitle"><?= $editRoom ? 'Edit Room' : 'Add Room' ?></h2><p>Tell visitors about the room you want to list.</p></div></div><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
                        <div class="guided-form-progress guided-form-progress-room"><span class="is-active" data-room-step="1"><i>1</i><small>Room details</small></span><span data-room-step="2"><i>2</i><small>Amenities</small></span><span data-room-step="3"><i>3</i><small>Photos</small></span><span data-room-step="4"><i>4</i><small>Preview</small></span></div>
                        <div class="modal-body guided-form-body">
                            <section class="guided-form-panel" data-room-panel="1"><div class="row g-3"><div class="col-md-7"><label class="form-label" for="boarding_house_id">Which boarding house? <span class="text-danger">*</span></label><select class="form-select" id="boarding_house_id" name="boarding_house_id" required><option value="">Select house</option><?php foreach ($houses as $house): ?><option value="<?= (int) $house['id'] ?>" <?= (($editRoom['boarding_house_id'] ?? $preselectedHouseId) == $house['id']) ? 'selected' : '' ?>><?= e($house['name']) ?></option><?php endforeach; ?></select></div><div class="col-md-5"><label class="form-label" for="room_number">Room number <span class="text-danger">*</span></label><input class="form-control" id="room_number" name="room_number" value="<?= e($editRoom['room_number'] ?? '') ?>" placeholder="e.g. Room 101" required></div><div class="col-md-4"><label class="form-label" for="room_type">Room type</label><select class="form-select" id="room_type" name="room_type"><?php foreach (['bedspace','shared','solo','studio'] as $type): ?><option value="<?= e($type) ?>" <?= (($editRoom['room_type'] ?? 'bedspace') === $type) ? 'selected' : '' ?>><?= e(ucfirst($type)) ?></option><?php endforeach; ?></select></div><div class="col-md-4"><label class="form-label" for="monthly_rate">Monthly rate <span class="text-danger">*</span></label><input type="number" min="0.01" class="form-control" id="monthly_rate" name="monthly_rate" step="0.01" value="<?= e((string) ($editRoom['monthly_rate'] ?? '')) ?>" placeholder="Enter price" required></div><div class="col-md-4"><label class="form-label" for="capacity">Capacity <span class="text-danger">*</span></label><input type="number" min="1" class="form-control" id="capacity" name="capacity" value="<?= e((string) ($editRoom['capacity'] ?? 1)) ?>" required></div><div class="col-12"><label class="form-label" for="status">Availability</label><div class="guided-status-options"><label><input type="radio" name="status" value="vacant" <?= (($editRoom['status'] ?? 'vacant') === 'vacant') ? 'checked' : '' ?>><span><i class="bi bi-check-circle-fill" aria-hidden="true"></i><strong>Vacant</strong><small>Available now</small></span></label><label><input type="radio" name="status" value="occupied" <?= (($editRoom['status'] ?? 'vacant') === 'occupied') ? 'checked' : '' ?>><span><i class="bi bi-house-fill" aria-hidden="true"></i><strong>Occupied</strong><small>Currently unavailable</small></span></label></div></div></div></section>
                            <section class="guided-form-panel d-none" data-room-panel="2"><span class="form-label d-block">Amenities <span class="text-muted">(select all that apply)</span></span><div class="guided-amenities-grid"><?php foreach (build_room_filter_options()['amenities'] as $column => $label): ?><label><input type="checkbox" id="<?= e($column) ?>" name="<?= e($column) ?>" value="1" <?= !empty($editRoom[$column]) ? 'checked' : '' ?>><span><i class="bi <?= $column === 'has_own_cr' ? 'bi-droplet' : ($column === 'has_wifi' ? 'bi-wifi' : ($column === 'water_electricity_included' ? 'bi-lightning-charge' : ($column === 'allows_cooking' ? 'bi-fire' : 'bi-snow'))) ?>" aria-hidden="true"></i><strong><?= e($label) ?></strong></span></label><?php endforeach; ?></div><div class="mt-4"><label class="form-label" for="inclusions">Room details <span class="text-muted">(optional)</span></label><textarea class="form-control" id="inclusions" name="inclusions" rows="4" placeholder="e.g. Spacious room with natural light and two beds."><?= e($editRoom['inclusions'] ?? '') ?></textarea></div></section>
                            <section class="guided-form-panel d-none" data-room-panel="3">
                                <label class="form-label" for="images">Room photos <span class="text-muted">(1–3 photos)</span></label>
                                <div class="room-photo-layout">
                                    <div class="guided-upload room-photo-uploader">
                                        <i class="bi bi-images" aria-hidden="true"></i>
                                        <span>Drag and drop photos here or click Upload Photos</span>
                                        <input type="file" class="form-control" id="images" name="images[]" accept="image/jpeg,image/png,image/webp" multiple>
                                        <div class="form-text">JPG, PNG, or WebP; up to <?= IMAGE_UPLOAD_MAX_MB ?> MB each. Upload 1–3 photos.</div>
                                        <?php if ($editRoom): ?><a class="btn btn-sm btn-outline-primary mt-2" href="images.php?room_id=<?= (int) $editRoom['id'] ?>"><i class="bi bi-images me-1" aria-hidden="true"></i>Manage existing photos</a><?php endif; ?>
                                    </div>
                                    <div class="room-photo-preview-grid" id="room-photo-preview-grid" aria-label="Selected room photo previews">
                                        <div class="room-photo-preview-slot"><span>Photo preview</span><img src="<?= e(rtrim(BASE_URL, '/') . '/assets/img/placeholder-room.svg') ?>" alt="Room photo preview"></div>
                                        <div class="room-photo-preview-slot is-empty"><span>Photo 2</span></div>
                                        <div class="room-photo-preview-slot is-empty"><span>Photo 3</span></div>
                                    </div>
                                </div>
                            </section>
                            <section class="guided-form-panel d-none" data-room-panel="4">
                                <div class="room-details-preview" aria-label="Room Details page preview">
                                    <div class="room-details-preview-main">
                                        <section class="room-details-preview-gallery">
                                            <div class="room-details-preview-cover">
                                                <img id="room-preview-photo" src="<?= e(rtrim(BASE_URL, '/') . '/assets/img/placeholder-room.svg') ?>" class="listing-room-placeholder" alt="Room preview">
                                                <span class="room-details-preview-status"><span aria-hidden="true"></span><span id="room-preview-status">Available now</span></span>
                                                <span class="room-details-preview-count"><i class="bi bi-camera" aria-hidden="true"></i> 1 / 3</span>
                                                <span class="room-details-preview-view">View photos <i class="bi bi-arrow-right" aria-hidden="true"></i></span>
                                            </div>
                                            <div class="room-details-preview-gallery-side"><div></div><div></div></div>
                                        </section>
                                        <header class="room-details-preview-heading">
                                            <p class="room-details-preview-house"><i class="bi bi-house" aria-hidden="true"></i><span id="room-preview-house"><?= e($houses[0]['name'] ?? 'Boarding house') ?></span></p>
                                            <h3 id="room-preview-name">Room <?= e($editRoom['room_number'] ?? '101') ?> — <span id="room-preview-type">Bedspace</span></h3>
                                            <div class="room-details-preview-meta"><span><i class="bi bi-people" aria-hidden="true"></i>Capacity: <span id="room-preview-capacity"><?= (int) ($editRoom['capacity'] ?? 1) ?></span> <span id="room-preview-capacity-label"><?= (int) ($editRoom['capacity'] ?? 1) === 1 ? 'person' : 'people' ?></span></span></div>
                                            <div class="room-details-preview-price"><strong id="room-preview-rate">₱0.00</strong><span>/ month</span><span class="room-details-preview-availability" id="room-preview-status-card">Available now</span></div>
                                            <p class="room-details-preview-address"><i class="bi bi-geo-alt" aria-hidden="true"></i><span id="room-preview-address"><?= e($houses[0]['address'] ?? 'Boarding house address') ?></span></p>
                                        </header>
                                        <aside class="room-details-preview-contact"><h4><i class="bi bi-person-fill" aria-hidden="true"></i> Contact owner</h4><p id="room-preview-contact-house"><?= e($houses[0]['name'] ?? 'Boarding house') ?></p><span class="room-details-preview-chat"><i class="bi bi-chat-dots" aria-hidden="true"></i> Chat with owner</span></aside>
                                    </div>
                                    <nav class="room-details-preview-tabs" aria-label="Room preview sections"><span class="active"><i class="bi bi-house" aria-hidden="true"></i>Overview</span><span><i class="bi bi-ui-checks-grid" aria-hidden="true"></i>Amenities</span><span><i class="bi bi-shield-check" aria-hidden="true"></i>House rules</span><span><i class="bi bi-geo-alt" aria-hidden="true"></i>Location</span></nav>
                                    <div class="room-details-preview-overview"><div><span class="section-kicker">Get to know this room</span><h4>About this room</h4><p id="room-preview-inclusions"><?= e($editRoom['inclusions'] ?? 'No additional room description has been provided.') ?></p></div><div class="room-details-preview-facts"><h4>At a glance</h4><p><i class="bi bi-people" aria-hidden="true"></i> Capacity: <strong id="room-preview-facts-capacity"><?= (int) ($editRoom['capacity'] ?? 1) ?></strong></p><p><i class="bi bi-door-open" aria-hidden="true"></i> Room type: <strong id="room-preview-facts-type">Bedspace</strong></p></div></div>
                                </div>
                            </section>
                        </div>
                        <div class="modal-footer guided-form-footer"><button type="button" class="btn btn-outline-secondary room-guided-back" disabled>Back</button><button type="button" class="btn btn-primary room-guided-next">Next <i class="bi bi-arrow-right ms-1" aria-hidden="true"></i></button><button type="submit" class="btn btn-primary room-guided-submit d-none"><?= $editRoom ? 'Update room' : 'Save room' ?></button></div>
                    </form>
                </div>
            </div>
        </div>

        <div class="listing-room-results" aria-label="Your rooms">
            <?php if (!$rooms): ?>
                <div class="empty-state card"><span class="empty-state-icon"><i class="bi bi-door-open" aria-hidden="true"></i></span><h2>No rooms yet</h2><p>Add a room to start building this boarding house inventory.</p></div>
            <?php else: ?>
                <?php foreach ($rooms as $room): ?>
                    <?php
                    $roomCoverImages = get_room_images((int) $room['id']);
                    $roomCoverFile = $roomCoverImages[0]['file_name'] ?? '';
                    $roomCoverUrl = $roomCoverFile !== ''
                        ? rtrim(BASE_URL, '/') . '/uploads/rooms/' . rawurlencode(basename((string) $roomCoverFile))
                        : rtrim(BASE_URL, '/') . '/assets/img/placeholder-room.svg';
                    ?>
                    <article class="listing-room-card room-owner-card" aria-label="Manage room <?= e((string) $room['room_number']) ?>">
                        <span class="listing-room-photo">
                            <img src="<?= e($roomCoverUrl) ?>" class="<?= $roomCoverFile !== '' ? '' : 'listing-room-placeholder' ?>" alt="Room <?= e((string) $room['room_number']) ?> photo" loading="lazy">
                            <span class="listing-room-availability"><span aria-hidden="true"></span><?= $room['status'] === 'vacant' ? 'Available now' : 'Occupied' ?></span>
                            <button type="button" class="boarding-house-delete-icon room-owner-delete-icon" data-bs-toggle="modal" data-bs-target="#deleteRoomModal" data-room-delete-id="<?= (int) $room['id'] ?>" data-room-delete-name="Room <?= e((string) $room['room_number']) ?>" aria-label="Delete room <?= e((string) $room['room_number']) ?>" title="Delete room"><i class="bi bi-trash" aria-hidden="true"></i></button>
                        </span>
                        <div class="listing-room-content">
                            <div class="listing-room-badges">
                                <span class="listing-room-category"><?= e($room['house_name']) ?></span>
                                <span class="room-type"><?= e(ucfirst((string) $room['room_type'])) ?></span>
                            </div>
                            <div class="listing-room-title-row"><h2>Room <?= e((string) $room['room_number']) ?></h2></div>
                            <div class="listing-room-location"><i class="bi bi-people" aria-hidden="true"></i><span>Capacity <?= (int) $room['capacity'] ?> <?= (int) $room['capacity'] === 1 ? 'person' : 'people' ?></span></div>
                            <div class="listing-room-footer room-owner-card-actions">
                                <div class="listing-room-price"><span class="listing-room-price-label">Monthly rate</span><span class="listing-room-price-value"><?= format_money((float) $room['monthly_rate']) ?><span>/ mo</span></span></div>
                                <button type="button" class="listing-room-link room-owner-edit" data-bs-toggle="modal" data-bs-target="#roomFormModal" data-edit-room="<?= (int) $room['id'] ?>"><span>Edit room</span><i class="bi bi-pencil"></i></button>
                            </div>
                            <a class="btn btn-outline-primary w-100 mt-2 room-owner-photos" href="images.php?room_id=<?= (int) $room['id'] ?>"><i class="bi bi-images me-1" aria-hidden="true"></i>Manage photos</a>
                        </div>
                    </article>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>
</div>

<script>
    const roomPanels = Array.from(document.querySelectorAll('[data-room-panel]'));
    const roomSteps = Array.from(document.querySelectorAll('[data-room-step]'));
    const roomBack = document.querySelector('.room-guided-back');
    const roomNext = document.querySelector('.room-guided-next');
    const roomSubmit = document.querySelector('.room-guided-submit');
    let roomStep = 1;

    function showRoomStep(step) {
        roomStep = step;
        roomPanels.forEach(panel => panel.classList.toggle('d-none', Number(panel.dataset.roomPanel) !== step));
        roomSteps.forEach(progress => {
            const progressStep = Number(progress.dataset.roomStep);
            progress.classList.toggle('is-active', progressStep === step);
            progress.classList.toggle('is-complete', progressStep < step);
        });
        roomBack.disabled = step === 1;
        roomNext.classList.toggle('d-none', step === 4);
        roomSubmit.classList.toggle('d-none', step !== 4);
        if (step === 4) updateRoomPreview();
    }

    function updateRoomPreview() {
        const houseSelect = document.getElementById('boarding_house_id');
        const selectedHouse = houseSelect?.selectedOptions[0];
        const roomNumber = document.getElementById('room_number')?.value.trim() || '101';
        const roomType = document.getElementById('room_type')?.value || 'bedspace';
        const monthlyRate = Number(document.getElementById('monthly_rate')?.value || 0);
        const status = document.querySelector('input[name="status"]:checked')?.value || 'vacant';
        const houseAddressMap = <?= json_encode(array_column($houses, 'address', 'id'), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
        document.getElementById('room-preview-house').textContent = selectedHouse?.textContent.trim() || 'Boarding house';
        document.getElementById('room-preview-name').textContent = 'Room ' + roomNumber;
        document.getElementById('room-preview-type').textContent = roomType.charAt(0).toUpperCase() + roomType.slice(1);
        document.getElementById('room-preview-status').textContent = status === 'vacant' ? 'Available now' : 'Occupied';
        document.getElementById('room-preview-address').textContent = houseAddressMap[String(houseSelect?.value)] || 'Boarding house address';
        document.getElementById('room-preview-contact-house').textContent = selectedHouse?.textContent.trim() || 'Boarding house';
        document.getElementById('room-preview-status-card').textContent = status === 'vacant' ? 'Available now' : 'Occupied';
        const capacity = Number(document.getElementById('capacity')?.value || 1);
        document.getElementById('room-preview-capacity').textContent = String(capacity);
        document.getElementById('room-preview-capacity-label').textContent = capacity === 1 ? 'person' : 'people';
        document.getElementById('room-preview-facts-capacity').textContent = String(capacity);
        document.getElementById('room-preview-facts-type').textContent = roomType.charAt(0).toUpperCase() + roomType.slice(1);
        document.getElementById('room-preview-inclusions').textContent = document.getElementById('inclusions')?.value.trim() || 'No additional room description has been provided.';
        document.getElementById('room-preview-rate').textContent = '₱' + monthlyRate.toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    ['boarding_house_id','room_number','room_type','monthly_rate','capacity','inclusions'].forEach(id => {
        const field = document.getElementById(id);
        if (field) {
            field.addEventListener('input', () => { if (roomStep === 4) updateRoomPreview(); });
            field.addEventListener('change', () => { if (roomStep === 4) updateRoomPreview(); });
        }
    });
    document.querySelectorAll('input[name="status"]').forEach(field => field.addEventListener('change', () => { if (roomStep === 4) updateRoomPreview(); }));

    roomBack?.addEventListener('click', () => { if (roomStep > 1) showRoomStep(roomStep - 1); });
    roomNext?.addEventListener('click', () => {
        if (roomStep === 1) {
            const panel = document.querySelector('[data-room-panel="1"]');
            for (const field of panel.querySelectorAll('[required]')) if (!field.reportValidity()) return;
        }
        if (roomStep < 4) showRoomStep(roomStep + 1);
    });

    <?php if ($editRoom): ?>
    document.addEventListener('DOMContentLoaded', () => {
        bootstrap.Modal.getOrCreateInstance(document.getElementById('roomFormModal')).show();
        const previewGrid = document.getElementById('room-photo-preview-grid');
        if (previewGrid) {
            const existingImages = <?= json_encode(array_map(function ($image) {
                return rtrim(BASE_URL, '/') . '/uploads/rooms/' . rawurlencode(basename((string) $image['file_name']));
            }, get_room_images((int) $editRoom['id'])), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
            const slots = Array.from(previewGrid.querySelectorAll('.room-photo-preview-slot'));
            existingImages.slice(0, 3).forEach((url, index) => {
                const slot = slots[index];
                if (!slot) return;
                const label = slot.querySelector('span');
                if (label) label.hidden = true;
                slot.classList.remove('is-empty');
                let image = slot.querySelector('img');
                if (!image) {
                    image = document.createElement('img');
                    slot.appendChild(image);
                }
                image.src = url;
                image.alt = 'Existing room photo ' + (index + 1);
            });
        }
    });
    <?php endif; ?>
</script>

<script>
    const roomImageInput = document.getElementById('images');
    if (roomImageInput) {
        roomImageInput.addEventListener('change', () => {
            if (roomImageInput.files.length > 3) {
                roomImageInput.setCustomValidity('Choose up to 3 room photos only.');
                roomImageInput.reportValidity();
            } else {
                roomImageInput.setCustomValidity('');
            }
            const previewGrid = document.getElementById('room-photo-preview-grid');
            if (previewGrid) {
                const slots = Array.from(previewGrid.querySelectorAll('.room-photo-preview-slot'));
                slots.forEach(slot => {
                    slot.classList.add('is-empty');
                    const oldImage = slot.querySelector('img');
                    if (oldImage) oldImage.remove();
                    const label = slot.querySelector('span');
                    if (label) label.hidden = false;
                });
                Array.from(roomImageInput.files).slice(0, 3).forEach((file, index) => {
                    const slot = slots[index];
                    if (!slot) return;
                    const previewUrl = URL.createObjectURL(file);
                    const image = document.createElement('img');
                    image.src = previewUrl;
                    image.alt = 'Selected room photo ' + (index + 1);
                    slot.classList.remove('is-empty');
                    const label = slot.querySelector('span');
                    if (label) label.hidden = true;
                    slot.appendChild(image);
                });
            }
            const firstFile = roomImageInput.files[0];
            if (firstFile) {
                const previewUrl = URL.createObjectURL(firstFile);
                const previewImage = document.getElementById('room-preview-photo');
                if (previewImage) {
                    previewImage.src = previewUrl;
                    previewImage.classList.remove('listing-room-placeholder');
                }
                const previewCount = document.querySelector('.room-details-preview-count');
                if (previewCount) previewCount.innerHTML = '<i class="bi bi-camera" aria-hidden="true"></i> 1 / ' + Math.min(roomImageInput.files.length, 3);
            }
        });
    }
</script>

<?php if ($preselectedHouseId > 0 && !$editRoom): ?>
<script>
    document.addEventListener('DOMContentLoaded', () => {
        bootstrap.Modal.getOrCreateInstance(document.getElementById('roomFormModal')).show();
    });
</script>
<?php endif; ?>

<div class="modal fade" id="deleteRoomModal" tabindex="-1" aria-labelledby="deleteRoomModalTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form method="post" action="index.php">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="id" id="delete-room-id" value="0">
                <div class="modal-header"><div><span class="section-kicker text-danger">Confirm deletion</span><h2 class="modal-title h5 mt-1" id="deleteRoomModalTitle">Delete room?</h2></div><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
                <div class="modal-body"><p class="mb-2">You are about to delete <strong id="delete-room-name">this room</strong>.</p><p class="text-muted mb-0">Its photos and related listing data will also be removed. This cannot be undone.</p></div>
                <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-danger"><i class="bi bi-trash me-1" aria-hidden="true"></i>Delete room</button></div>
            </form>
        </div>
    </div>
</div>

<script>
    document.querySelectorAll('[data-room-delete-id]').forEach(button => {
        button.addEventListener('click', () => {
            document.getElementById('delete-room-id').value = button.dataset.roomDeleteId;
            document.getElementById('delete-room-name').textContent = button.dataset.roomDeleteName;
        });
    });
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
