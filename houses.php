<?php
require_once __DIR__ . '/includes/functions.php';

$pageTitle = 'Find a House';
$search = isset($_GET['q']) && is_string($_GET['q']) ? trim($_GET['q']) : '';
$availability = isset($_GET['availability']) && is_string($_GET['availability'])
    ? $_GET['availability']
    : 'all';
if (!in_array($availability, ['all', 'available'], true)) {
    $availability = 'all';
}

$sql = 'SELECT bh.id, bh.name, bh.description, bh.address, bh.cover_image,
        c.name AS category_name,
        COUNT(r.id) AS room_count,
        SUM(CASE WHEN r.status = "vacant" THEN 1 ELSE 0 END) AS available_room_count,
        MIN(CASE WHEN r.status = "vacant" THEN r.monthly_rate ELSE NULL END) AS starting_rate
    FROM boarding_houses bh
    LEFT JOIN categories c ON c.id = bh.category_id
    LEFT JOIN rooms r ON r.boarding_house_id = bh.id';
$params = [];
if ($search !== '') {
    $sql .= ' WHERE (bh.name LIKE :name_search OR bh.address LIKE :address_search)';
    $params[':name_search'] = '%' . $search . '%';
    $params[':address_search'] = '%' . $search . '%';
}
$sql .= ' GROUP BY bh.id, bh.name, bh.description, bh.address, bh.cover_image, c.name';
if ($availability === 'available') {
    $sql .= ' HAVING available_room_count > 0';
}
$sql .= ' ORDER BY bh.name';
$stmt = db()->prepare($sql);
$stmt->execute($params);
$houses = $stmt->fetchAll();

require_once __DIR__ . '/includes/header.php';
?>

<main class="page-section property-directory-page">
    <div class="container">
        <section class="house-discovery-hero" aria-labelledby="houseDiscoveryTitle">
            <header class="house-discovery-heading">
                <div>
                    <span class="section-kicker">Explore. Stay. Belong.</span>
                    <h1 id="houseDiscoveryTitle">Find a boarding house</h1>
                    <p>Explore places to stay near NEMSU Cantilan Campus.</p>
                </div>
                <a class="house-discovery-room-link" href="<?= rtrim(BASE_URL, '/') ?>/listing.php">
                    <i class="bi bi-door-open" aria-hidden="true"></i>Find a room instead
                </a>
            </header>

            <form class="house-search-panel" method="get" action="houses.php" role="search" aria-label="Search boarding houses">
                <div class="house-search-input">
                    <label class="visually-hidden" for="houseSearch">Search by house name or location</label>
                    <i class="bi bi-search" aria-hidden="true"></i>
                    <input class="form-control" id="houseSearch" type="search" name="q" value="<?= e($search) ?>" placeholder="Search by house name or location">
                </div>
                <div class="house-availability-filter">
                    <label class="visually-hidden" for="houseAvailability">Filter by availability</label>
                    <i class="bi bi-buildings" aria-hidden="true"></i>
                    <select class="form-select" id="houseAvailability" name="availability">
                        <option value="all" <?= $availability === 'all' ? 'selected' : '' ?>>All houses</option>
                        <option value="available" <?= $availability === 'available' ? 'selected' : '' ?>>Vacant rooms available</option>
                    </select>
                </div>
                <button class="btn btn-primary" type="submit">
                    <i class="bi bi-search" aria-hidden="true"></i><span>Search houses</span>
                </button>
            </form>
        </section>

        <div class="property-directory-results">
            <div class="property-results-summary">
                <span class="house-results-count">
                    <i class="bi bi-record-circle-fill" aria-hidden="true"></i>
                    <?= count($houses) ?> <?= count($houses) === 1 ? 'house' : 'houses' ?><?= $availability === 'available' ? ' with vacant rooms' : ' to explore' ?>
                </span>
                <a class="house-map-link" href="<?= rtrim(BASE_URL, '/') ?>/map.php"><i class="bi bi-map" aria-hidden="true"></i>View map</a>
            </div>

            <?php if (!$houses): ?>
                <section class="empty-state">
                    <span class="house-empty-icon"><i class="bi bi-buildings" aria-hidden="true"></i></span>
                    <h2>No houses found</h2>
                    <p>Try a different search or view all boarding houses.</p>
                    <a class="btn btn-primary" href="houses.php">View all houses</a>
                </section>
            <?php else: ?>
                <div class="house-card-grid">
                    <?php foreach ($houses as $house): ?>
                        <?php
                        $cover = basename((string) ($house['cover_image'] ?? ''));
                        $coverPath = __DIR__ . '/uploads/houses/' . $cover;
                        $hasCoverImage = $cover !== '' && is_file($coverPath);
                        $coverUrl = $hasCoverImage
                            ? rtrim(BASE_URL, '/') . '/uploads/houses/' . rawurlencode($cover)
                            : rtrim(BASE_URL, '/') . '/assets/img/placeholder-house.svg';
                        $coverAlt = $hasCoverImage
                            ? (string) $house['name']
                            : 'Illustration placeholder; no photo provided for ' . (string) $house['name'];
                        $availableCount = (int) ($house['available_room_count'] ?? 0);
                        $roomCount = (int) ($house['room_count'] ?? 0);
                        ?>
                        <a class="house-directory-card" href="<?= rtrim(BASE_URL, '/') ?>/house.php?id=<?= (int) $house['id'] ?>">
                            <div class="house-directory-photo">
                                <img src="<?= e($coverUrl) ?>" alt="<?= e($coverAlt) ?>" loading="lazy">
                                <span class="house-policy-label"><i class="bi bi-people-fill" aria-hidden="true"></i><?= e($house['category_name'] ?: 'Guest policy not set') ?></span>
                                <?php if ($availableCount > 0): ?>
                                    <span class="house-availability-badge is-available"><i class="bi bi-check-circle-fill" aria-hidden="true"></i><?= $availableCount ?> <?= $availableCount === 1 ? 'room' : 'rooms' ?> available</span>
                                <?php elseif ($roomCount > 0): ?>
                                    <span class="house-availability-badge is-full"><i class="bi bi-door-closed-fill" aria-hidden="true"></i>Fully occupied</span>
                                <?php else: ?>
                                    <span class="house-availability-badge is-unlisted">No rooms listed</span>
                                <?php endif; ?>
                            </div>
                            <div class="house-directory-copy">
                                <h2><?= e($house['name']) ?></h2>
                                <p class="house-directory-location"><i class="bi bi-geo-alt" aria-hidden="true"></i><?= e($house['address']) ?></p>
                                <span class="house-directory-room-count"><i class="bi bi-door-open" aria-hidden="true"></i><?= $roomCount ?> <?= $roomCount === 1 ? 'room' : 'rooms' ?> listed</span>
                                <div class="house-directory-footer">
                                    <?php if ($availableCount > 0 && $house['starting_rate'] !== null): ?>
                                        <span class="house-directory-price"><span>Rooms from</span><strong><?= format_money((float) $house['starting_rate']) ?><small>/ month</small></strong></span>
                                    <?php else: ?>
                                        <span class="house-directory-price house-directory-price-muted">See listing for rates</span>
                                    <?php endif; ?>
                                    <span class="house-card-action">View details <i class="bi bi-arrow-right" aria-hidden="true"></i></span>
                                </div>
                            </div>
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</main>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
