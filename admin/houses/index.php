<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/csrf.php';
require_owner();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if (!verify_csrf($_POST['csrf_token'] ?? '')) {
        set_flash('danger', 'Invalid request.');
        redirect('admin/houses/index.php');
    }

    if ($_POST['action'] === 'create' || $_POST['action'] === 'update') {
        $id = (int) ($_POST['id'] ?? 0);
        if ($_POST['action'] === 'update') {
            require_house_access($id);
        }
        $name = trim((string) ($_POST['name'] ?? ''));
        $description = trim((string) ($_POST['description'] ?? ''));
        $address = trim((string) ($_POST['address'] ?? ''));
        $categoryId = (int) ($_POST['category_id'] ?? 0);
        $latitudeInput = trim((string) ($_POST['latitude'] ?? ''));
        $longitudeInput = trim((string) ($_POST['longitude'] ?? ''));
        $latitude = is_numeric($latitudeInput) ? (float) $latitudeInput : 91;
        $longitude = is_numeric($longitudeInput) ? (float) $longitudeInput : 181;
        $houseRules = trim((string) ($_POST['house_rules'] ?? ''));
        $contactNumber = trim((string) ($_POST['contact_number'] ?? ''));
        $facebookUrl = trim((string) ($_POST['facebook_url'] ?? ''));
        $socialUrl = trim((string) ($_POST['social_url'] ?? ''));
        $socialLabel = trim((string) ($_POST['social_label'] ?? ''));
        $ownerUserId = (int) current_user()['id'];

        if ($name === '' || $address === '' || $latitude < -90 || $latitude > 90 || $longitude < -180 || $longitude > 180) {
            set_flash('danger', 'Enter a name, address, and valid map coordinates.');
            redirect('admin/houses/index.php');
        }
        foreach (['Facebook' => $facebookUrl, 'Social profile' => $socialUrl] as $label => $url) {
            if ($url !== '') {
                $parts = parse_url($url);
                if (!filter_var($url, FILTER_VALIDATE_URL) || !is_array($parts)
                    || !in_array(strtolower((string) ($parts['scheme'] ?? '')), ['http', 'https'], true)
                    || empty($parts['host'])) {
                    set_flash('danger', 'Enter valid web links beginning with http:// or https:// for ' . $label . '.');
                    redirect('admin/houses/index.php' . ($id > 0 ? '?edit=' . $id : ''));
                }
            }
        }
        if (strlen($facebookUrl) > 255 || strlen($socialUrl) > 255 || strlen($socialLabel) > 60) {
            set_flash('danger', 'Social links must be 255 characters or fewer and their label 60 characters or fewer.');
            redirect('admin/houses/index.php' . ($id > 0 ? '?edit=' . $id : ''));
        }
        if ($socialUrl !== '' && $socialLabel === '') {
            $socialLabel = 'Social profile';
        }
        $newCover = null;
        if (isset($_FILES['cover_image']) && $_FILES['cover_image']['error'] !== UPLOAD_ERR_NO_FILE) {
            try {
                ensure_upload_dirs();
                $newCover = handle_image_upload($_FILES['cover_image'], __DIR__ . '/../../uploads/houses');
            } catch (InvalidArgumentException | RuntimeException $exception) {
                set_flash('danger', $exception->getMessage());
                redirect('admin/houses/index.php' . ($id > 0 ? '?edit=' . $id : ''));
            }
        }

        if ($id > 0) {
            $previousCover = db()->prepare('SELECT cover_image FROM boarding_houses WHERE id = :id');
            $previousCover->execute([':id' => $id]);
            $oldCover = $previousCover->fetchColumn();
            $stmt = db()->prepare('UPDATE boarding_houses SET name = :name, description = :description, address = :address, category_id = :category_id, latitude = :latitude, longitude = :longitude, house_rules = :house_rules, contact_number = :contact_number, facebook_url = :facebook_url, social_url = :social_url, social_label = :social_label, owner_user_id = :owner_user_id, cover_image = COALESCE(:cover_image, cover_image) WHERE id = :id');
            $stmt->execute([':name' => $name, ':description' => $description, ':address' => $address, ':category_id' => $categoryId ?: null, ':latitude' => $latitude, ':longitude' => $longitude, ':house_rules' => $houseRules, ':contact_number' => $contactNumber, ':facebook_url' => $facebookUrl ?: null, ':social_url' => $socialUrl ?: null, ':social_label' => $socialLabel ?: null, ':owner_user_id' => $ownerUserId, ':cover_image' => $newCover, ':id' => $id]);
            if ($newCover !== null && $oldCover) {
                delete_file_if_exists(__DIR__ . '/../../uploads/houses/' . basename((string) $oldCover));
            }
            set_flash('success', 'Boarding house updated.');
        } else {
            $stmt = db()->prepare('INSERT INTO boarding_houses (name, description, address, category_id, latitude, longitude, house_rules, contact_number, facebook_url, social_url, social_label, owner_user_id, cover_image) VALUES (:name, :description, :address, :category_id, :latitude, :longitude, :house_rules, :contact_number, :facebook_url, :social_url, :social_label, :owner_user_id, :cover_image)');
            $stmt->execute([':name' => $name, ':description' => $description, ':address' => $address, ':category_id' => $categoryId ?: null, ':latitude' => $latitude, ':longitude' => $longitude, ':house_rules' => $houseRules, ':contact_number' => $contactNumber, ':facebook_url' => $facebookUrl ?: null, ':social_url' => $socialUrl ?: null, ':social_label' => $socialLabel ?: null, ':owner_user_id' => $ownerUserId, ':cover_image' => $newCover]);
            set_flash('success', 'Boarding house created.');
        }
    }

    if ($_POST['action'] === 'remove_cover') {
        $id = (int) ($_POST['id'] ?? 0);
        require_house_access($id);
        $stmt = db()->prepare('SELECT cover_image FROM boarding_houses WHERE id = :id');
        $stmt->execute([':id' => $id]);
        $oldCover = $stmt->fetchColumn();
        if ($oldCover) {
            db()->prepare('UPDATE boarding_houses SET cover_image = NULL WHERE id = :id')->execute([':id' => $id]);
            delete_file_if_exists(__DIR__ . '/../../uploads/houses/' . basename((string) $oldCover));
            set_flash('success', 'Cover photo removed.');
        } else {
            set_flash('danger', 'Boarding house or cover photo not found.');
        }
    }

    if ($_POST['action'] === 'delete') {
        $id = (int) ($_POST['id'] ?? 0);
        require_house_access($id);
        if ($id > 0) {
            $house = db()->prepare('SELECT cover_image FROM boarding_houses WHERE id = :id');
            $house->execute([':id' => $id]);
            $cover = $house->fetchColumn();
            if ($cover) {
                delete_file_if_exists(__DIR__ . '/../../uploads/houses/' . basename((string) $cover));
            }
            $roomImages = db()->prepare('SELECT ri.file_name FROM room_images ri JOIN rooms r ON r.id = ri.room_id WHERE r.boarding_house_id = :house_id');
            $roomImages->execute([':house_id' => $id]);
            foreach ($roomImages->fetchAll() as $image) {
                delete_file_if_exists(__DIR__ . '/../../uploads/rooms/' . basename((string) $image['file_name']));
            }
            $stmt = db()->prepare('DELETE FROM boarding_houses WHERE id = :id');
            $stmt->execute([':id' => $id]);
            set_flash('success', 'Boarding house deleted.');
        }
    }

    redirect('admin/houses/index.php');
}

