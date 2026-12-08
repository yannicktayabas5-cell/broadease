<?php
require_once __DIR__ . '/includes/functions.php';

$pageTitle = 'Home';
$heroImage = site_hero_image_url();
$heroEyebrow = site_setting('hero_eyebrow', 'Boarding houses in ' . campus_name());
$heroTitle = site_setting('hero_title', 'Welcome to BoardEase');
$heroDescription = site_setting('hero_description', 'Find a comfortable place to call home near ' . campus_name() . '.');

require_once __DIR__ . '/includes/header.php';
?>

<?php if ($heroImage): ?>
    <style>.home-page .hero { --hero-image: url("<?= e($heroImage) ?>"); }</style>
<?php endif; ?>
<main class="home-page">
    <section class="hero homepage-hero" aria-labelledby="home-title">
        <div class="container">
            <div class="homepage-hero-copy">
                <p class="hero-eyebrow"><span aria-hidden="true"></span><?= e($heroEyebrow) ?></p>
                <h1 id="home-title"><?= e($heroTitle) ?></h1>
                <p class="lead"><?= e($heroDescription) ?></p>
                <div class="hero-actions">
                    <a class="btn homepage-primary-cta" href="<?= rtrim(BASE_URL, '/') ?>/listing.php">
                        Find a room <i class="bi bi-arrow-right" aria-hidden="true"></i>
                    </a>
                </div>
            </div>
        </div>
    </section>
</main>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
