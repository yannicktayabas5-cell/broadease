<?php
$pageTitle = 'Page Not Found';
require_once __DIR__ . '/includes/header.php';
?>

<main class="page-section error-page">
    <div class="container">
        <section class="error-card">
            <span class="error-code">404</span>
            <span class="section-kicker">Wrong turn</span>
            <h1>This page isn't here.</h1>
            <p>The link may be outdated, or the page may have moved. Let's help you find your next step.</p>
            <div class="d-flex flex-wrap justify-content-center gap-2">
                <a href="<?= rtrim(BASE_URL, '/') ?>/index.php" class="btn btn-primary"><i class="bi bi-house me-2" aria-hidden="true"></i>Go home</a>
                <a href="<?= rtrim(BASE_URL, '/') ?>/listing.php" class="btn btn-outline-primary">Browse rooms</a>
            </div>
        </section>
    </div>
</main>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