$pageTitle = 'Boarding Houses';
$houses = db()->query('SELECT bh.*, c.name AS category_name FROM boarding_houses bh LEFT JOIN categories c ON c.id = bh.category_id WHERE ' . house_scope_sql('bh') . ' ORDER BY bh.id DESC')->fetchAll();
$categories = get_categories();
$editHouse = null;
if (isset($_GET['edit'])) {
    require_house_access((int) $_GET['edit']);
    $stmt = db()->prepare('SELECT * FROM boarding_houses WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => (int) $_GET['edit']]);
    $editHouse = $stmt->fetch();
}
require_once __DIR__ . '/../../includes/header.php';
?>

<div class="page-section">
    <div class="container">
        <header class="admin-page-heading">
            <div>
                <span class="section-kicker">Your properties</span>
                <h1>Boarding houses</h1>
                <p>Renters will see its address, map pin, renter category, cover photo, house rules, and the contact links you share.</p>
            </div>
            <?php if (!$editHouse): ?>
                <button class="btn btn-primary" type="button" data-bs-toggle="modal" data-bs-target="#houseFormModal"><i class="bi bi-plus-lg me-2" aria-hidden="true"></i>Add boarding house</button>
            <?php endif; ?>
        </header>

        <div class="modal fade guided-form-modal" id="houseFormModal" tabindex="-1" aria-labelledby="houseFormModalTitle" aria-hidden="true">
            <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
                <div class="modal-content">
                    <form method="post" action="index.php" enctype="multipart/form-data" id="house-guided-form">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="<?= $editHouse ? 'update' : 'create' ?>">
                        <?php
                        $houseCoverFile = basename((string) ($editHouse['cover_image'] ?? ''));
                        $houseCoverPath = __DIR__ . '/../../uploads/houses/' . $houseCoverFile;
                        $houseCoverUrl = $houseCoverFile !== '' && is_file($houseCoverPath)
                            ? rtrim(BASE_URL, '/') . '/uploads/houses/' . rawurlencode($houseCoverFile)
                            : null;
                        ?>
                        <?php if ($editHouse): ?><input type="hidden" name="id" value="<?= (int) $editHouse['id'] ?>"><?php endif; ?>
                        <div class="modal-header guided-form-header">
                            <div class="guided-form-heading"><span class="guided-form-icon"><i class="bi bi-house-fill" aria-hidden="true"></i></span><div><h2 class="modal-title" id="houseFormModalTitle"><?= $editHouse ? 'Edit Boarding House' : 'Create Boarding House' ?></h2><p>Let visitors find accurate details about your property.</p></div></div>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <div class="guided-form-progress" aria-label="House form steps">
                            <span class="is-active" data-house-step="1"><i>1</i><small>Basic info</small></span>
                            <span data-house-step="2"><i>2</i><small>Location</small></span>
                            <span data-house-step="3"><i>3</i><small>Details</small></span>
                            <span data-house-step="4"><i>4</i><small>Contacts</small></span>
                            <span data-house-step="5"><i>5</i><small>Preview</small></span>
                        </div>
                        <div class="modal-body guided-form-body">
                            <section class="guided-form-panel" data-house-panel="1">
                                <div class="row g-3"><div class="col-md-7"><label class="form-label" for="name">House name <span class="text-danger">*</span></label><input class="form-control" id="name" name="name" value="<?= e($editHouse['name'] ?? '') ?>" placeholder="e.g. Green Valley Boarding House" required></div><div class="col-md-5"><label class="form-label" for="category_id">Guest policy <span class="text-muted">(optional)</span></label><select class="form-select" id="category_id" name="category_id"><option value="">Choose category</option><?php foreach ($categories as $category): ?><option value="<?= (int) $category['id'] ?>" <?= ($editHouse['category_id'] ?? null) == $category['id'] ? 'selected' : '' ?>><?= e($category['name']) ?></option><?php endforeach; ?></select></div><div class="col-12"><label class="form-label" for="cover_image">House cover photo</label><div class="house-cover-layout"><div class="guided-upload house-cover-uploader"><i class="bi bi-image" aria-hidden="true"></i><span>Drag and drop a photo here or click Upload Photo</span><input class="form-control" type="file" id="cover_image" name="cover_image" accept="image/jpeg,image/png,image/webp"><div class="form-text">JPG, PNG, or WebP; maximum <?= IMAGE_UPLOAD_MAX_MB ?> MB.</div></div><div class="house-cover-preview" id="house-cover-preview-side"><span class="house-cover-preview-label">Photo preview</span><img id="cover-image-preview" src="<?= e($houseCoverUrl ?? rtrim(BASE_URL, '/') . '/assets/img/placeholder-room.svg') ?>" alt="Selected cover photo preview" style="width:100%;height:100%;object-fit:cover;"></div></div></div></div>
                                <input type="hidden" id="address" name="address" value="<?= e($editHouse['address'] ?? '') ?>" required>
                                <input type="hidden" id="latitude" name="latitude" value="<?= e($editHouse['latitude'] ?? (string) campus_latitude()) ?>"><input type="hidden" id="longitude" name="longitude" value="<?= e($editHouse['longitude'] ?? (string) campus_longitude()) ?>">
                            </section>
                            <section class="guided-form-panel d-none" data-house-panel="2">
                                <div class="d-flex flex-column flex-sm-row align-items-sm-center justify-content-between gap-2 mb-2"><div><strong class="form-label d-block mb-0">Set location on map</strong><p class="form-text mb-0">Search for the property, then adjust the pin if needed.</p></div><button class="btn btn-outline-primary" type="button" id="use-current-location"><i class="bi bi-crosshair me-1" aria-hidden="true"></i>Use my current location</button></div>
<div class="house-map-search mb-2"><label class="visually-hidden" for="house-address-search">Search address</label><div class="house-address-combobox"><div class="input-group"><span class="input-group-text"><i class="bi bi-search" aria-hidden="true"></i></span><input type="search" class="form-control" id="house-address-search" placeholder="Search address or place in Cantilan" autocomplete="off" aria-autocomplete="list" aria-controls="house-address-results" aria-expanded="false"><button class="btn btn-outline-secondary house-address-clear" type="button" id="house-address-clear" aria-label="Clear address search"><i class="bi bi-x-lg" aria-hidden="true"></i></button></div><div class="house-map-results" id="house-address-results" role="listbox" hidden></div></div></div>
<p class="form-text" id="location-status" role="status" aria-live="polite">The map starts near <?= e(campus_name()) ?>.</p><div id="map-picker" style="height:320px;border-radius:12px;width:100%;"></div>
                            </section>
                            <section class="guided-form-panel d-none" data-house-panel="3">
                                <div class="row g-3"><div class="col-12"><span class="form-label d-block">Owner name</span><input class="form-control" type="text" value="<?= e(current_user()['name'] ?? '') ?>" readonly><div class="form-text">This uses the name from your owner account.</div></div><div class="col-12"><label class="form-label" for="description">Description <span class="text-muted">(optional)</span></label><textarea class="form-control" id="description" name="description" rows="4" placeholder="Tell visitors about the house, surroundings, and who may stay."><?= e($editHouse['description'] ?? '') ?></textarea></div><div class="col-12"><label class="form-label" for="house_rules">House rules <span class="text-muted">(optional)</span></label><textarea class="form-control" id="house_rules" name="house_rules" rows="4" placeholder="e.g. No smoking inside the house."><?= e($editHouse['house_rules'] ?? '') ?></textarea></div></div>
                            </section>
                            <section class="guided-form-panel d-none" data-house-panel="4">
                                <div class="row g-3"><div class="col-md-6"><label class="form-label" for="contact_number">Contact number or WhatsApp</label><input class="form-control" id="contact_number" name="contact_number" value="<?= e($editHouse['contact_number'] ?? '') ?>" placeholder="09XX XXX XXXX"></div><div class="col-md-6"><label class="form-label" for="facebook_url">Facebook page or profile</label><input type="url" class="form-control" id="facebook_url" name="facebook_url" maxlength="255" placeholder="https://facebook.com/..." value="<?= e($editHouse['facebook_url'] ?? '') ?>"></div><div class="col-md-6"><label class="form-label" for="social_url">Instagram, X, or other social link</label><input type="url" class="form-control" id="social_url" name="social_url" maxlength="255" placeholder="https://..." value="<?= e($editHouse['social_url'] ?? '') ?>"></div><div class="col-md-6"><label class="form-label" for="social_label">Social platform label</label><input class="form-control" id="social_label" name="social_label" maxlength="60" placeholder="Instagram, X, Messenger, etc." value="<?= e($editHouse['social_label'] ?? '') ?>"></div></div>
                            </section>
                            <section class="guided-form-panel d-none" data-house-panel="5">
                                <div class="house-listing-preview property-profile-preview" aria-label="Preview of the public house listing">
                                    <div class="property-preview-main">
                                        <div class="property-preview-gallery">
                                            <div class="property-preview-cover">
                                                <img id="house-preview-photo" src="<?= e($houseCoverUrl ?? rtrim(BASE_URL, '/') . '/assets/img/placeholder-room.svg') ?>" alt="House cover preview">
                                                <span class="property-preview-status">Listing preview</span>
                                            </div>
                                        </div>
                                        <header class="property-preview-heading">
                                            <p class="property-preview-distance"><i class="bi bi-geo-alt" aria-hidden="true"></i><span id="house-preview-address"><?= e($editHouse['address'] ?? 'Address not set') ?></span></p>
                                            <div class="property-preview-title-line"><h3 id="house-preview-name"><?= e($editHouse['name'] ?? 'Your boarding house') ?></h3><span id="house-preview-policy"><?= e(($editHouse['category_name'] ?? '') ?: 'Guest policy not set') ?></span></div>
                                            <div class="property-preview-availability"><i class="bi bi-door-open" aria-hidden="true"></i> No rooms listed yet</div>
                                            <div class="property-preview-rates"><strong>No rates listed</strong><small>Contact the owner for details</small></div>
                                        </header>
                                        <aside class="property-preview-contact"><h4><i class="bi bi-person" aria-hidden="true"></i> Contact owner</h4><strong id="house-preview-phone"><?= e($editHouse['contact_number'] ?: 'No contact number') ?></strong><p><strong>Owner:</strong> <span id="house-preview-owner"><?= e(current_user()['name'] ?? '') ?></span></p><span id="house-preview-social"><?= e($editHouse['social_label'] ?? '') ?></span></aside>
                                    </div>
                                    <nav class="property-preview-tabs" aria-label="Preview sections"><span class="active"><i class="bi bi-house" aria-hidden="true"></i>Overview</span><span><i class="bi bi-ui-checks-grid" aria-hidden="true"></i>Amenities</span><span><i class="bi bi-door-open" aria-hidden="true"></i>Rooms</span><span><i class="bi bi-shield-check" aria-hidden="true"></i>House rules</span><span><i class="bi bi-geo-alt" aria-hidden="true"></i>Location</span></nav>
                                    <div class="property-preview-overview"><div><span class="section-kicker">Get to know the property</span><h4>About this house</h4><p id="house-preview-description"><?= e($editHouse['description'] ?: 'More information about this boarding house will be added soon.') ?></p></div><div class="property-preview-rules"><strong>House rules</strong><p id="house-preview-rules"><?= e($editHouse['house_rules'] ?: 'No house rules added yet.') ?></p></div></div>
                                </div>
                            </section>
                        </div>
                        <div class="modal-footer guided-form-footer"><button type="button" class="btn btn-outline-secondary guided-form-back" data-house-back disabled>Back</button><button type="button" class="btn btn-primary guided-form-next" data-house-next>Next <i class="bi bi-arrow-right ms-1" aria-hidden="true"></i></button><button type="submit" class="btn btn-primary guided-form-submit d-none"><?= $editHouse ? 'Update house' : 'Save house' ?></button></div>
                    </form>
                </div>
            </div>
        </div>
        </div>

        <div class="listing-room-results boarding-house-card-grid" aria-label="Your boarding houses">
            <?php if (!$houses): ?>
                <div class="empty-state card"><span class="empty-state-icon"><i class="bi bi-buildings" aria-hidden="true"></i></span><h2>No boarding houses yet</h2><p>Add your first property to start listing rooms.</p></div>
            <?php else: ?>
                <?php foreach ($houses as $house): ?>
                    <?php
                    $houseListCover = basename((string) ($house['cover_image'] ?? ''));
                    $houseListCoverPath = __DIR__ . '/../../uploads/houses/' . $houseListCover;
                    $houseListCoverUrl = $houseListCover !== '' && is_file($houseListCoverPath)
                        ? rtrim(BASE_URL, '/') . '/uploads/houses/' . rawurlencode($houseListCover)
                        : rtrim(BASE_URL, '/') . '/assets/img/placeholder-room.svg';
                    ?>
                    <article class="listing-room-card boarding-house-card" aria-label="Manage <?= e($house['name']) ?>">
                        <span class="listing-room-photo">
                            <img src="<?= e($houseListCoverUrl) ?>" class="<?= $houseListCover !== '' && is_file($houseListCoverPath) ? '' : 'listing-room-placeholder' ?>" alt="<?= e($house['name']) ?>" loading="lazy">
                            <button type="button" class="boarding-house-delete-icon" data-bs-toggle="modal" data-bs-target="#deleteHouseModal" data-house-delete-id="<?= (int) $house['id'] ?>" data-house-delete-name="<?= e($house['name']) ?>" aria-label="Delete <?= e($house['name']) ?>" title="Delete house"><i class="bi bi-trash" aria-hidden="true"></i></button>
                        </span>
                        <div class="listing-room-content">
                            <div class="listing-room-badges">
                                <span class="listing-room-category"><?= e($house['category_name'] ?: 'General') ?></span>
                            </div>
                            <div class="listing-room-title-row">
                                <h2><?= e($house['name']) ?></h2>
                            </div>
                            <div class="listing-room-location">
                                <i class="bi bi-geo-alt" aria-hidden="true"></i>
                                <span><?= e($house['address']) ?></span>
                            </div>
                            <div class="listing-room-footer boarding-house-card-actions">
                                <a class="btn btn-primary" href="<?= rtrim(BASE_URL, '/') ?>/admin/rooms/index.php?house_id=<?= (int) $house['id'] ?>"><i class="bi bi-plus-lg me-1" aria-hidden="true"></i>Add room</a>
                                <button type="button" class="btn btn-outline-primary" data-bs-toggle="modal" data-bs-target="#houseFormModal" data-edit-house="<?= (int) $house['id'] ?>"><i class="bi bi-pencil me-1" aria-hidden="true"></i>Edit house</button>
                            </div>
                        </div>
                    </article>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>
</div>

<div class="modal fade" id="deleteHouseModal" tabindex="-1" aria-labelledby="deleteHouseModalTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form method="post" action="index.php">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="id" id="delete-house-id" value="0">
                <div class="modal-header"><div><span class="section-kicker text-danger">Confirm deletion</span><h2 class="modal-title h5 mt-1" id="deleteHouseModalTitle">Delete boarding house?</h2></div><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
                <div class="modal-body"><p class="mb-2">You are about to delete <strong id="delete-house-name">this boarding house</strong>.</p><p class="text-muted mb-0">Its rooms, room photos, inquiries, and related listing data will also be removed. This cannot be undone.</p></div>
                <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-danger"><i class="bi bi-trash me-1" aria-hidden="true"></i>Delete house</button></div>
            </form>
        </div>
    </div>
</div>

<?php if ($editHouse): ?>
<script>
    document.addEventListener('DOMContentLoaded', () => {
        const modal = bootstrap.Modal.getOrCreateInstance(document.getElementById('houseFormModal'));
        modal.show();
    });
</script>
<?php endif; ?>

<script>
    document.querySelectorAll('[data-house-delete-id]').forEach(button => {
        button.addEventListener('click', () => {
            document.getElementById('delete-house-id').value = button.dataset.houseDeleteId;
            document.getElementById('delete-house-name').textContent = button.dataset.houseDeleteName;
        });
    });

    const houseModal = document.getElementById('houseFormModal');
    const housePanels = Array.from(document.querySelectorAll('[data-house-panel]'));
    const houseSteps = Array.from(document.querySelectorAll('[data-house-step]'));
    const houseBack = document.querySelector('[data-house-back]');
    const houseNext = document.querySelector('[data-house-next]');
    const houseSubmit = document.querySelector('.guided-form-submit');
    let houseStep = 1;

    function showHouseStep(step) {
        houseStep = step;
        housePanels.forEach(panel => panel.classList.toggle('d-none', Number(panel.dataset.housePanel) !== step));
        houseSteps.forEach(progress => {
            const progressStep = Number(progress.dataset.houseStep);
            progress.classList.toggle('is-active', progressStep === step);
            progress.classList.toggle('is-complete', progressStep < step);
        });
        houseBack.disabled = step === 1;
        houseNext.classList.toggle('d-none', step === 5);
        houseSubmit.classList.toggle('d-none', step !== 5);
        if (step === 5) updateHousePreview();
        if (step === 2 && window.mapPicker) setTimeout(() => window.mapPicker.invalidateSize(), 100);
    }

    houseBack?.addEventListener('click', () => { if (houseStep > 1) showHouseStep(houseStep - 1); });
    function updateHousePreview() {
        const name = document.getElementById('name');
        const category = document.getElementById('category_id');
        const address = document.getElementById('address');
        const description = document.getElementById('description');
        const rules = document.getElementById('house_rules');
        const phone = document.getElementById('contact_number');
        const socialLabel = document.getElementById('social_label');
        document.getElementById('house-preview-name').textContent = name.value.trim() || 'Your boarding house';
        document.getElementById('house-preview-policy').textContent = category.selectedOptions[0]?.textContent.trim() || 'Guest policy not set';
        document.getElementById('house-preview-address').textContent = address.value.trim() || 'Address not set';
        document.getElementById('house-preview-description').textContent = description.value.trim() || 'No description added yet.';
        document.getElementById('house-preview-rules').textContent = rules.value.trim() || 'No house rules added yet.';
        document.getElementById('house-preview-phone').textContent = phone.value.trim() || 'No contact number';
        document.getElementById('house-preview-social').textContent = socialLabel.value.trim();
    }

    ['name','category_id','address','description','house_rules','contact_number','social_label'].forEach(id => {
        const field = document.getElementById(id);
        if (field) field.addEventListener('input', () => { if (houseStep === 5) updateHousePreview(); });
        if (field && field.tagName === 'SELECT') field.addEventListener('change', () => { if (houseStep === 5) updateHousePreview(); });
    });

    houseNext?.addEventListener('click', () => {
        const panel = document.querySelector(`[data-house-panel="${houseStep}"]`);
        if (houseStep === 1) {
            const required = panel.querySelectorAll('[required]');
            for (const field of required) if (!field.reportValidity()) return;
        }
        if (houseStep < 5) showHouseStep(houseStep + 1);
    });

    const coverInput = document.getElementById('cover_image');
    const coverPreview = document.getElementById('cover-image-preview');
    let coverPreviewUrl = null;
    coverInput.addEventListener('change', () => {
        if (coverPreviewUrl) {
            URL.revokeObjectURL(coverPreviewUrl);
            coverPreviewUrl = null;
        }
        const file = coverInput.files[0];
        if (file) {
            coverPreviewUrl = URL.createObjectURL(file);
            coverPreview.src = coverPreviewUrl;
            const housePreviewPhoto = document.getElementById('house-preview-photo');
            if (housePreviewPhoto) housePreviewPhoto.src = coverPreviewUrl;
        }
    });
</script>

<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/leaflet@1.9.4/dist/leaflet.css">
<script src="https://cdn.jsdelivr.net/npm/leaflet@1.9.4/dist/leaflet.js"></script>
<script src="<?= rtrim(BASE_URL, '/') ?>/assets/js/map-markers.js"></script>
<script>
    const latitudeInput = document.getElementById('latitude');
    const longitudeInput = document.getElementById('longitude');
    const initialLat = Number(latitudeInput.value);
    const initialLng = Number(longitudeInput.value);
    const mapPicker = L.map('map-picker').setView([initialLat, initialLng], 14);
    window.mapPicker = mapPicker;

    const addressSearch = document.getElementById('house-address-search');
    const addressClear = document.getElementById('house-address-clear');
    if (addressSearch) {
        addressSearch.value = document.getElementById('address').value;
    }
    const addressResults = document.getElementById('house-address-results');
    let addressSearchTimer = null;
    let addressRequestId = 0;

    function closeAddressResults() {
        addressResults.hidden = true;
        addressSearch.setAttribute('aria-expanded', 'false');
    }

    function selectAddressResult(result) {
        const location = { lat: Number(result.lat), lng: Number(result.lon) };
        marker.setLatLng(location);
        mapPicker.setView(location, 17);
        updateCoordinates(location);
        addressSearch.value = result.display_name;
        document.getElementById('address').value = result.display_name;
        locationStatus.textContent = 'Address found. Confirm the pin marks the property before saving.';
        closeAddressResults();
    }

    async function searchHouseAddress(query) {
        const trimmedQuery = query.trim();
        if (trimmedQuery.length < 3) {
            closeAddressResults();
            return;
        }

        const requestId = ++addressRequestId;
        try {
            const params = new URLSearchParams({
                q: trimmedQuery + ', Cantilan, Surigao del Sur, Philippines',
                format: 'jsonv2',
                addressdetails: '1',
                limit: '5',
                viewbox: '125.55,9.55,126.15,9.10',
                bounded: '1'
            });
            const response = await fetch('https://nominatim.openstreetmap.org/search?' + params.toString(), {
                headers: { 'Accept-Language': 'en-PH' }
            });
            if (!response.ok) throw new Error('Address search failed');
            const results = await response.json();
            if (requestId !== addressRequestId) return;

            addressResults.replaceChildren();
            if (!results.length) {
                const empty = document.createElement('div');
                empty.className = 'house-map-empty';
                empty.textContent = 'No matching address found.';
                addressResults.appendChild(empty);
            } else {
                results.forEach((result, index) => {
                    const button = document.createElement('button');
                    button.type = 'button';
                    button.className = 'house-map-result';
                    button.setAttribute('role', 'option');
                    button.setAttribute('id', 'house-address-result-' + index);
                    button.textContent = result.display_name;
                    button.addEventListener('click', () => selectAddressResult(result));
                    addressResults.appendChild(button);
                });
            }
            addressResults.hidden = false;
            addressSearch.setAttribute('aria-expanded', 'true');
        } catch (error) {
            if (requestId !== addressRequestId) return;
            addressResults.replaceChildren();
            const empty = document.createElement('div');
            empty.className = 'house-map-empty';
            empty.textContent = 'Address search is unavailable.';
            addressResults.appendChild(empty);
            addressResults.hidden = false;
            addressSearch.setAttribute('aria-expanded', 'true');
        }
    }

    addressSearch.addEventListener('input', () => {
        window.clearTimeout(addressSearchTimer);
        addressSearchTimer = window.setTimeout(() => searchHouseAddress(addressSearch.value), 350);
    });

    addressSearch.addEventListener('keydown', event => {
        if (event.key === 'Escape') closeAddressResults();
        if (event.key === 'Enter') {
            event.preventDefault();
            const firstResult = addressResults.querySelector('.house-map-result');
            if (firstResult) firstResult.click();
        }
    });

    addressClear.addEventListener('click', () => {
        addressSearch.value = '';
        addressSearch.focus();
        closeAddressResults();
    });

    document.addEventListener('pointerdown', event => {
        if (!event.target.closest('.house-address-combobox')) closeAddressResults();
    });
    const satelliteLayer = L.tileLayer('https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}', {
        attribution: 'Tiles &copy; Esri — Source: Esri, Vantor, Earthstar Geographics, and the GIS User Community'
    }).addTo(mapPicker);
    const streetLayer = L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
        attribution: '&copy; OpenStreetMap contributors'
    });
    L.control.layers({
        'Satellite imagery': satelliteLayer,
        'Street map': streetLayer
    }, null, { collapsed: true }).addTo(mapPicker);
    const marker = L.marker([initialLat, initialLng], {
        icon: createBoardEaseMapIcon('house'),
        title: 'Boarding house location',
        alt: 'Draggable boarding house location marker',
        draggable: true
    }).addTo(mapPicker);

    function updateCoordinates(position) {
        latitudeInput.value = position.lat.toFixed(7);
        longitudeInput.value = position.lng.toFixed(7);
    }

    const locateButton = document.getElementById('use-current-location');
    const locationStatus = document.getElementById('location-status');

    locateButton.addEventListener('click', () => {
        if (!navigator.geolocation) {
            locationStatus.textContent = 'Current location is not available in this browser. Click the map or drag the pin instead.';
            return;
        }

        locateButton.disabled = true;
        locationStatus.textContent = 'Finding your location...';
        navigator.geolocation.getCurrentPosition(position => {
            const location = {
                lat: position.coords.latitude,
                lng: position.coords.longitude
            };
            marker.setLatLng(location);
            mapPicker.setView(location, Math.max(mapPicker.getZoom(), 16));
            updateCoordinates(location);
            locationStatus.textContent = 'Pin moved to your current location. Confirm it marks the property before saving.';
            locateButton.disabled = false;
        }, error => {
            if (error.code === error.PERMISSION_DENIED) {
                locationStatus.textContent = 'Location access was denied. Allow it in your browser settings or place the pin on the map.';
            } else if (error.code === error.TIMEOUT) {
                locationStatus.textContent = 'Your location took too long to find. Try again or place the pin on the map.';
            } else {
                locationStatus.textContent = 'Could not find your location. Check your connection or place the pin on the map.';
            }
            locateButton.disabled = false;
        }, {
            enableHighAccuracy: true,
            maximumAge: 60000,
            timeout: 20000
        });
    });

    mapPicker.on('click', event => {
        closeAddressResults();
        marker.setLatLng(event.latlng);
        updateCoordinates(event.latlng);
        locationStatus.textContent = 'Map pin updated. Confirm it marks the property before saving.';
    });
    mapPicker.on('zoomstart movestart', closeAddressResults);
    marker.on('dragend', event => {
        updateCoordinates(event.target.getLatLng());
        locationStatus.textContent = 'Map pin moved. Confirm it marks the property before saving.';
    });
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
