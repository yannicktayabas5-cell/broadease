<?php
require_once __DIR__ . '/includes/functions.php';

$houseId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$houseId || $houseId < 1) {
    require __DIR__ . '/404.php';
    exit;
}

$houseStmt = db()->prepare('SELECT bh.*, c.name AS category_name, chat_owner.id AS chat_owner_id
    FROM boarding_houses bh
    LEFT JOIN categories c ON c.id = bh.category_id
    LEFT JOIN users chat_owner ON chat_owner.id = bh.owner_user_id
        AND chat_owner.role = "owner" AND chat_owner.email_verified_at IS NOT NULL
    WHERE bh.id = :id LIMIT 1');
$houseStmt->execute([':id' => $houseId]);
$house = $houseStmt->fetch();
if (!$house) {
    require __DIR__ . '/404.php';
    exit;
}

$roomStmt = db()->prepare('SELECT * FROM rooms
    WHERE boarding_house_id = :house_id
    ORDER BY (status = "vacant") DESC, monthly_rate ASC, room_number ASC');
$roomStmt->execute([':house_id' => $houseId]);
$rooms = $roomStmt->fetchAll();
$availableCount = count(array_filter($rooms, static function (array $room): bool {
    return $room['status'] === 'vacant';
}));
$vacantRooms = array_values(array_filter($rooms, static function (array $room): bool {
    return $room['status'] === 'vacant';
}));
$lowestAvailableRate = $vacantRooms
    ? min(array_map(static fn (array $room): float => (float) $room['monthly_rate'], $vacantRooms))
    : null;
$distanceLabel = format_distance(haversine_km(
    campus_latitude(),
    campus_longitude(),
    (float) $house['latitude'],
    (float) $house['longitude']
));
$propertyAmenities = [];
foreach ($rooms as $room) {
    foreach (get_amenities($room) as $amenity) {
        $propertyAmenities[$amenity] = true;
    }
}
$propertyAmenities = array_keys($propertyAmenities);

$houseCover = basename((string) ($house['cover_image'] ?? ''));
$houseCoverPath = __DIR__ . '/uploads/houses/' . $houseCover;
$houseCoverUrl = $houseCover !== '' && is_file($houseCoverPath)
    ? rtrim(BASE_URL, '/') . '/uploads/houses/' . rawurlencode($houseCover)
    : null;
$roomPhotos = [];
foreach ($rooms as $room) {
    $roomPhotos[(int) $room['id']] = get_room_images((int) $room['id']);
}
$galleryPhotos = $houseCoverUrl
    ? [['url' => $houseCoverUrl, 'label' => 'Boarding house exterior']]
    : [];
$heroPhoto = $galleryPhotos[0] ?? [
    'url' => rtrim(BASE_URL, '/') . '/assets/img/placeholder-room.svg',
    'label' => 'Boarding house photo not yet provided',
];
$rules = preg_split('/\R+/', trim((string) ($house['house_rules'] ?? '')), -1, PREG_SPLIT_NO_EMPTY) ?: [];
$phone = trim((string) ($house['contact_number'] ?? ''));
$directionsUrl = 'https://www.openstreetmap.org/?mlat=' . rawurlencode((string) $house['latitude'])
    . '&mlon=' . rawurlencode((string) $house['longitude'])
    . '#map=16/' . rawurlencode((string) $house['latitude']) . '/' . rawurlencode((string) $house['longitude']);

$pageTitle = (string) $house['name'];
$hasGuestChat = !empty($house['chat_owner_id']);
require_once __DIR__ . '/includes/header.php';
?>

<main class="page-section property-profile-page">
    <div class="container">
        <div class="property-breadcrumb">
            <div class="property-breadcrumb-trail">
                <a href="<?= rtrim(BASE_URL, '/') ?>/houses.php">House listings</a>
                <span aria-hidden="true">/</span>
                <span><?= e($house['name']) ?></span>
            </div>
            <a class="room-back-link" href="<?= rtrim(BASE_URL, '/') ?>/houses.php"><i class="bi bi-arrow-left" aria-hidden="true"></i> Back to house listings</a>
        </div>

        <div class="property-profile-main">
        <div class="property-profile-hero-grid">
            <section class="house-profile-gallery" aria-label="Photo of <?= e($house['name']) ?>">
                <div class="house-profile-gallery-main">
                    <img src="<?= e($heroPhoto['url']) ?>" alt="<?= e($heroPhoto['label'] . ' — ' . $house['name']) ?>" decoding="async">
                    <span class="house-profile-status <?= $availableCount > 0 ? 'is-available' : 'is-unavailable' ?>">
                        <span aria-hidden="true"></span><?= $availableCount > 0 ? 'Available' : (!$rooms ? 'No rooms listed' : 'No vacant rooms') ?>
                    </span>
                </div>
            </section>

            <header class="property-profile-heading">
                <p class="house-profile-distance"><i class="bi bi-geo-alt" aria-hidden="true"></i><?= e($distanceLabel) ?></p>
                <div class="property-title-line">
                    <h1><?= e($house['name']) ?></h1>
                    <span class="house-policy-label"><?= e($house['category_name'] ?: 'Guest policy not set') ?></span>
                </div>
                <div class="house-profile-availability">
                    <i class="bi bi-door-open" aria-hidden="true"></i>
                    <?php if ($rooms): ?>
                        <?= $availableCount ?> of <?= count($rooms) ?> <?= $availableCount === 1 ? 'room is' : 'rooms are' ?> available
                    <?php else: ?>
                        No rooms listed yet
                    <?php endif; ?>
                </div>
                <div class="house-profile-price">
                    <?php if ($lowestAvailableRate !== null): ?>
                        <strong><?= format_money($lowestAvailableRate) ?></strong><span>/ month</span>
                        <small>Lowest available rate</small>
                    <?php elseif ($rooms): ?>
                        <strong>Currently full</strong>
                        <small>Ask the owner about future availability</small>
                    <?php else: ?>
                        <strong>No rates listed</strong>
                        <small>Contact the owner for details</small>
                    <?php endif; ?>
                </div>
                <?php if ($propertyAmenities): ?>
                    <div class="house-profile-highlight-amenities" aria-label="Some listed room amenities">
                        <?php foreach (array_slice($propertyAmenities, 0, 3) as $amenity): ?>
                            <?php
                            $amenityLower = strtolower($amenity);
                            $amenityIcon = str_contains($amenityLower, 'wifi') ? 'bi-wifi'
                                : (str_contains($amenityLower, 'water') || str_contains($amenityLower, 'electric') ? 'bi-droplet'
                                    : (str_contains($amenityLower, 'air') ? 'bi-snow'
                                        : (str_contains($amenityLower, 'cook') ? 'bi-fire'
                                            : (str_contains($amenityLower, 'cr') ? 'bi-droplet-half' : 'bi-check2-circle'))));
                            ?>
                            <span><i class="bi <?= e($amenityIcon) ?>" aria-hidden="true"></i><?= e($amenity) ?></span>
                        <?php endforeach; ?>
                    </div>
                    <small class="house-profile-amenity-note">Amenities vary by room</small>
                <?php endif; ?>
            </header>
        </div>

        <nav class="property-section-nav" role="tablist" aria-label="House profile sections">
            <button id="tab-overview" type="button" role="tab" aria-controls="overview" aria-selected="true" tabindex="0"><i class="bi bi-house" aria-hidden="true"></i>Overview</button>
            <button id="tab-amenities" type="button" role="tab" aria-controls="property-amenities" aria-selected="false" tabindex="-1"><i class="bi bi-ui-checks-grid" aria-hidden="true"></i>Amenities</button>
            <button id="tab-rooms" type="button" role="tab" aria-controls="property-rooms" aria-selected="false" tabindex="-1"><i class="bi bi-door-open" aria-hidden="true"></i>Rooms</button>
            <button id="tab-rules" type="button" role="tab" aria-controls="house-rules" aria-selected="false" tabindex="-1"><i class="bi bi-shield-check" aria-hidden="true"></i>House rules</button>
            <button id="tab-location" type="button" role="tab" aria-controls="property-map" aria-selected="false" tabindex="-1"><i class="bi bi-geo-alt" aria-hidden="true"></i>Location</button>
        </nav>

        <div class="property-profile-content">
                <section id="overview" class="property-overview-section property-tab-panel" role="tabpanel" aria-labelledby="tab-overview" tabindex="0">
                    <div class="property-overview-copy">
                        <span class="section-kicker">Get to know the property</span>
                        <h2>About this house</h2>
                        <p><?= nl2br(e((string) ($house['description'] ?: 'More information about this boarding house will be added soon.'))) ?></p>
                    </div>
                    <div class="property-overview-quickfacts">
                        <h3>At a glance</h3>
                        <div>
                            <i class="bi bi-people" aria-hidden="true"></i>
                            <span><small>Guest policy</small><strong><?= e($house['category_name'] ?: 'Not specified') ?></strong></span>
                        </div>
                        <div>
                            <i class="bi bi-door-open" aria-hidden="true"></i>
                            <span><small>Availability</small><strong><?= $availableCount ?> of <?= count($rooms) ?> rooms</strong></span>
                        </div>
                        <div>
                            <i class="bi bi-cash-coin" aria-hidden="true"></i>
                            <span><small>Lowest available</small><strong><?= $lowestAvailableRate !== null ? format_money($lowestAvailableRate) . ' / month' : 'Not available' ?></strong></span>
                        </div>
                    </div>
                </section>

                <section id="property-amenities" class="property-profile-section property-tab-panel" role="tabpanel" aria-labelledby="tab-amenities" tabindex="0" hidden>
                    <div class="property-section-heading">
                        <div><span class="section-kicker">Details vary by room</span><h2>Room amenities</h2></div>
                    </div>
                    <?php if ($propertyAmenities): ?>
                        <p class="house-profile-section-note">Amenities listed on one or more rooms at this property.</p>
                        <div class="property-amenities-list">
                            <?php foreach ($propertyAmenities as $amenity): ?>
                                <span><i class="bi bi-check-circle-fill" aria-hidden="true"></i><?= e($amenity) ?></span>
                            <?php endforeach; ?>
                        </div>
                    <?php else: ?>
                        <div class="property-note">The owner has not listed room amenities yet.</div>
                    <?php endif; ?>
                </section>

                <section id="house-rules" class="property-profile-section property-tab-panel" role="tabpanel" aria-labelledby="tab-rules" tabindex="0" hidden>
                    <div class="property-section-heading">
                        <div><span class="section-kicker">Before you visit</span><h2>House rules</h2></div>
                    </div>
                    <?php if ($rules): ?>
                        <ul class="property-rules-list">
                            <?php foreach ($rules as $rule): ?>
                                <li><span class="property-rule-icon"><i class="bi bi-moon-stars" aria-hidden="true"></i></span><span><?= e($rule) ?></span></li>
                            <?php endforeach; ?>
                        </ul>
                    <?php else: ?>
                        <div class="property-note">The owner has not added house rules yet. Contact them to ask for details.</div>
                    <?php endif; ?>
                </section>

                <section id="property-rooms" class="property-profile-section property-tab-panel" role="tabpanel" aria-labelledby="tab-rooms" tabindex="0" hidden>
                    <div class="property-section-heading">
                        <div><span class="section-kicker"><?= $availableCount ?> <?= $availableCount === 1 ? 'available room' : 'available rooms' ?></span><h2>Rooms at this property</h2></div>
                        <div class="property-room-actions">
                            <?php if ($availableCount > 0): ?>
                                <a class="text-link" href="<?= rtrim(BASE_URL, '/') ?>/listing.php?q=<?= rawurlencode((string) $house['name']) ?>">Find a room <i class="bi bi-arrow-right" aria-hidden="true"></i></a>
                            <?php endif; ?>
                            <?php if (count($rooms) > 1): ?>
                                <div class="property-room-carousel-controls" role="group" aria-label="Browse rooms">
                                    <button class="property-room-carousel-control" type="button" data-room-prev aria-label="Previous rooms" aria-controls="property-room-track" disabled><i class="bi bi-arrow-left" aria-hidden="true"></i></button>
                                    <button class="property-room-carousel-control" type="button" data-room-next aria-label="Next rooms" aria-controls="property-room-track" disabled><i class="bi bi-arrow-right" aria-hidden="true"></i></button>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <?php if (!$rooms): ?>
                        <div class="property-note">No rooms have been listed for this boarding house yet.</div>
                    <?php else: ?>
                        <div class="property-room-carousel" role="region" aria-roledescription="carousel" aria-label="Rooms at this property">
                            <div id="property-room-track" class="property-room-grid" role="list" aria-label="Room options" tabindex="0">
                                <?php foreach ($rooms as $room): ?>
                                    <?php
                                    $images = $roomPhotos[(int) $room['id']] ?? [];
                                    $roomImage = $images[0]['file_name'] ?? null;
                                    $roomImageUrl = $roomImage
                                        ? rtrim(BASE_URL, '/') . '/uploads/rooms/' . rawurlencode((string) $roomImage)
                                        : ($houseCoverUrl ?? rtrim(BASE_URL, '/') . '/assets/img/placeholder-room.svg');
                                    $amenities = get_amenities($room);
                                    ?>
                                    <article class="property-room-card" role="listitem">
                                        <a class="property-room-photo" href="<?= rtrim(BASE_URL, '/') ?>/room.php?id=<?= (int) $room['id'] ?>">
                                            <img src="<?= e($roomImageUrl) ?>" alt="<?= e('Room ' . $room['room_number']) ?>" loading="lazy">
                                        </a>
                                        <div class="property-room-copy">
                                            <div class="property-room-label-line">
                                                <span><?= e(ucfirst((string) $room['room_type'])) ?> · Room <?= e((string) $room['room_number']) ?></span>
                                                <span class="house-availability-badge <?= $room['status'] === 'vacant' ? 'is-available' : 'is-full' ?>"><?= $room['status'] === 'vacant' ? 'Available' : 'Occupied' ?></span>
                                            </div>
                                            <p class="property-room-price"><?= format_money((float) $room['monthly_rate']) ?><small>/month</small></p>
                                            <p class="property-room-capacity"><i class="bi bi-people-fill" aria-hidden="true"></i> Capacity <?= (int) $room['capacity'] ?></p>
                                            <?php if ($amenities): ?>
                                                <div class="property-room-amenities">
                                                    <?php foreach (array_slice($amenities, 0, 3) as $amenity): ?>
                                                        <span><i class="bi bi-check2" aria-hidden="true"></i><?= e($amenity) ?></span>
                                                    <?php endforeach; ?>
                                                </div>
                                            <?php endif; ?>
                                            <a class="btn btn-outline-primary w-100" href="<?= rtrim(BASE_URL, '/') ?>/room.php?id=<?= (int) $room['id'] ?>">View room</a>
                                        </div>
                                    </article>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    <?php endif; ?>
                </section>

                <section id="property-map" class="property-profile-section property-tab-panel" role="tabpanel" aria-labelledby="tab-location" tabindex="0" hidden>
                    <div class="property-section-heading">
                        <div><span class="section-kicker">Find your way</span><h2>Location</h2></div>
                        <a class="text-link" href="<?= e($directionsUrl) ?>" target="_blank" rel="noopener noreferrer">Get directions <i class="bi bi-arrow-up-right" aria-hidden="true"></i></a>
                    </div>
                    <p class="house-profile-location-address"><i class="bi bi-geo-alt" aria-hidden="true"></i><?= e($house['address']) ?></p>
                    <div class="property-map-card">
                        <div id="propertyMap" class="property-map" role="application" aria-label="Map showing <?= e($house['name']) ?>"></div>
                        <div class="property-map-caption">
                            <span><?= e($distanceLabel) ?> from <?= e(campus_name()) ?></span>
                            <a class="btn btn-outline-primary btn-sm" href="<?= e($directionsUrl) ?>" target="_blank" rel="noopener noreferrer">View on map <i class="bi bi-arrow-right ms-1" aria-hidden="true"></i></a>
                        </div>
                    </div>
                </section>
        </div>
        </div>
        <aside class="property-profile-sidebar">
                <section class="property-contact-card">
                    <h2><i class="bi bi-person" aria-hidden="true"></i>Contact owner</h2>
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
                        ? 'Questions about availability, viewing times, or house rules? Start a chat using the button in the corner.'
                        : 'Questions? Use the inquiry form below to contact the owner.' ?></p>
                    <?php $facebookLink = safe_external_url($house['facebook_url'] ?? null); ?>
                    <?php if ($facebookLink): ?>
                        <a class="btn btn-outline-primary" href="<?= e($facebookLink) ?>" target="_blank" rel="noopener noreferrer"><i class="bi bi-facebook me-2" aria-hidden="true"></i>Facebook</a>
                    <?php endif; ?>
                    <?php $socialLink = safe_external_url($house['social_url'] ?? null); ?>
                    <?php if ($socialLink): ?>
                        <a class="btn btn-outline-primary" href="<?= e($socialLink) ?>" target="_blank" rel="noopener noreferrer"><i class="bi bi-link-45deg me-2" aria-hidden="true"></i><?= e($house['social_label'] ?: 'Social profile') ?></a>
                    <?php endif; ?>
                </section>

                <?php if (!$hasGuestChat): ?>
                <section id="inquiry-form" class="property-inquiry-card">
                    <div class="property-inquiry-intro">
                        <h2><i class="bi bi-envelope" aria-hidden="true"></i>Send an inquiry</h2>
                        <p>Ask about a room, availability, or a visit. Do not include payment information.</p>
                    </div>
                    <?php if ($rooms): ?>
                        <form class="property-inquiry-form" method="post" action="<?= rtrim(BASE_URL, '/') ?>/inquiry.php">
                            <?= csrf_field() ?>
                            <input type="hidden" name="house_id" value="<?= (int) $house['id'] ?>">
                            <div>
                                <label class="form-label" for="inquiry-room">Room of interest</label>
                                <select class="form-select" id="inquiry-room" name="room_id" required>
                                    <option value="">Choose a room</option>
                                    <?php foreach ($rooms as $room): ?>
                                        <option value="<?= (int) $room['id'] ?>"><?= e(ucfirst((string) $room['room_type']) . ' · Room ' . $room['room_number'] . ' · ' . format_money((float) $room['monthly_rate']) . ' / month · ' . ucfirst((string) $room['status'])) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="property-inquiry-fields">
                                <div>
                                    <label class="form-label" for="inquiry-name">Your name</label>
                                    <input class="form-control" id="inquiry-name" name="name" maxlength="100" autocomplete="name" required>
                                </div>
                                <div>
                                    <label class="form-label" for="inquiry-contact">Contact number</label>
                                    <input class="form-control" id="inquiry-contact" name="contact" maxlength="60" autocomplete="tel" required>
                                </div>
                            </div>
                            <div>
                                <label class="form-label" for="inquiry-message">Your message</label>
                                <textarea class="form-control" id="inquiry-message" name="message" rows="4" maxlength="2000" placeholder="Hello, I am interested in this boarding house..." required></textarea>
                            </div>
                            <button class="btn btn-primary w-100" type="submit"><i class="bi bi-send me-2" aria-hidden="true"></i>Send inquiry</button>
                        </form>
                    <?php else: ?>
                        <div class="property-note">This property has no rooms to select for an inquiry yet. Contact the owner directly if their number is listed.</div>
                    <?php endif; ?>
                </section>
                <?php endif; ?>
        </aside>
    </div>

</main>


<?php if (!$hasGuestChat): ?>
    <a class="property-mobile-cta" href="#inquiry-form"><i class="bi bi-chat-dots" aria-hidden="true"></i>Send an inquiry</a>
<?php endif; ?>

<script src="<?= rtrim(BASE_URL, '/') ?>/assets/js/property-contact.js?v=<?= filemtime(__DIR__ . '/assets/js/property-contact.js') ?>" defer></script>

<?php
$chatHouseId = (int) $house['id'];
$chatRoomId = 0;
$chatHouseName = (string) $house['name'];
require __DIR__ . '/includes/guest-chat-widget.php';
?>

<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/leaflet@1.9.4/dist/leaflet.css">
<script src="https://cdn.jsdelivr.net/npm/leaflet@1.9.4/dist/leaflet.js"></script>
<script src="<?= rtrim(BASE_URL, '/') ?>/assets/js/map-markers.js?v=<?= filemtime(__DIR__ . '/assets/js/map-markers.js') ?>"></script>
<script src="<?= rtrim(BASE_URL, '/') ?>/assets/js/house-profile.js?v=<?= filemtime(__DIR__ . '/assets/js/house-profile.js') ?>"></script>
<script>
    const propertyLat = <?= json_encode((float) $house['latitude']) ?>;
    const propertyLng = <?= json_encode((float) $house['longitude']) ?>;
    const propertyName = <?= json_encode((string) $house['name'], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
    const propertyMap = L.map('propertyMap').setView([propertyLat, propertyLng], 16);
    const satelliteLayer = L.tileLayer('https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}', {
        attribution: 'Tiles &copy; Esri — Source: Esri, Vantor, Earthstar Geographics, and the GIS User Community'
    }).addTo(propertyMap);
    const streetLayer = L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
        attribution: '&copy; OpenStreetMap contributors'
    });
    L.control.layers({
        'Street map': streetLayer,
        'Satellite imagery': satelliteLayer
    }, null, { collapsed: true }).addTo(propertyMap);
    L.marker([propertyLat, propertyLng], {
        icon: createBoardEaseMapIcon('house'),
        title: propertyName,
        alt: 'Boarding house location'
    }).addTo(propertyMap).bindPopup(propertyName);

    window.addEventListener('house-profile:tabshown', event => {
        if (event.detail.panelId === 'property-map') {
            window.setTimeout(() => propertyMap.invalidateSize(), 100);
        }
    });

    const inquirySection = document.getElementById('inquiry-form');
    const mobileInquiryAction = document.querySelector('.property-mobile-cta');
    if (inquirySection && mobileInquiryAction && 'IntersectionObserver' in window) {
        new IntersectionObserver(([entry]) => {
            mobileInquiryAction.classList.toggle('is-hidden', entry.isIntersecting);
        }, { threshold: 0.15 }).observe(inquirySection);
    }
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
