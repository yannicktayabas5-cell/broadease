<?php
require_once __DIR__ . '/includes/functions.php';

$pageTitle = 'Find a Room';
$searchQuery = isset($_GET['q']) && is_string($_GET['q']) ? trim($_GET['q']) : '';

$selectedAmenities = [];
if (isset($_GET['amenities'])) {
    $amenityValues = (array) $_GET['amenities'];
    foreach ($amenityValues as $amenity) {
        $value = is_string($amenity) ? trim($amenity) : '';
        if ($value !== '') {
            $selectedAmenities[] = $value;
        }
    }
}

$filters = [
    'category_id' => $_GET['category_id'] ?? '',
    'room_type' => $_GET['room_type'] ?? '',
    'min_price' => $_GET['min_price'] ?? '',
    'max_price' => $_GET['max_price'] ?? '',
    'q' => $searchQuery,
    'amenities' => $selectedAmenities,
];

$activeFilterCount = count($selectedAmenities);
foreach (['category_id', 'room_type', 'min_price', 'max_price'] as $filterKey) {
    if (!empty($filters[$filterKey])) {
        $activeFilterCount++;
    }
}

$sql = 'SELECT r.*, bh.name AS house_name, bh.address, bh.latitude, bh.longitude, bh.cover_image AS house_cover_image, c.name AS category_name
    FROM rooms r
    JOIN boarding_houses bh ON bh.id = r.boarding_house_id
    LEFT JOIN categories c ON c.id = bh.category_id
    WHERE r.status = "vacant"';

$params = [];

if (!empty($filters['q'])) {
    $sql .= ' AND (bh.name LIKE :q OR r.room_type LIKE :q OR r.room_number LIKE :q)';
    $params[':q'] = '%' . $filters['q'] . '%';
}
if (!empty($filters['category_id'])) {
    $sql .= ' AND bh.category_id = :category_id';
    $params[':category_id'] = (int) $filters['category_id'];
}
if (!empty($filters['room_type'])) {
    $sql .= ' AND r.room_type = :room_type';
    $params[':room_type'] = $filters['room_type'];
}
if (!empty($filters['min_price'])) {
    $sql .= ' AND r.monthly_rate >= :min_price';
    $params[':min_price'] = (float) $filters['min_price'];
}
if (!empty($filters['max_price'])) {
    $sql .= ' AND r.monthly_rate <= :max_price';
    $params[':max_price'] = (float) $filters['max_price'];
}
$sort = $_GET['sort'] ?? 'price_asc';

$stmt = db()->prepare($sql . ' ORDER BY r.monthly_rate ASC');
$stmt->execute($params);
$rooms = $stmt->fetchAll();

foreach ($rooms as &$room) {
    $room['distance_km'] = haversine_km(campus_latitude(), campus_longitude(), (float) ($room['latitude'] ?? 0), (float) ($room['longitude'] ?? 0));
}
unset($room);

if (!empty($selectedAmenities)) {
    $rooms = array_values(array_filter($rooms, function (array $room) use ($selectedAmenities): bool {
        foreach ($selectedAmenities as $amenity) {
            if ((int) ($room[$amenity] ?? 0) !== 1) {
                return false;
            }
        }
        return true;
    }));
}

if ($sort === 'price_desc') {
    usort($rooms, function (array $a, array $b): int {
        return (float) $b['monthly_rate'] <=> (float) $a['monthly_rate'];
    });
} elseif ($sort === 'nearest') {
    usort($rooms, function (array $a, array $b): int {
        return (float) ($a['distance_km'] ?? 0) <=> (float) ($b['distance_km'] ?? 0);
    });
} else {
    usort($rooms, function (array $a, array $b): int {
        return (float) $a['monthly_rate'] <=> (float) $b['monthly_rate'];
    });
}

$categories = get_categories();
require_once __DIR__ . '/includes/header.php';
?>

