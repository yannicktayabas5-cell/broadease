<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/csrf.php';
require_role('admin');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if (!verify_csrf($_POST['csrf_token'] ?? '')) {
        set_flash('danger', 'Invalid request.');
        redirect('admin/categories/index.php');
    }

    if ($_POST['action'] === 'create') {
        $name = trim((string) ($_POST['name'] ?? ''));
        if ($name === '') {
            set_flash('danger', 'Category name is required.');
            redirect('admin/categories/index.php');
        }
        $stmt = db()->prepare('INSERT INTO categories (name) VALUES (:name)');
        $stmt->execute([':name' => $name]);
        set_flash('success', 'Category created.');
    }

    if ($_POST['action'] === 'update') {
        $id = (int) ($_POST['id'] ?? 0);
        $name = trim((string) ($_POST['name'] ?? ''));
        if ($id > 0 && $name !== '') {
            $stmt = db()->prepare('UPDATE categories SET name = :name WHERE id = :id');
            $stmt->execute([':name' => $name, ':id' => $id]);
            set_flash('success', 'Category updated.');
        }
    }

    if ($_POST['action'] === 'delete') {
        $id = (int) ($_POST['id'] ?? 0);
        if ($id > 0) {
            $stmt = db()->prepare('DELETE FROM categories WHERE id = :id');
            $stmt->execute([':id' => $id]);
            set_flash('success', 'Category deleted.');
        }
    }

    redirect('admin/categories/index.php');
}

$pageTitle = 'Categories';
$searchTerm = trim((string) ($_GET['q'] ?? ''));
$escapedSearchTerm = strtr($searchTerm, ['!' => '!!', '%' => '!%', '_' => '!_']);
$categoryStmt = db()->prepare("SELECT * FROM categories
    WHERE name LIKE :search ESCAPE '!'
    ORDER BY name ASC");
$categoryStmt->execute([':search' => '%' . $escapedSearchTerm . '%']);
$categories = $categoryStmt->fetchAll();
$totalCategories = (int) db()->query('SELECT COUNT(*) FROM categories')->fetchColumn();
$editCategory = null;
if (isset($_GET['edit'])) {
    $editCategory = get_category_by_id((int) $_GET['edit']);
}
require_once __DIR__ . '/../../includes/header.php';
?>

<main class="page-section category-management-page">
    <div class="container">
        <header class="admin-page-heading">
            <div>
                <span class="section-kicker">Listing setup</span>
                <h1>Categories</h1>
                <p>Set the renter policies owners can choose for their boarding houses.</p>
            </div>
        </header>

        <section class="card category-form-card mb-4" aria-labelledby="category-form-heading">
            <div class="category-card-heading">
                <span class="category-card-icon"><i class="bi <?= $editCategory ? 'bi-pencil-square' : 'bi-plus-lg' ?>" aria-hidden="true"></i></span>
                <div>
                    <span class="section-kicker"><?= $editCategory ? 'Update listing setup' : 'Listing setup' ?></span>
                    <h2 id="category-form-heading"><?= $editCategory ? 'Edit category' : 'Add a renter category' ?></h2>
                </div>
            </div>
            <p class="category-form-help">Examples include Female only, Co-ed, Students only, or Family or couple friendly.</p>
            <form method="post" action="index.php">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="<?= $editCategory ? 'update' : 'create' ?>">
                <?php if ($editCategory): ?>
                    <input type="hidden" name="id" value="<?= (int) $editCategory['id'] ?>">
                <?php endif; ?>
                <div class="category-form-fields">
                    <div>
                        <label class="form-label" for="name">Category name</label>
                        <input class="form-control" id="name" name="name" maxlength="80" placeholder="e.g. Students only" value="<?= e($editCategory['name'] ?? '') ?>" required>
                    </div>
                    <div class="category-form-actions">
                        <button class="btn btn-primary" type="submit">
                            <i class="bi bi-check2 me-2" aria-hidden="true"></i><?= $editCategory ? 'Save changes' : 'Add category' ?>
                        </button>
                        <?php if ($editCategory): ?>
                            <a class="btn btn-outline-secondary" href="index.php">Cancel</a>
                        <?php endif; ?>
                    </div>
                </div>
            </form>
        </section>

        <section class="card category-list-card p-0 overflow-hidden" aria-labelledby="category-list-heading">
            <header class="category-list-header">
                <div class="category-list-title">
                    <span class="category-card-icon"><i class="bi bi-tags" aria-hidden="true"></i></span>
                    <div>
                        <span class="section-kicker">Shared options</span>
                        <h2 id="category-list-heading">Renter categories</h2>
                        <p><?= count($categories) === $totalCategories
                            ? $totalCategories . ' ' . ($totalCategories === 1 ? 'category' : 'categories')
                            : 'Showing ' . count($categories) . ' of ' . $totalCategories . ' categories' ?></p>
                    </div>
                </div>
                <form class="category-search-form" method="get" action="index.php" role="search">
                    <label class="visually-hidden" for="category-search">Search categories</label>
                    <span class="category-search-field">
                        <i class="bi bi-search" aria-hidden="true"></i>
                        <input class="form-control" type="search" id="category-search" name="q" value="<?= e($searchTerm) ?>" placeholder="Search categories">
                    </span>
                    <button class="btn btn-outline-primary" type="submit">Search</button>
                    <?php if ($searchTerm !== ''): ?>
                        <a class="btn btn-outline-secondary" href="index.php">Clear</a>
                    <?php endif; ?>
                </form>
            </header>
            <div class="table-responsive">
                <table class="table table-hover mb-0 align-middle responsive-data-table">
                    <thead>
                        <tr>
                            <th scope="col">ID</th>
                            <th scope="col">Category name</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!$categories): ?>
                            <tr><td colspan="3" class="admin-table-empty"><?= $searchTerm !== ''
                                ? 'No categories match “' . e($searchTerm) . '”. Try a different search.'
                                : 'No categories yet. Add one above to get started.' ?></td></tr>
                        <?php else: ?>
                            <?php foreach ($categories as $category): ?>
                                <tr>
                                    <td data-label="ID"><?= (int) $category['id'] ?></td>
                                    <td data-label="Category name"><span class="category-name"><?= e($category['name']) ?></span></td>
                                    <td class="text-end" data-label="Actions">
                                        <div class="table-actions">
                                            <a href="index.php?edit=<?= (int) $category['id'] ?>" class="btn btn-sm btn-outline-primary"><i class="bi bi-pencil me-1" aria-hidden="true"></i>Edit</a>
                                            <form method="post" action="index.php" class="d-inline">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="action" value="delete">
                                                <input type="hidden" name="id" value="<?= (int) $category['id'] ?>">
                                                <button class="btn btn-sm btn-outline-danger" type="submit" onclick="return confirm('Delete this category? Houses using it will no longer have a category.')"><i class="bi bi-trash3 me-1" aria-hidden="true"></i>Delete</button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>
    </div>
</main>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
