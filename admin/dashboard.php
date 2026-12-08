<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_login();
if (!in_array(current_user()['role'] ?? null, ['admin', 'owner'], true)) {
    set_flash('danger', 'You do not have access to this workspace.');
    redirect('login.php');
}

$pageTitle = is_admin() ? 'Admin Dashboard' : 'Owner Dashboard';
require_once __DIR__ . '/../includes/header.php';
if (is_admin()):
    $adminStats = [
        ['Owner accounts', (int) db()->query('SELECT COUNT(*) FROM users WHERE role = "owner"')->fetchColumn(), 'Registered on BoardEase', 'bi-person-badge'],
        ['Verified owners', (int) db()->query('SELECT COUNT(*) FROM users WHERE role = "owner" AND email_verified_at IS NOT NULL')->fetchColumn(), 'Eligible for house assignment', 'bi-patch-check'],
        ['Boarding houses', (int) db()->query('SELECT COUNT(*) FROM boarding_houses')->fetchColumn(), 'Across the platform', 'bi-buildings'],
        ['Unassigned houses', (int) db()->query('SELECT COUNT(*) FROM boarding_houses WHERE owner_user_id IS NULL')->fetchColumn(), 'Need a verified owner', 'bi-house-exclamation'],
    ];
    $unassignedHouses = db()->query('SELECT bh.name, bh.address, c.name AS category_name
        FROM boarding_houses bh
        LEFT JOIN categories c ON c.id = bh.category_id
        WHERE bh.owner_user_id IS NULL
        ORDER BY bh.name
        LIMIT 5')->fetchAll();
?>
<main class="page-section admin-dashboard-page">
    <div class="container">
        <header class="admin-page-heading">
            <div>
                <span class="section-kicker">Platform administration</span>
                <h1>Platform overview</h1>
                <p>A quick view of owner accounts and boarding houses across BoardEase.</p>
            </div>
        </header>
        <section class="admin-kpi-grid mb-4" aria-label="Platform key performance indicators">
            <?php foreach ($adminStats as [$label, $value, $note, $icon]): ?>
                <div class="stat-card admin-kpi-card">
                    <span class="stat-card-icon"><i class="bi <?= e($icon) ?>" aria-hidden="true"></i></span>
                    <div class="admin-kpi-copy">
                        <span class="stat-card-label"><?= e($label) ?></span>
                        <strong class="stat-card-value"><?= (int) $value ?></strong>
                        <small class="stat-card-note"><?= e($note) ?></small>
                    </div>
                </div>
            <?php endforeach; ?>
        </section>

        <section class="admin-attention-card" aria-labelledby="admin-attention-heading">
            <header class="admin-attention-heading">
                <div>
                    <span class="section-kicker">Follow up</span>
                    <h2 id="admin-attention-heading">Houses needing an owner</h2>
                    <p>Assign unowned houses to a verified owner so they can manage their listings.</p>
                </div>
                <a class="btn btn-outline-primary" href="<?= rtrim(BASE_URL, '/') ?>/admin/owners/index.php">
                    <i class="bi bi-person-plus me-2" aria-hidden="true"></i>Review owner assignments
                </a>
            </header>
            <?php if ($unassignedHouses): ?>
                <ul class="admin-attention-list">
                    <?php foreach ($unassignedHouses as $house): ?>
                        <li>
                            <span class="admin-attention-house-icon"><i class="bi bi-building" aria-hidden="true"></i></span>
                            <span class="admin-attention-house-copy">
                                <strong><?= e($house['name']) ?></strong>
                                <small><?= e($house['address']) ?><?= $house['category_name'] ? ' · ' . e($house['category_name']) : '' ?></small>
                            </span>
                        </li>
                    <?php endforeach; ?>
                </ul>
                    <?php if (count($unassignedHouses) < $adminStats[3][1]): ?>
                        <p class="admin-attention-more mb-0">Showing the first <?= count($unassignedHouses) ?> of <?= (int) $adminStats[3][1] ?> unassigned houses.</p>
                    <?php endif; ?>
            <?php else: ?>
                <p class="admin-attention-empty mb-0"><i class="bi bi-check-circle me-2" aria-hidden="true"></i>All existing houses are assigned to an owner.</p>
            <?php endif; ?>
        </section>
    </div>
</main>
<?php
require_once __DIR__ . '/../includes/footer.php';
return;
endif;

$totals = [
    'houses' => (int) db()->query('SELECT COUNT(*) FROM boarding_houses bh WHERE ' . house_scope_sql('bh'))->fetchColumn(),
    'vacant' => (int) db()->query('SELECT COUNT(*) FROM rooms r JOIN boarding_houses bh ON bh.id = r.boarding_house_id WHERE r.status = "vacant" AND ' . house_scope_sql('bh'))->fetchColumn(),
    'occupied' => (int) db()->query('SELECT COUNT(*) FROM rooms r JOIN boarding_houses bh ON bh.id = r.boarding_house_id WHERE r.status = "occupied" AND ' . house_scope_sql('bh'))->fetchColumn(),
];

$messageUnread = 0;
try {
    $messageUnreadStmt = db()->prepare('SELECT COALESCE(SUM(cc.owner_unread_count), 0)
        FROM chat_conversations cc
        JOIN boarding_houses bh ON bh.id = cc.boarding_house_id
        WHERE ' . house_scope_sql('bh'));
    $messageUnreadStmt->execute();
    $messageUnread = (int) $messageUnreadStmt->fetchColumn();
} catch (Throwable $exception) {
    $messageUnread = 0;
}

$setupCompleted = 0;
if ($totals['houses'] > 0) $setupCompleted++;
if ($totals['vacant'] + $totals['occupied'] > 0) $setupCompleted++;
$setupPercent = $setupCompleted * 50;
?>

<main class="page-section admin-dashboard-page">
    <div class="container">
        <header class="owner-dashboard-hero">
            <div>
                <span class="section-kicker">Your owner home</span>
                <h1>Welcome back!</h1>
                <p>Let’s get your boarding house ready for visitors.</p>
            </div>
            <span class="owner-dashboard-greeting-icon" aria-hidden="true"><i class="bi bi-house-heart-fill"></i></span>
        </header>

        <div class="owner-dashboard-layout mb-4">
            <section class="owner-start-card" aria-labelledby="owner-start-heading">
                <div class="owner-start-intro">
                    <span class="section-kicker">Your setup progress</span>
                    <h2 id="owner-start-heading"><?= $setupCompleted === 2 ? 'Your listing is ready' : 'Set up your listing in two steps' ?></h2>
                    <div class="owner-progress-track" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?= $setupPercent ?>" aria-label="Listing setup progress">
                        <span style="width: <?= $setupPercent ?>%"></span>
                    </div>
                    <small><?= $setupCompleted ?> of 2 completed</small>
                </div>
                <div class="owner-start-steps">
                    <a class="owner-start-step<?= $totals['houses'] > 0 ? ' is-complete' : '' ?>" href="<?= rtrim(BASE_URL, '/') ?>/admin/houses/index.php">
                        <span class="owner-step-number"><i class="bi <?= $totals['houses'] > 0 ? 'bi-check' : 'bi-1-circle' ?>" aria-hidden="true"></i></span>
                        <span><strong>Add your boarding house</strong><small>House details and exact location.</small></span>
                        <i class="bi bi-arrow-right" aria-hidden="true"></i>
                    </a>
                    <a class="owner-start-step<?= $totals['vacant'] + $totals['occupied'] > 0 ? ' is-complete' : '' ?>" href="<?= rtrim(BASE_URL, '/') ?>/admin/rooms/index.php">
                        <span class="owner-step-number"><i class="bi <?= $totals['vacant'] + $totals['occupied'] > 0 ? 'bi-check' : 'bi-2-circle' ?>" aria-hidden="true"></i></span>
                        <span><strong>Add rooms</strong><small>Rates, capacity, and availability.</small></span>
                        <i class="bi bi-arrow-right" aria-hidden="true"></i>
                    </a>
                </div>
            </section>

            <section class="owner-activity-card" aria-labelledby="owner-activity-heading">
                <span class="section-kicker">Your boarding house activity</span>
                <h2 id="owner-activity-heading" class="visually-hidden">Activity totals</h2>
                <div class="owner-activity-grid">
                    <a href="<?= rtrim(BASE_URL, '/') ?>/admin/houses/index.php"><i class="bi bi-buildings" aria-hidden="true"></i><strong><?= (int) $totals['houses'] ?></strong><small>Boarding houses</small></a>
                    <a href="<?= rtrim(BASE_URL, '/') ?>/admin/rooms/index.php"><i class="bi bi-door-open" aria-hidden="true"></i><strong><?= (int) $totals['vacant'] ?></strong><small>Vacant rooms</small></a>
                    <a href="<?= rtrim(BASE_URL, '/') ?>/admin/rooms/index.php"><i class="bi bi-house-check" aria-hidden="true"></i><strong><?= (int) $totals['occupied'] ?></strong><small>Occupied rooms</small></a>
                    <a href="<?= rtrim(BASE_URL, '/') ?>/admin/messages.php"><i class="bi bi-chat-dots" aria-hidden="true"></i><strong><?= (int) $messageUnread ?></strong><small>Unread messages</small></a>
                </div>
            </section>
        </div>

        <div class="owner-dashboard-main-grid">
            <section aria-labelledby="owner-attention-heading">
                <div class="owner-section-heading">
                    <div>
                        <span class="section-kicker"><i class="bi bi-megaphone me-1" aria-hidden="true"></i>Things needing attention</span>
                        <h2 id="owner-attention-heading">Your next actions</h2>
                    </div>
                </div>
                <div class="owner-attention-list">
                    <?php if ($messageUnread > 0): ?>
                        <a href="<?= rtrim(BASE_URL, '/') ?>/admin/messages.php">
                            <span class="owner-attention-icon"><i class="bi bi-chat-dots" aria-hidden="true"></i></span>
                            <span><strong><?= (int) $messageUnread ?> unread guest <?= $messageUnread === 1 ? 'message' : 'messages' ?></strong><small>Reply while the visitor is waiting.</small></span>
                            <span class="owner-attention-action">Open Messages <i class="bi bi-chevron-right" aria-hidden="true"></i></span>
                        </a>
                    <?php endif; ?>
                    <?php if ($setupCompleted < 2): ?>
                        <a href="<?= rtrim(BASE_URL, '/') ?>/admin/<?= $totals['houses'] === 0 ? 'houses/index.php' : 'rooms/index.php' ?>">
                            <span class="owner-attention-icon"><i class="bi <?= $totals['houses'] === 0 ? 'bi-buildings' : 'bi-door-open' ?>" aria-hidden="true"></i></span>
                            <span><strong><?= $totals['houses'] === 0 ? 'Finish your first boarding house' : 'Add your first room' ?></strong><small>Complete setup so renters can find accurate listing details.</small></span>
                            <span class="owner-attention-action">Continue <i class="bi bi-chevron-right" aria-hidden="true"></i></span>
                        </a>
                    <?php elseif ($messageUnread === 0): ?>
                        <div class="owner-attention-empty"><i class="bi bi-check-circle-fill" aria-hidden="true"></i><span><strong>You’re all caught up</strong><small>No unread messages right now.</small></span></div>
                    <?php endif; ?>
                </div>
            </section>

            <aside class="owner-help-card" aria-labelledby="owner-help-heading">
                <span class="owner-help-icon"><i class="bi bi-lightbulb" aria-hidden="true"></i></span>
                <div>
                    <span class="section-kicker">Need help?</span>
                    <h2 id="owner-help-heading">Simple owner guide</h2>
                    <p>Add one house, add rooms, keep availability updated, and reply to visitors.</p>
                    <a class="btn btn-outline-primary" href="<?= rtrim(BASE_URL, '/') ?>/admin/houses/index.php">View listings <i class="bi bi-arrow-right ms-1" aria-hidden="true"></i></a>
                </div>
            </aside>
        </div>

        <section class="owner-quick-actions" aria-labelledby="owner-quick-heading">
            <div class="owner-section-heading">
                <div><span class="section-kicker">Shortcuts</span><h2 id="owner-quick-heading">Quick actions</h2></div>
            </div>
            <div class="owner-quick-grid">
                <a href="<?= rtrim(BASE_URL, '/') ?>/admin/houses/index.php"><span><i class="bi bi-buildings" aria-hidden="true"></i></span><strong>Add a boarding house</strong><small>Create or manage properties</small><i class="bi bi-chevron-right" aria-hidden="true"></i></a>
                <a href="<?= rtrim(BASE_URL, '/') ?>/admin/rooms/index.php"><span><i class="bi bi-door-open" aria-hidden="true"></i></span><strong>Add a room</strong><small>Set rate and availability</small><i class="bi bi-chevron-right" aria-hidden="true"></i></a>
                <a href="<?= rtrim(BASE_URL, '/') ?>/admin/messages.php"><span><i class="bi bi-chat-dots" aria-hidden="true"></i></span><strong>Reply to messages</strong><small>Chat with visitors</small><i class="bi bi-chevron-right" aria-hidden="true"></i></a>
            </div>
        </section>
    </div>
</main>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