<main class="page-section listing-page">
    <div class="container">
        <div class="row g-4">
            <aside class="col-lg-3">
                <button class="btn btn-outline-primary filter-trigger d-lg-none w-100 mb-3" type="button" data-bs-toggle="offcanvas" data-bs-target="#listingFilters" aria-controls="listingFilters">
                    <i class="bi bi-sliders me-2" aria-hidden="true"></i>Filters
                    <?php if ($activeFilterCount > 0): ?>
                        <span class="filter-count"><?= $activeFilterCount ?></span>
                    <?php endif; ?>
                </button>
                <div class="offcanvas-lg offcanvas-start filter-offcanvas" tabindex="-1" id="listingFilters" aria-labelledby="listingFiltersLabel">
                    <div class="offcanvas-header d-lg-none">
                        <h2 class="offcanvas-title h5" id="listingFiltersLabel">Filter rooms</h2>
                        <button type="button" class="btn-close" data-bs-dismiss="offcanvas" data-bs-target="#listingFilters" aria-label="Close filters"></button>
                    </div>
                    <div class="offcanvas-body p-0">
                    <div class="sidebar listing-filter-panel p-3">
                    <h2 class="h5 mb-1 d-none d-lg-flex listing-filter-title"><i class="bi bi-sliders2" aria-hidden="true"></i>Find your fit</h2>
                    <p class="filter-intro d-none d-lg-block">Choose what matters. Results match all selections.</p>
                    <form method="get" action="listing.php">
                        <?php if ($searchQuery !== ''): ?>
                            <input type="hidden" name="q" value="<?= e($searchQuery) ?>">
                        <?php endif; ?>
                        <?php if (isset($_GET['sort']) && is_string($_GET['sort']) && $_GET['sort'] !== ''): ?>
                            <input type="hidden" name="sort" value="<?= e($_GET['sort']) ?>">
                        <?php endif; ?>
                        <p class="filter-intro d-lg-none">Choose what matters. Results match all selections.</p>
                        <fieldset class="filter-group">
                            <legend class="filter-group-title">Who can stay?</legend>
                            <label class="visually-hidden" for="category_id">Guest policy</label>
                            <select class="form-select" id="category_id" name="category_id">
                                <option value="">Any guest policy</option>
                                <?php foreach ($categories as $category): ?>
                                    <option value="<?= (int) $category['id'] ?>" <?= ($filters['category_id'] == $category['id']) ? 'selected' : '' ?>><?= e($category['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </fieldset>
                        <fieldset class="filter-group">
                            <legend class="filter-group-title">Room setup</legend>
                            <label class="visually-hidden" for="room_type">Choose room setup</label>
                            <select class="form-select" id="room_type" name="room_type">
                                <option value="">Any room setup</option>
                                <option value="bedspace" <?= ($filters['room_type'] === 'bedspace') ? 'selected' : '' ?>>Bedspace</option>
                                <option value="shared" <?= ($filters['room_type'] === 'shared') ? 'selected' : '' ?>>Shared</option>
                                <option value="solo" <?= ($filters['room_type'] === 'solo') ? 'selected' : '' ?>>Solo</option>
                                <option value="studio" <?= ($filters['room_type'] === 'studio') ? 'selected' : '' ?>>Studio</option>
                            </select>
                        </fieldset>
                        <fieldset class="filter-group">
                            <legend class="filter-group-title">Monthly budget</legend>
                            <div class="filter-price-grid">
                                <div class="filter-price-field">
                                    <label for="min_price">From</label>
                                    <div class="input-group">
                                        <span class="input-group-text" aria-hidden="true">₱</span>
                                        <input type="number" class="form-control" id="min_price" name="min_price" min="0" step="any" inputmode="decimal" value="<?= e($filters['min_price']) ?>" aria-label="Minimum monthly budget in pesos">
                                    </div>
                                </div>
                                <div class="filter-price-field">
                                    <label for="max_price">To</label>
                                    <div class="input-group">
                                        <span class="input-group-text" aria-hidden="true">₱</span>
                                        <input type="number" class="form-control" id="max_price" name="max_price" min="0" step="any" inputmode="decimal" value="<?= e($filters['max_price']) ?>" aria-label="Maximum monthly budget in pesos">
                                    </div>
                                </div>
                            </div>
                        </fieldset>
                        <fieldset class="filter-group filter-amenity-group">
                            <legend class="filter-group-title">Must-have amenities</legend>
                            <div class="filter-options">
                                <?php foreach (build_room_filter_options()['amenities'] as $amenity => $label): ?>
                                    <label class="filter-option<?= in_array($amenity, $selectedAmenities, true) ? ' is-selected' : '' ?>" for="amenity_<?= e($amenity) ?>">
                                        <input class="form-check-input" type="checkbox" id="amenity_<?= e($amenity) ?>" name="amenities[]" value="<?= e($amenity) ?>" <?= in_array($amenity, $selectedAmenities, true) ? 'checked' : '' ?>>
                                        <span><?= e($label) ?></span>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                        </fieldset>
                        <div class="filter-actions">
                            <button type="submit" class="btn btn-primary">Show <?= count($rooms) ?> <?= count($rooms) === 1 ? 'room' : 'rooms' ?></button>
                            <a href="listing.php" class="btn btn-outline-secondary">Clear all</a>
                        </div>
                    </form>
                    </div>
                    </div>
                </div>
            </aside>

            <section class="col-lg-9 listing-main" aria-labelledby="availableRoomsTitle">
                <header class="listing-heading mb-4">
                    <div class="listing-heading-top">
                        <div>
                            <span class="section-kicker">Your next room</span>
                            <h1 class="section-heading mb-1" id="availableRoomsTitle">Available rooms</h1>
                            <p class="text-muted mb-0"><?= count($rooms) ?> <?= count($rooms) === 1 ? 'room' : 'rooms' ?> to explore</p>
                        </div>
                    </div>
                    <div class="listing-toolbar">
                        <form method="get" action="listing.php" class="listing-search-form" role="search" aria-label="Search room listings">
                            <?php foreach (['category_id', 'room_type', 'min_price', 'max_price'] as $key): ?>
                                <?php if (isset($filters[$key]) && is_scalar($filters[$key]) && (string) $filters[$key] !== ''): ?>
                                    <input type="hidden" name="<?= e($key) ?>" value="<?= e((string) $filters[$key]) ?>">
                                <?php endif; ?>
                            <?php endforeach; ?>
                            <?php if (isset($_GET['sort']) && is_string($_GET['sort']) && $_GET['sort'] !== ''): ?>
                                <input type="hidden" name="sort" value="<?= e($_GET['sort']) ?>">
                            <?php endif; ?>
                            <?php foreach ($selectedAmenities as $amenity): ?>
                                <input type="hidden" name="amenities[]" value="<?= e($amenity) ?>">
                            <?php endforeach; ?>
                            <label class="visually-hidden" for="listingSearch">Search house name, room type, or room number</label>
                            <div class="input-group">
                                <span class="input-group-text" aria-hidden="true"><i class="bi bi-search"></i></span>
                                <input type="search" class="form-control" id="listingSearch" name="q" value="<?= e($searchQuery) ?>" placeholder="Search house, room type, or room number">
                                <button class="btn btn-primary" type="submit">Search</button>
                            </div>
                        </form>
                        <form method="get" class="d-flex gap-2 align-items-center listing-sort">
                            <?php foreach (['category_id', 'room_type', 'min_price', 'max_price'] as $key): ?>
                                <?php if (isset($filters[$key]) && is_scalar($filters[$key]) && (string) $filters[$key] !== ''): ?>
                                    <input type="hidden" name="<?= e($key) ?>" value="<?= e((string) $filters[$key]) ?>">
                                <?php endif; ?>
                            <?php endforeach; ?>
                            <?php if ($searchQuery !== ''): ?>
                                <input type="hidden" name="q" value="<?= e($searchQuery) ?>">
                            <?php endif; ?>
                            <?php if (!empty($selectedAmenities)): ?>
                                <?php foreach ($selectedAmenities as $amenity): ?>
                                    <input type="hidden" name="amenities[]" value="<?= e($amenity) ?>">
                                <?php endforeach; ?>
                            <?php endif; ?>
                            <label for="sort" class="visually-hidden">Sort</label>
                            <select class="form-select" id="sort" name="sort" aria-label="Sort rooms">
                                <?php
                                $selectedSort = $_GET['sort'] ?? 'price_asc';
                                $sortOptions = [
                                    'price_asc' => 'Price: low to high',
                                    'price_desc' => 'Price: high to low',
                                    'nearest' => 'Nearest to reference place',
                                ];
                                foreach ($sortOptions as $value => $label): ?>
                                    <option value="<?= e($value) ?>" <?= $selectedSort === $value ? 'selected' : '' ?>><?= e($label) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <button class="btn btn-outline-primary" type="submit">Sort</button>
                        </form>
                    </div>
                </header>

                <?php if (empty($rooms)): ?>
                    <div class="card p-5 text-center">
                        <h4>No rooms found</h4>
                        <p class="text-muted mb-3">Try changing the filters or clearing them.</p>
                        <a href="listing.php" class="btn btn-primary">Clear filters</a>
                    </div>
                <?php else: ?>
                    <div class="listing-room-results">
                        <?php foreach ($rooms as $room): ?>
                            <?php
                            $cover = get_cover_image_for_room((int) $room['id']);
                            $houseCover = basename((string) ($room['house_cover_image'] ?? ''));
                            $houseCoverPath = __DIR__ . '/uploads/houses/' . $houseCover;
                            $hasListingPhoto = (bool) $cover || ($houseCover !== '' && is_file($houseCoverPath));
                            if (!$cover && $houseCover !== '' && is_file($houseCoverPath)) {
                                $coverUrl = rtrim(BASE_URL, '/') . '/uploads/houses/' . rawurlencode($houseCover);
                            } else {
                                $coverUrl = $cover ? rtrim(BASE_URL, '/') . '/uploads/rooms/' . rawurlencode($cover) : rtrim(BASE_URL, '/') . '/assets/img/placeholder-room.svg';
                            }
                            ?>
                            <a class="listing-room-card" href="room.php?id=<?= (int) $room['id'] ?>" aria-label="View <?= e($room['house_name']) ?> room <?= e($room['room_number']) ?> details">
                                <span class="listing-room-photo">
                                    <img src="<?= e($coverUrl) ?>" class="<?= $hasListingPhoto ? '' : 'listing-room-placeholder' ?>" alt="<?= $hasListingPhoto ? e($room['house_name']) : 'Room photo not yet provided' ?>" loading="lazy">
                                    <span class="listing-room-availability"><span aria-hidden="true"></span> Available now</span>
                                </span>
                                <div class="listing-room-content">
                                    <div class="listing-room-badges">
                                        <span class="listing-room-category"><?= e($room['category_name'] ?: 'General') ?></span>
                                        <span class="room-type"><?= e($room['room_type']) ?></span>
                                    </div>
                                    <div class="listing-room-title-row">
                                        <h2><?= e($room['house_name']) ?> - <?= e($room['room_number']) ?></h2>
                                    </div>
                                    <div class="listing-room-location">
                                        <i class="bi bi-geo-alt" aria-hidden="true"></i>
                                        <span><?= e($room['address']) ?></span>
                                    </div>
                                    <div class="listing-room-footer">
                                        <div class="listing-room-price">
                                            <span class="listing-room-price-label">Monthly rate</span>
                                            <span class="listing-room-price-value"><?= format_money((float) $room['monthly_rate']) ?><span>/ mo</span></span>
                                        </div>
                                        <span class="listing-room-link" aria-hidden="true"><span>View room</span><i class="bi bi-arrow-up-right"></i></span>
                                    </div>
                                </div>
                            </a>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </section>
        </div>
    </div>
</main>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
