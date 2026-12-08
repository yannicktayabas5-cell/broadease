<?php
$pageTitle = 'Map';
require_once __DIR__ . '/includes/header.php';
?>

<main class="page-section map-page">
    <div class="container">
        <header class="map-page-heading">
            <div class="map-page-heading-copy">
                <span class="section-kicker">Places around your reference point</span>
                <h1 id="nearbyHousesTitle">Nearby houses</h1>
                <p>Explore boarding houses and their distance from <?= e(campus_name()) ?>.</p>
            </div>
            <a class="map-page-browse-link" href="<?= rtrim(BASE_URL, '/') ?>/listing.php">
                <i class="bi bi-grid" aria-hidden="true"></i>Browse rooms
            </a>
        </header>

        <section class="map-explorer" aria-labelledby="nearbyHousesTitle">
            <div class="map-canvas-panel">
                <div
                    id="map"
                    class="map-wrap"
                    data-campus-lat="<?= e((string) campus_latitude()) ?>"
                    data-campus-lng="<?= e((string) campus_longitude()) ?>"
                    data-campus-name="<?= e(campus_name()) ?>"
                    aria-label="Map showing boarding houses and campus"
                ></div>
                <div class="map-canvas-legend" aria-label="Map legend">
                    <span><i class="bi bi-house-fill map-legend-house" aria-hidden="true"></i>Boarding houses</span>
                    <span><i class="bi bi-mortarboard-fill map-legend-campus" aria-hidden="true"></i><?= e(campus_name()) ?></span>
                </div>
            </div>

            <aside class="map-list-panel" aria-labelledby="mapListingTitle">
                <header class="map-list-heading">
                    <div>
                        <span class="map-list-kicker">Explore nearby</span>
                        <h2 id="mapListingTitle">Boarding houses</h2>
                        <p id="mapHouseCount" aria-live="polite">Loading locations…</p>
                    </div>
                    <label class="visually-hidden" for="mapHouseSort">Sort nearby houses</label>
                    <select class="form-select" id="mapHouseSort">
                        <option value="nearest">Nearest first</option>
                        <option value="rate">Lowest rate</option>
                        <option value="name">Name</option>
                    </select>
                </header>
                <div class="map-house-list" id="mapHouseList" aria-live="polite">
                    <p class="map-list-status">Loading boarding house locations…</p>
                </div>
            </aside>
        </section>
    </div>
</main>

<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/leaflet@1.9.4/dist/leaflet.css">
<script src="https://cdn.jsdelivr.net/npm/leaflet@1.9.4/dist/leaflet.js"></script>
<script src="<?= rtrim(BASE_URL, '/') ?>/assets/js/map-markers.js"></script>
<script>
window.BOARDEASE_HOUSES_API = <?= json_encode(rtrim(BASE_URL, '/') . '/api/houses.php') ?>;
</script>
<script src="<?= rtrim(BASE_URL, '/') ?>/assets/js/map-explorer.js?v=<?= filemtime(__DIR__ . '/assets/js/map-explorer.js') ?>" defer></script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
