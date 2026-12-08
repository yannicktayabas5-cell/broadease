<?php
require_once __DIR__ . '/includes/functions.php';

$id = (int) ($_GET['id'] ?? 0);
if (!$id) {
    require __DIR__ . '/404.php';
    exit;
}

$room = get_room_by_id($id);
if (!$room) {
    require __DIR__ . '/404.php';
    exit;
}

$images = get_room_images($id);
$amenities = get_amenities($room);
$house = db()->prepare('SELECT bh.*, chat_owner.id AS chat_owner_id
    FROM boarding_houses bh
    LEFT JOIN users chat_owner ON chat_owner.id = bh.owner_user_id
        AND chat_owner.role = "owner" AND chat_owner.email_verified_at IS NOT NULL
    WHERE bh.id = :id LIMIT 1');
$house->execute([':id' => (int) $room['boarding_house_id']]);
$house = $house->fetch();
$houseCoverFile = basename((string) ($house['cover_image'] ?? ''));
$houseCoverPath = __DIR__ . '/uploads/houses/' . $houseCoverFile;
$houseCoverUrl = $houseCoverFile !== '' && is_file($houseCoverPath)
    ? rtrim(BASE_URL, '/') . '/uploads/houses/' . rawurlencode($houseCoverFile)
    : null;

$galleryPhotos = [];
foreach ($images as $image) {
    $fileName = basename((string) $image['file_name']);
    $galleryPhotos[] = [
        'url' => rtrim(BASE_URL, '/') . '/uploads/rooms/' . rawurlencode($fileName),
        'label' => 'Room ' . (string) $room['room_number'],
    ];
}
if (!$galleryPhotos && $houseCoverUrl) {
    $galleryPhotos[] = ['url' => $houseCoverUrl, 'label' => 'Boarding house exterior'];
}
if (!$galleryPhotos) {
    $galleryPhotos[] = [
        'url' => rtrim(BASE_URL, '/') . '/assets/img/placeholder-room.svg',
        'label' => 'Room photo not yet provided',
    ];
}
$heroPhoto = $galleryPhotos[0];
$roomRules = preg_split('/\R+/', trim((string) ($house['house_rules'] ?? '')), -1, PREG_SPLIT_NO_EMPTY) ?: [];
$phone = trim((string) ($house['contact_number'] ?? ''));
$facebookLink = safe_external_url($house['facebook_url'] ?? null);
$socialLink = safe_external_url($house['social_url'] ?? null);
$pageTitle = (string) $room['room_number'] . ' — ' . ucfirst((string) $room['room_type']) . ' — ' . (string) $room['house_name'];
$hasGuestChat = !empty($house['chat_owner_id']);
require_once __DIR__ . '/includes/header.php';
?>

<main class="page-section property-profile-page room-profile-page">
    <div class="container">
        <div class="property-breadcrumb">
            <div class="property-breadcrumb-trail">
                <a href="<?= rtrim(BASE_URL, '/') ?>/houses.php">House listings</a>
                <span aria-hidden="true">/</span>
                <a href="<?= rtrim(BASE_URL, '/') ?>/house.php?id=<?= (int) $room['boarding_house_id'] ?>"><?= e($room['house_name']) ?></a>
                <span aria-hidden="true">/</span>
                <span><?= e((string) $room['room_number']) ?></span>
            </div>
            <a class="room-back-link" href="<?= rtrim(BASE_URL, '/') ?>/house.php?id=<?= (int) $room['boarding_house_id'] ?>"><i class="bi bi-arrow-left" aria-hidden="true"></i> Back to house details</a>
        </div>

        <div class="room-profile-main">
            <div class="property-profile-hero-grid room-profile-hero-grid">
                <section class="house-profile-gallery room-profile-gallery<?= count($galleryPhotos) > 1 ? ' has-side-photos' : '' ?>" aria-label="Photos of room <?= e((string) $room['room_number']) ?>">
                    <div class="house-profile-gallery-main">
                        <img src="<?= e($heroPhoto['url']) ?>" alt="<?= e($heroPhoto['label'] . ' — ' . $room['house_name']) ?>" decoding="async">
                        <span class="house-profile-status <?= $room['status'] === 'vacant' ? 'is-available' : 'is-unavailable' ?>">
                            <span aria-hidden="true"></span><?= e(ucfirst((string) $room['status'])) ?>
                        </span>
                        <span class="house-profile-photo-count"><i class="bi bi-camera" aria-hidden="true"></i> 1 / <?= count($galleryPhotos) ?></span>
                        <button class="property-gallery-button" type="button" data-bs-toggle="modal" data-bs-target="#roomPhotoModal">
                            View photos <i class="bi bi-arrow-right" aria-hidden="true"></i>
                        </button>
                    </div>
                    <?php if (count($galleryPhotos) > 1): ?>
                        <div class="house-profile-gallery-side">
                            <?php foreach (array_slice($galleryPhotos, 1, 3) as $photo): ?>
                                <button class="house-profile-gallery-tile" type="button" data-bs-toggle="modal" data-bs-target="#roomPhotoModal" aria-label="View all photos, including <?= e($photo['label']) ?>">
                                    <img src="<?= e($photo['url']) ?>" alt="<?= e($photo['label'] . ' — ' . $room['house_name']) ?>" loading="lazy">
                                </button>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </section>

                <header class="property-profile-heading room-profile-heading">
                    <a class="room-profile-house-link" href="<?= rtrim(BASE_URL, '/') ?>/house.php?id=<?= (int) $room['boarding_house_id'] ?>">
                        <i class="bi bi-house" aria-hidden="true"></i><?= e($room['house_name']) ?>
                    </a>
                    <div class="property-title-line"><h1>Room <?= e((string) $room['room_number']) ?> — <?= e(ucfirst((string) $room['room_type'])) ?></h1></div>
                    <div class="room-profile-meta">
                        <span><i class="bi bi-people" aria-hidden="true"></i>Capacity: <?= (int) $room['capacity'] ?> <?= (int) $room['capacity'] === 1 ? 'person' : 'people' ?></span>
                        <span><i class="bi bi-geo-alt" aria-hidden="true"></i><?= e(format_distance((float) ($room['distance_km'] ?? 0))) ?></span>
                    </div>
                    <div class="house-profile-price room-profile-price">
                        <strong><?= format_money((float) $room['monthly_rate']) ?></strong>
                        <span>/ month</span>
                        <span class="room-profile-availability <?= $room['status'] === 'vacant' ? 'is-available' : 'is-unavailable' ?>"><?= e(ucfirst((string) $room['status'])) ?></span>
                    </div>
                    <?php if ($amenities): ?>
                        <div class="house-profile-highlight-amenities room-profile-highlights" aria-label="Room features">
                            <?php foreach (array_slice($amenities, 0, 4) as $amenity): ?>
                                <?php
                                $amenityLower = strtolower($amenity);
                                $amenityIcon = str_contains($amenityLower, 'wifi') ? 'bi-wifi'
                                    : (str_contains($amenityLower, 'water') || str_contains($amenityLower, 'cr') ? 'bi-droplet'
                                        : (str_contains($amenityLower, 'electric') ? 'bi-lightning'
                                            : (str_contains($amenityLower, 'air') ? 'bi-snow'
                                                : (str_contains($amenityLower, 'cook') ? 'bi-fire' : 'bi-check2-circle'))));
                                ?>
                                <span><i class="bi <?= e($amenityIcon) ?>" aria-hidden="true"></i><?= e($amenity) ?></span>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                    <p class="room-profile-address"><i class="bi bi-geo-alt" aria-hidden="true"></i><?= e($room['address']) ?></p>
                </header>
            </div>

            <nav class="property-section-nav" role="tablist" aria-label="Room details sections">
                <button id="room-tab-overview" type="button" role="tab" aria-controls="room-overview" aria-selected="true" tabindex="0"><i class="bi bi-house" aria-hidden="true"></i>Overview</button>
                <button id="room-tab-amenities" type="button" role="tab" aria-controls="room-amenities" aria-selected="false" tabindex="-1"><i class="bi bi-ui-checks-grid" aria-hidden="true"></i>Amenities</button>
                <button id="room-tab-rules" type="button" role="tab" aria-controls="room-rules" aria-selected="false" tabindex="-1"><i class="bi bi-shield-check" aria-hidden="true"></i>House rules</button>
                <button id="room-tab-location" type="button" role="tab" aria-controls="room-location" aria-selected="false" tabindex="-1"><i class="bi bi-geo-alt" aria-hidden="true"></i>Location</button>
            </nav>

            <div class="property-profile-content room-profile-content">
                <section id="room-overview" class="property-overview-section property-tab-panel" role="tabpanel" aria-labelledby="room-tab-overview" tabindex="0">
                    <div class="property-overview-copy">
                        <span class="section-kicker">Get to know this room</span>
                        <h2>About this room</h2>
                        <p><?= $room['inclusions'] ? nl2br(e((string) $room['inclusions'])) : 'No additional room description has been provided. Contact the owner to learn more.' ?></p>
                    </div>
                    <div class="property-overview-quickfacts">
                        <h3>At a glance</h3>
                        <div><i class="bi bi-people" aria-hidden="true"></i><span><small>Capacity</small><strong><?= (int) $room['capacity'] ?> <?= (int) $room['capacity'] === 1 ? 'person' : 'people' ?></strong></span></div>
                        <div><i class="bi bi-door-open" aria-hidden="true"></i><span><small>Room type</small><strong><?= e(ucfirst((string) $room['room_type'])) ?></strong></span></div>
                        <div><i class="bi bi-geo-alt" aria-hidden="true"></i><span><small>Campus distance</small><strong><?= e(format_distance((float) ($room['distance_km'] ?? 0))) ?></strong></span></div>
                    </div>
                </section>

                <section id="room-amenities" class="property-profile-section property-tab-panel" role="tabpanel" aria-labelledby="room-tab-amenities" tabindex="0" hidden>
                    <div class="property-section-heading"><div><span class="section-kicker">Room features</span><h2>Included amenities</h2></div></div>
                    <?php if ($amenities): ?>
                        <div class="property-amenities-list">
                            <?php foreach ($amenities as $amenity): ?>
                                <span><i class="bi bi-check-circle-fill" aria-hidden="true"></i><?= e($amenity) ?></span>
                            <?php endforeach; ?>
                        </div>
                    <?php else: ?>
                        <div class="property-note">The owner has not listed any room amenities yet.</div>
                    <?php endif; ?>
                </section>

                <section id="room-rules" class="property-profile-section property-tab-panel" role="tabpanel" aria-labelledby="room-tab-rules" tabindex="0" hidden>
                    <div class="property-section-heading"><div><span class="section-kicker">Before you visit</span><h2>House rules</h2></div></div>
                    <?php if ($roomRules): ?>
                        <ul class="property-rules-list">
                            <?php foreach ($roomRules as $rule): ?>
                                <li><span class="property-rule-icon"><i class="bi bi-moon-stars" aria-hidden="true"></i></span><span><?= e($rule) ?></span></li>
                            <?php endforeach; ?>
                        </ul>
                    <?php else: ?>
                        <div class="property-note">The owner has not added house rules yet. Contact them to ask for details.</div>
                    <?php endif; ?>
                </section>

                <section id="room-location" class="property-profile-section property-tab-panel" role="tabpanel" aria-labelledby="room-tab-location" tabindex="0" hidden>
                    <div class="property-section-heading"><div><span class="section-kicker">Find this boarding house</span><h2>Location</h2></div></div>
                    <p class="house-profile-location-address"><i class="bi bi-geo-alt" aria-hidden="true"></i><?= e($room['address']) ?></p>
                    <div id="mini-map" class="property-map" aria-label="Map showing the boarding house and campus"></div>
                    <p class="room-profile-map-note"><?= e(format_distance((float) ($room['distance_km'] ?? 0))) ?></p>
                </section>
            </div>

            <?php if (!$hasGuestChat): ?>
            <section class="room-profile-inquiry property-profile-section" id="room-inquiry">
                <div class="property-section-heading"><div><span class="section-kicker">Interested in this room?</span><h2>Send an inquiry</h2></div></div>
                <form method="post" action="<?= rtrim(BASE_URL, '/') ?>/inquiry.php" class="room-profile-inquiry-form">
                    <?= csrf_field() ?>
                    <input type="hidden" name="room_id" value="<?= (int) $room['id'] ?>">
                    <div class="room-profile-inquiry-fields">
                        <div>
                            <label class="form-label" for="room-inquiry-name">Name</label>
                            <input class="form-control" id="room-inquiry-name" name="name" maxlength="100" autocomplete="name" required>
                        </div>
                        <div>
                            <label class="form-label" for="room-inquiry-contact">Contact</label>
                            <input class="form-control" id="room-inquiry-contact" name="contact" maxlength="60" autocomplete="tel" required>
                        </div>
                        <div class="room-profile-inquiry-message">
                            <label class="form-label" for="room-inquiry-message">Message</label>
                            <textarea class="form-control" id="room-inquiry-message" name="message" rows="4" maxlength="2000" required></textarea>
                        </div>
                        <button class="btn btn-primary" type="submit"><i class="bi bi-send me-2" aria-hidden="true"></i>Send inquiry</button>
                    </div>
                </form>
            </section>
            <?php endif; ?>
        </div>

        <aside class="property-profile-sidebar room-profile-sidebar">
            <section class="property-contact-card" aria-labelledby="room-contact-heading">
                <h2 id="room-contact-heading"><i class="bi bi-person-fill" aria-hidden="true"></i>Contact owner</h2>
                <p class="room-profile-owner-name"><?= e($room['house_name']) ?></p>
                <?php if ($phone !== ''): ?>
                    <div class="property-contact-number">
                        <i class="bi bi-telephone" aria-hidden="true"></i>
                        <span><?= e($phone) ?></span>
                        <button class="property-contact-copy" type="button" data-copy-number="<?= e($phone) ?>">
                            <i class="bi bi-copy" aria-hidden="true"></i><span>Copy</span>
                        </button>
                    </div>
                    <span class="property-contact-copy-status" data-copy-status aria-live="polite"></span>
                <?php else: ?>
                    <p class="property-contact-help">No phone number is listed. <?= $hasGuestChat ? 'Use Guest Chat to contact the owner.' : 'Send an inquiry to reach the owner.' ?></p>
                <?php endif; ?>
                <p class="property-contact-help"><?= $hasGuestChat
                    ? 'Questions about this room, viewing times, or house rules? Start a chat using the button in the corner.'
                    : 'Questions? Use the inquiry form below to contact the owner.' ?></p>
                <div class="room-profile-contact-links">
                    <?php if ($facebookLink): ?>
                        <a class="btn btn-outline-primary" href="<?= e($facebookLink) ?>" target="_blank" rel="noopener noreferrer"><i class="bi bi-facebook me-2" aria-hidden="true"></i>Facebook</a>
                    <?php endif; ?>
                    <?php if ($socialLink): ?>
                        <a class="btn btn-outline-primary" href="<?= e($socialLink) ?>" target="_blank" rel="noopener noreferrer"><i class="bi bi-link-45deg me-2" aria-hidden="true"></i><?= e($house['social_label'] ?: 'Social profile') ?></a>
                    <?php endif; ?>
                </div>
                <?php if (!$hasGuestChat): ?>
                    <a class="btn btn-primary w-100" href="#room-inquiry"><i class="bi bi-send me-2" aria-hidden="true"></i>Send inquiry</a>
                <?php endif; ?>
            </section>
        </aside>
    </div>
</main>

<?php if ($galleryPhotos): ?>
    <div class="modal fade" id="roomPhotoModal" tabindex="-1" aria-labelledby="roomPhotoModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content property-photo-modal">
                <div class="modal-header">
                    <h2 class="modal-title h5" id="roomPhotoModalLabel"><?= e($room['room_number']) ?> photos</h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close photos"></button>
                </div>
                <div class="modal-body">
                    <div class="property-photo-grid room-photo-grid">
                        <?php foreach ($galleryPhotos as $photoIndex => $photo): ?>
                            <figure>
                                <button class="property-photo-open" type="button" data-photo-viewer-open="<?= (int) $photoIndex ?>" aria-label="Enlarge <?= e($photo['label']) ?>">
                                    <img src="<?= e($photo['url']) ?>" alt="" loading="lazy">
                                </button>
                                <figcaption><?= e($photo['label']) ?></figcaption>
                            </figure>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        </div>
        <div class="property-photo-lightbox" data-photo-viewer role="dialog" aria-modal="true" aria-label="Enlarged room photos" tabindex="-1" hidden>
            <button class="property-photo-lightbox-close" type="button" data-photo-viewer-close aria-label="Close enlarged photo"><i class="bi bi-x-lg" aria-hidden="true"></i></button>
            <button class="property-photo-lightbox-control property-photo-lightbox-previous" type="button" data-photo-viewer-previous aria-label="Previous photo"><i class="bi bi-chevron-left" aria-hidden="true"></i></button>
            <figure class="property-photo-lightbox-figure">
                <img data-photo-viewer-image src="" alt="">
                <figcaption data-photo-viewer-caption></figcaption>
            </figure>
            <button class="property-photo-lightbox-control property-photo-lightbox-next" type="button" data-photo-viewer-next aria-label="Next photo"><i class="bi bi-chevron-right" aria-hidden="true"></i></button>
            <span class="property-photo-lightbox-count" data-photo-viewer-count aria-live="polite"></span>
        </div>
    </div>
<?php endif; ?>

<?php if (!$hasGuestChat): ?>
    <a class="property-mobile-cta" href="#room-inquiry"><i class="bi bi-chat-dots" aria-hidden="true"></i>Send an inquiry</a>
<?php endif; ?>

<script src="<?= e(rtrim(BASE_URL, '/') . '/assets/js/property-contact.js') ?>" defer></script>

<?php
$chatHouseId = (int) $house['id'];
$chatRoomId = (int) $room['id'];
$chatHouseName = (string) $room['house_name'];
require __DIR__ . '/includes/guest-chat-widget.php';
?>

<script src="https://cdn.jsdelivr.net/npm/leaflet@1.9.4/dist/leaflet.js"></script>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/leaflet@1.9.4/dist/leaflet.css">
<script src="<?= rtrim(BASE_URL, '/') ?>/assets/js/map-markers.js"></script>
<script src="<?= rtrim(BASE_URL, '/') ?>/assets/js/house-profile.js"></script>
<script>
    const campusLat = <?= campus_latitude() ?>;
    const campusLng = <?= campus_longitude() ?>;
    const roomLat = <?= (float) ($house['latitude'] ?? 0) ?>;
    const roomLng = <?= (float) ($house['longitude'] ?? 0) ?>;
    const map = L.map('mini-map');
    const satelliteLayer = L.tileLayer('https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}', {
        attribution: 'Tiles &copy; Esri — Source: Esri, Vantor, Earthstar Geographics, and the GIS User Community'
    }).addTo(map);
    const streetLayer = L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
        attribution: '&copy; OpenStreetMap contributors'
    });
    L.control.layers({
        'Satellite imagery': satelliteLayer,
        'Street map': streetLayer
    }, null, { collapsed: true }).addTo(map);
    L.marker([campusLat, campusLng], {
        icon: createBoardEaseMapIcon('campus'),
        title: <?= json_encode(campus_name(), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>,
        alt: 'Campus location'
    }).addTo(map).bindPopup(<?= json_encode(campus_name(), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>);
    L.marker([roomLat, roomLng], {
        icon: createBoardEaseMapIcon('house'),
        title: <?= json_encode((string) $room['house_name'], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>,
        alt: 'Boarding house location'
    }).addTo(map).bindPopup(<?= json_encode((string) $room['house_name'], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>);
    const roomLocationBounds = L.latLngBounds([[campusLat, campusLng], [roomLat, roomLng]]).pad(0.15);
    let roomMapHasInitialView = false;
    window.addEventListener('house-profile:tabshown', event => {
        if (event.detail.panelId === 'room-location') {
            window.setTimeout(() => {
                map.invalidateSize();
                if (!roomMapHasInitialView) {
                    map.fitBounds(roomLocationBounds, { maxZoom: 16 });
                    roomMapHasInitialView = true;
                }
            }, 0);
        }
    });
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
